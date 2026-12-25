# E1 · Fatia 7b — Tela única de pessoas, com a carga por planilha · 3 h

Pedido em 25/12/2026, durante a homologação. Hoje o menu Pessoas tem três telas:
Pessoas físicas, Pessoas jurídicas e Carregar planilha. Com esta fatia, vira uma tela
só, **Pessoas**, que lista físicas e jurídicas juntas e de onde também se carrega a
planilha.

**Pronto quando:**
- o menu tem um item **Pessoas** no lugar dos três;
- a lista mostra pessoas físicas e jurídicas juntas, com filtro de tipo, busca e situação;
- os botões Nova pessoa física, Nova pessoa jurídica e Carregar planilha ficam na tela,
  cada um só para quem tem a permissão;
- a planilha é enviada por um modal na própria tela, que mostra também as últimas cargas.

## Decisões

**D7b.1 — Uma lista, duas tabelas.** A consulta é um `UNION ALL` de `pessoas_fisicas` e
`pessoas_juridicas` (sem as excluídas), usado como subconsulta pelo DataTables. Colunas
comuns: `tipo` (`pf`/`pj`), `id`, `documento`, `nome` (razão social na PJ),
`nome_fantasia`, `email`, `telefone`, `ativo`, `sincronizado_em`. Ordem padrão: nome.

**D7b.2 — Filtros.** Tipo (todas, físicas, jurídicas), situação (ativos por padrão) e
busca, com as mesmas regras da fatia 7 (D7.2 e D7.3): documento com ou sem máscara, a
partir de 3 dígitos, pelo começo; texto em nome e nome fantasia, com `%` e `_` literais.
`?tipo=pf` ou `?tipo=pj` na URL já abre a tela filtrada.

**D7b.3 — Rotas.** Nova `GET /pessoas` (`pessoa.index`, permissão `pessoa-list`).
`pessoa-fisica.index` e `pessoa-juridica.index` passam a redirecionar para ela com o
tipo, para não quebrar links salvos. Detalhes, formulários e gravação de PF e PJ não mudam.

**D7b.4 — Planilha no modal.** O botão Carregar planilha (permissão `pessoa-importar`)
abre um modal com o envio do arquivo, o modelo e as 5 últimas cargas, com situação,
resumo e link para o resultado. O envio continua em `importacao-pessoa.store`; se o
arquivo for recusado, a tela volta com o modal aberto e o erro no campo. O histórico
completo continua em `importacao-pessoa.index`, aberto pelo link "Todas as cargas" do
modal, e o "Voltar" do resultado de uma carga leva à tela Pessoas.

**D7b.5 — Menu.** Item único **Pessoas**, ativo também nas telas de PF, PJ e cargas.

## Tarefas

1. `PessoaController@index` com a consulta unificada e os filtros; redirecionamentos.
2. View `pessoas/index` com filtros, botões e o modal; menu; "Voltar" da carga.
3. Testes: lista junta e filtrada por tipo; busca por documento e texto nas duas
   tabelas; situação; botões por permissão; modal reaberto no erro; redirecionamentos;
   rota no `PermissoesRotasTest`. Os testes de filtro das telas de PF e PJ passam a
   usar a tela nova.
