# Auditoria: vínculo autor/categoria com livro (painel admin)

Data: 01/12/2026. Escopo: remover Autor e Categoria do cadastro de livro;
passar a gravar esses vínculos pelas abas Autores e Categorias, selecionando um
livro existente do banco; auditoria completa de segurança e QA da mudança.

Método: cópia isolada do projeto em `/tmp/qa-provan1` (banco real copiado com o
schema antigo `NOT NULL`, para exercitar a migração), servidor `php -S` na porta
8099, 39 casos de API via curl com asserções PASS/FAIL e E2E no navegador via
Playwright MCP (login, abas, formulários, pop-ups e vitrine pública), com
evidências em PNG.

## 1. Mudanças entregues

| Arquivo | O que mudou |
| --- | --- |
| `src/admin.html` | Formulário de livro **sem campo Autor e sem campo Categoria** (com aviso de que o vínculo é feito nas outras abas); abas Autores e Categorias ganham o select "Livro a vincular (opcional)"; tabelas de autores e categorias ganham a coluna "Livro(s)" |
| `src/js/admin.js` | Livro não envia mais autor/categoria; carrega a lista de livros para os selects; ao editar autor/categoria, **pré-seleciona o livro já vinculado**; mostra "—" quando não há vínculo |
| `src/php/admin_livros.php` | Criar livro aceita **sem autor e sem categoria** (gravados como nulos); editar livro **não sobrescreve mais** `livro.autor`/`livro.categoria` (o vínculo é propriedade das outras abas) |
| `src/php/admin_autores.php` | Aceita `livro_id` opcional no criar e no editar: grava o nome do autor em `livro.autor` do livro selecionado; troca de nome do autor **propaga** para os livros que apontavam para o nome antigo; GET devolve os títulos vinculados; tudo em transação com rollback |
| `src/php/admin_categorias.php` | Mesmo padrão: `livro.categoria` recebe o **código** da categoria; troca de código propaga; GET devolve títulos vinculados |
| `src/php/livro.php` | Endpoint legado (`www/livro.html`) também tolera livro sem autor/categoria (mantém a whitelist de códigos quando preenchido) |
| `src/js/biblioteca.js` | Detalhe do livro mostra "Não informado" quando não há autor |
| `src/php/conexao.php` + `sql/schema.sql` | (Rodada anterior, validada nesta) migração idempotente: bancos antigos com `livro.autor`/`categoria` `NOT NULL` são recriados aceitando nulo, preservando dados, na 1ª conexão |

Como o vínculo funciona: `livro.autor` guarda o **nome** do autor (casa com
`autor.nome`) e `livro.categoria` guarda o **código** da categoria (casa com
`categoria.codigo`). Continua sendo busca textual na vitrine
(`php/biblioteca.php` casa título/autor/categoria), sem mudança de schema além
das colunas aceitarem nulo.

## 2. Critérios de aceite verificados

| Critério | Status | Evidência |
| --- | --- | --- |
| Aba Livros não tem campo Autor nem Categoria | Verificado | Snapshot Playwright + `evidencia-admin-aba-livros-sem-autor.png` |
| Autor é inserido só na aba Autores, selecionando livro do banco | Verificado | E2E: autor criado com vínculo; modal "Autor cadastrado e vinculado ao livro \"E2E O Cortiço\"!"; tabela mostra "E2E O Cortiço" em Livro(s); banco: `livro.autor` = nome do autor |
| Categoria é inserida só na aba Categorias, selecionando livro do banco | Verificado | E2E: modal "Categoria cadastrada e vinculada ao livro..."; banco: `livro.categoria` = `e2e-nat` |
| Ao editar autor/categoria, o livro vinculado vem pré-selecionado | Verificado | E2E: `select-livro-autores` = "E2E O Cortiço (2000000000001)" ao editar #8 |
| Editar livro não apaga o vínculo | Verificado | API T17/T17b: após editar o livro, `autor/categoria` intactos |
| Renomear autor/categoria mantém os livros apontando certo | Verificado | API T18b (nome) e T19b (código) |
| `livro_id` inválido não cria registro pela metade | Verificado | API T21/T21b: 400 + rollback (autor não criado) |
| Vitrine pública exibe livro novo com autor/categoria vinculados | Verificado | E2E: livro no acervo; detalhe mostra "Aluísio Azevedo (E2E)" |
| Migração de banco antigo preserva dados | Verificado | Cópia com schema `ANTIGO (NOT NULL)` migrou para nulo; "Dom Casmurro" intacto; `PRAGMA foreign_key_check` limpo; FK e índices de `emprestimo` preservados |
| Regressão geral de API (guards, CSRF, busca, CRUDs) | Verificado | 39/39 casos da suíte (duas rodadas) |

