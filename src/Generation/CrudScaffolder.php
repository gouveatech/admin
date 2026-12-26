<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Generation;

use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Authorization\Request\AuthorizationResourceScope;
use GouveaTech\Console\CommandDefinition;
use GouveaTech\Console\ArgumentDefinition;
use GouveaTech\Console\OptionDefinition;
use GouveaTech\Console\ValueType;
use GouveaTech\Generators\Code\GeneratedFile;
use GouveaTech\Generators\Exception\GenerationException;
use GouveaTech\Generators\Filesystem\ProjectWriter;
use InvalidArgumentException;

/** Ejectable, deterministic CRUD starter using the public ProjectWriter no-overwrite contract. */
final class CrudScaffolder
{
    private const OPERATIONS = ['index', 'view', 'create', 'update', 'delete'];
    private const PHP_RESERVED = [
        'abstract', 'and', 'array', 'as', 'break', 'callable', 'case', 'catch', 'class', 'clone', 'const',
        'continue', 'declare', 'default', 'do', 'else', 'elseif', 'enum', 'extends', 'false', 'final',
        'finally', 'fn', 'for', 'foreach', 'function', 'global', 'goto', 'if', 'implements', 'include',
        'include_once', 'instanceof', 'insteadof', 'interface', 'isset', 'list', 'match', 'namespace',
        'new', 'or', 'parent', 'print', 'private', 'protected', 'public', 'readonly', 'require',
        'require_once', 'return', 'self', 'static', 'switch', 'throw', 'trait', 'true', 'try', 'unset',
        'use', 'var', 'while', 'xor', 'yield',
    ];

    private readonly string $projectRoot;

    /** @param string $projectRoot the same root given to the ProjectWriter, used only to undo a partial batch */
    public function __construct(private readonly ProjectWriter $writer, string $projectRoot)
    {
        $resolved = realpath($projectRoot);
        if ($resolved === false || !is_dir($resolved) || is_link($projectRoot)) {
            throw new InvalidArgumentException('The CRUD project root must be an existing directory, not a symbolic link.');
        }
        $this->projectRoot = rtrim($resolved, DIRECTORY_SEPARATOR);
    }

    public static function commandDefinition(): CommandDefinition
    {
        return new CommandDefinition(
            'make:crud',
            'Generate an ejectable Admin resource, forms, grid and contract test.',
            [new ArgumentDefinition('name', description: 'Lowercase resource identifier')],
            [
                new OptionDefinition('namespace', required: true, description: 'PHP namespace of the resource provider'),
                new OptionDefinition('path', required: true, description: 'Safe project-relative directory for the provider'),
                new OptionDefinition('singular', required: true, description: 'Singular display label'),
                new OptionDefinition('plural', required: true, description: 'Plural display label'),
                new OptionDefinition('route', required: true, description: 'Same-origin route, such as /customers'),
                new OptionDefinition('scope', required: true, description: 'tenant or global'),
                new OptionDefinition('field', repeatable: true, required: true, description: 'Declared field; repeat once per field'),
                new OptionDefinition('permission', repeatable: true, required: true, description: 'operation=permission; repeat for index, view, create, update and delete'),
                new OptionDefinition('dry-run', type: ValueType::BOOLEAN, description: 'Print the deterministic files without writing'),
            ],
        );
    }

