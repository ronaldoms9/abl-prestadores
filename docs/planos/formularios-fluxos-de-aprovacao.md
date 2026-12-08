# Formulários da ABL PRIME — encaixe nas rotinas do sistema e fluxos de aprovação

Escopo novo, pedido em 07/12/2026, fora das 584 h da proposta (horas a combinar com a ABL PRIME). Analisa os oito formulários de `docs/formularios/` e diz em que rotina do sistema cada um entra, quem aprova e o que muda no código.

Os formulários trazem dados reais de pessoas (nomes, CPF, endereços, e-mails). **Não versionar `docs/formularios/` como está:** guardar fora do repositório ou trocar os dados por fictícios antes de commitar.

## Resumo

Quatro formulários são **pedidos com aprovação** e hoje não existem no sistema: contratação, alteração, desligamento e, dentro do desligamento, a notificação ao prestador. Os outros quatro são **documentos e checklists** que já têm rotina (modelos de contrato, aditivo, distrato e checklist de admissão) e precisam de dados e variáveis novos.

O único motor de aprovação do sistema é o de férias (E4, fatias 3 e 9). A proposta é criar um **motor genérico de solicitações**, com a mesma ideia de fluxos por escopo e níveis. As férias ficam como estão.

| Formulário | Tipo | Rotina do sistema | Aprovação no papel | Aprovação no sistema |
| --- | --- | --- | --- | --- |
| RS.SCT — Solicitação de contratação | Pedido | **Nova:** solicitação de contratação → pré-admissão | Solicitante, RH, gestor da área, diretoria (só com mudança de cargo/salário ou aumento de quadro) | Abertura pelo solicitante + níveis RH → gestor → diretor (condicional) |
| RS.CDC — Checklist de documentações | Checklist | Admissão (E3 f5) + documentos (E2 f5) | — | Itens do checklist; RH marca |
| RS.CPJ — Contrato PJ | Documento | Modelo de contrato (E3 f2/f3) | Assinatura das partes e de 2 testemunhas | Fora do sistema; RH anexa o assinado |
| GD.ADP — Alteração de departamento, cargo ou salário | Pedido | **Nova:** solicitação de alteração → remuneração, cargo, obra, equipe, benefícios | Gestor imediato, líder de segmento, diretor, RH | Níveis gestor → líder → diretor → RH executa |
| RS.APJ — Aditivo PJ | Documento | Aditivo (E3 f9), gerado pela alteração aprovada | Assinatura das partes e de 2 testemunhas | Fora do sistema; RH anexa o assinado |
| DP.SDL — Solicitação de desligamento | Pedido | **Nova:** solicitação de desligamento → `DesligarColaborador` (E3 f6) | Gestor imediato, líder de segmento | Níveis gestor → líder → RH executa |
| Comunicado de encerramento PJ | Documento | **Novo tipo:** notificação de rescisão, gerada ao aprovar o desligamento | Ciência do prestador | RH registra a data de ciência e anexa |
| DP.TEC — Termo de encerramento | Documento | Distrato (E3 f6), com o valor do distrato | Assinatura das partes e de 2 testemunhas | Fora do sistema; RH anexa o assinado |

## Ciclo de vida do prestador com os formulários

```
SCT (aprovada) ─► pré-admissão ─► CDC (checklist) ─► CPJ (contrato) ─► ativo
                                                                         │
             ADP (aprovada) ─► remuneração/cargo/obra/benefícios ─► APJ (aditivo)
                                                                         │
             SDL (aprovada) ─► Comunicado (ciência) ─► desligamento ─► TEC (termo) ─► checklist de saída
```

## Motor de solicitações (base dos três pedidos)

