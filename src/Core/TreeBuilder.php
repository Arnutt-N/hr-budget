<?php

declare(strict_types=1);

namespace App\Core;

final class TreeBuilder
{
    public static function build(array $rows, ?int $parentId = null, array $visited = [], bool $includeEmptyChildren = false): array
    {
        $byParent = [];
        foreach ($rows as $row) {
            $key = $row['parent_id'] !== null ? (int) $row['parent_id'] : 0;
            $byParent[$key][] = $row;
        }
        return self::buildLevel($byParent, $parentId, $visited, $includeEmptyChildren);
    }

    private static function buildLevel(array $byParent, ?int $parentId, array $visited, bool $includeEmptyChildren): array
    {
        $tree = [];
        foreach ($byParent[$parentId ?? 0] ?? [] as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0 && isset($visited[$id])) {
                continue;
            }
            $nextVisited = $visited;
            if ($id > 0) {
                $nextVisited[$id] = true;
            }
            $children = self::buildLevel($byParent, $id, $nextVisited, $includeEmptyChildren);
            if ($includeEmptyChildren || $children !== []) {
                $row['children'] = $children;
            }
            $tree[] = $row;
        }
        return $tree;
    }
}