    /**
     * @param array<array-key, mixed> $fields
     * @param array<array-key, mixed> $permissions operation=application.permission
     * @return list<GeneratedFile>
     */
    public function files(
        string $name,
        string $namespace,
        string $targetDirectory,
        string $singular,
        string $plural,
        string $route,
        string $scope,
        array $fields,
        array $permissions,
    ): array {
        $this->assertIdentifier($name);
        $this->assertNamespace($namespace);
        $this->assertRelativeDirectory($targetDirectory);
        if (trim($singular) === '' || strlen($singular) > 120 || trim($plural) === '' || strlen($plural) > 120) {
            throw new InvalidArgumentException('CRUD labels must contain between 1 and 120 bytes.');
        }
        if (!\GouveaTech\Admin\AdminUrl::isInternalPath($route) || $route === '/' || str_ends_with($route, '/')) {
            throw new InvalidArgumentException('CRUD route must be a safe same-origin path.');
        }
        $resourceScope = match ($scope) {
            'tenant' => AuthorizationResourceScope::TENANT_SCOPED,
            'global' => AuthorizationResourceScope::GLOBAL,
            default => throw new InvalidArgumentException('CRUD scope must be tenant or global.'),
        };
        $fields = $this->checkedFields($fields);
        $permissionMap = $this->checkedPermissions($permissions);
        $class = $this->className($name);
        $provider = $this->renderProvider($class, $namespace, $name, $singular, $plural, $route, $resourceScope, $fields, $permissionMap);
        $test = $this->renderContractTest($class, $namespace, $name);
        $files = [
            new GeneratedFile(rtrim($targetDirectory, '/') . '/' . $class . 'ResourceProvider.php', $provider),
            new GeneratedFile('tests/Generated/' . $class . 'ResourceProviderTest.php', $test),
        ];
        foreach ($files as $file) {
            $this->writer->assertWritable($file);
        }

        return $files;
    }

    /**
     * Writes the batch or nothing: when a later file is refused, the files and directories this call created are
     * removed again (only if they still hold exactly the generated content), so no partial CRUD is left behind.
     *
     * @param list<GeneratedFile> $files
     */
    public function write(array $files): void
    {
        /** @var list<GeneratedFile> $written */
        $written = [];
        /** @var list<string> $newDirectories */
        $newDirectories = [];
        try {
            foreach ($files as $file) {
                foreach ($this->missingDirectories($file) as $directory) {
                    $newDirectories[] = $directory;
                }
                $this->writer->write($file);
                $written[] = $file;
            }
        } catch (\Throwable $failure) {
            $kept = $this->undo($written, $newDirectories);
            throw new GenerationException(
                $kept === []
                    ? 'CRUD generation stopped and no generated file was kept: ' . $failure->getMessage()
                    : 'CRUD generation stopped; these files changed after being written and were kept: ' . implode(', ', $kept),
                0,
                $failure,
            );
        }
    }

    /** @return list<string> absolute directories that do not exist yet, outermost first */
    private function missingDirectories(GeneratedFile $file): array
    {
        $segments = explode('/', $file->relativePath);
        array_pop($segments);
        $missing = [];
        $current = $this->projectRoot;
        foreach ($segments as $segment) {
            $current .= DIRECTORY_SEPARATOR . $segment;
            if (!file_exists($current) && !is_link($current)) {
                $missing[] = $current;
            }
        }

        return $missing;
    }

    /**
     * @param list<GeneratedFile> $written
     * @param list<string> $newDirectories
     * @return list<string> relative paths that could not be safely removed
     */
    private function undo(array $written, array $newDirectories): array
    {
        $kept = [];
        foreach (array_reverse($written) as $file) {
            $path = $this->projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file->relativePath);
            $hash = is_file($path) && !is_link($path) ? hash_file('sha256', $path) : false;
            if (!is_string($hash) || !hash_equals(hash('sha256', $file->contents), $hash) || !@unlink($path)) {
                $kept[] = $file->relativePath;
            }
        }
        foreach (array_reverse(array_values(array_unique($newDirectories))) as $directory) {
            if (is_dir($directory) && !is_link($directory)) {
                @rmdir($directory);
            }
        }