- **`solicitacoes`**: tipo (`contratacao`, `alteracao`, `desligamento`), status (rascunho, em aprovação, aprovada, recusada, cancelada, executada), solicitante, colaborador (quando há), `dados` (JSON validado por tipo), fluxo congelado, datas.
- **`aprovacao_fluxos` e `aprovacao_niveis`**: mesmo desenho dos fluxos de férias (escopo colaborador, equipe e cargo, equipe, cargo, padrão; nível por gestor da equipe, permissão ou usuário), mais o **tipo de solicitação** no fluxo e uma **condição** opcional no nível. Exemplo: o nível Diretoria da SCT só vale quando `altera_remuneracao` ou `aumento_quadro`.
- **Novo tipo de nível `escolhido_na_solicitacao`**: a SCT pede ao solicitante que escolha a diretoria. A planilha lista três diretores, que viram usuários com o perfil Diretor.
- **`solicitacao_aprovacoes`**: quem decidiu, quando, decisão e comentário. A recusa exige motivo e volta ao solicitante, que pode corrigir e reenviar.
- **Tela "Minhas aprovações"** única para os três tipos, e-mail a cada nível. A aprovação no sistema substitui as assinaturas internas. As assinaturas entre as partes continuam fora do sistema (assinatura digital fica fora do escopo).
- **Execução depois da aprovação:** o RH confere e executa. A data efetiva pode ser futura: um job diário aplica as solicitações agendadas. Competência fechada barra data retroativa.

## Formulário por formulário

### RS.SCT — Solicitação de contratação

- **Campos que já existem:** empresa contratante (`empresas`), cargo, obra (o centro de custo), equipe, catálogo de benefícios e remuneração.
- **Campos novos (em `dados`):** cidade de atuação, horário, tipo de movimentação (substituição de quem; substituição com alteração salarial; aumento de quadro e se está no orçamento), atividades principais, conhecimentos específicos, condições especiais, escolaridade exigida e o curso.
- **Benefícios:** os seis sim/não (plano de saúde, vale-alimentação, vale-transporte, moradia, auxílio-combustível, ajuda de custo) viram a escolha entre os benefícios do catálogo, com os padrões do cargo marcados.
- **Regras da própria planilha:**
  - O RH tem 30 dias para apresentar candidatos: alerta no painel quando a solicitação aprovada não tem pré-admissão em 30 dias.
  - A admissão só acontece até o dia 20 de cada mês: a data de início é validada.
  - A documentação chega ao DP 2 dias úteis antes: alerta, sem bloqueio.
- **Saída:** "Vincular candidato" cria a PF ou PJ e o colaborador em pré-admissão, com cargo, obra, empresa, remuneração e benefícios da solicitação, e inicia o checklist de admissão.
- As "condições especiais" seguem para o contrato pela variável `contrato.condicoes_especiais`.
- O campo **Cod. MDC** não tem correspondente no sistema (pendência).

### RS.CDC — Checklist de documentações para contratação

- **Lista PJ → tipos de documento** "exigidos na admissão", aplicados a PJ ou PF: contrato social, cartão CNPJ, currículo, foto 3x4, CPF, RG ou CNH e comprovante de residência.
- **"Registro no conselho, obrigatório para arquitetos e engenheiros (CREA/CAU)"** → qualificação obrigatória do cargo (E2 f7). O item automático "qualificações do cargo em dia" já existe.
- **"Chave PIX cadastrada no CNPJ"** → item automático novo: a PJ tem dado bancário com chave PIX do próprio CNPJ.
- **Itens manuais novos do checklist:** acesso a pastas na rede (quais), criar e-mail corporativo. Avisam a TI por e-mail.
- **Dados novos na PF:** estado civil, escolaridade, tipo sanguíneo, e-mail pessoal, telefones e um contato de emergência (cônjuge ou familiar). Confirmar com a ABL PRIME o que é necessário para PJ.
- As listas CLT e estágio, o vale-transporte e a experiência 45+45 são do regime CLT: ficam fora (folha CLT fora do escopo).

### RS.CPJ — Contrato PJ

- Vira o modelo real de contrato no editor de modelos.
- **Variáveis novas:** `contrato.objeto` (item 2), `contrato.local_prestacao` (item 3), `contrato.forma_pagamento` (item 4), `contrato.condicoes_especiais` e, para o prazo indeterminado, `contrato.vigencia_fim` mostrando "Prazo indeterminado".
- **Dados novos da empresa contratante:** representante legal (nome, CPF, e-mail). Os formulários trazem dois representantes diferentes, então o representante é escolhido por documento, com um padrão por empresa.
- **Dados novos do responsável pela PJ:** endereço e e-mail.
- **Conflitos com a E5, a resolver:**
  - **Prazo:** o contrato diz que a nota é entregue até o dia 25 e paga até o dia 5 do mês seguinte. O sistema usa `notas.prazo_dia = 5` como prazo de envio. O dia 5 passa a ser o vencimento do título (regra que a fatia 6 da E5 esperava), e o prazo de envio vira o dia 25.
  - **Tomador:** pela cláusula 4.6, a nota pode sair contra outra empresa do grupo. Hoje `ConferirNota` recusa tomador diferente da contratante. Passa a aceitar qualquer empresa do grupo e a marcar o caso para o financeiro.
  - **Nota recusada:** pela cláusula 4.3, o prestador cancela a nota em 24 h e o pagamento é feito até 5 dias depois do retorno da nota corrigida. Isso entra no prazo de `RecusarNota` e no vencimento do título.

