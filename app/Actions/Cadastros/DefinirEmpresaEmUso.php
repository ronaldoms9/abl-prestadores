<?php

namespace App\Actions\Cadastros;

use App\Actions\Uau\Upsert;
use App\Enums\StatusColaborador;
use App\Integrations\Uau\Mappers\EmpresaMapper;
use App\Models\Colaborador;
use App\Models\Empresa;
use App\Support\Auditoria;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Coloca uma empresa do UAU em uso no sistema, ou tira (E1 fatia 7h).
 *
 * - Usar grava na hora os dados da lista do UAU: cria, atualiza ou restaura (D7h.3).
 *   Não marca as obras.
 * - Deixar de usar tira também as obras da empresa (D7h.5). Nada é apagado.
 * - Recusa quando há colaborador aberto na empresa ou numa das obras (D7h.6).
 */
class DefinirEmpresaEmUso
{
    /** @throws ValidationException */
    public function executar(int $codigo, bool $emUso): Empresa
    {
        return $emUso ? $this->usar($codigo) : $this->deixarDeUsar($codigo);
    }

    private function usar(int $codigo): Empresa
    {
        $empresaUau = (CatalogoUau::empresas() ?? throw self::erro('A lista do UAU expirou. Clique em "Atualizar lista" e escolha de novo.'))[$codigo]
            ?? throw self::erro('Esta empresa não está na lista de empresas ativas do UAU.');

        return DB::transaction(function () use ($codigo, $empresaUau) {
            $empresa = Empresa::withTrashed()->where('uau_codigo', $codigo)->lockForUpdate()->first() ?? new Empresa();
            $jaEstava = $empresa->exists && $empresa->em_uso && ! $empresa->trashed();

            $empresa->em_uso = true;
            Upsert::gravar($empresa, EmpresaMapper::atributos($empresaUau));

            if (! $jaEstava) {
                Auditoria::registrar('empresa-em-uso', $empresa);
            }

            return $empresa;
        });
    }

    private function deixarDeUsar(int $codigo): Empresa
    {
        return DB::transaction(function () use ($codigo) {
            $empresa = Empresa::where('uau_codigo', $codigo)->lockForUpdate()->first()
                ?? throw self::erro('Esta empresa não está em uso.');

            if (! $empresa->em_uso) {
                return $empresa;
            }

            $contratados = Colaborador::where('empresa_id', $empresa->id)->whereIn('status', StatusColaborador::abertos())->count();
            if ($contratados > 0) {
                throw self::erro("Esta empresa é a contratante de {$contratados} ".($contratados === 1 ? 'colaborador' : 'colaboradores').' em pré-admissão ou ativo. Troque a empresa deles antes.');
            }

            $obras = $empresa->obras()->emUso()->get();
            $ocupadas = DefinirObrasEmUso::comColaborador($obras->modelKeys());
            if ($ocupadas !== []) {
                throw self::erro('Há colaborador nestas obras da empresa: '.$obras->whereIn('id', $ocupadas)->pluck('descricao')->implode(', ').'. Troque o centro de custo antes.');
            }

            $obras->each->update(['em_uso' => false]);
            $empresa->update(['em_uso' => false]);
            Auditoria::registrar('empresa-fora-de-uso', $empresa, array_filter(['obras' => $obras->pluck('descricao')->all()]));

            return $empresa;
        });
    }

    private static function erro(string $mensagem): ValidationException
    {
        return ValidationException::withMessages(['empresa' => $mensagem]);
    }
}
