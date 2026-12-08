# Reorganização das 6 entregas (decidida em 2026-12-08: opção A)

Regra: cada entrega fecha só com o que já está pronto e testado. Tudo o que depende da ABL PRIME (UAU, VPS, domínio, dados reais) ou de homologação vai para as entregas seguintes. O total continua 584 h.

Base: develop em 08/12 (a branch e3/fatia-1-models já foi mergeada, commit eb949ab) e o painel de andamento.

## Nova divisão: 4 entregas prontas + 2 que dependem da ABL PRIME

| Nova | Conteúdo | Origem | Horas | Situação |
| --- | --- | --- | --- | --- |
| E1 · Base e cadastros | Setup, permissões, auditoria, UauClient + simulado, importação, planilha, conciliação, consultas, monitoramento, deploy.sh (9A); PF/PJ, colaborador, equipes, CNPJ, documentos, cargos e remuneração, qualificações | E1 1–8, 9A, folga · E2 1, 2, 2b, 2c, 3, 5, 6, 7 | 173 | Pronta |
| E2 · Contratos e benefícios | Modelos, geração de contrato/aditivo/distrato, vigência e alertas, admissão, desligamento, benefícios, aditivo automático | E3 1–9 | 106 | Pronta (falta instalar o dompdf, P11) |
| E3 · Férias e fechamento | Períodos e saldo, aprovação em níveis, calendário, feriados e ocorrências, calculadora, competência e aprovação | E4 1–7 | 98 | Pronta |
| E4 · Portal, notas e relatórios | Portal do colaborador, leitor de XML (nacional e ABRASF), conferência, alertas e ZIP; painel, seis relatórios, exportação, testes sem UAU, manuais | E5 1, 2, 3 (parte), 4, 5 · E6 1, 2, 3, 4 (parte), 6 (parte) | 112 | Pronta |
| E5 · Homologação e integração UAU | VPS (9B), UAU real, e-mail real; gravação de pessoas e busca no UAU; modelos reais e homologação dos contratos; fechamento paralelo de um mês real; layouts municipais de XML; título de contas a pagar; homologação das notas | E1 9B · E2 4, 8 · E3 10 · E4 8 · E5 3 (resto), 6, 7 | 75 | Bloqueada: P1, P2, P3, P21, P23, P27 |
| E6 · Produção e treinamento | Servidor de produção, backups, Sentry; ciclo final com o UAU; sessões de treinamento gravadas | E6 4 (resto), 5, 6 (resto) | 20 | Bloqueada: servidor e UAU de produção |
| | **Total** | | **584** | |

## Fora das 584 h (continua à parte)

- E4 fatia 9 (fluxos de férias, 14 h) e fatia 10 (rateio multi-obra, 18 h): feitas, horas a combinar.
- Módulo de solicitações com formulários (estimativa 116 h): plano em docs/planos/formularios-fluxos-de-aprovacao.md.

## Antes de fechar as entregas prontas

1. Instalar o dompdf (P11) e rodar a suíte + migrate:fresh --seed em MySQL (P24). Interno.
2. Regras com padrão assumido (P15–P20, P22) entram como configuração; a confirmação da ABL PRIME vai para a nova E5.
3. O pagamento é por aceite de entrega: a nova divisão muda os valores de cada parcela e precisa do acordo da ABL PRIME. O aceite das prontas pode ser feito numa demonstração (IP ou ambiente local) enquanto a VPS não chega.
