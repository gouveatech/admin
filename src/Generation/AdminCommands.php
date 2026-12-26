<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Generation;

use GouveaTech\Console\CommandInterface;
use GouveaTech\Console\CommandRegistry;
use InvalidArgumentException;

final class AdminCommands
{
    /** Register the optional command in an unfrozen Console registry. */
    public static function register(CommandRegistry $registry, callable $factory): void
    {
        $registry->register(CrudScaffolder::commandDefinition(), static function () use ($factory): CommandInterface {
            $command = $factory();
            if (!$command instanceof CommandInterface) {
                throw new InvalidArgumentException('The Admin make:crud command factory must return CommandInterface.');
            }

            return $command;
        });
    }
}
