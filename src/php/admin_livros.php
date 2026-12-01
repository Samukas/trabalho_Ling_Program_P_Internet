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

// CRUD de livros so para o administrador (GET lista; POST cria/edita/exclui).
// O POST aceita tambem o upload da capa (imagem em data/capas/, servida por
// php/capa.php).
// O livro nasce SEM autor e SEM categoria: esses vinculos nao sao mais campos
// deste formulario — o admin liga o livro nas abas Autores e Categorias
// (php/admin_autores.php e php/admin_categorias.php), selecionando o livro.
// Por isso o editar NAO sobrescreve livro.autor/livro.categoria: quem muda
// esses campos sao as outras abas, nunca o formulario de livro.

exigirAdmin();

// ---------- capa (upload, troca e remocao) ----------

function pastaCapas(): string {
    $pasta = __DIR__ . '/../../data/capas';
    if (!is_dir($pasta) && !@mkdir($pasta, 0775, true) && !is_dir($pasta)) {
        return '';
    }
    return $pasta;
}

function apagarCapa(?string $nome): void {
    if ($nome === null || $nome === '') {
        return;
    }
    $pasta = pastaCapas();
    if ($pasta === '') {
        return;
    }
    $caminho = $pasta . '/' . basename($nome);
    if (is_file($caminho)) {
        @unlink($caminho);
    }
}

