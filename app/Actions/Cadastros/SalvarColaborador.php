<?php

namespace App\Actions\Cadastros;

use App\Enums\StatusColaborador;
use App\Events\CargoDoColaboradorAlterado;
use App\Models\Colaborador;
use App\Models\Obra;
use App\Models\PessoaFisica;
use App\Models\VinculoSugerido;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cria ou altera um colaborador: a PF, a PJ pela qual presta serviço, o cargo,
 * a empresa contratante e o centro de custo inicial. Nasce em pré-admissão; a
 * admissão é da E3.
 *
 * Regras: uma PF tem um colaborador aberto (pré-admissão ou ativo) por vez, e a
 * PJ escolhida que estava entre os vínculos sugeridos da carga da planilha marca
 * o sugerido como utilizado. O centro de custo inicial (obra da empresa contratante,
 * fatia 7j) vira um rateio de 100% desde a admissão ou, sem ela, desde hoje. Quem
 * já tem rateio muda pelo bloco "Centros de custo" do detalhe, não por aqui.
 */
class SalvarColaborador
{
    public function __construct(private readonly DefinirCentrosDeCusto $centrosDeCusto)
    {
    }

    /**
     * @param  array<string, mixed>  $dados  Já validados.
     */
    public function executar(?Colaborador $colaborador, array $dados): Colaborador
    {
        return DB::transaction(function () use ($colaborador, $dados) {
            $novo = $colaborador === null;
            $colaborador ??= new Colaborador(['status' => StatusColaborador::PreAdmissao]);

            $pessoaFisicaId = $novo ? (int) $dados['pessoa_fisica_id'] : $colaborador->pessoa_fisica_id;

            if ($novo) {
                // Trava a PF para duas gravações simultâneas não abrirem dois colaboradores.
                $pessoa = PessoaFisica::query()->lockForUpdate()->findOrFail($pessoaFisicaId);

                if (Colaborador::where('pessoa_fisica_id', $pessoa->id)->whereIn('status', StatusColaborador::abertos())->exists()) {
                    throw ValidationException::withMessages(['pessoa_fisica_id' => 'Esta pessoa já é colaboradora ativa ou em pré-admissão. Desligue o vínculo atual antes de criar outro.']);
                }
            }

            $temRateio = ! $novo && $colaborador->centrosDeCusto()->exists();
            $cargoAnterior = $colaborador->cargo_id;
            $obraInicial = ($dados['obra_id'] ?? '') === '' ? null : (int) $dados['obra_id'];
            $empresaId = ($dados['empresa_id'] ?? '') === '' ? null : (int) $dados['empresa_id'];

            // Cadastro antigo com obra de outra empresa segue salvando enquanto o par não mudar (D7j.3).
            $parMudou = $obraInicial !== $colaborador->obra_id || $empresaId !== $colaborador->empresa_id;
            if (! $temRateio && $obraInicial !== null && $parMudou) {
                $this->validarObraDaEmpresa($obraInicial, $empresaId);
            }

            $colaborador->fill([
                'pessoa_fisica_id' => $pessoaFisicaId,
                'pessoa_juridica_id' => $dados['pessoa_juridica_id'],
                'cargo_id' => $dados['cargo_id'] ?? null,
                'empresa_id' => $empresaId,
            ]);

            if (! $temRateio && $obraInicial === null) {
                $colaborador->obra_id = null;
            }

            $colaborador->save();

            if (! $temRateio && $obraInicial !== null) {
                $this->centrosDeCusto->executar($colaborador, [['obra_id' => $obraInicial, 'percentual' => 100]], $colaborador->data_admissao ?? now());
            }

            // Quem já foi admitido e muda de cargo ganha um rascunho de aditivo (E3, fatia 9).
            $cargoNovo = $colaborador->cargo_id;
            if (! $novo && $colaborador->status === StatusColaborador::Ativo && $cargoAnterior !== $cargoNovo) {
                DB::afterCommit(fn () => CargoDoColaboradorAlterado::dispatch($colaborador, $cargoAnterior, $cargoNovo));
            }

            VinculoSugerido::query()
                ->where('pessoa_fisica_id', $pessoaFisicaId)
                ->where('pessoa_juridica_id', $dados['pessoa_juridica_id'])
                ->whereNull('utilizado_em')
                ->update(['utilizado_em' => now()]);

            return $colaborador;
        });
    }

    private function validarObraDaEmpresa(int $obraId, ?int $empresaId): void
    {
        if ($empresaId === null) {
            throw ValidationException::withMessages(['empresa_id' => 'Escolha a empresa contratante para definir o centro de custo inicial.']);
        }

        if (! Obra::whereKey($obraId)->where('empresa_id', $empresaId)->exists()) {
            throw ValidationException::withMessages(['obra_id' => 'O centro de custo inicial precisa ser uma obra da empresa contratante.']);
        }
    }
}
