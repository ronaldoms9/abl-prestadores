# E1 · Fatia 7d — Cadastro de cargos e centros de custo do colaborador · 10 h

Pedido do usuário em 26/12/2026. As decisões vieram de uma entrevista no mesmo dia.

O colaborador pode ter **vários centros de custo** (empresa-obra), com **um percentual
para cada um**. O formulário do colaborador mostra o campo Cargo, mas **não há tela para
cadastrar cargos**.

As duas coisas existem na `develop`, mas presas a outras entregas:
- **cargos:** E2 fatia 6, junto com remuneração e reajustes;
- **rateio:** E4 fatia 10, só dentro da empresa do colaborador, soma obrigatória de 100%
  e ligado ao fechamento.

Esta fatia leva para a E1 (`main`, que é a produção) só o cadastro, com as regras abaixo.
As 10 h ficam na E1 sem cobrança à parte (decisão de 26/12/2026).

## Decisões

### Cargos

- **D7d.1 — Só o cadastro de cargos.**
  - **O que entra:** menu "Cargos", com lista, busca, formulário em modal, desativar e excluir.
  - **Exclusão:** só para cargo sem colaboradores.
  - **Campos:** nome, descrição, faixa mínima e faixa máxima, sobre a tabela `cargos`, que já
    existe na `main`. A faixa é só informativa até a E2.
  - **O que fica na E2:** remuneração, reajustes, benefícios padrão e qualificações por cargo.
- **D7d.2 — Permissões.** As permissões `cargo-list`, `cargo-create` e `cargo-edit` são as
  mesmas da `develop`.
  - **RH e Administrador:** as três.
  - **Financeiro e Gestor:** só `cargo-list`.
  - O Colaborador não recebe nenhuma.

### Centros de custo (rateio)

- **D7d.3 — Obras de qualquer empresa.** A **empresa contratante** do colaborador continua
  sendo uma só, e é ela que assina o contrato e recebe a nota. O rateio é só a divisão de
  custo. A escolha da obra mostra "empresa · obra".
- **D7d.4 — Percentual com vigência**, como remuneração e benefícios.
  - **Como muda:** pede "a partir de", encerra as linhas vigentes na véspera e cria as novas.
  - **Mesmo dia:** uma alteração que começa no mesmo dia do rateio vigente o substitui.
  - **Limites da data:** não pode ser anterior à admissão nem ao início do rateio vigente.
  - **Data futura:** não troca a obra principal antes da hora.
- **D7d.5 — A soma das obras vai de 0,01% a 100%.**
  - **Recusas:** obra repetida, percentual fora de 0,01 a 100 e soma acima de 100.
  - **Casas decimais:** duas.
