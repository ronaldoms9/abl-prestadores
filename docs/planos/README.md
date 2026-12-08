# Planos de implementação — Gestão de Prestadores ABL PRIME

Seis planos, um por entrega da proposta comercial original (584 h). Cada
plano quebra a entrega em fatias com horas, lista o que precisa estar decidido
antes de começar e define o critério de aceite da homologação.

Fontes:
- [Proposta comercial](https://claude.ai/artifact/DUYdrGSKfuipS8Mo5wtscv) — escopo e valores (o contrato).
- [Especificação técnica](https://claude.ai/artifact/BU1tyS1dfn1KoaBFe47wG9) — modelo de dados, regras e backlog. As seções citadas nos planos (ex.: "spec 3.2") são dela.

## Entregas reorganizadas (decidido em 2026-12-08)

Cada entrega fecha só com o que está pronto e testado; o que depende da ABL
PRIME (UAU, VPS, domínio, dados reais) ou de homologação passou para as
entregas seguintes. O total continua 584 h. Detalhe e origem de cada fatia em
[reorganizacao-entregas.md](reorganizacao-entregas.md). Os arquivos
`entrega-N-*` mantêm a numeração original: a coluna "Origem" diz onde está o
plano de cada fatia.

| Nova entrega | Origem (entrega original · fatias) | Horas | Situação |
| --- | --- | --- | --- |
| 1 — Base e cadastros | E1 1–8, 9A, folga · E2 1, 2, 2b, 2c, 3, 5, 6, 7 | 173 | Pronta |
| 2 — Contratos, benefícios e férias | E3 1–9 · E4 1–4 | 150 | Pronta (falta instalar o dompdf, P11) |
| 3 — Fechamento mensal | E4 5–7 | 54 | Pronta |
| 4 — Portal, notas e relatórios | E5 1, 2, 3 (nacional e ABRASF), 4, 5 · E6 1, 2, 3, 4 (sem UAU), 6 (manuais) | 112 | Pronta |
| 5 — Homologação e integração UAU | E1 9B · E2 4, 8 · E3 10 · E4 8 · E5 3 (layouts municipais), 6, 7 | 75 | Bloqueada: P1, P2, P3, P21, P23, P27 |
| 6 — Produção e treinamento | E6 4 (ciclo com UAU), 5, 6 (sessões gravadas) | 20 | Bloqueada: servidor e UAU de produção |
| | **Total** | **584** | |

Fora das 584 h: E4 fatias 9 (fluxos de férias, 14 h) e 10 (rateio multi-obra,
18 h), feitas, com horas a combinar; e o módulo de solicitações
([formularios-fluxos-de-aprovacao.md](formularios-fluxos-de-aprovacao.md)).

Antes de fechar as entregas 1 a 4: instalar o dompdf (P11) e rodar a suíte e o
`migrate:fresh --seed` em MySQL (P24). As regras com padrão assumido (P15–P20,
P22) entram como configuração e são confirmadas na entrega 5. A mudança nos
valores das parcelas de aceite precisa do acordo da ABL PRIME.

### Planos originais

| Entrega original | Plano | Horas |
| --- | --- | --- |
| 1 — Base + UAU (leitura) | [entrega-1-base-uau-leitura.md](entrega-1-base-uau-leitura.md) | 96 |
| 2 — Cadastros completos | [entrega-2-cadastros.md](entrega-2-cadastros.md) | 104 |
| 3 — Contratos e benefícios | [entrega-3-contratos-beneficios.md](entrega-3-contratos-beneficios.md) | 112 |
| 4 — Férias e fechamento | [entrega-4-ferias-fechamento.md](entrega-4-ferias-fechamento.md) | 104 |
| 5 — Notas fiscais e contas a pagar | [entrega-5-notas-contas-pagar.md](entrega-5-notas-contas-pagar.md) | 88 |
| 6 — Relatórios e implantação | [entrega-6-relatorios-implantacao.md](entrega-6-relatorios-implantacao.md) | 80 |

## Decisões transversais

Estas decisões valem para todos os planos. D1 diverge da especificação técnica
por escolha deliberada (decidido em 2026-10-15).

### D1 — Interface: manter a base do repositório (decidido)

A spec prevê Filament (painel) + Livewire (portal). O repositório já tem login,
CRUD de usuários e de grupos de acesso, layout Bootstrap, DataTables
server-side (yajra) e middleware `permission:`, e o projeto **segue essa base**:
controller + `Yajra\DataTables\Html\Builder` + form Blade, como em
`app/Http/Controllers/Config/UserController.php`. O portal do colaborador
(E5) usa o mesmo layout em Blade, com menu reduzido — sem Livewire nem
Filament. As estimativas de tela dos planos já contam com esse padrão.

### D2 — Perfis livres, regras por permissão

A base já tem `roles`, `permissions`, `permission_role`, `role_user`, o
middleware `permission:` e a diretiva `@permission`. Não instalar
spatie/laravel-permission.

- **O código nunca verifica o nome de um perfil, só permissões.** As permissões
  são semeadas pelo `PermissionSeeder` (ou criadas por migration de dados).
- Os perfis são livres: o seeder cria cinco iniciais (Administrador, RH,
  Gestor, Financeiro, Colaborador), e a ABL PRIME edita, cria ou exclui
  qualquer um pela tela de grupos.
- Regras do tipo "só a sua equipe" ou "só as próprias" ficam em Policies.
- Tradução das regras que dependiam de perfil:

| Regra | Permissão | Entrega |
| --- | --- | --- |
| Pode ser gestor de equipe | `equipe-gerir` | E2 |
| Nível de aprovação de férias por grupo | tipo "permissão X" (ex.: `ferias-aprovar-rh`) | E4 |
| Fallback quando ninguém pode aprovar | `ferias-aprovar-qualquer` | E4 |
| Destinatários de cada alerta | uma permissão por alerta (ex.: `alerta-documentos`, `alerta-integracao`) | E2+ |
| Acesso ao portal | `portal-acessar` + usuário ligado a uma pessoa física | E5 |

- Uma permissão de alerta ou de aprovação que ninguém tem não some em silêncio:
  o sistema registra no log e mostra aviso no painel do admin.

### D3 — Pacotes

| Uso | Pacote | Entra na |
| --- | --- | --- |
| Auditoria | spatie/laravel-activitylog | E1 |
| Testes | PHPUnit (já instalado; não migrar para Pest) | — |
| Planilhas (carga da E1, exportações da E6) | maatwebsite/excel | E1 |
| PDF | barryvdh/laravel-dompdf | E3 |
| Erros em produção | Sentry (sentry/sentry-laravel) | E6 |

Sem Pint e sem Larastan (decidido em 2026-10-15).

### Alertas por e-mail

Vão a todos os usuários ativos que têm a permissão daquele alerta (ex.:
`alerta-documentos` → RH; `alerta-integracao` → financeiro). Não há lista de
destinatários para manter. O serviço de envio é real desde a E1 (plano
gratuito, ex.: Brevo).

### D4 — Organização do código

```
app/
  Actions/<Dominio>/        # regras: ReajustarRemuneracao, AprovarFechamento...
  Integrations/Uau/
    UauClient.php           # HTTP, token, retentativa, log
    Data/                   # DTOs das respostas
    Mappers/                # UAU <-> modelos locais
    Jobs/                   # ImportarEmpresas, EnviarPessoa, EnviarTituloPagar...
  Services/Fechamento/      # CalendarioTrabalho, CalculadoraFechamento
  Services/NotaFiscal/      # leitores de XML por layout
  Http/Controllers/<Modulo>/
  Models/
  Policies/
```

As ações são chamadas pelos controllers, pelo portal e pelos jobs. Toda regra
de valor tem teste de unidade na ação, sem passar pela tela.

### D5 — Regras que valem em todas as entregas (spec seção 1)

- Valor nunca é sobrescrito: reajuste encerra a linha vigente e cria outra.
- Fechamento aprovado é imutável (snapshot).
- Nenhuma tela chama o UAU; só jobs, com linha em `integracao_logs`.
- Todo envio ao UAU tem chave de idempotência.
- Toda tabela de negócio tem `created_by`, `updated_by` e `deleted_at`. Um trait
  `RegistraAutoria` preenche os dois primeiros (substitui o `ModelTrait` vazio).

### D6 — Git, deploy e ambientes

- Branches: `main` (produção), `develop` (homologação), uma branch por tarefa.
- Sem CI. Os testes (PHPUnit, SQLite em memória) rodam localmente antes de
  cada deploy.
- Deploy manual por SSH com o `deploy.sh` versionado: `develop` na
  homologação, `main` na produção (E6).
- Homologação e produção com instalação direta (Nginx, PHP-FPM, MySQL, Redis +
  Horizon, Supervisor), sem Docker. O Docker Compose é só para desenvolvimento
  local. Roteiro em `docs/infra/`.
- Credenciais do UAU só no `.env` do servidor.

### D8 — Integração UAU (fatos do Swagger da ABL PRIME)

- Todas as rotas são `POST /uauAPI/api/v1.0/{Controller}/{Acao}` com JSON.
  Autenticação por `Autenticador/AutenticarUsuario`; toda chamada leva
  `X-INTEGRATION-Authorization` (token de integração) e `Authorization` (token
  da sessão).
- Sem webhook de saída: sincronização por consulta, uma conciliação completa
  por dia + botão "Sincronizar agora".
- Sem centro de custo na API: **a obra faz o papel de centro de custo** em
  relatórios e no de-para do título (E5).
- Pessoas: só as indicadas pela ABL PRIME (planilha na E1) ou cadastradas no
  sistema (E2); nunca o cadastro inteiro do UAU, que inclui clientes.

## Decisões sobre as lacunas da spec

Pontos que a spec não cobria, decididos em 2026-10-15.

| Lacuna | Decisão | Plano |
| --- | --- | --- |
| "Gestor aprova férias da sua equipe" e "calendário por equipe", sem relação gestor ↔ colaborador | Entidade `equipes` (ver D7) | E2, E4 |
| Colaborador solicita as próprias férias, mas o portal só aparece na E5 | Na E4, só RH e gestor solicitam; "Minhas férias" entra no portal da E5. Avisar no roteiro de homologação da E4 | E4, E5 |
| "Cálculo de valores finais proporcionais" no desligamento (E3) depende da calculadora da E4 | A prévia da E3 calcula remuneração proporcional + benefício fixo; benefícios por dia entram no fechamento da E4. Avisar a ABL PRIME | E3, E4 |
| Destinatários dos alertas por e-mail | Por permissão: o alerta vai a todos os usuários ativos com a permissão daquele alerta; nota não enviada vai também ao colaborador | E2 |
| Centros de custo (a API do UAU não tem) | A obra faz o papel de centro de custo; confirmar no kickoff | E1, E5, E6 |
| Quais pessoas importar do UAU | Só as da planilha da ABL PRIME (E1) e as cadastradas no sistema (E2) | E1, E2 |
| Numeração de contratos | `AAAA/NNNN`, aditivo `AAAA/NNNN-A01`, distrato `AAAA/NNNN-D`; prefixo e reinício anual configuráveis | E3 |
| Testes de Breeze herdados falham | Remover controllers Breeze não usados, `routes/auth.php` e testes órfãos; manter `Auth::routes(['register' => false])` e o `LoginController` | E1 |

### D7 — Equipes e aprovação de férias

- `equipes`: independentes da obra (o filtro "por obra" do calendário usa a obra do colaborador).
- `equipe_gestores` (equipe, user, início, fim): uma equipe pode ter vários gestores, todos com a permissão `equipe-gerir`; um gestor pode gerir várias equipes; histórico com vigência.
- `colaborador_equipes` (colaborador, equipe, início, fim): um colaborador pode estar em várias equipes, ou em nenhuma; histórico com vigência.
- Níveis de aprovação configuráveis pelo admin, cada um do tipo "gestor da equipe" ou "permissão X". Padrão: 1. gestor da equipe → 2. quem tem `ferias-aprovar-rh`.
- Aprovadores do nível "gestor da equipe": qualquer gestor vigente de qualquer equipe vigente do colaborador, **no dia da decisão**. Todos recebem o e-mail; o primeiro a decidir encerra o nível. Se o colaborador muda de equipe com solicitação pendente, ela passa para os novos gestores.
- Nos níveis por permissão, qualquer usuário ativo com a permissão decide.
- Colaborador sem equipe vigente: o nível "gestor da equipe" é pulado.
- Ninguém aprova as próprias férias: o solicitante sai da lista do nível; se não sobrar aprovador, a solicitação sobe ao nível seguinte; se era o último, vai a quem tem `ferias-aprovar-qualquer`.
- Visibilidade do gestor: colaboradores com vínculo vigente hoje em equipes que ele gere hoje.
