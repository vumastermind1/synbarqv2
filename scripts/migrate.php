<?php
declare(strict_types=1);

/**
 * Applies every db/migrations/*.sql file that has not run yet, in filename order.
 * Usage: php scripts/migrate.php   (uses the same DB_* env vars as the API)
 */

require __DIR__ . '/../api/bootstrap.php';

$pdo = Db::pdo();
$pdo->exec(
    'CREATE TABLE IF NOT EXISTS schema_migrations (
        name VARCHAR(190) NOT NULL PRIMARY KEY,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
);

$applied = $pdo->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
$files = glob(APP_ROOT . '/db/migrations/*.sql') ?: [];
sort($files);

$ran = 0;
foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $applied, true)) {
        continue;
    }
    $sql = file_get_contents($file);
    if ($sql === false || trim($sql) === '') {
        fwrite(STDERR, "Cannot read {$file}\n");
        exit(1);
    }
    $pdo->exec($sql);
    $stmt = $pdo->prepare('INSERT INTO schema_migrations (name) VALUES (?)');
    $stmt->execute([$name]);
    echo "applied {$name}\n";
    $ran++;
}

echo $ran === 0 ? "nothing to migrate\n" : "done ({$ran} applied)\n";
