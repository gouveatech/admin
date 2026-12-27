<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Tests\Integration;

use ArrayObject;
use Closure;
use DomainException;
use Error;
use GouveaTech\Admin\AdminAuthorization;
use GouveaTech\Admin\AdminKernel;
use GouveaTech\Admin\AdminPanelDefinition;
use GouveaTech\Admin\AdminRecord;
use GouveaTech\Admin\AdminRequestContext;
use GouveaTech\Admin\Exception\AccessDeniedException;
use GouveaTech\Admin\ResourceActionDefinition;
use GouveaTech\Admin\ResourceDefinition;
use GouveaTech\Admin\ResourceRegistry;
use GouveaTech\Admin\Tests\Support\P2Fixture;
use GouveaTech\Authorization\Authorization\AuthorizationManager;
use GouveaTech\Authorization\Authorization\AuthorizationTenantMode;
use GouveaTech\Authorization\Contract\AuthorizationManagerInterface;
use GouveaTech\Authorization\Decision\AuthorizationDecision;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Authorization\Request\AuthorizationRequest;
use GouveaTech\DataGrid\ActionResult;
use GouveaTech\DataGrid\Exception\InvalidGridStateException;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\Ui\Theme\ThemeMode;
use InvalidArgumentException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * Independent P2 audit probes for the custom action result contract (GT-FRAMEWORK-088B).
 *
 * Every scenario counts handler executions and checks both tenants, so a status code alone never proves an outcome.
 */
final class AdminActionResultP2AuditTest extends TestCase
{
    private const LOCALES = [null, 'en-US', 'pt-BR'];
    private const KINDS = [
        'single' => [false, false],
        'single destructive' => [false, true],
        'bulk' => [true, false],
        'bulk destructive' => [true, true],
    ];

    private int $calls = 0;

    /** @return iterable<string, array{mixed, int}> */
    public static function returnValues(): iterable
    {
        yield 'false' => [false, 409];
        yield 'true' => [true, 303];
        yield 'null' => [null, 303];
        yield 'integer zero' => [0, 303];
        yield 'float zero' => [0.0, 303];
        yield 'string zero' => ['0', 303];
        yield 'empty string' => ['', 303];
        yield 'string false' => ['false', 303];
        yield 'empty array' => [[], 303];
        yield 'array holding false' => [[false], 303];
        yield 'plain object' => [new stdClass(), 303];
        yield 'empty countable object' => [new ArrayObject(), 303];
        yield 'nested ActionResult holding false' => [new ActionResult('probe', ['r1'], false), 303];
        yield 'closure returning false' => [static fn (): bool => false, 303];
    }

    #[DataProvider('returnValues')]
    public function testOnlyStrictFalseIsAConflictForEveryKindOfActionAndLocale(mixed $value, int $expected): void
    {
        foreach (self::KINDS as $kind => [$bulk, $destructive]) {
            foreach (self::LOCALES as $locale) {
                $fixture = self::fixture();
                $this->calls = 0;
                $kernel = $this->kernel($fixture, static fn (): mixed => $value, $bulk, $destructive, $locale);
                $response = $fixture->handle($kernel, 'POST', '/admin/items', self::body($fixture, $bulk, $destructive));

                $label = $kind . ' / ' . ($locale ?? 'omitted');
                self::assertSame($expected, $response->getStatusCode(), $label);
                self::assertSame(1, $this->calls, $label);
                self::assertSame($expected === 303 ? '/admin/items' : '', $response->getHeaderLine('Location'), $label);
                self::assertSame('no-store', $response->getHeaderLine('Cache-Control'), $label);
            }
        }
    }

    public function testVoidHandlerIsASuccessfulCompletion(): void
    {
        $fixture = self::fixture();
        $kernel = $this->kernel($fixture, static function (): void {
        });

        self::assertSame(303, $fixture->handle($kernel, 'POST', '/admin/items', self::body($fixture))->getStatusCode());
        self::assertSame(1, $this->calls);
    }

