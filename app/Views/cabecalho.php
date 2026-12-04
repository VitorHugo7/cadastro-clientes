<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= escapar($tituloPagina) ?> | Cadastro de clientes e pedidos</title>
    <link rel="stylesheet" href="assets/style.css">
    <?php if (($paginaAtiva ?? '') === 'clientes'): ?><script src="assets/cep.js" defer></script><?php endif; ?>
</head>
<body>
    <a class="skip-link" href="#conteudo">Pular para o conteúdo</a>
    <header class="site-header">
        <div class="header-inner">
            <a class="brand" href="?acao=listar">Cadastro de clientes e pedidos</a>
            <?php $usuario = usuarioAtual(); ?>
            <?php if ($usuario !== null): ?>
                <nav class="main-nav" aria-label="Navegação principal">
                    <a href="?acao=listar" <?= ($paginaAtiva ?? '') === 'clientes' ? 'aria-current="page"' : '' ?>>Clientes</a>
                    <a href="?acao=pedidos" <?= ($paginaAtiva ?? '') === 'pedidos' ? 'aria-current="page"' : '' ?>>Pedidos</a>
                </nav>
                <div class="account-menu">
                    <span class="account-name"><?= escapar($usuario['nome']) ?></span>
                    <form method="post" action="?acao=sair">
                        <input type="hidden" name="csrf" value="<?= escapar(csrf()) ?>">
                        <button class="button button-secondary" type="submit">Sair</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </header>
