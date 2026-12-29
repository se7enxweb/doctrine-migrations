<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Contracts\DoctrineMigrations\Migrations;

/**
 * Database systems a platform migration can be written for.
 */
enum SqlPlatform: string
{
    case MYSQL = 'mysql';
    case MARIADB = 'mariadb';
    case POSTGRESQL = 'postgresql';
    case SQLITE = 'sqlite';

    /**
     * @return list<self>
     */
    public static function all(): array
    {
        return self::cases();
    }
}
