<?php
$cadastro = $tela === 'cadastro';
$tituloPagina = $cadastro ? 'Criar conta' : 'Entrar';
$paginaAtiva = 'acesso';
require __DIR__ . '/cabecalho.php';
?>
    <main id="conteudo" class="page-shell auth-shell">
        <div class="page-heading"><h1><?= $tituloPagina ?></h1></div>
        <?php if ($mensagem !== ''): ?>
            <div class="notice" role="status"><?= escapar($mensagem) ?></div>
        <?php endif; ?>
        <form class="form-card" method="post" action="?acao=<?= $cadastro ? 'registrar' : 'entrar' ?>">
            <input type="hidden" name="csrf" value="<?= escapar(csrf()) ?>">
            <?php if ($erros): ?>
                <div class="notice notice-error form-notice" role="alert"><?= escapar($erros['geral'] ?? 'Confira os campos indicados.') ?></div>
            <?php endif; ?>
            <fieldset>
                <legend class="sr-only"><?= $cadastro ? 'Dados da conta' : 'Dados de acesso' ?></legend>
                <?php if ($cadastro): ?>
                    <div class="field">
                        <label for="nome">Nome</label>
                        <input id="nome" name="nome" value="<?= escapar($dados['nome'] ?? '') ?>" autocomplete="name" required minlength="2" maxlength="120" aria-invalid="<?= isset($erros['nome']) ? 'true' : 'false' ?>" aria-describedby="erro-nome">
                        <small id="erro-nome" class="field-error"><?= escapar($erros['nome'] ?? '') ?></small>
                    </div>
                <?php endif; ?>
                <div class="field">
                    <label for="email">E-mail</label>
                    <input id="email" name="email" type="email" value="<?= escapar($dados['email'] ?? '') ?>" autocomplete="username" required maxlength="254" aria-invalid="<?= isset($erros['email']) ? 'true' : 'false' ?>" aria-describedby="erro-email">
                    <small id="erro-email" class="field-error"><?= escapar($erros['email'] ?? '') ?></small>
                </div>
                <div class="field">
                    <label for="senha">Senha</label>
                    <input id="senha" name="senha" type="password" autocomplete="<?= $cadastro ? 'new-password' : 'current-password' ?>" required minlength="8" maxlength="72" aria-invalid="<?= isset($erros['senha']) ? 'true' : 'false' ?>" aria-describedby="<?= $cadastro ? 'ajuda-senha ' : '' ?>erro-senha">
                    <?php if ($cadastro): ?><small id="ajuda-senha" class="field-help">Use pelo menos 8 caracteres.</small><?php endif; ?>
                    <small id="erro-senha" class="field-error"><?= escapar($erros['senha'] ?? '') ?></small>
                </div>
                <?php if ($cadastro): ?>
                    <div class="field">
                        <label for="confirmacao_senha">Confirmar senha</label>
                        <input id="confirmacao_senha" name="confirmacao_senha" type="password" autocomplete="new-password" required minlength="8" maxlength="72" aria-invalid="<?= isset($erros['confirmacao_senha']) ? 'true' : 'false' ?>" aria-describedby="erro-confirmacao-senha">
                        <small id="erro-confirmacao-senha" class="field-error"><?= escapar($erros['confirmacao_senha'] ?? '') ?></small>
                    </div>
                <?php endif; ?>
            </fieldset>
            <div class="form-actions">
                <button class="button button-primary" type="submit"><?= $cadastro ? 'Criar conta' : 'Entrar' ?></button>
            </div>
        </form>
        <p class="auth-switch"><?php if ($cadastro): ?>Já tem uma conta? <a href="?acao=login">Entrar</a><?php else: ?>Ainda não tem uma conta? <a href="?acao=cadastro">Criar conta</a><?php endif; ?></p>
    </main>
<?php require __DIR__ . '/rodape.php'; ?>
