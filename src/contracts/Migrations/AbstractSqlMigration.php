<?php

/**
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Contracts\DoctrineMigrations\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MariaDb1027Platform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\Migrations\AbstractMigration;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Base class for migrations that ship their statements as SQL files, one file per database system.
 */
abstract class AbstractSqlMigration extends AbstractMigration
{
    /**
     * Stands on a line of its own between two statements of an SQL file.
     */
    public const DEFAULT_SQL_STATEMENT_DELIMITER = '-- ibexa:sql-statement-separator';

    /**
     * Ends every CREATE TABLE statement of the MySQL and MariaDB files.
     */
    private const DEFAULT_TABLE_OPTIONS = 'DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_520_ci`';

    private MigrationRunContext $migrationRunContext;

    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        ?MigrationRunContext $migrationRunContext = null
    ) {
        parent::__construct($connection, $logger);

        $this->migrationRunContext = $migrationRunContext ?? new MigrationRunContext();
    }

    /**
     * MySQL and MariaDB commit on every schema change, so a transaction would promise a rollback they cannot do.
     */
    public function isTransactional(): bool
    {
        return !$this->isMySQL() && !$this->isMariaDB();
    }

    /**
     * The platform classes are spelled as in DBAL 3. DBAL 2 differs in upper and lower case only, which "instanceof"
     * ignores, and has no class above MariaDb1027Platform for MariaDB.
     */
    protected function isMySQL(): bool
    {
        return $this->platform instanceof MySQLPlatform && !$this->isMariaDB();
    }

    protected function isMariaDB(): bool
    {
        return $this->platform instanceof MariaDb1027Platform || $this->platform instanceof MariaDBPlatform;
    }

    protected function isPostgreSQL(): bool
    {
        return $this->platform instanceof PostgreSQLPlatform;
    }

    protected function isSqlite(): bool
    {
        return $this->platform instanceof SqlitePlatform;
    }

    /**
     * @param string $platform one of the constants of {@see SqlPlatform}
     */
    final protected function isPlatform(string $platform): bool
    {
        switch ($platform) {
            case SqlPlatform::MYSQL:
                return $this->isMySQL();
            case SqlPlatform::MARIADB:
                return $this->isMariaDB();
            case SqlPlatform::POSTGRESQL:
                return $this->isPostgreSQL();
            case SqlPlatform::SQLITE:
                return $this->isSqlite();
            default:
                throw new InvalidArgumentException(sprintf('Unknown database platform "%s".', $platform));
        }
    }

    final protected function isDryRun(): bool
    {
        return $this->migrationRunContext->isDryRun();
    }

    /**
     * @param string ...$platforms constants of {@see SqlPlatform}
     *
     * @throws \Doctrine\Migrations\Exception\AbortMigration if the current database is not one of the given ones
     */
    protected function abortIfUnsupportedPlatform(string ...$platforms): void
    {
        $current = array_filter($platforms, fn (string $platform): bool => $this->isPlatform($platform));
        $this->abortIf($current === [], 'The current database is none of these: ' . implode(', ', $platforms) . '.');
    }

    /**
     * Queues every statement of an SQL file, in the order of the file.
     *
     * The default delimiter counts only when it stands alone on a line; any other delimiter splits wherever it stands.
     */
    protected function addSqlFile(string $file, string $delimiter = self::DEFAULT_SQL_STATEMENT_DELIMITER): void
    {
        if ($delimiter === '') {
            throw new InvalidArgumentException('The statement delimiter must not be empty.');
        }

        $sql = $this->readSqlFile($file);
        $statements = $delimiter === self::DEFAULT_SQL_STATEMENT_DELIMITER
            ? preg_split('/^\h*' . preg_quote($delimiter, '/') . '\h*\r?$/m', $sql)
            : explode($delimiter, $sql);

        foreach ($statements ?: [] as $statement) {
            $statement = trim($statement);
            if ($statement !== '') {
                $this->addSql($statement);
            }
        }
    }

    /**
     * Returns the content of an SQL file with the configured charset and collation for new tables.
     */
    protected function readSqlFile(string $file): string
    {
        $sql = is_file($file) && is_readable($file) ? file_get_contents($file) : false;
        if ($sql === false) {
            throw new RuntimeException(sprintf('The SQL file "%s" does not exist or cannot be read.', $file));
        }

        if (!$this->isMySQL() && !$this->isMariaDB()) {
            return $sql;
        }

        return str_replace(self::DEFAULT_TABLE_OPTIONS, $this->buildTableOptions(), $sql);
    }

    private function buildTableOptions(): string
    {
        $charset = $this->migrationRunContext->getTableCharset();
        $collation = $this->migrationRunContext->getTableCollation();

        if ($charset === null) {
            return $collation === null ? self::DEFAULT_TABLE_OPTIONS : sprintf('COLLATE `%s`', $collation);
        }

        return sprintf('DEFAULT CHARACTER SET %s COLLATE `%s`', $charset, $collation ?? $charset . '_unicode_ci');
    }
}
