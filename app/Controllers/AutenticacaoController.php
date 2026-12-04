<?php
declare(strict_types=1);

final class AutenticacaoController
{
    public function __construct(private Usuario $usuarios) {}

    public function login(): void
    {
        $this->exibir('login');
    }

    public function cadastro(): void
    {
        $this->exibir('cadastro');
    }

    public function registrar(): void
    {
        $validacao = Usuario::validar($_POST);
        $dados = $validacao['dados'];
        $erros = $validacao['erros'];
        if (!$erros) {
            try {
                $this->usuarios->cadastrar($dados, $_POST['senha']);
            } catch (PDOException $erro) {
                if (!emailDuplicado($erro)) throw $erro;
                $erros['email'] = 'Este e-mail já possui uma conta.';
            }
        }
        if ($erros) {
            http_response_code(422);
            $this->exibir('cadastro', $dados, $erros);
            return;
        }
        $_SESSION['mensagem'] = 'Conta criada com sucesso. Entre com seu e-mail e senha.';
        header('Location: ?acao=login', true, 303);
    }

    public function entrar(): void
    {
        $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        $senha = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';
        $usuario = null;
        if (strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL)
            && strlen($senha) <= 72 && !str_contains($senha, "\0")) {
            $usuario = $this->usuarios->autenticar($email, $senha);
        }
        if ($usuario === null) {
            http_response_code(401);
            $this->exibir('login', ['email' => $email, 'nome' => ''], ['geral' => 'E-mail ou senha incorretos.']);
            return;
        }
        session_regenerate_id(true);
        $_SESSION = ['usuario' => $usuario];
        header('Location: ?acao=listar', true, 303);
    }

    public function sair(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        header('Location: ?acao=login', true, 303);
    }

    private function exibir(string $tela, array $dados = ['nome' => '', 'email' => ''], array $erros = []): void
    {
        $mensagem = $_SESSION['mensagem'] ?? '';
        unset($_SESSION['mensagem']);
        require __DIR__ . '/../Views/autenticacao.php';
    }
}
