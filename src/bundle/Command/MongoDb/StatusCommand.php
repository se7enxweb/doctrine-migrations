<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DoctrineMigrations\Command\MongoDb;

use Ibexa\DoctrineSchema\MongoDb\CollectionDefinitions;
use Ibexa\DoctrineSchema\MongoDb\Connection;
use Ibexa\DoctrineSchema\MongoDb\StructureVersion;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Tells whether the MongoDB database is complete, for the commands that ask for the state of the migrations.
 *
 * @internal
 */
final class StatusCommand extends Command
{
    /**
     * @param bool $failsWhenIncomplete true for the command scripts use to ask whether something is left to do
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly CollectionDefinitions $definitions,
        string $name,
        private readonly bool $failsWhenIncomplete = false
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Shows the state of the collections in MongoDB.')
            ->ignoreValidationErrors();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        $version = (new StructureVersion($this->connection))->get();
        $missing = array_diff($this->definitions->getNames(), $this->connection->listCollections());

        $output->writeln(MigrateCommand::NOTICE);
        $output->writeln(sprintf(
            'Structure version: %s, this release: %d',
            $version ?? 'none',
            StructureVersion::CURRENT
        ));
        $output->writeln(sprintf('Missing collections: %s', $missing === [] ? 'none' : implode(', ', $missing)));

        $isComplete = $version === StructureVersion::CURRENT && $missing === [];

        return $this->failsWhenIncomplete && !$isComplete ? self::FAILURE : self::SUCCESS;
    }
}
