<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DoctrineMigrations\Command\MongoDb;

use Ibexa\DoctrineSchema\MongoDb\CollectionDefinitions;
use Ibexa\DoctrineSchema\MongoDb\Connection;
use Ibexa\DoctrineSchema\MongoDb\SchemaInstaller;
use Ibexa\DoctrineSchema\MongoDb\StructureVersion;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Takes the place of the command that runs migrations when the database is MongoDB.
 *
 * It creates the collections and indexes that are missing and can be repeated at any time.
 *
 * @internal
 */
final class MigrateCommand extends Command
{
    public const string NOTICE = 'This site stores its content in MongoDB, so SQL migrations do not apply.';

    public function __construct(
        private readonly Connection $connection,
        private readonly CollectionDefinitions $definitions,
        string $name
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Creates the missing collections and indexes in MongoDB.')
            ->addArgument('version', InputArgument::OPTIONAL, 'Only "latest"; there are no SQL migrations', 'latest')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only lists the missing collections')
            // Scripts pass the options of the SQL command, which mean nothing here
            ->ignoreValidationErrors();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        $io = new SymfonyStyle($input, $output);
        $version = $input->getArgument('version');
        if ($version !== 'latest') {
            $io->error(self::NOTICE . sprintf(' "%s" was not run.', $version));

            return self::FAILURE;
        }
        $io->writeln(self::NOTICE);

        $structureVersion = new StructureVersion($this->connection);
        $structureVersion->check();
        $missing = array_diff($this->definitions->getNames(), $this->connection->listCollections());
        if ($input->getOption('dry-run')) {
            $io->writeln(sprintf('Missing collections: %s', $missing === [] ? 'none' : implode(', ', $missing)));

            return self::SUCCESS;
        }

        $problems = (new SchemaInstaller($this->connection, $this->definitions))->install();
        if ($problems !== []) {
            $io->error($problems);

            return self::FAILURE;
        }
        $structureVersion->markIfMissing();
        $io->success(sprintf('The collections and indexes are complete. New collections: %d.', count($missing)));

        return self::SUCCESS;
    }
}
