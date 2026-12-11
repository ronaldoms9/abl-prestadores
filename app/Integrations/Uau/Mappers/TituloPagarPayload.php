<?php

namespace App\Integrations\Uau\Mappers;

use App\Models\TituloPagar;
use App\Models\UauMapeamento;

/**
 * Corpo de ProcessoPagamento/GerarProcesso para um título (E5 fatia 6).
 *
 * Processo de pagamento (TipoProcesso 1) sem estoque nem acompanhamento de
 * entrega, com um item de insumo geral (TipoItem 0) e uma parcela. Não envia
 * DocumentoFiscal (a nota teria de existir no UAU), dados bancários (o UAU usa
 * o padrão do processo) nem descontos.
 */
final class TituloPagarPayload
{
    public const INSUMO = 'titulo-insumo';

    public const UNIDADE = 'titulo-unidade';

    public const CAP = 'titulo-cap';

    public const CATEGORIA = 'titulo-categoria';

    /** Tipos do de-para usados pelo título, com o rótulo da tela e se é obrigatório (D6.7). */
    public const TIPOS = [
        self::INSUMO => ['Insumo do item', true],
        self::UNIDADE => ['Unidade do item', true],
        self::CAP => ['CAP', false],
        self::CATEGORIA => ['Categoria de movimentação financeira', false],
    ];

    /**
     * @return array<string, mixed>
     *
     * @throws TituloIncompleto com tudo o que falta, para corrigir de uma vez
     */
    public static function corpo(TituloPagar $titulo): array
    {
        $titulo->loadMissing(['obra.empresa', 'nota.colaborador.pessoaFisica', 'nota.colaborador.pessoaJuridica', 'fechamento.competencia']);

        $obra = $titulo->obra;
        $empresa = $obra?->empresa;
        $pj = $titulo->nota->colaborador->pessoaJuridica;
        $faltas = [];

        if ($obra === null) {
            $faltas[] = 'o título não tem obra: o colaborador está sem obra e sem rateio';
        } elseif (blank($obra->uau_codigo) || blank($empresa?->uau_codigo)) {
            $faltas[] = "a obra {$obra->descricao} ou a empresa dela não tem código no UAU";
        }

        if ($pj === null) {
            $faltas[] = 'o colaborador não tem pessoa jurídica';
        } elseif (blank($pj->uau_codigo)) {
            $faltas[] = "a PJ {$pj->razao_social} ainda não tem código no UAU (envie ou importe a pessoa antes)";
        }

        $depara = self::depara($obra?->id);

        foreach (self::TIPOS as $tipo => [$rotulo, $obrigatorio]) {
            if ($obrigatorio && blank($depara[$tipo] ?? null)) {
                $faltas[] = "falta o de-para \"{$rotulo}\" (Integrações › De-para do UAU)";
            }
        }

        if ($faltas !== []) {
            throw new TituloIncompleto('Título não enviado: '.implode('; ', $faltas).'.');
        }

        $valor = round((float) $titulo->valor, 2);
        $nota = $titulo->nota;
        $competencia = $titulo->fechamento->competencia->ano_mes;
        $historico = mb_substr(trim('NFS-e '.($nota->numero ?? 's/n').' · '.$titulo->nota->colaborador->pessoaFisica?->nome
            .' · competência '.substr($competencia, 5, 2).'/'.substr($competencia, 0, 4)), 0, 250);

        return array_filter([
            'Empresa' => (int) $empresa->uau_codigo,
            'Obra' => (string) $obra->uau_codigo,
            'CodigoFornecedor' => (int) $pj->uau_codigo,
            'TipoProcesso' => 1,
            'ControlarEstoque' => 0,
            'AcompanhaEntrega' => 0,
            'TipoItem' => 0,
            'HistoricoLancContabil' => $historico,
            'CategoriaMovimentacaoFinanceira' => $depara[self::CATEGORIA] ?? null,
            'Parametro' => (object) [],
            'Parcelas' => [[
                'Datavencimento' => $titulo->vencimento->format('Y-m-d\\T00:00:00'),
                'Valor' => $valor,
            ]],
            'Itens' => [array_filter([
                'Item' => $depara[self::INSUMO],
                'Quantidade' => 1,
                'Preco' => $valor,
                'Cap' => $depara[self::CAP] ?? null,
                'CategoriaMovimentacaoFinanceira' => $depara[self::CATEGORIA] ?? null,
                'Unidade' => $depara[self::UNIDADE],
                'VinculoPL' => [],
            ], fn ($v) => $v !== null)],
        ], fn ($v) => $v !== null);
    }

    /**
     * Código de cada tipo para a obra: a linha da obra e, sem ela, a padrão ("*").
     *
     * @return array<string, string>
     */
    public static function depara(?int $obraId): array
    {
        $chaves = array_filter(['*', $obraId === null ? null : (string) $obraId]);

        return UauMapeamento::query()
            ->whereIn('tipo', array_keys(self::TIPOS))
            ->whereIn('chave_local', $chaves)
            ->get()
            ->sortBy(fn (UauMapeamento $m) => $m->chave_local === '*' ? 0 : 1)
            ->mapWithKeys(fn (UauMapeamento $m) => [$m->tipo => $m->codigo_uau])
            ->all();
    }
}
