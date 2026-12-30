<?php

/**
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DoctrineMigrations\Migrations;

use Doctrine\Migrations\Metadata\Storage\MetadataStorage;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Tools\Console\MigratorConfigurationFactory;
use Symfony\Component\Console\Input\InputInterface;

/**
 * Tells the record storage about a dry run. Commands ask for their configuration before they touch the storage.
 */
final class DryRunConfigurationFactory implements MigratorConfigurationFactory
{
    private MigratorConfigurationFactory $factory;

    private MetadataStorage $storage;

    public function __construct(
        MigratorConfigurationFactory $factory,
        MetadataStorage $storage
    ) {
        $this->factory = $factory;
        $this->storage = $storage;
    }

    public function getMigratorConfiguration(InputInterface $input): MigratorConfiguration
    {
        $configuration = $this->factory->getMigratorConfiguration($input);
        if ($this->storage instanceof RecordStorage) {
            $this->storage->announceRun($configuration->isDryRun());
        }

        return $configuration;
    }
}
