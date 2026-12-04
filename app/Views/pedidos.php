<?php
$tituloPagina = 'Pedidos';
$paginaAtiva = 'pedidos';
$situacoes = ['pendente' => 'Pendente', 'concluido' => 'Concluído', 'cancelado' => 'Cancelado'];
require __DIR__ . '/cabecalho.php';
?>
    <main id="conteudo" class="page-shell">
        <?php if ($mensagem !== ''): ?>
            <div class="notice" role="status"><?= escapar($mensagem) ?></div>
        <?php endif; ?>
        <?php if ($tela === 'lista'): ?>
            <div class="page-heading">
                <h1>Pedidos</h1>
                <a class="button button-primary" href="?acao=pedido_novo">Novo pedido</a>
            </div>
            <section class="list-card" aria-label="Pedidos cadastrados">
                <div class="list-toolbar"><p class="list-summary"><?= count($pedidos) ?> pedido(s)</p></div>
                <?php if (count($pedidos) === 0): ?>
                    <div class="empty-state">
                        <h2>Nenhum pedido cadastrado</h2>
                        <p>Clique em Novo pedido para vincular um pedido a um cliente.</p>
                    </div>
                <?php else: ?>
                    <div class="table-scroll">
                        <table>
                            <caption class="sr-only">Pedidos cadastrados</caption>
                            <thead><tr><th scope="col">Cliente</th><th scope="col">Descrição</th><th scope="col">Valor</th><th scope="col">Situação</th><th scope="col">Ações</th></tr></thead>
                            <tbody>
                                <?php foreach ($pedidos as $pedido): ?>
                                    <tr>
                                        <td class="client-name"><?= escapar($pedido['cliente_nome']) ?></td>
                                        <td><?= escapar($pedido['descricao']) ?></td>
                                        <td class="money">R$ <?= number_format((float) $pedido['valor'], 2, ',', '.') ?></td>
                                        <td><span class="status-label"><?= escapar($situacoes[$pedido['situacao']] ?? $pedido['situacao']) ?></span></td>
                                        <td><div class="row-actions">
                                            <a class="edit-button" href="?acao=pedido_editar&amp;id=<?= (int) $pedido['id'] ?>" aria-label="Editar pedido <?= (int) $pedido['id'] ?>">Editar</a>
                                            <a class="edit-button delete-link" href="?acao=pedido_excluir&amp;id=<?= (int) $pedido['id'] ?>" aria-label="Excluir pedido <?= (int) $pedido['id'] ?>">Excluir</a>
                                        </div></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php elseif ($tela === 'excluir'): ?>
            <a class="back-link" href="?acao=pedidos">← Voltar para pedidos</a>
            <div class="page-heading"><h1>Excluir pedido</h1></div>
            <form class="form-card confirmation-card" method="post" action="?acao=pedido_excluir_confirmado">
                <input type="hidden" name="csrf" value="<?= escapar(csrf()) ?>">
                <input type="hidden" name="id" value="<?= escapar($id) ?>">
                <div class="confirmation-body">
                    <?php if ($erros): ?>
                        <div class="notice notice-error" role="alert"><?= escapar($erros['geral'] ?? 'Não foi possível excluir este pedido.') ?></div>
                    <?php endif; ?>
                    <p>Excluir o pedido <strong><?= escapar($dados['descricao']) ?></strong> de <strong><?= escapar($dados['cliente_nome']) ?></strong>?</p>
                    <p class="section-description">A exclusão é definitiva.</p>
                </div>
                <div class="form-actions">
                    <a class="button button-secondary" href="?acao=pedidos">Cancelar</a>
                    <button class="button button-danger" type="submit">Excluir pedido</button>
                </div>
            </form>
        <?php else: ?>
            <a class="back-link" href="?acao=pedidos">← Voltar para pedidos</a>
            <div class="page-heading">
                <h1><?= $id === null ? 'Novo pedido' : 'Editar pedido' ?></h1>
                <span class="required-note">* Campos obrigatórios</span>
            </div>
            <?php if (count($clientes) === 0): ?>
                <div class="list-card empty-state">
                    <h2>Cadastre um cliente primeiro</h2>
                    <p>Todo pedido precisa estar vinculado a um cliente.</p>
                    <a class="button button-primary empty-action" href="?acao=novo">Novo cliente</a>
                </div>
            <?php else: ?>
                <form class="form-card" method="post" action="?acao=pedido_salvar">
                    <input type="hidden" name="csrf" value="<?= escapar(csrf()) ?>">
                    <input type="hidden" name="id" value="<?= escapar($id) ?>">
                    <?php if ($erros): ?>
                        <div class="notice notice-error form-notice" role="alert"><?= escapar($erros['geral'] ?? 'Confira os campos indicados antes de salvar.') ?></div>
                    <?php endif; ?>
                    <fieldset>
                        <legend>Dados do pedido</legend>
                        <div class="form-grid two-columns">
                            <div class="field">
                                <label for="cliente_id">Cliente *</label>
                                <select id="cliente_id" name="cliente_id" required aria-invalid="<?= isset($erros['cliente_id']) ? 'true' : 'false' ?>" aria-describedby="erro-cliente-id">
                                    <option value="">Selecione</option>
                                    <?php foreach ($clientes as $cliente): ?>
                                        <option value="<?= (int) $cliente['id'] ?>" <?= (string) ($dados['cliente_id'] ?? '') === (string) $cliente['id'] ? 'selected' : '' ?>><?= escapar($cliente['nome']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <small id="erro-cliente-id" class="field-error"><?= escapar($erros['cliente_id'] ?? '') ?></small>
                            </div>
                            <div class="field">
                                <label for="situacao">Situação *</label>
                                <select id="situacao" name="situacao" required aria-invalid="<?= isset($erros['situacao']) ? 'true' : 'false' ?>" aria-describedby="erro-situacao">
                                    <?php foreach ($situacoes as $valor => $rotulo): ?>
                                        <option value="<?= $valor ?>" <?= ($dados['situacao'] ?? 'pendente') === $valor ? 'selected' : '' ?>><?= $rotulo ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <small id="erro-situacao" class="field-error"><?= escapar($erros['situacao'] ?? '') ?></small>
                            </div>
                        </div>
                        <div class="form-grid address-line">
                            <div class="field">
                                <label for="descricao">Descrição *</label>
                                <input id="descricao" name="descricao" value="<?= escapar($dados['descricao'] ?? '') ?>" required minlength="2" maxlength="200" aria-invalid="<?= isset($erros['descricao']) ? 'true' : 'false' ?>" aria-describedby="erro-descricao">
                                <small id="erro-descricao" class="field-error"><?= escapar($erros['descricao'] ?? '') ?></small>
                            </div>
                            <div class="field">
                                <label for="valor">Valor (R$) *</label>
                                <input id="valor" name="valor" type="number" value="<?= escapar($dados['valor'] ?? '') ?>" required min="0" max="99999999.99" step="0.01" inputmode="decimal" aria-invalid="<?= isset($erros['valor']) ? 'true' : 'false' ?>" aria-describedby="erro-valor">
                                <small id="erro-valor" class="field-error"><?= escapar($erros['valor'] ?? '') ?></small>
                            </div>
                        </div>
                    </fieldset>
                    <div class="form-actions">
                        <a class="button button-secondary" href="?acao=pedidos">Cancelar</a>
                        <button class="button button-primary" type="submit">Salvar pedido</button>
                    </div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </main>
<?php require __DIR__ . '/rodape.php'; ?>
