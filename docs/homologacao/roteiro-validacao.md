# Roteiro de validação da Entrega 1 — Gestão de Prestadores

Este roteiro serve para a equipe da ABL PRIME conferir a Entrega 1 no ambiente de
homologação, antes de aprová-la. São 7 critérios, os mesmos combinados no plano da
entrega. Cada um traz os passos na tela, o resultado esperado e um espaço para anotar.

**Endereço:** `https://pessoas.primedp.cloud`. Todas as telas mostram uma faixa amarela
"Ambiente de homologação". Os dados desse ambiente servem para testar e podem ser apagados.

**Usuários:** cada pessoa recebeu um login e uma senha temporária. Troque a senha no
primeiro acesso (menu do seu nome › Meu perfil).

Todos veem o "Dashboard". Além dele:

| Perfil | O que deve ver no menu |
| --- | --- |
| Administrador | Tudo, inclusive Configurações (usuários, perfis, auditoria) |
| RH | Pessoas (com o botão Carregar planilha), Colaboradores, Equipes, Empresas, Obras |
| Gestor | Pessoas, Colaboradores e Equipes (só as equipes que gere), Empresas, Obras |
| Financeiro | Pessoas, Colaboradores, Equipes, Empresas, Obras, Integrações |
| Colaborador | Nada além do Dashboard (o portal do colaborador chega na Entrega 5) |

---

## Critério 1 — Cada pessoa vê só o que o seu perfil permite

**Quem faz:** um usuário de cada perfil e o Administrador.

1. Entre com cada usuário e compare o menu com a tabela acima.
2. Com o Administrador, em Configurações › Perfis, crie o perfil "Auditor de teste" e
   marque só "Ver monitoramento das integrações".
3. Em Configurações › Usuários, crie um usuário com esse perfil e entre com ele.

**Esperado:**
- cada menu bate com a tabela;
- o usuário do perfil novo vê só "Integrações", sem ninguém mexer no sistema;
- quem não tem a permissão e digita o endereço de uma tela direto recebe "acesso negado".

| Resultado | Observação |
| --- | --- |
| ☐ ok ☐ não ok | |

## Critério 2 — Empresas e obras ativas batem com o UAU

**Quem faz:** o Administrador escolhe as empresas e obras; quem conhece o cadastro do UAU
(Financeiro ou Controladoria) confere.

O sistema mostra e sincroniza só as empresas e obras escolhidas. As que já estavam ligadas
a colaboradores já vêm escolhidas.

1. Com o Administrador, em Empresas, clique em "Escolher empresas e obras". Procure 5 empresas
   ativas do UAU, clique em "Usar" em cada uma e marque ao menos 10 obras no total.
2. Em Empresas, procure cada empresa pela razão social ou pelo CNPJ (com ou sem pontos).
   Confira o código, o CNPJ e o número de obras escolhidas. Abra "Detalhes" e confira as obras.
3. Em Obras, filtre pela empresa e procure cada obra pelo código ou pela descrição.
   Confira a descrição e as datas.
4. No cadastro de um colaborador, abra as listas de empresa e de centro de custo.
5. De volta à tela de escolha, tente "Deixar de usar" uma empresa que tem colaborador ativo.

**Esperado:** tudo igual ao UAU. As listas do colaborador mostram só o que foi escolhido. A
empresa com colaborador ativo não sai de uso, e a tela explica por quê. Uma empresa ou obra inativa no UAU aparece com o filtro
"Inativos", e não com "Ativos".

**Observação:** a coluna "Status UAU" mostra o código do status (ex.: "Código 0") até a
ABL PRIME informar o significado de cada código. Depois disso, passa a mostrar o nome.

| Resultado | Observação |
| --- | --- |
| ☐ ok ☐ não ok | |

## Critério 3 — Carga da planilha dos prestadores

**Quem faz:** RH.

1. Em Pessoas, clique em "Carregar planilha" e, na janela que abre, em "Baixar modelo".
2. Preencha com os CPFs e CNPJs dos prestadores atuais: uma linha por prestador, com o
   CPF, o CNPJ ou os dois. Pode usar pontos e traços ou não.
3. Carregue o arquivo. A tela de resultado mostra o andamento e se atualiza sozinha.
4. Quando terminar, confira:
   - a contagem por resultado;
   - a lista "Só com problema".
5. Carregue **o mesmo arquivo** de novo.

