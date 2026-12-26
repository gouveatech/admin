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
    $publishedDataGridReference = 'a0c00ea7a14210ca157b71f8dff27c4309f7a483';
    if (($installed['gouveatech/datagrid'] ?? null) !== 'v0.1.1'
        || !is_array($dataGrid)
        || ($dataGrid['source']['reference'] ?? null) !== $publishedDataGridReference
        || ($dataGrid['dist']['reference'] ?? null) !== $publishedDataGridReference
    ) {
        throw new RuntimeException('The clean consumer did not resolve DataGrid 0.1.1 from the approved public source and dist reference.');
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
    /** @var array<string, array<string, string>> */
    public array $rows = ['c1' => ['name' => 'Consumidor sintético']];
    public function page(ResourceDefinition $resource, AdminRequestContext $context, GridQuery $query): ResourcePage
    {
        $records = [];
        foreach ($this->rows as $id => $values) {
            $records[] = new AdminRecord($id, new TenantReference('text', 'alpha'), $values);
        }
        return new ResourcePage($records, count($records), $query->state->page, $query->state->perPage);
    }
    public function find(ResourceDefinition $resource, AdminRequestContext $context, string $id): ?AdminRecord
    {
        return isset($this->rows[$id]) ? new AdminRecord($id, new TenantReference('text', 'alpha'), $this->rows[$id]) : null;
    }
    public function create(ResourceDefinition $resource, AdminRequestContext $context, ValidatedData $data): AdminRecord
    {
        $id = 'c' . (count($this->rows) + 1);
        $this->rows[$id] = ['name' => (string) $data->string('name')];
        return new AdminRecord($id, new TenantReference('text', 'alpha'), $this->rows[$id]);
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
        return [AuthorizationVote::GRANT];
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
    $handler = static function (AdminRequestContext $context, AdminRecord|array $records): bool {
        return true;
    };
    $defaultAction = new ResourceActionDefinition('archive', 'Arquivar', new PermissionName('items.delete'), $handler, destructive: true);
    $customAction = new ResourceActionDefinition('archive-custom', 'Arquivar próprio', new PermissionName('items.delete'), $handler, destructive: true, confirmationLabel: 'Confirmar apenas este item');

    return new ResourceDefinition($id, $singular, $plural, $route, ['name'], ['name'], $grid->build(),
        Form::post($id . '-create')->add($name)->submit('save', 'Criar')->build(),
        Form::post($id . '-edit')->add($name)->submit('save', 'Salvar')->build(),
        $permissions, $app, actions: [$defaultAction, $customAction]);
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
) {
    $fail('Unexpected consumer result: ' . json_encode($result));
}
echo json_encode($result);
PHP;
}
