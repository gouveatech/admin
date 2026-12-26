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

final class AdminI18nRegressionTest extends TestCase
{
    private string $databasePath;
    private CsrfProtector $csrf;
    private MemoryAdminPostReplayGuard $replayGuard;

    protected function setUp(): void
    {
        $databasePath = tempnam(sys_get_temp_dir(), 'gt-admin-i18n-');
        self::assertNotFalse($databasePath);
        $this->databasePath = $databasePath;
        $_SESSION = [];
        $this->csrf = new CsrfProtector(new MemoryCsrfTokenStore());
        $this->replayGuard = new MemoryAdminPostReplayGuard();
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        if (is_file($this->databasePath)) {
            unlink($this->databasePath);
        }
    }

    public function testDefaultAndExplicitLocalesSurviveAdminGridReconstructionAndIgnoreRequestLocale(): void
    {
        $_SESSION['admin_demo_actor'] = 'owner-a';
        $kernel = $this->kernel();

        $legacy = (string) $kernel->handle($this->request('GET', '/admin/records'))->getBody();
        $english = (string) $kernel->handle($this->request('GET', '/admin/records-en'))->getBody();
        $portuguese = (string) $kernel->handle($this->request('GET', '/admin/records-pt'))->getBody();
        $tamperedDefault = (string) $kernel->handle($this->request('GET', '/admin/records', [], ['locale' => 'pt-BR']))->getBody();
        $tamperedPortuguese = (string) $kernel->handle($this->request('GET', '/admin/records-pt', [], ['locale' => 'en-US']))->getBody();

        self::assertStringContainsString('aria-label="Search Registros"', $legacy);
        self::assertStringContainsString('aria-label="Search Records in English"', $english);
        self::assertStringContainsString('aria-label="Buscar Registros em português"', $portuguese);
        self::assertStringContainsString('3 registros; página 1 de 1.', $portuguese);
        self::assertStringNotContainsString('Search Registros em português', $portuguese);
        self::assertStringContainsString('aria-label="Search Registros"', $tamperedDefault);
        self::assertStringContainsString('aria-label="Buscar Registros em português"', $tamperedPortuguese);

        $repeatedPortuguese = (string) $kernel->handle($this->request('GET', '/admin/records-pt'))->getBody();
        self::assertStringContainsString('Buscar Registros em português', $repeatedPortuguese);
        self::assertStringNotContainsString('Search Registros em português', $repeatedPortuguese);
    }

    public function testSearchFilterAndPaginationKeepTheDefinitionLocale(): void
    {
        $_SESSION['admin_demo_actor'] = 'owner-a';
        $kernel = $this->kernel();
        $prefix = 'gtg_records-pt_';

        $search = (string) $kernel->handle($this->request('GET', '/admin/records-pt', [], [
            'locale' => 'en-US',
            $prefix . 'q' => 'Boreal',
        ]))->getBody();
        self::assertStringContainsString('Buscar Registros em português', $search);
        self::assertStringContainsString('Boreal Cerâmica', $search);
        self::assertStringNotContainsString('Ametista Dental', $search);

        $filtered = (string) $kernel->handle($this->request('GET', '/admin/records-pt', [], [
            $prefix . 'f_status' => 'closed',
        ]))->getBody();
        self::assertStringContainsString('Buscar Registros em português', $filtered);
        self::assertStringContainsString('&lt;script&gt;alert', $filtered);
        self::assertStringNotContainsString('Ametista Dental', $filtered);

        $page = (string) $kernel->handle($this->request('GET', '/admin/records-pt', [], [
            $prefix . 'per_page' => '1',
            $prefix . 'page' => '2',
        ]))->getBody();
        self::assertStringContainsString('3 registros; página 2 de 3.', $page);
        self::assertStringContainsString('aria-label="Página anterior"', $page);
        self::assertStringContainsString('Buscar Registros em português', $page);
    }

