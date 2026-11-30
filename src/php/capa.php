<?php

require_once __DIR__ . '/seguranca.php';
enviarCabecalhosSeguranca();

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/conexao.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    exit('Metodo nao permitido.');
}

// Serve a capa de um livro. A imagem fica em data/capas/ (raiz do projeto,
// FORA do DocumentRoot src/), entao nenhuma URL baixa a pasta; ela so e
// alcancavel por este endpoint. O nome do arquivo vem do banco (gravado no
// upload validado do php/admin_livros.php) e o mime e re-detectado aqui,
// nunca confiado na extensao enviada pelo navegador.
$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    exit('Id invalido.');
}

$stmt = $pdo->prepare('SELECT capa FROM livro WHERE id = :id');
$stmt->execute([':id' => $id]);
$livro = $stmt->fetch();

$nomeArquivo = ($livro !== false && !empty($livro['capa'])) ? basename((string) $livro['capa']) : '';
$raizCapas = realpath(__DIR__ . '/../../data/capas');
$caminho = ($raizCapas !== false && $nomeArquivo !== '') ? $raizCapas . '/' . $nomeArquivo : '';

if ($nomeArquivo === '' || !is_file($caminho)) {
    http_response_code(404);
    exit('Capa nao encontrada.');
}

$mimes = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'webp' => 'image/webp',
    'gif'  => 'image/gif'
];
$extensao = strtolower(pathinfo($nomeArquivo, PATHINFO_EXTENSION));
if (!isset($mimes[$extensao])) {
    http_response_code(404);
    exit('Capa invalida.');
}

header('Content-Type: ' . $mimes[$extensao]);
header('Content-Length: ' . (string) filesize($caminho));
header('Cache-Control: no-cache');
readfile($caminho);