- **D7d.6 — "Fora do UAU".** Quando a soma das obras é menor que 100%, a parte que falta
  aparece numa linha **"Fora do UAU"**, calculada sozinha.
  - **Descrição:** opcional, em texto livre, guardada no rateio (por exemplo "Obra Jardins,
    SPE X"). Não tem vínculo com o UAU.
  - **Com 100%:** a linha não aparece.
- **D7d.7 — Quem paga a parte "Fora do UAU"** (opção A, decidida para a E4 e a E5).
  - **Fechamento (E4):** calcula **100%** do valor do prestador, numa nota só contra a
    empresa contratante.
  - **Custo por obra:** "Fora do UAU" é só a divisão de custo nos relatórios.
  - **Título no UAU (E5):** vai só a parte das obras do UAU. Como apropriar o restante fica
    para a P27.
- **D7d.8 — Obra principal.** O `colaboradores.obra_id` continua existindo e passa a ser
  calculado.
  - **Qual é:** a obra de maior percentual vigente hoje, **entre as obras do sistema**, mesmo
    que o "Fora do UAU" seja maior.
  - **Empate:** a linha cadastrada primeiro.
  - **Uso:** continua servindo a listas, filtros e equipes.
- **D7d.9 — Onde se informa.**
  - **Formulário do colaborador:**
    - "Empresa" vira "Empresa contratante";
    - "Obra" vira "Centro de custo inicial", com as obras ativas de todas as empresas, e cria
      o rateio de 100% nela;
    - continua opcional, porque o colaborador pode estar em pré-admissão;
    - na edição, o campo vira só leitura e aponta para o bloco do detalhe.
  - **Detalhe do colaborador:**
    - bloco "Centros de custo", com o rateio vigente (empresa, obra, %, mais o "Fora do UAU")
      e o histórico (de, até, linhas);
    - botão "Alterar rateio", que abre um modal com as linhas, a soma e o restante em tempo
      real, a descrição do "Fora do UAU" e a data "a partir de".
- **D7d.10 — Quem altera.**
  - **Alterar:** só quem tem `colaborador-edit` (RH e Administrador).
  - **Ver:** quem vê o detalhe do colaborador.
  - **Auditoria:** cada alteração vai para o histórico do colaborador.
- **D7d.11 — Obra inativa: manter e avisar.**
  - **No rateio vigente:** a linha continua válida e mostra "obra inativa" no detalhe.
  - **Em rateio novo:** a obra inativa não aparece para escolha.
  - **Na lista de colaboradores:** mostra a obra principal e "+N" quando há mais de uma.
- **D7d.12 — Início do centro de custo inicial.**
  - **Data de início:** a data de admissão; sem ela, a data do cadastro.
  - **Admissão registrada depois com data anterior** (E3): o primeiro rateio passa a começar
    na admissão.
- **D7d.13 — Dados atuais.** A migration cria, para cada colaborador com `obra_id`, um
  rateio de 100% nessa obra, pela regra da D7d.12. Colaborador sem obra fica sem rateio.

## Modelo

Mudou na implementação (26/12/2026): a parte "Fora do UAU" é uma **linha do próprio rateio,
sem obra**, e não uma tabela separada. Assim as linhas de cada vigência sempre somam 100,
que é o que o fechamento da E4 já espera (obra vazia = "sem obra").

- **`colaborador_obras`:**
  - `colaborador_id`;
  - `obra_id` (nulo = "Fora do UAU");
  - `percentual` decimal(5,2);
  - `descricao` (só na linha "Fora do UAU");
  - `inicio`, `fim` (exclusivo, `TemVigencia`);
  - auditoria.
- **Migration `2026_12_26_100001_create_colaborador_obras_table`:** cria a tabela ou, onde a
  E4 já a criou, só torna a obra opcional e acrescenta a descrição.
- **Permissões na produção:** o `deploy.sh` passa a rodar o `AcessosSeeder` (permissões e
  perfis, só acrescentando). Sem isso, as permissões de cargo não chegariam aos perfis.
- **Obra principal com data futura:** o comando `colaboradores:atualizar-obra-principal`
  roda todo dia às 00:10.

## Tarefas

| # | Tarefa | Arquivos principais |
| --- | --- | --- |
| 1 | Cargos: permissões, controller, rotas, telas e menu | `CargoController`, `resources/views/cargos`, `PermissionSeeder`, `PerfilSeeder`, `config/menu.php` |
| 2 | Migration, models e carga dos dados atuais | `colaborador_obras`, `colaborador_rateios_externos`, `ColaboradorObra` |
| 3 | `DefinirRateioObras` (regras D7d.3 a D7d.8) e o centro de custo inicial em `SalvarColaborador` | `app/Actions/Cadastros` |
| 4 | Formulário, bloco do detalhe, modal e lista | `colaboradores/form`, `colaboradores/show`, `ColaboradorController` |
| 5 | Testes e `PermissoesRotasTest` | `CargoTest`, `CentrosDeCustoTest` |
| 6 | Roteiro de validação (critério 7), `docs/desenvolvimento.md` e manual | `docs/` |
| 7 | Levar para a `develop`: as regras novas valem lá. A `DefinirRateioObras` e o `RateioDoFechamento` da E4 passam a aceitar outras empresas, a soma abaixo de 100% e o "Fora do UAU" no custo por obra | merge `main` → `develop` |

## Testes

- **Cargos:**
  - criar, editar, desativar e excluir;
  - excluir um cargo com colaborador é recusado;
  - permissões por perfil;
  - o formulário do colaborador lista só os cargos ativos.
- **Rateio:**
  - obras de duas empresas;
  - recusas: soma acima de 100, obra repetida e percentual 0;
  - soma de 70% mostra "Fora do UAU" com 30% e a descrição;
  - vigência: a alteração encerra na véspera e mantém o histórico;
  - data anterior ao rateio vigente é recusada;
  - data futura não troca a obra principal;
  - obra principal: a de maior percentual entre as obras do sistema; no empate, a primeira;
  - obra inativa: continua no rateio vigente com aviso, e some da escolha nova;
  - centro de custo inicial: pela admissão e, sem ela, pela data do cadastro;
  - migration dos dados atuais;
  - só `colaborador-edit` altera, e a alteração vai para o histórico.

## Pendências ligadas

- **P25 (rateio):** passa a "parcial". Ficou decidido:
  - percentual fixo com vigência;
  - qualquer empresa;
  - soma até 100% com "Fora do UAU";
  - o RH define os percentuais;
  - o sistema paga 100%.

  Fica aberto se, na E4, o rateio vale também para benefícios e ajustes. O padrão é valer
  para todos os valores.
- **P27 (título no UAU):** continua aberta. Falta decidir como apropriar a parte "Fora do UAU".
