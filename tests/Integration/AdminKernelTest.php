<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Tests\Integration;

use GouveaTech\Admin\Demo\DemoKernelFactory;
use GouveaTech\Admin\Tests\Support\MemoryAdminPostReplayGuard;
use GouveaTech\Admin\Tests\Support\MemoryCsrfTokenStore;
use GouveaTech\Security\Csrf\CsrfProtector;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

final class AdminKernelTest extends TestCase
{
    private string $databasePath;
    private CsrfProtector $protector;
    private MemoryAdminPostReplayGuard $replayGuard;

    protected function setUp(): void
    {
        $this->databasePath = tempnam(sys_get_temp_dir(), 'gt-admin-test-');
        self::assertNotFalse($this->databasePath);
        $_SESSION = [];
        $this->protector = new CsrfProtector(new MemoryCsrfTokenStore());
        $this->replayGuard = new MemoryAdminPostReplayGuard();
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        if (is_file($this->databasePath)) {
            unlink($this->databasePath);
        }
    }

    public function testTenantScopedCrudSearchAndCustomActionUseRealFrameworkPackages(): void
    {
        $_SESSION['admin_demo_actor'] = 'owner-a';
        $kernel = DemoKernelFactory::create($this->databasePath, $this->csrf(), $this->replayGuard);
        $response = $kernel->handle($this->request('GET', '/admin/records'));
        self::assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        self::assertStringContainsString('Ametista Dental', $html);
        self::assertStringNotContainsString('<script>alert', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringContainsString('gt-datagrid__table', $html);
        self::assertStringContainsString('<script type="module" src="/assets/gouveatech/admin/admin-loading.mjs"></script>', $html);
        self::assertStringNotContainsString('Processando…', $html);

        $token = $this->protector->issueToken();
        $response = $kernel->handle($this->request('POST', '/admin/records', [
            'csrf_token' => $token,
            'gtg_records_action' => 'close',
            'gtg_records_record_id' => 'record-a-1',
        ]));
        self::assertSame(303, $response->getStatusCode());
        self::assertSame(400, $kernel->handle($this->request('POST', '/admin/records', [
            'csrf_token' => $token,
            'gtg_records_action' => 'close',
            'gtg_records_record_id' => 'record-a-1',
        ]))->getStatusCode());

        $newForm = (string) $kernel->handle($this->request('GET', '/admin/records/new'))->getBody();
        $formToken = $this->formToken($newForm);
        $created = $kernel->handle($this->request('POST', '/admin/records/new', [
            '_fb' => 'records-create',
            '_token' => $formToken,
            '_fb_submit' => 'save',
            'name' => 'Novo & sintético',
            'status' => 'open',
            'tenant_id' => 'tenant-b',
        ]));
        self::assertSame(303, $created->getStatusCode());
        $location = $created->getHeaderLine('Location');
        self::assertMatchesRegularExpression('#\A/admin/records/[a-f0-9]{16}\z#', $location);
        self::assertSame(200, $kernel->handle($this->request('GET', $location))->getStatusCode());
        $detail = (string) $kernel->handle($this->request('GET', $location))->getBody();
        self::assertStringContainsString('Novo &amp; sintético', $detail);
        self::assertStringNotContainsString('tenant-b', $detail);

        $_SESSION['admin_demo_actor'] = 'viewer-b';
        $viewer = DemoKernelFactory::create($this->databasePath, $this->csrf(), $this->replayGuard);
        $list = (string) $viewer->handle($this->request('GET', '/admin/records'))->getBody();
        self::assertStringContainsString('Calcedônia Técnica', $list);
        self::assertStringNotContainsString('Ametista Dental', $list);
        self::assertStringNotContainsString('Novo &amp; sintético', $list);

        $crossTenant = $viewer->handle($this->request('GET', '/admin/records/record-a-1'));
        self::assertSame(404, $crossTenant->getStatusCode());
        self::assertStringNotContainsString('Ametista Dental', (string) $crossTenant->getBody());
        $forbiddenEdit = $viewer->handle($this->request('POST', '/admin/records/record-a-1/edit', [
            'csrf_token' => $token,
            'name' => 'Adulterado',
            'status' => 'open',
            'save' => 'save',
        ]));
        self::assertSame(403, $forbiddenEdit->getStatusCode());

        $search = $viewer->handle($this->request('GET', '/admin/search', [], ['q' => 'Ametista']));
        self::assertSame(200, $search->getStatusCode());
        self::assertStringNotContainsString('Ametista Dental', (string) $search->getBody());
    }

    public function testInvalidOrMissingCsrfCannotCreateAndGetNeverDeletes(): void
    {
        $_SESSION['admin_demo_actor'] = 'owner-a';
        $kernel = DemoKernelFactory::create($this->databasePath, $this->csrf(), $this->replayGuard);
        $withoutToken = $kernel->handle($this->request('POST', '/admin/records/new', [
            '_fb' => 'records-create',
            'name' => 'Should not exist',
            'status' => 'open',
        ]));
        self::assertSame(400, $withoutToken->getStatusCode());
        self::assertSame(200, $kernel->handle($this->request('GET', '/admin/records/record-a-1'))->getStatusCode());

        $deletePage = $kernel->handle($this->request('GET', '/admin/records/record-a-1/delete'));
        self::assertSame(200, $deletePage->getStatusCode());
        self::assertSame(200, $kernel->handle($this->request('GET', '/admin/records/record-a-1'))->getStatusCode());
        $deleteHtml = (string) $deletePage->getBody();
        $token = $this->token($deleteHtml);
        $notConfirmed = $kernel->handle($this->request('POST', '/admin/records/record-a-1/delete', [
            'csrf_token' => $token,
        ]));
        self::assertSame(400, $notConfirmed->getStatusCode());
        self::assertSame(200, $kernel->handle($this->request('GET', '/admin/records/record-a-1'))->getStatusCode());

        $confirmed = $kernel->handle($this->request('POST', '/admin/records/record-a-1/delete', [
            'csrf_token' => $token,
            'confirmed' => '1',
        ]));
        self::assertSame(303, $confirmed->getStatusCode());
        self::assertSame(404, $kernel->handle($this->request('GET', '/admin/records/record-a-1'))->getStatusCode());
    }

    public function testDifferentPermissionSetsHideMenusAndDenyCustomActionAcrossTenants(): void
    {
        $_SESSION['admin_demo_actor'] = 'editor-a';
        $kernel = DemoKernelFactory::create($this->databasePath, $this->csrf(), $this->replayGuard);
        $html = (string) $kernel->handle($this->request('GET', '/admin/records'))->getBody();
        self::assertStringContainsString('Fechar', $html);
        self::assertStringNotContainsString('Excluir', $html);

        $_SESSION['admin_demo_actor'] = 'viewer-b';
        $viewer = DemoKernelFactory::create($this->databasePath, $this->csrf(), $this->replayGuard);
        $html = (string) $viewer->handle($this->request('GET', '/admin/records'))->getBody();
        $token = $this->protector->issueToken();
        $tampered = $viewer->handle($this->request('POST', '/admin/records', [
            'csrf_token' => $token,
            'gtg_records_action' => 'close',
            'gtg_records_record_id' => 'record-a-1',
        ]));
        self::assertSame(400, $tampered->getStatusCode());
        self::assertStringNotContainsString('Ametista Dental', (string) $tampered->getBody());
    }

    public function testPathTraversalAndUnsupportedMethodsFailSafely(): void
    {
        $_SESSION['admin_demo_actor'] = 'owner-a';
        $kernel = DemoKernelFactory::create($this->databasePath, $this->csrf(), $this->replayGuard);
        self::assertSame(400, $kernel->handle($this->request('GET', '/admin/records/%2e%2e'))->getStatusCode());
        $_SESSION['admin_demo_actor'] = 'owner-a';
        $kernel = DemoKernelFactory::create($this->databasePath, $this->csrf(), $this->replayGuard);
        $method = $kernel->handle($this->request('DELETE', '/admin/records/record-a-1'));
        self::assertSame(405, $method->getStatusCode());
        self::assertSame('GET', $method->getHeaderLine('Allow'));
        $_SESSION = [];
        $unauthenticated = DemoKernelFactory::create($this->databasePath, $this->csrf(), $this->replayGuard);
        self::assertSame(401, $unauthenticated->handle($this->request('GET', '/admin'))->getStatusCode());
    }

    public function testValidCreatePostCannotBeReplayed(): void
    {
        $_SESSION['admin_demo_actor'] = 'owner-a';
        $kernel = DemoKernelFactory::create($this->databasePath, $this->csrf(), $this->replayGuard);
        $form = (string) $kernel->handle($this->request('GET', '/admin/records/new'))->getBody();
        $body = [
            '_fb' => 'records-create',
            '_token' => $this->formToken($form),
            '_fb_submit' => 'save',
            'name' => 'Apenas uma vez',
            'status' => 'open',
        ];

        self::assertSame(303, $kernel->handle($this->request('POST', '/admin/records/new', $body))->getStatusCode());
        self::assertSame(409, $kernel->handle($this->request('POST', '/admin/records/new', $body))->getStatusCode());
        $list = (string) $kernel->handle($this->request('GET', '/admin/records'))->getBody();
        self::assertSame(1, substr_count($list, '>Apenas uma vez<'), 'The replayed POST must not create a second record.');
    }

    /** @param array<string, mixed> $body
     *  @param array<string, mixed> $query
     */
    private function request(string $method, string $path, array $body = [], array $query = []): ServerRequestInterface
    {
        return (new Psr17Factory())->createServerRequest($method, 'http://127.0.0.1' . $path)
            ->withParsedBody($body)
            ->withQueryParams($query);
    }

    private function token(string $html): string
    {
        if (preg_match('/name="csrf_token" value="([A-Za-z0-9_-]{43})"/', $html, $matches) !== 1) {
            throw new \RuntimeException('A CSRF token was not present in the rendered HTML.');
        }

        return $matches[1];
    }

    private function formToken(string $html): string
    {
        if (preg_match('/name="_token" value="([A-Za-z0-9_-]{43})"/', $html, $matches) !== 1) {
            throw new \RuntimeException('A form token was not present in the rendered HTML.');
        }

        return $matches[1];
    }

    private function csrf(): CsrfProtector
    {
        return $this->protector;
    }
}
