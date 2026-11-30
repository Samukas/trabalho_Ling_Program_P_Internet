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

// CRUD de usuarios so para o administrador (GET lista SEM senha_hash;
// POST cria/edita/exclui). A senha so entra como hash (password_hash).

exigirAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    require_once __DIR__ . '/conexao.php';
    $stmt = $pdo->query('SELECT id, nome, email, cpf, data_nascimento, telefone, tipo_usuario,
                               cep, endereco, complemento, cidade, estado, observacoes,
                               aceite_termos, criado_em
                          FROM usuario ORDER BY nome COLLATE NOCASE');
    responder(true, 'Lista carregada.', 200, ['usuarios' => $stmt->fetchAll()]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(false, 'Metodo nao permitido.', 405);
}

if (!validarCsrf($_POST['csrf'] ?? null)) {
    responder(false, 'Token de seguranca invalido.', 403);
}

require_once __DIR__ . '/conexao.php';

$acao = (string) ($_POST['acao'] ?? 'criar');
$id = (int) ($_POST['id'] ?? 0);
$nome = trim((string) ($_POST['nome'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$cpf = preg_replace('/\D+/', '', (string) ($_POST['cpf'] ?? ''));
$dataNascimento = trim((string) ($_POST['data_nascimento'] ?? ''));
$telefone = preg_replace('/\D+/', '', (string) ($_POST['telefone'] ?? ''));
$tipoUsuario = trim((string) ($_POST['tipo_usuario'] ?? ''));
$cep = preg_replace('/\D+/', '', (string) ($_POST['cep'] ?? ''));
$endereco = trim((string) ($_POST['endereco'] ?? ''));
$complemento = trim((string) ($_POST['complemento'] ?? ''));
$cidade = trim((string) ($_POST['cidade'] ?? ''));
$estado = trim((string) ($_POST['estado'] ?? ''));
$senha = (string) ($_POST['senha'] ?? '');
$observacoes = trim((string) ($_POST['observacoes'] ?? ''));

if ($acao === 'excluir') {
    if ($id <= 0) {
        responder(false, 'Informe o id do usuario.', 400);
    }
    try {
        $stmt = $pdo->prepare('DELETE FROM usuario WHERE id = :id');
        $stmt->execute([':id' => $id]);
        responder(true, 'Usuario excluido.');
    } catch (PDOException $e) {
        error_log('Erro ao excluir usuario: ' . $e->getMessage());
        responder(false, 'Erro ao excluir o usuario.', 500);
    }
}

// criar e editar exigem os campos basicos
if ($nome === '' || $email === '' || $cpf === '' || $dataNascimento === '' ||
    $tipoUsuario === '' || $cep === '' || $endereco === '' || $cidade === '' || $estado === '') {
    responder(false, 'Preencha todos os campos obrigatorios do usuario.', 400);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
    responder(false, 'Digite um e-mail valido.', 400);
}
if (!preg_match('/^\d{11}$/', $cpf)) {
    responder(false, 'O CPF deve ter 11 digitos.', 400);
}
// Mesmas regras do cadastro público: aluno, professor e funcionário
// (visitante não tem conta) e idade mínima de 17 anos.
$tiposPermitidos = ['aluno', 'professor', 'funcionario'];
if (!in_array($tipoUsuario, $tiposPermitidos, true)) {
    responder(false, 'Tipo de usuario invalido.', 400);
}
if (!preg_match('/^\d{8}$/', $cep)) {
    responder(false, 'O CEP deve ter 8 digitos.', 400);
}
if ($telefone !== '' && !preg_match('/^\d{10,11}$/', $telefone)) {
    responder(false, 'Telefone invalido.', 400);
}
if (mb_strlen($nome) > 100 || mb_strlen($endereco) > 150 || mb_strlen($complemento) > 60
    || mb_strlen($cidade) > 80 || mb_strlen($observacoes) > 500) {
    responder(false, 'Um dos campos excede o tamanho maximo.', 400);
}

// Idade minima de 17 anos, valendo para criar e editar. O "|" no formato
// zera a hora, senao o diff() perde 1 ano no dia do aniversario.
$nascimento = DateTimeImmutable::createFromFormat('Y-m-d|', $dataNascimento);
$errosData = DateTimeImmutable::getLastErrors();
if (
    $nascimento === false ||
    ($errosData !== false && ($errosData['warning_count'] > 0 || $errosData['error_count'] > 0)) ||
    $nascimento > new DateTimeImmutable('today')
) {
    responder(false, 'Data de nascimento invalida.', 400);
}
if ((int) (new DateTimeImmutable('today'))->diff($nascimento)->y < 17) {
    responder(false, 'O cadastro exige pelo menos 17 anos completos.', 400);
}

// Na criacao a senha e obrigatoria; na edicao, se vier vazia, mantem a atual.
if ($acao === 'criar' && (strlen($senha) < 8 || strlen($senha) > 72)) {
    responder(false, 'A senha deve ter entre 8 e 72 caracteres.', 400);
}
if ($acao === 'editar' && $senha !== '' && (strlen($senha) < 8 || strlen($senha) > 72)) {
    responder(false, 'A nova senha deve ter entre 8 e 72 caracteres.', 400);
}

try {
    if ($acao === 'editar') {
        if ($id <= 0) {
            responder(false, 'Informe o id do usuario.', 400);
        }
        if ($senha !== '') {
            $stmt = $pdo->prepare(
                'UPDATE usuario SET nome = :nome, email = :email, cpf = :cpf, data_nascimento = :nasc,
                                     telefone = :tel, tipo_usuario = :tipo, cep = :cep, endereco = :end,
                                     complemento = :comp, cidade = :cidade, estado = :uf,
                                     observacoes = :obs, senha_hash = :hash
                  WHERE id = :id'
            );
            $params = [
                ':nome' => $nome, ':email' => $email, ':cpf' => $cpf, ':nasc' => $dataNascimento,
                ':tel' => $telefone !== '' ? $telefone : null, ':tipo' => $tipoUsuario,
                ':cep' => $cep, ':end' => $endereco,
                ':comp' => $complemento !== '' ? $complemento : null, ':cidade' => $cidade,
                ':uf' => $estado, ':obs' => $observacoes !== '' ? $observacoes : null,
                ':hash' => password_hash($senha, PASSWORD_DEFAULT), ':id' => $id
            ];
        } else {
            $stmt = $pdo->prepare(
                'UPDATE usuario SET nome = :nome, email = :email, cpf = :cpf, data_nascimento = :nasc,
                                     telefone = :tel, tipo_usuario = :tipo, cep = :cep, endereco = :end,
                                     complemento = :comp, cidade = :cidade, estado = :uf,
                                     observacoes = :obs
                  WHERE id = :id'
            );
            $params = [
                ':nome' => $nome, ':email' => $email, ':cpf' => $cpf, ':nasc' => $dataNascimento,
                ':tel' => $telefone !== '' ? $telefone : null, ':tipo' => $tipoUsuario,
                ':cep' => $cep, ':end' => $endereco,
                ':comp' => $complemento !== '' ? $complemento : null, ':cidade' => $cidade,
                ':uf' => $estado, ':obs' => $observacoes !== '' ? $observacoes : null, ':id' => $id
            ];
        }
        $stmt->execute($params);
        responder(true, 'Usuario atualizado.');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO usuario (nome, email, cpf, data_nascimento, telefone, tipo_usuario, cep,
                              endereco, complemento, cidade, estado, senha_hash, observacoes, aceite_termos)
         VALUES (:nome, :email, :cpf, :nasc, :tel, :tipo, :cep, :end, :comp, :cidade, :uf,
                 :hash, :obs, 1)'
    );
    $stmt->execute([
        ':nome' => $nome, ':email' => $email, ':cpf' => $cpf, ':nasc' => $dataNascimento,
        ':tel' => $telefone !== '' ? $telefone : null, ':tipo' => $tipoUsuario,
        ':cep' => $cep, ':end' => $endereco,
        ':comp' => $complemento !== '' ? $complemento : null, ':cidade' => $cidade,
        ':uf' => $estado, ':hash' => password_hash($senha, PASSWORD_DEFAULT),
        ':obs' => $observacoes !== '' ? $observacoes : null
    ]);
    responder(true, 'Usuario cadastrado com sucesso!');
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        responder(false, 'Ja existe um usuario com este e-mail ou CPF.', 409);
    }
    error_log('Erro no CRUD de usuario: ' . $e->getMessage());
    responder(false, 'Erro ao salvar o usuario. Tente novamente.', 500);
}
