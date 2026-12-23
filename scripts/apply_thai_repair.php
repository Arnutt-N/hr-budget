<?php

declare(strict_types=1);

/**
 * Apply or roll back a reviewed Thai repair plan (R01). Dry run by default.
 *
 * Usage:
 *   php scripts/apply_thai_repair.php --plan=FILE --database=NAME
 *   php scripts/apply_thai_repair.php --plan=FILE --database=NAME --execute --journal=NEWFILE
 *   php scripts/apply_thai_repair.php --rollback=JOURNAL --database=NAME [--execute]
 *
 * --plan is the --out file of plan_thai_repair.php. The journal holds the prior
 * values: keep it local (.audit/ is git-ignored) and restrict who can read it.
 * The data owner must approve the plan before --execute on real data.
 */

require_once __DIR__ . '/../vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
require_once __DIR__ . '/lib/thai_repair_apply_lib.php';

$fail = static function (string $message): never {
    fwrite(STDERR, "Error: {$message}\n");
    exit(1);
};
try {
    $options = parseThaiRepairArgs(array_slice($argv, 1));
} catch (RuntimeException $e) {
    $fail($e->getMessage());
}
$execute = isset($options['execute']);

if (isset($options['plan']) === isset($options['rollback'])) {
    $fail('give exactly one of --plan=FILE or --rollback=JOURNAL.');
}
if (!isset($options['database'])) {
    $fail('--database=NAME is required.');
}
if ($execute && isset($options['plan']) && !isset($options['journal'])) {
    $fail('--execute needs --journal=NEWFILE for the prior values.');
}

$source = (string) ($options['plan'] ?? $options['rollback']);
$data = is_file($source) ? json_decode((string) file_get_contents($source), true) : null;
if (!is_array($data)) {
    $fail("cannot read JSON from {$source}.");
}

$config = require dirname(__DIR__) . '/config/database.php';
$config['database'] = (string) $options['database'];

$writeJournal = static function (array $entries) use ($options): void {
    $path = (string) $options['journal'];
    $json = json_encode($entries, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    // 'x' refuses to overwrite an earlier journal. chmod is advisory on Windows.
    $handle = @fopen($path, 'x');
    if ($handle === false) {
        throw new RuntimeException("cannot create journal {$path} (it must not exist yet).");
    }
    @chmod($path, 0600);
    $written = fwrite($handle, $json);
    if (!fclose($handle) || $written !== strlen($json)) {
        throw new RuntimeException("journal {$path} was not written completely.");
    }
};

try {
    $pdo = new PDO(
        sprintf(
            '%s:host=%s;port=%s;dbname=%s;charset=%s',
            $config['driver'],
            $config['host'],
            $config['port'],
            $config['database'],
            $config['charset']
        ),
        $config['username'],
        $config['password'],
        $config['options']
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $result = isset($options['plan'])
        ? applyThaiRepair($pdo, $data['decisions'] ?? [], $execute, $writeJournal)
        : rollbackThaiRepair($pdo, $data, $execute);
} catch (Throwable $e) {
    $fail($e->getMessage());
}

echo ($execute ? 'EXECUTED' : 'DRY RUN (nothing written)') . " on {$config['database']}\n";
echo "Checked: {$result['checked']}  Written: {$result['written']}\n";
foreach ($result['skipped'] ?? [] as $cell) {
    echo "Skipped, value changed since the repair: {$cell}\n";
}
