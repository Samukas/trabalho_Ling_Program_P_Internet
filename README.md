# Biblioteca Virtual — pitch do projeto

## O problema

O controle de uma biblioteca pequena (usuários, livros, autores, categorias e
empréstimos) ainda passa por papel, planilhas ou WhatsApp. Resultado: livro
emprestado que ninguém lembra de devolver, cadastro duplicado e zero
visibilidade do acervo.

## A solução

Sistema web em português, sem framework, para cadastrar e acompanhar o acervo:
usuários, livros, autores, categorias e **solicitações de empréstimo com
aprovação do administrador** (prazo máximo de 7 dias por livro). O login é
**unificado** — admin e usuário comum entram no mesmo formulário — e o botão
**Painel Admin só aparece no menu quando o administrador está logado**.

O banco é **SQLite em arquivo** (`data/biblioteca.db`, criado sozinho na
primeira execução e fora do DocumentRoot), então o projeto roda **sem
instalar servidor de banco e sem erro de conexão em qualquer máquina** com
PHP — Windows, Linux e macOS, no XAMPP ou no Apache puro (ver
`docs/INSTALACAO.md`).

## Para quem é

Bibliotecas de escola, clubes de leitura, igrejas e pequenos acervos.

## Funcionalidades

| Perfil | O que pode fazer |
| --- | --- |
| Visitante | Pesquisar o acervo (aba Biblioteca) |
| Usuário comum | Criar conta, pesquisar por `nome; autor; categoria`, montar o **carrinho de empréstimo** (devolução individual por livro ou a mesma data para vários), acompanhar as próprias solicitações, **baixar cópia dos dados em JSON (LGPD)** e **excluir a própria conta de vez com senha (LGPD)** |
| Administrador | Tudo do usuário comum + **aprovar ou recusar solicitações** (aprovar baixa o estoque do livro) + **CRUD completo** de usuários, livros, autores e categorias no painel |

## Stack

- **Front-end:** HTML5 + CSS3 + JavaScript puro
- **Back-end:** PHP 8 com PDO (SQLite em arquivo; troca para outro banco só
  mudando a DSN em `src/php/conexao.php`)
- **Deploy local:** `php -S 0.0.0.0:8000 -t src router.php` (rápido) ou
  XAMPP/Apache servindo a pasta `src/` (detalhes em `docs/INSTALACAO.md`)

## Estrutura

```text
ProvaN1/
├── .env.example / .env     credenciais do admin (fora do DocumentRoot; .env no .gitignore)
├── router.php              router do php -S (bloqueia .env, data/, *.db, includes -> 403)
├── index.html              redireciona para src/ se a raiz for servida por engano
├── data/                   banco SQLite biblioteca.db (criado sozinho; fora do DocumentRoot)
├── sql/schema.sql          DDL das 5 tabelas (aplicado automaticamente na 1ª conexão)
├── docs/                   RELATORIO.md, GUIA_APRESENTACAO.md, INSTALACAO.md, auditorias
├── legacy/                 versão plana original (histórico)
└── src/                    DocumentRoot
    ├── index.html / login.html / admin.html / biblioteca.html / emprestimos.html / conta.html
    ├── www/                formulários legados (usuario.html público; demais admin)
    ├── js/                 tpi2-ui.js (núcleo: sessão do servidor, menu condicional) + um JS por página
    ├── css/estilo.css      paleta vinho/dourado/areia + menu condicional (fail-closed)
    └── php/                endpoints: sessao, csrf, login_usuario (unificado), logout, usuario,
                            biblioteca (busca), emprestimo (carrinho pendente), aprovar_emprestimo,
                            meus_dados, exportar_dados (LGPD), excluir_conta (LGPD),
                            painel, admin_usuarios/livros/autores/categorias (CRUD), autor/categoria/livro
```

## Segurança

- Admin no `.env` (`ADMIN_USER`/`ADMIN_PASS_HASH`, hash bcrypt) com **falha
  fechada**; usuário comum na tabela `usuario` com `senha_hash`.
- Login unificado em `php/login_usuario.php`; sessão PHP segura (cookie
  HttpOnly + SameSite=Strict, `session_regenerate_id`, logout no servidor) e
  rate limit de 5 tentativas/60 s.
- `php/sessao.php` é a fonte da verdade do menu: o botão Painel Admin só é
  exibido para sessão `tipo=admin` confirmada no servidor; os endpoints admin
  exigem `$_SESSION['tipo']==='admin'` + CSRF.
- Guards antes da conexão com o banco; prepared statements
  (`EMULATE_PREPARES=false`); erros de banco no `error_log` com mensagem
  genérica ao usuário; headers de segurança (CSP etc.) via PHP e meta no HTML.
- LGPD: exportação dos próprios dados em JSON (art. 18, VI) e exclusão
  definitiva da conta com confirmação de senha (art. 18, VI); a `senha_hash`
  nunca aparece nas respostas.
- `.htaccess` só com comentários -> não quebra Apache com `AllowOverride`
  restrito; `.env` e `data/` fora do DocumentRoot.

## Como rodar

```bash
cp .env.example .env          # Windows: copy .env.example .env  (preencha ADMIN_*)
php -S 0.0.0.0:8000 -t src router.php    # teste rápido; 0.0.0.0 aceita outras máquinas
# ou XAMPP/Apache: copie ProvaN1/ para htdocs/ -> http://localhost/ProvaN1/src/index.html
# de outra máquina: http://<IP-desta-maquina>/ProvaN1/src/index.html
```

Requisito: PHP com `pdo_sqlite` (XAMPP já traz; Linux puro:
`sudo apt install php-sqlite3`). No Linux com Apache, deixe a pasta `data/`
gravável pelo usuário do PHP (`sudo chown www-data:www-data ProvaN1/data`).
Passo a passo completo (incluindo firewall/rede local): `docs/INSTALACAO.md`.

## Documentação

- `docs/RELATORIO.md` — relatório técnico em tópicos (o que cada arquivo faz,
  onde se conecta, fluxos de ponta a ponta, testes executados)
- `docs/GUIA_APRESENTACAO.md` — roteiro de apresentação
- `docs/INSTALACAO.md` — instalar e acessar de outra máquina (XAMPP, Apache
  puro, `php -S`, rede local, firewall)
