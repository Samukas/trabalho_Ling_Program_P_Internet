<?php

require_once __DIR__ . '/seguranca.php';

require_once __DIR__ . '/auth.php';

// LGPD (art. 18, VI - portabilidade) + Marco Civil da Internet (art. 7, VII):
// o usuario logado baixa uma copia dos proprios dados em JSON. So devolve os
// dados da propria sessao — nunca de outro usuario.

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    exit('Metodo nao permitido.');
}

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
    exit('Usuario nao encontrado.');
}

$stmt = $pdo->prepare(
    'SELECT e.id, e.data_emprestimo, e.data_devolucao, e.status, e.observacao, e.criado_em,
            l.titulo AS livro_titulo, l.isbn AS livro_isbn, l.autor AS livro_autor
       FROM emprestimo e
       JOIN livro l ON l.id = e.livro_id
      WHERE e.usuario_id = :uid
      ORDER BY e.criado_em DESC, e.id DESC'
);
$stmt->execute([':uid' => $uid]);

$export = [
    'exportado_em' => date('c'),
    'titular' => $usuario,
    'emprestimos' => $stmt->fetchAll(),
    'base_legal' => 'LGPD (Lei 13.709/2018, art. 18, VI) e Marco Civil da Internet (Lei 12.965/2014, art. 7, VII)'
];

header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="meus-dados-biblioteca.json"');
echo json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
