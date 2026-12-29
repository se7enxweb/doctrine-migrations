<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Contracts\DoctrineMigrations\Migrations;

/**
 * What a migration may know about the run it is part of.
 */
final class MigrationRunContext
{
    /**
     * @param array<string, mixed> $tableOptions options for new tables, as set in "ibexa_doctrine_schema.tables.options"
     */
    public function __construct(
        private readonly array $tableOptions = [],
        private bool $dryRun = false,
    ) {
    }

    public function isDryRun(): bool
    {
        return $this->dryRun;
    }

    public function setDryRun(bool $dryRun): void
    {
        $this->dryRun = $dryRun;
    }

    /**
     * @return array<string, mixed>
     */
    public function getTableOptions(): array
    {
        return $this->tableOptions;
    }
}
