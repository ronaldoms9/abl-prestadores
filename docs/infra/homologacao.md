# Servidor de homologação — roteiro de instalação

Do Ubuntu 24.04 zerado até a ABL PRIME entrar no sistema. Escrito para quem instala
o servidor (fatia 9 da E1). A homologação sobe a branch `main`, que recebe cada entrega
já fechada (hoje, só a E1). A E6 repete este roteiro em produção.

O roteiro tem duas fases:

- **Fase 1 — sem domínio (passos 1 a 11).** O sistema sobe pelo IP da VPS, em HTTP, só
  para a equipe técnica conferir. Sem HTTPS, a senha trafega aberta: use só senhas de
  teste e não divulgue o endereço.
- **Fase 2 — com o domínio `pessoas.primedp.cloud` (passos 12 a 16).** HTTPS, e-mail,
  usuários da ABL PRIME e liberação.

O UAU real (passo 17) não depende do domínio, e sim do HTTPS da API do UAU (P1).

Cada passo tem o comando e a **conferência**. Só siga para o próximo com a conferência ok.
Os arquivos de configuração estão em [`infra/`](../../infra) e o deploy em [`deploy.sh`](../../deploy.sh).
O que você preenche aparece como `<...>`.

## 0. Antes de começar

| Item | Quem fornece | Fase | Usado no passo |
| --- | --- | --- | --- |
| VPS Ubuntu 24.04, 2 vCPU, 8 GB (Hostinger KVM 2 ou equivalente), acesso root por SSH | ABL PRIME | 1 | 1 |
| Chave de deploy (somente leitura) no repositório do GitHub | Quem administra o repositório | 1 | 5 |
| `main` e `develop` com push feito no GitHub | Equipe de desenvolvimento | 1 | 5 |
| E-mail do administrador | ABL PRIME | 1 | 5 e 10 |
| Domínio `pessoas.primedp.cloud` (registrado) apontando para o IP da VPS (registro A) | ABL PRIME | 2 | 12 |
| **Pendente:** conta no Brevo e acesso ao DNS de `primedp.cloud` (SPF/DKIM/DMARC) | ABL PRIME | 2 | 14 |
| **Pendente:** um e-mail por perfil (RH, Gestor, Financeiro, Colaborador) | ABL PRIME | 2 | 15 |
| URL HTTPS da UAU API de homologação, usuário técnico (até 8 caracteres), senha e token de integração | ABL PRIME / Globaltec | — | 17 (sem eles, roda com o simulado) |

---

# Fase 1 — sem domínio

## 1. Pacotes

Como root:

```bash
apt update && apt upgrade -y
apt install -y software-properties-common ca-certificates curl git unzip ufw
add-apt-repository -y ppa:ondrej/php          # Ubuntu 24.04 traz o PHP 8.3; o projeto usa 8.5
apt install -y nginx mysql-server redis-server supervisor certbot python3-certbot-nginx \
  php8.5-fpm php8.5-cli php8.5-mysql php8.5-redis php8.5-mbstring php8.5-xml php8.5-zip \
  php8.5-gd php8.5-curl php8.5-bcmath php8.5-intl php8.5-imagick
```

O Certbot já fica instalado e só é usado na fase 2. O servidor não precisa de Node: o
front-end vai compilado no Git.

Composer, conferindo a assinatura do instalador:

```bash
cd /tmp
EXPECTED="$(curl -fsSL https://composer.github.io/installer.sig)"
curl -fsSL https://getcomposer.org/installer -o composer-setup.php
echo "${EXPECTED}  composer-setup.php" | sha384sum -c - && php composer-setup.php --install-dir=/usr/local/bin --filename=composer
rm composer-setup.php
```

**Conferência:**
- `php -v` mostra 8.5;
- `php -m` lista `redis`, `zip`, `gd`, `intl`;
- `composer -V` responde.

## 2. Usuário `deploy`

