# E1, fatia 7j: obras da empresa escolhida e select2

## Contexto

Pedido do cliente (12/2026): no cadastro do colaborador, ao escolher a empresa, só devem aparecer as obras dela, em todos os lugares em que empresa e obra aparecem juntas. Essas listas passam a ter busca (select2).

## Decisões

- **D7j.1 Centro de custo inicial.** Lista só as obras da empresa contratante. Sem empresa escolhida, o campo fica desabilitado. Trocar a empresa limpa a obra. A regra vale também no servidor. Substitui, só para o centro de custo inicial, a D7d.3.
- **D7j.2 Rateio.** Cada linha tem empresa e obra, e a obra é filtrada pela empresa da linha. Linhas de empresas diferentes continuam permitidas (D7d.3). A empresa da linha não é gravada: ela já vem da obra.
- **D7j.3 Cadastros antigos.** Colaborador sem rateio cuja obra é de outra empresa, ou que está sem empresa, continua salvando enquanto a empresa e a obra não mudarem.
- **D7j.4 select2.** Nas listas de empresa e de obra do formulário, do rateio e do filtro da tela Obras. Usa o select2 que já está no repositório, com o tema do Bootstrap 5.

Não mudam: modelo de dados, soma e vigência do rateio, obra principal, empresa da parte fora do UAU e permissões.

## Tarefas

1. Plano (este arquivo).
2. `requests.js` (`iniciarSelect2`, `filtrarObrasPorEmpresa`), layout, formulário, rateio, filtro de Obras, `SalvarColaborador` e testes.
3. `docs/desenvolvimento.md` e roteiro de validação (critério 7).
4. Na `develop`, depois do merge: calendário de férias, feriados e notas têm lista de obra sem empresa; avaliar o select2 e o filtro nelas.
