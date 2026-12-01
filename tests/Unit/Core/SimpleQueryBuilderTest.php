<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Database;
use App\Core\SimpleQueryBuilder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SimpleQueryBuilderTest extends TestCase
{
    private ?\PDO $pdo = null;

    protected function tearDown(): void
    {
        if ($this->pdo !== null) {
            Database::resetInstance();
            $this->pdo = null;
        }
        parent::tearDown();
    }

    private function sqlite(): \PDO
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setInstance($pdo);
        $this->pdo = $pdo;

        return $pdo;
    }
    public function testWhereRejectsInvalidIdentifier(): void
    {
        $qb = new SimpleQueryBuilder('users');
        $this->expectException(InvalidArgumentException::class);
        $qb->where('id = 1 OR 1=1', 1);
    }

    public function testWhereNullRejectsInvalidIdentifier(): void
    {
        $qb = new SimpleQueryBuilder('users');
        $this->expectException(InvalidArgumentException::class);
        $qb->whereNull('deleted_at; DROP TABLE users');
    }

    public function testWhereNotNullRejectsInvalidIdentifier(): void
    {
        $qb = new SimpleQueryBuilder('users');
        $this->expectException(InvalidArgumentException::class);
        $qb->whereNotNull('1bad_col');
    }

    public function testOrderByRejectsInvalidIdentifier(): void
    {
        $qb = new SimpleQueryBuilder('users');
        $this->expectException(InvalidArgumentException::class);
        $qb->orderBy('id DESC; --');
    }

    public function testValidIdentifiersReturnBuilder(): void
    {
        $qb = new SimpleQueryBuilder('users');
        $result = $qb
            ->where('user_id', 1)
            ->whereNull('deleted_at')
            ->whereNotNull('created_at')
            ->orderBy('created_at', 'desc');

        $this->assertSame($qb, $result);
    }

    public function testOrderByAccumulatesAsTieBreakers(): void
    {
        $pdo = $this->sqlite();
        $pdo->exec(
            "CREATE TABLE t (id INTEGER PRIMARY KEY, grp TEXT, name TEXT);
             INSERT INTO t (grp, name) VALUES ('a','z'),('b','a'),('a','a'),('b','z')"
        );

        $rows = (new SimpleQueryBuilder('t'))
            ->orderBy('grp', 'ASC')
            ->orderBy('name', 'DESC')
            ->get();

        $this->assertSame(
            [['a', 'z'], ['a', 'a'], ['b', 'z'], ['b', 'a']],
            array_map(static fn (array $r): array => [$r['grp'], $r['name']], $rows)
        );
    }

    public function testFirstAddsLimitOne(): void
    {
        $pdo = $this->sqlite();
        $pdo->exec(
            "CREATE TABLE t (id INTEGER PRIMARY KEY, name TEXT);
             INSERT INTO t (name) VALUES ('a'),('b'),('c')"
        );

        $row = (new SimpleQueryBuilder('t'))->orderBy('name', 'DESC')->first();

        $this->assertSame('c', $row['name']);
    }

    public function testFirstReturnsNullWhenEmpty(): void
    {
        $pdo = $this->sqlite();
        $pdo->exec('CREATE TABLE t (id INTEGER PRIMARY KEY, name TEXT)');

        $this->assertNull((new SimpleQueryBuilder('t'))->first());
    }

    public function testSelectRejectsInjectionButAllowsStar(): void
    {
        (new SimpleQueryBuilder('t'))->select(['*', 'id']);

        $this->expectException(InvalidArgumentException::class);
        (new SimpleQueryBuilder('t'))->select(['id FROM users; --']);
    }
}