```bash
adduser --disabled-password --gecos "" deploy
mkdir -p /home/deploy/.ssh && cp ~/.ssh/authorized_keys /home/deploy/.ssh/
chown -R deploy:deploy /home/deploy/.ssh && chmod 700 /home/deploy/.ssh
usermod -aG sudo deploy && passwd deploy      # senha só para o sudo; o SSH continua por chave
```

O PHP-FPM roda como `deploy`, o mesmo usuário do Horizon e do cron. Assim os três escrevem
em `storage/` sem conflito de permissão. Em `/etc/php/8.5/fpm/pool.d/www.conf`:

```ini
user = deploy
group = deploy
listen.owner = www-data
listen.group = www-data
```

Depois, `systemctl restart php8.5-fpm`. Os limites do PHP (`infra/php/`) entram no passo 5, quando o código estiver no servidor.

**Conferência:** `ps -o user= -C php-fpm8.5 | sort -u` mostra `deploy` (e `root` no processo mestre).

## 3. Firewall e SSH

```bash
ufw allow OpenSSH && ufw allow 'Nginx Full' && ufw --force enable
sed -i 's/^#\?PermitRootLogin.*/PermitRootLogin no/; s/^#\?PasswordAuthentication.*/PasswordAuthentication no/' /etc/ssh/sshd_config
systemctl reload ssh
```

As portas 80 e 443 ficam abertas para todos desde já. A 80 serve o sistema na fase 1
e é por ela que o Certbot valida o domínio no passo 13.

**Conferência:**
- `ufw status` mostra só 22, 80 e 443;
- **antes de fechar a sessão root**, abrir outra janela e entrar como `deploy` por chave
  (`sudo -i` vira root; o root não entra mais por SSH).

## 4. MySQL e Redis

```bash
mysql_secure_installation
mysql -e "CREATE DATABASE abl_prestadores CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
          CREATE USER 'abl_prestadores'@'localhost' IDENTIFIED BY '<senha-forte-do-mysql>';
          GRANT ALL ON abl_prestadores.* TO 'abl_prestadores'@'localhost';"
```

Redis só em `127.0.0.1` (padrão do pacote), com senha. Em `/etc/redis/redis.conf`:
`requirepass <senha-do-redis>`; depois `systemctl restart redis-server`.

**Conferência:**
- `mysql -u abl_prestadores -p abl_prestadores -e 'select 1'` funciona;
- `redis-cli -a '<senha-do-redis>' ping` responde `PONG`;
- `ss -lnt` mostra 3306 e 6379 só em 127.0.0.1.

## 5. Código e `.env`

```bash
mkdir -p /var/www/abl-prestadores && chown deploy:deploy /var/www/abl-prestadores
su - deploy
ssh-keygen -t ed25519 -C "deploy@homologacao" -f ~/.ssh/id_ed25519 -N ""
cat ~/.ssh/id_ed25519.pub     # cadastrar como deploy key (somente leitura) no GitHub
git clone -b main git@github.com:<organizacao>/abl-prestadores.git /var/www/abl-prestadores
cd /var/www/abl-prestadores
cp .env.homologacao.example .env && chmod 600 .env
nano .env
```

No `.env`, para a fase 1 (os comentários do arquivo explicam cada campo):

| Campo | Fase 1 (sem domínio) | Fase 2 (passo 13) |
| --- | --- | --- |
| `APP_URL` | `http://<ip-da-vps>` | `https://pessoas.primedp.cloud` |
| `SESSION_SECURE_COOKIE` | `false` (sem isso o login não funciona em HTTP) | `true` |
| `MAIL_MAILER` | `log` (o e-mail vai para `storage/logs`, não sai) | `smtp` (passo 14) |
| `DB_PASSWORD`, `REDIS_PASSWORD` | as senhas do passo 4 | — |
| `ADMIN_EMAIL` | e-mail do administrador | — |
| `UAU_FAKE` | `true` | `true` até o passo 17 |

Os campos `MAIL_*` do Brevo e `HOMOLOGACAO_USUARIOS` ficam como estão até a fase 2.

