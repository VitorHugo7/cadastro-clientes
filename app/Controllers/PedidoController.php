<?php
declare(strict_types=1);

final class PedidoController
{
    public function __construct(private Pedido $pedidos, private Cliente $clientes) {}

    public function listar(): void
    {
        $this->exibir('lista');
    }

    public function novo(): void
    {
        $this->exibir('formulario', ['cliente_id' => '', 'descricao' => '', 'valor' => '', 'situacao' => 'pendente']);
    }

    public function editar(): void
    {
        $id = idPositivo($_GET['id'] ?? null);
        $dados = $id ? $this->pedidos->buscar($id) : null;
        if ($dados === null) {
            http_response_code(404);
            echo 'Pedido não encontrado.';
            return;
        }
        $this->exibir('formulario', $dados, [], $id);
    }

    public function salvar(): void
    {
        $id = null;
        if (($_POST['id'] ?? '') !== '') {
            $id = idPositivo($_POST['id']);
            if (!$id || $this->pedidos->buscar($id) === null) {
                http_response_code(404);
                echo 'Pedido não encontrado.';
                return;
            }
        }
        $validacao = Pedido::validar($_POST);
        $dados = $validacao['dados'];
        $erros = $validacao['erros'];
        $clienteId = idPositivo($dados['cliente_id']);
        if ($clienteId && $this->clientes->buscar($clienteId) === null) {
            $erros['cliente_id'] = 'Selecione um cliente da sua conta.';
        }
        if ($erros) {
            http_response_code(422);
            $this->exibir('formulario', $dados, $erros, $id);
            return;
        }
        $this->pedidos->salvar($dados, $id);
        $_SESSION['mensagem'] = $id === null ? 'Pedido cadastrado com sucesso.' : 'Pedido atualizado com sucesso.';
        header('Location: ?acao=pedidos', true, 303);
    }

    public function excluir(bool $confirmado = false): void
    {
        $id = idPositivo(($confirmado ? $_POST : $_GET)['id'] ?? null);
        $dados = $id ? $this->pedidos->buscar($id) : null;
        if ($dados === null) {
            http_response_code(404);
            echo 'Pedido não encontrado.';
            return;
        }
        if (!$confirmado) {
            $this->exibir('excluir', $dados, [], $id);
            return;
        }
        $this->pedidos->excluir($id);
        $_SESSION['mensagem'] = 'Pedido excluído com sucesso.';
        header('Location: ?acao=pedidos', true, 303);
    }

    private function exibir(string $tela, array $dados = [], array $erros = [], ?int $id = null): void
    {
        $pedidos = $tela === 'lista' ? $this->pedidos->listar() : [];
        $clientes = $tela === 'formulario' ? $this->clientes->listar() : [];
        $mensagem = $_SESSION['mensagem'] ?? '';
        unset($_SESSION['mensagem']);
        require __DIR__ . '/../Views/pedidos.php';
    }
}
