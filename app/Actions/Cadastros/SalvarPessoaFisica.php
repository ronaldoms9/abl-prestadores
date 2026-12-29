<?php

namespace App\Actions\Cadastros;

use App\Enums\EnvioUau;
use App\Integrations\Uau\Mappers\RetratoPessoa;
use App\Models\PessoaFisica;
use App\Support\Endereco;
use Illuminate\Support\Facades\DB;

/**
 * Cria ou altera uma pessoa física com os dados do formulário, no banco local.
 * A gravação no UAU fica pendente até a próxima sincronização (E1 fatia 7f).
 */
class SalvarPessoaFisica
{
    public function __construct(
        private readonly SincronizarDadosBancarios $bancos,
        private readonly ?SincronizarChavesPix $pix = null,
    ) {
    }

    /**
     * @param  array<string, mixed>  $dados  Já validados.
     */
    public function executar(?PessoaFisica $pessoa, array $dados): PessoaFisica
    {
        return DB::transaction(function () use ($pessoa, $dados) {
            $pessoa ??= new PessoaFisica;
            $antes = $pessoa->exists ? RetratoPessoa::deModel($pessoa) : null;

            $pessoa->fill([
                'cpf' => $dados['cpf'],
                'nome' => trim($dados['nome']),
                'nascimento' => $dados['nascimento'] ?? null,
                'email' => $dados['email'] ?? null,
                'telefone' => $dados['telefone'] ?? null,
                'endereco' => Endereco::fromArray($dados['endereco'] ?? []),
                'ativo' => $dados['ativo'] ?? $pessoa->ativo ?? true,
            ])->save();

            $alterouBancos = $this->bancos->executar($pessoa, $dados['bancos'] ?? [], $dados['principal'] ?? null);
            $alterouPix = ($this->pix ?? new SincronizarChavesPix)->executar($pessoa, $dados['chaves_pix'] ?? [], $dados['pix_principal'] ?? null);

            $this->enviarAoUau($pessoa, $antes, $alterouBancos || $alterouPix);

            return $pessoa;
        });
    }

    /**
     * Pessoa nova ou com campo que vai ao UAU alterado (incluindo contas bancárias
     * e chaves PIX, E2 fatia 4b): fica pendente para a próxima sincronização.
     */
    private function enviarAoUau(PessoaFisica $pessoa, ?array $antes, bool $alterouFinanceiro): void
    {
        // Comparação exata: corrigir só maiúsculas do nome também vai ao UAU.
        if (! $alterouFinanceiro && $antes !== null && $antes == RetratoPessoa::deModel($pessoa) && ! $pessoa->wasChanged('cpf')) {
            return;
        }

        $pessoa->forceFill(['uau_envio' => EnvioUau::Pendente, 'uau_envio_erro' => null])->saveQuietly();
    }
}
