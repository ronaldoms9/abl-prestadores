# E1 · Fatia 7c — Busca no UAU no início do cadastro, levada para a E1

Pedido do usuário em 26/12/2026: o cadastro de PF e PJ deve, antes de tudo, consultar se o
CPF/CNPJ já existe no UAU e, se existir, trazer a pessoa e salvar. Isso já existe como a
fatia 4a da E2 (item E2-2, [plano](entrega-2-fatia-4a-busca-uau.md)), mas só na `develop`.
A VPS, que será a produção, roda a `main`. Esta fatia leva a E2-2 para a `main` **como está**,
decisão de 26/12/2026: o passo do documento antes do formulário, e não uma lupa dentro dele.
Assim, ninguém preenche o cadastro antes de saber se a pessoa existe.

## Decisões

- **D7c.1 — Um cherry-pick do commit da E2-2** (`704abe6`), sem mudar o comportamento.
- **D7c.2 — Os controllers de PF e PJ ficam como na `main`** (sem `index`, fatia 7b). Só o
  `form` recebe `?documento=` e `?uau=` (D4a.5). A tela Pessoas já aponta "Nova pessoa
  física/jurídica" para `busca-uau.form` quando a rota existe (`PessoaController::rotasNovo`).
- **D7c.3 — Fica de fora o que a `main` não tem:** o `MatrizDePermissoesTest` (E6) e a rota
  `pessoa-juridica.consultar-cnpj` (consulta na Receita, E2).
- **D7c.4 — Fila `uau-busca` no Horizon.** Ela entra no `config/horizon.php`. Na VPS, o
  `deploy.sh` já roda `horizon:terminate`, que recarrega a configuração.
- **D7c.5 — Roteiro de validação:** o critério 7 passa a testar a busca, e ela sai de "O que
  não faz parte desta entrega".

## Testes

Os da E2-2 (`tests/Feature/Cadastros/BuscaUauTest.php`), com a lista apontando para a tela
Pessoas (`pessoa.index`), e as três rotas no `PermissoesRotasTest`.

## Horas

2 h de transporte e ajuste. A busca em si já está contada na E2 (dentro da E2-6).
