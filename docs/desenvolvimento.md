# Como rodar

## Subir o ambiente

```bash
cp .env.example .env
php artisan key:generate

docker compose up -d
```

Sobem `app`, `mysql`, `redis` e `horizon`.

**PHP 8.5.** A imagem `sail-8.5/app` sai do `.docker/Dockerfile`. Depois de mudar o
Dockerfile (ou ao vir de uma versão anterior), recrie os containers:
`docker compose build && docker compose up -d`.

**Redis não publica porta.** Só existe dentro da rede `sail`.

## Fila

Fila `default` no Redis. O Horizon roda em um container próprio; o painel fica
em `/horizon`.

## Testes

```bash
vendor/bin/phpunit
```

Os testes usam **SQLite em memória**, então rodam sem Docker e sem MySQL.

## Modelo de dados

- **Estrutura de apoio:**
  - Casts em `app/Casts/` (`SomenteDigitos`, `AsEndereco`).
  - Value objects e helpers em `app/Support/` (`Documento`, `Endereco`).
  - Enums com rótulos amigáveis em `app/Enums/` (`DirecaoIntegracao`, `StatusIntegracao`, `StatusImportacao`, `ResultadoImportacao`).
  - Morph map explícito configurado em `App\Providers\AppServiceProvider::boot()` para tabelas polimórficas (`integracao_logs`, `activity_log`).
  - Prevenção de lazy loading ativa fora de produção (`Model::preventLazyLoading(! app()->isProduction())`).

- **Regra D3.1 (`ativo` × `deleted_at`):**
  - `ativo`: espelha o status no UAU; a importação liga e desliga sem apagar registros.
  - `deleted_at` (auditoria): reservado para exclusão lógica de cadastros feitos por engano na interface.
  - Os índices únicos (`cpf`, `cnpj`, `uau_codigo`) abrangem também registros excluídos logicamente; a busca na importação usa `withTrashed()` para restaurar e atualizar registros excluídos em vez de violar unicidade.

## Contratos, admissão e desligamento (E3)

- **PDF dos contratos e relatórios:** dompdf (`dompdf/dompdf`, já no `composer.json`; precisa das extensões gd, mbstring e dom).
  Se a biblioteca faltar, o contrato é gerado normalmente e o PDF fica "pendente" (a fila registra a falha).
  Arquivos em `storage/app/contratos/` (disco privado, `CONTRATOS_DISCO`), baixados só por rota autorizada.
- **Fila:** o PDF e os aditivos automáticos (reajuste, cargo, benefícios) rodam na fila `default`; precisam do Horizon.
- **Agendador:** `alertas:contratos` às 07:00, junto de `alertas:documentos` (06:30) e `alertas:qualificacoes` (06:45).
- **Parâmetros em `configuracoes`** (todos opcionais, com padrão no código):

| Chave | Efeito | Padrão |
| --- | --- | --- |
| `contratos.numeracao` | `prefixo` e `reinicia_anualmente` da numeração | sem prefixo, reinicia todo ano |
| `alertas.contratos` | `dias`: marcos do alerta de vencimento | `[30, 15, 5]` |
| `calculo.base_proporcional` | `corridos` ou `dias_uteis` | `corridos` |
| `calculo.beneficio_fixo_proporcional` | benefício fixo proporcional no mês de admissão e desligamento | `true` |

- **Demonstração:** `php artisan db:seed --class=DemoSeeder` cria benefícios, cinco modelos de exemplo e um contrato por colaborador ativo.
- **Planos:** `docs/planos/entrega-3-fatia-N-*.md`; roteiro de homologação em `docs/homologacao/roteiro-validacao-e3.md`.

## Integração UAU

Código em `app/Integrations/Uau/`. Tudo passa pela interface `UauGateway`.

- **Simulado × real:** `UAU_FAKE=true` usa o `FakeUauClient`, que lê os dados
  fictícios de `resources/fixtures/uau/` (ver o README da pasta). `UAU_FAKE=false`
  usa o `UauClient`, que exige `UAU_BASE_URL` em HTTPS, `UAU_LOGIN` com até 8
  caracteres, `UAU_SENHA` e `UAU_TOKEN_INTEGRACAO`.
- **Validar no servidor:** `php artisan uau:ping` autentica e mostra a versão do
  UAU. `php artisan uau:ping --documento=<cpf ou cnpj>` testa a consulta de
  pessoa, sem mostrar dados pessoais.
- **Log:** toda chamada, inclusive a autenticação e as do simulado (rota
  `fake:...`), vira uma linha em `integracao_logs`. Senha, token, login e senha do
  portal do UAU e dados bancários são gravados como `[oculto]`
  (`config('uau.campos_ocultos')`). Cada chamada leva um `X-Correlation-ID`,
  gravado em `correlacao`, para localizar o caso junto ao suporte da Globaltec.
