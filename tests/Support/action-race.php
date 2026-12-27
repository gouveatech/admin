<?php

declare(strict_types=1);

// Child process for the GT-FRAMEWORK-088B double-submission probes. "issue" prints a CSRF token stored in the shared
// native session; "submit" waits for the barrier and posts one custom action through a complete AdminKernel. Every
// handler execution appends one line to the ledger, so the parent counts real executions across processes.

use GouveaTech\Admin\AdminAuthorization;
use GouveaTech\Admin\AdminKernel;
use GouveaTech\Admin\AdminPanelDefinition;
use GouveaTech\Admin\AdminRecord;
use GouveaTech\Admin\AdminRequestContext;
use GouveaTech\Admin\ResourceActionDefinition;
use GouveaTech\Admin\ResourceDefinition;
use GouveaTech\Admin\ResourceRegistry;
use GouveaTech\Admin\Tests\Support\P2Fixture;
use GouveaTech\Authorization\Authorization\AuthorizationManager;
use GouveaTech\Authorization\Authorization\AuthorizationTenantMode;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Security\Csrf\CsrfProtector;
use GouveaTech\Security\Csrf\NativeSessionCsrfTokenStore;
use GouveaTech\Ui\Theme\ThemeMode;
use Nyholm\Psr7\Factory\Psr17Factory;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$arguments = $_SERVER['argv'] ?? [];
$arguments = is_array($arguments) ? array_values($arguments) : [];
[, $mode, $savePath, $sessionId, $token, $barrier, $ledger, $outcome] = $arguments + array_fill(0, 8, '');
if (!is_string($mode) || !is_string($savePath) || !is_string($sessionId) || !is_string($token)
    || !is_numeric($barrier) || !is_string($ledger) || !is_string($outcome)
) {
    fwrite(STDERR, "usage: action-race.php <issue|submit> <save-path> <session-id> <token> <barrier> <ledger> <outcome>\n");
    exit(2);
}
ini_set('session.use_cookies', '0');
ini_set('session.use_strict_mode', '0');
session_save_path($savePath);
session_id($sessionId);
$wait = (float) $barrier - microtime(true);
if ($wait > 0) {
    usleep((int) ($wait * 1_000_000));
}
if (!session_start()) {
    exit(3);
}
$csrf = new CsrfProtector(new NativeSessionCsrfTokenStore('action_race_csrf'));
if ($mode === 'issue') {
    fwrite(STDOUT, $csrf->issueToken());
    exit(0);
}

$fixture = new P2Fixture();
$base = $fixture->resource();
$action = new ResourceActionDefinition(
    'charge',
    'Cobrar',
    new PermissionName('items.update'),
    static function (AdminRequestContext $context, AdminRecord|array $records) use ($ledger, $outcome): bool {
        file_put_contents($ledger, "executed\n", FILE_APPEND | LOCK_EX);
        usleep(200_000);
        if ($outcome === 'throw') {
            throw new InvalidArgumentException('Synthetic failure after a partial effect.');
        }

        return $outcome === 'true';
    },
);
$kernel = new AdminKernel(
    new AdminPanelDefinition('Race', 'Race', '/admin', ThemeMode::Light, [], new PermissionName('admin.dashboard')),
    new ResourceRegistry([new ResourceDefinition(
        $base->id,
        $base->singular,
        $base->plural,
        $base->route,
        $base->fields,
        $base->detailFields,
        $base->grid,
        $base->createForm,
        $base->editForm,
        $base->permissions,
        $fixture,
        $base->scope,
        [$action],
    )]),
    $fixture,
    new AdminAuthorization(new AuthorizationManager($fixture, $fixture, AuthorizationTenantMode::STRICT_MULTITENANT, $fixture), $fixture),
    $csrf,
    new Psr17Factory(),
);
$response = $kernel->handle($fixture->request('POST', '/admin/items', [
    'csrf_token' => $token,
    'gtg_items_action' => 'charge',
    'gtg_items_record_id' => 'r1',
]));
session_write_close();
fwrite(STDOUT, (string) $response->getStatusCode());
