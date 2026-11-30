# Instalação e acesso em qualquer máquina — Biblioteca Virtual (ProvaN1)

O projeto **não precisa de servidor de banco de dados instalado** (usa SQLite
em arquivo, embutido no PHP) e **não depende de `.htaccess`** (não dá erro 500
em Apache com `AllowOverride` restrito). Abaixo, as três formas de servir e
como acessar de outra máquina (outro computador, outro sistema operacional).

Requisitos mínimos: **PHP 8+ com a extensão `pdo_sqlite`** e um servidor web
(ou só o PHP para teste rápido).

| Ambiente | `pdo_sqlite` |
| --- | --- |
| XAMPP (Windows/Linux/macOS) | já vem habilitado por padrão |
| Apache puro no Linux (Ubuntu/Debian) | `sudo apt install php-sqlite3` (ou `php<versão>-sqlite3`) |
| Apache puro no Windows | baixe o PHP em php.net — o zip oficial já traz `pdo_sqlite` |
| macOS (Apache do sistema ou Homebrew) | `brew install php` já traz; o PHP nativo do macOS também |

Verifique com: `php -m | grep -i sqlite` (tem que aparecer `pdo_sqlite`).

---

## 1. Preparar o projeto (uma vez por máquina)

```bash
# dentro da pasta ProvaN1/
cp .env.example .env        # Windows: copy .env.example .env
```

Edite o `.env` e preencha **só** o administrador do painel:

```env
ADMIN_USER=admin
ADMIN_PASS_HASH=cole-aqui-o-hash-gerado
```

Gere o hash da senha do admin (nunca use o hash de exemplo):

```bash
php -r "echo password_hash('sua-senha', PASSWORD_DEFAULT), PHP_EOL;"
```

> O banco (`data/biblioteca.db`) e as tabelas são criados **sozinhos** no
> primeiro acesso — não precisa rodar `sql/schema.sql` manualmente.

### Permissões (só no Linux com Apache — etapa obrigatória)

Se copiou o projeto com `sudo cp -r`, os arquivos podem ter ficado com modo
restritivo (ex.: 600/700 do seu usuário) e o `www-data` não consegue ler —
daí dá `Permission denied` no `error.log` e a página de erro 500. Rode:

```bash
sudo chown -R www-data:www-data /var/www/html/ProvaN1
sudo find /var/www/html/ProvaN1 -type d -exec chmod 755 {} +
sudo find /var/www/html/ProvaN1 -type f -exec chmod 644 {} +
# exceções:
sudo chmod 664 /var/www/html/ProvaN1/.env        # o PHP precisa ler as credenciais do admin
sudo chown -R www-data:www-data /var/www/html/ProvaN1/data   # o banco SQLite grava aqui
sudo chmod 775 /var/www/html/ProvaN1/data
```

No macOS: `sudo chown -R _www:_www /caminho/ProvaN1` + os mesmos `find/chmod`.
No Windows (XAMPP) não precisa fazer nada. No `php -S` não precisa (roda com
seu usuário).

---

## 2. Opção A — XAMPP (Windows, Linux ou macOS)

1. Copie a pasta `ProvaN1` inteira para a pasta `htdocs` do XAMPP:
   - Windows: `C:\xampp\htdocs\ProvaN1\`
   - Linux: `/opt/lampp/htdocs/ProvaN1/`
   - macOS: `/Applications/XAMPP/htdocs/ProvaN1/`
2. Crie o `.env` dentro dela (passo 1) com `ADMIN_USER`/`ADMIN_PASS_HASH`.
3. No painel do XAMPP, clique em **Start** no Apache.
4. Abra no navegador **desta máquina**: `http://localhost/ProvaN1/src/index.html`
   (se abrir `http://localhost/ProvaN1/`, o `index.html` da raiz redireciona
   para `src/` sozinho).

### Acessar de OUTRA máquina (outro PC, outro SO)

1. Neste computador, descubra o IP local:
   - Windows: `ipconfig` -> "IPv4" (ex.: `192.168.1.10`)
   - Linux: `ip addr show` ou `hostname -I` (ex.: `192.168.1.10`)
   - macOS: `ipconfig getifaddr en0`
2. Libere a porta **80** no firewall desta máquina:
   - Windows: Painel de Controle -> Firewall -> regras de entrada -> nova regra
     TCP 80 -> permitir. (Ou rode o Apache na porta 8080 e libere a 8080.)
   - Linux (ufw): `sudo ufw allow 80/tcp`
   - macOS: Preferências -> Rede -> Firewall -> permitir "Apache"/porta 80.
3. Na outra máquina, abra no navegador:
   `http://192.168.1.10/ProvaN1/src/index.html`

> O XAMPP já escuta em todas as interfaces (`Listen 80` no `httpd.conf`),
> então não precisa mudar nada no Apache para a rede local.

---

## 3. Opção B — Apache puro (Linux/macOS/Windows)

O DocumentRoot deve ser a pasta `src/` do projeto. Duas formas:

### B1. Copiar para o DocumentRoot padrão

