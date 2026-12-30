<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DoctrineMigrations\DependencyInjection\Compiler;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\AbstractMigration;
use Ibexa\Contracts\DoctrineMigrations\Migrations\IbexaMigrationTag;
use Ibexa\Contracts\DoctrineMigrations\Migrations\IbexaOnlyMigrationsRepository;
use Ibexa\Contracts\DoctrineMigrations\Migrations\MigrationRunContext;
use LogicException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Argument\BoundArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Hands every service with the platform migration tag to the repository of platform migrations.
 */
final class PlatformMigrationsPass implements CompilerPassInterface
{
    private const string PROJECT_CONFIGURATION = 'doctrine.migrations.configuration';
    private const string PROJECT_MIGRATION_TAG = 'doctrine_migrations.migration';
    private const string SITE_TABLE_OPTIONS = 'ibexa.schema.default_table_options';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(self::PROJECT_CONFIGURATION)) {
            throw new LogicException(
                'IbexaDoctrineMigrationsBundle needs Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle.'
                . ' Register that bundle in config/bundles.php.'
            );
        }

        if ($container->hasParameter(self::SITE_TABLE_OPTIONS)) {
            $container
                ->getDefinition('ibexa.doctrine_migrations.run_context')
                ->setArgument(0, '%' . self::SITE_TABLE_OPTIONS . '%');
        }

        // The service id, usually the class name, is the version: records hold it, and commands take it.
        $migrations = [];
        $classes = [];
        foreach (array_keys($container->findTaggedServiceIds(IbexaMigrationTag::TAG)) as $id) {
            $definition = $container->getDefinition($id);
            if ($definition->isAbstract()) {
                continue;
            }

            $class = $container->getParameterBag()->resolveValue($definition->getClass() ?? $id);
            if (!is_string($class) || !is_subclass_of($class, AbstractMigration::class)) {
                throw new LogicException(sprintf(
                    'The service "%s" has the tag "%s", but its class does not extend %s.',
                    $id,
                    IbexaMigrationTag::TAG,
                    AbstractMigration::class,
                ));
            }

            $this->prepare($definition);
            $migrations[$id] = new Reference($id);
            $classes[$id] = $class;
        }

        $container
            ->getDefinition(IbexaOnlyMigrationsRepository::SERVICE_ID)
            ->setArguments([ServiceLocatorTagPass::register($container, $migrations), array_keys($migrations)]);

        $container
            ->getDefinition('ibexa.doctrine_migrations.dependency_factory_builder')
            ->addArgument($classes);
    }

    private function prepare(Definition $definition): void
    {
        // Set by autoconfiguration when the project turns on "enable_service_migrations".
        $definition->clearTag(self::PROJECT_MIGRATION_TAG);

        // A migration object can run once only. A dry run and a real one in the same process need one each.
        $definition->setShared(false);

        $definition->setBindings($definition->getBindings() + [
            Connection::class => $this->bind('ibexa.doctrine_migrations.connection'),
            LoggerInterface::class => $this->bind('ibexa.doctrine_migrations.logger'),
            MigrationRunContext::class => $this->bind('ibexa.doctrine_migrations.run_context'),
        ]);
    }

    private function bind(string $id): BoundArgument
    {
        return new BoundArgument(new Reference($id), false);
    }
}
