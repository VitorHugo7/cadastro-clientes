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
    if (!$pdo->query("SELECT to_regclass('public.pedidos_cliente_id_idx')")->fetchColumn()) {
        if ($ambiente === 'production') {
            throw new RuntimeException('Importe docs/schema.sql no PostgreSQL antes de publicar a aplicação.');
        }
        $pdo->beginTransaction();
        try {
            $pdo->query('SELECT pg_advisory_xact_lock(849273126)');
            if (!$pdo->query("SELECT to_regclass('public.pedidos_cliente_id_idx')")->fetchColumn()) {
                $schema = file_get_contents(__DIR__ . '/../database/postgres.sql');
                if ($schema === false) throw new RuntimeException('Schema PostgreSQL não encontrado.');
                $pdo->exec($schema);
            }
            $pdo->commit();
        } catch (Throwable $erro) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $erro;
        }
    }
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
// O LOWER nativo do SQLite não converte letras acentuadas.
$pdo->sqliteCreateFunction('LOWER', static function (?string $texto): ?string {
    if ($texto === null) return null;
    if (function_exists('mb_strtolower')) return mb_strtolower($texto, 'UTF-8');
    return strtr(strtolower($texto), [
        'Á' => 'á', 'À' => 'à', 'Â' => 'â', 'Ã' => 'ã', 'Ä' => 'ä',
        'É' => 'é', 'È' => 'è', 'Ê' => 'ê', 'Ë' => 'ë',
        'Í' => 'í', 'Ì' => 'ì', 'Î' => 'î', 'Ï' => 'ï',
        'Ó' => 'ó', 'Ò' => 'ò', 'Ô' => 'ô', 'Õ' => 'õ', 'Ö' => 'ö',
        'Ú' => 'ú', 'Ù' => 'ù', 'Û' => 'û', 'Ü' => 'ü', 'Ç' => 'ç', 'Ñ' => 'ñ',
    ]);
}, 1, PDO::SQLITE_DETERMINISTIC);
$pdo->exec('PRAGMA busy_timeout = 5000');
$pdo->exec('PRAGMA foreign_keys = ON');
if (!$pdo->query("SELECT name FROM sqlite_master WHERE type = 'index' AND name = 'pedidos_cliente_id_idx'")->fetchColumn()) {
    $pdo->beginTransaction();
    try {
        $colunas = $pdo->query('PRAGMA table_info(clientes)')->fetchAll(PDO::FETCH_COLUMN, 1);
        $legado = $colunas && !in_array('usuario_id', $colunas, true);
        if ($legado) {
            $pdo->exec('ALTER TABLE clientes RENAME TO clientes_legado');
        }
        $schema = file_get_contents(__DIR__ . '/../database/sqlite.sql');
        if ($schema === false) throw new RuntimeException('Schema SQLite não encontrado.');
        $pdo->exec($schema);
        if ($legado) {
            $campos = 'id, nome, email, cep, logradouro, numero, complemento, bairro, cidade, uf, criado_em, atualizado_em';
            $pdo->exec("INSERT INTO clientes ({$campos}) SELECT {$campos} FROM clientes_legado");
            $antes = (int) $pdo->query('SELECT COUNT(*) FROM clientes_legado')->fetchColumn();
            $depois = (int) $pdo->query('SELECT COUNT(*) FROM clientes')->fetchColumn();
            if ($antes !== $depois) throw new RuntimeException('A migração não preservou todos os clientes.');
            $pdo->exec('DROP TABLE clientes_legado');
        }
        $pdo->commit();
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $erro;
    }
}
return $pdo;