    /** @return iterable<string, array{Throwable}> */
    public static function handlerFailures(): iterable
    {
        yield 'runtime exception' => [new RuntimeException('secret-dsn')];
        yield 'domain exception' => [new DomainException('secret-dsn')];
        yield 'php error' => [new Error('secret-dsn')];
        // These two types are what the kernel uses for requests it refuses before running anything.
        yield 'invalid argument' => [new InvalidArgumentException('secret-dsn')];
        yield 'grid state exception' => [new InvalidGridStateException('secret-dsn')];
    }

    #[DataProvider('handlerFailures')]
    public function testAHandlerFailureIsNeverReportedAsARefusedRequest(Throwable $failure): void
    {
        foreach (self::KINDS as $kind => [$bulk, $destructive]) {
            $fixture = self::fixture();
            $this->calls = 0;
            $kernel = $this->kernel($fixture, static function () use ($fixture, $failure): never {
                $fixture->rows['alpha']['r1']['name'] = 'Parcial';
                throw $failure;
            }, $bulk, $destructive);
            $body = self::body($fixture, $bulk, $destructive);
            $response = $fixture->handle($kernel, 'POST', '/admin/items', $body);

            self::assertSame(500, $response->getStatusCode(), $kind);
            self::assertStringNotContainsString('secret-dsn', (string) $response->getBody(), $kind);
            self::assertWarnsBeforeResubmission($response, $kind);
            self::assertSame(400, $fixture->handle($kernel, 'POST', '/admin/items', $body)->getStatusCode(), $kind);
            self::assertSame(1, $this->calls, $kind);
            self::assertSame('Parcial', $fixture->rows['alpha']['r1']['name'], $kind);
        }
    }

    /** The Admin's own denial type keeps its established 404 when a handler or its repository raises it. */
    public function testAHandlerDenialKeepsTheUnavailableRecordResponse(): void
    {
        $fixture = self::fixture();
        $kernel = $this->kernel($fixture, static function (): never {
            throw new AccessDeniedException('secret-dsn');
        });
        $response = $fixture->handle($kernel, 'POST', '/admin/items', self::body($fixture));

        self::assertSame(404, $response->getStatusCode());
        self::assertSame(1, $this->calls);
        self::assertStringNotContainsString('secret-dsn', (string) $response->getBody());
        self::assertStringNotContainsStringIgnoringCase('tente novamente', (string) $response->getBody());
    }

    public function testAPartialBulkEffectFollowedByFalseIsKeptAndDescribedHonestly(): void
    {
        $fixture = self::fixture();
        $kernel = $this->kernel($fixture, static function (AdminRequestContext $context, AdminRecord|array $records) use ($fixture): bool {
            $fixture->rows['alpha']['r1']['name'] = 'Aplicado';

            return false;
        }, bulk: true, destructive: true);
        $body = self::body($fixture, true, true);
        $response = $fixture->handle($kernel, 'POST', '/admin/items', $body);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(['Aplicado', 'Alpha Two'], array_column($fixture->rows['alpha'], 'name'));
        self::assertWarnsBeforeResubmission($response);
        self::assertStringContainsString('Parte dela pode ter sido aplicada', (string) $response->getBody());

        // Reloading the 409 page resubmits the same token: nothing runs and the page still asks for a state check.
        $reload = $fixture->handle($kernel, 'POST', '/admin/items', $body);
        self::assertSame(400, $reload->getStatusCode());
        self::assertWarnsBeforeResubmission($reload);
        self::assertSame(1, $this->calls);
    }

    /** After a double click the browser shows only the second answer, although the first submission succeeded. */
    public function testTheReplayAnswerAfterASuccessDoesNotInviteASecondExecution(): void
    {
        $fixture = self::fixture();
        $kernel = $this->kernel($fixture, static fn (): bool => true);
        $body = self::body($fixture);

        self::assertSame(303, $fixture->handle($kernel, 'POST', '/admin/items', $body)->getStatusCode());
        $replay = $fixture->handle($kernel, 'POST', '/admin/items', $body);
        self::assertSame(400, $replay->getStatusCode());
        self::assertWarnsBeforeResubmission($replay);
        self::assertSame(1, $this->calls);
    }

    public function testANewTokenIsANewLegitimateSubmissionAfterFalse(): void
    {
        $fixture = self::fixture();
        $kernel = $this->kernel($fixture, fn (): bool => $this->calls > 1);

        self::assertSame(409, $fixture->handle($kernel, 'POST', '/admin/items', self::body($fixture))->getStatusCode());
        self::assertSame(303, $fixture->handle($kernel, 'POST', '/admin/items', self::body($fixture))->getStatusCode());
        self::assertSame(2, $this->calls);
    }

