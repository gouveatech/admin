<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Tests\Unit;

use GouveaTech\Admin\Generation\CrudScaffolder;
use GouveaTech\Admin\Generation\AdminCrudCommand;
use GouveaTech\Admin\Generation\AdminCommands;
use GouveaTech\Console\CommandInterface;
use GouveaTech\Console\CommandRegistry;
use GouveaTech\Console\InputInterface;
use GouveaTech\Console\OutputInterface;
use GouveaTech\Generators\Filesystem\ProjectWriter;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CrudScaffolderTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-admin-generator-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->root));
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    public function testPreviewIsDeterministicAndDoesNotWrite(): void
    {
        $scaffolder = $this->scaffolder();
        $first = $scaffolder->files(...$this->arguments());
        $second = $scaffolder->files(...$this->arguments());
        self::assertCount(2, $first);
        self::assertSame(
            array_map(static fn ($file): array => [$file->relativePath, hash('sha256', $file->contents)], $first),
            array_map(static fn ($file): array => [$file->relativePath, hash('sha256', $file->contents)], $second),
        );
        self::assertFileDoesNotExist($this->root . '/app/Admin/Resources/OrdersResourceProvider.php');
    }

    public function testWriteCreatesRunnableTypedResourceAndRefusesOverwrite(): void
    {
        $scaffolder = $this->scaffolder();
        $files = $scaffolder->files(...$this->arguments());
        $scaffolder->write($files);
        self::assertFileExists($this->root . '/app/Admin/Resources/OrdersResourceProvider.php');
        self::assertFileExists($this->root . '/tests/Generated/OrdersResourceProviderTest.php');
        $this->assertPhpSyntaxValid($this->root . '/app/Admin/Resources/OrdersResourceProvider.php');
        $this->assertPhpSyntaxValid($this->root . '/tests/Generated/OrdersResourceProviderTest.php');
        $this->expectException(RuntimeException::class);
        $scaffolder->files(...$this->arguments());
    }

    public function testConsoleCommandRegistrationIsOptionalAndUsesThePublicRegistry(): void
    {
        $command = new AdminCrudCommand($this->scaffolder());
        $registry = new CommandRegistry();
        AdminCommands::register($registry, static fn (): CommandInterface => $command);

        self::assertFalse($registry->isFrozen());
        self::assertSame('make:crud', $registry->definition('make:crud')?->name);
        $factory = $registry->factory('make:crud');
        self::assertNotNull($factory);
        self::assertSame($command, $factory());
    }

    public function testTraversalInjectionAndMissingPermissionInputsAreRejected(): void
    {
        $scaffolder = $this->scaffolder();
        $arguments = $this->arguments();
        $arguments[2] = '../outside';
        try {
            $scaffolder->files(...$arguments);
            self::fail('Traversal path should have been rejected.');
        } catch (InvalidArgumentException) {
            self::assertFileDoesNotExist(dirname($this->root) . '/outside/OrdersResourceProvider.php');
        }
        $arguments = $this->arguments();
        $arguments[7] = ['name;system'];
        $this->expectException(InvalidArgumentException::class);
        $scaffolder->files(...$arguments);
    }

    public function testNonStringFieldValuesAreRejectedAtTheGeneratorBoundary(): void
    {
        $arguments = $this->arguments();
        $arguments[7] = ['name', 42];

        $this->expectException(InvalidArgumentException::class);
        $this->scaffolder()->files(...$arguments);
    }

    public function testConsoleCommandRejectsMissingRequiredStringInsteadOfCastingIt(): void
    {
        $input = $this->createMock(InputInterface::class);
        $input->method('argument')->with('name')->willReturn('orders');
        $input->method('option')->with('namespace')->willReturn(null);
        $output = $this->createMock(OutputInterface::class);
        $output->expects(self::once())->method('writeLine')->with(self::stringContains('generation refused'));

        $command = new AdminCrudCommand($this->scaffolder());
        self::assertSame(2, $command->execute($input, $output));
    }

    private function scaffolder(): CrudScaffolder
    {
        return new CrudScaffolder(new ProjectWriter($this->root));
    }

    /** @return array{string, string, string, string, string, string, string, list<string>, list<string>} */
    private function arguments(): array
    {
        return [
            'orders',
            'App\\Admin\\Resources',
            'app/Admin/Resources',
            'Order',
            'Orders',
            '/orders',
            'tenant',
            ['name', 'status'],
            [
                'index=orders.index',
                'view=orders.view',
                'create=orders.create',
                'update=orders.update',
                'delete=orders.delete',
            ],
        ];
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path) || is_link($path)) {
            if (is_file($path) || is_link($path)) {
                unlink($path);
            }
            return;
        }
        $entries = scandir($path);
        foreach (is_array($entries) ? $entries : [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $this->removeTree($path . DIRECTORY_SEPARATOR . $entry);
            }
        }
        rmdir($path);
    }

    private function assertPhpSyntaxValid(string $path): void
    {
        $process = proc_open(
            [PHP_BINARY, '-l', $path],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        if (!is_resource($process)) {
            throw new RuntimeException('PHP syntax check process could not start.');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);
        $diagnostics = (is_string($stdout) ? $stdout : '') . (is_string($stderr) ? $stderr : '');

        self::assertSame(0, $status, $diagnostics);
    }
}
