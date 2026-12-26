# E1, fatia 7e: gravação de pessoas no UAU na E1

Pedido de 26/12/2026: a gravação de PF e PJ no UAU (E2-6, pronta só no simulado) entra agora na `main`, que é a produção. Antes, ela foi testada no UAU real com uma pessoa só, o CPF 039.550.721-93 (código 18910), por decisão do usuário. Os testes mostraram que o envio da E2-6 precisa mudar.

## Respostas da P36 (26/12/2026)

| Pergunta | Resposta |
| --- | --- |
| A base do UAU é de homologação? | Não, é de produção, e pode ser alterada. |
| Campos obrigatórios na inclusão | Usar tudo o que a API permitir. |
| Autor do cadastro (`usrcad_pes`/`usralt_pes`) | O usuário de login na API. |
| Telefones: substituir ou acrescentar? | Substituir (confirmado no teste). |
| Limite do endereço | Não se sabe. |
| Títulos (E5) | Ficam em aberto. |

O UAU segue por http (P1): a decisão é continuar assim por enquanto.

## O que o teste real mostrou

O teste foi feito com scripts fora do sistema, que não ficam no repositório. O passo a passo:

1. Cópia completa do cadastro, só com consultas.
2. Espelho.
3. Alteração de e-mail e telefone.
4. Troca do telefone.
5. Restauração.

Depois de cada passo, o cadastro foi relido e comparado com a cópia.

- **A validação do UAU quebra num cadastro que já existe.** Com `nao_validar_campos_obrigatorios = false`:
  - quando o sexo da PF está vazio, a resposta é HTTP 500 ("Nullable object must have a value");
  - com o bloco da PF enviado, a nação BRA sem UF de nascimento é recusada.
  - O envio da E2-6 cairia no primeiro caso em toda PF sem sexo.
- **Sem a validação, o UAU exige a data de alteração** (`dataalt_pes`).
- **Os dados da PF ficam intactos quando o bloco `info_pesfis` não vai no envio.** Estado civil, nação e correspondência continuaram iguais.
- **Os telefones são substituídos.** O UAU guarda a lista enviada e apaga os outros.
- **Texto vazio vira nulo.** E-mail, site, inscrições e login vazios voltam como nulo.
- **O login do UAU Web que não é enviado é apagado.** Neste cadastro ele já estava vazio.
- **"Sucesso: false" vem com HTTP 200.** O cliente da E2-6 já trata isso como recusa.
- **A auditoria do UAU não volta.** A data de alteração e o usuário de alteração (ISFPJ) ficam no cadastro.

Resultado final: o cadastro voltou ao que era, menos a auditoria e o vazio que virou nulo.

## Decisões

- **D7e.1** A E2-6 entra na `main` como está (cherry-pick de 98549e4) e recebe os ajustes abaixo. A chave `UAU_GRAVAR_PESSOAS` continua desligada por padrão: quem liga é o usuário, no `.env` da VPS.
- **D7e.2** **Alteração lê e devolve.** Antes de alterar, o envio lê o cadastro do UAU pelo código:
  - `ConsultarPessoaPorChave`;
  - `ConsultarEnderecoPessoasPorChave` dos tipos 0, 1 e 2;
  - `ConsultarTelefonePesPorChave`.

  Os nomes dos campos dessas consultas são os mesmos da gravação. O corpo enviado é o cadastro do UAU com só os campos do sistema trocados. Isso cumpre o "usar tudo o que a API permitir" sem apagar o que o sistema não conhece.
- **D7e.3** **Campos do sistema.** Na PF: nome, nascimento, e-mail, telefone, endereço principal e situação. Na PJ: também nome fantasia e as inscrições. Um campo vazio no sistema vai como texto vazio e limpa o campo no UAU. O nascimento vazio não é enviado, e o UAU mantém o que tem.
- **D7e.4** **A validação do UAU fica desligada** (`nao_validar_campos_obrigatorios = true`), com `dataalt_pes` igual a agora. Nome e CPF/CNPJ já são obrigatórios nos formulários do sistema.
- **D7e.5** **Os blocos da PF e da PJ** (`info_pesfis`, `infopes_jur`) **não vão na alteração.** Na inclusão, vão só com o código 0, como na E2-6.
- **D7e.6** **O status vem do UAU.** Na alteração, `status_pes`, `intext_pes`, `usrcad_pes`, `dtcad_pes` e os demais campos vêm do cadastro lido. `usralt_pes` é o login da API em maiúsculas.
- **D7e.7** **Telefones:** são enviados os telefones do UAU, menos o que o sistema tinha sincronizado antes (o `telefone` do retrato), mais o telefone do sistema como principal. Se o telefone não mudou, a lista enviada é a mesma do UAU.
- **D7e.8** **Endereços:**
  - O principal (tipo 0) é o do UAU com o endereço do sistema por cima.
  - Os códigos de cidade, bairro e logradouro do UAU só são mantidos quando cidade, bairro e logradouro não mudaram.
  - Os endereços de cobrança (tipo 1) e comercial (tipo 2) vão como foram lidos, quando não estão vazios.
- **D7e.9** **Quem tem acesso ao UAU Web não é enviado.** Se o cadastro tem `Login_pes`, o envio fica com erro e um aviso. O UAU apaga o login que não vai no corpo, e reenviar a senha lida é arriscado: ela pode vir cifrada, e o log não pode guardar a senha.
- **D7e.10** **A inclusão** (pessoa que não existe no UAU) usa o corpo da E2-6, com a validação desligada e `dataalt_pes`. **Ela não foi testada no UAU real:** testar cria uma pessoa que a API não permite apagar. Fica para o primeiro caso real, acompanhado.
- **D7e.11** **A PJ não foi testada no UAU real.** As regras são as mesmas da PF, por analogia.

## Tarefas

1. Cherry-pick da E2-6 para a `main`. Os conflitos com a 6b e a 7c foram resolvidos, e o simulado ficou sem as partes da E5.
2. Novo `UauGateway::cadastroParaGravar(int $codigo)`, no cliente real e no simulado, com testes.
3. `PessoaUauPayload::corpo` recebe o cadastro lido e o retrato anterior, e aplica as regras D7e.2 a D7e.10. `EnviarPessoa` lê o cadastro antes de alterar e aplica a D7e.9. Testes do corpo e do envio.
4. Roteiro de validação e `docs/desenvolvimento.md`: como ligar a chave e o que conferir no primeiro envio.

## Riscos

- O `GravarPessoa` "vai ser descontinuado" (Swagger). Se o UAU tirar o método, a gravação para.
- O http (P1): o corpo leva dados pessoais e trafega sem criptografia.
- O limite de tamanho do endereço é desconhecido: uma recusa do UAU aparece como erro no envio.