    public function testDefaultBulkAndCustomActionConfirmationsUseTheGridLocale(): void
    {
        $_SESSION['admin_demo_actor'] = 'owner-a';
        $kernel = $this->kernel();
        $english = (string) $kernel->handle($this->request('GET', '/admin/records-en'))->getBody();
        $portuguese = (string) $kernel->handle($this->request('GET', '/admin/records-pt'))->getBody();

        self::assertStringContainsString('Confirm this action', $english);
        self::assertStringContainsString('Confirmar esta ação', $portuguese);
        self::assertGreaterThanOrEqual(2, substr_count($portuguese, 'Confirmar esta ação'));
        self::assertStringContainsString('Confirm this action', $portuguese, 'An explicit legacy-English string remains consumer content.');
        self::assertStringContainsString('Confirmar somente este registro', $portuguese);
        self::assertStringContainsString('Ação em lote', $portuguese);
        self::assertStringContainsString('Aplicar aos registros selecionados', $portuguese);
    }

    public function testLocaleDoesNotChangeAuthorizationTenantIsolationOrActionOutcomes(): void
    {
        $_SESSION['admin_demo_actor'] = 'viewer-b';
        $kernel = $this->kernel();
        $english = $kernel->handle($this->request('GET', '/admin/records-en'));
        $portuguese = $kernel->handle($this->request('GET', '/admin/records-pt'));
        $englishHtml = (string) $english->getBody();
        $portugueseHtml = (string) $portuguese->getBody();

        self::assertSame(200, $english->getStatusCode());
        self::assertSame(200, $portuguese->getStatusCode());
        self::assertStringContainsString('Calcedônia Técnica', $englishHtml);
        self::assertStringContainsString('Calcedônia Técnica', $portugueseHtml);
        self::assertStringNotContainsString('Ametista Dental', $englishHtml);
        self::assertStringNotContainsString('Ametista Dental', $portugueseHtml);
        self::assertStringNotContainsString('value="archive"', $englishHtml);
        self::assertStringNotContainsString('value="archive"', $portugueseHtml);

        $englishToken = $this->csrf->issueToken();
        $englishDenied = $kernel->handle($this->request('POST', '/admin/records-en', [
            'csrf_token' => $englishToken,
            'gtg_records-en_action' => 'archive',
            'gtg_records-en_record_id' => 'record-a-1',
            'gtg_records-en_confirmed' => '1',
        ]));
        $portugueseToken = $this->csrf->issueToken();
        $portugueseDenied = $kernel->handle($this->request('POST', '/admin/records-pt', [
            'csrf_token' => $portugueseToken,
            'gtg_records-pt_action' => 'archive',
            'gtg_records-pt_record_id' => 'record-a-1',
            'gtg_records-pt_confirmed' => '1',
            'locale' => 'en-US',
        ]));
        self::assertSame($englishDenied->getStatusCode(), $portugueseDenied->getStatusCode());

        $_SESSION['admin_demo_actor'] = 'owner-a';
        $ownerKernel = $this->kernel();
        $ownerHtml = (string) $ownerKernel->handle($this->request('GET', '/admin/records'))->getBody();
        self::assertStringContainsString('Ametista Dental', $ownerHtml);
        self::assertStringContainsString('Aberto', $ownerHtml, 'The denied cross-tenant action must not mutate tenant alpha.');

        $ownerPost = $ownerKernel->handle($this->request('POST', '/admin/records-pt', [
            'csrf_token' => $this->csrf->issueToken(),
            'gtg_records-pt_action' => 'archive',
            'gtg_records-pt_record_id' => 'record-a-1',
            'gtg_records-pt_confirmed' => '1',
            'locale' => 'en-US',
        ], ['locale' => 'en-US']));
        self::assertSame(303, $ownerPost->getStatusCode());
        self::assertSame('closed', $this->statusOf('record-a-1'));
        $postTamperedLocale = (string) $ownerKernel->handle($this->request('GET', '/admin/records-pt', [], ['locale' => 'en-US']))->getBody();
        self::assertStringContainsString('Buscar Registros em português', $postTamperedLocale);
    }

