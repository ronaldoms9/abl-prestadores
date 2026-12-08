# Reorganização das 6 entregas (decidida em 2026-12-08: opção A)

Regra: cada entrega fecha só com o que já está pronto e testado. Tudo o que depende da ABL PRIME (UAU, VPS, domínio, dados reais) ou de homologação vai para as entregas seguintes. O total continua 584 h.

Base: develop em 08/12 (a branch e3/fatia-1-models já foi mergeada, commit eb949ab) e o painel de andamento.

## Nova divisão: 4 entregas prontas + 2 que dependem da ABL PRIME

| Nova | Conteúdo | Origem | Horas | Situação |
| --- | --- | --- | --- | --- |
| E1 · Base e cadastros | Setup, permissões, auditoria, UauClient + simulado, importação, planilha, conciliação, consultas, monitoramento, deploy.sh (9A); PF/PJ, colaborador, equipes, CNPJ, documentos, cargos e remuneração, qualificações | E1 1–8, 9A, folga · E2 1, 2, 2b, 2c, 3, 5, 6, 7 | 173 | Pronta |
| E2 · Contratos, benefícios e férias | Modelos, geração de contrato/aditivo/distrato, vigência e alertas, admissão, desligamento, benefícios, aditivo automático; controle de férias (períodos e saldo, solicitação e aprovação em níveis, calendário) | E3 1–9 · E4 1–4 | 150 | Pronta (falta instalar o dompdf, P11) |
| E3 · Fechamento mensal | Feriados e ocorrências, calculadora do fechamento, competência, conferência, ajustes e aprovação | E4 5–7 | 54 | Pronta |
| E4 · Portal, notas e relatórios | Portal do colaborador, leitor de XML (nacional e ABRASF), conferência, alertas e ZIP; painel, seis relatórios, exportação, testes sem UAU, manuais | E5 1, 2, 3 (parte), 4, 5 · E6 1, 2, 3, 4 (parte), 6 (parte) | 112 | Pronta |
| E5 · Homologação e integração UAU | VPS (9B), UAU real, e-mail real; gravação de pessoas e busca no UAU; modelos reais e homologação dos contratos; fechamento paralelo de um mês real; layouts municipais de XML; título de contas a pagar; homologação das notas | E1 9B · E2 4, 8 · E3 10 · E4 8 · E5 3 (resto), 6, 7 | 75 | Bloqueada: P1, P2, P3, P21, P23, P27 |
| E6 · Produção e treinamento | Servidor de produção, backups, Sentry; ciclo final com o UAU; sessões de treinamento gravadas | E6 4 (resto), 5, 6 (resto) | 20 | Bloqueada: servidor e UAU de produção |
| | **Total** | | **584** | |

## Entrega 1 — Base e cadastros, por componente (173 h)

| # | Componente | O que entrega | Horas | Origem | Situação |
| --- | --- | --- | --- | --- | --- |
| 1.1 | Plataforma e identidade visual | Base limpa (sem Breeze/Argon), login sem cadastro público, recuperação de senha por e-mail, layout e menu com a identidade da ABL PRIME | 12 | E1 f1 | Pronto; e-mail real depende do DNS (E5) |
| 1.2 | Perfis, permissões e auditoria | Cinco perfis iniciais editáveis, permissões por tela, política de senha, usuário ativo/inativo, registro de login, falhas e alterações, tela de auditoria | 10 | E1 f2 | Pronto; perfis a validar (P7) |
| 1.3 | Modelo de dados | Tabelas de empresas, obras, pessoas, integração, carga, colaboradores, equipes, bancos, documentos, remuneração e qualificações, com autoria e exclusão lógica | 18 | E1 f3 · E2 f1 | Pronto |
| 1.4 | Integração UAU (leitura) | Cliente do UAU com token, retentativa e log sem segredos; simulado para homologar sem o UAU; importação de empresas, obras e pessoas; conciliação diária às 05:00 e botão "Sincronizar agora" | 34 | E1 f4, f5, f6 | Pronto com o simulado; UAU real na E5 |
| 1.5 | Carga de prestadores por planilha | Upload de .xlsx/.csv com CPF/CNPJ, modelo para baixar, processamento em lotes, resultado por linha e vínculos PF–PJ sugeridos | 5 | E1 f5b | Pronto; validar com a planilha real (P4) |
| 1.6 | Consultas | Listas e detalhes de empresas (com obras), obras, pessoas físicas e jurídicas, com filtros | 8 | E1 f7 | Pronto; rótulo de Status_obr (P5) |
| 1.7 | Monitoramento das integrações | Histórico de sincronizações, lista e detalhe das chamadas ao UAU, reprocessar falha, indicador no topo | 6 | E1 f8 | Pronto |
| 1.8 | Cadastro de pessoas físicas e jurídicas | Formulários de PF e PJ, responsável vigente da PJ, dados bancários e PIX, histórico, validação de CPF/CNPJ e busca de CNPJ na BrasilAPI | 16 | E2 f2 (parte A), f3 | Pronto |
| 1.9 | Colaboradores e equipes | Colaborador ligado a PF, PJ, cargo, empresa e obra; equipes com gestores e vínculos com vigência; gestor vê só a própria equipe | 12 | E2 f2b, f2c | Pronto |
| 1.10 | Documentos com validade | Tipos configuráveis, anexos em disco privado, indicador de vencidos na ficha e alerta diário por e-mail | 12 | E2 f5 | Pronto; validades por tipo (P9) |
| 1.11 | Cargos, remuneração e reajustes | Cargos com faixa salarial, remuneração com vigência, reajuste individual e em lote com prévia, bloqueio de mês fechado | 20 | E2 f6 | Pronto |
| 1.12 | Qualificações | Tipos de qualificação, matriz cargo × qualificação, registro com certificado, lista de pendências e alerta diário | 12 | E2 f7 | Pronto; matriz real (P10) |
| 1.13 | Pacote de homologação | Ambiente `homologacao`, seeders seguros, `deploy.sh`, roteiros de instalação e de validação | 5 | E1 f9 (parte A) | Pronto; servidor na E5 |
| — | Folga | Reserva da entrega | 3 | E1 | — |
| | **Total** | | **173** | | |