// Valida e grava o arquivo enviado; devolve o nome gerado ou '' quando nada
// foi enviado. O nome original do cliente e descartado; o mime e detectado
// pelo conteudo (finfo), nao pela extensao.
function salvarCapaUpload(array $arquivo): string {
    if (($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    if (($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        responder(false, 'Falha no upload da capa. Tente de novo.', 400);
    }
    if ((int) ($arquivo['size'] ?? 0) <= 0 || (int) $arquivo['size'] > 2 * 1024 * 1024) {
        responder(false, 'A capa deve ter no maximo 2 MB.', 400);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($arquivo['tmp_name']);
    $extensoes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if ($mime === false || !isset($extensoes[$mime])) {
        responder(false, 'A capa deve ser uma imagem JPG, PNG, WEBP ou GIF.', 400);
    }
    $pasta = pastaCapas();
    if ($pasta === '') {
        responder(false, 'Sem permissao para gravar capas no servidor.', 500);
    }
    $nome = 'capa-' . bin2hex(random_bytes(10)) . '.' . $extensoes[$mime];
    if (!move_uploaded_file($arquivo['tmp_name'], $pasta . '/' . $nome)) {
        responder(false, 'Nao foi possivel salvar a capa. Tente de novo.', 500);
    }
    return $nome;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    require_once __DIR__ . '/conexao.php';
    $stmt = $pdo->query('SELECT id, titulo, autor, isbn, editora, edicao, ano_publicacao,
                               numero_paginas, categoria, idioma, sinopse, estoque,
                               disponivel_emprestimo, capa, criado_em
                          FROM livro ORDER BY titulo COLLATE NOCASE');
    responder(true, 'Lista carregada.', 200, ['livros' => $stmt->fetchAll()]);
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
        responder(false, 'Informe o id do livro.', 400);
    }
    require_once __DIR__ . '/conexao.php';
    try {
        $stmt = $pdo->prepare('SELECT capa FROM livro WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $livro = $stmt->fetch();
        if ($livro !== false) {
            apagarCapa($livro['capa'] ?? null);
        }
        $stmt = $pdo->prepare('DELETE FROM livro WHERE id = :id');
        $stmt->execute([':id' => $id]);
        responder(true, 'Livro excluido.');
    } catch (PDOException $e) {
        error_log('Erro ao excluir livro: ' . $e->getMessage());
        responder(false, 'Erro ao excluir o livro.', 500);
    }
}

$titulo = trim((string) ($_POST['titulo'] ?? ''));
// autor/categoria nao vêm do formulario do painel; mantidos por compatibilidade
// com clientes antigos (vazios => nulo). O vinculo oficial e feito pelas abas
// Autores e Categorias, via livro_id.
$autor = array_key_exists('autor', $_POST) ? trim((string) $_POST['autor']) : '';
$categoria = array_key_exists('categoria', $_POST) ? trim((string) $_POST['categoria']) : '';
$isbn = trim((string) ($_POST['isbn'] ?? ''));
$editora = trim((string) ($_POST['editora'] ?? ''));
$edicao = (int) ($_POST['edicao'] ?? 1);
$ano = (int) ($_POST['ano_publicacao'] ?? 0);
$paginas = (int) ($_POST['numero_paginas'] ?? 0);
$idioma = trim((string) ($_POST['idioma'] ?? 'pt-BR'));
$sinopse = trim((string) ($_POST['sinopse'] ?? ''));
$estoque = (int) ($_POST['estoque'] ?? 1);
$disponivel = isset($_POST['disponivel_emprestimo']) ? 1 : 0;

if ($titulo === '' || $isbn === '' || $ano <= 0 || $paginas <= 0) {
    responder(false, 'Preencha titulo, ISBN, ano e paginas.', 400);
}
if (mb_strlen($titulo) > 200 || mb_strlen($autor) > 150 || mb_strlen($editora) > 100 || mb_strlen($sinopse) > 1000) {
    responder(false, 'Um dos campos excede o tamanho maximo.', 400);
}
if (!preg_match('/^(\d{10}|\d{13})$/', $isbn)) {
    responder(false, 'Informe um ISBN valido com 10 ou 13 digitos.', 400);
}
$anoAtual = (int) date('Y');
if ($ano < 1000 || $ano > $anoAtual) {
    responder(false, 'Ano de publicacao invalido.', 400);
}
if ($paginas < 1 || $paginas > 20000 || $edicao < 1 || $edicao > 50) {
    responder(false, 'Edicao ou numero de paginas invalido.', 400);
}
if ($estoque < 0 || $estoque > 9999) {
    responder(false, 'Estoque invalido.', 400);
}

try {
    if ($acao === 'editar') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            responder(false, 'Informe o id do livro.', 400);
        }

        // Capa: manter a atual, trocar por um upload novo ou remover.
        $stmt = $pdo->prepare('SELECT capa FROM livro WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $livroAtual = $stmt->fetch();
        if ($livroAtual === false) {
            responder(false, 'Livro nao encontrado.', 404);
        }
        $capaAtual = $livroAtual['capa'] ?? null;
        $capaNova = $capaAtual;
        if (!empty($_POST['remover_capa'])) {
            apagarCapa($capaAtual);
            $capaNova = null;
        }
        $enviada = salvarCapaUpload($_FILES['capa'] ?? []);
        if ($enviada !== '') {
            apagarCapa($capaAtual);
            $capaNova = $enviada;
        }

        // autor/categoria ficam de fora: o editar do livro nunca mexe no
        // vinculo (quem define e as abas Autores e Categorias).
        $stmt = $pdo->prepare(
            'UPDATE livro SET titulo = :titulo, isbn = :isbn, editora = :editora,
                              edicao = :edicao, ano_publicacao = :ano, numero_paginas = :paginas,
                              idioma = :idioma, sinopse = :sinopse,
                              estoque = :estoque, disponivel_emprestimo = :disp, capa = :capa
                            WHERE id = :id'
        );
        $stmt->execute([
            ':titulo' => $titulo, ':isbn' => $isbn,
            ':editora' => $editora !== '' ? $editora : null, ':edicao' => $edicao,
            ':ano' => $ano, ':paginas' => $paginas,
            ':idioma' => $idioma, ':sinopse' => $sinopse !== '' ? $sinopse : null,
            ':estoque' => $estoque, ':disp' => $disponivel, ':capa' => $capaNova, ':id' => $id
        ]);
        responder(true, 'Livro atualizado.');
    }

    $capaGravada = salvarCapaUpload($_FILES['capa'] ?? []);

    $stmt = $pdo->prepare(
        'INSERT INTO livro (titulo, autor, isbn, editora, edicao, ano_publicacao, numero_paginas,
                            categoria, idioma, sinopse, estoque, disponivel_emprestimo, capa)
         VALUES (:titulo, :autor, :isbn, :editora, :edicao, :ano, :paginas, :categoria,
                 :idioma, :sinopse, :estoque, :disp, :capa)'
    );
    $stmt->execute([
        ':titulo' => $titulo,
        ':autor' => $autor !== '' ? $autor : null,
        ':isbn' => $isbn,
        ':editora' => $editora !== '' ? $editora : null, ':edicao' => $edicao,
        ':ano' => $ano, ':paginas' => $paginas,
        ':categoria' => $categoria !== '' ? $categoria : null,
        ':idioma' => $idioma, ':sinopse' => $sinopse !== '' ? $sinopse : null,
        ':estoque' => $estoque, ':disp' => $disponivel, ':capa' => $capaGravada !== '' ? $capaGravada : null
    ]);
    responder(true, 'Livro cadastrado com sucesso!');
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        responder(false, 'Ja existe um livro com este ISBN.', 409);
    }
    error_log('Erro no CRUD de livro: ' . $e->getMessage());
    responder(false, 'Erro ao salvar o livro. Tente novamente.', 500);
}
