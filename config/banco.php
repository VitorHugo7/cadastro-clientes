<?php
declare(strict_types=1);

$ambiente = getenv('APP_ENV') ?: 'local';
$url = trim(getenv('DATABASE_URL') ?: '');
$opcoes = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

if ($url !== '') {
    // A URL é configurada na hospedagem, nunca no código ou na documentação.
    $conexao = parse_url($url);
    if ($conexao === false || !in_array($conexao['scheme'] ?? '', ['postgres', 'postgresql'], true)
        || empty($conexao['host']) || empty($conexao['user']) || empty($conexao['path'])
        || preg_match('/[\x00-\x1F\x7F]/', $url)) {
        throw new RuntimeException('DATABASE_URL inválida. Informe uma conexão PostgreSQL.');
    }
    $host = trim($conexao['host'], '[]');
    $porta = $conexao['port'] ?? 5432;
    $nome = rawurldecode(ltrim($conexao['path'], '/'));
    if (!preg_match('/^[a-zA-Z0-9.:-]+$/D', $host)
        || !preg_match('/^[a-zA-Z0-9_.-]+$/D', $nome)
        || $porta < 1 || $porta > 65535) {
        throw new RuntimeException('Host, porta ou nome do banco inválido em DATABASE_URL.');
    }
    parse_str($conexao['query'] ?? '', $parametros);
    $ssl = $parametros['sslmode'] ?? 'require';
    $modosPermitidos = ['require', 'verify-ca', 'verify-full'];
    if (in_array($ambiente, ['local', 'test'], true)) {
        $modosPermitidos[] = 'disable';
    }
    if (!is_string($ssl) || !in_array($ssl, $modosPermitidos, true)) {
        throw new RuntimeException('Use uma conexão PostgreSQL com TLS. sslmode=disable é permitido somente em local ou test.');
    }
    $dsn = "pgsql:host={$host};port={$porta};dbname={$nome};sslmode={$ssl};connect_timeout=10";
    try {
        $pdo = new PDO($dsn, rawurldecode($conexao['user']), rawurldecode($conexao['pass'] ?? ''), $opcoes);
    } catch (PDOException $erro) {
        // Não repassa detalhes da conexão, usuário ou senha para os logs públicos.
        throw new RuntimeException('Não foi possível conectar ao PostgreSQL. Confira a configuração da hospedagem.');
    }
    $schema = file_get_contents(__DIR__ . '/../database/postgres.sql');
    if ($schema === false) {
        throw new RuntimeException('Arquivo de criação do banco PostgreSQL não encontrado.');
    }
    $pdo->exec($schema);
    return $pdo;
}

if (!in_array($ambiente, ['local', 'test'], true)) {
    throw new RuntimeException('Configure DATABASE_URL para usar o banco PostgreSQL em nuvem.');
}

// SQLite continua disponível para executar o projeto localmente.
$arquivo = getenv('APP_DB_PATH') ?: dirname(__DIR__) . '/storage/clientes.sqlite';
$diretorio = dirname($arquivo);
if (!is_dir($diretorio) && !mkdir($diretorio, 0750, true) && !is_dir($diretorio)) {
    throw new RuntimeException('Não foi possível criar a pasta do banco.');
}

$pdo = new PDO('sqlite:' . $arquivo, null, null, $opcoes);
$pdo->exec('PRAGMA busy_timeout = 5000');
// O banco e a tabela são criados na primeira utilização.
$pdo->exec('CREATE TABLE IF NOT EXISTS clientes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nome TEXT NOT NULL,
    email TEXT NOT NULL COLLATE NOCASE UNIQUE,
    cep TEXT NOT NULL,
    logradouro TEXT NOT NULL,
    numero TEXT NOT NULL,
    complemento TEXT NOT NULL DEFAULT \'\',
    bairro TEXT NOT NULL DEFAULT \'\',
    cidade TEXT NOT NULL,
    uf TEXT NOT NULL,
    criado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
)');
return $pdo;
