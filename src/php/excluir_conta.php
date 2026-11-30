<?php

require_once __DIR__ . '/seguranca.php';
enviarCabecalhosSeguranca();

require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

function responder(bool $ok, string $mensagem, int $codigo = 200): void {
    http_response_code($codigo);
    echo json_encode(['ok' => $ok, 'mensagem' => $mensagem]);
    exit;
}

// LGPD (art. 18, VI - direito a eliminacao): o usuario logado exclui a propria
// conta de vez, confirmando a senha. Exige sessao + token CSRF + senha.
// Os emprestimos do usuario somem junto (ON DELETE CASCADE no schema).

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(false, 'Metodo nao permitido.', 405);
}

exigirUsuario();

if (!validarCsrf($_POST['csrf'] ?? null)) {
    responder(false, 'Token de seguranca invalido. Recarregue a pagina e tente de novo.', 403);
}

require_once __DIR__ . '/conexao.php';

$senha = (string) ($_POST['senha'] ?? '');
if ($senha === '') {
    responder(false, 'Confirme sua senha para excluir a conta.', 400);
}

$uid = usuarioLogadoId();

$stmt = $pdo->prepare('SELECT senha_hash FROM usuario WHERE id = :uid');
$stmt->execute([':uid' => $uid]);
$usuario = $stmt->fetch();

if ($usuario === false || !password_verify($senha, $usuario['senha_hash'])) {
    responder(false, 'Senha incorreta. A conta nao foi excluida.', 401);
}

try {
    $del = $pdo->prepare('DELETE FROM usuario WHERE id = :uid');
    $del->execute([':uid' => $uid]);
} catch (PDOException $e) {
    error_log('Erro ao excluir conta: ' . $e->getMessage());
    responder(false, 'Nao foi possivel excluir a conta agora. Tente novamente.', 500);
}

// Encerra a sessao no servidor depois da exclusao.
iniciarSessaoSegura();
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();

responder(true, 'Sua conta e seus dados foram excluidos definitivamente (LGPD, art. 18, VI).');
