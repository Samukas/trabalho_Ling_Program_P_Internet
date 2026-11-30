<?php


function garantirCaminhoSessao(): void {
    // O save_path pode vir como "profundidade;caminho" (N;DIR); extrai o caminho.
    $caminho = (string) ini_get('session.save_path');
    if (strpos($caminho, ';') !== false) {
        $partes = explode(';', $caminho);
        $caminho = (string) end($partes);
    }
    if ($caminho !== '' && is_dir($caminho) && is_writable($caminho)) {
        return;
    }
    // 1) Pasta de sessoes do proprio projeto (data/sessoes, fora do DocumentRoot).
    $propria = dirname(__DIR__, 2) . '/data/sessoes';
    if (!is_dir($propria)) {
        @mkdir($propria, 0770, true);
    }
    if (is_dir($propria) && is_writable($propria)) {
        ini_set('session.save_path', $propria);
        return;
    }
    // 2) Ultimo recurso: pasta de temporarios do sistema (qualquer usuario grava).
    ini_set('session.save_path', sys_get_temp_dir());
}

function iniciarSessaoSegura(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    garantirCaminhoSessao();
    session_name('BIBSESS');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Strict',
        'secure' => !empty($_SERVER['HTTPS']),
        'path' => '/'
    ]);
    if (!@session_start()) {
        // Se o diretorio de sessoes (session.save_path) nao for gravavel pelo
        // usuario do PHP (www-data no Apache), a sessao nao persiste entre
        // requisicoes: o login responde 200 mas a proxima chamada nao acha a
        // sessao. Logamos para aparecer no error_log do Apache.
        $caminho = (string) ini_get('session.save_path');
        error_log('BIBSESS: session_start falhou. save_path=' . $caminho
            . ' gravavel=' . (is_dir($caminho) && is_writable($caminho) ? 'sim' : 'nao')
            . ' user=' . (get_current_user() ?: '?'));
    }
}

function csrfToken(): string {
    iniciarSessaoSegura();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function validarCsrf(?string $token): bool {
    iniciarSessaoSegura();
    return is_string($token)
        && !empty($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $token);
}

function ehAdmin(): bool {
    iniciarSessaoSegura();
    return ($_SESSION['tipo'] ?? '') === 'admin';
}

function ehUsuario(): bool {
    iniciarSessaoSegura();
    return ($_SESSION['tipo'] ?? '') === 'usuario';
}

function ehLogado(): bool {
    iniciarSessaoSegura();
    return in_array($_SESSION['tipo'] ?? '', ['admin', 'usuario'], true);
}

function usuarioLogadoId(): int {
    iniciarSessaoSegura();
    return (int) ($_SESSION['usuario_id'] ?? 0);
}

function exigirAdmin(): void {
    if (!ehAdmin()) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['ok' => false, 'mensagem' => 'Acesso restrito ao administrador. Faca login.']));
    }
}

function exigirUsuario(): void {
    if (!ehUsuario()) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['ok' => false, 'mensagem' => 'Faca login como usuario para acessar.']));
    }
}

function exigirLogin(): void {
    if (!ehLogado()) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['ok' => false, 'mensagem' => 'Faca login para acessar.']));
    }
}

function arquivoTentativasLogin(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
    return sys_get_temp_dir() . '/bib_login_' . md5($ip);
}

function loginBloqueadoAte(): int {
    $arquivo = arquivoTentativasLogin();
    if (!is_readable($arquivo)) {
        return 0;
    }
    $dados = json_decode((string) file_get_contents($arquivo), true);
    return is_array($dados) ? (int) ($dados['bloqueio_ate'] ?? 0) : 0;
}

function registrarFalhaLogin(): void {
    $arquivo = arquivoTentativasLogin();
    $dados = ['tentativas' => 0, 'bloqueio_ate' => 0];
    if (is_readable($arquivo)) {
        $lidos = json_decode((string) file_get_contents($arquivo), true);
        if (is_array($lidos)) {
            $dados = $lidos;
        }
    }
    $dados['tentativas'] = (int) ($dados['tentativas'] ?? 0) + 1;
    if ($dados['tentativas'] >= 5) {
        $dados['bloqueio_ate'] = time() + 60;
        $dados['tentativas'] = 0;
    }
    file_put_contents($arquivo, json_encode($dados), LOCK_EX);
}

function responderBloqueioLogin(): void {
    http_response_code(429);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'mensagem' => 'Muitas tentativas. Aguarde 60 segundos.']);
    exit;
}

function responderFalhaLogin(): void {
    registrarFalhaLogin();
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'mensagem' => 'Usuario ou senha incorretos.']);
    exit;
}
