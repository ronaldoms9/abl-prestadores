# Entrega 2 · Fatia 4 — Gravação de pessoas no UAU (E2-6)

Detalha a fatia 4 do [plano da Entrega 2](entrega-2-cadastros.md). A busca no início do cadastro, que veio antes, está em [entrega-2-fatia-4a-busca-uau.md](entrega-2-fatia-4a-busca-uau.md).

**Situação em 2026-12-11.** A API do UAU foi liberada em 2026-12-10, mas a P36 continua aberta: não sabemos se a base é de homologação, se podemos gravar nela e quais campos são obrigatórios. Por isso a fatia é feita inteira contra o UAU simulado. O envio de verdade fica atrás de uma chave no `.env`, **desligada**, e nenhum teste chama a API real.

## O contrato (Swagger lido em 2026-12-11)

Fonte: `{host}/uauAPI/1.0/swagger`, a mesma da E1. Foi lida só a documentação; nenhum endpoint foi chamado.

`POST Pessoas/GravarPessoa` "insere ou altera pessoa física ou jurídica". Com `cod_pes = 0`, inclui; com o código, altera.

| Bloco | Campos que enviamos | Obrigatórios no Swagger |
| --- | --- | --- |
| `info_pes` | `cod_pes`, `nome_pes`, `tipo_pes` (0 PF, 1 PJ), `cpf_pes`, `dtnasc_pes`, `email_pes`, `nomefant_pes`, `inscrmunic_pes`, `inscrest_pes`, `intext_pes` (2 externo), `status_pes` (2 confirmado), `atinat_pes` (0 ativo, 1 inativo), `usrcad_pes`, `usralt_pes` (só na alteração), `cadastradoprefeituragyn_pes` e `habilitadoriscosacado_pes` (`false`) | `cod_pes`, `nome_pes`, `tipo_pes`, `usrcad_pes`, `status_pes`, `atinat_pes`, `cadastradoprefeituragyn_pes`, `habilitadoriscosacado_pes` |
| `info_pesfis` (só PF) | `cod_pf` = `cod_pes` | `cod_pf` |
| `infopes_jur` (só PJ) | `cod_pj` = `cod_pes` | `cod_pj` |
| `info_pesendereco_principal` | `CodPes_pend`, `Tipo_pend` 0, `Endereco_pend`, `NumEnd_pend`, `ComplEndereco_pend`, `Bairro_pend`, `Cidade_pend`, `UF_pend`, `CEP_pend` | `CodPes_pend`, `Tipo_pend` |
| `dspes_tel_json` | Texto JSON no formato antigo do UAU: a primeira linha descreve a estrutura, as seguintes são os telefones | — |
| raiz | `nao_validar_campos_obrigatorios: false` | `info_pes` |

- A resposta 200 é `{CodigoPessoa, Sucesso, Mensagem, CampoValidado, Tipo}`. `Sucesso: false` é recusa. 400 e 500 seguem o `ResponseHandler` da E1.
- **Nunca vão ao UAU:** `login_pes` e `senha_pes` (acesso ao UAU Web), dados bancários, regime tributário, responsável da PJ, documentos.
- O UAU valida o formato do e-mail, cidade e UF quando informados e, conforme a configuração da base, o tamanho do endereço. Essas recusas voltam em `Mensagem` e aparecem na tela da pessoa.

## Decisões

**D4.1 — Duas chaves.**
- `UAU_FAKE=true` (já existe): o simulado aceita a gravação, e todo o fluxo roda em desenvolvimento e nos testes.
- `UAU_GRAVAR_PESSOAS` (nova, padrão `false`): com o cliente real, só grava se estiver ligada. Desligada, a pessoa fica "pendente" e o job não chama o UAU, nem para consultar.
- Ligar a chave é decisão da ABL PRIME depois da P36. Depois disso, `uau:enviar-pessoas` despacha as pendentes.

**D4.2 — Situação do envio na própria pessoa.** Colunas novas em `pessoas_fisicas` e `pessoas_juridicas`:

| Coluna | Para quê |
| --- | --- |
| `uau_envio` | `pendente`, `sincronizada`, `erro`, `conflito`; nulo = nunca passou pelo envio |
| `uau_envio_erro` | Mensagem do último erro, para a tela |
| `uau_retrato` | json com os campos enviados ao UAU como estavam na última sincronização (envio ou importação) |
| `uau_conflito` | json com os dois lados do conflito, campo a campo |

**D4.3 — Quando enviar.** `SalvarPessoaFisica` e `SalvarPessoaJuridica` marcam `pendente` e despacham `EnviarPessoaUauJob` depois do commit, só se a pessoa é nova ou mudou um campo que vai ao UAU. Dados bancários, responsável e regime tributário não disparam envio.

**D4.4 — O job lê a pessoa na hora.**
- Fila `uau`, único por pessoa: dois saves seguidos viram um envio, com o estado mais recente.
- 4 tentativas com o backoff da E1.
- `UauIndisponivel` tenta de novo. `UauRejeitou` vira `erro` na hora, sem nova tentativa.
- Esgotadas as tentativas, também vira `erro`.
- Chave de idempotência: `pessoa:{tipo}:{id}:{updated_at}`.

**D4.5 — Algoritmo do envio.**

1. A pessoa foi excluída: nada a fazer. A chave está desligada e o cliente é o real: fica `pendente`.
2. Consulta o UAU pelo documento.
3. **O UAU não tem a pessoa:**
   - sem `uau_codigo`, inclui (`cod_pes = 0`), guarda o código devolvido, o retrato e marca `sincronizada`;
   - com `uau_codigo`, marca `erro` ("o UAU não encontra mais esta pessoa pelo CPF/CNPJ") e não inclui outra.
