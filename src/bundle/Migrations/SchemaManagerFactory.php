<?php

/**
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DoctrineMigrations\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\AbstractSchemaManager;

/**
 * Hides that the method of the connection has another name in DBAL 2.
 */
final class SchemaManagerFactory
{
    /**
     * @return AbstractSchemaManager<AbstractPlatform>
     */
    public static function create(Connection $connection): AbstractSchemaManager
    {
        // @phpstan-ignore function.alreadyNarrowedType (DBAL 2 has no such method)
        return method_exists($connection, 'createSchemaManager')
            ? $connection->createSchemaManager()
            : $connection->getSchemaManager();
    }
}
