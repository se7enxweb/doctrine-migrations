<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DoctrineMigrations\Comparator;

use Doctrine\Migrations\Version\Comparator;
use Doctrine\Migrations\Version\Version;
use Ibexa\Contracts\DoctrineMigrations\Migrations\IbexaMigrationInterface;

/**
 * Sorts by target version, then by creation date, then by class name.
 *
 * Classes that do not tell their place come after those that do. Records of classes that no longer exist come before
 * everything else: Doctrine takes the last record for the current version, which must be one that can be found.
 */
final class IbexaMigrationComparator implements Comparator
{
    public function compare(Version $a, Version $b): int
    {
        $first = (string)$a;
        $second = (string)$b;

        return $this->getGroup($first) <=> $this->getGroup($second)
            ?: $this->comparePlaces($first, $second)
            ?: strcmp($first, $second);
    }

    private function getGroup(string $class): int
    {
        if (!class_exists($class)) {
            return 0;
        }

        return is_subclass_of($class, IbexaMigrationInterface::class) ? 1 : 2;
    }

    private function comparePlaces(string $first, string $second): int
    {
        if (
            !is_subclass_of($first, IbexaMigrationInterface::class)
            || !is_subclass_of($second, IbexaMigrationInterface::class)
        ) {
            return 0;
        }

        return version_compare($first::getTargetVersion(), $second::getTargetVersion())
            ?: $first::getCreationDate() <=> $second::getCreationDate();
    }
}
