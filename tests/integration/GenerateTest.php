<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Tests\DoctrineMigrations\Integration;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Provider\SchemaProvider;
use Doctrine\Migrations\Tools\Console\Command\DiffCommand;
use Ibexa\Bundle\DoctrineMigrations\IbexaDoctrineMigrationsBundle;
use Symfony\Component\Console\Tester\CommandTester;

final class GenerateTest extends IntegrationTestCase
{
    private const string NAMESPACE = 'Ibexa\Tests\DoctrineMigrations\Integration\Fixtures\Project';

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir() . '/platform-migrations/generated/' . uniqid();
        mkdir($this->directory, 0777, true);
        $this->useSite(projectDirectory: $this->directory);
    }

    public function testGeneratedClassWaitsInTheProjectAndRunsOnceItIsTagged(): void
    {
        [$exitCode, $output] = $this->platform('generate');
        self::assertSame(0, $exitCode, $output);

        $file = $this->getOnlyFile();
        self::assertStringContainsString(basename($file), $output);
        $code = (string)file_get_contents($file);
        self::assertStringContainsString('extends AbstractSqlMigration implements IbexaMigrationInterface', $code);
        self::assertStringContainsString("DateTimeImmutable('" . date('Y-m-d '), $code);
        self::assertStringNotContainsString('<', substr($code, 5), 'A placeholder is left.');

        // The project's commands find the class in their directory and must be able to create it.
        [$exitCode, $output] = $this->console('doctrine:migrations:status');
        self::assertSame(0, $exitCode, $output);
        self::assertStringNotContainsString('1 migration', $this->platform('up-to-date')[1]);

        /** @var class-string $class */
        $class = self::NAMESPACE . '\\' . basename($file, '.php');
        $this->useSite([$class], $this->directory);
        self::assertMatchesRegularExpression('/Version\d+ \| not migrated/', $this->platform('versions')[1]);
        [$exitCode, $output] = $this->platform('migrate');
        self::assertSame(0, $exitCode, $output);
        self::assertMatchesRegularExpression('/Version\d+ \| migrated/', $this->platform('versions')[1]);
    }

    public function testTheProjectKeepsItsOwnTemplate(): void
    {
        self::assertSame(0, $this->console('doctrine:migrations:generate')[0]);
        $with = $this->getOnlyFile();

        $this->setUp();
        $this->useSite([], $this->directory, siteBundles: [
            \Symfony\Bundle\FrameworkBundle\FrameworkBundle::class,
            \Doctrine\Bundle\DoctrineBundle\DoctrineBundle::class,
            \Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle::class,
        ]);
        self::assertFalse(class_exists(IbexaDoctrineMigrationsBundle::class, false) && $this->hasPlatformCommands());
        self::assertSame(0, $this->console('doctrine:migrations:generate')[0]);

        self::assertSame($this->readWithoutClassName($this->getOnlyFile()), $this->readWithoutClassName($with));
    }

    public function testDiffKeepsTheTablesOfFinishedMigrations(): void
    {
        $this->console('doctrine:migrations:migrate', ['--allow-no-migration' => true]);
        $this->platform('sync-metadata-storage');
        $connection = $this->getConnection();
        $connection->executeStatement('CREATE TABLE test_unknown (id INTEGER NOT NULL, PRIMARY KEY (id))');
        self::assertContains(self::PROJECT_TABLE, $this->getTables());

        foreach ([[], ['--filter-expression' => '~.*~']] as $options) {
            $factory = $this->getDependencyFactory();
            $factory->setService(SchemaProvider::class, new class() implements SchemaProvider {
                public function createSchema(): Schema
                {
                    return new Schema();
                }
            });
            $tester = new CommandTester(new DiffCommand($factory));
            self::assertSame(0, $tester->execute($options, ['interactive' => false]));

            $files = glob($this->directory . '/*.php') ?: [];
            $code = (string)file_get_contents((string)end($files));
            self::assertStringContainsString('DROP TABLE test_unknown', $code);
            self::assertStringNotContainsString('migration_versions', $code);
            unlink((string)end($files));
            $this->useSite(projectDirectory: $this->directory);
        }

        $connection = $this->getConnection();
        $connection->executeStatement('DROP TABLE test_unknown');
        $factory = $this->getDependencyFactory();
        $factory->setService(SchemaProvider::class, new class() implements SchemaProvider {
            public function createSchema(): Schema
            {
                return new Schema();
            }
        });
        $tester = new CommandTester(new DiffCommand($factory));
        self::assertSame(0, $tester->execute(['--allow-empty-diff' => true], ['interactive' => false]));
        self::assertStringContainsString('No changes detected', $tester->getDisplay());
    }

    public function testDiffWithoutASchemaProvider(): void
    {
        self::assertSame(1, $this->platform('diff')[0]);
    }

    public function testDumpSchemaLeavesOutTheTablesOfFinishedMigrations(): void
    {
        $this->platform('sync-metadata-storage');
        $this->getConnection()->executeStatement('CREATE TABLE test_known (id INTEGER NOT NULL, PRIMARY KEY (id))');

        [$exitCode, $output] = $this->platform('dump-schema');

        self::assertSame(0, $exitCode, $output);
        $code = (string)file_get_contents($this->getOnlyFile());
        self::assertStringContainsString('test_known', $code);
        self::assertStringNotContainsString('migration_versions', $code);
    }

    private function getOnlyFile(): string
    {
        $files = glob($this->directory . '/*.php') ?: [];
        self::assertCount(1, $files);

        return $files[0];
    }

    private function readWithoutClassName(string $file): string
    {
        return str_replace(basename($file, '.php'), '', (string)file_get_contents($file));
    }

    private function hasPlatformCommands(): bool
    {
        return str_contains($this->console('list')[1], 'ibexa:doctrine:migrations');
    }
}
