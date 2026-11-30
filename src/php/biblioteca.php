<?php

require_once __DIR__ . '/seguranca.php';
enviarCabecalhosSeguranca();

require_once __DIR__ . '/conexao.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'mensagem' => 'Metodo nao permitido.']);
    exit;
}

// Busca no acervo: q pode trazer varios termos separados por ";"
// Ex.: "dom casmurro; machado de assis; ficcao" — cada termo casa em titulo,
// autor OU categoria, e todos os termos precisam casar (AND entre eles).
// A busca aceita no maximo 260 caracteres (contando os ";"), mesmo limite do
// campo na interface.
$q = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($q) > 260) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'mensagem' => 'A busca aceita no maximo 260 caracteres.']);
    exit;
}
$termos = array_values(array_filter(array_map('trim', explode(';', $q)), function ($t) {
    return $t !== '';
}));

$sql = 'SELECT id, titulo, autor, isbn, editora, ano_publicacao, categoria, idioma,
               estoque, disponivel_emprestimo, sinopse, capa
          FROM livro
         WHERE disponivel_emprestimo = 1';
$params = [];
foreach ($termos as $i => $termo) {
    $termoLike = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $termo) . '%';
    $sql .= " AND (titulo LIKE :t$i ESCAPE '\\' OR autor LIKE :t$i ESCAPE '\\' OR categoria LIKE :t$i ESCAPE '\\')";
    $params[":t$i"] = $termoLike;
}
$sql .= ' ORDER BY titulo COLLATE NOCASE';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$livros = $stmt->fetchAll();

echo json_encode([
    'ok' => true,
    'total' => count($livros),
    'termos' => $termos,
    'livros' => $livros
]);
