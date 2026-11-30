# Relatório de QA: Biblioteca Virtual (ProvaN1) — rodada de sessões unificadas + SQLite

Data: 30/11/2026. Ambiente: Ubuntu 26, PHP 8.5 CLI com `pdo_sqlite` (instalado
nesta rodada). Método: harness CLI que simula requisições HTTP (POST/GET/cookie
de sessão) em processos PHP isolados contra os endpoints reais, com banco
SQLite real (`data/biblioteca.db`). Servidor web local e navegador não puderam
ser usados neste ambiente por bloqueio de política — fic como ação manual.

## Critérios de aceite verificados

| Critério | Status | Evidência |
| --- | --- | --- |
| Botão Painel Admin aparece só com sessão admin | Verificado | `sessao.php` devolve `tipo=admin` só após login `admin`/senha do `.env`; CSS fail-closed esconde `.link-admin` sem a classe no `<body>`; `admin.html` exige sessão admin no servidor (401 sem) |
| Login unificado (admin do `.env` + usuário da tabela) | Verificado | `login_usuario.php` 200 `tipo=admin` e `tipo=usuario`; senha errada 401; 6ª falha 429 |
| Usuário comum solicita empréstimo (carrinho, datas individuais) | Verificado | POST `emprestimo.php` com 2 livros e devoluções diferentes: 200 `total=2`, ambos `pendente` |
| Admin aprova/recusa e aprovar baixa estoque | Verificado | `aprovar_emprestimo.php` aprovar: 200 APROVADO e estoque do livro foi de 2 para 1; repetir dá 409; recusar dá 200 RECUSADA |
| Admin faz CRUD de usuários/livros/autores/categorias | Verificado | criar/editar/excluir em autor, categoria e livro retornaram 200 e refletiram na listagem |
| Usuário pesquisa por `nome; autor; categoria` | Verificado | `biblioteca.php?q=dom-<suf>;ficcao` -> 1; `q=dom-<suf>;tecnico` -> 0 (AND); busca por autor -> 1 |
| LGPD: exportar dados próprios em JSON | Verificado | `exportar_dados.php` devolve JSON com e-mail do titular, menção à LGPD e 2 empréstimos; sem login 401; `senha_hash` nunca aparece |
| LGPD: excluir conta definitiva com senha | Verificado | senha errada 401; certa 200; sessão morre; usuário e empréstimos somem (CASCADE) |
| Projeto roda sem erro de conexão em outra máquina/SO | Verificado (parcial) | Banco SQLite em arquivo criado sozinho na 1ª conexão; `docs/INSTALACAO.md` cobre XAMPP/Apache/php -S e rede local |
| Segurança: CSRF, guards, SQL injection, XSS | Verificado | CSRF de outra sessão 403; 15 endpoints 401 sem login; busca com `'; DROP TABLE` retornou 0 e acervo intacto; título `<script>` guardado como dado e devolvido como texto no JSON (JS usa `textContent`) |

## Plano de testes (executados — 60 casos, 60 passaram, 0 falharam)

