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

// CRUD de categorias so para o administrador (GET lista; POST cria/edita/exclui).
// A aba Categorias e tambem onde o livro recebe categoria: o formulario aceita
// um livro_id opcional e o vinculo e gravado em livro.categoria (codigo da
// categoria).

exigirAdmin();

// Grava o vinculo categoria -> livro: livro.categoria passa a guardar o codigo
// desta categoria. Devolve o titulo do livro vinculado, ou false se o id nao
// existe.
function vincularLivroCategoria(PDO $pdo, int $idLivro, string $codigo): bool|string {
    $stmt = $pdo->prepare('SELECT titulo FROM livro WHERE id = :id');
    $stmt->execute([':id' => $idLivro]);
    if ($stmt->fetchColumn() === false) {
        return false;
    }
    $stmt = $pdo->prepare('UPDATE livro SET categoria = :codigo WHERE id = :id');
    $stmt->execute([':codigo' => $codigo, ':id' => $idLivro]);
    $titulo = $pdo->prepare('SELECT titulo FROM livro WHERE id = :id');
    $titulo->execute([':id' => $idLivro]);
    return (string) $titulo->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    require_once __DIR__ . '/conexao.php';
    // "livros" = titulos dos livros que usam o codigo desta categoria.
    $stmt = $pdo->query("SELECT c.id, c.nome, c.descricao, c.codigo, c.status, c.localizacao, c.criado_em,
                                (SELECT GROUP_CONCAT(l.titulo, ' | ') FROM livro l WHERE l.categoria = c.codigo) AS livros
                           FROM categoria c
                          ORDER BY c.nome COLLATE NOCASE");
    responder(true, 'Lista carregada.', 200, ['categorias' => $stmt->fetchAll()]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(false, 'Metodo nao permitido.', 405);
}

if (!validarCsrf($_POST['csrf'] ?? null)) {
    responder(false, 'Token de seguranca invalido.', 403);
}

require_once __DIR__ . '/conexao.php';

$acao = (string) ($_POST['acao'] ?? 'criar');

// Excluir so precisa do id: trata antes de exigir os demais campos.
if ($acao === 'excluir') {
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        responder(false, 'Informe o id da categoria.', 400);
    }
    require_once __DIR__ . '/conexao.php';
    try {
        $stmt = $pdo->prepare('DELETE FROM categoria WHERE id = :id');
        $stmt->execute([':id' => $id]);
        responder(true, 'Categoria excluida.');
    } catch (PDOException $e) {
        error_log('Erro ao excluir categoria: ' . $e->getMessage());
        responder(false, 'Erro ao excluir a categoria.', 500);
    }
}

$nome = trim((string) ($_POST['nome'] ?? ''));
$descricao = trim((string) ($_POST['descricao'] ?? ''));
$codigo = trim((string) ($_POST['codigo'] ?? ''));
$status = trim((string) ($_POST['status'] ?? ''));
$localizacao = trim((string) ($_POST['localizacao'] ?? ''));

if ($nome === '' || $descricao === '' || $codigo === '' || $status === '' || $localizacao === '') {
    responder(false, 'Preencha todos os campos da categoria.', 400);
}
if (mb_strlen($nome) > 100 || mb_strlen($descricao) > 500 || mb_strlen($localizacao) > 150) {
    responder(false, 'Um dos campos excede o tamanho maximo.', 400);
}
if (mb_strlen($codigo) < 2 || mb_strlen($codigo) > 50) {
    responder(false, 'O codigo deve ter entre 2 e 50 caracteres.', 400);
}
if ($status !== 'ativa' && $status !== 'inativa') {
    responder(false, 'Selecione um status valido.', 400);
}

// Livro a vincular (opcional): em criar, o livro selecionado passa a usar esta
// categoria; em editar, o livro e re-vinculado e a troca de codigo propaga
// para os livros que usavam o codigo antigo. 0/ausente = sem novo vinculo.
$livroId = (int) ($_POST['livro_id'] ?? 0);
if ($livroId < 0) {
    responder(false, 'Livro para vinculo invalido.', 400);
}

try {
    if ($acao === 'editar') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            responder(false, 'Informe o id da categoria.', 400);
        }
        $stmt = $pdo->prepare('SELECT codigo FROM categoria WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $codigoAntigo = $stmt->fetchColumn();
        if ($codigoAntigo === false) {
            responder(false, 'Categoria nao encontrada.', 404);
        }
        $codigoAntigo = (string) $codigoAntigo;

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'UPDATE categoria SET nome = :nome, descricao = :descricao, codigo = :codigo,
                                      status = :status, localizacao = :localizacao WHERE id = :id'
            );
            $stmt->execute([
                ':nome' => $nome, ':descricao' => $descricao, ':codigo' => $codigo,
                ':status' => $status, ':localizacao' => $localizacao, ':id' => $id
            ]);
            // Troca de codigo propaga para os livros que usavam o antigo.
            if ($codigo !== $codigoAntigo) {
                $stmt = $pdo->prepare('UPDATE livro SET categoria = :novo WHERE categoria = :antigo');
                $stmt->execute([':novo' => $codigo, ':antigo' => $codigoAntigo]);
            }
            $tituloVinculado = '';
            if ($livroId > 0) {
                $tituloVinculado = vincularLivroCategoria($pdo, $livroId, $codigo);
                if ($tituloVinculado === false) {
                    $pdo->rollBack();
                    responder(false, 'O livro selecionado para vinculo nao foi encontrado.', 400);
                }
            }
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        responder(true, $tituloVinculado !== ''
            ? 'Categoria atualizada e vinculada ao livro "' . $tituloVinculado . '".'
            : 'Categoria atualizada.');
    }

    // criar (padrao)
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO categoria (nome, descricao, codigo, status, localizacao)
             VALUES (:nome, :descricao, :codigo, :status, :localizacao)'
        );
        $stmt->execute([
            ':nome' => $nome, ':descricao' => $descricao, ':codigo' => $codigo,
            ':status' => $status, ':localizacao' => $localizacao
        ]);
        $tituloVinculado = '';
        if ($livroId > 0) {
            $tituloVinculado = vincularLivroCategoria($pdo, $livroId, $codigo);
            if ($tituloVinculado === false) {
                $pdo->rollBack();
                responder(false, 'O livro selecionado para vinculo nao foi encontrado.', 400);
            }
        }
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    responder(true, $tituloVinculado !== ''
        ? 'Categoria cadastrada e vinculada ao livro "' . $tituloVinculado . '"!'
        : 'Categoria cadastrada com sucesso!');
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        responder(false, 'Ja existe uma categoria com este codigo.', 409);
    }
    error_log('Erro no CRUD de categoria: ' . $e->getMessage());
    responder(false, 'Erro ao salvar a categoria. Tente novamente.', 500);
}
