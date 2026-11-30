<?php

require_once __DIR__ . '/seguranca.php';
enviarCabecalhosSeguranca();

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

function responder(bool $ok, string $mensagem, int $codigo = 200, array $extra = []): void {
    http_response_code($codigo);
    echo json_encode(array_merge(['ok' => $ok, 'mensagem' => $mensagem], $extra));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(false, 'Metodo nao permitido.', 405);
}

// Login unificado: o mesmo formulario serve para o administrador (credenciais
// do .env: ADMIN_USER/ADMIN_PASS_HASH) e para o usuario comum (tabela usuario,
// por e-mail + senha_hash).
$identificador = trim($_POST['identificador'] ?? $_POST['email'] ?? '');
$senha = $_POST['senha'] ?? '';

if ($identificador === '' || $senha === '') {
    responder(false, 'Preencha o e-mail (ou usuario) e a senha.', 400);
}

if (mb_strlen($identificador) > 120 || strlen($senha) > 72) {
    responder(false, 'Credenciais fora do tamanho permitido.', 400);
}

if (loginBloqueadoAte() > time()) {
    responderBloqueioLogin();
}

iniciarSessaoSegura();

$adminUsuario = getenv('ADMIN_USER');
$adminHash = getenv('ADMIN_PASS_HASH');

// 1) Tenta o administrador do .env (falha fechado: sem as variaveis, pula).
if (
    $adminUsuario !== false && $adminUsuario !== '' &&
    $adminHash !== false && $adminHash !== '' &&
    hash_equals($adminUsuario, $identificador) &&
    password_verify($senha, $adminHash)
) {
    session_regenerate_id(true);
    $_SESSION['tipo'] = 'admin';
    $_SESSION['usuario'] = $adminUsuario;
    $_SESSION['usuario_id'] = 0;
    responder(true, 'Login realizado com sucesso!', 200, [
        'tipo' => 'admin',
        'nome' => $adminUsuario
    ]);
}

// 2) Tenta o usuario comum na tabela (e-mail + senha_hash). A conexao com o
// banco so abre aqui, depois de esgotada a via do administrador.
require_once __DIR__ . '/conexao.php';

// Hash de reserva: mantem o tempo de resposta parecido quando o e-mail nao
// existe, para nao revelar cadastros pelo tempo de resposta.
$hashReserva = password_hash('verificacao-de-reserva', PASSWORD_DEFAULT);

try {
    $stmt = $pdo->prepare(
        'SELECT id, nome, email, senha_hash
           FROM usuario
          WHERE email = :email
          LIMIT 1'
    );
    $stmt->execute([':email' => $identificador]);
    $usuario = $stmt->fetch();
} catch (PDOException $e) {
    error_log('Erro ao consultar usuario no login: ' . $e->getMessage());
    responder(false, 'Nao foi possivel validar o acesso agora. Tente novamente.', 500);
}

$hash = $usuario !== false ? $usuario['senha_hash'] : $hashReserva;

if ($usuario === false || !password_verify($senha, $hash)) {
    responderFalhaLogin();
}

session_regenerate_id(true);
$_SESSION['tipo'] = 'usuario';
$_SESSION['usuario_id'] = (int) $usuario['id'];
$_SESSION['usuario'] = $usuario['nome'];

responder(true, 'Login realizado com sucesso!', 200, [
    'tipo' => 'usuario',
    'nome' => $usuario['nome'],
    'email' => $usuario['email']
]);