    public function testConfirmedIndividualAndBulkActionsMutateOnlyAfterValidConfirmation(): void
    {
        $_SESSION['admin_demo_actor'] = 'owner-a';
        $kernel = $this->kernel();

        self::assertSame('open', $this->statusOf('record-a-1'));
        $unconfirmed = $kernel->handle($this->request('POST', '/admin/records-pt', [
            'csrf_token' => $this->csrf->issueToken(),
            'gtg_records-pt_action' => 'archive',
            'gtg_records-pt_record_id' => 'record-a-1',
        ]));
        self::assertSame(400, $unconfirmed->getStatusCode());
        self::assertSame('open', $this->statusOf('record-a-1'));

        $confirmed = $kernel->handle($this->request('POST', '/admin/records-pt', [
            'csrf_token' => $this->csrf->issueToken(),
            'gtg_records-pt_action' => 'archive',
            'gtg_records-pt_record_id' => 'record-a-1',
            'gtg_records-pt_confirmed' => '1',
        ]));
        self::assertSame(303, $confirmed->getStatusCode());
        self::assertSame('closed', $this->statusOf('record-a-1'));

        $grid = (string) $kernel->handle($this->request('GET', '/admin/records-pt', [], [
            'gtg_records-pt_per_page' => '5',
        ]))->getBody();
        self::assertSame(1, preg_match('/name="gtg_records-pt_selected_id_(\d+)" value="record-a-2"/', $grid, $match));
        $matchedIndex = $match[1] ?? null;
        self::assertIsString($matchedIndex);
        $index = $matchedIndex;
        self::assertSame('open', $this->statusOf('record-a-2'));

        $bulkUnconfirmed = $kernel->handle($this->request('POST', '/admin/records-pt', [
            'csrf_token' => $this->csrf->issueToken(),
            'gtg_records-pt_action' => 'archive-bulk',
            'gtg_records-pt_select_' . $index => '1',
            'gtg_records-pt_selected_id_' . $index => 'record-a-2',
            'gtg_records-pt_per_page' => '5',
        ]));
        self::assertSame(400, $bulkUnconfirmed->getStatusCode());
        self::assertSame('open', $this->statusOf('record-a-2'));

        $bulkConfirmed = $kernel->handle($this->request('POST', '/admin/records-pt', [
            'csrf_token' => $this->csrf->issueToken(),
            'gtg_records-pt_action' => 'archive-bulk',
            'gtg_records-pt_select_' . $index => '1',
            'gtg_records-pt_selected_id_' . $index => 'record-a-2',
            'gtg_records-pt_confirmed' => '1',
            'gtg_records-pt_per_page' => '5',
        ]));
        self::assertSame(303, $bulkConfirmed->getStatusCode());
        self::assertSame('closed', $this->statusOf('record-a-2'));
    }

    private function kernel(): \GouveaTech\Admin\AdminKernel
    {
        return DemoKernelFactory::create($this->databasePath, $this->csrf, $this->replayGuard);
    }

    private function statusOf(string $id): string
    {
        $pdo = new \PDO('sqlite:' . $this->databasePath);
        $statement = $pdo->prepare('SELECT status FROM demo_records WHERE tenant_id = :tenant AND id = :id');
        $statement->execute([':tenant' => 'tenant-a', ':id' => $id]);
        $status = $statement->fetchColumn();

        self::assertIsString($status);

        return $status;
    }

    /** @param array<string, mixed> $body
     *  @param array<string, mixed> $query
     */
    private function request(string $method, string $path, array $body = [], array $query = []): ServerRequestInterface
    {
        return (new Psr17Factory())
            ->createServerRequest($method, 'http://127.0.0.1' . $path)
            ->withParsedBody($body)
            ->withQueryParams($query);
    }
}