        return $kept;
    }

    /** @param array<array-key, mixed> $fields
     *  @return list<string>
     */
    private function checkedFields(array $fields): array
    {
        if ($fields === [] || count($fields) > 20) {
            throw new InvalidArgumentException('CRUD needs 1 to 20 unique field names.');
        }
        $checked = [];
        $seen = [];
        foreach ($fields as $field) {
            if (!is_string($field) || preg_match('/\A[a-z][a-z0-9_]{0,62}\z/D', $field) !== 1) {
                throw new InvalidArgumentException('CRUD field names must be lowercase PHP-safe identifiers.');
            }
            if (isset($seen[$field])) {
                throw new InvalidArgumentException('CRUD needs 1 to 20 unique field names.');
            }
            $seen[$field] = true;
            $checked[] = $field;
        }

        return $checked;
    }

    /** @param array<array-key, mixed> $permissions
     *  @return array<string, string>
     */
    private function checkedPermissions(array $permissions): array
    {
        $map = [];
        foreach ($permissions as $entry) {
            if (!is_string($entry) || substr_count($entry, '=') !== 1) {
                throw new InvalidArgumentException('Each permission must use operation=permission syntax.');
            }
            [$operation, $permission] = explode('=', $entry, 2);
            if (!in_array($operation, self::OPERATIONS, true) || isset($map[$operation])) {
                throw new InvalidArgumentException('CRUD permissions must name each supported operation once.');
            }
            new PermissionName($permission);
            $map[$operation] = $permission;
        }
        if (array_diff(self::OPERATIONS, array_keys($map)) !== []) {
            throw new InvalidArgumentException('Explicit permissions are required for index, view, create, update and delete.');
        }
        ksort($map);

        return $map;
    }

    private function assertIdentifier(string $identifier): void
    {
        if (preg_match('/\A[a-z][a-z0-9-]{0,63}\z/D', $identifier) !== 1) {
            throw new InvalidArgumentException('CRUD resource name must be a lowercase slug.');
        }
    }

    private function assertNamespace(string $namespace): void
    {
        $trimmed = trim($namespace, '\\');
        if ($trimmed === '') {
            throw new InvalidArgumentException('A PHP namespace is required.');
        }
        $parts = explode('\\', $trimmed);
        foreach ($parts as $part) {
            if (preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/D', $part) !== 1 || in_array(strtolower($part), self::PHP_RESERVED, true)) {
                throw new InvalidArgumentException('PHP namespace segments must be valid non-reserved identifiers.');
            }
        }
    }

    private function assertRelativeDirectory(string $path): void
    {
        if ($path === '' || str_contains($path, '\\') || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path) === 1) {
            throw new InvalidArgumentException('CRUD target directory must be a portable relative path.');
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || preg_match('/[<>:"|?*\x00-\x1f]/', $segment) === 1) {
                throw new InvalidArgumentException('CRUD target directory contains an invalid segment.');
            }
        }
    }

    /** @param list<string> $fields
     *  @param array<string, string> $permissions
     */
    private function renderProvider(
        string $class,
        string $namespace,
        string $name,
        string $singular,
        string $plural,
        string $route,
        AuthorizationResourceScope $scope,
        array $fields,
        array $permissions,
    ): string {
        $fieldLines = [];
        $columns = [];
        $formFields = [];
        foreach ($fields as $field) {
            $label = $this->label($field);
            $fieldLines[] = '            ' . var_export($field, true) . ',';
            $columns[] = '            ->column(' . var_export(str_replace('_', '-', $field), true) . ', ' . var_export($label, true) . ', ' . var_export($field, true) . ')';
            $formFields[] = '            Field::text(' . var_export($field, true) . ')->label(' . var_export($label, true) . '),';
        }
        $permissionLines = [];
        foreach (self::OPERATIONS as $operation) {
            $permissionLines[] = '                ' . var_export($operation, true) . ' => new PermissionName(' . var_export($permissions[$operation], true) . '),';
        }
        $fieldCode = implode("\n", $fieldLines);
        $columnCode = implode("\n", $columns);
        $formCode = implode("\n", $formFields);
        $permissionCode = implode("\n", $permissionLines);
        $routeValue = var_export($route, true);
        $scopeValue = 'AuthorizationResourceScope::' . ($scope === AuthorizationResourceScope::GLOBAL ? 'GLOBAL' : 'TENANT_SCOPED');

        return "<?php\n\ndeclare(strict_types=1);\n\nnamespace {$namespace};\n\n"
            . "use GouveaTech\\Admin\\ResourceDefinition;\nuse GouveaTech\\Admin\\ResourceRepositoryInterface;\n"
            . "use GouveaTech\\Authorization\\Permission\\PermissionName;\nuse GouveaTech\\Authorization\\Request\\AuthorizationResourceScope;\n"
            . "use GouveaTech\\DataGrid\\GridBuilder;\nuse GouveaTech\\FormBuilder\\Definition\\Form;\nuse GouveaTech\\FormBuilder\\Field;\n\n"
            . "final class {$class}ResourceProvider\n{\n"
            . "    public static function definition(ResourceRepositoryInterface \$repository): ResourceDefinition\n    {\n"
            . "        \$fields = [\n{$fieldCode}\n        ];\n"
            . "        \$gridBuilder = new GridBuilder(" . var_export($name, true) . ", " . var_export($plural, true) . ");\n"
            . "        \$gridBuilder\n{$columnCode}\n            ->searchable(...\$fields);\n"
            . "        \$createFields = [\n{$formCode}\n        ];\n"
            . "        \$editFields = \$createFields;\n"
            . "        \$createForm = Form::post(" . var_export($name . '-create', true) . ")->title(" . var_export('Novo ' . $singular, true) . ")->add(...\$createFields)->submit('save', 'Criar')->build();\n"
            . "        \$editForm = Form::post(" . var_export($name . '-edit', true) . ")->title(" . var_export('Editar ' . $singular, true) . ")->add(...\$editFields)->submit('save', 'Salvar alterações')->build();\n"
            . "        return new ResourceDefinition(\n"
            . "            " . var_export($name, true) . ",\n            " . var_export($singular, true) . ",\n            " . var_export($plural, true) . ",\n            {$routeValue},\n"
            . "            \$fields,\n            \$fields,\n            \$gridBuilder->build(),\n            \$createForm,\n            \$editForm,\n            [\n{$permissionCode}\n            ],\n            \$repository,\n            {$scopeValue},\n        );\n"
            . "    }\n}\n";
    }

    private function renderContractTest(string $class, string $namespace, string $name): string
    {
        $fqcn = $namespace . '\\' . $class . 'ResourceProvider';
        return "<?php\n\ndeclare(strict_types=1);\n\nuse {$fqcn};\nuse GouveaTech\\Admin\\ResourceRepositoryInterface;\nuse PHPUnit\\Framework\\TestCase;\n\n"
            . "final class {$class}ResourceProviderTest extends TestCase\n{\n"
            . "    public function testGeneratedResourceDefinitionIsTypedAndStable(): void\n    {\n"
            . "        \$repository = \$this->createMock(ResourceRepositoryInterface::class);\n"
            . "        \$resource = {$class}ResourceProvider::definition(\$repository);\n"
            . "        self::assertSame(" . var_export($name, true) . ", \$resource->id);\n"
            . "        self::assertSame(\$resource->id, \$resource->grid->id);\n"
            . "        self::assertNotEmpty(\$resource->fields);\n"
            . "    }\n}\n";
    }

    private function className(string $identifier): string
    {
        $parts = preg_split('/[-_]+/', $identifier) ?: [];
        $class = implode('', array_map(static fn (string $part): string => ucfirst($part), $parts));
        if ($class === '' || preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/D', $class) !== 1
            || in_array(strtolower($class), self::PHP_RESERVED, true)
        ) {
            throw new InvalidArgumentException('CRUD name cannot be converted to a safe PHP class.');
        }

        return $class;
    }

    private function label(string $field): string
    {
        return ucfirst(str_replace('_', ' ', $field));
    }
}
