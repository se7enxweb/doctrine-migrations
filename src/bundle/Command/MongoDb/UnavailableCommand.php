<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DoctrineMigrations\Command\MongoDb;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Ends with an error instead of an SQL migration that would look as if it had run.
 *
 * @internal
 */
final class UnavailableCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->setDescription('Not available on MongoDB.')
            ->ignoreValidationErrors();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        (new SymfonyStyle($input, $output))->error(sprintf(
            '%s "%s" is not available, nothing was done.',
            MigrateCommand::NOTICE,
            $this->getName()
        ));

        return self::FAILURE;
    }
}
