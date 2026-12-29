<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Tests\DoctrineMigrations\Unit;

use Doctrine\Migrations\Version\Version;
use Ibexa\Bundle\DoctrineMigrations\Comparator\IbexaMigrationComparator;
use Ibexa\Tests\DoctrineMigrations\Unit\Fixtures\AMigrationFor4621;
use Ibexa\Tests\DoctrineMigrations\Unit\Fixtures\AMigrationWithoutPlace;
use Ibexa\Tests\DoctrineMigrations\Unit\Fixtures\BLaterMigrationFor500;
use Ibexa\Tests\DoctrineMigrations\Unit\Fixtures\BMigrationWithoutPlace;
use Ibexa\Tests\DoctrineMigrations\Unit\Fixtures\CMigrationFor500;
use Ibexa\Tests\DoctrineMigrations\Unit\Fixtures\DMigrationFor500;
use Ibexa\Tests\DoctrineMigrations\Unit\Fixtures\EMigrationFor464;
use PHPUnit\Framework\TestCase;

final class IbexaMigrationComparatorTest extends TestCase
{
    public function testOrder(): void
    {
        $expected = [
            'Vendor\Gone\Migration',
            EMigrationFor464::class,
            AMigrationFor4621::class,
            CMigrationFor500::class,
            DMigrationFor500::class,
            BLaterMigrationFor500::class,
            AMigrationWithoutPlace::class,
            BMigrationWithoutPlace::class,
        ];

        $comparator = new IbexaMigrationComparator();
        foreach ($expected as $i => $first) {
            foreach ($expected as $j => $second) {
                self::assertSame(
                    $i <=> $j,
                    $comparator->compare(new Version($first), new Version($second)) <=> 0,
                    $first . ' and ' . $second,
                );
            }
        }
    }
}
