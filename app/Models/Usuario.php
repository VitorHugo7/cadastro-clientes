<?php
declare(strict_types=1);

final class Usuario
{
    public function __construct(private PDO $banco) {}

    public static function validar(array $entrada): array
    {
        $dados = ['nome' => '', 'email' => ''];
        $erros = [];
        foreach (['nome' => 120, 'email' => 254] as $campo => $limite) {
            $valor = $entrada[$campo] ?? '';
            $dados[$campo] = is_string($valor) ? trim($valor) : '';
            $tamanho = preg_match_all('/./us', $dados[$campo]);
            if ($tamanho === false || $tamanho < 2 || $tamanho > $limite || preg_match('/[\x00-\x1F\x7F]/', $dados[$campo])) {
                $erros[$campo] = "Preencha este campo com 2 a {$limite} caracteres.";
            }
        }
        $dados['email'] = strtolower($dados['email']);
        if (!filter_var($dados['email'], FILTER_VALIDATE_EMAIL)) {
            $erros['email'] = 'Informe um e-mail válido.';
        }
        $senha = $entrada['senha'] ?? '';
        $confirmacao = $entrada['confirmacao_senha'] ?? '';
        if (!is_string($senha) || preg_match_all('/./us', $senha) < 8 || strlen($senha) > 72 || str_contains($senha, "\0")) {
            $erros['senha'] = 'Use pelo menos 8 caracteres e no máximo 72 bytes.';
        }
        if (!is_string($confirmacao) || $senha !== $confirmacao) {
            $erros['confirmacao_senha'] = 'As senhas não conferem.';
        }
        return ['dados' => $dados, 'erros' => $erros];
    }

    public function cadastrar(array $dados, string $senha): void
    {
        $consulta = $this->banco->prepare('INSERT INTO usuarios (nome, email, senha_hash) VALUES (:nome, :email, :senha_hash)');
        $consulta->execute(['nome' => $dados['nome'], 'email' => $dados['email'], 'senha_hash' => password_hash($senha, PASSWORD_DEFAULT)]);
    }

    public function autenticar(string $email, string $senha): ?array
    {
        $consulta = $this->banco->prepare('SELECT id, nome, email, senha_hash FROM usuarios WHERE LOWER(email) = :email');
        $consulta->execute(['email' => strtolower(trim($email))]);
        $usuario = $consulta->fetch();
        if (!$usuario || !password_verify($senha, $usuario['senha_hash'])) {
            return null;
        }
        return ['id' => (int) $usuario['id'], 'nome' => $usuario['nome'], 'email' => $usuario['email']];
    }
}
