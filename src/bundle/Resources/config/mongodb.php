<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

use Ibexa\Bundle\DoctrineMigrations\Command\MongoDb\MigrateCommand;
use Ibexa\Bundle\DoctrineMigrations\Command\MongoDb\StatusCommand;
use Ibexa\Bundle\DoctrineMigrations\Command\MongoDb\UnavailableCommand;
use Ibexa\DoctrineSchema\MongoDb\CollectionDefinitions;
use Ibexa\DoctrineSchema\MongoDb\Connection;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * The commands of console.php for a site on MongoDB. ibexa/core chooses by the address of the database.
 *
 * "ibexa:doctrine:migrations:generate" writes a file only, so it stays as it is.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();
    $database = [service(Connection::class), service(CollectionDefinitions::class)];
    $prefix = 'ibexa:doctrine:migrations:';

    $commands = [
        'migrate' => [MigrateCommand::class, [...$database, $prefix . 'migrate']],
        // Creating what is missing is all there is to synchronize
        'sync_metadata' => [MigrateCommand::class, [...$database, $prefix . 'sync-metadata-storage']],
        'status' => [StatusCommand::class, [...$database, $prefix . 'status']],
        'current' => [StatusCommand::class, [...$database, $prefix . 'current']],
        'latest' => [StatusCommand::class, [...$database, $prefix . 'latest']],
        'up_to_date' => [StatusCommand::class, [...$database, $prefix . 'up-to-date', true]],
        'diff' => [UnavailableCommand::class, [$prefix . 'diff']],
        'dump_schema' => [UnavailableCommand::class, [$prefix . 'dump-schema']],
        'execute' => [UnavailableCommand::class, [$prefix . 'execute']],
        'rollup' => [UnavailableCommand::class, [$prefix . 'rollup']],
        'version' => [UnavailableCommand::class, [$prefix . 'version']],
        'versions' => [UnavailableCommand::class, [$prefix . 'versions']],
    ];
    foreach ($commands as $name => [$class, $arguments]) {
        $services
            ->set(sprintf('ibexa.doctrine_migrations.mongodb.%s_command', $name), $class)
            ->args($arguments)
            ->tag('ibexa.mongodb.replaces', [
                'service' => sprintf('ibexa.doctrine_migrations.%s_command', $name),
            ]);
    }
};
