<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\Bundle\DoctrineMigrations\Command\MongoDb;

use Ibexa\Bundle\DoctrineMigrations\Command\MongoDb\MigrateCommand;
use Ibexa\Bundle\DoctrineMigrations\Command\MongoDb\StatusCommand;
use Ibexa\Bundle\DoctrineMigrations\Command\MongoDb\UnavailableCommand;
use Ibexa\DoctrineSchema\MongoDb\CollectionDefinitions;
use Ibexa\DoctrineSchema\MongoDb\Connection;
use Ibexa\DoctrineSchema\MongoDb\ConnectionSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(MigrateCommand::class)]
#[CoversClass(StatusCommand::class)]
#[CoversClass(UnavailableCommand::class)]
final class CommandsTest extends TestCase
{
    public function testAnUnavailableCommandFails(): void
    {
        $tester = new CommandTester(new UnavailableCommand('ibexa:doctrine:migrations:execute'));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('SQL migrations do not apply', $this->getText($tester));
    }

    public function testMigrateCompletesTheDatabaseAndCanBeRepeated(): void
    {
        $connection = $this->connect();
        $definitions = new CollectionDefinitions();
        $migrate = new CommandTester(new MigrateCommand($connection, $definitions, 'migrate'));
        $upToDate = new CommandTester(new StatusCommand($connection, $definitions, 'up-to-date', true));

        self::assertSame(Command::FAILURE, $upToDate->execute([]));
        self::assertSame(Command::SUCCESS, $migrate->execute(['--dry-run' => true]));
        self::assertSame([], $connection->listCollections());

        self::assertSame(Command::SUCCESS, $migrate->execute([]));
        self::assertStringContainsString('SQL migrations do not apply', $this->getText($migrate));
        self::assertSame(Command::SUCCESS, $upToDate->execute([]));

        self::assertSame(Command::SUCCESS, $migrate->execute([]));
        self::assertStringContainsString('New collections: 0', $this->getText($migrate));
    }

    public function testAMigrationAskedForByNameFails(): void
    {
        $connection = $this->connect();
        $tester = new CommandTester(new MigrateCommand($connection, new CollectionDefinitions(), 'migrate'));

        self::assertSame(Command::FAILURE, $tester->execute(['version' => 'Acme\Migration']));
        self::assertStringContainsString('was not run', $this->getText($tester));
        self::assertSame([], $connection->listCollections());
    }

    private function connect(): Connection
    {
        $url = getenv('MONGODB_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('The environment variable MONGODB_URL names no server');
        }
        $connection = new Connection(ConnectionSettings::fromUrl($url));
        $connection->runOutsideTransaction(['dropDatabase' => 1]);

        return $connection;
    }

    private function getText(CommandTester $tester): string
    {
        return (string)preg_replace('/\s+/', ' ', $tester->getDisplay());
    }
}