4. **O UAU tem a pessoa:**
   - o código lá é diferente do local: `erro`;
   - a pessoa foi criada só aqui (sem `uau_codigo`) e já existe no UAU: `conflito`. O RH escolhe qual lado vale;
   - o UAU mudou depois da última sincronização (D4.6): `conflito`, sem enviar;
   - os campos já são iguais: só marca `sincronizada` e renova o retrato;
   - senão, altera (`cod_pes` = código), renova o retrato e marca `sincronizada`.

   Consultar antes de incluir é o que dá a idempotência. Se uma inclusão der timeout depois de gravar, a nova tentativa encontra a pessoa e não inclui outra.

**D4.6 — Como se detecta que o UAU mudou.** Compara os campos que enviamos, já normalizados, com o retrato da última sincronização:
- algum campo do UAU difere do retrato: o UAU mudou;
- sem retrato (pessoa importada antes desta fatia): vale `dataDeAlteracao` do UAU, posterior ao `uau_alterado_em` local;
- sem nenhum dos dois: não há como saber, e o envio segue.

A importação passa a gravar o retrato e o `uau_alterado_em`. Assim, depois de uma conciliação diária, toda pessoa vinda do UAU tem retrato.

**D4.7 — Resolver o conflito não chama o UAU na tela.** Os dois lados já estão em `uau_conflito`.
- **"Usar o do sistema":** o retrato passa a ser o lado do UAU e o envio é refeito. Se o UAU mudou de novo nesse meio tempo, abre outro conflito.
- **"Usar o do UAU":** os campos do UAU são gravados na pessoa, com auditoria, e ela fica `sincronizada`.

Ambos exigem `pessoa-edit` e ficam na auditoria.

**D4.8 — A conciliação diária respeita envio pendente.** `ImportarPessoa` não sobrescreve a pessoa com envio `pendente`, `erro` ou `conflito`, e devolve o resultado novo `EnvioPendente`. Ela só consulta o UAU. Uma pessoa sem envio pendente segue a regra da E1.

**D4.9 — `usrcad_pes`.** É o usuário do UAU registrado como autor do cadastro: `UAU_USUARIO_CADASTRO`, por padrão o `UAU_LOGIN`. Confirmar com a ABL PRIME (P36).

**D4.10 — Log.** `integracao_logs` ganha a operação `gravar-pessoa`, com direção `saida`. O payload vai sem senha e sem token, pelo `Sanitizador` de sempre; `senha_pes` e `login_pes` entram na lista de campos ocultos por garantia.

## Telas

- **Detalhe da PF e da PJ:** um selo ao lado do código do UAU (sincronizada, pendente, erro, conflito).
  - Com erro, mostra a mensagem e o botão "Enviar de novo" (`pessoa-edit`).
  - Com a chave desligada, o selo pendente explica que a gravação no UAU ainda não foi ligada.
  - Com conflito, mostra uma tabela campo a campo (sistema × UAU) e os dois botões.
- **Listas de PF e PJ:** o aviso deixa de dizer que a gravação "não está ligada" quando ela estiver.

Rotas, todas `permission:pessoa-edit`:
- `POST pessoas/uau/{cadastro}/{id}/enviar` (`pessoa-uau.enviar`);
- `POST pessoas/uau/{cadastro}/{id}/conflito` (`pessoa-uau.conflito`), com `lado=sistema|uau`.

## Arquivos

- `config/uau.php`: `gravar_pessoas`, `usuario_cadastro`; `login_pes`, `senha_pes` em `campos_ocultos`.
- Migration: as quatro colunas da D4.2 nas duas tabelas.
- `OperacaoUau::GravarPessoa` + `direcao()`; `RegistroIntegracao` usa a direção da operação.
- `UauGateway::gravarPessoa(array $corpo): int`, no cliente real e no simulado. O simulado guarda a pessoa gravada no cache, e a consulta seguinte a encontra.
- `Mappers/PessoaUauPayload`: model → corpo do `GravarPessoa`; `PessoaMapper::camposEnviados()` para o retrato.
- `App\Actions\Uau\EnviarPessoa` (o algoritmo da D4.5) e `App\Integrations\Uau\Jobs\EnviarPessoaUauJob`.
- `App\Actions\Cadastros\ResolverConflitoUau`.
- `PessoaUauController` (enviar e conflito), partial `cadastros/_envio-uau.blade.php`.
- Comando `uau:enviar-pessoas` (pendentes e com erro).

## Testes

Todos com o UAU simulado ou `Http::fake`, sem chamada real.

- Payload: PF e PJ, inclusão e alteração, telefone no formato antigo, campos que nunca vão.
- Cliente real com `Http::fake`: rota, corpo, `Sucesso: false` vira `UauRejeitou` com log de erro, código devolvido.
- Envio:
  - inclui;
  - altera;
  - não duplica na retentativa depois de um timeout;
  - para em conflito;
  - sem mudança não grava;
  - criada aqui e já existente no UAU vira conflito;
  - chave desligada não chama o UAU.
- Save dispara o job só quando muda campo enviado.
- Conciliação não sobrescreve pessoa com envio pendente.
- Resolver conflito pelos dois lados.
- Rotas novas no `PermissoesRotasTest`.

## Fora desta fatia

- Teste contra o UAU real: depende da P36 e da chave ligada, no roteiro de homologação.
- Telefones além do principal, endereços de cobrança e comercial, documentos (RG etc.) e contas bancárias no UAU.