- **Erros:** `UauIndisponivel` (rede, timeout, 5xx, 429) deve ser tentada de novo
  pelo job; `UauRejeitou` (4xx, resposta fora do formato) não. Pessoa não
  encontrada é `null`, não erro.
- **Nunca chame o UAU dentro de `DB::transaction`:** o rollback apagaria a linha
  de log da falha.
- **Contexto:** num job, use `$uau->comContexto(entidade: $model, tentativa: $this->attempts())`
  para ligar a chamada à entidade no log. O cliente é singleton e não guarda contexto.
- **Fila `uau`:** os jobs de importação rodam na fila `uau`, processados por um
  supervisor dedicado no Horizon (`supervisor-uau`, 1 processo, timeout de 900 s).
  A execução em série garante que o servidor do UAU não seja sobrecarregado e
  elimina riscos de concorrência/corrida de token.
- **Conciliação à mão:** para rodar a sincronização completa (empresas, obras e pessoas locais):
  ```bash
  php artisan tinker --execute="App\Integrations\Uau\Conciliacao::cadeia()->dispatch();"
  ```
  A cadeia executa `ImportarEmpresasJob`, `ImportarObrasJob` e `ConciliarPessoasJob`. Se
  um elo falhar, os seguintes são interrompidos para evitar dados inconsistentes.
- **Só o que está em uso (E1 fatia 7h):** `empresas.em_uso` e `obras.em_uso` guardam a
  escolha do administrador (permissão `empresa-obra-escolher`, tela Empresas › "Escolher
  empresas e obras"). A sincronização atualiza só esses registros e não cria nenhum: quem
  inclui é a tela, na hora. Sem nada em uso, o UAU não é chamado. A lista da tela vem do
  UAU pelo `CarregarCatalogoUauJob` (fila `uau-busca`) e fica 60 minutos no cache
  (`CatalogoUau`). Em seleções, use `Empresa::disponiveis()` e `Obra::disponiveis()`
  (em uso e ativas), nunca só `ativos()`.
- **Trava da lista vazia e suspeita:** se o UAU retornar uma lista vazia enquanto houver
  registros em uso e ativos no banco, ou uma queda que desativaria mais da metade deles
  (`config('uau.limite_inativacao') = 0.5`, a partir de 2 inativações), a importação lança `ImportacaoSuspensa`
  e não altera nada. Para desativações legítimas em massa, ajuste `UAU_LIMITE_INATIVACAO=1.0`
  no `.env` temporariamente.
- **Monitoramento** (`Integrações`, permissão `integracao-list`): cada linha de
  `integracao_logs`, com filtros. Uma falha fica **resolvida** quando uma chamada
  posterior da mesma operação e da mesma chave deu certo; só as sem solução contam
  no sino do topo (últimas 24 h, cache de 60 s). **Reprocessar** (`integracao-reenviar`)
  despacha de novo o job da importação (empresas, obras ou a pessoa). Falha de
  autenticação não se reprocessa: a nova tentativa do job autentica de novo e a resolve.
  No simulado não há autenticação; uma falha de `autenticar` criada à mão fica sem solução.
- **Sincronizações:** `Conciliacao::disparar(OrigemSincronizacao::Manual)` registra a
  execução em `sincronizacoes` e despacha a cadeia; só uma por vez (uma em andamento há
  mais de 1 h é dada como interrompida). `Conciliacao::cadeia()->dispatch()` continua
  rodando a cadeia sem registro, só para depuração.
- **Só as alteradas (fatia 6b):** nos dias comuns, a conciliação de pessoas pede ao UAU
  os documentos alterados desde a última sincronização concluída, menos um dia
  (`Pessoas/ConsultarPessoasPorCondicao`, `dataalt_pes >= 'AAAAMMDD'`), e consulta só os
  que existem aqui. No dia `UAU_SINCRONIZACAO_DIA_COMPLETA` (0 = domingo), ou sem uma
  completa concluída nos últimos 7 dias, consulta todas. `uau:sincronizar --completa`
  força a completa. O log dessa chamada guarda só `{total, codigos}`, nunca a lista.
- **Agendamento:** `php artisan uau:sincronizar` dispara a conciliação e é o que o
  scheduler roda todo dia às `UAU_SINCRONIZACAO_HORARIO` (05:00, fuso `APP_TIMEZONE`). No
  Docker, o serviço `scheduler` roda `schedule:work`; no servidor, o cron chama
  `schedule:run` a cada minuto (fatia 9). Para testar sem esperar:
  `php artisan schedule:test --name=uau:sincronizar`. O botão "Sincronizar agora" fica em
  Integrações (`integracao-sincronizar`); com uma em andamento, recusa com aviso.
- **Telas de consulta** (Pessoas, Empresas, Obras). Pessoas junta PF e PJ numa lista só
  (fatia 7b), com filtro de tipo; as antigas `pessoas/fisicas` e `pessoas/juridicas` redirecionam.
  A busca entende documento com ou sem máscara pelo começo (`529.982` acha `52998224725`)
  e, com letras, procura no nome. O rótulo do status da obra vem de
  `config('uau.status_obra')`, preenchido de forma provisória pela ordem do manual do UAU
  (0 Andamento a 4 Cancelada; falta a confirmação da ABL PRIME, P5); código fora do mapa aparece como "Código N".
- **Busca no UAU no cadastro novo** (E2 fatia 4a, levada à E1 na fatia 7c): "Nova pessoa
  física/jurídica" abre primeiro o passo do CPF/CNPJ (`busca-uau.form`, permissão
  `pessoa-create`). Procura no sistema e, se não achar, no UAU pelo `BuscarPessoaUauJob`, na
  fila `uau-busca`, que o Horizon lê antes da `uau`. Achou no UAU: importa e abre a edição;
  não achou: abre o cadastro com o documento preenchido. Com o simulado, `52998224725` existe.