    /** A failing repository write has the same unknown state; a failing read may still be retried. */
    public function testOnlySafeRequestsSuggestRetryingAfterAnUnexpectedFailure(): void
    {
        $fixture = self::fixture();
        $kernel = $this->kernel($fixture, static fn (): bool => true, repositoryFailure: new RuntimeException('secret-dsn'));
        $read = $fixture->handle($kernel, 'GET', '/admin/items');
        self::assertSame(500, $read->getStatusCode());
        self::assertStringContainsString('Tente novamente.', (string) $read->getBody());

        foreach ([[new RuntimeException('secret-dsn'), 500], [new InvalidArgumentException('secret-dsn'), 400]] as [$failure, $status]) {
            $fixture = self::fixture();
            $kernel = $this->kernel($fixture, static fn (): bool => true, repositoryFailure: $failure);
            $write = $fixture->handle($kernel, 'POST', '/admin/items/new', [
                '_fb' => 'items-create',
                '_token' => $fixture->csrf->issueToken(),
                '_fb_submit' => 'save',
                'name' => 'Novo',
            ]);
            self::assertSame($status, $write->getStatusCode());
            self::assertStringNotContainsString('secret-dsn', (string) $write->getBody());
            self::assertWarnsBeforeResubmission($write);
        }
        self::assertSame(0, $this->calls);
    }

    /** @return iterable<string, array{string, int}> */
    public static function refusedRequests(): iterable
    {
        foreach ([
            'csrf missing', 'csrf invalid', 'csrf array', 'csrf issued to another session', 'record of another tenant', 'record unknown',
            'record id manipulated', 'record id array', 'record missing', 'action unknown', 'action array', 'action of another grid',
            'confirmation missing', 'confirmation not literal', 'action permission denied', 'one record denied',
            'bulk forged id', 'bulk index outside the page', 'bulk empty', 'bulk contains denied record',
        ] as $scenario) {
            yield $scenario => [$scenario, 400];
        }
        yield 'index permission denied' => ['index permission denied', 403];
        yield 'membership revoked' => ['membership revoked', 403];
        yield 'tenant missing' => ['tenant missing', 403];
        yield 'anonymous' => ['anonymous', 401];
        yield 'GET with action parameters' => ['GET with action parameters', 200];
        yield 'PUT' => ['PUT', 405];
    }

    #[DataProvider('refusedRequests')]
    public function testARefusedRequestNeverReachesAHandlerThatWouldReturnFalse(string $scenario, int $expected): void
    {
        $bulk = str_starts_with($scenario, 'bulk');
        foreach (self::LOCALES as $locale) {
            $fixture = self::fixture();
            $before = $fixture->rows;
            $this->calls = 0;
            $denied = in_array($scenario, ['one record denied', 'bulk contains denied record'], true) ? 'r2' : null;
            $kernel = $this->kernel($fixture, static fn (): bool => false, $bulk, true, $locale, $denied);
            $body = self::body($fixture, $bulk, true);
            $changes = match ($scenario) {
                'csrf missing' => ['csrf_token' => null],
                'csrf invalid' => ['csrf_token' => str_repeat('A', 43)],
                'csrf array' => ['csrf_token' => [$body['csrf_token']]],
                'csrf issued to another session' => ['csrf_token' => (new P2Fixture())->csrf->issueToken()],
                'record of another tenant' => ['gtg_items_record_id' => 'b1'],
                'record unknown' => ['gtg_items_record_id' => 'zz'],
                'record id manipulated' => ['gtg_items_record_id' => "r1' OR '1'='1"],
                'record id array' => ['gtg_items_record_id' => ['r1']],
                'record missing' => ['gtg_items_record_id' => null],
                'action unknown' => ['gtg_items_action' => 'drop'],
                'action array' => ['gtg_items_action' => ['probe']],
                'action of another grid' => ['gtg_items_action' => null, 'gtg_others_action' => 'probe'],
                'confirmation missing' => ['gtg_items_confirmed' => null],
                'confirmation not literal' => ['gtg_items_confirmed' => 'true'],
                'one record denied' => ['gtg_items_record_id' => 'r2'],
                'bulk forged id' => ['gtg_items_selected_id_0' => 'b1'],
                'bulk index outside the page' => ['gtg_items_select_7' => '1', 'gtg_items_selected_id_7' => 'r1'],
                'bulk empty' => ['gtg_items_select_0' => null, 'gtg_items_select_1' => null],
                default => [],
            };
            $body = array_filter([...$body, ...$changes], static fn (mixed $value): bool => $value !== null);
            if ($scenario === 'action permission denied') {
                $fixture->deniedPermission = 'items.update';
            } elseif ($scenario === 'index permission denied') {
                $fixture->deniedPermission = 'items.index';
            } elseif ($scenario === 'membership revoked') {
                $fixture->member = false;
            } elseif ($scenario === 'tenant missing') {
                $fixture->tenant = null;
            } elseif ($scenario === 'anonymous') {
                $fixture->authenticated = false;
            }
            $method = match ($scenario) {
                'GET with action parameters' => 'GET',
                'PUT' => 'PUT',
                default => 'POST',
            };
            $response = $fixture->handle($kernel, $method, '/admin/items', $body, $method === 'GET' ? $body : []);

            self::assertSame($expected, $response->getStatusCode(), $scenario . ' / ' . ($locale ?? 'omitted'));
            self::assertSame(0, $this->calls, $scenario);
            self::assertSame($before, $fixture->rows, $scenario);
            self::assertStringNotContainsString('Beta One', (string) $response->getBody(), $scenario);
        }
    }

