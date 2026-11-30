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
} catch (PDOException $e) {
    error_log('Falha ao conectar no banco: ' . $e->getMessage());
    http_response_code(500);
    exit('Não foi possível conectar ao banco de dados.');
}
