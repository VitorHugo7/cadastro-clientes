<?php
declare(strict_types=1);

function escapar(mixed $valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf(): string
{
    if (!isset($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function usuarioAtual(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

function idPositivo(mixed $valor): ?int
{
    if (!is_string($valor) && !is_int($valor)) {
        return null;
    }
    $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    return $id === false ? null : $id;
}

function emailDuplicado(PDOException $erro): bool
{
    return ($erro->errorInfo[0] ?? '') === '23505'
        || (($erro->errorInfo[1] ?? null) === 19 && str_contains($erro->getMessage(), 'UNIQUE constraint failed'));
}
