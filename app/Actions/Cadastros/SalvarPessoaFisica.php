<?php

namespace App\Actions\Cadastros;

use App\Models\PessoaFisica;
use App\Support\Endereco;
use App\Enums\EnvioUau;
use App\Integrations\Uau\Mappers\RetratoPessoa;
use Illuminate\Support\Facades\DB;

/**
 * Cria ou altera uma pessoa física com os dados do formulário, no banco local.
 * A gravação no UAU fica pendente até a próxima sincronização (E1 fatia 7f).
 */
class SalvarPessoaFisica
{
    public function __construct(private readonly SincronizarDadosBancarios $bancos)
    {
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

            $this->enviarAoUau($pessoa, $antes);

            $this->bancos->executar($pessoa, $dados['bancos'] ?? [], $dados['principal'] ?? null);

            return $pessoa;
        });
    }

    /**
     * Pessoa nova ou com campo que vai ao UAU alterado: fica pendente, e a próxima
     * sincronização a envia (E2 fatia 4, D4.3; E1 fatia 7f, D7f.1). Dados bancários, responsável e
     * regime tributário não vão ao UAU e não disparam envio.
     */
    private function enviarAoUau(PessoaFisica $pessoa, ?array $antes): void
    {
        // Comparação exata: corrigir só maiúsculas do nome também vai ao UAU.
        if ($antes !== null && $antes == RetratoPessoa::deModel($pessoa) && ! $pessoa->wasChanged('cpf')) {
            return;
        }

        $pessoa->forceFill(['uau_envio' => EnvioUau::Pendente, 'uau_envio_erro' => null])->saveQuietly();
    }
}
