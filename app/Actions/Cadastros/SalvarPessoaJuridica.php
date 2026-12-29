<?php

namespace App\Actions\Cadastros;

use App\Enums\EnvioUau;
use App\Integrations\Uau\Mappers\RetratoPessoa;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Support\Auditoria;
use App\Support\Endereco;
use Illuminate\Support\Facades\DB;

/**
 * Cria ou altera uma pessoa jurídica no banco local e define a pessoa física
 * responsável por ela (DefinirResponsavel). O responsável é obrigatório.
 */
class SalvarPessoaJuridica
{
    public function __construct(
        private readonly SincronizarDadosBancarios $bancos,
        private readonly DefinirResponsavel $responsavel,
        private readonly ?SincronizarChavesPix $pix = null,
    ) {
    }

    /**
     * @param  array<string, mixed>  $dados  Já validados.
     */
    public function executar(?PessoaJuridica $pessoa, array $dados): PessoaJuridica
    {
        return DB::transaction(function () use ($pessoa, $dados) {
            $pessoa ??= new PessoaJuridica;
            $antes = $pessoa->exists ? RetratoPessoa::deModel($pessoa) : null;

            $pessoa->fill([
                'cnpj' => $dados['cnpj'],
                'razao_social' => trim($dados['razao_social']),
                'nome_fantasia' => $dados['nome_fantasia'] ?? null,
                'regime_tributario' => $dados['regime_tributario'] ?? null,
                'inscricao_municipal' => $dados['inscricao_municipal'] ?? null,
                'inscricao_estadual' => $dados['inscricao_estadual'] ?? null,
                'email' => $dados['email'] ?? null,
                'telefone' => $dados['telefone'] ?? null,
                'endereco' => Endereco::fromArray($dados['endereco'] ?? []),
                'ativo' => $dados['ativo'] ?? $pessoa->ativo ?? true,
            ])->save();

            $this->definirResponsavel($pessoa, PessoaFisica::findOrFail($dados['responsavel_id']));
            $alterouBancos = $this->bancos->executar($pessoa, $dados['bancos'] ?? [], $dados['principal'] ?? null);
            $alterouPix = ($this->pix ?? new SincronizarChavesPix)->executar($pessoa, $dados['chaves_pix'] ?? [], $dados['pix_principal'] ?? null);

            $this->enviarAoUau($pessoa, $antes, $alterouBancos || $alterouPix);

            return $pessoa;
        });
    }

    private function definirResponsavel(PessoaJuridica $pessoa, PessoaFisica $responsavel): void
    {
        $atual = $pessoa->responsavelAtual()->with('pessoaFisica')->first();

        if ($atual?->pessoa_fisica_id === $responsavel->id) {
            return;
        }

        $this->responsavel->executar($pessoa, $responsavel);

        Auditoria::registrar('pessoa-juridica-responsavel-alterado', $pessoa, [
            'antes' => $atual?->pessoaFisica?->nome,
            'depois' => $responsavel->nome,
        ]);
    }

    /**
     * Pessoa nova ou com campo que vai ao UAU alterado (incluindo contas bancárias
     * e chaves PIX, E2 fatia 4b): fica pendente para a próxima sincronização.
     * Responsável e regime tributário não vão ao UAU e não disparam envio.
     */
    private function enviarAoUau(PessoaJuridica $pessoa, ?array $antes, bool $alterouFinanceiro): void
    {
        // Comparação exata: corrigir só maiúsculas do nome também vai ao UAU.
        if (! $alterouFinanceiro && $antes !== null && $antes == RetratoPessoa::deModel($pessoa) && ! $pessoa->wasChanged('cnpj')) {
            return;
        }

        $pessoa->forceFill(['uau_envio' => EnvioUau::Pendente, 'uau_envio_erro' => null])->saveQuietly();
    }
}