```bash
composer install --no-dev --optimize-autoloader --no-interaction
php artisan key:generate
php artisan storage:link       # fotos de perfil (disco public)
exit                           # de volta ao root
cp /var/www/abl-prestadores/infra/php/99-abl-prestadores.ini /etc/php/8.5/fpm/conf.d/
cp /var/www/abl-prestadores/infra/php/99-abl-prestadores.ini /etc/php/8.5/cli/conf.d/
systemctl restart php8.5-fpm
```

**Conferência:**
- `php -i | grep upload_max_filesize` mostra 5M;
- `php artisan about` mostra `Environment: homologacao` e `Debug Mode: OFF`;
- o MySQL e o Redis aparecem conectados (`php artisan migrate:status` responde, mesmo sem tabelas).

## 6. Nginx

Sem domínio, o site responde a qualquer nome (`server_name _`), ou seja, pelo IP:

```bash
cd /var/www/abl-prestadores
cp infra/nginx/abl-prestadores.conf /etc/nginx/sites-available/abl-prestadores
sed -i 's/server_name DOMINIO;/server_name _;/' /etc/nginx/sites-available/abl-prestadores
ln -s /etc/nginx/sites-available/abl-prestadores /etc/nginx/sites-enabled/
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx
cp infra/logrotate/abl-prestadores /etc/logrotate.d/abl-prestadores
```

**Conferência:** `nginx -t` ok; `curl -I http://<ip-da-vps>` responde (500 é esperado antes do passo 9).

## 7. Supervisor (Horizon)

```bash
cp infra/supervisor/horizon.conf /etc/supervisor/conf.d/abl-prestadores-horizon.conf
supervisorctl reread && supervisorctl update
```

**Conferência:** `supervisorctl status` mostra `abl-prestadores-horizon RUNNING`.

## 8. Cron do scheduler

```bash
cp infra/cron/abl-prestadores /etc/cron.d/abl-prestadores && chmod 644 /etc/cron.d/abl-prestadores
```

**Conferência:** `php artisan schedule:list` mostra `uau:sincronizar` às 05:00. No dia
seguinte, o quadro "Sincronizações" da tela Integrações mostra uma "Agendada".

## 9. Primeiro deploy

Como `deploy`, na pasta da aplicação:

```bash
./deploy.sh main
php artisan db:seed --force        # permissões, perfis e o administrador (ADMIN_EMAIL)
```

O seed mostra **uma única vez** a senha do administrador. Guardar e trocar no primeiro acesso.

**Conferência:**
- `http://<ip-da-vps>` abre o login com a faixa amarela "Ambiente de homologação";
- o administrador entra;
- `php artisan horizon:status` responde `running`.

## 10. Conferência das telas pela equipe técnica

Com o administrador, percorrer o menu: perfis e permissões, usuários, auditoria,
empresas, obras, pessoas, carga por planilha e Integrações. "Esqueci minha senha" não
envia e-mail nesta fase: a mensagem fica em `storage/logs/laravel-<data>.log`.

**Ainda não** criar os usuários da ABL PRIME nem mandar o endereço para eles: o acesso
sem HTTPS fica só com a equipe técnica.

## 11. UAU simulado

Com `UAU_FAKE=true`: `php artisan uau:sincronizar` e conferir em Integrações até
"Concluída". Os dados são fictícios; servem para conferir telas, fila e agendamento.

**Conferência:** empresas e obras do simulado aparecem nas telas; nenhuma falha sem solução no sino.

---

# Fase 2 — com o domínio `pessoas.primedp.cloud`

O sistema fica em `https://pessoas.primedp.cloud`. O DNS é editado na zona de
`primedp.cloud`, no painel de onde o domínio foi registrado.

## 12. DNS

Na zona de `primedp.cloud`, criar o registro:

| Tipo | Nome | Valor | TTL |
| --- | --- | --- | --- |
| A | `pessoas` | `<ip-da-vps>` | 3600 (ou o padrão) |