**Esperado:**
- cada linha tem um resultado. "Importada" ou "Já existia" quando o UAU tem a pessoa;
  "Não encontrada" quando não tem; "Inativa" quando a pessoa está inativa no UAU;
  "Inválida" quando o CPF/CNPJ tem dígito errado (essa linha nem é consultada);
- linhas com CPF e CNPJ das duas pessoas criam um vínculo, que aparece no detalhe da
  pessoa física ("Pessoa jurídica vinculada") e da jurídica ("Pessoa física vinculada");
- na segunda carga, tudo vira "Já existia" e nada é duplicado.
- as pessoas carregadas aparecem na tela Pessoas, físicas e jurídicas na mesma lista;
- se a carga falhar ou ficar parada, a tela dela mostra o motivo e o botão "Reprocessar",
  que continua de onde parou.

| Resultado | Observação |
| --- | --- |
| ☐ ok ☐ não ok | |

## Critério 4 — Uma pessoa alterada no UAU aparece alterada no sistema

**Quem faz:** RH (no UAU) e Financeiro (no sistema).

1. No UAU de homologação, altere o e-mail ou o telefone de uma pessoa que já está no sistema.
2. No sistema, com o Financeiro, em Integrações, clique em "Sincronizar agora".
3. Acompanhe o quadro "Sincronizações" até "Concluída". As consultas de pessoas continuam
   por alguns minutos depois disso e aparecem na lista abaixo do quadro.
4. Em Pessoas, busque a pessoa e clique em Detalhes.

**Esperado:**
- o dado alterado aparece no detalhe;
- sem clicar no botão, a alteração aparece no dia seguinte, depois da sincronização automática das 05:00;
- clicar duas vezes seguidas em "Sincronizar agora" mostra o aviso de que já há uma em andamento.

| Resultado | Observação |
| --- | --- |
| ☐ ok ☐ não ok | |

## Critério 5 — Uma falha aparece no monitoramento e se resolve sozinha

**Quem faz:** a equipe técnica simula a falha; o Financeiro acompanha.

1. A equipe técnica deixa o UAU inacessível para o sistema por alguns minutos (por exemplo,
   com um endereço errado na configuração) e dispara uma sincronização.
2. O Financeiro olha o sino no topo da tela e a tela Integrações com o filtro "Erro sem solução".
3. A equipe técnica desfaz a falha.
4. Espere a próxima tentativa automática (1 a 5 minutos) ou use "Reprocessar" na linha da falha.

**Esperado:**
- durante a falha, o sino mostra o número de falhas e a lista mostra cada uma, com o detalhe do erro;
- depois da nova tentativa, a falha passa a "Erro resolvido", sai do sino, e os dados ficam corretos.

| Resultado | Observação |
| --- | --- |
| ☐ ok ☐ não ok | |

## Critério 6 — Recuperação de senha por e-mail

**Quem faz:** qualquer usuário.

1. Na tela de login, clique em "Esqueci minha senha" e informe o seu e-mail.
2. Abra o e-mail recebido e use o link para criar uma senha nova (pelo menos 8 caracteres, com letras e números).
3. Entre com a senha nova.

**Esperado:**
- o e-mail chega em poucos minutos, na caixa de entrada (não no spam);
- a senha nova funciona;
- uma senha só com números, como 12345678, é recusada.

| Resultado | Observação |
| --- | --- |
| ☐ ok ☐ não ok | |

## Critério 7 — Cadastro de pessoas, equipes e colaboradores

**Quem faz:** RH; depois um Gestor.

1. Em Pessoas, abra uma pessoa física trazida do UAU e edite o telefone.
2. Clique em "Nova pessoa física" e busque, um de cada vez:
   - o CPF de uma pessoa que existe no UAU e ainda não está no sistema;
   - um CPF que não existe no UAU, e complete esse cadastro com dados bancários;
   - o CPF de uma pessoa que já está no sistema.
3. Em Pessoas, filtre o tipo "Pessoas jurídicas", abra uma PJ e defina a pessoa física responsável.
4. Em Cargos, cadastre o cargo "Encarregado de teste".
5. Em Equipes, crie a equipe "Equipe de teste" e defina um gestor (um usuário com o perfil Gestor).
6. Em Colaboradores, clique em "Novo colaborador": escolha a pessoa física, a PJ pela qual
   ela presta serviço (o formulário sugere as PJs da carga da planilha), o cargo
   "Encarregado de teste", a empresa contratante e o centro de custo inicial.
