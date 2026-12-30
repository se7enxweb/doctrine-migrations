<?php

/**
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Tests\DoctrineMigrations\Integration;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Ibexa\Bundle\DoctrineMigrations\IbexaDoctrineMigrationsBundle;
use Ibexa\Contracts\DoctrineMigrations\Migrations\IbexaMigrationTag;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\Kernel;

/**
 * A small site. Its cache directory follows its settings, so differing sites do not share a container.
 *
 * @phpstan-type KernelSettings array{
 *     projectConfig?: array<string, mixed>,
 *     tableOptions?: array<string, mixed>|null,
 *     siteBundles?: list<class-string<BundleInterface>>,
 *     connection?: array<string, mixed>,
 *     tagLate?: bool
 * }
 */
final class TestKernel extends Kernel implements CompilerPassInterface
{
    /** @var array<class-string> */
    private array $migrations;

    private string $projectDirectory;

    /** @var array<string, mixed> */
    private array $projectConfig;

    /** @var array<string, mixed>|null */
    private ?array $tableOptions;

    /** @var list<class-string<BundleInterface>> */
    private array $siteBundles;

    /** @var array<string, mixed> */
    private array $connection;

    private bool $tagLate;

    /**
     * @param array<class-string> $migrations classes to tag as platform migrations, with the service id as key if it differs
     * @param KernelSettings $settings "projectConfig" and "connection" add to the settings of the bundles; "tagLate"
     *     sets the tag in a compiler pass of the site
     */
    public function __construct(array $migrations, string $projectDirectory, array $settings = [])
    {
        parent::__construct('test', true);

        $this->migrations = $migrations;
        $this->projectDirectory = $projectDirectory;
        $this->projectConfig = $settings['projectConfig'] ?? [];
        $this->tableOptions = $settings['tableOptions'] ?? null;
        $this->siteBundles = $settings['siteBundles'] ?? [
            FrameworkBundle::class,
            DoctrineBundle::class,
            DoctrineMigrationsBundle::class,
            IbexaDoctrineMigrationsBundle::class,
        ];
        $this->connection = $settings['connection'] ?? [];
        $this->tagLate = $settings['tagLate'] ?? false;
    }

    public function registerBundles(): iterable
    {
        foreach ($this->siteBundles as $bundle) {
            yield new $bundle();
        }
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(function (ContainerBuilder $container): void {
            $container->loadFromExtension('framework', ['secret' => 'test', 'test' => true]);
            $container->loadFromExtension('doctrine', [
                'dbal' => ['connections' => ['default' => $this->connection + ['url' => '%env(DATABASE_URL)%']]],
            ]);
            $container->loadFromExtension('doctrine_migrations', $this->projectConfig + [
                'migrations_paths' => ['Ibexa\Tests\DoctrineMigrations\Integration\Fixtures\Project' => $this->projectDirectory],
            ]);
            if (in_array(IbexaDoctrineMigrationsBundle::class, $this->siteBundles, true)) {
                $container->loadFromExtension('ibexa_doctrine_migrations');
            }

            $container->setAlias('ibexa.persistence.connection', 'doctrine.dbal.default_connection')->setPublic(true);
            if ($this->tableOptions !== null) {
                $container->setParameter('ibexa.schema.default_table_options', $this->tableOptions);
            }

            foreach ($this->migrations as $id => $migration) {
                $definition = $container
                    ->register(is_string($id) ? $id : $migration, $migration)
                    ->setAutowired(true)
                    ->setAutoconfigured(true);
                if (!$this->tagLate) {
                    $definition->addTag(IbexaMigrationTag::TAG);
                }
            }
        });
    }

    public function process(ContainerBuilder $container): void
    {
        foreach ($this->tagLate ? $this->migrations : [] as $id => $migration) {
            $container->getDefinition(is_string($id) ? $id : $migration)->addTag(IbexaMigrationTag::TAG);
        }
    }

    public function getProjectDir(): string
    {
        return dirname(__DIR__, 2);
    }

    public function getCacheDir(): string
    {
        return $this->getWorkDir() . '/cache';
    }

    public function getBuildDir(): string
    {
        return $this->getCacheDir();
    }

    public function getLogDir(): string
    {
        return $this->getWorkDir() . '/log';
    }

    private function getWorkDir(): string
    {
        return sys_get_temp_dir() . '/platform-migrations/' . md5(serialize([
            $this->migrations,
            $this->projectDirectory,
            $this->projectConfig,
            $this->tableOptions,
            $this->siteBundles,
            $this->connection,
            $this->tagLate,
        ]));
    }
}