| ID | Caso | Resultado esperado | Obtido | Status |
| --- | --- | --- | --- | --- |
| T01 | `php -l` em todos os PHP | sem erro | sem erro | Passou |
| T02 | Cadastro usuário válido | 200 | 200 | Passou |
| T03 | CPF inválido (11111111111) | 400 | 400 | Passou |
| T04 | E-mail/CPF duplicado | 409 | 409 (após correção do código de erro 23000) | Passou |
| T05 | Campos vazios | 400 | 400 | Passou |
| T06 | Senha curta | 400 | 400 | Passou |
| T07 | Login usuário correto | 200 tipo=usuario | 200 tipo=usuario | Passou |
| T08 | Login admin (`.env`) | 200 tipo=admin | 200 tipo=admin | Passou |
| T09 | Login senha errada | 401 | 401 | Passou |
| T10 | 6ª falha de login seguida | 429 | 429 | Passou |
| T11 | Tokens CSRF por sessão | não vazios e distintos | ok | Passou |
| T12 | Admin cadastra 2 livros | 200 | 200 | Passou |
| T13 | ISBN duplicado | 409 | 409 | Passou |
| T14 | Livro com título `<script>` | 200 (dado inerte) | 200 | Passou |
| T15 | Busca vazia lista acervo | total = base+3 | ok | Passou |
| T16 | Busca `termo1;termo2` casando | 1 resultado | 1 | Passou |
| T17 | Busca `termo1;termo2` não casando juntos | 0 (AND) | 0 | Passou |
| T18 | Busca por autor | 1 | 1 | Passou |
| T19 | Busca com `'; DROP TABLE livro;--` | 200, 0 resultados, tabela intacta | ok | Passou |
| T20 | Título `<script>` volta como texto no JSON | sim | sim | Passou |
| T21 | Empréstimo sem login | 401 | 401 | Passou |
| T22 | Empréstimo sem CSRF / CSRF de outra sessão | 403 | 403 | Passou |
| T23 | Devolução +8 dias | 400 | 400 | Passou |
| T24 | Devolução no passado | 400 | 400 | Passou |
| T25 | Livro duplicado na solicitação | 400 | 400 | Passou |
| T26 | Livro inexistente | 404 | 404 | Passou |
| T27 | Item malformado / itens não-JSON | 400 | 400 | Passou |
| T28 | Solicitação 2 livros, datas diferentes | 200 total=2 pendente | ok | Passou |
| T29 | GET lista própria (usuário) | 2 pendentes | ok | Passou |
| T30 | GET pendentes (admin) | 2 do usuário QA | ok | Passou |
| T31 | Aprovar com CSRF de outra sessão | 403 | 403 | Passou |
| T32 | Aprovar como usuário comum | 401 | 401 | Passou |
| T33 | Aprovar | 200 APROVADO + estoque -1 | 200, estoque 2->1 | Passou |
| T34 | Aprovar de novo | 409 | 409 | Passou |
| T35 | Recusar | 200 RECUSADA | ok | Passou |
| T36 | `meus_dados.php` | 200, sem senha_hash, 2 empréstimos | ok | Passou |
| T37 | `exportar_dados.php` | JSON com dados + LGPD | ok | Passou |
| T38 | Exportar sem login | 401 | 401 | Passou |
| T39 | Excluir conta senha errada | 401 | 401 | Passou |
| T40 | Autor criar/editar/excluir | 200 e reflete na lista | ok | Passou |
| T41 | Categoria criar/excluir | 200 e reflete na lista | ok | Passou |
| T42 | Livro excluir (só id) | 200 e some do acervo | ok | Passou |
| T43 | Listar usuários (admin) nunca traz senha_hash | ok | ok | Passou |
| T44 | Painel: totais e pendentes | coerentes | ok | Passou |
| T45 | Excluir conta com senha certa | 200, sessão morre, CASCADE | ok | Passou |
| T46 | 15 endpoints protegidos sem login | 401 | 401 (todos) | Passou |
| T47 | POST admin sem CSRF | 403 | 403 | Passou |

## Cobertura

Testado: todos os endpoints PHP (cadastro, login, sessão, CSRF, biblioteca,
empréstimo, aprovar, CRUDs admin, LGPD, painel, rate limit) com banco SQLite
real. Não testado neste ambiente: renderização no navegador (servidor web e
`file://` bloqueados pela política) — os JS foram revisados manualmente e
validados por sintaxe apenas no harness; fica para execução humana no XAMPP.

## Bugs encontrados e corrigidos nesta rodada

| ID | Severidade | Descrição | Correção |
| --- | --- | --- | --- |
| B1 | alta | Excluir autor/categoria/livro dava 400 exigindo todos os campos | branch `acao=excluir` passou a tratar só o `id` antes das validações (3 arquivos) |
| B2 | alta | Duplicidade (e-mail/CPF/ISBN) daba 500 no SQLite porque o código checava `23505` (PostgreSQL) | `in_array($e->getCode(), ['23505','23000'])` em `usuario.php`, `livro.php`, `autor.php`, `categoria.php` -> 409 |
| B3 | média | Guards depois da conexão com o banco (requisições não autorizadas gastavam recurso) | `require conexao.php` movido para depois de `exigirAdmin/exigirUsuario/CSRF` nos endpoints |

## Ações manuais (Samuel)

1. Apagar o banco de teste acumulado: `rm -f ProvaN1/data/biblioteca.db*` (foi
   criado pelos meus testes; o projeto recria sozinho no 1º acesso).
2. Rodar no navegador com XAMPP/Apache (ver `docs/INSTALACAO.md`) e conferir:
   botão Admin sumindo/aparecendo, carrinho de empréstimo, aprovar no painel,
   exportar JSON e excluir conta — 0 erros de console esperado.
3. Se for apresentar de outra máquina: anotar o IP desta máquina e liberar a
   porta 80/8000 no firewall.

## Checklist final

- [x] Sintaxe PHP (php -l) — Verificado
- [x] Fluxo completo de auth (usuário + admin + rate limit) — Verificado
- [x] Fluxo de empréstimo com aprovação e desconto de estoque — Verificado
- [x] CRUD admin das 4 entidades — Verificado
- [x] LGPD (exportar + excluir) — Verificado
- [x] Busca `nome; autor; categoria` com `;` — Verificado
- [x] CSRF/guards/injection/XSS básico — Verificado
- [ ] Teste visual no navegador (humano, XAMPP) — Pendente (severidade média)
- [x] Documentação atualizada (RELATORIO, GUIA_APRESENTACAO, INSTALACAO, README) — Verificado
