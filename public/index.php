<?php
declare(strict_types=1);

$caminho = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (PHP_SAPI === 'cli-server' && in_array($caminho, ['/assets/style.css', '/assets/cep.js'], true)) {
    return false;
}

header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

session_name('cadastro_clientes_nuvem');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax', 'use_strict_mode' => true,
    'cookie_secure' => getenv('APP_ENV') === 'production']);

require __DIR__ . '/../app/suporte.php';
require __DIR__ . '/../app/Models/Usuario.php';
require __DIR__ . '/../app/Models/Cliente.php';
require __DIR__ . '/../app/Models/Pedido.php';
require __DIR__ . '/../app/Services/ViaCepService.php';
require __DIR__ . '/../app/Controllers/AutenticacaoController.php';
require __DIR__ . '/../app/Controllers/ClienteController.php';
require __DIR__ . '/../app/Controllers/PedidoController.php';

$acao = $_GET['acao'] ?? 'listar';
$rotas = [
    'login' => 'GET', 'cadastro' => 'GET', 'registrar' => 'POST', 'entrar' => 'POST', 'sair' => 'POST',
    'listar' => 'GET', 'novo' => 'GET', 'editar' => 'GET', 'salvar' => 'POST',
    'excluir' => 'GET', 'excluir_confirmado' => 'POST',
    'pedidos' => 'GET', 'pedido_novo' => 'GET', 'pedido_editar' => 'GET', 'pedido_salvar' => 'POST',
    'pedido_excluir' => 'GET', 'pedido_excluir_confirmado' => 'POST', 'cep' => 'GET', 'saude' => 'GET',
];
if (!is_string($acao) || !isset($rotas[$acao]) || !in_array($caminho, ['/', '/index.php'], true)) {
    http_response_code(404);
    exit('Página não encontrada.');
}
if ($_SERVER['REQUEST_METHOD'] !== $rotas[$acao]) {
    header('Allow: ' . $rotas[$acao]);
    http_response_code(405);
    exit('Método não permitido.');
}
if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 16384) {
    http_response_code(413);
    exit('O formulário enviado é muito grande.');
}

$publicas = ['login', 'cadastro', 'registrar', 'entrar', 'saude'];
if (!in_array($acao, $publicas, true) && usuarioAtual() === null) {
    if ($acao === 'cep') {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['erro' => 'Entre na sua conta para consultar o CEP.']));
    }
    header('Location: ?acao=login', true, 303);
    exit;
}
if (in_array($acao, ['login', 'cadastro', 'registrar', 'entrar'], true) && usuarioAtual() !== null) {
    header('Location: ?acao=listar', true, 303);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrf(), $token)) {
        http_response_code(403);
        exit('O formulário expirou. Volte à página anterior, atualize e tente novamente.');
    }
}

try {
    $banco = require __DIR__ . '/../config/banco.php';
    if ($acao === 'saude') {
        $banco->query('SELECT 1');
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'ok', 'banco' => $banco->getAttribute(PDO::ATTR_DRIVER_NAME)]);
        exit;
    }
    $autenticacao = new AutenticacaoController(new Usuario($banco));
    if (in_array($acao, ['login', 'cadastro', 'registrar', 'entrar', 'sair'], true)) {
        $metodos = ['login' => 'login', 'cadastro' => 'cadastro', 'registrar' => 'registrar', 'entrar' => 'entrar', 'sair' => 'sair'];
        $autenticacao->{$metodos[$acao]}();
        exit;
    }

    $usuarioId = usuarioAtual()['id'];
    $clientes = new Cliente($banco, $usuarioId);
    $controller = new ClienteController($clientes);
    $pedidos = new PedidoController(new Pedido($banco, $usuarioId), $clientes);
    switch ($acao) {
        case 'listar': $controller->listar(); break;
        case 'novo': $controller->novo(); break;
        case 'editar': $controller->editar(); break;
        case 'salvar': $controller->salvar(); break;
        case 'excluir': $controller->excluir(); break;
        case 'excluir_confirmado': $controller->excluir(true); break;
        case 'pedidos': $pedidos->listar(); break;
        case 'pedido_novo': $pedidos->novo(); break;
        case 'pedido_editar': $pedidos->editar(); break;
        case 'pedido_salvar': $pedidos->salvar(); break;
        case 'pedido_excluir': $pedidos->excluir(); break;
        case 'pedido_excluir_confirmado': $pedidos->excluir(true); break;
        case 'cep': $controller->consultarCep(); break;
    }
} catch (Throwable $erro) {
    $sqlState = $erro instanceof PDOException && preg_match('/^[A-Z0-9]{5}$/D', (string) $erro->getCode())
        ? '; SQLSTATE ' . $erro->getCode() : '';
    error_log('Falha interna na ação ' . $acao . ' (' . get_class($erro) . $sqlState
        . '; ' . basename($erro->getFile()) . ':' . $erro->getLine() . ').');
    http_response_code(500);
    if ($acao === 'saude') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'indisponivel']);
    } elseif ($acao === 'cep') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['erro' => 'Não foi possível consultar o CEP. Preencha o endereço manualmente.']);
    } else {
        echo 'Não foi possível concluir a operação. Tente novamente.';
    }
}