## Entrega 2 — Contratos, benefícios e férias, por componente (150 h)

O controle de férias (2.10 a 2.13) veio da entrega 3 em 2026-12-08, a pedido do Ronaldo; o escopo de contratos e benefícios não mudou.

| # | Componente | O que entrega | Horas | Origem | Situação |
| --- | --- | --- | --- | --- | --- |
| 2.1 | Modelo de dados | Tabelas de modelos, contratos, benefícios, valores, vínculos e checklist de admissão | 8 | E3 f1 | Pronto |
| 2.2 | Modelos de contrato | Editor de contrato, aditivo e distrato com catálogo de variáveis, valores e datas por extenso, versionamento do modelo em uso | 16 | E3 f2 | Pronto; modelos reais na E5 (P12) |
| 2.3 | Geração de documentos | Rascunho, pré-visualização com o que falta, numeração AAAA/NNNN (aditivo -A01, distrato -D), PDF em fila, anexo do assinado, linha do tempo na ficha | 20 | E3 f3 | Pronto; instalar o dompdf antes do aceite (P11) |
| 2.4 | Vigência e alertas de contrato | Vigência com prorrogações, alerta por e-mail em 30, 15 e 5 dias, botão "Renovar" | 6 | E3 f4 | Pronto |
| 2.5 | Admissão com checklist | Itens configuráveis, cinco itens automáticos, marcação manual, conclusão que ativa o colaborador e aplica benefícios padrão | 14 | E3 f5 | Pronto; itens manuais (P13); "PJ no UAU" opcional até a E5 |
| 2.6 | Desligamento | Desligar com distrato na mesma operação, encerramento de remuneração, benefícios e equipes, prévia dos valores finais | 14 | E3 f6 | Pronto; regras com padrão (P15, P16) |
| 2.7 | Tabela de benefícios | Benefício fixo mensal ou por dia trabalhado, valores com vigência, reajuste em lote com prévia | 14 | E3 f7 | Pronto; lista real (P14) |
| 2.8 | Benefícios do colaborador | Vínculo com valor personalizado, encerramento, benefícios padrão por cargo | 8 | E3 f8 | Pronto |
| 2.9 | Aditivos automáticos | Rascunho de aditivo ao reajustar, mudar cargo ou mudar benefício; tela "Aditivos pendentes" com geração em massa | 6 | E3 f9 | Pronto |
| 2.10 | Base de dados de férias e fechamento | Tabelas da spec 3.4 (períodos, solicitações, níveis, feriados, ocorrências, competências, fechamentos) | 6 | E4 f1 | Pronto |
| 2.11 | Períodos aquisitivos e saldo | Geração automática dos períodos de 12 meses, saldo e ajustes | 10 | E4 f2 | Pronto; regras do PJ com padrão (P17) |
| 2.12 | Solicitação e aprovação de férias | Solicitação pelo RH e pelo gestor, validações, aprovação em níveis com e-mail, escalada, cancelamento e devolução de saldo | 18 | E4 f3 | Pronto; regras do PJ (P17) |
| 2.13 | Calendário de ausências | Calendário com férias aprovadas e pendentes, faltas e feriados, filtros por obra e equipe | 10 | E4 f4 | Pronto |
| | **Total** | | **150** | | |

Fora das 584 h, também pronto e ligado às férias: fluxos de aprovação por colaborador, equipe e função (E4 f9, 14 h).

## Fora das 584 h (continua à parte)

- E4 fatia 9 (fluxos de férias, 14 h) e fatia 10 (rateio multi-obra, 18 h): feitas, horas a combinar.
- Módulo de solicitações com formulários (estimativa 116 h): plano em docs/planos/formularios-fluxos-de-aprovacao.md.

## Antes de fechar as entregas prontas

1. Instalar o dompdf (P11) e rodar a suíte + migrate:fresh --seed em MySQL (P24). Interno.
2. Regras com padrão assumido (P15–P20, P22) entram como configuração; a confirmação da ABL PRIME vai para a nova E5.
3. O pagamento é por aceite de entrega: a nova divisão muda os valores de cada parcela e precisa do acordo da ABL PRIME. O aceite das prontas pode ser feito numa demonstração (IP ou ambiente local) enquanto a VPS não chega.
