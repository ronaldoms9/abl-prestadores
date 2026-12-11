# Entrega 5 · Fatia 6: Título de contas a pagar no UAU (E5-6) · 20 h

Detalha a fatia 6 do [plano da Entrega 5](entrega-5-notas-contas-pagar.md).

**Situação em 2026-12-11.** A API do UAU foi liberada em 2026-12-10, mas três pendências da ABL PRIME continuam abertas:

- **P36:** podemos gravar na base?
- **P27:** um título por obra ou um título com apropriação?
- **P34:** qual é a regra de vencimento?

Por isso esta fatia segue o modelo da E2-6:

- O fluxo inteiro roda contra o UAU simulado.
- O envio de verdade fica atrás de uma chave no `.env` que vem **desligada**.
- Nenhum teste chama a API real.
- Cada resposta que falta vira uma configuração com um padrão provisório. Quando a ABL PRIME responder, basta trocar a configuração, sem mexer no código.

## O contrato (Swagger lido em 2026-12-11)

Fonte: `{host}/uauAPI/1.0/swagger`. Foi lida só a documentação; nenhum endpoint foi chamado.

### `POST ProcessoPagamento/GerarProcesso`

Gera um processo de pagamento. O usuário da API precisa ter acesso à empresa e à obra.

| Campo | O que enviamos | Obrigatório |
| --- | --- | --- |
| `Empresa` | `empresas.uau_codigo` da empresa da obra | sim |
| `Obra` | `obras.uau_codigo` | sim |
| `CodigoFornecedor` | `pessoas_juridicas.uau_codigo` da PJ do colaborador | sim |
| `TipoProcesso` | `1`, processo de pagamento | sim |
| `ControlarEstoque`, `AcompanhaEntrega` | `0`. Com `1`, o tipo do processo muda | sim |
| `TipoItem` | `0`, insumos gerais | sim |
| `HistoricoLancContabil` | "NFS-e {número} · {nome} · competência MM/AAAA" | não |
| `CategoriaMovimentacaoFinanceira` | De-para `categoria`, se houver | não |
| `Parametro` | `{}` | sim (o objeto) |
| `Parcelas[]` | Uma parcela: `Datavencimento` e `Valor` | sim |
| `Itens[]` | Um item: `Item` (insumo), `Unidade`, `Quantidade` 1, `Preco` = valor, `Cap` e categoria do de-para, `VinculoPL` vazio | sim |

**O que não enviamos:**
- `DocumentoFiscal`: o Swagger diz que a nota "deve existir" no UAU, e nós não a lançamos lá.
- Dados bancários da parcela: o UAU usa o padrão do processo.
- Descontos: o UAU gera sozinho os "descontos vinculados (impostos)" de serviço, quando estão configurados. Por isso esta é uma pergunta para a ABL PRIME, descrita na D6.4.

**Resposta 200:** o `ProcessoPagamento`, com `NumeroProcesso`, `Empresa`, `Obra`, `CodigoFornecedor` e `Parcelas[]`. Os erros 400 e 500 seguem o `ResponseHandler` da E1.

### `POST ProcessoPagamento/ConsultarProcessos`

Filtro `EmpresaObraPeriodo`: uma lista de `{Empresa, Obra}` e o período da data de cadastro do processo. Devolve a lista de `ProcessoPagamento`. É usada para não duplicar o título (D6.6).

### Anexo da nota

Existem `Anexo/AnexarArquivosBase64Request` e `Anexo/GravarComentarioAnexo`, mas a chave do anexo de um processo ("PROCESSO …") não está documentada. **Fica fora desta fatia.** O processo leva o número da nota no histórico, e a nota continua no sistema. Foi acrescentada à P36 a pergunta de como anexar.

## Decisões

**D6.1. Duas chaves, como na E2-6.**
- Com `UAU_FAKE=true`, o simulado aceita o processo.
- `UAU_ENVIAR_TITULOS` é nova e vem com padrão `false`. Com o cliente real, o título só vai ao UAU se ela estiver ligada.
- Desligada, o título fica `pendente`, e o job não chama o UAU nem para consultar.
- Depois de ligar a chave, `uau:enviar-titulos` despacha os títulos pendentes.

**D6.2. Quando o título nasce.**
- O listener `GerarTituloAoAprovarNota` ouve o evento `NotaAprovada`, que já existe, e chama a ação `GerarTituloPagar`.
- A ação só gera o título se a nota está aprovada e o fechamento pertence a uma competência aprovada. Isso é sempre verdade quando a nota foi aprovada.
- A ação é idempotente: usa a chave do título (D6.6), e repetir não cria outro.
- Os jobs são despachados depois do commit.

**D6.3. Um título por obra (P27, padrão provisório).**
- `UAU_TITULO_AGRUPAMENTO`:
  - `obra` (padrão): um título para cada linha de `fechamento_rateios`;
  - `unico`: um título só, na obra principal do colaborador.
- O título com apropriação por obra (um processo com itens em obras diferentes) não existe no `GerarProcesso`, que aceita uma única obra. Se a ABL PRIME quiser isso, precisamos saber como ela faz hoje no UAU.
- Para isso, a tabela `titulos_pagar` ganha a coluna `obra_id`. A unicidade deixa de ser `fechamento_id` e passa a ser (`fechamento_id`, `obra_id`).

**D6.4. Valor.**
- O valor total é o líquido da nota (`valor_liquido`). Se ele estiver vazio, usa o bruto menos as retenções.
- O total é dividido pelas obras na proporção do `total_liquido` de cada rateio. Os centavos que sobram da divisão vão para a última obra.
- **Pergunta para a ABL PRIME (vai para a P36):** o UAU gera sozinho os impostos do serviço. Se essa configuração estiver ligada, enviar o líquido desconta duas vezes. A configuração `UAU_TITULO_VALOR` vale `liquido` (padrão) ou `bruto`.