```bash
# Debian/Ubuntu:
sudo cp -r ProvaN1 /var/www/html/
# permissões (obrigatório após copiar com sudo — ver seção 1):
sudo chown -R www-data:www-data /var/www/html/ProvaN1
sudo find /var/www/html/ProvaN1 -type d -exec chmod 755 {} +
sudo find /var/www/html/ProvaN1 -type f -exec chmod 644 {} +
sudo chmod 664 /var/www/html/ProvaN1/.env
sudo chmod 775 /var/www/html/ProvaN1/data
# acesse: http://localhost/ProvaN1/src/index.html
```

### B2. VirtualHost dedicado (recomendado)

Crie `/etc/apache2/sites-available/biblioteca.conf` (Linux):

```apache
<VirtualHost *:80>
    ServerName biblioteca.local
    DocumentRoot /caminho/ProvaN1/src
    <Directory /caminho/ProvaN1/src>
        AllowOverride None
        Require all granted
    </Directory>
</VirtualHost>
```

```bash
sudo a2ensite biblioteca.conf && sudo systemctl reload apache2
# adicione no /etc/hosts:  127.0.0.1  biblioteca.local
# acesse: http://biblioteca.local/   (DocumentRoot = src/, direto na raiz)
```

> `AllowOverride None` já basta: o projeto não usa `.htaccess`. O `.env` e o
> banco `data/biblioteca.db` ficam **fora** do DocumentRoot — não existe URL
> que os devolva (no Apache dá 404; no `php -S` o `router.php` dá 403).

### Rede local no Apache puro

O Apache por padrão escuta em `0.0.0.0:80` (`Listen 80`), então outra máquina
acessa por `http://<IP-desta-maquina>/ProvaN1/src/index.html` (B1) ou
`http://<IP>/` (B2). Libere a porta 80 no firewall (item 2 acima).

---

## 4. Opção C — servidor embutido do PHP (teste rápido, qualquer SO)

```bash
cd ProvaN1
php -S 0.0.0.0:8000 -t src router.php
```

- `0.0.0.0` faz o servidor aceitar conexões de **outras máquinas** da rede
  (use `127.0.0.1` se quiser só nesta máquina).
- Acesse aqui: `http://127.0.0.1:8000/` ; de outra máquina:
  `http://<IP-desta-maquina>:8000/`
- Libere a porta 8000 no firewall para acesso externo.
- O `router.php` bloqueia `.env`, `data/`, `*.db`, `*.sql` e os includes PHP
  com **403** (o `php -S` ignora `.htaccess`, por isso o router existe).

---

## 5. Checklist de "sem erro de conexão" numa máquina nova

- [ ] `php -m | grep -i sqlite` mostra `pdo_sqlite` (se não, instale o pacote
      ou use o PHP do XAMPP)
- [ ] `.env` existe na raiz de `ProvaN1/` com `ADMIN_USER` e
      `ADMIN_PASS_HASH` preenchidos (senha do admin ≠ exemplo)
- [ ] A pasta `data/` existe e é gravável pelo usuário do PHP
      (Linux+Apache: `chown www-data data/`)
- [ ] Apache ligado (XAMPP: botão Start; Linux: `sudo systemctl start apache2`)
- [ ] Porta liberada no firewall (80 ou 8080 no XAMPP/Apache; 8000 no `php -S`)
- [ ] Do navegador desta máquina abre `http://localhost/ProvaN1/src/index.html`
- [ ] De outra máquina abre `http://<IP-desta-maquina>/ProvaN1/src/index.html`
- [ ] O banco foi criado sozinho: `ls ProvaN1/data/` mostra `biblioteca.db`

## 6. Problemas comuns

| Sintoma | Causa provável | Solução |
| --- | --- | --- |
| `500 Não foi possível conectar ao banco de dados` | falta `pdo_sqlite` ou `data/` sem permissão de escrita | `php -m | grep sqlite`; `chown www-data data/` |
| `500 Autenticação indisponível` no login | `.env` não existe ou está sem `ADMIN_PASS_HASH` | `cp .env.example .env` e preencha; confira permissão de leitura do `.env` (644) |
| Erro 500 com mensagem de `RewriteEngine` | algum `.htaccess` descomentado com `AllowOverride` restrito | volte os `.htaccess` para só comentários (estado atual do projeto) |
| Outra máquina não abre o site | firewall ou IP errado | libere a porta no firewall; confira o IP com `ip addr`/`ipconfig` |
| `403 Acesso negado` ao abrir `.env`/`data/biblioteca.db` | proteção funcionando (esperado) | é o `router.php` (php -S) bloqueando; no Apache esses arquivos nem existem dentro do DocumentRoot (404) |
| `500` com `Permission denied` / `file permissions deny server access` no `error.log` | arquivos copiados com `sudo cp -r` herdaram modo restritivo | rode o bloco de permissões da seção 1 (`chown www-data` + `find ... chmod`) |
| Login responde sucesso mas a próxima página não reconhece a sessão | `sessao.php` dando 500 por permissão (o mesmo caso acima) | mesmo bloco de permissões; confira `sudo tail /var/log/apache2/error.log` |
