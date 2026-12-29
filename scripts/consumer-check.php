<?php

declare(strict_types=1);

// Clean-consumer proof: a disposable application installs this working tree (tracked and non-ignored files only)
// with the public stable dependencies and no development packages, then handles real Admin requests with both the
// default and the authoritative class map. Console and Generators must stay absent. Nothing here is published.

$root = dirname(__DIR__);
$work = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-admin-consumer-' . bin2hex(random_bytes(6));
$package = $work . DIRECTORY_SEPARATOR . 'package';
$app = $work . DIRECTORY_SEPARATOR . 'app';
$failure = null;

try {
    foreach ([$package, $app] as $directory) {
        if (!mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Could not create ' . $directory);
        }
    }
    $files = run(['git', 'ls-files', '-z', '--cached', '--others', '--exclude-standard'], $root);
    foreach (array_filter(explode("\0", $files), static fn (string $file): bool => $file !== '') as $file) {
        $source = $root . DIRECTORY_SEPARATOR . $file;
        if (!is_file($source)) {
            continue;
        }
        $target = $package . DIRECTORY_SEPARATOR . $file;
        if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0700, true) && !is_dir(dirname($target))) {
            throw new RuntimeException('Could not create ' . dirname($target));
        }
        if (!copy($source, $target)) {
            throw new RuntimeException('Could not copy ' . $file);
        }
    }
    $manifest = [
        'name' => 'gouveatech-local/admin-consumer-check',
        'type' => 'project',
        'require' => [
            'php' => '>=8.1 <8.6',
            'gouveatech/admin' => 'dev-consumer-check',
            'nyholm/psr7' => '^1.8',
        ],
        'repositories' => [[
            'type' => 'path',
            'url' => str_replace('\\', '/', $package),
            'options' => ['symlink' => false, 'versions' => ['gouveatech/admin' => 'dev-consumer-check']],
        ]],
        'minimum-stability' => 'stable',
        'config' => ['allow-plugins' => (object) [], 'sort-packages' => true],
    ];
    file_put_contents($app . DIRECTORY_SEPARATOR . 'composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    file_put_contents($app . DIRECTORY_SEPARATOR . 'consumer.php', consumerScript());

    composer(['update', '--no-dev', '--no-interaction', '--no-progress', '--prefer-dist'], $app);
    $lock = json_decode((string) file_get_contents($app . DIRECTORY_SEPARATOR . 'composer.lock'), true);
    $installed = [];
    $lockedPackages = [];
    foreach (is_array($lock) && is_array($lock['packages'] ?? null) ? $lock['packages'] : [] as $entry) {
        if (is_array($entry) && is_string($entry['name'] ?? null) && is_string($entry['version'] ?? null)) {
            $installed[$entry['name']] = $entry['version'];
            $lockedPackages[$entry['name']] = $entry;
        }
    }
    foreach ($installed as $name => $version) {
        if ($name !== 'gouveatech/admin' && (str_starts_with($version, 'dev-') || str_contains($version, '-dev'))) {
            throw new RuntimeException('A dependency was not a stable release: ' . $name . ' ' . $version);
        }
    }
    foreach (['gouveatech/console', 'gouveatech/generators', 'phpunit/phpunit', 'phpstan/phpstan'] as $forbidden) {
        if (isset($installed[$forbidden])) {
            throw new RuntimeException('The runtime consumer installed an optional or development package: ' . $forbidden);
        }
    }
    $dataGrid = $lockedPackages['gouveatech/datagrid'] ?? null;
    $publishedDataGridVersion = 'v0.2.1';
    $publishedDataGridReference = '27c14693933e12b0d1f150223bc4d9944199470d';
    if (($installed['gouveatech/datagrid'] ?? null) !== $publishedDataGridVersion
        || !is_array($dataGrid)
        || ($dataGrid['source']['reference'] ?? null) !== $publishedDataGridReference
        || ($dataGrid['dist']['reference'] ?? null) !== $publishedDataGridReference
    ) {
        throw new RuntimeException('The clean consumer did not resolve DataGrid ' . $publishedDataGridVersion
            . ' from the approved public source and dist reference.');
    }
    $default = run([PHP_BINARY, 'consumer.php'], $app);
    composer(['dump-autoload', '--classmap-authoritative', '--no-interaction'], $app);
    $authoritative = run([PHP_BINARY, 'consumer.php'], $app);
    fwrite(STDOUT, json_encode([
        'packages' => count($installed),
        'gouveatech' => array_filter($installed, static fn (string $name): bool => str_starts_with($name, 'gouveatech/'), ARRAY_FILTER_USE_KEY),
        'datagridReferences' => ['source' => $dataGrid['source']['reference'], 'dist' => $dataGrid['dist']['reference']],
        'defaultAutoload' => json_decode($default, true),
        'authoritativeAutoload' => json_decode($authoritative, true),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
} catch (Throwable $exception) {
    $failure = $exception->getMessage();
} finally {
    removeTree($work);
}

if ($failure !== null) {
    fwrite(STDERR, 'Clean consumer check failed: ' . $failure . "\n");
    exit(1);
}

/** @param list<string> $arguments */
function composer(array $arguments, string $directory): string
{
    $binary = getenv('COMPOSER_BINARY');
    if (is_string($binary) && $binary !== '') {
        return run([PHP_BINARY, $binary, ...$arguments], $directory);
    }
    $command = 'composer ' . implode(' ', array_map('escapeshellarg', $arguments));

    return run($command, $directory);
}

/** @param list<string>|string $command */
function run(array|string $command, string $directory): string
{
    $process = proc_open($command, [0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start ' . (is_array($command) ? implode(' ', $command) : $command));
    }
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0) {
        throw new RuntimeException((is_array($command) ? implode(' ', $command) : $command) . ' exited ' . $status . ': ' . substr(trim($stderr . "\n" . $stdout), -1500));
    }

    return $stdout;
}

function removeTree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        @unlink($path);
        return;
    }
    if (!is_dir($path)) {
        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            removeTree($path . DIRECTORY_SEPARATOR . $entry);
        }
    }
    @rmdir($path);
}

