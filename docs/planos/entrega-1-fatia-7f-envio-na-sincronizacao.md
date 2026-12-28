# E1, fatia 7f: gravação no UAU na sincronização agendada

Pedido de 28/12/2026: o que é cadastrado ou alterado no sistema passa a ser gravado no UAU no momento da sincronização agendada, e não mais logo depois de salvar.

## Como era

Na E2-6 e na fatia 7e, salvar uma pessoa a marcava como pendente e já colocava o `EnviarPessoaUauJob` na fila. A gravação no UAU acontecia segundos depois.

## Decisões

- **D7f.1** Salvar uma PF ou PJ (`SalvarPessoaFisica`, `SalvarPessoaJuridica`) só marca a pessoa como "Envio ao UAU pendente". Nada vai para a fila.
- **D7f.2** A sincronização (`Conciliacao::cadeia`) ganha um primeiro elo, o `EnviarPessoasPendentesJob`. Ele coloca na fila `uau` o envio de cada pessoa pendente, antes de empresas, obras e pessoas. Isso vale para a agendada (todo dia às 05:00) e para o "Sincronizar agora".
- **D7f.3** O elo não para a cadeia: com a gravação desligada (`UAU_GRAVAR_PESSOAS=false`), ele não envia nada e a sincronização segue. Uma recusa do UAU marca só aquela pessoa com erro, como antes.
- **D7f.4** A conciliação não sobrescreve pessoa pendente (D4.8, já existia). A ordem não depende da fila: mesmo que uma consulta rode antes do envio, a pessoa pendente fica como está.
- **D7f.5** "Enviar ao UAU de novo" (depois de um erro) e "Usar o deste sistema" (no conflito) também só marcam a pessoa como pendente. Ela vai na próxima sincronização. Para ir antes, quem tem permissão usa "Sincronizar agora".
- **D7f.6** Pessoas com erro não são reenviadas sozinhas todo dia: uma recusa do UAU se repetiria. Elas voltam a pendente pelo "Enviar ao UAU de novo".
- **D7f.7** O comando `uau:enviar-pessoas [--erros]` continua, para uso no servidor.
- **D7f.8** Os textos das telas e o manual dizem que a gravação acontece na sincronização: o aviso da tela Pessoas, o rodapé da pessoa e as mensagens dos botões.

## Tarefas

1. Plano (este arquivo).
2. Ações de salvar, reenviar e resolver conflito sem despacho; novo `EnviarPessoasPendentesJob` como primeiro elo da cadeia; textos; testes.
3. Roteiro de validação (critério 8) e `docs/desenvolvimento.md`.

## Risco

Entre salvar e a sincronização, alguém pode alterar a mesma pessoa no UAU. Com mais tempo de espera, o conflito fica mais provável. O conflito continua detectado antes de gravar e pede a escolha do RH.