### GD.ADP — Alteração de departamento, cargo ou salário

| Campo do formulário | Ação que executa |
| --- | --- |
| Cargo | `SalvarColaborador` (dispara o rascunho de aditivo de mudança de cargo) |
| Local de atuação / centro de custo | Obra do colaborador ou `DefinirRateioObras` |
| Contrato ABL Prime (empresa) | Empresa do colaborador. Muda o tomador da nota, por isso pede um aditivo |
| Superior imediato | `EncerrarVinculo` + `VincularColaborador` na equipe nova |
| Salário | `ReajustarRemuneracao` com vigência na data informada (gera rascunho de aditivo de reajuste) |
| Ajuda de custo, VA, transporte, telefone, diversos | `VincularBeneficio` / `EncerrarBeneficioColaborador` (gera aditivo de benefícios) |
| Regime | PJ → CLT ou estágio está fora do escopo: vira desligamento |

- Três datas efetivas: centro de custo, salário e contrato. Cada parte é executada na sua data.
- Justificativa obrigatória.
- **Aprovação:** gestor imediato, líder ou executivo de segmento, diretor e, por fim, o RH, que confere e executa.

### RS.APJ — Aditivo PJ

- Vira o modelo genérico de aditivo. Os aditivos já nascem como rascunho a partir do reajuste, do cargo e dos benefícios (E3 f9). A ADP aprovada passa a ser a origem natural deles.
- **Variáveis novas:** `contrato.data_pai` (data do contrato original), `aditivo.campo_alterado` e `aditivo.nova_redacao`.
- **Mapeamento de campos do quadro resumo:**

| Alteração | Campo do quadro resumo |
| --- | --- |
| Salário | Item 4 |
| Cargo / objeto | Item 2 |
| Local de atuação | Item 3 |

  O RH ainda pode editar a redação antes de gerar.

### DP.SDL — Solicitação de desligamento

- Do formulário, valem para PJ:
  - **Tipo de desligamento:** rescisão pela contratante sem motivo (cláusula 6.2), rescisão a pedido do prestador, rescisão por infração com efeito imediato (6.3) e término da vigência. As opções de demissão e de experiência são CLT.
  - **Tipo de aviso:** indenizado, trabalhado, trabalhado parcial ou não trabalhado. Para os dois últimos: último dia trabalhado e dias de aviso a descontar.
- **Campos:** solicitante, responsável por acompanhar o desligamento, data desejada e motivo obrigatório. Obra, local e empreendimento vêm do cadastro.
- **"Será substituído?"** Se a resposta for sim (temporário ou definitivo, com o cargo), a aprovação abre um rascunho de SCT de substituição, já ligado a esse colaborador.
- **Aprovação:** gestor imediato e líder ou executivo de segmento. Depois disso, o RH executa.
- **Execução:**
  1. O RH gera o comunicado.
  2. O RH registra a ciência do prestador.
  3. Na data efetiva, `DesligarColaborador` roda com a data e o motivo da solicitação.
  4. Hoje o desligamento só aceita data até hoje (D6.2). Com a data efetiva futura, a solicitação agendada resolve isso sem mudar essa regra.

### Comunicado de encerramento PJ (notificação de rescisão)

- **Novo tipo de documento `notificacao`** (`TipoContrato`), com modelo próprio. É gerado ao aprovar o desligamento, antes do termo.
- **Variáveis:** data do contrato original, modalidade do aviso, dias de aviso, cláusula aplicada, cidade e data por extenso.
- **"Ciente do prestador":** o RH registra a data de ciência e anexa o comunicado assinado.
- No aviso indenizado, o vínculo termina na data da ciência. No aviso trabalhado, termina 30 dias depois. O sistema sugere a data efetiva a partir disso.

### DP.TEC — Termo de encerramento de contrato

