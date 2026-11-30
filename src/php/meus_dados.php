<?php

require_once __DIR__ . '/seguranca.php';
enviarCabecalhosSeguranca();

require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    exit('Metodo nao permitido.');
}

// Dados do usuario logado (sem a senha_hash) + historico de emprestimos.
// Usado pela pagina da conta (src/conta.html) e tambem serve de base para a
// copia de dados exigida pela LGPD (php/exportar_dados.php).
exigirUsuario();
require_once __DIR__ . '/conexao.php';

$uid = usuarioLogadoId();

$stmt = $pdo->prepare('SELECT id, nome, email, cpf, data_nascimento, telefone, tipo_usuario,
                             cep, endereco, complemento, cidade, estado, observacoes,
                             aceite_termos, criado_em
                        FROM usuario WHERE id = :uid');
$stmt->execute([':uid' => $uid]);
$usuario = $stmt->fetch();

if ($usuario === false) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'mensagem' => 'Usuario nao encontrado.']);
    exit;
}

$stmt = $pdo->prepare(
    'SELECT e.id, e.data_emprestimo, e.data_devolucao, e.status, e.observacao, e.criado_em,
            l.titulo AS livro_titulo, l.isbn AS livro_isbn
       FROM emprestimo e
       JOIN livro l ON l.id = e.livro_id
      WHERE e.usuario_id = :uid
      ORDER BY e.criado_em DESC, e.id DESC'
);
$stmt->execute([':uid' => $uid]);
$emprestimos = $stmt->fetchAll();

echo json_encode([
    'ok' => true,
    'usuario' => $usuario,
    'emprestimos' => $emprestimos
]);
