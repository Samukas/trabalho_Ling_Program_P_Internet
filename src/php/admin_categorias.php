<?php

require_once __DIR__ . '/seguranca.php';
enviarCabecalhosSeguranca();

require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

function responder(bool $ok, string $mensagem, int $codigo = 200, array $extra = []): void {
    http_response_code($codigo);
    echo json_encode(array_merge(['ok' => $ok, 'mensagem' => $mensagem], $extra));
    exit;
}

// CRUD de categorias so para o administrador (GET lista; POST cria/edita/exclui).

exigirAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    require_once __DIR__ . '/conexao.php';
    $stmt = $pdo->query('SELECT id, nome, descricao, codigo, status, localizacao, criado_em
                          FROM categoria ORDER BY nome COLLATE NOCASE');
    responder(true, 'Lista carregada.', 200, ['categorias' => $stmt->fetchAll()]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(false, 'Metodo nao permitido.', 405);
}

if (!validarCsrf($_POST['csrf'] ?? null)) {
    responder(false, 'Token de seguranca invalido.', 403);
}

require_once __DIR__ . '/conexao.php';

$acao = (string) ($_POST['acao'] ?? 'criar');

// Excluir so precisa do id: trata antes de exigir os demais campos.
if ($acao === 'excluir') {
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        responder(false, 'Informe o id da categoria.', 400);
    }
    require_once __DIR__ . '/conexao.php';
    try {
        $stmt = $pdo->prepare('DELETE FROM categoria WHERE id = :id');
        $stmt->execute([':id' => $id]);
        responder(true, 'Categoria excluida.');
    } catch (PDOException $e) {
        error_log('Erro ao excluir categoria: ' . $e->getMessage());
        responder(false, 'Erro ao excluir a categoria.', 500);
    }
}

$nome = trim((string) ($_POST['nome'] ?? ''));
$descricao = trim((string) ($_POST['descricao'] ?? ''));
$codigo = trim((string) ($_POST['codigo'] ?? ''));
$status = trim((string) ($_POST['status'] ?? ''));
$localizacao = trim((string) ($_POST['localizacao'] ?? ''));

if ($nome === '' || $descricao === '' || $codigo === '' || $status === '' || $localizacao === '') {
    responder(false, 'Preencha todos os campos da categoria.', 400);
}
if (mb_strlen($nome) > 100 || mb_strlen($descricao) > 500 || mb_strlen($localizacao) > 150) {
    responder(false, 'Um dos campos excede o tamanho maximo.', 400);
}
if (mb_strlen($codigo) < 2 || mb_strlen($codigo) > 50) {
    responder(false, 'O codigo deve ter entre 2 e 50 caracteres.', 400);
}
if ($status !== 'ativa' && $status !== 'inativa') {
    responder(false, 'Selecione um status valido.', 400);
}

try {
    if ($acao === 'editar') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            responder(false, 'Informe o id da categoria.', 400);
        }
        $stmt = $pdo->prepare(
            'UPDATE categoria SET nome = :nome, descricao = :descricao, codigo = :codigo,
                                  status = :status, localizacao = :localizacao WHERE id = :id'
        );
        $stmt->execute([
            ':nome' => $nome, ':descricao' => $descricao, ':codigo' => $codigo,
            ':status' => $status, ':localizacao' => $localizacao, ':id' => $id
        ]);
        responder(true, 'Categoria atualizada.');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO categoria (nome, descricao, codigo, status, localizacao)
         VALUES (:nome, :descricao, :codigo, :status, :localizacao)'
    );
    $stmt->execute([
        ':nome' => $nome, ':descricao' => $descricao, ':codigo' => $codigo,
        ':status' => $status, ':localizacao' => $localizacao
    ]);
    responder(true, 'Categoria cadastrada com sucesso!');
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        responder(false, 'Ja existe uma categoria com este codigo.', 409);
    }
    error_log('Erro no CRUD de categoria: ' . $e->getMessage());
    responder(false, 'Erro ao salvar a categoria. Tente novamente.', 500);
}
