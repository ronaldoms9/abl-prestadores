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
        };
    }

    /** Saída: o sistema grava no UAU. Entrada: lê do UAU (inclui autenticar e versão). */
    public function direcao(): DirecaoIntegracao
    {
        return $this === self::GravarPessoa ? DirecaoIntegracao::Saida : DirecaoIntegracao::Entrada;
    }
}
