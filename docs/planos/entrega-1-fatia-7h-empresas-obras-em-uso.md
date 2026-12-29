# E1, fatia 7h: escolher as empresas e obras usadas no sistema

## Contexto

O cliente apontou que a sincronização traz todas as empresas e obras do UAU, e as caixas de seleção ficam longas demais, embora poucas empresas sejam usadas.

Fluxo definido pelo usuário: numa tela, o administrador busca a empresa no UAU e marca que ela será utilizada. Só então ela passa a ser sincronizada. As obras são marcadas uma a uma, com atalho para marcar ou desmarcar todas.

Resultado esperado: listas, seleções e sincronização trabalham só com o que foi escolhido.

## Decisões

- **D7h.1 Coluna, não tabela nova.** `em_uso` (boolean, padrão `false`) em `empresas` e `obras`. A tela é o cadastro que o usuário imaginou; uma tabela à parte só repetiria código e nome. O campo é separado de `ativo`, que continua sendo a situação no UAU.
- **D7h.2 A busca lê a lista do UAU, não o banco.** Assim aparecem também empresas nunca importadas. O UAU devolve a lista inteira em uma chamada por tipo, sem filtro. Um job na fila `uau-busca` carrega empresas e obras no cache por 60 minutos, e a tela filtra essa lista. Há um botão "Atualizar lista".
- **D7h.3 Marcar grava na hora.** Cria, atualiza ou restaura o registro com os dados da lista e liga `em_uso`. Não espera a sincronização das 05:00.
- **D7h.4 A sincronização só toca o que está em uso.** Ela não cria mais empresa nem obra. As chamadas ao UAU continuam trazendo a lista completa; o que muda é o que gravamos. Sem nada em uso, o job termina sem chamar o UAU.
- **D7h.5 Obra depende da empresa.** Só se marca obra de empresa em uso. Marcar a empresa não marca as obras. Desmarcar a empresa desmarca as obras dela.
- **D7h.6 Não se desmarca o que está ligado a alguém.** Recusa, com o motivo, se houver colaborador aberto (pré-admissão ou ativo) na empresa ou obra, ou rateio vigente ou futuro na obra (de colaborador aberto: o de quem já foi desligado não impede). Em "Desmarcar todas", as obras livres são desmarcadas e as outras ficam, com aviso.
- **D7h.7 Nada é apagado.** O que já foi importado e não está em uso fica no banco, oculto e sem atualização. O histórico continua mostrando o nome.
- **D7h.8 Transição.** A migration marca as obras ligadas a colaboradores e rateios, as empresas dessas obras e as empresas contratantes. O resto começa fora de uso.
- **D7h.9 Permissão nova `empresa-obra-escolher`,** só do administrador por padrão.
- **D7h.10 Trava da importação.** Com poucas empresas em uso, uma única encerrada no UAU passaria do limite de 50% e travaria a sincronização. O limite passa a valer a partir de 2 inativações. Lista vazia continua suspendendo.

## Implementação

Branch `e1/empresas-obras-em-uso` a partir da `main` (é o que o cliente usa), depois `merge --no-ff` na `main` e na `develop`. Um commit por tarefa, com os testes junto.

1. **Plano** em `docs/planos/entrega-1-fatia-7h-empresas-obras-em-uso.md`, com estas decisões.

2. **Modelo de dados**
   - Migration com `em_uso` indexado e a transição da D7h.8.
   - Em `Empresa` e `Obra`: cast e os scopes `emUso()` e `disponiveis()` (ativos e em uso), num trait ao lado de `app/Models/Concerns/Ativavel.php`.
   - As factories criam com `em_uso = true`, para os testes atuais seguirem válidos.

3. **Sincronização**
   - `app/Actions/Uau/ImportarEmpresas.php` e `ImportarObras.php`: filtrar a lista recebida pelos registros em uso, e calcular inativações e trava só sobre eles.
   - Obra fora de uso não entra em "ignoradas" nem gera aviso no log; seriam centenas por dia.
   - `ImportacaoSuspensa::verificar`: regra da D7h.10.

