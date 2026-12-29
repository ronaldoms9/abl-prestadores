<?php

namespace App\Actions\Uau;

use App\Actions\Cadastros\SincronizarChavesPix;
use App\Actions\Cadastros\SincronizarDadosBancarios;
use App\Enums\EnvioUau;
use App\Enums\ResultadoImportacao;
use App\Integrations\Uau\Data\ChavePixUau;
use App\Integrations\Uau\Data\ContaBancariaUau;
use App\Integrations\Uau\Data\PessoaUau;
use App\Integrations\Uau\Data\TipoPessoaUau;
use App\Integrations\Uau\Exceptions\UauException;
use App\Integrations\Uau\Exceptions\UauRejeitou;
use App\Integrations\Uau\Mappers\PessoaMapper;
use App\Integrations\Uau\Mappers\RetratoPessoa;
use App\Integrations\Uau\UauGateway;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Support\Bancos;
use App\Support\Documento;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Consulta uma pessoa no UAU pelo CPF/CNPJ e grava em pessoas_fisicas ou
 * pessoas_juridicas (D5.3 e D5.7 da fatia 5), junto com contas bancárias e
 * chaves PIX (E2 fatia 4b).
 *
 * Usada pelo ImportarPessoaJob (conciliação) e, linha a linha, pela carga da
 * planilha (fatia 5b), que precisa do resultado na hora. Valida só o tamanho
 * do documento; o dígito verificador é da rule Cpf/Cnpj, no upload.
 */
class ImportarPessoa
{
    public function __construct(
        private readonly UauGateway $uau,
        private readonly ?SincronizarDadosBancarios $bancos = null,
        private readonly ?SincronizarChavesPix $pix = null,
    ) {
    }

    /**
     * @throws UauRejeitou quando o UAU devolve outra pessoa
     * @throws \App\Integrations\Uau\Exceptions\UauIndisponivel
     */
    public function executar(string $documento, int $tentativa = 1): ResultadoPessoa
    {
        $documento = Documento::digitos($documento) ?? '';
        $model = match (strlen($documento)) {
            11 => PessoaFisica::class,
            14 => PessoaJuridica::class,
            default => null,
        };

        if ($model === null) {
            return new ResultadoPessoa(ResultadoImportacao::Invalida);
        }

        // Fora de transação (D5.2): o rollback não pode apagar o log da chamada.
        $local = $this->porDocumento($model, $documento);
        $uau = $this->uau->comContexto(entidade: $local, chaveIdempotencia: "pessoa:{$documento}", tentativa: $tentativa);
        $pessoaUau = $uau->pessoaPorDocumento($documento);

        if ($pessoaUau === null) {
            return $this->naoEncontrada($local);
        }

        if ($pessoaUau->documento !== $documento) {
            throw new UauRejeitou('O UAU devolveu a resposta de outra pessoa.');
        }

        // Alteração local que o UAU ainda não recebeu não é sobrescrita (E2 fatia 4, D4.8).
        if ($local?->aguardaEnvioUau()) {
            return new ResultadoPessoa(ResultadoImportacao::EnvioPendente, $local);
        }

        // D4b.4: falha ao consultar PIX não trava a importação da pessoa nem das contas bancárias.
        $chavesPix = $this->consultarChavesPix($uau, $documento);

        try {
            [$pessoa, $existia] = $this->gravar($model, $pessoaUau, $chavesPix);
        } catch (UniqueConstraintViolationException) {
            // Outro processo criou a mesma pessoa entre a busca e a gravação: busca de novo e atualiza.
            [$pessoa, $existia] = $this->gravar($model, $pessoaUau, $chavesPix);
        }

        $resultado = match (true) {
            ! $pessoaUau->ativa => ResultadoImportacao::Inativa,
            $existia => ResultadoImportacao::JaExistia,
            default => ResultadoImportacao::Importada,
        };

        return new ResultadoPessoa($resultado, $pessoa);
    }

