<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Contracts\DoctrineMigrations\Migrations;

/**
 * Names the {@see \Doctrine\Migrations\MigrationsRepository} that holds platform migrations only.
 */
final class IbexaOnlyMigrationsRepository
{
    public const string SERVICE_ID = 'ibexa.doctrine_migrations.service_migration_repository.ibexa_migrations_only_repository';

    private function __construct()
    {
    }
}