- É o distrato que o `DesligarColaborador` já gera, agora com o modelo real.
- **Variáveis novas:** `desligamento.valor` e `desligamento.valor_extenso` (valor do distrato), `desligamento.data_extenso` e `contrato.objeto`.
- **Valor do distrato:** prévia atual (remuneração proporcional + benefícios fixos) + **aviso prévio indenizado**, que hoje não existe.
  - Proposta: 30 dias da remuneração vigente, como item novo do fechamento do último mês (`TipoItemFechamento::AvisoPrevio`).
  - Os dias de aviso não trabalhados viram desconto.
  - A regra de cálculo precisa ser confirmada pelo RH.
- **Checklist de saída (novo, espelho do de admissão):**
  - devolução de equipamentos em 5 dias;
  - devolução e exclusão de dados (LGPD) em 5 dias;
  - acessos e e-mail revogados (aviso à TI);
  - termo assinado anexado.

  O prazo de 5 dias gera um alerta.

## Fatias e estimativa

| Fatia | Conteúdo | Horas (estimativa) |
| --- | --- | --- |
| 1 | Motor de solicitações: tabelas, fluxos por tipo, níveis condicionais e escolhidos, "Minhas aprovações", e-mails, histórico, job de execução agendada | 24 |
| 2 | Contratação (SCT): formulário, regras do dia 20, dos 2 dias úteis e dos 30 dias, vincular candidato → pré-admissão | 20 |
| 3 | Checklist documental (CDC): tipos de documento, item PIX, itens de TI, dados novos da PF | 8 |
| 4 | Modelos reais e variáveis: contrato, aditivo, notificação, termo; representante legal da empresa; ajustes da E5 (prazo 25/5, tomador do grupo) | 14 |
| 5 | Alteração (ADP): formulário, execução por data efetiva, ligação com os aditivos | 20 |
| 6 | Desligamento (SDL): formulário, comunicado e ciência, aviso prévio na prévia e no fechamento, SCT de substituição, checklist de saída | 22 |
| 7 | Ciclo completo nos testes, manuais do RH e do gestor, roteiro de homologação | 8 |
| | **Total** | **116** |

Ordem: a fatia 1 vem antes de todas. As fatias 3 e 4 não dependem do motor e podem vir antes, porque o checklist documental e os modelos reais destravam a admissão já em uso.

## Decisões

- **DF1 — Motor novo, férias intocadas.** As férias têm regras próprias (saldo, períodos, calendário) e acabaram de ganhar fluxos (E4 f9). Migrar as férias para o motor genérico fica para depois da homologação.
- **DF2 — Só PJ.** As opções CLT e estágio dos formulários não aparecem no sistema (folha CLT fora do escopo). Se a ABL PRIME quiser registrar esses pedidos mesmo assim, é escopo novo.
- **DF3 — Aprovação interna no sistema, assinatura das partes fora.** O sistema registra quem aprovou e quando, no lugar das assinaturas internas. Contrato, aditivo, comunicado e termo continuam assinados por fora e anexados.
- **DF4 — O pedido aprovado não executa sozinho.** O RH confere e executa, ou agenda para a data efetiva. Isso evita que a aprovação do diretor mude salário sem o RH ver.

## Perguntas à ABL PRIME (novas pendências)

1. Quem é o "líder / executivo de segmento" no sistema: o gestor de uma equipe acima, um perfil ou uma pessoa por segmento?
2. Os fluxos reais de cada tipo: o diretor aprova toda alteração ou só a de salário? O RH aprova a contratação antes ou depois do gestor?
3. Aviso prévio indenizado é sempre 30 dias da remuneração vigente? Entra benefício? O "Descontar xx dias" vale para o PJ?
4. Representante legal da ABL PRIME nos documentos: Calil Musse Neto e Leonardo dos Santos Pereira aparecem em formulários diferentes. Qual vale para cada tipo de documento ou empresa?
5. O que é o "Cod. MDC" da SCT?
6. Confirmar o prazo da nota (entrega até o dia 25, pagamento até o dia 5) e a nota emitida contra outra empresa do grupo.
7. Quais dados pessoais do CDC (tipo sanguíneo, contato de emergência, estado civil) são necessários para PJ.
8. Os modelos de contrato, aditivo, comunicado e termo em `docs/formularios/` são a versão final do jurídico (R00, R02)?
