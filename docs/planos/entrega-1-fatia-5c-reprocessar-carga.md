# E1 · Fatia 5c — Reprocessar uma carga de planilha · 2 h

Pedido em 25/12/2026, durante a homologação. Na VPS, uma planilha foi enviada com o
Redis mal configurado: a carga ficou "Pendente", com todas as linhas "Não processada" e
nenhuma mensagem de erro, e a tela não oferecia como mandá-la de novo para a fila.

**Pronto quando:**
- a tela da carga tem o botão **Reprocessar** quando a carga falhou ou está parada;
- a carga parada mostra um aviso dizendo isso, em vez de "Processando" para sempre;
- se a fila não aceitar o envio (no upload ou no reprocessamento), a carga mostra o erro
  na hora em vez de ficar pendente sem mensagem.

## Decisões

**D5c.1 — Quando pode reprocessar.** `ReprocessarCarga::motivoParaRecusar()` libera:
- carga **Falhou**;
- carga **Pendente** ou **Processando** sem andamento há `UAU_PLANILHA_PARADA_MINUTOS`
  minutos (padrão 15). Andamento é a última alteração da carga ou de uma de suas
  linhas: cada linha é gravada assim que volta do UAU.

Carga concluída não é reprocessada: para consultar de novo, envia-se a planilha outra vez.

**D5c.2 — O que o reprocessamento faz.** Limpa o erro, volta o status para
Processando (ou Pendente, se nunca começou), libera a trava de job único e despacha
`ProcessarImportacaoPessoasJob`. As linhas que já têm resultado não são consultadas de
novo (D5b.5); a carga continua de onde parou. Fica na auditoria como
`planilha-reprocessada`.

**D5c.3 — Trava de job único.** O job é `ShouldBeUniqueUntilProcessing` com trava de
1 h. Se o job anterior se perdeu (Redis fora do ar, fila limpa), a trava impediria o
novo envio sem aviso; por isso ela é liberada antes do despacho. Se o job antigo ainda
estiver na fila, os dois rodam: o segundo encontra as linhas prontas ou a carga
concluída e para.

**D5c.4 — Fila fora do ar no envio.** No upload e no reprocessamento, se o despacho
lançar exceção, a carga vira **Falhou** com a mensagem "A fila de processamento não
respondeu…". O detalhe técnico vai para o log (`report`), não para a tela.

**D5c.5 — Permissão.** A mesma da carga, `pessoa-importar`. Rota
`POST pessoas/planilhas/{id}/reprocessar` (`importacao-pessoa.reprocessar`).

## Tarefas

1. `ReprocessarCarga`, `ImportacaoPessoa::ultimaAtividade()`/`parada()`, config
   `uau.planilha.parada_minutos`; despacho protegido em `CarregarPlanilha`.
2. Rota, ação do controller, botão e aviso na tela da carga, rótulo da auditoria.
3. Testes: falhou e parada reprocessam; em andamento recente, concluída e sem permissão
   são recusadas; trava liberada; fila fora do ar no upload marca Falhou; rota no
   `PermissoesRotasTest`.
