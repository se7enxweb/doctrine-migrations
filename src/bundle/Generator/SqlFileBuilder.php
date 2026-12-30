<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DoctrineMigrations\Generator;

use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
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
    /**
     * Texts, quoted names, comments and casts, which may contain characters that look like a placeholder.
     */
    private const string SKIPPED = '"(?:[^"]|"")*"|`[^`]*`|--[^\n]*|\/\*.*?\*\/|\$(\w*)\$.*?\$\1\$|::';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param array<string, Query[]> $queriesByVersion
     */
    public function buildMigrationFile(
        array $queriesByVersion,
        string $direction,
        ?DateTimeInterface $now = null,
    ): string {
        $file = sprintf(
            "-- Platform migrations (%s), written on %s\n",
            $direction,
            ($now ?? new DateTimeImmutable())->format('Y-m-d H:i:s'),
        );
        foreach (array_keys(array_filter($queriesByVersion, static fn (array $queries): bool => $queries === [])) as $version) {
            $file .= sprintf("-- Not in this file, because it had nothing to do: %s\n", $version);
        }

        foreach (array_filter($queriesByVersion) as $version => $queries) {
            $file .= sprintf("\n-- Version %s\n", $version);
            foreach ($queries as $query) {
                $file .= $this->end($this->insertValues($query)) . "\n";
            }
        }

        return $file;
    }

    private function end(string $sql): string
    {
        // SQL*Plus runs a PL/SQL block at a line with a slash.
        if ($this->connection->getDatabasePlatform() instanceof OraclePlatform && str_ends_with(rtrim($sql), ';')) {
            return rtrim($sql) . "\n/";
        }

        $sql = rtrim($sql, "; \n\r\t");
        $lastLine = substr((string)strrchr("\n" . $sql, "\n"), 1);

        // A semicolon behind a comment would belong to the comment.
        return $sql . (strpos($lastLine, '--') === false ? ';' : "\n;");
    }

    private function insertValues(Query $query): string
    {
        $sql = $query->getStatement();
        if ($query->getParameters() === []) {
            return $sql;
        }

        $types = $query->getTypes();
        $positioned = $named = [];
        foreach ($query->getParameters() as $key => $value) {
            $literal = $this->toLiteral($value, $types[$key] ?? null);
            if (is_int($key)) {
                $positioned[] = $literal;
            } else {
                $named[ltrim($key, ':')] = $literal;
            }
        }

        // Only MySQL and MariaDB read a backslash in a text as an escape character.
        $text = $this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform
            ? "'(?:[^'\\\\]|\\\\.|'')*'"
            : "'(?:[^']|'')*'";

        $result = preg_replace_callback(
            '/' . $text . '|' . self::SKIPPED . '|(?<positioned>\?)|:(?<named>\w+)/s',
            static function (array $match) use (&$positioned, $named): string {
                if (($match['positioned'] ?? '') !== '' && $positioned !== []) {
                    return array_shift($positioned);
                }

                return $named[$match['named'] ?? ''] ?? $match[0];
            },
            $sql,
        );
        if ($result === null) {
            throw new RuntimeException('The values cannot be put into this statement: ' . $sql);
        }

        return $result;
    }

    private function toLiteral(mixed $value, mixed $type): string
    {
        if (is_array($value) && !is_string($type) && !$type instanceof Type) {
            return implode(', ', array_map(fn (mixed $item): string => $this->toLiteral($item, null), $value));
        }

        if (is_string($type)) {
            $type = Type::getType($type);
        }
        if ($type instanceof Type) {
            $value = $type->convertToDatabaseValue($value, $this->connection->getDatabasePlatform());
        }
        if (is_bool($value)) {
            // A word on PostgreSQL, a number elsewhere.
            $boolean = $this->connection->getDatabasePlatform()->convertBooleans($value);

            return is_string($boolean) ? $boolean : (string)(int)$value;
        }
        if ($value === null) {
            return 'NULL';
        }
        if (is_int($value) || is_float($value)) {
            return (string)$value;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('A value of this type cannot be written into an SQL file.');
        }

        return $this->connection->quote($value);
    }
}
