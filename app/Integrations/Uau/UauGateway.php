<?php

namespace App\Integrations\Uau;

use App\Enums\TipoChavePix;
use App\Enums\TipoContaBancaria;
use App\Integrations\Uau\Data\ChavePixUau;
use App\Integrations\Uau\Data\EmpresaUau;
use App\Integrations\Uau\Data\ObraUau;
use App\Integrations\Uau\Data\CadastroUau;
use App\Integrations\Uau\Data\PessoaUau;
use App\Integrations\Uau\Data\ProcessoUau;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Tudo o que o sistema pede ao UAU. Duas implementações: UauClient (HTTP) e
 * FakeUauClient (dados de exemplo, UAU_FAKE=true).
 *
 * Toda chamada grava uma linha em integracao_logs. Falhas saem como
 * Exceptions\UauIndisponivel (tentar de novo) ou Exceptions\UauRejeitou (não tentar).
 */
interface UauGateway
{
    /** @return list<EmpresaUau> */
    public function empresasAtivas(): array;

    /** @return list<ObraUau> Obras ativas de todas as empresas. */
    public function obrasAtivas(): array;

    /** Pessoa ativa ou inativa pelo CPF/CNPJ (com ou sem máscara); null quando não existe. */
    public function pessoaPorDocumento(string $documento): ?PessoaUau;

    /**
     * Inclui (cod_pes = 0) ou altera a pessoa com o corpo de Pessoas/GravarPessoa
     * (Mappers\PessoaUauPayload). Devolve o código da pessoa no UAU.
     *
     * @param  array<string, mixed>  $corpo
     */
    public function gravarPessoa(array $corpo): int;

    /**
     * Gera o processo de pagamento (título a pagar) com o corpo de
     * ProcessoPagamento/GerarProcesso (Mappers\TituloPagarPayload). Devolve o processo gerado.
     *
     * @param  array<string, mixed>  $corpo
     */
    public function gerarProcessoPagamento(array $corpo): ProcessoUau;

    /**
     * Processos de pagamento da empresa e obra cadastrados no período, para não
     * gerar o mesmo título duas vezes (E5 fatia 6, D6.6).
     *
     * @return list<ProcessoUau>
     */
    public function processosPagamento(int $empresa, string $obra, CarbonInterface $de, CarbonInterface $ate): array;

    /**
     * CPFs e CNPJs (só dígitos) das pessoas alteradas no UAU a partir do dia
     * $desde (inclusive), pela data de alteração da pessoa (dataalt_pes). Fatia 6b.
     *
     * @return list<string>
     */
    public function documentosAlteradosDesde(CarbonInterface $desde): array;

    /**
     * O cadastro da pessoa com os nomes de campo da gravação, para uma alteração
     * devolver ao UAU o que o sistema não conhece (E1 fatia 7e, D7e.2).
     */
    public function cadastroParaGravar(int $codigo): CadastroUau;

    /** Versão do web service do UAU; usada pelo uau:ping para validar as credenciais. */
    public function versao(): string;

    /**
     * Chaves PIX cadastradas para o CPF/CNPJ no UAU (GET ChavePix/Pessoas/Consultar/{cpfCnpj}).
     *
     * @return list<ChavePixUau>
     */
    public function chavesPixPorDocumento(string $documento): array;

    /** Inclui ou atualiza uma conta bancária da pessoa no UAU (Pessoas/GravarContaBancaria). */
    public function gravarContaBancaria(int $codigoPessoa, int $banco, string $agencia, string $conta, TipoContaBancaria $tipo, bool $padrao): void;

    /** Define a conta padrão da pessoa no UAU (Pessoas/AlterarContaPadrao). */
    public function alterarContaPadrao(int $codigoPessoa, int $banco, string $agencia, string $conta): void;

    /** Exclui uma conta bancária da pessoa no UAU (Pessoas/ExcluirBancoEContaPorChave). */
    public function excluirContaBancaria(int $codigoPessoa, int $banco, string $agencia, string $conta): void;

    /** Cadastra uma chave PIX para a pessoa no UAU (ChavePix/Pessoas/Cadastrar). */
    public function cadastrarChavePix(string $documento, string $chave, TipoChavePix $tipo, bool $padrao, bool $ativo = true): void;

    /** Atualiza uma chave PIX da pessoa no UAU (ChavePix/Pessoas/Atualizar). */
    public function atualizarChavePix(string $documento, string $chave, TipoChavePix $tipo, bool $padrao, bool $ativo = true): void;

    /** Exclui uma chave PIX da pessoa no UAU (ChavePix/Pessoas/Deletar). */
    public function excluirChavePix(string $documento, string $chave, TipoChavePix $tipo): void;

    /**
     * Cópia do cliente cujas chamadas ficam ligadas à entidade, à chave de
     * idempotência e à tentativa do job no log. O original não muda.
     */
    public function comContexto(?Model $entidade = null, ?string $chaveIdempotencia = null, int $tentativa = 1): static;
}
