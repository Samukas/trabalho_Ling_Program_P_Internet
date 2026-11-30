<?php

require_once __DIR__ . '/seguranca.php';
enviarCabecalhosSeguranca();

require_once __DIR__ . '/conexao.php';

// Respostas em JSON: o cadastro é enviado por js/cadastro.js (fetch), que
// mostra o pop-up de sucesso e devolve o usuário à página inicial.
function responder(int $codigo, string $mensagem): never {
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => $codigo === 200, 'mensagem' => $mensagem]);
    exit;
}

function cpfValido(string $cpf): bool {
    if (preg_match('/^(\d)\1{10}$/', $cpf)) {
        return false;
    }
    for ($t = 9; $t < 11; $t++) {
        $soma = 0;
        for ($i = 0; $i < $t; $i++) {
            $soma += (int) $cpf[$i] * ($t + 1 - $i);
        }
        $digito = ($soma * 10) % 11;
        if ($digito === 10) {
            $digito = 0;
        }
        if ($digito !== (int) $cpf[$t]) {
            return false;
        }
    }
    return true;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(405, 'Método não permitido.');
}

$nome = trim((string) ($_POST['nome'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$cpf = trim((string) ($_POST['cpf'] ?? ''));
$dataNascimento = trim((string) ($_POST['data_nascimento'] ?? ''));
$telefone = trim((string) ($_POST['telefone'] ?? ''));
$tipoUsuario = trim((string) ($_POST['tipo_usuario'] ?? ''));
$cep = trim((string) ($_POST['cep'] ?? ''));
$endereco = trim((string) ($_POST['endereco'] ?? ''));
$complemento = trim((string) ($_POST['complemento'] ?? ''));
$cidade = trim((string) ($_POST['cidade'] ?? ''));
$estado = trim((string) ($_POST['estado'] ?? ''));
$senha = (string) ($_POST['senha'] ?? '');
$confirmarSenha = (string) ($_POST['confirmar_senha'] ?? '');
$observacoes = trim((string) ($_POST['observacoes'] ?? ''));
$aceiteTermos = isset($_POST['aceite_termos']);

// A interface envia CPF, telefone e CEP com pontos, traços e parênteses
// (máscara visual); aqui ficam só os dígitos, que é o que o banco guarda.
$cpf = preg_replace('/\D+/', '', $cpf);
$telefone = preg_replace('/\D+/', '', $telefone);
$cep = preg_replace('/\D+/', '', $cep);

if (
    $nome === '' ||
    $email === '' ||
    $cpf === '' ||
    $dataNascimento === '' ||
    $tipoUsuario === '' ||
    $cep === '' ||
    $endereco === '' ||
    $cidade === '' ||
    $estado === '' ||
    $senha === '' ||
    $confirmarSenha === ''
) {
    responder(400, 'Preencha todos os campos obrigatórios do usuário.');
}

if (!$aceiteTermos) {
    responder(400, 'É obrigatório aceitar as regras de uso da biblioteca.');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    responder(400, 'Digite um e-mail válido.');
}

if (mb_strlen($nome) > 100 || mb_strlen($endereco) > 150 || mb_strlen($complemento) > 60
    || mb_strlen($cidade) > 80 || mb_strlen($observacoes) > 500) {
    responder(400, 'Um dos campos excede o tamanho máximo permitido.');
}

if (!preg_match('/^\d{11}$/', $cpf) || !cpfValido($cpf)) {
    responder(400, 'Digite um CPF válido.');
}

if ($telefone !== '' && !preg_match('/^\d{10,11}$/', $telefone)) {
    responder(400, 'Digite um telefone válido com DDD (10 ou 11 dígitos).');
}

if (!preg_match('/^\d{8}$/', $cep)) {
    responder(400, 'Digite um CEP válido com 8 dígitos.');
}

// Cadastro é para aluno, professor e funcionário. Visitante só consulta o
// acervo e não precisa de conta.
$tiposPermitidos = ['aluno', 'professor', 'funcionario'];
if (!in_array($tipoUsuario, $tiposPermitidos, true)) {
    responder(400, 'Selecione um tipo de usuário válido.');
}

$estadosPermitidos = [
    'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO',
    'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI',
    'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'
];
if (!in_array($estado, $estadosPermitidos, true)) {
    responder(400, 'Selecione um estado válido.');
}

// O "|" no formato zera a hora (00:00): sem ele, createFromFormat herda a
// hora atual e o diff() perde 1 ano no dia do aniversario.
$data = DateTimeImmutable::createFromFormat('Y-m-d|', $dataNascimento);
$errosData = DateTimeImmutable::getLastErrors();
if (
    $data === false ||
    ($errosData !== false && ($errosData['warning_count'] > 0 || $errosData['error_count'] > 0)) ||
    $data > new DateTimeImmutable('today')
) {
    responder(400, 'A data de nascimento é inválida.');
}

// Idade mínima de 17 anos, conferida pela data completa (não basta o ano).
$idade = (int) (new DateTimeImmutable('today'))->diff($data)->y;
if ($idade < 17) {
    responder(400, 'O cadastro exige pelo menos 17 anos completos.');
}

$tamanhoSenha = strlen($senha);
if ($tamanhoSenha < 8 || $tamanhoSenha > 72) {
    responder(400, 'A senha deve ter entre 8 e 72 caracteres.');
}

if (!hash_equals($senha, $confirmarSenha)) {
    responder(400, 'As senhas não conferem.');
}

$senhaHash = password_hash($senha, PASSWORD_DEFAULT);

try {
    $sql = 'INSERT INTO usuario (
                nome, email, cpf, data_nascimento, telefone, tipo_usuario,
                cep, endereco, complemento, cidade, estado, senha_hash,
                observacoes, aceite_termos
            ) VALUES (
                :nome, :email, :cpf, :data_nascimento, :telefone, :tipo_usuario,
                :cep, :endereco, :complemento, :cidade, :estado, :senha_hash,
                :observacoes, :aceite_termos
            )';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':nome' => $nome,
        ':email' => $email,
        ':cpf' => $cpf,
        ':data_nascimento' => $dataNascimento,
        ':telefone' => $telefone !== '' ? $telefone : null,
        ':tipo_usuario' => $tipoUsuario,
        ':cep' => $cep,
        ':endereco' => $endereco,
        ':complemento' => $complemento !== '' ? $complemento : null,
        ':cidade' => $cidade,
        ':estado' => $estado,
        ':senha_hash' => $senhaHash,
        ':observacoes' => $observacoes !== '' ? $observacoes : null,
        ':aceite_termos' => 1
    ]);

    responder(200, 'Cadastro realizado com sucesso!');
} catch (PDOException $e) {
    if (in_array($e->getCode(), ['23505', '23000'], true)) { // 23505=PostgreSQL, 23000=SQLite
        responder(409, 'Já existe um usuário cadastrado com este e-mail ou CPF.');
    }
    error_log('Erro ao cadastrar usuário: ' . $e->getMessage());
    responder(500, 'Erro ao cadastrar usuário. Tente novamente.');
}
