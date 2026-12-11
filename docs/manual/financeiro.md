# Manual do financeiro

O financeiro aprova o fechamento mensal, confere e aprova as notas fiscais e acompanha o custo. Depois da sua aprovação os valores do mês não mudam mais.

## 1. Painel

O Dashboard mostra o custo do último mês fechado, um gráfico dos últimos 12 meses, notas pendentes e integrações com erro.

## 2. Aprovar o fechamento

**Fechamento mensal** lista as competências. Abra a que está **em conferência**:

- Os totais de remuneração, benefícios, ajustes e líquido aparecem no topo.
- **Detalhe** de cada colaborador mostra a memória de cálculo linha a linha e os ajustes avulsos lançados pelo RH.
- Avisos amarelos indicam cálculo incompleto (sem remuneração ou sem valor de benefício). O sistema pede uma confirmação extra para aprovar com avisos.

Clique em **Aprovar competência**. O sistema grava um retrato (snapshot) dos valores, bloqueia o recálculo e novos lançamentos no mês e deixa cada fechamento **aguardando nota**. Só o administrador pode reabrir, com justificativa, e só enquanto nada tiver seguido para o pagamento.

## 3. Notas fiscais

**Notas fiscais**, competência a competência:

| Situação | Significado |
| --- | --- |
| Aguardando nota | o colaborador ainda não enviou |
| Enviada | conferida sem divergência |
| Divergente | a conferência achou diferença (emissor, tomador, valor, duplicidade ou competência) |
| Aprovada / Recusada | decisão tomada |

Use **Ver** para os dados e arquivos e **Decidir** para aprovar ou recusar:

- **Aprovar** uma nota divergente exige justificativa.
- **Recusar** exige o motivo; o colaborador recebe e-mail e pode reenviar.
- **Baixar ZIP** reúne PDFs e XMLs da competência; o link chega por e-mail e vale 24 horas.

O sistema avisa por e-mail quando a nota passa do prazo (dia 5 do mês seguinte, padrão) e manda um resumo diário a quem tem esse alerta.

### Título a pagar no UAU

Quando você aprova uma nota, o sistema cria o título a pagar e o envia ao UAU como processo de pagamento:

- **Um título por obra.** Quem trabalha em mais de uma obra gera um título para cada uma, na proporção do rateio. A soma bate com o valor líquido da nota.
- **Vencimento:** dia 5 do mês seguinte à competência. Se esse dia já passou, o vencimento é o próximo dia útil.
- Em **Ver** da nota aparecem a obra, o valor, o vencimento, a situação (Pendente, Enviado ao UAU ou Erro) e o número do processo no UAU.
- **Erro:** a mensagem diz o que falta, por exemplo a PJ sem código no UAU ou o de-para do insumo. Depois de corrigir, clique em **Reenviar ao UAU**.

Enquanto o envio ao UAU estiver desligado, os títulos ficam **Pendentes**. Eles são enviados quando o envio for ligado.

## 4. Relatórios

**Custo por obra** e **Benefícios** leem só competências aprovadas. Quem atua em mais de uma obra aparece em cada uma, com a parte do rateio (a soma bate com o fechamento); o filtro por obra mostra só a parte dela. **Notas pendentes** mostra quem ainda não tem nota válida. Todos exportam para Excel e PDF.

## 5. Integrações

**Integrações** mostra as chamadas ao UAU, os erros e permite reprocessar. Falhas aparecem no sino do topo.

**De-para do UAU** guarda os códigos do UAU que vão no título: o insumo e a unidade, que são obrigatórios, o CAP e a categoria financeira, que são opcionais.

- O código pode valer para todas as obras ou só para uma obra. Quando há os dois, vale o da obra.
- Para trocar um código, exclua o atual e inclua o novo.

## 6. Dúvidas frequentes

- **A nota diverge só por centavos:** a tolerância de valor é configurável; pergunte ao suporte.
- **Preciso corrigir um valor já aprovado:** peça ao administrador para reabrir a competência. Depois que um título a pagar é gerado, a competência não pode mais ser reaberta.
