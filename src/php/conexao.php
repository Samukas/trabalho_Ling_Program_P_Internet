<?php

require_once __DIR__ . '/config.php';

// Banco SQLite em arquivo: data/biblioteca.db na raiz do projeto, FORA do
// DocumentRoot (src/), entao nenhuma URL baixa o banco. O arquivo e o schema
// sao criados sozinhos na primeira conexao — nao precisa instalar nem
// configurar servidor de banco (funciona igual em Windows, Linux e macOS).
$raizProjeto = realpath(__DIR__ . '/../..');
$dirDados = $raizProjeto . '/data';
if (!is_dir($dirDados)) {
    if (!@mkdir($dirDados, 0775, true) && !is_dir($dirDados)) {
        error_log('Sem permissao para criar a pasta data/ na raiz do projeto.');
        http_response_code(500);
        exit('Não foi possível preparar o banco de dados.');
    }
}
$arquivoBanco = $dirDados . '/biblioteca.db';

try {
    $pdo = new PDO('sqlite:' . $arquivoBanco, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');

    // Primeira execucao: aplica o schema (sql/schema.sql) se o banco estiver vazio.
    $temTabelas = (int) $pdo->query(
        "SELECT count(*) FROM sqlite_master WHERE type = 'table' AND name = 'usuario'"
    )->fetchColumn();
    if ($temTabelas === 0) {
        $schema = file_get_contents($raizProjeto . '/sql/schema.sql');
        if ($schema === false) {
            throw new PDOException('schema.sql nao encontrado em sql/schema.sql');
        }
        $pdo->exec($schema);
    }

    // Migracao idempotente: livro.autor e livro.categoria passaram a aceitar
    // nulo (o vinculo autor/categoria agora e gravado pelas abas Autores e
    // Categorias do painel, php/admin_autores.php e php/admin_categorias.php).
    // Se a tabela livro ainda tiver as colunas antigas NOT NULL, recria a
    // tabela preservando os dados, dentro de transacao: ou migra tudo ou nao
    // mexe em nada. Detecta pelo DDL gravado em sqlite_master.
    $ddlLivro = (string) $pdo->query(
        "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'livro'"
    )->fetchColumn();
    if (strpos($ddlLivro, 'autor TEXT NOT NULL') !== false) {
        $pdo->exec('PRAGMA foreign_keys = OFF');
        $pdo->beginTransaction();
        try {
            // foreign_keys OFF evita o DELETE implicito do DROP: com FK ligada,
            // dropar livro cascade apagaria todos os emprestimos.
            $pdo->exec('DROP TABLE IF EXISTS livro_migracao');
            $pdo->exec(
                'CREATE TABLE livro_migracao (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    titulo TEXT NOT NULL,
                    autor TEXT,
                    isbn TEXT NOT NULL UNIQUE,
                    editora TEXT,
                    edicao INTEGER NOT NULL DEFAULT 1 CHECK (edicao >= 1),
                    ano_publicacao INTEGER NOT NULL CHECK (ano_publicacao >= 1000),
                    numero_paginas INTEGER NOT NULL CHECK (numero_paginas >= 1),
                    categoria TEXT,
                    idioma TEXT NOT NULL DEFAULT \'pt-BR\',
                    sinopse TEXT,
                    estoque INTEGER NOT NULL DEFAULT 1 CHECK (estoque >= 0),
                    disponivel_emprestimo INTEGER NOT NULL DEFAULT 1 CHECK (disponivel_emprestimo IN (0, 1)),
                    capa TEXT,
                    criado_em TEXT NOT NULL DEFAULT (datetime(\'now\'))
                )'
            );
            $pdo->exec(
                'INSERT INTO livro_migracao
                        (id, titulo, autor, isbn, editora, edicao, ano_publicacao,
                         numero_paginas, categoria, idioma, sinopse, estoque,
                         disponivel_emprestimo, capa, criado_em)
                 SELECT id, titulo, autor, isbn, editora, edicao, ano_publicacao,
                        numero_paginas, categoria, idioma, sinopse, estoque,
                        disponivel_emprestimo, capa, criado_em
                   FROM livro'
            );
            $pdo->exec('DROP TABLE livro');
            $pdo->exec('ALTER TABLE livro_migracao RENAME TO livro');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_livro_titulo ON livro(titulo)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_livro_autor ON livro(autor)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_livro_categoria ON livro(categoria)');
            $pdo->commit();
            error_log('Migracao do banco aplicada: livro.autor e livro.categoria agora aceitam nulo.');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Falha na migracao da tabela livro: ' . $e->getMessage());
            throw $e;
        } finally {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }
    }
} catch (PDOException $e) {
    error_log('Falha ao conectar no banco: ' . $e->getMessage());
    http_response_code(500);
    exit('Não foi possível conectar ao banco de dados.');
}
