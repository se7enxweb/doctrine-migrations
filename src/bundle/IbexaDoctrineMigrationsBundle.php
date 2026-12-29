<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DoctrineMigrations;

use Ibexa\Bundle\DoctrineMigrations\DependencyInjection\Compiler\PlatformMigrationsPass;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Runs the database schema migrations of Exponential Platform packages apart from the project's own migrations.
 */
final class IbexaDoctrineMigrationsBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        // Ahead of the pass of Doctrine's bundle, which must not get to see platform migrations.
        $container->addCompilerPass(new PlatformMigrationsPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
    }
}
