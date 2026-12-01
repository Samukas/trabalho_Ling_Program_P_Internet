-- Schema SQLite da Biblioteca Virtual (ProvaN1).
-- O banco vive em data/biblioteca.db (raiz do projeto, FORA do DocumentRoot
-- src/) e este script roda sozinho na primeira conexao (ver src/php/conexao.php).
-- SQLite nao precisa de servidor instalado: funciona em qualquer PHP/XAMPP,
-- em Windows, Linux e macOS, sem configuracao de rede.

CREATE TABLE IF NOT EXISTS autor (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nome TEXT NOT NULL,
    nacionalidade TEXT NOT NULL,
    data_nascimento TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    biografia TEXT NOT NULL,
    criado_em TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS categoria (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nome TEXT NOT NULL,
    descricao TEXT NOT NULL,
    codigo TEXT NOT NULL UNIQUE,
    status TEXT NOT NULL CHECK (status IN ('ativa', 'inativa')),
    localizacao TEXT NOT NULL,
    criado_em TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS usuario (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nome TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    cpf TEXT NOT NULL UNIQUE,
    data_nascimento TEXT NOT NULL,
    telefone TEXT,
    tipo_usuario TEXT NOT NULL CHECK (tipo_usuario IN ('aluno', 'professor', 'funcionario')),
    cep TEXT NOT NULL,
    endereco TEXT NOT NULL,
    complemento TEXT,
    cidade TEXT NOT NULL,
    estado TEXT NOT NULL,
    senha_hash TEXT NOT NULL,
    observacoes TEXT,
    aceite_termos INTEGER NOT NULL DEFAULT 0 CHECK (aceite_termos IN (0, 1)),
    criado_em TEXT NOT NULL DEFAULT (datetime('now'))
);

-- autor e categoria sao opcionais no cadastro do livro: o livro nasce sem
-- vinculo e o admin preenche esses campos pelas abas Autores e Categorias do
-- painel (selecionando o livro existente), ver php/admin_autores.php e
-- php/admin_categorias.php. A pesquisa (php/biblioteca.php) continua casando
-- por esses textos quando estiverem preenchidos.
CREATE TABLE IF NOT EXISTS livro (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    titulo TEXT NOT NULL,
    autor TEXT,
    isbn TEXT NOT NULL UNIQUE,
    editora TEXT,
    edicao INTEGER NOT NULL DEFAULT 1 CHECK (edicao >= 1),
    ano_publicacao INTEGER NOT NULL CHECK (ano_publicacao >= 1000),
    numero_paginas INTEGER NOT NULL CHECK (numero_paginas >= 1),
    categoria TEXT,
    idioma TEXT NOT NULL DEFAULT 'pt-BR',
    sinopse TEXT,
    estoque INTEGER NOT NULL DEFAULT 1 CHECK (estoque >= 0),
    disponivel_emprestimo INTEGER NOT NULL DEFAULT 1 CHECK (disponivel_emprestimo IN (0, 1)),
    capa TEXT,
    criado_em TEXT NOT NULL DEFAULT (datetime('now'))
);

-- Cada linha e UM item de uma solicitacao de emprestimo (um livro com sua
-- data de devolucao individual). Varios itens do mesmo usuario podem ter a
-- mesma data de devolucao (livros "juntos"). O admin aprova/recusa item a
-- item; ao aprovar, o estoque do livro baixa 1 (ver php/aprovar_emprestimo.php).
CREATE TABLE IF NOT EXISTS emprestimo (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    usuario_id INTEGER NOT NULL REFERENCES usuario(id) ON DELETE CASCADE,
    livro_id INTEGER NOT NULL REFERENCES livro(id) ON DELETE CASCADE,
    data_emprestimo TEXT NOT NULL,
    data_devolucao TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'pendente'
        CHECK (status IN ('pendente', 'aprovado', 'recusado', 'devolvido')),
    observacao TEXT,
    criado_em TEXT NOT NULL DEFAULT (datetime('now')),
    CHECK (data_devolucao >= data_emprestimo),
    CHECK (julianday(data_devolucao) - julianday(data_emprestimo) <= 7)
);

CREATE INDEX IF NOT EXISTS idx_emprestimo_usuario ON emprestimo(usuario_id);
CREATE INDEX IF NOT EXISTS idx_emprestimo_livro ON emprestimo(livro_id);
CREATE INDEX IF NOT EXISTS idx_emprestimo_status ON emprestimo(status);
CREATE INDEX IF NOT EXISTS idx_livro_titulo ON livro(titulo);
CREATE INDEX IF NOT EXISTS idx_livro_autor ON livro(autor);
CREATE INDEX IF NOT EXISTS idx_livro_categoria ON livro(categoria);