function consumerScript(): string
{
    return <<<'PHP'
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use GouveaTech\Admin\AdminAuthorization;
use GouveaTech\Admin\AdminContextResolverInterface;
use GouveaTech\Admin\AdminKernel;
use GouveaTech\Admin\AdminPanelDefinition;
use GouveaTech\Admin\AdminRecord;
use GouveaTech\Admin\AdminRequestContext;
use GouveaTech\Admin\ResourceActionDefinition;
use GouveaTech\Admin\ResourceDefinition;
use GouveaTech\Admin\ResourcePage;
use GouveaTech\Admin\ResourceRegistry;
use GouveaTech\Admin\ResourceRepositoryInterface;
use GouveaTech\Authorization\Authorization\AuthorizationManager;
use GouveaTech\Authorization\Authorization\AuthorizationTenantMode;
use GouveaTech\Authorization\Context\AuthorizationContext;
use GouveaTech\Authorization\Context\TenantReference;
use GouveaTech\Authorization\Contract\PermissionAssignmentProviderInterface;
use GouveaTech\Authorization\Contract\RoleAssignmentProviderInterface;
use GouveaTech\Authorization\Contract\TenantMembershipProviderInterface;
use GouveaTech\Authorization\Decision\AuthorizationVote;
use GouveaTech\Authorization\Identity\AuthorizationPrincipal;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Authorization\Role\RoleName;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\GridQuery;
use GouveaTech\FormBuilder\Definition\Form;
use GouveaTech\FormBuilder\Field;
use GouveaTech\FormBuilder\Submission\ValidatedData;
use GouveaTech\Security\Csrf\CsrfProtector;
use GouveaTech\Security\Csrf\NativeSessionCsrfTokenStore;
use GouveaTech\Ui\Theme\ThemeMode;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ServerRequestInterface;

final class ConsumerApp implements ResourceRepositoryInterface, AdminContextResolverInterface, PermissionAssignmentProviderInterface, RoleAssignmentProviderInterface, TenantMembershipProviderInterface
{
    /** @var array<string, string> synthetic record id => name, tenant alpha */
    public array $rows = ['c1' => 'Consumidor sintético'];
    /** @var array<string, string> synthetic record id => name, tenant beta (never visible to the alpha administrator) */
    public array $betaRows = ['b1' => 'Beta isolado'];
    /** @var array<string, string> record id => status */
    public array $status = ['c1' => 'open', 'b1' => 'open'];
    public bool $granted = true;
    public int $partialRuns = 0;
    public function page(ResourceDefinition $resource, AdminRequestContext $context, GridQuery $query): ResourcePage
    {
        $records = [];
        foreach ($this->rowsOf($context) as $id => $name) {
            $records[] = new AdminRecord($id, new TenantReference('text', $this->tenantOf($context)), ['name' => $name]);
        }
        return new ResourcePage($records, count($records), $query->state->page, $query->state->perPage);
    }
    public function find(ResourceDefinition $resource, AdminRequestContext $context, string $id): ?AdminRecord
    {
        $rows = $this->rowsOf($context);
        return isset($rows[$id]) ? new AdminRecord($id, new TenantReference('text', $this->tenantOf($context)), ['name' => $rows[$id]]) : null;
    }
    public function create(ResourceDefinition $resource, AdminRequestContext $context, ValidatedData $data): AdminRecord
    {
        $id = 'c' . (count($this->rows) + 1);
        $this->rows[$id] = (string) $data->string('name');
        $this->status[$id] = 'open';
        return new AdminRecord($id, new TenantReference('text', 'alpha'), ['name' => $this->rows[$id]]);
    }
    /** @return array<string, string> */
    private function rowsOf(AdminRequestContext $context): array
    {
        return $this->tenantOf($context) === 'alpha' ? $this->rows : $this->betaRows;
    }
    private function tenantOf(AdminRequestContext $context): string
    {
        return $context->authorization->tenant?->value ?? throw new LogicException('The consumer context has no tenant.');
    }
    public function update(ResourceDefinition $resource, AdminRequestContext $context, string $id, ValidatedData $data): ?AdminRecord
    {
        return null;
    }
    public function delete(ResourceDefinition $resource, AdminRequestContext $context, string $id): bool
    {
        return false;
    }
    public function resolve(ServerRequestInterface $request): ?AdminRequestContext
    {
        return new AdminRequestContext(new AuthorizationPrincipal('user', 'consumer', 'check', 'v1'), new AuthorizationContext(new TenantReference('text', 'alpha')), 'Consumidor');
    }
    public function directVotesFor(AuthorizationPrincipal $principal, PermissionName $permission, AuthorizationContext $context): iterable
    {
        return $this->granted ? [AuthorizationVote::GRANT] : [];
    }
    public function roleVotesFor(RoleName $role, AuthorizationPrincipal $principal, PermissionName $permission, AuthorizationContext $context): iterable
    {
        return [];
    }
    public function rolesFor(AuthorizationPrincipal $principal, AuthorizationContext $context): iterable
    {
        return [];
    }
    public function belongsTo(AuthorizationPrincipal $principal, TenantReference $tenant): bool
    {
        return $tenant->value === 'alpha';
    }
}

$fail = static function (string $message): never {
    fwrite(STDERR, $message . "\n");
    exit(1);
};
foreach (['GouveaTech\\Console\\CommandInterface', 'GouveaTech\\Generators\\Filesystem\\ProjectWriter'] as $optional) {
    if (interface_exists($optional) || class_exists($optional)) {
        $fail('Optional integration is present in the runtime consumer: ' . $optional);
    }
}
$sessions = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-admin-consumer-sessions-' . bin2hex(random_bytes(4));
mkdir($sessions, 0700);
ini_set('session.use_cookies', '0');
session_save_path($sessions);
session_id('consumer' . bin2hex(random_bytes(8)));
session_start();

$app = new ConsumerApp();
$permissions = [];
foreach (['index', 'view', 'create', 'update', 'delete'] as $operation) {
    $permissions[$operation] = new PermissionName('items.' . $operation);
}
$name = Field::text('name')->label('Nome')->required()->maxLength(60);
$makeResource = static function (string $id, string $singular, string $plural, string $route, ?string $locale) use ($permissions, $name, $app): ResourceDefinition {
    $grid = (new GridBuilder($id, $plural))->column('name', 'Nome', 'name')->searchable('name');
    if ($locale !== null) {
        $grid->locale($locale);
    }
    $handler = static function (AdminRequestContext $context, AdminRecord|array $records) use ($app): bool {
        foreach ($records instanceof AdminRecord ? [$records] : $records as $record) {
            if (!$record instanceof AdminRecord || $record->tenant->value !== 'alpha' || !isset($app->rows[$record->id])) {
                return false;
            }
            $app->status[$record->id] = 'archived';
        }
        return true;
    };
    $defaultAction = new ResourceActionDefinition('archive', 'Arquivar', new PermissionName('items.delete'), $handler, destructive: true);
    $customAction = new ResourceActionDefinition('archive-custom', 'Arquivar próprio', new PermissionName('items.delete'), $handler, destructive: true, confirmationLabel: 'Confirmar apenas este item');
    $refuseAction = new ResourceActionDefinition(
        'refuse',
        'Recusar',
        new PermissionName('items.update'),
        static fn (AdminRequestContext $context, AdminRecord|array $records): bool => false,
    );
    $partialAction = static fn (string $id, bool $throws): ResourceActionDefinition => new ResourceActionDefinition(
        $id,
        'Parcial',
        new PermissionName('items.update'),
        static function (AdminRequestContext $context, AdminRecord|array $records) use ($app, $throws): bool {
            ++$app->partialRuns;
            if ($throws) {
                throw new InvalidArgumentException('Synthetic private failure.');
            }
            return false;
        },
    );

    return new ResourceDefinition($id, $singular, $plural, $route, ['name'], ['name'], $grid->build(),
        Form::post($id . '-create')->add($name)->submit('save', 'Criar')->build(),
        Form::post($id . '-edit')->add($name)->submit('save', 'Salvar')->build(),
        $permissions, $app, actions: [$defaultAction, $customAction, $refuseAction, $partialAction('partial-false', false), $partialAction('partial-throw', true)]);
};
$resources = [
    $makeResource('items', 'Item', 'Itens', '/items', null),
    $makeResource('items-en', 'Item', 'Items English', '/items-en', 'en-US'),
    $makeResource('items-pt', 'Item', 'Itens em português', '/items-pt', 'pt-BR'),
];
$csrf = new CsrfProtector(new NativeSessionCsrfTokenStore('consumer_csrf'));
$kernel = new AdminKernel(
    new AdminPanelDefinition('Consumidor', 'Consumidor', '/admin', ThemeMode::Auto, [], new PermissionName('admin.dashboard')),
    new ResourceRegistry($resources),
    $app,
    new AdminAuthorization(new AuthorizationManager($app, $app, AuthorizationTenantMode::STRICT_MULTITENANT, $app), $app),
    $csrf,
    new Psr17Factory(),
);
$request = static fn (string $method, string $path, array $body = []): ServerRequestInterface => (new Psr17Factory())->createServerRequest($method, 'http://127.0.0.1' . $path)->withParsedBody($body);
$list = $kernel->handle($request('GET', '/admin/items'));
$english = $kernel->handle($request('GET', '/admin/items-en'));
$portuguese = $kernel->handle($request('GET', '/admin/items-pt'));
$form = (string) $kernel->handle($request('GET', '/admin/items/new'))->getBody();
preg_match('/name="_token" value="([A-Za-z0-9_-]{43})"/', $form, $token) === 1 || $fail('No form token.');
$body = ['_fb' => 'items-create', '_token' => $token[1], '_fb_submit' => 'save', 'name' => 'Criado no consumidor'];
$created = $kernel->handle($request('POST', '/admin/items/new', $body));
$replay = $kernel->handle($request('POST', '/admin/items/new', $body));
$detail = $kernel->handle($request('GET', $created->getHeaderLine('Location')));
$gridToken = static function (string $path) use ($kernel, $request, $fail): string {
    $html = (string) $kernel->handle($request('GET', $path))->getBody();
    preg_match('/name="csrf_token" value="([A-Za-z0-9_-]{20,})"/', $html, $match) === 1 || $fail('No grid token on ' . $path . '.');
    return $match[1];
};
$action = static function (string $grid, array $fields, ?string $token) use ($kernel, $request): int {
    $body = ['gtg_' . $grid . '_action' => 'archive', 'gtg_' . $grid . '_record_id' => 'c1', ...$fields];
    if ($token !== null) {
        $body['csrf_token'] = $token;
    }
    return $kernel->handle($request('POST', '/admin/' . $grid, $body))->getStatusCode();
};
$security = [];
foreach (['items', 'items-en', 'items-pt'] as $grid) {
    $confirmed = ['gtg_' . $grid . '_confirmed' => '1'];
    $security[$grid] = [
        'missingCsrf' => $action($grid, $confirmed, null),
        'invalidCsrf' => $action($grid, $confirmed, str_repeat('A', 43)),
        'unconfirmed' => $action($grid, [], $gridToken('/admin/' . $grid)),
        'crossTenant' => $kernel->handle($request('POST', '/admin/' . $grid, [
            'csrf_token' => $gridToken('/admin/' . $grid),
            'gtg_' . $grid . '_action' => 'archive',
            'gtg_' . $grid . '_record_id' => 'b1',
            ...$confirmed,
        ]))->getStatusCode(),
        'untouched' => $app->status === ['c1' => 'open', 'b1' => 'open', 'c2' => 'open'],
        'betaHidden' => !str_contains((string) $kernel->handle($request('GET', '/admin/' . $grid))->getBody(), 'Beta isolado'),
    ];
}
$beforeFalseAction = $app->status;
$falseAction = $kernel->handle($request('POST', '/admin/items', [
    'csrf_token' => $gridToken('/admin/items'),
    'gtg_items_action' => 'refuse',
    'gtg_items_record_id' => 'c1',
]));
$falseActionUnchanged = $app->status === $beforeFalseAction;
$actionFailures = [];
foreach (['items', 'items-en', 'items-pt'] as $grid) {
    foreach (['partial-false', 'partial-throw'] as $partial) {
        $app->partialRuns = 0;
        $body = ['csrf_token' => $gridToken('/admin/' . $grid), 'gtg_' . $grid . '_action' => $partial, 'gtg_' . $grid . '_record_id' => 'c1'];
        $first = $kernel->handle($request('POST', '/admin/' . $grid, $body));
        $again = $kernel->handle($request('POST', '/admin/' . $grid, $body));
        $honest = true;
        foreach ([$first, $again] as $answer) {
            $html = (string) $answer->getBody();
            $honest = $honest && str_contains($html, 'estado atual') && !str_contains(strtolower($html), 'tente novamente') && !str_contains($html, 'Synthetic private failure');
        }
        $actionFailures[$grid][$partial] = [$first->getStatusCode(), $again->getStatusCode(), $app->partialRuns, $honest];
    }
}
$confirmedArchive = $action('items-pt', ['gtg_items-pt_confirmed' => '1'], $gridToken('/admin/items-pt'));
$archivedOnlyAlpha = $app->status === ['c1' => 'archived', 'b1' => 'open', 'c2' => 'open'];
$app->granted = false;
$deniedList = $kernel->handle($request('GET', '/admin/items-pt'))->getStatusCode();
$deniedAction = $action('items-pt', ['gtg_items-pt_confirmed' => '1'], $csrf->issueToken());
$app->granted = true;
$result = [
    'list' => $list->getStatusCode(),
    'create' => $created->getStatusCode(),
    'replay' => $replay->getStatusCode(),
    'detail' => $detail->getStatusCode(),
    'legacyLocale' => str_contains((string) $list->getBody(), 'aria-label="Search Itens"'),
    'englishLocale' => str_contains((string) $english->getBody(), 'aria-label="Search Items English"'),
    'portugueseLocale' => str_contains((string) $portuguese->getBody(), 'aria-label="Buscar Itens em português"'),
    'localizedDefaultConfirmation' => str_contains((string) $portuguese->getBody(), 'Confirmar esta ação'),
    'explicitCustomConfirmation' => str_contains((string) $portuguese->getBody(), 'Confirmar apenas este item'),
    'records' => count($app->rows),
    'security' => $security,
    'falseAction' => $falseAction->getStatusCode(),
    'falseActionUnchanged' => $falseActionUnchanged,
    'actionFailures' => $actionFailures,
    'confirmedArchive' => $confirmedArchive,
    'archivedOnlyAlpha' => $archivedOnlyAlpha,
    'deniedList' => $deniedList,
    'deniedAction' => $deniedAction,
    'unchangedAfterDenial' => $app->status === ['c1' => 'archived', 'b1' => 'open', 'c2' => 'open'],
    'stylesheetBytes' => strlen(GouveaTech\Admin\AdminStylesheet::contents()),
];
session_destroy();
foreach (glob($sessions . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
    unlink($file);
}
rmdir($sessions);
if ($result['list'] !== 200 || !str_contains((string) $list->getBody(), 'Consumidor sintético') || $result['create'] !== 303
    || $result['replay'] !== 409 || $result['detail'] !== 200 || $result['records'] !== 2 || $result['stylesheetBytes'] < 1000
    || !$result['legacyLocale'] || !$result['englishLocale'] || !$result['portugueseLocale']
    || !$result['localizedDefaultConfirmation'] || !$result['explicitCustomConfirmation']
    || $result['falseAction'] !== 409 || !$result['falseActionUnchanged']
    || $result['actionFailures'] !== array_fill_keys(['items', 'items-en', 'items-pt'], ['partial-false' => [409, 400, 1, true], 'partial-throw' => [500, 400, 1, true]])
    || $result['confirmedArchive'] !== 303 || !$result['archivedOnlyAlpha']
    || $result['deniedList'] !== 403 || $result['deniedAction'] !== 403 || !$result['unchangedAfterDenial']
    || array_values(array_unique(array_map('json_encode', $result['security']))) !== [json_encode([
        'missingCsrf' => 400, 'invalidCsrf' => 400, 'unconfirmed' => 400, 'crossTenant' => 400, 'untouched' => true, 'betaHidden' => true,
    ])]
) {
    $fail('Unexpected consumer result: ' . json_encode($result));
}
echo json_encode($result);
PHP;
}
