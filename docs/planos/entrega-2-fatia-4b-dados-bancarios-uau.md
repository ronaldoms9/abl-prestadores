# Entrega 2, Fatia 4b — Dados bancários e chaves PIX no UAU (importação e envio)

Traz contas bancárias e chaves PIX do UAU na importação de PF e PJ e envia ao UAU as inclusões, alterações de padrão e exclusões feitas no sistema.

## Contrato do UAU (Swagger v1.0 da ABL PRIME, lido em 2026-12-29)

### Contas bancárias
- **Leitura:** já vem no campo `dadosBancarios` de `POST Pessoas/ConsultarDadosPessoaPorCpfCnpjEStatus` (`UAUApi.Models.Pessoa.PessoaBanco`):
  - `banco` (`int32`), `agencia` (`string`), `conta` (`string`), `tipo` (`int32`: `0` Corrente, `1` Poupança, `2` FGTS, `3` Salário), `padrao` (`bool`).
- **Gravar (incluir/atualizar):** `POST Pessoas/GravarContaBancaria`
  - Corpo: `{codigoPessoa, banco, agencia, conta, tipo, padrao}`.
- **Alterar padrão:** `POST Pessoas/AlterarContaPadrao`
  - Corpo: `{CodigoPessoa, CodigoBanco, Agencia, Conta}`.
- **Excluir:** `POST Pessoas/ExcluirBancoEContaPorChave`
  - Corpo: `{codigoPessoa, banco, agencia, conta}`.

### Chaves PIX
- **Leitura:** `GET ChavePix/Pessoas/Consultar/{cpfCnpj}` → lista de `{chavePix, tipoChavePix, chavePixPadrao, ativoInativo}`.
  - `tipoChavePix`: `0` CPF/CNPJ, `1` Celular, `2` E-mail, `3` Chave aleatória.
  - `chavePixPadrao`: `0` Sim, `1` Não.
  - `ativoInativo`: `0` Ativo, `1` Inativo.
- **Cadastrar:** `POST ChavePix/Pessoas/Cadastrar` (`{cpfCnpj, chavePix, tipoChavePix, chavePixPadrao, ativoInativo}`).
- **Atualizar:** `POST ChavePix/Pessoas/Atualizar` (mesmo corpo).
- **Deletar:** `POST ChavePix/Pessoas/Deletar` (`{cpfCnpj, chavePix, tipoChavePix}`).

## Decisões

- **D4b.1 — Chave PIX ligada à pessoa (`chaves_pix`), como no UAU.** Nova tabela `chaves_pix` (morph `pessoa` em PF e PJ) com `tipo`, `chave`, `principal`, `ativo` e `auditoria()`. A migration transfere chaves PIX existentes de `dados_bancarios` para `chaves_pix` e remove `tipo_chave_pix` e `chave_pix` de `dados_bancarios`.
- **D4b.2 — Tipos de conta iguais ao UAU.** `TipoContaBancaria` passa a ter exatamente os 4 casos do UAU (`corrente` = 0, `poupanca` = 1, `fgts` = 2, `salario` = 3). A migration converte eventuais registros `pagamento` existentes para `corrente`.
- **D4b.3 — Lista oficial de bancos FEBRABAN (`App\Support\Bancos`).** Na importação, o código numérico do UAU é traduzido para `"CCC - Nome"` (ou `"CCC"` com 3 dígitos se fora da lista). No formulário, o campo Banco usa seletor com a lista oficial (preservando eventual valor antigo na edição). No envio ao UAU, extrai o código inteiro inicial.
- **D4b.4 — Resiliência na consulta de PIX.** Se `GET ChavePix/Pessoas/Consultar/{cpfCnpj}` falhar (ex.: 403/404/500/rede), a importação da pessoa e das contas bancárias **não falha**: registra o erro em `integracao_logs` e preserva as chaves PIX locais atuais.
- **D4b.5 — Espelhamento bidirecional sob `UAU_GRAVAR_PESSOAS`.**
  - Alterar contas bancárias ou chaves PIX em `SalvarPessoaFisica` / `SalvarPessoaJuridica` marca `uau_envio = Pendente` (mesma regra dos demais campos que vão ao UAU).
  - Na importação (`ImportarPessoa`), quando a pessoa não aguarda envio (`!aguardaEnvioUau()`), substitui contas bancárias e chaves PIX locais pelas do UAU (quando a consulta de PIX obteve resposta válida).
  - No envio (`EnviarPessoa`), após garantir que a pessoa existe no UAU (`uau_codigo` preenchido), sincroniza contas bancárias (inclui novas/alteradas, ajusta conta padrão, exclui removidas) e chaves PIX (cadastra novas, atualiza padrão/status, exclui removidas) comparando o estado local com o estado remoto atual no UAU.
- **D4b.6 — LGPD e auditoria.** `config('uau.campos_ocultos')` passa a ocultar também `chavepix`, `chavespix`, `conta`, `agencia`, `banco`, `codigobanco` em `integracao_logs` (além de `dadosbancarios`). A auditoria registra apenas quantidade de contas (`pessoa-dados-bancarios-alterados`) e quantidade de chaves PIX (`pessoa-chaves-pix-alteradas`), nunca números nem chaves.

## Passos

1. Migration (`chaves_pix`, migração de dados de `dados_bancarios`, remoção das colunas PIX de `dados_bancarios`, conversão de `pagamento` → `corrente`), `ChavePix` model + factory, `TipoContaBancaria` + `TipoChavePix` (conversão UAU), `App\Support\Bancos`, `Auditoria`.
2. DTOs (`ContaBancariaUau`, `ChavePixUau`, `PessoaUau`), `OperacaoUau`, `UauGateway`, `UauClient` (suporte a `GET` e novos endpoints), `FakeUauClient`, `config/uau.php`, fixtures.
3. Ações: `SincronizarDadosBancarios`, `SincronizarChavesPix`, `ImportarPessoa`, `EnviarPessoa`, `SalvarPessoaFisica`, `SalvarPessoaJuridica`.
4. Validação (`RegrasCadastro`), controllers (`PessoaFisicaController`, `PessoaJuridicaController`), views (`_form-bancos`, `_bancos`, `_form-chaves-pix`, `_chaves-pix`, `form`/`show` de PF e PJ) e `DemoSeeder`.
5. Testes unitários e de feature + `vendor/bin/phpunit` + `migrate:fresh --seed` em SQLite e MySQL.
