<?php

namespace App\Integrations\Uau;

use App\Enums\DirecaoIntegracao;

/** Operações feitas no UAU, gravadas em integracao_logs.operacao. */
enum OperacaoUau: string
{
    case Autenticar = 'autenticar';
    case Versao = 'versao';
    case EmpresasAtivas = 'empresas-ativas';
    case ObrasAtivas = 'obras-ativas';
    case PessoaPorDocumento = 'pessoa-por-documento';
    case PessoasAlteradas = 'pessoas-alteradas';
    case GravarPessoa = 'gravar-pessoa';
    case CadastroPessoa = 'cadastro-pessoa';
    case ConsultarChavesPix = 'consultar-chaves-pix';
    case GravarContaBancaria = 'gravar-conta-bancaria';
    case AlterarContaPadrao = 'alterar-conta-padrao';
    case ExcluirContaBancaria = 'excluir-conta-bancaria';
    case CadastrarChavePix = 'cadastrar-chave-pix';
    case AtualizarChavePix = 'atualizar-chave-pix';
    case ExcluirChavePix = 'excluir-chave-pix';

    public function rotulo(): string
    {
        return match ($this) {
            self::Autenticar => 'Autenticação',
            self::Versao => 'Versão do UAU',
            self::EmpresasAtivas => 'Empresas ativas',
            self::ObrasAtivas => 'Obras ativas',
            self::PessoaPorDocumento => 'Pessoa por CPF/CNPJ',
            self::PessoasAlteradas => 'Pessoas alteradas',
            self::GravarPessoa => 'Gravar pessoa',
            self::CadastroPessoa => 'Cadastro da pessoa (antes de gravar)',
            self::ConsultarChavesPix => 'Consultar chaves PIX',
            self::GravarContaBancaria => 'Gravar conta bancária',
            self::AlterarContaPadrao => 'Alterar conta padrão',
            self::ExcluirContaBancaria => 'Excluir conta bancária',
            self::CadastrarChavePix => 'Cadastrar chave PIX',
            self::AtualizarChavePix => 'Atualizar chave PIX',
            self::ExcluirChavePix => 'Excluir chave PIX',
        };
    }

    /** Saída: o sistema grava no UAU. Entrada: lê do UAU (inclui autenticar e versão). */
    public function direcao(): DirecaoIntegracao
    {
        return in_array($this, [
            self::GravarPessoa,
            self::GravarContaBancaria,
            self::AlterarContaPadrao,
            self::ExcluirContaBancaria,
            self::CadastrarChavePix,
            self::AtualizarChavePix,
            self::ExcluirChavePix,
        ], true) ? DirecaoIntegracao::Saida : DirecaoIntegracao::Entrada;
    }
}