## 3. Plano de testes (API — 39 casos, 39 passaram)

| ID | Pré-condição | Caso | Esperado | Obtido | Status |
| --- | --- | --- | --- | --- | --- |
| T01 | sem login | GET admin_livros.php | 401 | 401 | Passou |
| T02 | — | login admin do `.env` | 200 tipo=admin | 200 tipo=admin | Passou |
| T11 | logado | GET csrf.php | token não vazio | token | Passou |
| T47 | logado | POST sem CSRF | 403 | 403 | Passou |
| T12b | logado | POST com CSRF errado | 403 | 403 | Passou |
| T12 | logado | criar livro **sem autor/categoria** | 200 | 200 | Passou |
| T12b | idem | banco: autor/categoria nulos | 1 linha | 1 | Passou |
| T13 | livro criado | criar autor com `livro_id` | 200 + msg "vinculado ao livro" | 200 + msg | Passou |
| T13b | idem | banco: `livro.autor` = nome | 1 | 1 | Passou |
| T14 | idem | GET autores traz `livros` vinculados | título presente | presente | Passou |
| T15/T15b | idem | criar categoria com `livro_id` | 200 + `livro.categoria`=código | ok | Passou |
| T16 | idem | GET categorias traz `livros` | título presente | presente | Passou |
| T17/T17b | vínculo ativo | editar livro sem autor/categoria | 200 e vínculo preservado | ok | Passou |
| T18/T18b | vínculo ativo | editar autor (renome) | 200 e livro mostra nome novo | ok | Passou |
| T19/T19b | vínculo ativo | editar categoria (troca código) | 200 e livro mostra código novo | ok | Passou |
| T20 | 2º livro | re-vincular autor a outro livro | 200; 2º livro recebe autor; 1º mantém | ok | Passou |
| T21/T21b | — | criar autor com `livro_id=99999` | 400 e rollback | 400 / 0 linhas | Passou |
| T22/T22b | vínculos ativos | busca pública por autor e por código | encontra o livro | encontra | Passou |
| T23–T23c | — | excluir autor | 200; autor some; livro mantém o texto | ok | Passou |
| T24–T27 | — | excluir categoria e livros de teste | 200 e banco limpo | ok | Passou |
| T28/T28b | — | livro.php legado sem autor/categoria | 200 e nulos | ok | Passou |

## 4. Teste E2E (Playwright MCP)

| ID | Passos | Resultado |
| --- | --- | --- |
| E01 | login admin -> admin.html | Painel carrega com "Sessão: admin (administrador)" | 
| E02 | aba Livros -> formulário | Sem campos Autor/Categoria; aviso presente; tabela com vínculos | 
| E03 | criar "E2E O Cortiço" (sem autor/categoria) | Pop-up "Livro cadastrado com sucesso!" | 
| E04 | aba Autores -> select "Livro a vincular" | Opções: Nenhum vínculo, Dom Casmurro, E2E O Cortiço | 
| E05 | criar autor selecionando o livro | Pop-up "Autor cadastrado e vinculado ao livro \"E2E O Cortiço\"!"; coluna Livro(s) preenchida | 
| E06 | aba Categorias -> criar categoria vinculada | Pop-up "Categoria cadastrada e vinculada ao livro \"E2E O Cortiço\"!" | 
| E07 | Editar o autor | Vínculo pré-selecionado no select ("Editando #8") | 
| E08 | biblioteca.html -> detalhe do livro | Autor "Aluísio Azevedo (E2E)"; categoria "e2e-nat" | 
| E09 | console do navegador | Nenhum erro de aplicação; único 404 é `capa.php?id=1` — o banco de teste referencia uma capa que não foi copiada para o `/tmp` (no projeto real o arquivo existe em `data/capas/`) |

Evidências: `docs/evidencias/evidencia-admin-aba-livros-sem-autor.png` e
`docs/evidencias/evidencia-admin-aba-autores-vinculo.png`.

## 5. Auditoria de segurança

