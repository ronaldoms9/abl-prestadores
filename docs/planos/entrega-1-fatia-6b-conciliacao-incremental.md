# E1 · Fatia 6b — Conciliação de pessoas só com as alteradas no UAU · 7 h

Pedido em 25/12/2026, antes da homologação. Hoje a conciliação diária consulta no UAU
**cada** pessoa cadastrada no sistema (uma chamada por pessoa). Com esta fatia, a
conciliação do dia a dia pede ao UAU só as pessoas alteradas desde a última
sincronização e consulta apenas as que existem aqui. Uma vez por semana continua a
varredura completa, que pega o que a data de alteração não pegou.

**Pronto quando:**
- a sincronização agendada dos dias comuns faz uma chamada de "pessoas alteradas" e
  consulta só as pessoas do sistema que voltaram nela;
- no dia da varredura (domingo, configurável), a conciliação é a completa de hoje;
- a tela Integrações mostra se cada sincronização foi completa ou só das alteradas;
- nenhuma linha de `integracao_logs` guarda a lista de pessoas do UAU nem a senha do portal.

## Contrato do UAU (Swagger da instância, lido em 25/12/2026, sem chamada real)

`POST Pessoas/ConsultarPessoasPorCondicao` com corpo
`{"condicaoConsultarPessoa": "<cláusula SQL depois do WHERE>"}`. Devolve
`PessoasCondicao[]`: `CodigoPessoa`, `CpfPessoa`, `DataAlteracaoPessoa`, `EmailPessoa`,
`LoginPessoa`, `SenhaLoginPessoa` e outros. A coluna de alteração da tabela de pessoas
é `dataalt_pes` (modelo `UAUApi.Models.Pessoas.Pessoas`).

## Decisões

**D6b.1 — Dois modos.** `completa` (como hoje: todas as pessoas do sistema) e
`alteradas` (só as que o UAU diz terem mudado desde uma data). Empresas e obras
continuam completas todos os dias: são duas chamadas só.

**D6b.2 — Quem escolhe o modo.** `Conciliacao::disparar()` decide, para o agendamento e
para o botão "Sincronizar agora":
- `completa` se é o dia da varredura (`UAU_SINCRONIZACAO_DIA_COMPLETA`, padrão 0 =
  domingo, no fuso `APP_TIMEZONE`);
- `completa` se não há nenhuma sincronização **completa** concluída nos últimos 7 dias
  (primeira carga, ou a varredura do domingo falhou);
- `alteradas` nos demais casos.

`php artisan uau:sincronizar --completa` força a completa à mão.

**D6b.3 — Desde quando.** A data de início da última sincronização concluída (de
qualquer modo), **menos um dia**, só a data (sem hora). A margem cobre alteração feita
durante a sincronização anterior e diferença de fuso entre o UAU e o sistema. Fica
gravada em `sincronizacoes.alteradas_desde`.

**D6b.4 — A condição.** `dataalt_pes >= 'AAAAMMDD'`. O formato sem separadores é o que o
SQL Server lê igual em qualquer configuração de idioma. Fica em
`uau.pessoas_alteradas.formato_data` (padrão `Ymd`): se o UAU real recusar, troca-se sem
mudar código. A data é montada pelo sistema, nunca vem de tela (sem risco de injeção).

**D6b.5 — O que se usa da resposta.** Só o documento (`CpfPessoa`, que traz CPF ou CNPJ).
O sistema cruza com os CPFs e CNPJs que já tem e despacha `ImportarPessoaJob` só para
esses, o mesmo job da conciliação completa (que lê telefones e endereços). Pessoas do
UAU que não estão no sistema são ignoradas.

**D6b.6 — O log não guarda a lista.** A resposta traz pessoas que não são prestadores
(clientes, fornecedores) e o login e a senha do portal do UAU. Em `integracao_logs`
vai só um resumo: `{"total": N, "codigos": [CodigoPessoa...]}`. Por garantia, `loginpessoa`,
`senhaloginpessoa`, `login_pes` e `senha_pes` entram nos campos ocultos do sanitizador.

**D6b.7 — Nenhuma alterada.** Lista vazia, ou um 400 com mensagem de "nenhum"/"não
encontrado" (padrão `uau.padrao_nao_encontrada`), é sucesso com zero pessoas.

**D6b.8 — Simulado.** `resources/fixtures/uau/pessoas-alteradas.json` com linhas no formato
`PessoasCondicao`; o `FakeUauClient` devolve as que têm `DataAlteracaoPessoa` a partir
da data pedida.

**D6b.9 — Tela.** No quadro "Sincronizações", coluna "Tipo": "Completa" ou
"Alteradas desde dd/mm/aaaa".

## Riscos (validar com o UAU real, passo 17 do roteiro do servidor)

| Risco | Mitigação |
| --- | --- |
| Trocar telefone ou endereço no UAU pode não mudar `dataalt_pes` (ficam em outras tabelas) | Varredura completa semanal (D6b.2); testar no critério 4 da homologação |
| O UAU recusar o formato da data | `uau.pessoas_alteradas.formato_data` (D6b.4) |
| Muitas alterações num dia (ex.: carga em massa no UAU) | A resposta só é cruzada com o que existe aqui; o log guarda só o resumo |

## Tarefas

| # | Tarefa | Horas |
| --- | --- | --- |
| 1 | Plano (este arquivo) | 0,5 |
| 2 | `OperacaoUau::PessoasAlteradas`, `UauGateway::documentosAlteradosDesde()`, `UauClient` com o resumo no log, `FakeUauClient` e o arquivo simulado | 2 |
| 3 | Migration (`modo`, `alteradas_desde`), enum `ModoSincronizacao`, escolha do modo em `Conciliacao`, `ConciliarPessoasJob` com os dois modos, `--completa` no comando | 2,5 |
| 4 | Coluna "Tipo" na tela Integrações, configuração e `.env.homologacao.example` | 0,5 |
| 5 | Testes (cliente HTTP, simulado, escolha do modo, job, comando, tela, segredos no log) e documentação | 1,5 |
| | **Total** | **7** |