7. No detalhe do colaborador, em Centros de custo, clique em "Alterar rateio": ponha 50% na
   obra inicial e 30% numa obra de **outra** empresa. Tente salvar sem a empresa da parte fora
   do UAU; depois busque-a por nome ou CNPJ, escolha-a e salve a partir de hoje. Se ela não
   aparecer, traga-a antes do UAU pela tela Pessoas.
8. No detalhe do colaborador, em Equipes, inclua-o na "Equipe de teste" a partir de hoje.
9. Entre com o Gestor da equipe e abra Colaboradores.

**Esperado:**
- o cadastro novo começa pela busca do CPF, antes de qualquer outro campo:
  - a pessoa que existe no UAU é trazida e salva no sistema, e abre a edição para completar;
  - o CPF que não existe no UAU abre o cadastro em branco, com o CPF preenchido;
  - o CPF que já está no sistema abre a pessoa existente, sem duplicar;
- as alterações aparecem no histórico da pessoa e do colaborador;
- o colaborador nasce em "pré-admissão" (a admissão completa, com contrato, chega na Entrega 3);
- o cargo cadastrado aparece no formulário do colaborador, e um cargo desativado não aparece;
- o centro de custo inicial lista só as obras da empresa contratante escolhida;
- no rateio, cada linha lista só as obras da empresa daquela linha;
- as listas de empresa e de obra têm campo de busca;
- o rateio mostra as duas obras e uma linha "Fora do UAU" com 20% e a empresa escolhida;
- sem a empresa da parte fora do UAU, o rateio não é salvo; com 100% nas obras, o campo some;
- uma soma acima de 100% ou uma obra repetida é recusada com aviso;
- a lista de colaboradores mostra a obra principal (a de maior percentual) com "(+1)";
- a mesma pessoa física não abre um segundo colaborador enquanto o primeiro está aberto;
- o Gestor vê só os colaboradores das equipes que gere.

| Resultado | Observação |
| --- | --- |
| ☐ ok ☐ não ok | |

---

## Critério 8 — Alteração de pessoa gravada no UAU

**Quem faz:** RH, com alguém que confira no UAU.
**Antes:** `UAU_GRAVAR_PESSOAS=true` no `.env` da VPS, seguido de `php artisan optimize` e
`php artisan horizon:terminate`. Escolha uma PF trazida do UAU, que não tenha acesso ao UAU Web,
e anote no UAU o e-mail, os telefones e os endereços dela.

1. Em Pessoas, abra essa PF e troque o e-mail. Ela fica como "Envio ao UAU pendente".
2. Em Integrações, clique em "Sincronizar agora" (ou espere a sincronização das 05:00), aguarde
   que ela termine e abra a pessoa de novo.
3. No UAU, confira o cadastro da pessoa.
4. No sistema, volte o e-mail ao que era e confira o UAU de novo.

**Esperado:**
- até a sincronização, nada muda no UAU; depois dela, a pessoa mostra "Sincronizada com o UAU";
- no UAU mudou só o e-mail; telefones, endereços de cobrança e comercial, dados da pessoa
  física e situação continuam iguais;
- no UAU, o usuário da alteração é o login da API;
- uma pessoa com acesso ao UAU Web não é gravada: mostra o erro com a explicação.

| Resultado | Observação |
| --- | --- |
| ☐ ok ☐ não ok | |

---

## O que não faz parte desta entrega

Para não ser anotado como defeito:

- **No UAU, só pessoas são gravadas** (critério 8), e só com `UAU_GRAVAR_PESSOAS=true`. Títulos
  a pagar chegam na Entrega 5. A inclusão de uma pessoa nova no UAU não foi testada no UAU real
  (a API não apaga pessoas): acompanhe o primeiro caso.
- **Sem aviso instantâneo do UAU.** O UAU da ABL PRIME não avisa o sistema quando algo muda
  (não oferece webhook). Por isso há a sincronização diária às 05:00 e o botão "Sincronizar agora".
- **A obra faz o papel de centro de custo.**
- **A consulta do CNPJ na Receita chega na Entrega 2.** A busca da pessoa no UAU pelo CPF/CNPJ
  já está nesta entrega (critério 7).
- **Empresas e obras são só de consulta**: vêm do UAU.
- **Chegam na Entrega 2:** cargos e remuneração (o cargo do colaborador é opcional até lá),
  documentos com validade e qualificações.

## Aprovação

| | Nome | Data | Assinatura |
| --- | --- | --- | --- |
| ABL PRIME | | | |
| Desenvolvimento | | | |
