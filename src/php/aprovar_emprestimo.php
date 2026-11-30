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

// Admin aprecia uma solicitacao de emprestimo (item a item):
//   acao = "aprovar"  -> status vira "aprovado" e o estoque do livro baixa 1
//   acao = "recusar"  -> status vira "recusado"
// Tudo dentro de transacao para nao ficar emprestimo aprovado sem estoque.

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(false, 'Metodo nao permitido.', 405);
}

exigirAdmin();

if (!validarCsrf($_POST['csrf'] ?? null)) {
    responder(false, 'Token de seguranca invalido. Recarregue a pagina e tente de novo.', 403);
}

require_once __DIR__ . '/conexao.php';

$id = (int) ($_POST['id'] ?? 0);
$acao = (string) ($_POST['acao'] ?? '');

if ($id <= 0 || !in_array($acao, ['aprovar', 'recusar'], true)) {
    responder(false, 'Informe o id da solicitacao e a acao (aprovar ou recusar).', 400);
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'SELECT e.id, e.status, e.livro_id, l.titulo, l.estoque
           FROM emprestimo e
           JOIN livro l ON l.id = e.livro_id
          WHERE e.id = :id'
    );
    $stmt->execute([':id' => $id]);
    $item = $stmt->fetch();

    if ($item === false) {
        $pdo->rollBack();
        responder(false, 'Solicitacao nao encontrada.', 404);
    }
    if ($item['status'] !== 'pendente') {
        $pdo->rollBack();
        responder(false, 'Essa solicitacao ja foi apreciada (status: ' . $item['status'] . ').', 409);
    }

    if ($acao === 'aprovar') {
        if ((int) $item['estoque'] <= 0) {
            $pdo->rollBack();
            responder(false, 'O livro "' . $item['titulo'] . '" esta sem estoque. Recuse a solicitacao.', 409);
        }
        $up = $pdo->prepare("UPDATE emprestimo SET status = 'aprovado' WHERE id = :id");
        $up->execute([':id' => $id]);
        $down = $pdo->prepare('UPDATE livro SET estoque = estoque - 1 WHERE id = :livro');
        $down->execute([':livro' => (int) $item['livro_id']]);
        $pdo->commit();
        responder(true, 'Emprestimo do livro "' . $item['titulo'] . '" APROVADO. Estoque atualizado.');
    }

    $up = $pdo->prepare("UPDATE emprestimo SET status = 'recusado' WHERE id = :id");
    $up->execute([':id' => $id]);
    $pdo->commit();
    responder(true, 'Solicitacao do livro "' . $item['titulo'] . '" RECUSADA.');
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Erro ao apreciar emprestimo: ' . $e->getMessage());
    responder(false, 'Erro ao processar a solicitacao. Tente novamente.', 500);
}
