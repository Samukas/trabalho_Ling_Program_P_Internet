<?php

require_once __DIR__ . '/seguranca.php';
enviarCabecalhosSeguranca();

require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    exit('Metodo nao permitido.');
}

iniciarSessaoSegura();

$tipo = $_SESSION['tipo'] ?? '';
$logado = in_array($tipo, ['admin', 'usuario'], true);

echo json_encode([
    'ok' => true,
    'logado' => $logado,
    'tipo' => $logado ? $tipo : null,
    'nome' => $logado ? ($_SESSION['usuario'] ?? '') : null,
    'usuario_id' => ehUsuario() ? usuarioLogadoId() : null
]);
