<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Tests\DoctrineMigrations\Unit;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDb1027Platform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQL84Platform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\Migrations\Exception\AbortMigration;
use Ibexa\Contracts\DoctrineMigrations\Migrations\MigrationRunContext;
use Ibexa\Contracts\DoctrineMigrations\Migrations\SqlPlatform;
use Ibexa\Tests\DoctrineMigrations\Unit\Fixtures\ExposedMigration;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

final class AbstractSqlMigrationTest extends TestCase
{
    private const string TABLE = 'CREATE TABLE a (b INT) ';
    private const string FILE_OPTIONS = 'DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_520_ci`';

    #[DataProvider('providePlatforms')]
    public function testExactlyOnePlatformMatches(AbstractPlatform $platform, SqlPlatform $expected, bool $transactional): void
    {
        $migration = $this->createMigration($platform);

        self::assertSame([$expected->value], array_keys(array_filter($migration->getPlatformChecks())));
        self::assertSame($transactional, $migration->isTransactional());
        foreach (SqlPlatform::all() as $case) {
            self::assertSame($case === $expected, $migration->is($case));
        }
    }

    /**
     * @return iterable<string, array{AbstractPlatform, SqlPlatform, bool}>
     */
    public static function providePlatforms(): iterable
    {
        yield 'MySQL' => [new MySQLPlatform(), SqlPlatform::MYSQL, false];
        yield 'MySQL 8.4' => [new MySQL84Platform(), SqlPlatform::MYSQL, false];
        yield 'MariaDB' => [new MariaDBPlatform(), SqlPlatform::MARIADB, false];
        yield 'MariaDB 10.2.7' => [new MariaDb1027Platform(), SqlPlatform::MARIADB, false];
        yield 'PostgreSQL' => [new PostgreSQLPlatform(), SqlPlatform::POSTGRESQL, true];
        yield 'SQLite' => [new SqlitePlatform(), SqlPlatform::SQLITE, true];
    }

    public function testUnsupportedPlatformsAbortWithTheSupportedOnes(): void
    {
        $migration = $this->createMigration(new SqlitePlatform());
        $migration->supports(SqlPlatform::MYSQL, SqlPlatform::SQLITE);

        $this->expectException(AbortMigration::class);
        $this->expectExceptionMessage('mysql, mariadb');
        $migration->supports(SqlPlatform::MYSQL, SqlPlatform::MARIADB);
    }

    public function testOnlyWholeLinesSeparateStatements(): void
    {
        $separator = '-- ibexa:sql-statement-separator';
        $file = $this->createFile(
            "$separator\nSELECT 1;\nSELECT 2;\r\n$separator\r\n\n  \n$separator\nSELECT '$separator';\n"
            . "  $separator\nSELECT 3;\n$separator \t\r\nSELECT 4;\n\t$separator "
        );

        self::assertSame(
            ["SELECT 1;\nSELECT 2;", "SELECT '$separator';", 'SELECT 3;', 'SELECT 4;'],
            $this->createMigration(new SqlitePlatform())->split($file),
        );
    }

    public function testOtherSeparators(): void
    {
        $file = $this->createFile("SELECT 1; SELECT 2;\n");

        self::assertSame(['SELECT 1', 'SELECT 2'], $this->createMigration(new SqlitePlatform())->split($file, ';'));

        $this->expectException(InvalidArgumentException::class);
        $this->createMigration(new SqlitePlatform())->split($file, '');
    }

    public function testAMissingFileIsNamed(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('/no/such/file.sql');
        $this->createMigration(new SqlitePlatform())->split('/no/such/file.sql');
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideTableOptions')]
    public function testTableOptions(array $options, string $expected): void
    {
        $file = $this->createFile(self::TABLE . self::FILE_OPTIONS . ';');
        $context = new MigrationRunContext($options);

        foreach ([new MySQLPlatform(), new MariaDBPlatform()] as $platform) {
            self::assertSame(self::TABLE . $expected . ';', $this->createMigration($platform, $context)->read($file));
        }
        foreach ([new PostgreSQLPlatform(), new SqlitePlatform()] as $platform) {
            self::assertSame(
                self::TABLE . self::FILE_OPTIONS . ';',
                $this->createMigration($platform, $context)->read($file),
            );
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideTableOptions(): iterable
    {
        $both = 'DEFAULT CHARACTER SET latin1 COLLATE `latin1_bin`';
        yield 'none' => [[], self::FILE_OPTIONS];
        yield 'empty' => [['charset' => null, 'collation' => ''], self::FILE_OPTIONS];
        yield 'not text' => [['charset' => 8, 'collation' => ['latin1_bin']], self::FILE_OPTIONS];
        yield 'collation not text' => [['charset' => 'latin1', 'collation' => false, 'collate' => 'latin1_bin'], $both];
        yield 'charset and collation' => [['charset' => 'latin1', 'collation' => 'latin1_bin'], $both];
        yield 'charset and collate' => [['charset' => 'latin1', 'collate' => 'latin1_bin'], $both];
        yield 'charset' => [['charset' => 'latin1'], 'DEFAULT CHARACTER SET latin1 COLLATE `latin1_unicode_ci`'];
        yield 'collation' => [['collation' => 'latin1_bin'], 'COLLATE `latin1_bin`'];
    }

    public function testTableOptionsMustBeNames(): void
    {
        $file = $this->createFile(self::FILE_OPTIONS);
        $context = new MigrationRunContext(['charset' => 'utf8mb4; DROP TABLE a']);

        $this->expectException(InvalidArgumentException::class);
        $this->createMigration(new MySQLPlatform(), $context)->read($file);
    }

    public function testDryRunComesFromTheContext(): void
    {
        $platform = new SqlitePlatform();

        self::assertFalse($this->createMigration($platform)->runsDry());
        self::assertTrue($this->createMigration($platform, new MigrationRunContext([], true))->runsDry());
    }

    private function createMigration(AbstractPlatform $platform, ?MigrationRunContext $context = null): ExposedMigration
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($platform);

        return $context === null
            ? new ExposedMigration($connection, new NullLogger())
            : new ExposedMigration($connection, new NullLogger(), $context);
    }

    private function createFile(string $content): string
    {
        $file = (string)tempnam(sys_get_temp_dir(), 'sql');
        file_put_contents($file, $content);

        return $file;
    }

    /**
     * Service definitions of sites use the name of the argument.
     */
    public function testTheContextCanBeGivenByName(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new SQLitePlatform());

        $migration = new ExposedMigration(
            connection: $connection,
            logger: new NullLogger(),
            migrationRunContext: new MigrationRunContext([], true),
        );

        self::assertTrue($migration->runsDry());
    }
}
