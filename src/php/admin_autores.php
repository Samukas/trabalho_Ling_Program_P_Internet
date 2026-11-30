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

// CRUD de autores so para o administrador (GET lista; POST cria/edita/exclui).

exigirAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    require_once __DIR__ . '/conexao.php';
    $stmt = $pdo->query('SELECT id, nome, nacionalidade, data_nascimento, email, biografia, criado_em
                          FROM autor ORDER BY nome COLLATE NOCASE');
    responder(true, 'Lista carregada.', 200, ['autores' => $stmt->fetchAll()]);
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
        responder(false, 'Informe o id do autor.', 400);
    }
    require_once __DIR__ . '/conexao.php';
    try {
        $stmt = $pdo->prepare('DELETE FROM autor WHERE id = :id');
        $stmt->execute([':id' => $id]);
        responder(true, 'Autor excluido.');
    } catch (PDOException $e) {
        error_log('Erro ao excluir autor: ' . $e->getMessage());
        responder(false, 'Erro ao excluir o autor.', 500);
    }
}

$nome = trim((string) ($_POST['nome'] ?? ''));
$nacionalidade = trim((string) ($_POST['nacionalidade'] ?? ''));
$dataNascimento = trim((string) ($_POST['data_nascimento'] ?? $_POST['dataNascimento'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$biografia = trim((string) ($_POST['biografia'] ?? ''));

if ($nome === '' || $nacionalidade === '' || $dataNascimento === '' || $email === '' || $biografia === '') {
    responder(false, 'Preencha todos os campos do autor.', 400);
}
if (mb_strlen($nome) > 150 || mb_strlen($nacionalidade) > 100 || mb_strlen($biografia) > 2000) {
    responder(false, 'Um dos campos excede o tamanho maximo.', 400);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
    responder(false, 'Digite um e-mail valido.', 400);
}
$d = DateTimeImmutable::createFromFormat('Y-m-d', $dataNascimento);
$erros = DateTimeImmutable::getLastErrors();
if ($d === false || ($erros !== false && ($erros['warning_count'] > 0 || $erros['error_count'] > 0)) || $d > new DateTimeImmutable('today')) {
    responder(false, 'A data de nascimento e invalida.', 400);
}

try {
    if ($acao === 'editar') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            responder(false, 'Informe o id do autor.', 400);
        }
        $stmt = $pdo->prepare(
            'UPDATE autor SET nome = :nome, nacionalidade = :nac, data_nascimento = :nasc,
                              email = :email, biografia = :bio WHERE id = :id'
        );
        $stmt->execute([
            ':nome' => $nome, ':nac' => $nacionalidade, ':nasc' => $dataNascimento,
            ':email' => $email, ':bio' => $biografia, ':id' => $id
        ]);
        responder(true, 'Autor atualizado.');
    }

    // criar (padrao)
    $stmt = $pdo->prepare(
        'INSERT INTO autor (nome, nacionalidade, data_nascimento, email, biografia)
         VALUES (:nome, :nac, :nasc, :email, :bio)'
    );
    $stmt->execute([
        ':nome' => $nome, ':nac' => $nacionalidade, ':nasc' => $dataNascimento,
        ':email' => $email, ':bio' => $biografia
    ]);
    responder(true, 'Autor cadastrado com sucesso!');
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        responder(false, 'Ja existe um autor com este e-mail.', 409);
    }
    error_log('Erro no CRUD de autor: ' . $e->getMessage());
    responder(false, 'Erro ao salvar o autor. Tente novamente.', 500);
}
