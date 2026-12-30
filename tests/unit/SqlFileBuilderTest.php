<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Tests\DoctrineMigrations\Unit;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\Migrations\Query\Query;
use Ibexa\Bundle\DoctrineMigrations\Generator\SqlFileBuilder;
use PHPUnit\Framework\TestCase;

final class SqlFileBuilderTest extends TestCase
{
    public function testValuesReplacePlaceholdersOnly(): void
    {
        $query = new Query(
            "UPDATE a SET b = :b, c = ':b', d = 'it''s :b', e = :e::text WHERE f IN (:f) /* :b */",
            ['b' => 5, 'e' => 'x :b', 'f' => [1, 2]],
        );

        self::assertStringContainsString(
            "UPDATE a SET b = 5, c = ':b', d = 'it''s :b', e = 'x :b'::text WHERE f IN (1, 2) /* :b */;\n",
            $this->build(new PostgreSQLPlatform(), $query),
        );
    }

    public function testBackslashesInTextsBelongToMySQL(): void
    {
        $query = new Query("SELECT 'a\\' ? ', ?", [1]);

        self::assertStringContainsString("SELECT 'a\\' ? ', 1;", $this->build(new MySQLPlatform(), $query));
        self::assertStringContainsString("SELECT 'a\\' 1 ', ?;", $this->build(new PostgreSQLPlatform(), $query));
    }

    public function testBooleansFollowTheDatabase(): void
    {
        $query = new Query('SELECT ?, ?', [true, null]);

        self::assertStringContainsString('SELECT true, NULL;', $this->build(new PostgreSQLPlatform(), $query));
        self::assertStringContainsString('SELECT 1, NULL;', $this->build(new MySQLPlatform(), $query));
    }

    public function testEveryStatementHasOneEnd(): void
    {
        $file = $this->build(new MySQLPlatform(), new Query('SELECT 1;'), new Query('SELECT 2 -- two'));
        self::assertStringContainsString("SELECT 1;\nSELECT 2 -- two\n;\n", $file);

        $file = $this->build(new OraclePlatform(), new Query('SELECT 1 FROM dual'), new Query('BEGIN NULL; END;'));
        self::assertStringContainsString("SELECT 1 FROM dual;\nBEGIN NULL; END;\n/\n", $file);
    }

    private function build(AbstractPlatform $platform, Query ...$queries): string
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($platform);
        $connection->method('quote')->willReturnCallback(
            static fn (string $value): string => "'" . str_replace("'", "''", $value) . "'",
        );

        return (new SqlFileBuilder($connection))->buildMigrationFile(['Version' => array_values($queries)], 'up');
    }
}
