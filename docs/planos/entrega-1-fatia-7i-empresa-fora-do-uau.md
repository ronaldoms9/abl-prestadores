# E1, fatia 7i: empresa da parte fora do UAU

## Contexto

Pedido do cliente (12/2026): no rateio do colaborador, a parte que fica fora do UAU deve trazer a empresa do cadastro de Pessoas, em campo obrigatório e sem digitação livre. As empresas são cadastradas no Pessoas do UAU e trazidas para o sistema, como já é feito com as PJs.

Até aqui o campo era um texto livre e opcional (D7d.6). Esta fatia substitui essa parte da D7d.6.

## Decisões

- **D7i.1 Uma empresa por rateio.** A parte fora do UAU inteira pertence a uma única pessoa jurídica (PJ). Dividi-la entre várias empresas fica fora desta fatia.
- **D7i.2 Só PJ que está no UAU.** A PJ precisa estar ativa e ter `uau_codigo`. PJ cadastrada só no sistema não aparece na busca até ser enviada ao UAU.
- **D7i.3 Obrigatória abaixo de 100%.** Com a soma das obras em 100%, o campo some e nada é gravado nele. A regra vale também no servidor.
- **D7i.4 "Não editável" é sem texto livre.** O usuário busca por razão social, nome fantasia ou CNPJ e escolhe na lista. A escolhida aparece só para leitura, com o botão "Trocar".
- **D7i.5 Empresa que falta no sistema.** A tela orienta a trazê-la pela tela Pessoas (busca do CNPJ no UAU ou planilha). Não há integração nova.
- **D7i.6 Modelo.** Coluna `pessoa_juridica_id`, opcional, em `colaborador_obras`, preenchida só na linha sem obra.
- **D7i.7 Rateios antigos.** Continuam válidos e mostram a `descricao` já gravada. Nenhum texto é convertido em PJ, e a coluna fica. A empresa passa a ser exigida na próxima alteração do rateio.
- **D7i.8 PJ que fica inativa.** Continua no rateio vigente e no histórico, mas não entra em rateio novo.

Não mudam: a soma até 100%, a vigência, a obra principal, o pagamento de 100% do valor pelo sistema, o fechamento, os relatórios, o título no UAU e as permissões.

## Tarefas

1. Plano (este arquivo).
2. Migration, `ColaboradorObra`, `DefinirCentrosDeCusto`, busca de PJ só com código do UAU, tela e testes.
3. `docs/desenvolvimento.md` e roteiro de validação (critério 7).
4. Só na `develop`, depois do merge: `DefinirRateioObras`, `RateioObrasTest` e `docs/manual/rh.md`.
