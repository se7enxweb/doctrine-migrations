<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DoctrineMigrations\Migrations;

use Doctrine\Migrations\Metadata\MigrationPlan;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Query\Query;
use Doctrine\Migrations\Version\ExecutionResult;
use Doctrine\Migrations\Version\Executor;
use Ibexa\Contracts\DoctrineMigrations\Migrations\MigrationRunContext;

/**
 * Lets a migration know whether it is part of a dry run.
 */
final class PlatformExecutor implements Executor
{
    public function __construct(
        private readonly Executor $executor,
        private readonly DryRunSchemaDiffProvider $schemaDiffProvider,
        private readonly MigrationRunContext $runContext,
    ) {
    }

    public function addSql(Query $sqlQuery): void
    {
        $this->executor->addSql($sqlQuery);
    }

    public function execute(MigrationPlan $plan, MigratorConfiguration $configuration): ExecutionResult
    {
        $dryRun = $configuration->isDryRun();
        $this->runContext->setDryRun($dryRun);
        $this->schemaDiffProvider->setDryRunMigration($dryRun ? $plan->getMigration() : null);

        try {
            return $this->executor->execute($plan, $configuration);
        } finally {
            $this->runContext->setDryRun(false);
            $this->schemaDiffProvider->setDryRunMigration(null);
        }
    }
}