    public function testTheConflictPageEscapesConfigurationAndRevealsNoRecordOrHandlerData(): void
    {
        $fixture = self::fixture();
        $fixture->rows['alpha']['r1']['name'] = '<img src=x onerror=alert(1)>';
        $kernel = $this->kernel($fixture, static fn (): bool => false, panelTitle: '</title><script>alert(1)</script>');
        $token = $fixture->csrf->issueToken();
        $body = [...self::body($fixture), 'csrf_token' => $token, 'note' => '<script>alert(2)</script>'];
        $html = (string) $fixture->handle($kernel, 'POST', '/admin/items', $body)->getBody();

        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('onerror', $html);
        self::assertStringNotContainsString($token, $html);
        self::assertStringContainsString('&lt;/title&gt;&lt;script&gt;', $html);
        self::assertDoesNotMatchRegularExpression('#(?:https?:)?//#', $html);
    }

    /** @return iterable<string, array{string, int}> */
    public static function racingOutcomes(): iterable
    {
        yield 'true' => ['true', 303];
        yield 'false' => ['false', 409];
        yield 'exception after a partial effect' => ['throw', 500];
    }

    /** Three PHP processes post the same token through a complete kernel and one locked native session. */
    #[DataProvider('racingOutcomes')]
    public function testConcurrentSubmissionsOfOneTokenExecuteTheHandlerOnce(string $outcome, int $winner): void
    {
        $savePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-admin-action-race-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($savePath, 0700));
        $sessionId = 'gtadminaction' . bin2hex(random_bytes(8));
        $ledger = $savePath . DIRECTORY_SEPARATOR . 'ledger.txt';
        try {
            [$token] = self::race([['issue', $savePath, $sessionId, '', '0', $ledger, $outcome]]);
            self::assertMatchesRegularExpression('/\A[A-Za-z0-9_-]{43}\z/', $token);
            $barrier = sprintf('%.6F', microtime(true) + 1.0);
            $statuses = self::race(array_fill(0, 3, ['submit', $savePath, $sessionId, $token, $barrier, $ledger, $outcome]));
            $expected = ['400', '400', (string) $winner];
            sort($expected);
            sort($statuses);
            self::assertSame($expected, $statuses);
            self::assertSame("executed\n", file_get_contents($ledger));
        } finally {
            foreach (glob($savePath . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($savePath);
        }
    }

    /**
     * @param list<list<string>> $commands
     * @return list<string>
     */
    private static function race(array $commands): array
    {
        $processes = [];
        foreach ($commands as $arguments) {
            $process = proc_open(
                [PHP_BINARY, dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'action-race.php', ...$arguments],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                null,
                null,
                ['bypass_shell' => true],
            );
            self::assertIsResource($process);
            $processes[] = [$process, $pipes];
        }
        $outputs = [];
        foreach ($processes as [$process, $pipes]) {
            $outputs[] = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            self::assertSame(0, proc_close($process));
        }

        return $outputs;
    }

    private static function assertWarnsBeforeResubmission(ResponseInterface $response, string $label = ''): void
    {
        $body = (string) $response->getBody();
        self::assertStringNotContainsStringIgnoringCase('tente novamente', $body, $label);
        self::assertStringContainsString('estado atual', $body, $label);
    }

    private static function fixture(): P2Fixture
    {
        $fixture = new P2Fixture();
        $fixture->rows['alpha']['r2'] = ['code' => 'C-002', 'name' => 'Alpha Two'];

        return $fixture;
    }

    /** @return array<string, mixed> */
    private static function body(P2Fixture $fixture, bool $bulk = false, bool $destructive = false): array
    {
        return [
            'csrf_token' => $fixture->csrf->issueToken(),
            'gtg_items_action' => 'probe',
            ...($bulk
                ? ['gtg_items_select_0' => '1', 'gtg_items_selected_id_0' => 'r1', 'gtg_items_select_1' => '1', 'gtg_items_selected_id_1' => 'r2']
                : ['gtg_items_record_id' => 'r1']),
            ...($destructive ? ['gtg_items_confirmed' => '1'] : []),
        ];
    }

    private function kernel(
        P2Fixture $fixture,
        Closure $handler,
        bool $bulk = false,
        bool $destructive = false,
        ?string $locale = null,
        ?string $deniedRecord = null,
        ?Throwable $repositoryFailure = null,
        string $panelTitle = 'Audit',
    ): AdminKernel {
        $base = $fixture->resource();
        $grid = (new GridBuilder('items', 'Itens'))->column('name', 'Nome', 'name')->column('code', 'Código', 'code');
        if ($locale !== null) {
            $grid->locale($locale);
        }
        $repository = $fixture;
        if ($repositoryFailure !== null) {
            $repository = $this->createStub(\GouveaTech\Admin\ResourceRepositoryInterface::class);
            $repository->method('page')->willThrowException($repositoryFailure);
            $repository->method('create')->willThrowException($repositoryFailure);
        }
        $resource = new ResourceDefinition(
            $base->id,
            $base->singular,
            $base->plural,
            $base->route,
            $base->fields,
            $base->detailFields,
            $grid->build(),
            $base->createForm,
            $base->editForm,
            $base->permissions,
            $repository,
            $base->scope,
            [new ResourceActionDefinition(
                'probe',
                'Sondar',
                new PermissionName('items.update'),
                function (AdminRequestContext $context, AdminRecord|array $records) use ($handler): mixed {
                    ++$this->calls;

                    return $handler($context, $records);
                },
                $bulk,
                $destructive,
            )],
        );
        $manager = new AuthorizationManager($fixture, $fixture, AuthorizationTenantMode::STRICT_MULTITENANT, $fixture);

        return new AdminKernel(
            new AdminPanelDefinition($panelTitle, 'Audit', '/admin', ThemeMode::Light, [], new PermissionName('admin.dashboard'), $fixture),
            new ResourceRegistry([$resource]),
            $fixture,
            new AdminAuthorization($deniedRecord === null ? $manager : self::denyingRecord($manager, $deniedRecord), $fixture),
            $fixture->csrf,
            new Psr17Factory(),
            null,
            $fixture->replayGuard,
        );
    }

    /** Denies the action permission for exactly one record id, as an application policy would. */
    private static function denyingRecord(AuthorizationManagerInterface $manager, string $deniedRecord): AuthorizationManagerInterface
    {
        return new class ($manager, $deniedRecord) implements AuthorizationManagerInterface {
            public function __construct(private readonly AuthorizationManagerInterface $manager, private readonly string $deniedRecord)
            {
            }

            public function decide(AuthorizationRequest $request): AuthorizationDecision
            {
                return $this->manager->decide($request);
            }

            public function allows(AuthorizationRequest $request): bool
            {
                return $request->resource?->identifier !== $this->deniedRecord && $this->manager->allows($request);
            }
        };
    }
}
