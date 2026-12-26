<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Generation;

use GouveaTech\Console\CommandInterface;
use GouveaTech\Console\InputInterface;
use GouveaTech\Console\OutputInterface;
use Throwable;

final class AdminCrudCommand implements CommandInterface
{
    public function __construct(private readonly CrudScaffolder $scaffolder)
    {
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $files = $this->scaffolder->files(
                $this->requiredString($input->argument('name'), 'name'),
                $this->requiredString($input->option('namespace'), 'namespace'),
                $this->requiredString($input->option('path'), 'path'),
                $this->requiredString($input->option('singular'), 'singular'),
                $this->requiredString($input->option('plural'), 'plural'),
                $this->requiredString($input->option('route'), 'route'),
                $this->requiredString($input->option('scope'), 'scope'),
                $this->stringList($input->option('field')),
                $this->stringList($input->option('permission')),
            );
            if ($input->option('dry-run') === true) {
                foreach ($files as $file) {
                    $output->writeLine('--- ' . $file->relativePath);
                    $output->write($file->contents);
                    $output->writeLine('');
                }
                return 0;
            }
            $this->scaffolder->write($files);
            foreach ($files as $file) {
                $output->writeLine('Created ' . $file->relativePath);
            }
            return 0;
        } catch (Throwable $failure) {
            $output->writeLine('CRUD generation refused: ' . $failure->getMessage());
            return 2;
        }
    }

    /** @return list<string> */
    private function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException('Repeated generator options must be provided as a list.');
        }
        $result = [];
        foreach ($value as $entry) {
            if (!is_string($entry)) {
                throw new \InvalidArgumentException('Generator options must be strings.');
            }
            $result[] = $entry;
        }

        return $result;
    }

    private function requiredString(mixed $value, string $name): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new \InvalidArgumentException('Required generator input "' . $name . '" must be a non-empty string.');
        }

        return $value;
    }
}