| Item | Veredito | Detalhe |
| --- | --- | --- |
| Autenticação/autorização | OK | `exigirAdmin()` continua antes de qualquer conexão ou escrita nos 3 endpoints alterados; T01 confirma 401 sem sessão |
| CSRF | OK | Validação por `hash_equals` mantida; T47/T12b (sem token / token errado) |
| SQL injection | OK | Todas as queries novas/alteradas usam prepared statements; `livro_id` passa por `(int)` e verificação de existência; sem concatenação de entrada |
| XSS | OK | Nenhum `innerHTML`/`eval` em `src/js/`; novos valores passam por `textContent` (função `celula` e `nucleo.modal`); CSP mantida |
| Transações | OK | Criar/editar autor/categoria com vínculo rodam em transação única; `livro_id` inexistente faz rollback (T21b) |
| Migração de banco | OK | Idempotente (detecta pelo DDL), transacional (ou migra tudo ou nada), preserva FK de `emprestimo` e índices; testada em cópia com dados |
| Segredos | OK | Nenhuma chave/credencial no código; admin continua no `.env` |
| Upload de capa | Sem mudança | Validação por `finfo` e nome aleatório mantidos |

Achados e limitações deliberadas (nenhuma gravidade alta):

| ID | Severidade | Achado |
| --- | --- | --- |
| A1 | média | O vínculo é por **texto**: dois autores com o mesmo nome compartilham os livros, e a propagação de renome afeta todos os livros com o nome antigo. Modelo correto para o escopo da prova; a alternativa (FK `autor_id` em `livro` ou tabela ponte N:N) está sugerida na seção 6 |
| A2 | baixa | Excluir autor/categoria **não limpa** o texto no livro (o acervo mantém a informação). Deliberado |
| A3 | baixa | Não há ação explícita de "desvincular" no editar (re-vincular a outro autor sobrescreve o vínculo do livro) |
| A4 | baixa | Na vitrine, o selo de categoria mostra o código cru quando ele não está no mapa fixo de `biblioteca.js` (ex.: "e2e-nat"); os 8 códigos originais continuam com nome bonito |
| A5 | informação | A migração roda sozinha na 1ª conexão após o deploy; recomendado backup do `data/biblioteca.db` antes (ver ações manuais) |
| A6 | informação | `www/livro.html` (formulário legado) ainda pede autor/categoria no navegador; o servidor agora tolera. Página legada sem uso no fluxo novo |

## 6. Sugestões e UI/UX (não aplicadas — decisão do Samuel)

1. Normalizar o vínculo: `autor_id` em `livro` (1:N) ou tabela ponte
   `livro_autor`/`livro_categoria` (N:N) — eliminaria os achados A1/A3 e
   permitiria "desvincular" com segurança.
2. Selo de categoria na vitrine resolvendo o nome pelo código (JOIN no
   `biblioteca.php` ou mapa dinâmico carregado do `admin_categorias.php`).
3. Botão "desvincular" no editar de autor/categoria.
4. Na aba Livros, mostrar um aviso discreto "sem autor/categoria" nas linhas
   onde o vínculo ainda não foi feito (hoje mostra "—").

## 7. Cobertura

Testado: os 3 endpoints alterados + `livro.php` legado (criar, editar, excluir,
vínculos, rollback, guards, CSRF), migração de banco com dados reais, fluxo
completo no navegador (login, 3 abas, pop-ups, pré-seleção, vitrine) e buscas
públicas. Não testado: upload de capa (fluxo sem alteração, coberto na rodada
anterior) e empréstimos (sem alteração nesta rodada).

## 8. Ações manuais

1. (Recomendado) Backup antes da 1ª execução com o código novo — a migração do
   banco é automática, mas é uma alteração de estrutura:
   `cp data/biblioteca.db data/biblioteca.db.antes-vinculos`
2. Subir o servidor e conferir: `php -S 0.0.0.0:8000 -t src router.php` ->
   login admin -> aba Livros (sem Autor/Categoria) -> aba Autores/Categorias
   (select "Livro a vincular").
3. `data/testes/fake.txt` e `data/testes/grande.bin` são resíduos de rodadas
   anteriores de QA (não rastreados pelo git) — apague se não usa.

## 9. Checklist final

| Item | Status |
| --- | --- |
| `php -l` nos 4 PHP alterados | OK |
| `node --check` nos 2 JS alterados | OK |
| Suíte de API (39 casos) | OK (39/39, duas rodadas) |
| E2E no navegador com evidências | OK (9 casos) |
| Falha grave de segurança aberta | Nenhuma |
| Migração de banco validada com dados | OK |
| Casos Pendente (humano) | Conferência visual do Samuel no item 8.2 |
