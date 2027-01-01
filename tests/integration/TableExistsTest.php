<?php

/**
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Tests\DoctrineMigrations\Integration;

use Ibexa\Tests\DoctrineMigrations\Unit\Fixtures\ExposedMigration;
use Psr\Log\NullLogger;

final class TableExistsTest extends IntegrationTestCase
{
    public function testATableThatTheSchemaFilterHidesIsFound(): void
    {
        $connection = $this->getConnection();
        $connection->executeStatement('CREATE TABLE test_hidden (id INTEGER NOT NULL, PRIMARY KEY (id))');
        $connection->executeStatement('CREATE INDEX test_hidden_index ON test_hidden (id)');
        $connection->getConfiguration()->setSchemaAssetsFilter(static fn (): bool => false);
        self::assertSame([], $this->getTables());

        $migration = new ExposedMigration($connection, new NullLogger());

        self::assertTrue($migration->hasTable('test_hidden'));
        self::assertFalse($migration->hasTable('test_missing'));
        self::assertFalse($migration->hasTable('test_hidden_index'));
    }

    public function testTheLookupLeavesAnOpenTransactionUsable(): void
    {
        $connection = $this->getConnection();
        $connection->executeStatement('CREATE TABLE test_hidden (id INTEGER NOT NULL, PRIMARY KEY (id))');

        $connection->beginTransaction();
        $connection->executeStatement('INSERT INTO test_hidden (id) VALUES (1)');
        self::assertFalse((new ExposedMigration($connection, new NullLogger()))->hasTable('test_missing'));
        $connection->executeStatement('INSERT INTO test_hidden (id) VALUES (2)');
        $connection->commit();

        self::assertEquals([1, 2], $connection->fetchFirstColumn('SELECT id FROM test_hidden ORDER BY id'));
    }
}
