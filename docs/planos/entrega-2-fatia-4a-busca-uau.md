# E2 · Fatia 4a — Busca no UAU por CPF/CNPJ no início do cadastro (item E2-2)

Detalha a "busca avulsa no UAU" da fatia 2 do [plano da Entrega 2](entrega-2-cadastros.md), que tinha ficado para quando a API estivesse liberada (Q22 da E1). A API foi liberada em 2026-12-10. A consulta por documento já existe e foi validada contra o UAU real (`ImportarPessoa`, E1 fatia 5). Sem horas próprias: o painel conta esta busca dentro da gravação no UAU (E2-6).

## Objetivo

O RH não cria de novo uma pessoa que já existe no sistema ou no UAU. "Nova pessoa física" e "Nova pessoa jurídica" passam a abrir primeiro um passo com um único campo, o CPF ou o CNPJ:

1. **Já existe no sistema:** abre a edição da pessoa. Quem não tem `pessoa-edit` vai para o detalhe.
2. **Não existe no sistema:** o sistema consulta o UAU em segundo plano.
   - **Achou no UAU:** importa a pessoa com `ImportarPessoa`, que grava `uau_codigo` e `sincronizado_em`, e abre a edição. Se a pessoa está inativa no UAU, a tela avisa.
   - **Não achou no UAU:** abre o cadastro novo com o documento já preenchido.
   - **O UAU falhou ou demorou:** a tela mostra o aviso e dá duas opções, "Tentar de novo" e "Cadastrar mesmo assim". Para a segunda, a tela orienta conferir no UAU antes de salvar, para não duplicar a pessoa quando a gravação no UAU (E2-6) for ligada.
3. **Documento de pessoa excluída:** a tela recusa e explica. Não dá para criar de novo, porque o CPF/CNPJ é único também entre os excluídos.

## Decisões

- **D4a.1 — A tela não chama o UAU (README, D5).** O controller procura a pessoa no banco local e, se não achar, despacha o `BuscarPessoaUauJob` na fila `uau`. O job grava o andamento no cache (`busca-uau:{chave}`, 15 min), e a tela consulta esse andamento a cada 2 s. A chamada ao UAU gera a linha em `integracao_logs`, como as outras.
- **D4a.2 — Job próprio, sem retentativa.** O `ImportarPessoaJob` da conciliação é único por documento e retenta por até 1 h. Isso serve à rotina noturna, não a uma pessoa esperando na tela. O `BuscarPessoaUauJob` faz uma tentativa só (`tries = 1`, `timeout = 120`). Qualquer falha vira a situação `falha`, com a mensagem para o RH, e erros inesperados vão para o `report()`.
- **D4a.3 — Só quem cria consulta.** Todas as rotas da busca exigem `pessoa-create`, porque a busca pode criar a pessoa no sistema. O andamento só é lido pelo usuário que iniciou a busca: para os outros, a rota responde 404.
- **D4a.4 — Tipo pela tela.** O botão de PF aceita só CPF, e o de PJ só CNPJ. O documento é validado com as rules `Cpf`/`Cnpj` antes de qualquer consulta.
- **D4a.5 — Formulário novo com documento.** `pessoa-fisica.form` e `pessoa-juridica.form` aceitam `?documento=` e `?uau=` (`nao_encontrada` ou `falha`). Com eles, o documento vem preenchido e a tela mostra o aviso correspondente. O acesso direto ao formulário continua funcionando.
- **D4a.6 — Espera máxima na tela.** A tela desiste de esperar depois de 150 s, porque o timeout do cliente UAU é de 90 s e o job tem 120 s. Ela mostra as mesmas opções da falha. O job, se terminar depois disso, importa a pessoa normalmente. Por isso, uma nova busca pelo mesmo documento a encontra no sistema.

- **D4a.7 — Fila própria na frente.** O supervisor `supervisor-uau` tem um processo só, para não sobrecarregar o UAU. A conciliação das 05:00 enfileira um job por pessoa. Por isso, o job da busca vai para a fila `uau-busca`, que o mesmo supervisor lê antes da `uau` (`'queue' => ['uau-busca', 'uau']`). Assim, a busca só espera o job que já está rodando, nunca a fila inteira.

## Tarefas

| # | Tarefa | Arquivos |
| --- | --- | --- |
| 1 | Job `BuscarPessoaUauJob` e a situação no cache | `app/Integrations/Uau/Jobs/BuscarPessoaUauJob.php`, `app/Actions/Cadastros/BuscaPessoaUau.php` |
| 2 | Controller e rotas (`busca-uau.form`, `busca-uau.iniciar`, `busca-uau.resultado`) | `app/Http/Controllers/Cadastros/BuscaUauController.php`, `routes/web.php` |
| 3 | Tela do passo (modal) com acompanhamento; "Nova PF/PJ" das listas aponta para ela; formulários aceitam `documento`/`uau` | `resources/views/cadastros/busca-uau.blade.php`, controllers e forms de PF e PJ |
| 4 | Testes | `tests/Feature/Cadastros/BuscaUauTest.php`, `PermissoesRotasTest` |

## Testes

- Achou no sistema: responde com a URL da edição, sem chamar o UAU e sem linha nova em `integracao_logs`.
- Quem só tem `pessoa-create` vai para o detalhe, não para a edição.
- Achou no UAU: a pessoa é criada com `uau_codigo` e a URL é a da edição. Isso vale para PF e PJ. A pessoa inativa no UAU vem com aviso.
- Não achou no UAU: a URL é a do formulário novo com o documento, e nada é criado.
- O UAU fora do ar resulta em `falha` com mensagem, e nada é criado.
- Documento inválido, CNPJ no botão de PF e CPF no botão de PJ são recusados com 422, sem job.
- Documento de pessoa excluída é recusado com 422.
- Outro usuário não lê o andamento (404), e a chave desconhecida também dá 404.
- O formulário novo com `?documento=` vem preenchido.
- As rotas novas entram no `PermissoesRotasTest`.

## Fora desta fatia

Gravação e alteração no UAU, com conflito (E2-6, bloqueada pela P36). A busca no cadastro do colaborador também fica de fora, porque ele escolhe PF e PJ que já existem.