**D6.5. Vencimento (P34, padrão provisório).**
- O vencimento é o dia `UAU_TITULO_DIA_VENCIMENTO`, padrão `5`, do mês seguinte à competência.
- Se essa data já passou quando a nota é aprovada, o vencimento passa a ser o dia útil seguinte à aprovação, sem contar sábado e domingo.

**D6.6. Idempotência.**
- A chave do título é `titulo:{AAAA-MM}:{colaborador}:{obra}`.
- Antes de cada chamada ao `GerarProcesso`, a coluna `uau_tentado_em` é gravada e o registro confirmado.
- Se `uau_tentado_em` já está preenchida, a resposta pode ter se perdido. Nesse caso, o envio **consulta primeiro** com `ConsultarProcessos`:
  - o filtro é a empresa e a obra do título, de `uau_tentado_em` menos um dia até hoje;
  - um processo conta como o mesmo título quando tem o mesmo fornecedor e uma parcela com o mesmo valor e o mesmo vencimento.
- Se encontrar, o envio só guarda o número do processo. Assim, derrubar o UAU durante o envio não duplica o título (critério de aceite 4).

**D6.7. De-para (`uau_mapeamentos`, a tabela já existe).**

| `tipo` | Para quê | Obrigatório |
| --- | --- | --- |
| `titulo-insumo` | Código do insumo do item | sim |
| `titulo-unidade` | Unidade do item | sim |
| `titulo-cap` | CAP do item | não |
| `titulo-categoria` | Categoria de movimentação financeira | não |

- `chave_local` é o `id` local da obra, ou `*` para o valor padrão. O `id` é usado porque o código da obra no UAU só é único dentro da empresa. Vale primeiro a linha da obra e, sem ela, a padrão.
- A tela "De-para do UAU" fica em Integrações, com a permissão nova `uau-depara-editar` (financeiro). Ela lista, inclui e exclui linhas, e a edição é feita excluindo e incluindo de novo.

**D6.8. Situação no próprio título.**
- O enum `status` ganha a cor de cada situação: `pendente`, `enviado`, `erro`.
- Colunas novas:
  - `uau_erro`: a mensagem para a tela;
  - `uau_tentado_em`: veja a D6.6;
  - `uau_enviado_em`.
- Quando faltam dados, o título vai para `erro` **sem chamar o UAU** e sem tentar de novo. São os casos de:
  - PJ sem código no UAU;
  - obra ou empresa sem código;
  - falta do de-para obrigatório.
  
  A mensagem diz o que corrigir. Depois da correção, o reenvio é manual.

**D6.9. O job `EnviarTituloPagarUauJob`.**
- Roda na fila `uau` e é único por título.
- Faz 4 tentativas, com o backoff da E1.
- `UauIndisponivel` tenta de novo.
- `UauRejeitou` e o fim das tentativas marcam o título como `erro`.

**D6.10. Telas.**
- A nota mostra os títulos: obra, valor, vencimento, situação, número do processo e erro.
- O botão "Reenviar ao UAU" aparece nos títulos com erro ou pendentes e exige a permissão `nota-decidir`. Rota: `POST /notas/titulos/{id}/enviar`.

**D6.11. Reabertura.** `ReabrirCompetencia` passa a recusar a reabertura quando algum fechamento da competência tem título, em qualquer situação. Com isso, o valor que já está a caminho do UAU não muda.

## Tarefas

| # | Tarefa | Horas |
| --- | --- | --- |
| 1 | Migration (`obra_id`, unicidade, colunas de envio), enum, config e `.env.example` | 1,5 |
| 2 | Gateway: `gerarProcessoPagamento` e `processosPagamento` no cliente real (com `Http::fake` nos testes) e no simulado; DTO `ProcessoUau` | 3,5 |
| 3 | `GerarTituloPagar` (divisão por obra, vencimento) e o listener | 3 |
| 4 | `TituloPagarPayload` e `EnviarTituloPagar` (dados incompletos, idempotência, consulta antes de reenviar) | 4 |
| 5 | Job, comando `uau:enviar-titulos` e reabertura recusada | 2 |
| 6 | Tela de de-para, permissão, menu e títulos na nota com reenvio | 3,5 |
| 7 | Testes, `PermissoesRotasTest`, `migrate:fresh` em SQLite e MySQL | 2,5 |
| | **Total** | **20** |

## Testes

- O payload tem os campos obrigatórios, usa o de-para da obra antes do padrão e não envia `DocumentoFiscal`.
- A divisão por obra soma exatamente o valor da nota. A sobra de centavos vai para a última obra.
- O vencimento cai no dia 5 do mês seguinte. Quando essa data já passou, cai no dia útil seguinte.
- Aprovar uma nota cria um título por obra. Aprovar de novo, ou rodar a ação duas vezes, não duplica.
- Com dados faltando, o título vai para erro com a mensagem certa, e o UAU não é chamado.
- Com a chave desligada e o cliente real, o título fica pendente e o UAU não é chamado.
- Na retentativa, um título já gerado no UAU é encontrado pela consulta, e não há um segundo `GerarProcesso`.
- `UauRejeitou` não tenta de novo. `UauIndisponivel` tenta.
- A reabertura é recusada quando a competência tem título.
- As telas de de-para e de reenvio respeitam as permissões e passam pelo `PermissoesRotasTest`.

## Fica para depois

- O teste na base real, que depende da P36.
- O anexo da nota no processo, que precisa da chave do anexo.
- O título com apropriação, se essa for a resposta da P27.
