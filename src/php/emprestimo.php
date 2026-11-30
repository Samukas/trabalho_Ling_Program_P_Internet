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

function dataValida(string $data): bool {
    // O "|" zera a hora: sem ele, createFromFormat herda a hora atual e uma
    // devolucao no 7o dia e rejeitada (o CHECK do banco aceita ate 7 dias).
    $d = DateTimeImmutable::createFromFormat('Y-m-d|', $data);
    $erros = DateTimeImmutable::getLastErrors();
    return $d !== false
        && ($erros === false || ($erros['warning_count'] === 0 && $erros['error_count'] === 0));
}

$metodo = $_SERVER['REQUEST_METHOD'];

// GET: lista emprestimos. Admin ve todos (?status=pendente etc.); usuario comum
// ve so os proprios.
if ($metodo === 'GET') {
    exigirLogin();
    require_once __DIR__ . '/conexao.php';

    if (ehAdmin()) {
        $status = trim($_GET['status'] ?? '');
        $sql = 'SELECT e.id, e.data_emprestimo, e.data_devolucao, e.status, e.observacao, e.criado_em,
                       e.livro_id, l.titulo AS livro_titulo,
                       u.id AS usuario_id, u.nome AS usuario_nome, u.email AS usuario_email
                  FROM emprestimo e
                  JOIN usuario u ON u.id = e.usuario_id
                  JOIN livro l ON l.id = e.livro_id';
        $params = [];
        if ($status !== '') {
            $sql .= ' WHERE e.status = :status';
            $params[':status'] = $status;
        }
        $sql .= ' ORDER BY e.criado_em DESC, e.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    } else {
        $stmt = $pdo->prepare(
            'SELECT e.id, e.data_emprestimo, e.data_devolucao, e.status, e.observacao, e.criado_em,
                    e.livro_id, l.titulo AS livro_titulo
               FROM emprestimo e
               JOIN livro l ON l.id = e.livro_id
              WHERE e.usuario_id = :uid
              ORDER BY e.criado_em DESC, e.id DESC'
        );
        $stmt->execute([':uid' => usuarioLogadoId()]);
    }

    responder(true, 'Lista carregada.', 200, ['emprestimos' => $stmt->fetchAll()]);
}

// POST: usuario comum envia a solicitacao (carrinho de livros, cada um com sua
// data de devolucao). Tudo entra como status "pendente" e o admin aprova ou
// recusa no painel (php/aprovar_emprestimo.php).
if ($metodo === 'POST') {
    exigirUsuario();

    if (!validarCsrf($_POST['csrf'] ?? null)) {
        responder(false, 'Token de seguranca invalido. Recarregue a pagina e tente de novo.', 403);
    }

    require_once __DIR__ . '/conexao.php';

    $itens = json_decode($_POST['itens'] ?? '', true);
    if (!is_array($itens) || count($itens) === 0) {
        responder(false, 'O carrinho de emprestimo esta vazio.', 400);
    }
    if (count($itens) > 20) {
        responder(false, 'Uma solicitacao aceita no maximo 20 livros.', 400);
    }

    $hoje = new DateTimeImmutable('today');
    $limite = $hoje->modify('+7 days');

    $limpos = [];
    $vistos = [];
    foreach ($itens as $item) {
        if (!is_array($item)) {
            responder(false, 'Item de emprestimo invalido.', 400);
        }
        $livroId = (int) ($item['livro_id'] ?? 0);
        $devolucao = trim((string) ($item['data_devolucao'] ?? ''));
        if ($livroId <= 0 || !dataValida($devolucao)) {
            responder(false, 'Cada livro precisa de um id valido e uma data de devolucao valida.', 400);
        }
        $dDev = DateTimeImmutable::createFromFormat('Y-m-d|', $devolucao);
        if ($dDev < $hoje) {
            responder(false, 'A data de devolucao nao pode ser anterior a hoje.', 400);
        }
        if ($dDev > $limite) {
            responder(false, 'O emprestimo nao pode ultrapassar 7 dias.', 400);
        }
        if (isset($vistos[$livroId])) {
            responder(false, 'Ha livro repetido na solicitacao. Remova a duplicidade.', 400);
        }
        $vistos[$livroId] = true;
        $limpos[] = ['livro_id' => $livroId, 'data_devolucao' => $devolucao];
    }

    // Confere se cada livro existe, esta disponivel e tem estoque.
    $ids = array_column($limpos, 'livro_id');
    $placeholders = implode(',', array_map(fn($i) => ':id' . $i, array_keys($ids)));
    $params = [];
    foreach ($ids as $i => $id) {
        $params[':id' . $i] = $id;
    }
    $stmt = $pdo->prepare(
        "SELECT id, titulo, estoque, disponivel_emprestimo FROM livro WHERE id IN ($placeholders)"
    );
    $stmt->execute($params);
    $livros = [];
    foreach ($stmt->fetchAll() as $l) {
        $livros[(int) $l['id']] = $l;
    }
    foreach ($limpos as $item) {
        $l = $livros[$item['livro_id']] ?? null;
        if ($l === null) {
            responder(false, 'Livro nao encontrado no acervo.', 404);
        }
        if ((int) $l['disponivel_emprestimo'] !== 1) {
            responder(false, 'O livro "' . $l['titulo'] . '" nao esta disponivel para emprestimo.', 409);
        }
        if ((int) $l['estoque'] <= 0) {
            responder(false, 'O livro "' . $l['titulo'] . '" esta sem estoque no momento.', 409);
        }
    }

    $observacao = trim((string) ($_POST['observacao'] ?? ''));
    if (mb_strlen($observacao) > 500) {
        responder(false, 'A observacao excede 500 caracteres.', 400);
    }

    try {
        $pdo->beginTransaction();
        $insert = $pdo->prepare(
            'INSERT INTO emprestimo (usuario_id, livro_id, data_emprestimo, data_devolucao, status, observacao)
             VALUES (:uid, :livro, :hoje, :dev, \'pendente\', :obs)'
        );
        foreach ($limpos as $item) {
            $insert->execute([
                ':uid' => usuarioLogadoId(),
                ':livro' => $item['livro_id'],
                ':hoje' => $hoje->format('Y-m-d'),
                ':dev' => $item['data_devolucao'],
                ':obs' => $observacao !== '' ? $observacao : null
            ]);
        }
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Erro ao registrar solicitacao de emprestimo: ' . $e->getMessage());
        responder(false, 'Erro ao registrar a solicitacao. Tente novamente.', 500);
    }

    responder(true, 'Solicitacao enviada! O administrador vai aprovar ou recusar no painel.', 200, [
        'total' => count($limpos)
    ]);
}

responder(false, 'Metodo nao permitido.', 405);
