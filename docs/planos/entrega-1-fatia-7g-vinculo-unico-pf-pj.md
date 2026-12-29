# E1, fatia 7g: vínculo único entre PF e PJ no detalhe da pessoa

Pedido do cliente (12/2026): o detalhe da pessoa física separa "Pessoas jurídicas sugeridas" (planilha) de "Responsável pelas pessoas jurídicas" (vínculo manual), e a separação confunde. Fica um campo só, seja qual for a origem, e o vínculo manual aparece também na pessoa jurídica.

## Como era

A PJ mostrava o responsável no topo e, abaixo, "Pessoas físicas sugeridas: Nenhuma", o que parecia dizer que não havia vínculo.

## Decisões

- **D7g.1** A PF tem a seção "Pessoa jurídica vinculada" e a PJ, a seção "Pessoa física vinculada". Elas juntam `vinculos_sugeridos` e `pessoa_juridica_responsaveis`. A linha "Responsável" do topo da PJ sai.
- **D7g.2** Quem é responsável vigente traz "Responsável desde dd/mm/aaaa". O vínculo só da planilha não traz marca de origem.
- **D7g.3** A mesma pessoa nas duas origens aparece uma vez, com a marca. Responsáveis vêm primeiro; depois, ordem alfabética.
- **D7g.4** Responsável encerrado, vínculo descartado e pessoa excluída não contam. Um responsável encerrado que também veio da planilha continua na lista, sem a marca.
- **D7g.5** É só exibição: o vínculo da planilha não vira responsável, e nada muda no banco, na importação ou no UAU.
- **D7g.6** O vínculo do cadastro de colaborador fica fora, por decisão do usuário.

## Tarefas

1. Plano (este arquivo).
2. `pessoasJuridicasVinculadas()` e `pessoasFisicasVinculadas()` nos modelos, as duas telas, a parcial `_vinculos`, o roteiro de validação e os testes.
