<?php

/**
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DoctrineMigrations\Generator;

use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\SQL\Parser;
use Doctrine\DBAL\Types\Type;
use Doctrine\Migrations\Generator\FileBuilder;
use Doctrine\Migrations\Query\Query;
use InvalidArgumentException;
use RuntimeException;

/**
 * Builds the file of "--write-sql" so that it can be run by hand: values stand in the statements, and nothing but
 * comments is added.
 */
final class SqlFileBuilder implements FileBuilder
{
    private Connection $connection;

    public function __construct(Connection $connection)
    {
        $this->connection = $connection;
    }

    /**
     * @param array<string, Query[]> $queriesByVersion
     */
    public function buildMigrationFile(
        array $queriesByVersion,
        string $direction,
        ?DateTimeInterface $now = null
    ): string {
        $file = sprintf(
            "-- Platform migrations (%s), written on %s\n",
            $direction,
            ($now ?? new DateTimeImmutable())->format('Y-m-d H:i:s')
        );
        if (count($queriesByVersion) > 1) {
            $file .= "-- This file covers several migrations. One that depends on the result of an earlier one may be missing.\n"
                . "-- On a new database run \"migrate\", or apply one migration at a time with \"migrate next\".\n";
        }
        foreach (array_keys(array_filter($queriesByVersion, static fn (array $queries): bool => $queries === [])) as $version) {
            $file .= sprintf("-- Not in this file, because it had nothing to do: %s\n", $version);
        }

        foreach (array_filter($queriesByVersion) as $version => $queries) {
            $file .= sprintf("\n-- Version %s\n", $version);
            foreach ($queries as $query) {
                $file .= $this->end($this->insertValues((string)$version, $query)) . "\n";
            }
        }

        return $file;
    }

    private function end(string $sql): string
    {
        $sql = rtrim($sql, "; \n\r\t");
        $lastLine = substr((string)strrchr("\n" . $sql, "\n"), 1);

        // A semicolon behind a comment would belong to the comment.
        return $sql . (strpos($lastLine, '--') === false ? ';' : "\n;");
    }

    private function insertValues(string $version, Query $query): string
    {
        $sql = $query->getStatement();
        if ($query->getParameters() === []) {
            return $sql;
        }

        $types = $query->getTypes();
        $values = [];
        $position = 0;
        foreach ($query->getParameters() as $key => $value) {
            $placeholder = is_int($key) ? $position++ : ':' . ltrim($key, ':');
            $values[$placeholder] = [$value, $types[$key] ?? null];
        }

        $inserter = new ValueInserter($values, Closure::fromCallable([$this, 'toLiteral']));
        $this->parse($sql, $inserter);

        $result = $inserter->getSql();
        if ($result === null) {
            throw new InvalidArgumentException(sprintf(
                'No SQL file is written: version "%s" has a statement with %d value(s) that do not match its placeholders: %s',
                $version,
                count($values),
                $sql
            ));
        }

        return $result;
    }

    /**
     * Finds the placeholders by Doctrine's rules.
     */
    private function parse(string $sql, ValueInserter $inserter): void
    {
        // The platform's own parser does not know the backslashes of MariaDB.
        $hasBackslashes = $this->connection->getDatabasePlatform() instanceof MySQLPlatform;
        if (class_exists(Parser::class)) {
            (new Parser($hasBackslashes))->parse($sql, new ParserVisitor($inserter));

            return;
        }

        // DBAL 2 has no parser that knows comments.
        $text = $hasBackslashes ? "'(?:[^'\\\\]|\\\\.)*+'|\"(?:[^\"\\\\]|\\\\.)*+\"" : "'[^']*+'|\"[^\"]*+\"";
        $pattern = '~(?<named>:\w+)|(?<positional>(?<!\?)\?(?!\?))|' . $text
            . '|`[^`]*+`|(?<!\bARRAY)\[[^\]]*+\]|:{2,}|--[^\r\n]*+|/\*.*?\*/|[^:?\'"`[/-]++|.~is';
        if (!preg_match_all($pattern, $sql, $matches, PREG_SET_ORDER)) {
            throw new RuntimeException('This statement cannot be read: ' . $sql);
        }

        foreach ($matches as $match) {
            if (($match['positional'] ?? '') !== '') {
                $inserter->acceptPositionalParameter();
            } elseif (($match['named'] ?? '') !== '') {
                $inserter->acceptNamedParameter($match[0]);
            } else {
                $inserter->acceptOther($match[0]);
            }
        }
    }

    /**
     * Writes a value so that the database gets the same as from Doctrine, which sends every value without a type as a text.
     *
     * @param mixed $value
     * @param mixed $type
     */
    private function toLiteral($value, $type): string
    {
        if (is_array($value) && is_int($type) && $type > Connection::ARRAY_PARAM_OFFSET) {
            $elementType = $type - Connection::ARRAY_PARAM_OFFSET;

            return $value === [] ? 'NULL' : implode(', ', array_map(
                fn ($item): string => $this->toLiteral($item, $elementType),
                $value
            ));
        }

        $platform = $this->connection->getDatabasePlatform();
        if (is_string($type)) {
            $type = Type::getType($type);
        }
        if ($type instanceof Type) {
            $value = $type->convertToDatabaseValue($value, $platform);
            $type = $type->getBindingType();
        }
        if (is_resource($value)) {
            $value = stream_get_contents($value);
        }
        if ($value === null || $type === ParameterType::NULL) {
            return 'NULL';
        }
        if (!is_scalar($value) && !(is_object($value) && method_exists($value, '__toString'))) {
            throw new InvalidArgumentException('A value of this type cannot be written into an SQL file.');
        }

        $text = (string)$value;
        $isPostgreSQL = $platform instanceof PostgreSQLPlatform;
        switch ($type) {
            case ParameterType::BINARY:
            case ParameterType::LARGE_OBJECT:
                return $this->toBinaryLiteral($text);
            case ParameterType::BOOLEAN:
                // A word on PostgreSQL, a number elsewhere.
                return $isPostgreSQL ? ($value ? 'true' : 'false') : ($value ? '1' : '0');
            case ParameterType::INTEGER:
                // PostgreSQL derives the type of a quoted number from its place, as it does for a value sent by Doctrine.
                return $isPostgreSQL ? $this->quote($text) : (string)(int)$text;
            default:
                return $this->quote($text);
        }
    }

    private function quote(string $text): string
    {
        $platform = $this->connection->getDatabasePlatform();
        if ($platform instanceof SqlitePlatform && strpos($text, "\0") !== false) {
            // A quoted text would end at the null character.
            return sprintf("CAST(X'%s' AS TEXT)", bin2hex($text));
        }

        $quoted = $this->connection->quote($text);
        assert(is_string($quoted));

        return $quoted;
    }

    private function toBinaryLiteral(string $bytes): string
    {
        $platform = $this->connection->getDatabasePlatform();
        $hex = bin2hex($bytes);

        return $platform instanceof PostgreSQLPlatform ? sprintf("'\\x%s'::bytea", $hex) : sprintf("X'%s'", $hex);
    }
}
