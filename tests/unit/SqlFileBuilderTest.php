<?php

/**
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Tests\DoctrineMigrations\Unit;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDb1027Platform;
use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\PostgreSQL94Platform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\Migrations\Query\Query;
use Ibexa\Bundle\DoctrineMigrations\Generator\SqlFileBuilder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SqlFileBuilderTest extends TestCase
{
    /**
     * @param list<mixed>|array<string, mixed> $values
     * @param array<int|string, mixed> $types
     *
     * @dataProvider provideStatements
     */
    public function testValuesReplacePlaceholdersOnly(AbstractPlatform $platform, string $sql, array $values, string $expected, array $types = []): void
    {
        self::assertStringEndsWith("\n" . $expected . "\n", $this->build($platform, new Query($sql, $values, $types)));
    }

    /**
     * @return iterable<string, array{0: AbstractPlatform, 1: string, 2: list<mixed>|array<string, mixed>, 3: string, 4?: array<int|string, mixed>}>
     */
    public static function provideStatements(): iterable
    {
        yield 'names, texts, casts and lists' => [
            new PostgreSQL94Platform(),
            "UPDATE a SET b = :b, c = ':b', d = 'it''s :b', e = :e::text WHERE b = :b AND f IN (:f) /* :b */",
            ['b' => 5, 'e' => 'x :b ?', 'f' => [1, 2]],
            "UPDATE a SET b = '5', c = ':b', d = 'it''s :b', e = 'x :b ?'::text WHERE b = '5' AND f IN ('1', '2') /* :b */;",
            ['f' => Connection::PARAM_INT_ARRAY],
        ];
        yield 'an empty list' => [new SqlitePlatform(), 'DELETE FROM a WHERE b IN (?)', [[]], 'DELETE FROM a WHERE b IN (NULL);', [Connection::PARAM_INT_ARRAY]];
        yield 'question marks in comments' => [
            new SqlitePlatform(),
            "SELECT ? -- really?\n, /* or ? */ ?",
            [1, 2],
            "SELECT 1 -- really?\n, /* or ? */ '2';",
            ['integer'],
        ];
        yield 'operators of PostgreSQL' => [
            new PostgreSQL94Platform(),
            "DELETE FROM a WHERE b ?? 'c??' AND b ??| ARRAY[?] AND d = ?",
            ['x', 2],
            "DELETE FROM a WHERE b ? 'c??' AND b ?| ARRAY['x'] AND d = '2';",
        ];
        yield 'operators with named values' => [
            new PostgreSQL94Platform(),
            'DELETE FROM a WHERE b ?? :c AND d = :d',
            ['d' => 2, 'c' => 'x'],
            "DELETE FROM a WHERE b ? 'x' AND d = '2';",
        ];
        foreach ([new MySQL80Platform(), new MariaDb1027Platform()] as $platform) {
            yield 'backslashes on ' . get_class($platform) => [
                $platform,
                'UPDATE a SET b = "\" ? ", c = \'\\\' ? \', d = ? WHERE e = "?"',
                [7],
                'UPDATE a SET b = "\" ? ", c = \'\\\' ? \', d = 7 WHERE e = "?";',
                ['integer'],
            ];
        }
        yield 'a named value that is not used' => [new PostgreSQL94Platform(), 'SELECT :a', ['a' => 'x', 'b' => new DateTimeImmutable()], "SELECT 'x';"];
        yield 'only named values that are not used' => [new PostgreSQL94Platform(), 'SELECT 1', ['b' => 2], 'SELECT 1;'];
        yield 'backslashes elsewhere' => [new PostgreSQL94Platform(), "SELECT 'a\\', ?", [1], "SELECT 'a\\', '1';"];
    }

    public function testAStatementWithoutValuesStaysAsItIs(): void
    {
        self::assertStringEndsWith("\nSELECT b ? 'c' FROM a;\n", $this->build(new PostgreSQL94Platform(), new Query("SELECT b ? 'c' FROM a")));
    }

    /**
     * @param list<mixed>|array<string, mixed> $values
     *
     * @dataProvider provideMismatches
     */
    public function testValuesAndPlaceholdersMustMatch(string $sql, array $values): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($sql);
        $this->build(new PostgreSQL94Platform(), new Query($sql, $values));
    }

    /**
     * @return iterable<string, array{string, list<mixed>|array<string, mixed>}>
     */
    public static function provideMismatches(): iterable
    {
        yield 'too few' => ['SELECT ?, ?', [1]];
        yield 'too many' => ['SELECT ?', [1, 2]];
        yield 'only in a comment' => ['SELECT 1 -- ?', [1]];
        yield 'a name without a value' => ['SELECT :a, :b', ['a' => 1]];
        yield 'names for positions' => ['SELECT ?', ['a' => 1]];
        yield 'a wrong operator' => ["SELECT b ? 'c' FROM a WHERE d = ?", [1]];
    }

    /**
     * Doctrine sends a value without a type as a text.
     */
    public function testValuesFollowTypeAndDatabase(): void
    {
        $platforms = [
            [new MySQL80Platform(), "1, '1', 7, '7', X'00ff'"],
            [new SqlitePlatform(), "1, '1', 7, '7', X'00ff'"],
            [new PostgreSQL94Platform(), "true, '1', '7', '7', '\\x00ff'::bytea"],
        ];
        foreach ($platforms as [$platform, $expected]) {
            $query = new Query('SELECT ?, ?, ?, ?, ?', [true, true, '7', 7, "\0\xff"], [0 => 'boolean', 2 => 'integer', 4 => ParameterType::BINARY]);

            self::assertStringContainsString('SELECT ' . $expected . ';', $this->build($platform, $query));
        }
    }

    public function testATextWithANullCharacterStaysWholeOnSQLite(): void
    {
        self::assertStringContainsString(
            "SELECT CAST(X'610062' AS TEXT);",
            $this->build(new SqlitePlatform(), new Query('SELECT ?', ["a\0b"])),
        );
    }

    public function testAValueThatDoctrineCannotSendIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->build(new SqlitePlatform(), new Query('SELECT ?', [[1, 2]]));
    }

    public function testEveryStatementHasOneEnd(): void
    {
        $file = $this->build(new MySQL80Platform(), new Query('SELECT 1;'), new Query('SELECT 2 -- two'));
        self::assertStringContainsString("SELECT 1;\nSELECT 2 -- two\n;\n", $file);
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