4. **Lista do UAU e ações de escolha**
   - `CatalogoUau` (cache em arrays simples, com situação consultando, pronto ou falha) e `CarregarCatalogoUauJob`, no padrão de `BuscaPessoaUau` e `BuscarPessoaUauJob`: uma tentativa e mensagem de falha na tela.
   - Ações `DefinirEmpresaEmUso` e `DefinirObrasEmUso`, em transação. Reaproveitam `EmpresaMapper`, `ObraMapper` e `Upsert::gravar`, e registram em `Auditoria::registrar`.
   - Lista expirada no cache: a tela pede para atualizar, sem gravar nada.

5. **Tela "Escolher empresas e obras"**
   - Rotas em `empresas/escolher` (tela, lista, atualizar, marcar empresa, marcar obras), todas com a permissão nova e no `PermissoesRotasTest`. Botão na tela Empresas para quem tem a permissão.
   - Busca por código, razão social ou CNPJ, filtro "Só as em uso" e botão Usar / Deixar de usar.
   - Empresa em uso abre suas obras, com busca, caixas de marcação, "Marcar todas" e "Desmarcar todas".
   - `PermissionSeeder` recebe a permissão. O `PerfilSeeder` não muda: o administrador já recebe todas.

6. **Listas e seleções na `main`**
   - Empresas, Obras, filtro de empresa e contagem de obras mostram só o que está em uso. O aviso "Somente consulta" explica como incluir outra empresa.
   - `ColaboradorController`: empresa contratante, centro de custo inicial e rateio usam `disponiveis()`. Na edição, o valor atual entra na lista mesmo fora dela, para salvar sem perdê-lo.
   - No servidor, `store` e `DefinirCentrosDeCusto::validar` recusam empresa ou obra fora de uso, exceto o valor que o colaborador já tem.

7. **Ajustes só da `develop`, depois do merge**
   - Mesma troca para `disponiveis()` em `FeriadoController`, `CalendarioController`, `NotaController`, `RelatorioController` e `UauDeparaController` (no de-para, os nomes das linhas já gravadas continuam vindo de todas as obras).
   - **Erro encontrado:** Feriados, Calendário e Notas pedem a coluna `obras.codigo`, que não existe em nenhuma migration; o nome certo é `uau_codigo`. No MySQL a consulta deve falhar; os testes usam SQLite, que aceita. Corrigir nos controllers, em `RelatorioController` e nas views `feriados`, `ferias/calendario` e `notas`.
   - `DemoSeeder` cria empresas e obras em uso. Complementar a transição com as obras usadas em feriados e no de-para, em migration própria da `develop`. Atualizar o `MatrizDePermissoesTest`.

8. **Documentos e painel**
   - Critério 2 de `docs/homologacao/roteiro-validacao.md`: escolher as empresas antes de conferir. Também `docs/desenvolvimento.md` e, na `develop`, `docs/manual/rh.md` e `docs/manual/operacao.md`.
   - Atualizar a especificação (modelo e regra de sincronização) e o painel de andamento. As horas da fatia serão informadas por você no fechamento.

## Verificação

- **Testes novos:**
  - a sincronização ignora o que está fora de uso, não cria registros e não chama o UAU sem nada em uso;
  - uma única inativação não suspende, e lista vazia suspende;
  - marcar cria ou restaura; desmarcar com vínculo é recusado; desmarcar a empresa desmarca as obras;
  - a migration marca o que já é usado;
  - as seleções mostram só o que está em uso, e a edição mantém o valor atual;
  - falha do UAU aparece na tela.
- **Testes a adaptar:** `ImportarEmpresasObrasTest`, `JobsUauTest` e `SincronizacaoTest` esperam que a primeira carga crie 3 empresas. Passam a partir de registros em uso.
- `vendor/bin/phpunit` e `migrate:fresh --seed` em SQLite e MySQL, este só em banco descartável: o `.env` local está com `UAU_FAKE=false`, e o banco `laravel` já foi apagado por engano uma vez.
- **Na tela, com `UAU_FAKE=true`:** buscar e marcar uma empresa, marcar duas obras, conferir as seleções do colaborador, sincronizar e ver que só elas mudaram. Na `develop` com MySQL, abrir Feriados, Calendário e Notas.
- **Depois do deploy:** o administrador abre a tela e marca as empresas que faltarem. O `git push` e o deploy ficam com você.
