<?php

declare(strict_types=1);

require_once __DIR__ . '/thai_repair_plan_lib.php';

/**
 * Thai repair writer (R01): applies the `repair` decisions of a reviewed plan.
 *
 * One transaction per batch. A single cell whose stored value is no longer the
 * value the plan was built from cancels the whole batch. Prior values go to the
 * journal before the commit, so a committed write always has its undo data.
 */

/**
 * @param list<array<string,mixed>> $decisions plan decisions; only action=repair is written
 * @param (callable(list<array<string,string>>):void)|null $writeJournal required when $execute
 * @return array{checked:int,written:int}
 */
function applyThaiRepair(PDO $pdo, array $decisions, bool $execute, ?callable $writeJournal = null): array
{
    if ($execute && $writeJournal === null) {
        throw new RuntimeException('A journal writer is required to execute a repair.');
    }
    $entries = [];
    foreach ($decisions as $decision) {
        if (($decision['action'] ?? null) !== 'repair') {
            continue;
        }
        $entry = thaiRepairEntry($decision, 'corrupt', 'clean');
        if ($entry['after'] === '' || thaiTextIsCorrupted($entry['after'])) {
            throw new RuntimeException('No usable clean value: ' . thaiRepairCellName($entry));
        }
        $entries[] = $entry;
    }
    thaiRepairAssertEntries($pdo, $entries);

    return thaiRepairInTransaction($pdo, static function () use ($pdo, $entries, $execute, $writeJournal): array {
        $changed = [];
        foreach ($entries as $entry) {
            if (thaiRepairStoredValue($pdo, $entry, $execute) !== $entry['before']) {
                $changed[] = thaiRepairCellName($entry);
            }
        }
        if ($changed !== []) {
            throw new RuntimeException(
                'Batch cancelled, nothing written. Stored value differs from the plan: ' . implode(', ', $changed)
            );
        }
        if (!$execute) {
            return ['checked' => count($entries), 'written' => 0];
        }
        foreach ($entries as $entry) {
            thaiRepairWriteValue($pdo, $entry, $entry['after']);
        }
        $writeJournal($entries);

        return ['checked' => count($entries), 'written' => count($entries)];
    });
}

/**
 * Restore prior values, only where the cell still holds what the repair wrote.
 *
 * @param list<array<string,string>> $journal
 * @return array{checked:int,written:int,skipped:list<string>}
 */
function rollbackThaiRepair(PDO $pdo, array $journal, bool $execute): array
{
    $journal = array_map(static fn (mixed $entry): array => thaiRepairEntry($entry, 'before', 'after'), $journal);
    thaiRepairAssertEntries($pdo, $journal);

    return thaiRepairInTransaction($pdo, static function () use ($pdo, $journal, $execute): array {
        $written = 0;
        $skipped = [];
        foreach ($journal as $entry) {
            if (thaiRepairStoredValue($pdo, $entry, $execute) !== $entry['after']) {
                $skipped[] = thaiRepairCellName($entry);
                continue;
            }
            if ($execute) {
                thaiRepairWriteValue($pdo, $entry, $entry['before']);
                $written++;
            }
        }

        return ['checked' => count($journal), 'written' => $written, 'skipped' => $skipped];
    });
}

/**
 * Read one plan decision or journal line. A missing or non-string field stops
 * the run: a cast would turn it into an empty string and blank the cell.
 *
 * @return array{table:string,id:string,column:string,before:string,after:string}
 */
function thaiRepairEntry(mixed $row, string $beforeKey, string $afterKey): array
{
    $entry = [];
    foreach (['table' => 'table', 'id' => 'id', 'column' => 'column', 'before' => $beforeKey, 'after' => $afterKey] as $name => $key) {
        $value = is_array($row) ? ($row[$key] ?? null) : null;
        if (!is_string($value)) {
            throw new RuntimeException("Entry has no text value for '{$key}'.");
        }
        $entry[$name] = $value;
    }

    return $entry;
}

/** Identifiers come from a file, so only known text columns reach the SQL. */
function thaiRepairAssertEntries(PDO $pdo, array $entries): void
{
    $known = discoverThaiTextColumns($pdo, listDatabaseTables($pdo));
    $seen = [];
    foreach ($entries as $entry) {
        if (!in_array($entry['column'], $known[$entry['table']] ?? [], true)) {
            throw new RuntimeException("Not a text column: {$entry['table']}.{$entry['column']}");
        }
        $cell = thaiRepairCellName($entry);
        if (isset($seen[$cell])) {
            throw new RuntimeException("Listed twice: {$cell}");
        }
        $seen[$cell] = true;
    }
}

/**
 * Only exact options: `--execute=no` or a typo must never be read as consent.
 *
 * @param list<string> $arguments
 * @return array<string,string|true>
 */
function parseThaiRepairArgs(array $arguments): array
{
    $options = [];
    foreach ($arguments as $argument) {
        if ($argument === '--execute') {
            $options['execute'] = true;
        } elseif (preg_match('/^--(plan|rollback|database|journal)=(.+)$/s', $argument, $match) === 1) {
            $options[$match[1]] = $match[2];
        } else {
            throw new RuntimeException("Unknown argument: {$argument}");
        }
    }

    return $options;
}

function thaiRepairInTransaction(PDO $pdo, callable $work): array
{
    $pdo->beginTransaction();
    try {
        $result = $work();
        $pdo->commit();

        return $result;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Compared in PHP: a column collation would treat differing bytes as equal. */
function thaiRepairStoredValue(PDO $pdo, array $entry, bool $lock): ?string
{
    $forUpdate = $lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $statement = $pdo->prepare("SELECT `{$entry['column']}` FROM `{$entry['table']}` WHERE id = ?{$forUpdate}");
    $statement->execute([$entry['id']]);
    $value = $statement->fetchColumn();

    return $value === false || $value === null ? null : (string) $value;
}

function thaiRepairWriteValue(PDO $pdo, array $entry, string $value): void
{
    $pdo->prepare("UPDATE `{$entry['table']}` SET `{$entry['column']}` = ? WHERE id = ?")
        ->execute([$value, $entry['id']]);
}

function thaiRepairCellName(array $entry): string
{
    return "{$entry['table']}.{$entry['column']} id={$entry['id']}";
}