Se já existir um registro `pessoas` (A, AAAA ou CNAME), apagá-lo antes. Não criar AAAA
se a VPS não tiver IPv6 configurado no Nginx: o Certbot pode validar pelo IPv6 e falhar.

**Conferência** (de qualquer máquina): `dig +short pessoas.primedp.cloud` responde o IP da
VPS. A propagação leva de minutos a algumas horas; o passo 13 só funciona depois dela.

## 13. Nginx com o domínio e HTTPS

Como root, trocar o `server_name _` pelo domínio e emitir o certificado:

```bash
sed -i 's/server_name _;/server_name pessoas.primedp.cloud;/' /etc/nginx/sites-available/abl-prestadores
nginx -t && systemctl reload nginx
certbot --nginx -d pessoas.primedp.cloud --redirect -m <email-do-administrador> --agree-tos -n
```

No `.env` (como `deploy`):

```ini
APP_URL=https://pessoas.primedp.cloud
SESSION_SECURE_COOKIE=true
```

Depois, `php artisan optimize && php artisan horizon:terminate`.

**Conferência:**
- `https://pessoas.primedp.cloud` abre com cadeado e o login funciona;
- `curl -I http://pessoas.primedp.cloud` responde `301` para `https://`;
- `systemctl list-timers | grep certbot` mostra a renovação automática;
- `certbot renew --dry-run` termina sem erro.

## 14. E-mail (recuperação de senha) — pendente

Pendente da conta no Brevo. O remetente é `nao-responda@primedp.cloud`.

1. No Brevo, em Remetentes e domínios, adicionar o domínio `primedp.cloud`. O Brevo mostra
   os registros a criar na zona de `primedp.cloud`:
   - SPF: TXT em `@` com `v=spf1 include:spf.brevo.com ~all`. Se já houver um SPF (por
     exemplo, do e-mail do provedor), acrescentar `include:spf.brevo.com` a ele, nunca
     criar um segundo registro SPF;
   - DKIM e o código de verificação do Brevo, como ele indicar;
   - DMARC: TXT em `_dmarc` com `v=DMARC1; p=none; rua=mailto:<email-do-administrador>` no começo.
2. `.env`: `MAIL_MAILER=smtp`, `MAIL_FROM_ADDRESS=nao-responda@primedp.cloud` e os demais
   `MAIL_*` conforme o arquivo de exemplo. Depois, `php artisan optimize`.
3. Na tela de login, "Esqueci minha senha" com o administrador.

**Conferência:**
- o e-mail chega na **caixa de entrada** (não no spam) do Gmail e do Outlook;
- nos cabeçalhos aparecem `spf=pass` e `dkim=pass`;
- o link troca a senha e abre em `https://pessoas.primedp.cloud`.

Fecha a pendência 1.4 da fatia 1.

## 15. Usuários de homologação — pendente (e-mails por perfil)

Com `HOMOLOGACAO_USUARIOS` preenchido no `.env` (`php artisan optimize` depois de mudar o `.env`):

```bash
php artisan db:seed --class=HomologacaoSeeder --force
```

A tabela com as senhas aparece uma vez. Enviar a cada pessoa por canal seguro
(nunca por e-mail com a senha no corpo junto do login) e pedir a troca no primeiro acesso.

**Conferência:** cada usuário entra e vê o menu do seu perfil (critério 1 do roteiro de validação).

## 16. Checklist final e liberação

- [ ] `https://pessoas.primedp.cloud` com cadeado, `http://` redireciona
- [ ] `APP_URL=https://pessoas.primedp.cloud` e `SESSION_SECURE_COOKIE=true`
- [ ] Faixa "Ambiente de homologação" visível
- [ ] `supervisorctl status`: Horizon `RUNNING`; `horizon:status`: `running`
- [ ] `schedule:list` com `uau:sincronizar` às 05:00; cron instalado
- [ ] Administrador e um usuário por perfil criados; senhas entregues por canal seguro
- [ ] Sincronização concluída (simulado ou UAU real) e sem falha no sino
- [ ] Recuperação de senha chega na caixa de entrada
- [ ] `APP_DEBUG=false`; `.env` com permissão 600; root sem login por SSH
- [ ] Roteiro de validação entregue à ABL PRIME: [`docs/homologacao/roteiro-validacao.md`](../homologacao/roteiro-validacao.md)

