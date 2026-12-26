<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Tests\Integration;

use GouveaTech\Admin\AdminRecord;
use GouveaTech\Admin\Demo\DemoKernelFactory;
use GouveaTech\Admin\NativeSessionAdminPostReplayGuard;
use GouveaTech\Admin\NavigationGroup;
use GouveaTech\Admin\NavigationItem;
use GouveaTech\Admin\Tests\Support\MemoryAdminPostReplayGuard;
use GouveaTech\Admin\Tests\Support\MemoryCsrfTokenStore;
use GouveaTech\Admin\Tests\Support\P2Fixture;
use GouveaTech\Authorization\Context\TenantReference;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Security\Csrf\CsrfProtector;
use GouveaTech\Ui\Ui;
use GouveaTech\Ui\UiConfiguration;
use InvalidArgumentException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PDO;
use PHPUnit\Framework\TestCase;

/** Regressions for the defects reproduced by the independent P2 audit (GT-FRAMEWORK-082). */
final class AdminP2RegressionTest extends TestCase
{
    private string $databasePath;
    private CsrfProtector $csrf;

    protected function setUp(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'gt-admin-p2-');
        self::assertIsString($path);
        $this->databasePath = $path;
        $_SESSION = [];
        $this->csrf = new CsrfProtector(new MemoryCsrfTokenStore());
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        if (is_file($this->databasePath)) {
            unlink($this->databasePath);
        }
    }

    /** D1: an encoded id is decoded once, so "a%41" never opens, edits or deletes the record "aA". */
    public function testEncodedRecordIdsAreDecodedExactlyOnce(): void
    {
        $kernel = $this->demo('owner-a');
        $pdo = new PDO('sqlite:' . $this->databasePath);
        $ids = ['a%41', 'aA', "O'Brien", 'a b', 'x?y', 'q#1', 'é-ü', '50%', '<b>', 'a&b'];
        foreach ($ids as $index => $id) {
            $pdo->prepare('INSERT INTO demo_records (id, tenant_id, name, status) VALUES (?, ?, ?, ?)')
                ->execute([$id, 'tenant-a', 'Sintético ' . $index, 'open']);
        }
        foreach ($ids as $index => $id) {
            $path = '/admin/records/' . rawurlencode($id);
            $response = $kernel->handle($this->request('GET', $path));
            self::assertSame(200, $response->getStatusCode(), $id);
            $html = (string) $response->getBody();
            self::assertStringContainsString('<dd>Sintético ' . $index . '</dd>', $html, $id);
            self::assertStringContainsString('href="' . $path . '/edit"', $html, $id);
            self::assertStringContainsString('href="' . $path . '/delete"', $html, $id);
        }

        $confirm = (string) $kernel->handle($this->request('GET', '/admin/records/a%2541/delete'))->getBody();
        self::assertStringContainsString('action="/admin/records/a%2541/delete"', $confirm);
        $deleted = $kernel->handle($this->request('POST', '/admin/records/a%2541/delete', [
            'csrf_token' => P2Fixture::formToken($confirm, 'csrf_token'),
            'confirmed' => '1',
        ]));
        self::assertSame(303, $deleted->getStatusCode());
        $remaining = $pdo->query("SELECT id FROM demo_records WHERE id IN ('a%41', 'aA')");
        self::assertNotFalse($remaining);
        self::assertSame(['aA'], $remaining->fetchAll(PDO::FETCH_COLUMN));
    }

    /** D1: ids that cannot be one URL segment are refused at the record boundary instead of becoming unreachable. */
    public function testUnaddressableRecordIdsAreRefused(): void
    {
        foreach (['', 'new', '.', '..', 'a/b', 'a\\b', "a\nb", str_repeat('x', 129)] as $id) {
            try {
                new AdminRecord($id, null, []);
                self::fail('The id should have been refused: ' . json_encode($id));
            } catch (InvalidArgumentException) {
                self::assertFalse(AdminRecord::isValidId($id));
            }
        }
        self::assertTrue(AdminRecord::isValidId("O'Brien & 50% <b>"));
    }

    /** D2: the listing links each record to its detail, edit and delete pages only when the permission allows it. */
    public function testListingLinksRecordsByCurrentPermission(): void
    {
        $owner = (string) $this->demo('owner-a')->handle($this->request('GET', '/admin/records'))->getBody();
        foreach (['', '/edit', '/delete'] as $suffix) {
            self::assertStringContainsString('href="/admin/records/record-a-1' . $suffix . '"', $owner);
        }
        self::assertStringNotContainsString('record-b-1', $owner);
        self::assertStringContainsString('aria-label="Ver registro: Ametista Dental"', $owner);

        $editor = (string) $this->demo('editor-a')->handle($this->request('GET', '/admin/records'))->getBody();
        self::assertStringContainsString('href="/admin/records/record-a-1/edit"', $editor);
        self::assertStringNotContainsString('href="/admin/records/record-a-1/delete"', $editor);

        $viewer = (string) $this->demo('viewer-b')->handle($this->request('GET', '/admin/records'))->getBody();
        self::assertStringContainsString('href="/admin/records/record-b-1"', $viewer);
        self::assertStringNotContainsString('/edit"', $viewer);
        self::assertStringNotContainsString('record-a-1', $viewer);
    }

    /** Multitenancy: a principal with every permission in tenant-a cannot read or mutate a tenant-b record. */
    public function testFullPermissionPrincipalCannotReachAnotherTenantRecord(): void
    {
        $kernel = $this->demo('owner-a');
        $pdo = new PDO('sqlite:' . $this->databasePath);
        $snapshot = static function () use ($pdo): array {
            $statement = $pdo->query('SELECT id, tenant_id, name, status FROM demo_records ORDER BY id');
            self::assertNotFalse($statement);

            return $statement->fetchAll(PDO::FETCH_ASSOC);
        };
        $before = $snapshot();
        $form = (string) $kernel->handle($this->request('GET', '/admin/records/record-a-1/edit'))->getBody();
        $editToken = P2Fixture::formToken($form);
        $confirm = (string) $kernel->handle($this->request('GET', '/admin/records/record-a-1/delete'))->getBody();

        self::assertSame(404, $kernel->handle($this->request('GET', '/admin/records/record-b-1'))->getStatusCode());
        self::assertSame(404, $kernel->handle($this->request('GET', '/admin/records/record-b-1/edit'))->getStatusCode());
        self::assertSame(404, $kernel->handle($this->request('POST', '/admin/records/record-b-1/edit', [
            '_fb' => 'records-edit', '_token' => $editToken, '_fb_submit' => 'save', 'name' => 'Adulterado', 'status' => 'open',
        ]))->getStatusCode());
        self::assertSame(404, $kernel->handle($this->request('POST', '/admin/records/record-b-1/delete', [
            'csrf_token' => P2Fixture::formToken($confirm, 'csrf_token'), 'confirmed' => '1',
        ]))->getStatusCode());
        self::assertSame(400, $kernel->handle($this->request('POST', '/admin/records', [
            'csrf_token' => $this->csrf->issueToken(), 'gtg_records_action' => 'close', 'gtg_records_record_id' => 'record-b-1',
        ]))->getStatusCode());
        $search = (string) $kernel->handle($this->request('GET', '/admin/search', [], ['q' => 'Calcedônia']))->getBody();
        self::assertStringNotContainsString('record-b-1', $search);
        self::assertStringNotContainsString('Calcedônia Técnica (', $search);
        self::assertSame($before, $snapshot());
    }

    /** D4 and D11: form pages and validation messages follow the pt-BR panel, with one heading for create. */
    public function testFormsRenderAndValidateInPortuguese(): void
    {
        $kernel = $this->demo('owner-a');
        $page = (string) $kernel->handle($this->request('GET', '/admin/records/new'))->getBody();
        self::assertStringContainsString('<h1 class="gt-admin-page-title">Novo registro</h1>', $page);
        $invalid = $kernel->handle($this->request('POST', '/admin/records/new', [
            '_fb' => 'records-create', '_token' => P2Fixture::formToken($page), '_fb_submit' => 'save', 'name' => '', 'status' => 'zz',
        ]));
        self::assertSame(422, $invalid->getStatusCode());
        $html = (string) $invalid->getBody();
        self::assertStringContainsString('<h1 class="gt-admin-page-title">Novo registro</h1>', $html);
        self::assertStringContainsString('Corrija os problemas abaixo', $html);
        self::assertStringContainsString('Preencha Nome', $html);
        self::assertStringNotContainsString('Fix the following', $html);
        self::assertStringNotContainsString('is required', $html);
    }

    /** D5: a failed edit keeps showing read-only values, which are never taken from the request. */
    public function testFailedEditKeepsReadOnlyValuesWithoutAcceptingThem(): void
    {
        $fixture = new P2Fixture();
        $kernel = $fixture->kernel();
        $form = (string) $fixture->handle($kernel, 'GET', '/admin/items/r1/edit')->getBody();
        $body = ['_fb' => 'items-edit', '_token' => P2Fixture::formToken($form), '_fb_submit' => 'save', 'code' => 'HACK', 'name' => str_repeat('x', 21)];
        $invalid = $fixture->handle($kernel, 'POST', '/admin/items/r1/edit', $body);
        self::assertSame(422, $invalid->getStatusCode());
        self::assertMatchesRegularExpression('/name="code"[^>]*value="C-001"[^>]*readonly/', (string) $invalid->getBody());
        $body['name'] = 'Alpha Two';
        self::assertSame(303, $fixture->handle($kernel, 'POST', '/admin/items/r1/edit', $body)->getStatusCode());
        self::assertSame(['code' => 'C-001', 'name' => 'Alpha Two'], $fixture->rows['alpha']['r1']);
        self::assertFalse($fixture->lastUpdate?->has('code'));
    }

    /** Authorization fails closed and never renders tenant data for revoked, failing or untrusted contexts. */
    public function testRevokedFailingOrUntrustedContextsFailClosedOnEveryRoute(): void
    {
        $routes = [['/admin', []], ['/admin/search', ['q' => 'Alpha']], ['/admin/items', []], ['/admin/items/r1', []], ['/admin/items/r1/edit', []], ['/admin/items/new', []], ['/admin/items/r1/delete', []]];
        $scenarios = [
            'permission revoked' => static function (P2Fixture $f): void { $f->permissionGranted = false; },
            'membership revoked' => static function (P2Fixture $f): void { $f->member = false; },
            'permission provider failure' => static function (P2Fixture $f): void { $f->providerThrows = true; },
            'tenant missing' => static function (P2Fixture $f): void { $f->tenant = null; },
            'tenant not a membership' => static function (P2Fixture $f): void { $f->tenant = 'beta'; },
        ];
        foreach ($scenarios as $label => $arrange) {
            $fixture = new P2Fixture();
            $arrange($fixture);
            $kernel = $fixture->kernel();
            foreach ($routes as [$path, $query]) {
                $response = $fixture->handle($kernel, 'GET', $path, [], $query);
                self::assertContains($response->getStatusCode(), [403, 404], $label . ' ' . $path);
                $html = (string) $response->getBody();
                self::assertStringNotContainsString('Alpha One', $html, $label . ' ' . $path);
                self::assertStringNotContainsString('Beta One', $html, $label . ' ' . $path);
            }
        }
    }

    /** A record changed between read and write: the documented version-field pattern refuses the stale save. */
    public function testStaleEditIsRefusedWithTheDocumentedVersionField(): void
    {
        $fixture = new P2Fixture();
        $repository = new class implements \GouveaTech\Admin\ResourceRepositoryInterface {
            public int $version = 1;
            public string $name = 'Original';
            public function page(\GouveaTech\Admin\ResourceDefinition $resource, \GouveaTech\Admin\AdminRequestContext $context, \GouveaTech\DataGrid\GridQuery $query): \GouveaTech\Admin\ResourcePage
            {
                return new \GouveaTech\Admin\ResourcePage([], 0, $query->state->page, $query->state->perPage);
            }
            public function find(\GouveaTech\Admin\ResourceDefinition $resource, \GouveaTech\Admin\AdminRequestContext $context, string $id): ?AdminRecord
            {
                return $id === 'r1' ? new AdminRecord('r1', new TenantReference('text', 'alpha'), ['name' => $this->name, 'version' => (string) $this->version]) : null;
            }
            public function create(\GouveaTech\Admin\ResourceDefinition $resource, \GouveaTech\Admin\AdminRequestContext $context, \GouveaTech\FormBuilder\Submission\ValidatedData $data): AdminRecord
            {
                throw new \RuntimeException('Not used.');
            }
            public function update(\GouveaTech\Admin\ResourceDefinition $resource, \GouveaTech\Admin\AdminRequestContext $context, string $id, \GouveaTech\FormBuilder\Submission\ValidatedData $data): ?AdminRecord
            {
                if ($data->string('version') !== (string) $this->version) {
                    return null;
                }
                $this->version++;
                $this->name = (string) $data->string('name');
                return $this->find($resource, $context, $id);
            }
            public function delete(\GouveaTech\Admin\ResourceDefinition $resource, \GouveaTech\Admin\AdminRequestContext $context, string $id): bool
            {
                return false;
            }
        };
        $fields = [\GouveaTech\FormBuilder\Field::text('name')->label('Nome')->required(), \GouveaTech\FormBuilder\Field::hidden('version')];
        $permissions = [];
        foreach (['index', 'view', 'create', 'update', 'delete'] as $operation) {
            $permissions[$operation] = new PermissionName('items.' . $operation);
        }
        $resource = new \GouveaTech\Admin\ResourceDefinition('items', 'Item', 'Itens', '/items', ['name', 'version'], ['name'],
            (new \GouveaTech\DataGrid\GridBuilder('items', 'Itens'))->column('name', 'Nome', 'name')->build(),
            \GouveaTech\FormBuilder\Definition\Form::post('items-create')->add(...$fields)->submit('save', 'Criar')->build(),
            \GouveaTech\FormBuilder\Definition\Form::post('items-edit')->add(...$fields)->submit('save', 'Salvar')->build(),
            $permissions, $repository);
        $kernel = $fixture->kernel(null, [], $resource);
        $first = (string) $fixture->handle($kernel, 'GET', '/admin/items/r1/edit')->getBody();
        $second = (string) $fixture->handle($kernel, 'GET', '/admin/items/r1/edit')->getBody();
        self::assertMatchesRegularExpression('/name="version"[^>]*value="1"/', $first);
        $save = static fn (string $form, string $name): int => $fixture->handle($kernel, 'POST', '/admin/items/r1/edit', [
            '_fb' => 'items-edit', '_token' => P2Fixture::formToken($form), '_fb_submit' => 'save', 'name' => $name, 'version' => '1',
        ])->getStatusCode();
        self::assertSame(303, $save($first, 'Primeiro administrador'));
        self::assertSame(404, $save($second, 'Segundo administrador'));
        self::assertSame('Primeiro administrador', $repository->name);
    }

    /** Anonymous requests receive 401 on every route, including mutations, and nothing is written. */
    public function testAnonymousRequestsAreRejectedBeforeAnyRoute(): void
    {
        $fixture = new P2Fixture();
        $fixture->authenticated = false;
        $kernel = $fixture->kernel();
        foreach ([['GET', '/admin'], ['GET', '/admin/items'], ['GET', '/admin/items/r1'], ['POST', '/admin/items/r1/delete'], ['POST', '/admin/items/new'], ['POST', '/admin/items']] as [$method, $path]) {
            $response = $fixture->handle($kernel, $method, $path, ['confirmed' => '1', 'name' => 'Anônimo']);
            self::assertSame(401, $response->getStatusCode(), $method . ' ' . $path);
            self::assertStringNotContainsString('Alpha One', (string) $response->getBody());
        }
        self::assertSame(['r1'], array_keys($fixture->rows['alpha']));
    }

    /** D7: search length is counted in characters, and invalid UTF-8 never reaches the provider. */
    public function testSearchCountsCharactersAndRefusesInvalidUtf8(): void
    {
        $fixture = new P2Fixture();
        $kernel = $fixture->kernel();
        self::assertSame(200, $fixture->handle($kernel, 'GET', '/admin/search', [], ['q' => str_repeat('é', 200)])->getStatusCode());
        self::assertSame(400, $fixture->handle($kernel, 'GET', '/admin/search', [], ['q' => str_repeat('é', 201)])->getStatusCode());
        self::assertSame(400, $fixture->handle($kernel, 'GET', '/admin/search', [], ['q' => "\xff\xfe"])->getStatusCode());
        self::assertSame(400, $fixture->handle($kernel, 'GET', '/admin/search', [], ['q' => "a\x00b"])->getStatusCode());
    }

    /** D9: the application's Ui configuration governs dashboard and form rendering, not a fresh default Ui. */
    public function testInjectedUiConfigurationIsUsedForFormsAndDashboard(): void
    {
        $fixture = new P2Fixture();
        $strict = new Ui(UiConfiguration::defaults()->withLimits(64, 1));
        $kernel = $fixture->kernel($strict);
        self::assertSame(500, $fixture->handle($kernel, 'GET', '/admin/items/new')->getStatusCode());
        $default = $fixture->kernel();
        self::assertSame(200, $fixture->handle($default, 'GET', '/admin/items/new')->getStatusCode());
    }

    /** D10: configuration that would shadow a route or hide a navigation entry is refused at construction. */
    public function testAmbiguousConfigurationIsRefused(): void
    {
        $fixture = new P2Fixture();
        try {
            new \GouveaTech\Admin\AdminKernel(
                new \GouveaTech\Admin\AdminPanelDefinition('P2', 'P2', '/admin', \GouveaTech\Ui\Theme\ThemeMode::Light, [], new PermissionName('admin.dashboard')),
                new \GouveaTech\Admin\ResourceRegistry([$fixture->resource('/search')]),
                $fixture,
                new \GouveaTech\Admin\AdminAuthorization(new \GouveaTech\Authorization\Authorization\AuthorizationManager($fixture, $fixture, \GouveaTech\Authorization\Authorization\AuthorizationTenantMode::STRICT_MULTITENANT, $fixture), $fixture),
                $this->csrf,
                new Psr17Factory(),
            );
            self::fail('A resource on the reserved search route should be refused.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('search', $exception->getMessage());
        }
        $this->expectException(InvalidArgumentException::class);
        $fixture->kernel(null, [new NavigationGroup('Operação', [new NavigationItem('missing', 'Ausente', '/admin/missing', resourceId: 'missing')])]);
    }

    /** D12: a grid action never runs on a record other than the one selected, even with a broken repository. */
    public function testGridActionRefusesRepositoryAnsweringAnotherRecord(): void
    {
        $fixture = new P2Fixture();
        $fixture->rows['alpha']['r2'] = ['code' => 'C-002', 'name' => 'Alpha Two'];
        $kernel = $fixture->kernel();
        $fixture->findAnswersWith = 'r2';
        $response = $fixture->handle($kernel, 'POST', '/admin/items', [
            'csrf_token' => $fixture->csrf->issueToken(), 'gtg_items_action' => 'rename', 'gtg_items_record_id' => 'r1',
        ]);
        self::assertSame(404, $response->getStatusCode());
        self::assertSame('Alpha Two', $fixture->rows['alpha']['r2']['name']);
        self::assertSame('Alpha One', $fixture->rows['alpha']['r1']['name']);
    }

    /** D13: keyboard users can skip the repeated navigation straight to the page content. */
    public function testLayoutOffersSkipLinkToMainContent(): void
    {
        $html = (string) $this->demo('owner-a')->handle($this->request('GET', '/admin/records'))->getBody();
        $skip = strpos($html, '<a href="#main-content" class="gt-admin-skip-link">Ir para o conteúdo</a>');
        self::assertIsInt($skip);
        self::assertLessThan(strpos($html, 'gt-admin-sidebar'), $skip);
        self::assertStringContainsString('<main id="main-content" class="gt-admin-content" tabindex="-1">', $html);
    }

    /** Tenant scoping of the dashboard, search and listing for the second synthetic tenant. */
    public function testDashboardSearchAndListingStayInsideTheTrustedTenant(): void
    {
        $fixture = new P2Fixture();
        $fixture->rows['alpha']['r2'] = ['code' => 'C-002', 'name' => 'Alpha Two'];
        $kernel = $fixture->kernel();
        $dashboard = (string) $fixture->handle($kernel, 'GET', '/admin')->getBody();
        self::assertStringContainsString('Itens de alpha', $dashboard);
        self::assertStringNotContainsString('beta', $dashboard);
        $search = (string) $fixture->handle($kernel, 'GET', '/admin/search', [], ['q' => 'One'])->getBody();
        self::assertStringContainsString('Alpha One', $search);
        self::assertStringNotContainsString('Beta One', $search);
        $list = (string) $fixture->handle($kernel, 'GET', '/admin/items', [], ['tenant' => 'beta', 'gtg_items_q' => 'Beta'])->getBody();
        self::assertStringNotContainsString('Beta One', $list);
        self::assertStringNotContainsString('/admin/items/b1', $list);
    }

    /** D6: with its CsrfProtector the native guard forgets dead tokens, so a busy session is never locked out. */
    public function testNativeGuardNeverLocksOutABusySessionAndStillRefusesReplay(): void
    {
        $this->withSession(function (): void {
            $csrf = new CsrfProtector(new \GouveaTech\Security\Csrf\NativeSessionCsrfTokenStore('p2_csrf'));
            $guard = new NativeSessionAdminPostReplayGuard(csrf: $csrf);
            $last = '';
            for ($index = 0; $index < NativeSessionAdminPostReplayGuard::MAX_TOKENS + 100; $index++) {
                $last = $csrf->issueToken();
                self::assertTrue($csrf->verify($last));
                self::assertTrue($guard->consume($last), 'Token ' . $index . ' was refused.');
            }
            self::assertFalse($guard->consume($last));
            $remembered = $_SESSION[NativeSessionAdminPostReplayGuard::DEFAULT_SESSION_KEY] ?? null;
            self::assertIsArray($remembered);
            self::assertLessThanOrEqual(128 + CsrfProtector::DEFAULT_MAX_TOKENS, count($remembered));

            $unbound = new NativeSessionAdminPostReplayGuard('p2_unbound');
            $accepted = 0;
            for ($index = 0; $index <= NativeSessionAdminPostReplayGuard::MAX_TOKENS; $index++) {
                $accepted += $unbound->consume(self::randomToken()) ? 1 : 0;
            }
            self::assertSame(NativeSessionAdminPostReplayGuard::MAX_TOKENS, $accepted);
        });
    }

    /** Two PHP processes sharing one locked native session accept the same token exactly once. */
    public function testConcurrentProcessesConsumeOneTokenExactlyOnce(): void
    {
        $savePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-admin-race-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($savePath, 0700));
        $sessionId = 'gtadminrace' . bin2hex(random_bytes(8));
        $token = self::randomToken();
        $barrier = sprintf('%.6F', microtime(true) + 1.0);
        $script = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'replay-race.php';
        $processes = [];
        try {
            for ($index = 0; $index < 2; $index++) {
                $process = proc_open(
                    [PHP_BINARY, $script, $savePath, $sessionId, $token, $barrier],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes,
                    null,
                    null,
                    ['bypass_shell' => true],
                );
                self::assertIsResource($process);
                $processes[] = [$process, $pipes];
            }
            $outcomes = [];
            foreach ($processes as [$process, $pipes]) {
                $outcomes[] = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                self::assertSame(0, proc_close($process));
            }
            sort($outcomes);
            self::assertSame(['accepted', 'refused'], $outcomes);
        } finally {
            foreach (glob($savePath . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($savePath);
        }
    }

    private function demo(string $actor): \GouveaTech\Admin\AdminKernel
    {
        $_SESSION['admin_demo_actor'] = $actor;

        return DemoKernelFactory::create($this->databasePath, $this->csrf, new MemoryAdminPostReplayGuard());
    }

    /** @param array<string, mixed> $body
     *  @param array<string, mixed> $query
     */
    private function request(string $method, string $path, array $body = [], array $query = []): \Psr\Http\Message\ServerRequestInterface
    {
        return (new Psr17Factory())->createServerRequest($method, 'http://127.0.0.1' . $path)->withParsedBody($body)->withQueryParams($query);
    }

    private function withSession(callable $test): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            self::fail('The guard regression requires a fresh PHP session.');
        }
        $original = session_save_path();
        self::assertIsString($original);
        session_save_path(sys_get_temp_dir());
        session_id('gtadminp2' . bin2hex(random_bytes(8)));
        self::assertTrue(session_start());
        $_SESSION = [];
        try {
            $test();
        } finally {
            session_destroy();
            session_id('');
            session_save_path($original);
        }
    }

    private static function randomToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