    /**
     * Upsert pelo documento; sem ele, pelo código do UAU (documento corrigido no UAU).
     *
     * @param  class-string<PessoaFisica|PessoaJuridica>  $model
     * @param  list<ChavePixUau>|null  $chavesPix  null quando a consulta de PIX falhou (preserva as locais).
     * @return array{0: PessoaFisica|PessoaJuridica, 1: bool}
     */
    private function gravar(string $model, PessoaUau $pessoaUau, ?array $chavesPix): array
    {
        return DB::transaction(function () use ($model, $pessoaUau, $chavesPix) {
            $pessoa = $this->porDocumento($model, $pessoaUau->documento)
                ?? $model::withTrashed()->where('uau_codigo', $pessoaUau->codigo)->first()
                ?? new $model();
            $existia = $pessoa->exists;

            Upsert::gravar($pessoa, [
                ...($pessoaUau->tipo === TipoPessoaUau::Fisica
                    ? PessoaMapper::fisica($pessoaUau)
                    : PessoaMapper::juridica($pessoaUau)),
                // Retrato do que o UAU tem agora, para o envio detectar mudança feita lá (D4.6).
                'uau_retrato' => RetratoPessoa::deUau($pessoaUau),
                'uau_envio' => EnvioUau::Sincronizada,
                'uau_envio_erro' => null,
                'uau_conflito' => null,
            ]);

            $this->sincronizarContas($pessoa, $pessoaUau->dadosBancarios);

            if ($chavesPix !== null) {
                $this->sincronizarPix($pessoa, $chavesPix);
            }

            return [$pessoa, $existia];
        });
    }

    /** @param  list<ContaBancariaUau>  $contasUau */
    private function sincronizarContas(PessoaFisica|PessoaJuridica $pessoa, array $contasUau): void
    {
        $existentesPorChave = [];
        foreach ($pessoa->dadosBancarios()->get() as $existente) {
            $codigo = Bancos::codigo($existente->banco);
            if ($codigo !== null) {
                $existentesPorChave[ContaBancariaUau::montarChave($codigo, $existente->agencia, $existente->conta)] = $existente->id;
            }
        }

        $lista = [];
        $principal = null;

        foreach (array_values($contasUau) as $indice => $conta) {
            if ($conta->padrao && $principal === null) {
                $principal = $indice;
            }

            $lista[] = [
                'id' => $existentesPorChave[$conta->chaveNatural()] ?? null,
                'banco' => $conta->bancoFormatado(),
                'agencia' => $conta->agencia,
                'conta' => $conta->conta,
                'tipo' => $conta->tipo->value,
            ];
        }

        ($this->bancos ?? new SincronizarDadosBancarios)->executar($pessoa, $lista, $principal, auditar: false);
    }

    /** @param  list<ChavePixUau>  $chavesUau */
    private function sincronizarPix(PessoaFisica|PessoaJuridica $pessoa, array $chavesUau): void
    {
        $existentesPorChave = [];
        foreach ($pessoa->chavesPix()->get() as $existente) {
            $existentesPorChave[ChavePixUau::montarChave($existente->tipo, $existente->chave)] = $existente->id;
        }

        $lista = [];
        $principal = null;

        foreach (array_values($chavesUau) as $indice => $chave) {
            if ($chave->padrao && $principal === null) {
                $principal = $indice;
            }

            $lista[] = [
                'id' => $existentesPorChave[$chave->chaveNatural()] ?? null,
                'tipo' => $chave->tipo->value,
                'chave' => $chave->chave,
                'ativo' => $chave->ativo,
            ];
        }

        ($this->pix ?? new SincronizarChavesPix)->executar($pessoa, $lista, $principal, auditar: false);
    }

    /** @return list<ChavePixUau>|null */
    private function consultarChavesPix(UauGateway $uau, string $documento): ?array
    {
        try {
            return $uau->chavesPixPorDocumento($documento);
        } catch (UauException) {
            // Já registrado em integracao_logs; não interrompe a importação da pessoa.
            return null;
        }
    }

    /**
     * Pessoa que veio do UAU e que ele não encontra mais vira inativa; excluída
     * fica como está. Pessoa cadastrada só no sistema (sem uau_codigo) também
     * fica como está: o UAU não a conhece até a gravação no UAU (E2-6). Com envio
     * pendente também: o envio é que decide (D4.5).
     */
    private function naoEncontrada(PessoaFisica|PessoaJuridica|null $local): ResultadoPessoa
    {
        if ($local !== null && $local->uau_codigo !== null && ! $local->trashed() && $local->ativo && ! $local->aguardaEnvioUau()) {
            Upsert::inativar($local::class, [$local->getKey()]);
            $local->refresh();
        }

        return new ResultadoPessoa(ResultadoImportacao::NaoEncontrada, $local);
    }

    /** @param  class-string<PessoaFisica|PessoaJuridica>  $model */
    private function porDocumento(string $model, string $documento): PessoaFisica|PessoaJuridica|null
    {
        $campo = $model === PessoaFisica::class ? 'cpf' : 'cnpj';

        return $model::withTrashed()->where($campo, $documento)->first();
    }
}
