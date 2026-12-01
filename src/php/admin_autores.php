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

// CRUD de autores so para o administrador (GET lista; POST cria/edita/exclui).
// A aba Autores e tambem onde o livro recebe autor: o formulario aceita um
// livro_id opcional e o vinculo e gravado em livro.autor (nome do autor).

exigirAdmin();

// Grava o vinculo autor -> livro: livro.autor passa a guardar o nome do autor.
// Devolve o titulo do livro vinculado, ou false quando o id nao existe.
function vincularLivroAutor(PDO $pdo, int $idLivro, string $nomeAutor) {
    $stmt = $pdo->prepare('UPDATE livro SET autor = :nome WHERE id = :id');
    $stmt->execute([':nome' => $nomeAutor, ':id' => $idLivro]);
    if ($stmt->rowCount() === 0) {
        return false;
    }
    $titulo = $pdo->prepare('SELECT titulo FROM livro WHERE id = :id');
    $titulo->execute([':id' => $idLivro]);
    return (string) $titulo->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    require_once __DIR__ . '/conexao.php';
    // "livros" = titulos dos livros cujo campo autor guarda o nome deste autor.
    $stmt = $pdo->query("SELECT id, nome, nacionalidade, data_nascimento, email, biografia, criado_em,
                                (SELECT GROUP_CONCAT(l.titulo, ' | ') FROM livro l WHERE l.autor = a.nome) AS livros
                           FROM autor a
                          ORDER BY a.nome COLLATE NOCASE");
    responder(true, 'Lista carregada.', 200, ['autores' => $stmt->fetchAll()]);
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
        responder(false, 'Informe o id do autor.', 400);
    }
    require_once __DIR__ . '/conexao.php';
    try {
        $stmt = $pdo->prepare('DELETE FROM autor WHERE id = :id');
        $stmt->execute([':id' => $id]);
        responder(true, 'Autor excluido.');
    } catch (PDOException $e) {
        error_log('Erro ao excluir autor: ' . $e->getMessage());
        responder(false, 'Erro ao excluir o autor.', 500);
    }
}

$nome = trim((string) ($_POST['nome'] ?? ''));
$nacionalidade = trim((string) ($_POST['nacionalidade'] ?? ''));
$dataNascimento = trim((string) ($_POST['data_nascimento'] ?? $_POST['dataNascimento'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$biografia = trim((string) ($_POST['biografia'] ?? ''));

if ($nome === '' || $nacionalidade === '' || $dataNascimento === '' || $email === '' || $biografia === '') {
    responder(false, 'Preencha todos os campos do autor.', 400);
}
if (mb_strlen($nome) > 150 || mb_strlen($nacionalidade) > 100 || mb_strlen($biografia) > 2000) {
    responder(false, 'Um dos campos excede o tamanho maximo.', 400);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
    responder(false, 'Digite um e-mail valido.', 400);
}
$d = DateTimeImmutable::createFromFormat('Y-m-d', $dataNascimento);
$erros = DateTimeImmutable::getLastErrors();
if ($d === false || ($erros !== false && ($erros['warning_count'] > 0 || $erros['error_count'] > 0)) || $d > new DateTimeImmutable('today')) {
    responder(false, 'A data de nascimento e invalida.', 400);
}

// Livro a vincular (opcional): em criar, o livro selecionado passa a ter este
// autor; em editar, o livro e re-vinculado e a troca de nome propaga para os
// livros que apontavam para o nome antigo. 0/ausente = sem novo vinculo.
$livroId = (int) ($_POST['livro_id'] ?? 0);
if ($livroId < 0) {
    responder(false, 'Livro para vinculo invalido.', 400);
}

try {
    if ($acao === 'editar') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            responder(false, 'Informe o id do autor.', 400);
        }
        $stmt = $pdo->prepare('SELECT nome FROM autor WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $autorAtual = $stmt->fetch();
        if ($autorAtual === false) {
            responder(false, 'Autor nao encontrado.', 404);
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'UPDATE autor SET nome = :nome, nacionalidade = :nac, data_nascimento = :nasc,
                                  email = :email, biografia = :bio WHERE id = :id'
            );
            $stmt->execute([
                ':nome' => $nome, ':nac' => $nacionalidade, ':nasc' => $dataNascimento,
                ':email' => $email, ':bio' => $biografia, ':id' => $id
            ]);
            if ($autorAtual['nome'] !== $nome) {
                // Mantem o vinculo consistente: livros que apontavam para o
                // nome antigo passam a apontar para o nome novo.
                $stmt = $pdo->prepare('UPDATE livro SET autor = :novo WHERE autor = :antigo');
                $stmt->execute([':novo' => $nome, ':antigo' => $autorAtual['nome']]);
            }
            $tituloVinculado = '';
            if ($livroId > 0) {
                $tituloVinculado = vincularLivroAutor($pdo, $livroId, $nome);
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
            ? 'Autor atualizado e vinculado ao livro "' . $tituloVinculado . '".'
            : 'Autor atualizado.');
    }

    // criar (padrao)
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO autor (nome, nacionalidade, data_nascimento, email, biografia)
             VALUES (:nome, :nac, :nasc, :email, :bio)'
        );
        $stmt->execute([
            ':nome' => $nome, ':nac' => $nacionalidade, ':nasc' => $dataNascimento,
            ':email' => $email, ':bio' => $biografia
        ]);
        $tituloVinculado = '';
        if ($livroId > 0) {
            $tituloVinculado = vincularLivroAutor($pdo, $livroId, $nome);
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
        ? 'Autor cadastrado e vinculado ao livro "' . $tituloVinculado . '"!'
        : 'Autor cadastrado com sucesso!');
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        responder(false, 'Ja existe um autor com este e-mail.', 409);
    }
    error_log('Erro no CRUD de autor: ' . $e->getMessage());
    responder(false, 'Erro ao salvar o autor. Tente novamente.', 500);
}