- **Gravação de pessoas no UAU** (E2-6, levada à E1 na fatia 7e). Só com `UAU_GRAVAR_PESSOAS=true`
  (o simulado grava sempre). A alteração lê o cadastro do UAU pelo código
  (`UauGateway::cadastroParaGravar`: pessoa, endereços 0 a 2 e telefones) e devolve tudo, trocando só
  os campos do sistema; os blocos da PF e da PJ não vão, e o UAU os mantém. A validação do UAU fica
  desligada (`nao_validar_campos_obrigatorios`), porque quebra em cadastros que já existem. O UAU
  substitui a lista de telefones. Quem tem login do UAU Web não é gravado (o UAU apagaria o login).
  Testado no UAU real em 26/12/2026 com uma PF; PJ e inclusão não foram testadas no real.
  Desde a fatia 7f, salvar só marca a pessoa como pendente: o envio é feito na sincronização
  (agendada às 05:00 ou "Sincronizar agora"), cujo primeiro elo é o `EnviarPessoasPendentesJob`.
  "Enviar ao UAU de novo" e "Usar o deste sistema" também esperam a sincronização. Pessoas com erro
  não voltam sozinhas. `uau:enviar-pessoas [--erros]` envia as pendentes na hora, pelo servidor.
- **Cargos e centros de custo** (fatia 7d). Cargos: cadastro simples (`cargo-*`); a remuneração é
  da E2. Centros de custo do colaborador em `colaborador_obras`, com vigência (`TemVigencia`):
  obras de qualquer empresa, a soma das obras vai até 100% e o que falta é a linha sem obra
  ("Fora do UAU"). Essa linha exige a empresa, em `pessoa_juridica_id`: PJ ativa e com
  `uau_codigo` (fatia 7i); a `descricao` ficou só nos rateios anteriores. As linhas de cada vigência somam 100. Uma regra só:
  `DefinirCentrosDeCusto`. A `obra_id` do colaborador é a obra principal (maior percentual
  vigente hoje). O centro de custo inicial é uma obra da empresa contratante (fatia 7j); no rateio,
  cada linha escolhe a empresa e depois a obra dela. Em telas com empresa e obra, use a classe
  `select2`, `data-empresa` nas opções de obra e `filtrarObrasPorEmpresa` (`requests.js`). Rateio com data futura troca a principal no dia, pelo
  `colaboradores:atualizar-obra-principal` (00:10). O `deploy.sh` roda o `AcessosSeeder`, que
  leva as permissões novas aos perfis da produção.
- **Carga por planilha** (botão Carregar planilha da tela Pessoas, permissão `pessoa-importar`):
  colunas `cpf` e `cnpj`, até `UAU_PLANILHA_MAX_LINHAS` linhas (2000). Cabeçalho errado
  recusa o arquivo; dígito verificador errado marca a linha sem consultar o UAU. As
  consultas rodam na fila `uau`, em lotes de `UAU_PLANILHA_LOTE` (50). O arquivo fica em
  `storage/app/importacoes-pessoas/`. Com o simulado, `52998224725` + `27543198000106`
  dão importada e vínculo sugerido; `74620153826` inativa; `11144477735` não encontrada.
  Uma carga que ficou `falhou` retoma das linhas pendentes:
  ```bash
  php artisan tinker --execute="App\Models\ImportacaoPessoa::whereKey(<id>)->update(['status' => 'processando']); App\Integrations\Uau\Jobs\ProcessarImportacaoPessoasJob::dispatch(<id>);"
  ```

## Servidor e homologação

- Instalação do servidor do zero: [docs/infra/homologacao.md](infra/homologacao.md).
  Arquivos de configuração em `infra/`; deploy com `./deploy.sh` (branch `develop` por padrão).
- Roteiro de validação com a ABL PRIME: [docs/homologacao/roteiro-validacao.md](homologacao/roteiro-validacao.md).
- Fora do ambiente local, os seeders não usam senha conhecida: `ADMIN_EMAIL` no `.env`, e o
  `HomologacaoSeeder` (um usuário por perfil, `HOMOLOGACAO_USUARIOS`) mostra as senhas uma vez.

