<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

final class SqlLogStatement extends \PDOStatement
{
    /** @var list<string> */
    public static array $log = [];

    protected function __construct()
    {
    }

    public function execute(?array $params = null): bool
    {
        self::$log[] = $this->queryString;

        return parent::execute($params);
    }
}
