<?php
declare(strict_types=1);

final class Pedido
{
    public function __construct(private PDO $banco, private int $usuarioId) {}

    public function listar(): array
    {
        $consulta = $this->banco->prepare('SELECT p.*, c.nome AS cliente_nome FROM pedidos p JOIN clientes c ON c.id = p.cliente_id WHERE c.usuario_id = :usuario_id ORDER BY p.id DESC');
        $consulta->execute(['usuario_id' => $this->usuarioId]);
        return $consulta->fetchAll();
    }

    public function buscar(int $id): ?array
    {
        $consulta = $this->banco->prepare('SELECT p.*, c.nome AS cliente_nome FROM pedidos p JOIN clientes c ON c.id = p.cliente_id WHERE p.id = :id AND c.usuario_id = :usuario_id');
        $consulta->execute(['id' => $id, 'usuario_id' => $this->usuarioId]);
        $pedido = $consulta->fetch();
        if (!$pedido) return null;
        $pedido['valor'] = number_format((float) $pedido['valor'], 2, '.', '');
        return $pedido;
    }

    public static function validar(array $entrada): array
    {
        $dados = [];
        $erros = [];
        foreach (['cliente_id', 'descricao', 'valor', 'situacao'] as $campo) {
            $dados[$campo] = is_string($entrada[$campo] ?? null) ? trim($entrada[$campo]) : '';
        }
        if (idPositivo($dados['cliente_id']) === null) {
            $erros['cliente_id'] = 'Selecione um cliente.';
        }
        $tamanho = preg_match_all('/./us', $dados['descricao']);
        if ($tamanho === false || $tamanho < 2 || $tamanho > 200 || preg_match('/[\x00-\x1F\x7F]/', $dados['descricao'])) {
            $erros['descricao'] = 'Informe uma descrição com 2 a 200 caracteres.';
        }
        if (!preg_match('/^\d{1,8}(?:[.,]\d{1,2})?$/D', $dados['valor'])) {
            $erros['valor'] = 'Informe um valor entre 0 e 99999999,99, com até 2 casas decimais.';
        } else {
            $dados['valor'] = number_format((float) str_replace(',', '.', $dados['valor']), 2, '.', '');
        }
        if (!in_array($dados['situacao'], ['pendente', 'concluido', 'cancelado'], true)) {
            $erros['situacao'] = 'Selecione uma situação válida.';
        }
        return ['dados' => $dados, 'erros' => $erros];
    }

    public function salvar(array $dados, ?int $id = null): void
    {
        if ($id === null) {
            $sql = 'INSERT INTO pedidos (cliente_id, descricao, valor, situacao)
                SELECT id, :descricao, :valor, :situacao FROM clientes WHERE id = :cliente_id AND usuario_id = :usuario_id';
        } else {
            $sql = 'UPDATE pedidos SET cliente_id = :cliente_id, descricao = :descricao, valor = :valor, situacao = :situacao, atualizado_em = CURRENT_TIMESTAMP
                WHERE id = :id AND cliente_id IN (SELECT id FROM clientes WHERE usuario_id = :usuario_id)
                AND EXISTS (SELECT 1 FROM clientes WHERE id = :novo_cliente_id AND usuario_id = :novo_usuario_id)';
            $dados['id'] = $id;
            $dados['novo_cliente_id'] = $dados['cliente_id'];
            $dados['novo_usuario_id'] = $this->usuarioId;
        }
        $dados['usuario_id'] = $this->usuarioId;
        $consulta = $this->banco->prepare($sql);
        $consulta->execute($dados);
    }

    public function excluir(int $id): void
    {
        $consulta = $this->banco->prepare('DELETE FROM pedidos WHERE id = :id AND cliente_id IN (SELECT id FROM clientes WHERE usuario_id = :usuario_id)');
        $consulta->execute(['id' => $id, 'usuario_id' => $this->usuarioId]);
    }
}