---

## 17. UAU real (depende do HTTPS da API do UAU, não do domínio)

Com a URL HTTPS da API, o usuário técnico e o token (pendência P1):

1. No `.env`: `UAU_FAKE=false`, `UAU_BASE_URL`, `UAU_LOGIN`, `UAU_SENHA`, `UAU_TOKEN_INTEGRACAO`.
2. `php artisan optimize && php artisan horizon:terminate`: com a config em cache,
   mudança no `.env` só vale depois disso.
3. `php artisan uau:ping` mostra a versão do UAU.
4. `php artisan uau:ping --documento=<cpf de uma pessoa que existe>` e
   `--documento=<cpf que não existe>`. Fecha duas pendências da fatia 4:
   - **D4.5:** a resposta de "não encontrada" casa com `uau.padrao_nao_encontrada`;
   - **D4.8:** o `Authorization` sem "Bearer" funciona.

   Se der 401 na autenticação, testar `UAU_AUTHORIZATION_PREFIXO="Bearer "`.
5. `php artisan uau:sincronizar --completa` e acompanhar em Integrações até "Concluída".
6. Conciliação só das alteradas (fatia 6b), no dia seguinte ou com "Sincronizar agora":
   - em Integrações, a chamada "Pessoas alteradas" tem sucesso. Se o UAU recusar a data,
     trocar `UAU_PESSOAS_ALTERADAS_FORMATO_DATA` (ex.: `Y-m-d`) e rodar `php artisan optimize`;
   - no UAU, trocar **só o telefone** de uma pessoa do sistema e sincronizar. Se a mudança
     não aparecer, o telefone não altera a data da pessoa no UAU: ela chega na varredura
     completa de domingo. Registrar o resultado no painel.

**Conferência:** empresas e obras reais aparecem nas telas; nenhuma falha sem solução no sino.

## Deploys seguintes

Antes, na sua máquina: `vendor/bin/phpunit` verde na `main`, com o front-end compilado
(`npm run production`) e commitado. O servidor não compila o front-end nem tem Node.
No servidor, como `deploy`:

```bash
cd /var/www/abl-prestadores && ./deploy.sh main
```

O site fica em manutenção durante o deploy e volta sozinho, mesmo se um passo falhar.
Se o `git pull` recusar (`--ff-only`), alguém alterou arquivos no servidor: `git status`
mostra o quê. Nunca edite código direto no servidor.

## Problemas comuns

| Sintoma | Causa provável | Saída |
| --- | --- | --- |
| Mudei o `.env` e nada mudou | Config em cache | `php artisan optimize && php artisan horizon:terminate` |
| Fila parada, nada sincroniza | Horizon fora | `supervisorctl status`; `tail storage/logs/horizon.log` |
| 419 ao enviar formulário | Sessão expirada, ou `SESSION_SECURE_COOKIE=true` acessando por `http://` | Fase 1: `SESSION_SECURE_COOKIE=false`; fase 2: entrar por `https://` |
| Login não mantém a sessão | Acesso sem HTTPS com `SESSION_SECURE_COOKIE=true` | Fase 1: passo 5; fase 2: passo 13 |
| Página sem estilo ou links levando para outro endereço | `APP_URL` diferente do endereço usado | `APP_URL` igual ao endereço do navegador; `php artisan optimize` |
| "Permission denied" em `storage/` | Arquivo criado pelo root | `chown -R deploy:deploy storage bootstrap/cache` |
| Sincronização "Em andamento" há horas | Worker caiu no meio | Ela é dada como interrompida depois de 1 h; conferir o Horizon e pedir outra |
