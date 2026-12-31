<?php

/**
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DoctrineMigrations\Generator;

use Doctrine\DBAL\SQL\Parser\Visitor;

/**
 * Connects Doctrine's SQL parser with the inserter. DBAL 2 has no such parser, so nothing may load this class there.
 */
final class ParserVisitor implements Visitor
{
    private ValueInserter $inserter;

    public function __construct(ValueInserter $inserter)
    {
        $this->inserter = $inserter;
    }

    public function acceptPositionalParameter(string $sql): void
    {
        $this->inserter->acceptPositionalParameter();
    }

    public function acceptNamedParameter(string $sql): void
    {
        $this->inserter->acceptNamedParameter($sql);
    }

    public function acceptOther(string $sql): void
    {
        $this->inserter->acceptOther($sql);
    }
}
