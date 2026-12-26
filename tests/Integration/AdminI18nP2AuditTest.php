<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Tests\Integration;

use Fiber;
use GouveaTech\Admin\AdminAuthorization;
use GouveaTech\Admin\AdminGridFactory;
use GouveaTech\Admin\AdminRecord;
use GouveaTech\Admin\AdminRequestContext;
use GouveaTech\Admin\ResourceActionDefinition;
use GouveaTech\Admin\ResourceDefinition;
use GouveaTech\Admin\Tests\Support\P2Fixture;
use GouveaTech\Authorization\Authorization\AuthorizationManager;
use GouveaTech\Authorization\Authorization\AuthorizationTenantMode;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\DataGrid\Exception\InvalidDefinitionException;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\GridDefinition;
use GouveaTech\DataGrid\GridFilter;
use GouveaTech\FormBuilder\Definition\Form;
use GouveaTech\FormBuilder\Field;
use GouveaTech\Ui\Html\TrustedHtml;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;

/**
 * Independent P2 audit probes for the Admin/DataGrid 0.1.1 locale integration (GT-FRAMEWORK-088).
 *
 * These scenarios build their own resources and expectations instead of reusing the P1 demo, so the locale contract,
 * the confirmation contract and the security outcomes are each proved from a separate fixture.
 */
final class AdminI18nP2AuditTest extends TestCase
{
    private const LOCALES = ['omitted' => null, 'en-US' => 'en-US', 'pt-BR' => 'pt-BR'];

    protected function setUp(): void
    {
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testFactoryForwardsEveryGridDefinitionArgumentExceptTheColumnsAndActionsItExtends(): void
    {
        $fixture = new P2Fixture();
        $columns = (new GridBuilder('items', 'Itens auditados'))
            ->column('name', 'Nome', 'name', sortable: true)
            ->column('code', 'Código', 'code', sortable: true)
            ->build()->columns;
        $base = new GridDefinition(
            'items',
            'Itens auditados',
            $columns,
            [new GridFilter('code', 'Código', 'code', 'select', ['C-001' => 'Primeiro'])],
            [],
            ['name', 'code'],
            [['code', 'DESC']],
            [3, 7, 11],
            7,
            4321,
            42,
            'pt-BR',
        );
        $resource = $this->resource($fixture, $base);
        $grid = $this->factory($fixture)->create($resource, $this->context($fixture), '/admin/items')->definition;

        $constructor = (new ReflectionClass(GridDefinition::class))->getConstructor();
        self::assertNotNull($constructor);
        $checked = [];
        foreach ($constructor->getParameters() as $parameter) {
            $name = $parameter->getName();
            if ($name === 'columns' || $name === 'actions') {
                continue;
            }
            self::assertTrue($parameter->isPromoted(), 'GridDefinition::$' . $name . ' must stay readable to be forwarded.');
            self::assertSame($base->{$name}, $grid->{$name}, 'The Admin dropped GridDefinition::$' . $name . '.');
            $checked[] = $name;
        }
        self::assertContains('locale', $checked);
        self::assertSame('pt-BR', $grid->locale);
        self::assertSame($base->columns, array_slice($grid->columns, 0, count($base->columns)));
        self::assertSame(AdminGridFactory::RECORD_LINKS_COLUMN, $grid->columns[count($base->columns)]->id);
    }

    public function testOmittedExplicitNullLegacyAndCustomConfirmationsReachTheGridActionWithTheRightFlag(): void
    {
        $fixture = new P2Fixture();
        $grid = $this->factory($fixture)->create($this->resource($fixture, $this->grid('pt-BR')), $this->context($fixture), '/admin/items')->definition;
        $actions = [];
        foreach ($grid->actions as $action) {
            $actions[$action->id] = $action;
        }

        self::assertTrue($actions['rename']->usesDefaultConfirmationLabel);
        self::assertTrue($actions['purge']->usesDefaultConfirmationLabel);
        self::assertTrue($actions['purge-null']->usesDefaultConfirmationLabel);
        self::assertTrue($actions['purge-bulk']->usesDefaultConfirmationLabel);
        self::assertFalse($actions['purge-legacy']->usesDefaultConfirmationLabel);
        self::assertSame('Confirm this action', $actions['purge-legacy']->confirmationLabel);
        self::assertFalse($actions['purge-html']->usesDefaultConfirmationLabel);
        self::assertSame('Excluir <b>"definitivo"</b> & sem volta', $actions['purge-html']->confirmationLabel);
        self::assertTrue($actions['purge-bulk']->bulk);
        self::assertTrue($actions['purge-bulk']->destructive);
        self::assertFalse($actions['rename']->destructive);
    }

    public function testRenderedConfirmationsFollowTheGridLocaleOnlyWhereTheTextWasOmitted(): void
    {
        foreach (self::LOCALES as $name => $locale) {
            $fixture = new P2Fixture();
            $html = $this->get($fixture, $locale);
            $default = $locale === 'pt-BR' ? 'Confirmar esta ação' : 'Confirm this action';
            $other = $locale === 'pt-BR' ? 'Confirm this action' : 'Confirmar esta ação';

            // purge and purge-null on the single row plus the bulk form use the default; purge-legacy is explicit English.
            self::assertSame($locale === 'pt-BR' ? 3 : 4, substr_count($html, '>' . $default . '<'), $name);
            self::assertSame($locale === 'pt-BR' ? 1 : 0, substr_count($html, '>' . $other . '<'), $name);
            self::assertStringContainsString('>Excluir &lt;b&gt;&quot;definitivo&quot;&lt;/b&gt; &amp; sem volta<', $html, $name);
            self::assertStringNotContainsString('<b>"definitivo"</b>', $html, $name);
            // Only destructive actions carry a required confirmation: four on the row and one in the bulk form.
            self::assertSame(5, preg_match_all('/<input type="checkbox" id="[^"]+" name="gtg_items_confirmed" value="1" required>/', $html), $name);
            self::assertSame(0, preg_match_all('/id="gtg-confirm-items-rename-/', $html), $name);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function rejectedScenarios(): iterable
    {
        foreach ([
            'missing-csrf',
            'invalid-csrf',
            'replayed-csrf',
            'cross-tenant-id',
            'unknown-id',
            'unconfirmed-destructive',
            'forged-bulk-id',
            'unknown-action',
            'permission-denied',
            'get-method',
        ] as $scenario) {
            yield $scenario => [$scenario];
        }
    }

    #[DataProvider('rejectedScenarios')]
    public function testEveryRejectedRequestHasTheSameOutcomeAndLeavesBothTenantsUntouchedInEveryLocale(string $scenario): void
    {
        $outcomes = [];
        foreach (self::LOCALES as $name => $locale) {
            $fixture = new P2Fixture();
            $before = $fixture->rows;
            $outcomes[$name] = $this->attack($fixture, $locale, $scenario);
            self::assertSame($before, $fixture->rows, $scenario . ' mutated data in locale ' . $name . '.');
        }

        self::assertSame($outcomes['omitted'], $outcomes['en-US'], $scenario);
        self::assertSame($outcomes['omitted'], $outcomes['pt-BR'], $scenario);
        // GET renders the grid and never runs an action; a denied permission is 403; every other forgery is a 400.
        $expected = match ($scenario) {
            'get-method' => 200,
            'permission-denied' => 403,
            default => 400,
        };
        self::assertSame($expected, $outcomes['omitted'], $scenario);
    }

    public function testAcceptedActionsHaveTheSameOutcomeInEveryLocaleAndTouchOnlyTheSelectedTenantRecord(): void
    {
        $statuses = [];
        $names = [];
        foreach (self::LOCALES as $name => $locale) {
            $fixture = new P2Fixture();
            $fixture->rows['alpha']['r2'] = ['code' => 'C-002', 'name' => 'Alpha Two'];
            $kernel = $fixture->kernel(resource: $this->resource($fixture, $this->grid($locale)));

            $single = $fixture->handle($kernel, 'POST', '/admin/items', $this->body($fixture, 'purge', ['gtg_items_record_id' => 'r1', 'gtg_items_confirmed' => '1']));
            $rename = $fixture->handle($kernel, 'POST', '/admin/items', $this->body($fixture, 'rename', ['gtg_items_record_id' => 'r2']));
            $statuses[$name] = [$single->getStatusCode(), $rename->getStatusCode()];
            $names[$name] = array_map(
                static fn (array $tenantRows): array => array_map(static fn (array $row): string => $row['name'], $tenantRows),
                $fixture->rows,
            );
        }

        foreach (array_keys(self::LOCALES) as $name) {
            self::assertSame([303, 303], $statuses[$name], $name);
            self::assertSame(['alpha' => ['r1' => 'Removido', 'r2' => 'Renomeado'], 'beta' => ['b1' => 'Beta One']], $names[$name], $name);
        }
    }

    public function testInterleavedFibersRenderingDifferentLocalesNeverExchangeLabels(): void
    {
        $fibers = [];
        foreach (['pt-BR', 'en-US', 'pt-BR', 'en-US'] as $index => $locale) {
            $fixture = new P2Fixture();
            $fixture->rows['alpha']['r2'] = ['code' => 'C-002', 'name' => 'Alpha Two'];
            $kernel = $fixture->kernel(resource: $this->resource($fixture, $this->grid($locale, suspendWhileFormatting: true)));
            $fibers[$index] = [$locale, new Fiber(static function () use ($fixture, $kernel): string {
                return (string) $fixture->handle($kernel, 'GET', '/admin/items')->getBody();
            })];
        }
        foreach ($fibers as [, $fiber]) {
            $fiber->start();
        }
        $resumes = 0;
        $outputs = [];
        while (count($outputs) < count($fibers)) {
            foreach (array_reverse($fibers, true) as $index => [$locale, $fiber]) {
                if (!$fiber->isTerminated()) {
                    $fiber->resume();
                    ++$resumes;
                }
                if ($fiber->isTerminated() && !isset($outputs[$index])) {
                    $result = $fiber->getReturn();
                    self::assertIsString($result);
                    $outputs[$index] = [$locale, $result];
                }
            }
        }

        self::assertGreaterThanOrEqual(8, $resumes, 'The renders must really interleave.');
        foreach ($outputs as [$locale, $html]) {
            $portuguese = $locale === 'pt-BR';
            self::assertSame($portuguese, str_contains($html, 'aria-label="Buscar Itens auditados"'), $locale);
            self::assertSame(!$portuguese, str_contains($html, 'aria-label="Search Itens auditados"'), $locale);
            self::assertSame($portuguese, str_contains($html, '>Confirmar esta ação<'), $locale);
            self::assertStringContainsString('Alpha Two', $html);
        }
    }

    public function testResourceActionDefinitionKeepsItsPublicSurfaceAndAcceptsEveryLegacyCallingStyle(): void
    {
        $property = new ReflectionProperty(ResourceActionDefinition::class, 'confirmationLabel');
        self::assertTrue($property->isPublic());
        self::assertTrue($property->isReadOnly());
        $type = $property->getType();
        self::assertInstanceOf(ReflectionNamedType::class, $type);
        self::assertSame('string', $type->getName());
        self::assertFalse($type->allowsNull());

        $constructor = (new ReflectionClass(ResourceActionDefinition::class))->getConstructor();
        self::assertNotNull($constructor);
        $names = array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $constructor->getParameters());
        self::assertSame(['id', 'label', 'permission', 'handler', 'bulk', 'destructive', 'confirmationLabel'], $names);
        $confirmation = $constructor->getParameters()[6];
        self::assertTrue($confirmation->isDefaultValueAvailable());
        self::assertNull($confirmation->getDefaultValue());

        $handler = static fn (AdminRequestContext $context, AdminRecord|array $records): bool => true;
        $permission = new PermissionName('items.delete');
        $positional = new ResourceActionDefinition('a', 'A', $permission, $handler, false, true, 'Texto posicional');
        $positionalDefault = new ResourceActionDefinition('b', 'B', $permission, $handler, true, true);
        $namedNull = new ResourceActionDefinition(id: 'c', label: 'C', permission: $permission, handler: $handler, confirmationLabel: null);

        self::assertSame('Texto posicional', $positional->confirmationLabel);
        self::assertSame('Texto posicional', $positional->confirmationLabelOverride());
        self::assertFalse($positional->usesDefaultConfirmationLabel());
        self::assertNull($positionalDefault->confirmationLabelOverride());
        self::assertTrue($positionalDefault->usesDefaultConfirmationLabel());
        self::assertSame('Confirm this action', $positionalDefault->confirmationLabel);
        self::assertNull($namedNull->confirmationLabelOverride());
        self::assertSame('Confirm this action', $namedNull->confirmationLabel);
        self::assertTrue($positionalDefault->bulk);
        self::assertTrue($positionalDefault->destructive);
    }

    public function testConfirmationLengthIsCountedInBytesAndPaddedTextIsKeptLiterally(): void
    {
        $handler = static fn (AdminRequestContext $context, AdminRecord|array $records): bool => true;
        $permission = new PermissionName('items.delete');
        $exact = str_repeat('ã', 80);
        self::assertSame(160, strlen($exact));
        self::assertSame($exact, (new ResourceActionDefinition('a', 'A', $permission, $handler, confirmationLabel: $exact))->confirmationLabelOverride());
        $padded = '  Confirmar com espaço  ';
        self::assertSame($padded, (new ResourceActionDefinition('a', 'A', $permission, $handler, confirmationLabel: $padded))->confirmationLabelOverride());

        foreach (['ã' . $exact, '', ' ', "\t\n", str_repeat('x', 161)] as $invalid) {
            try {
                new ResourceActionDefinition('a', 'A', $permission, $handler, confirmationLabel: $invalid);
                self::fail('An invalid confirmation was accepted: ' . json_encode($invalid));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testAnUnsupportedLocaleIsRejectedBeforeItReachesTheAdmin(): void
    {
        foreach (['fr-FR', 'pt_BR', 'PT-BR', 'en', ''] as $locale) {
            try {
                (new GridBuilder('items', 'Itens'))->column('name', 'Nome', 'name')->locale($locale)->build();
                self::fail('DataGrid accepted the unsupported locale ' . json_encode($locale) . '.');
            } catch (InvalidDefinitionException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertStringContainsString('aria-label="Buscar Itens auditados"', $this->get(new P2Fixture(), 'pt-BR'));
    }

    private function attack(P2Fixture $fixture, ?string $locale, string $scenario): int
    {
        $kernel = $fixture->kernel(resource: $this->resource($fixture, $this->grid($locale)));
        $confirmed = ['gtg_items_record_id' => 'r1', 'gtg_items_confirmed' => '1'];

        switch ($scenario) {
            case 'missing-csrf':
                $body = ['gtg_items_action' => 'purge', ...$confirmed];
                break;
            case 'invalid-csrf':
                $body = ['csrf_token' => str_repeat('A', 43), 'gtg_items_action' => 'purge', ...$confirmed];
                break;
            case 'replayed-csrf':
                $body = $this->body($fixture, 'rename', ['gtg_items_record_id' => 'r1']);
                self::assertSame(303, $fixture->handle($kernel, 'POST', '/admin/items', $body)->getStatusCode());
                // Undo the legitimate first request so only the replay is measured.
                $fixture->rows['alpha']['r1']['name'] = 'Alpha One';
                break;
            case 'cross-tenant-id':
                $body = $this->body($fixture, 'purge', ['gtg_items_record_id' => 'b1', 'gtg_items_confirmed' => '1']);
                break;
            case 'unknown-id':
                $body = $this->body($fixture, 'purge', ['gtg_items_record_id' => 'zz', 'gtg_items_confirmed' => '1']);
                break;
            case 'unconfirmed-destructive':
                $body = $this->body($fixture, 'purge', ['gtg_items_record_id' => 'r1']);
                break;
            case 'forged-bulk-id':
                $body = $this->body($fixture, 'purge-bulk', ['gtg_items_select_0' => '1', 'gtg_items_selected_id_0' => 'b1', 'gtg_items_confirmed' => '1']);
                break;
            case 'unknown-action':
                $body = $this->body($fixture, 'drop-table', $confirmed);
                break;
            case 'permission-denied':
                $body = $this->body($fixture, 'purge', $confirmed);
                $fixture->permissionGranted = false;
                break;
            case 'get-method':
                return $fixture->handle($kernel, 'GET', '/admin/items', [], ['csrf_token' => $fixture->csrf->issueToken(), 'gtg_items_action' => 'purge', ...$confirmed])->getStatusCode();
            default:
                throw new \LogicException('Unknown scenario.');
        }

        return $fixture->handle($kernel, 'POST', '/admin/items', $body)->getStatusCode();
    }

    /** @param array<string, string> $extra
     *  @return array<string, string>
     */
    private function body(P2Fixture $fixture, string $action, array $extra): array
    {
        return ['csrf_token' => $fixture->csrf->issueToken(), 'gtg_items_action' => $action, ...$extra];
    }

    private function get(P2Fixture $fixture, ?string $locale): string
    {
        $kernel = $fixture->kernel(resource: $this->resource($fixture, $this->grid($locale)));

        return (string) $fixture->handle($kernel, 'GET', '/admin/items')->getBody();
    }

    private function grid(?string $locale, bool $suspendWhileFormatting = false): GridDefinition
    {
        $formatter = !$suspendWhileFormatting ? null : static function (mixed $value): TrustedHtml {
            if (Fiber::getCurrent() !== null) {
                Fiber::suspend();
            }

            return TrustedHtml::text(is_scalar($value) ? (string) $value : '');
        };
        $builder = (new GridBuilder('items', 'Itens auditados'))
            ->column('name', 'Nome', 'name', type: $formatter === null ? 'text' : 'custom', exportable: $formatter === null, formatter: $formatter)
            ->column('code', 'Código', 'code')
            ->searchable('name');
        if ($locale !== null) {
            $builder->locale($locale);
        }

        return $builder->build();
    }

    private function resource(P2Fixture $fixture, GridDefinition $grid): ResourceDefinition
    {
        $permission = new PermissionName('items.update');
        $mark = static function (string $value) use ($fixture): \Closure {
            return static function (AdminRequestContext $context, AdminRecord|array $records) use ($fixture, $value): bool {
                $tenant = $context->authorization->tenant?->value;
                if (!is_string($tenant)) {
                    return false;
                }
                foreach ($records instanceof AdminRecord ? [$records] : $records as $record) {
                    if (!$record instanceof AdminRecord || !isset($fixture->rows[$tenant][$record->id])) {
                        return false;
                    }
                    $fixture->rows[$tenant][$record->id]['name'] = $value;
                }

                return true;
            };
        };
        $remove = $mark('Removido');

        return new ResourceDefinition(
            'items',
            'Item',
            'Itens',
            '/items',
            ['code', 'name'],
            ['code', 'name'],
            $grid,
            Form::post('items-create')->add(Field::text('name')->label('Nome')->required()->maxLength(20))->submit('save', 'Criar')->build(),
            Form::post('items-edit')->add(Field::text('name')->label('Nome')->required()->maxLength(20))->submit('save', 'Salvar')->build(),
            [
                'index' => new PermissionName('items.index'),
                'view' => new PermissionName('items.view'),
                'create' => new PermissionName('items.create'),
                'update' => new PermissionName('items.update'),
                'delete' => new PermissionName('items.delete'),
            ],
            $fixture,
            actions: [
                new ResourceActionDefinition('rename', 'Renomear', $permission, $mark('Renomeado')),
                new ResourceActionDefinition('purge', 'Remover', $permission, $remove, destructive: true),
                new ResourceActionDefinition('purge-null', 'Remover (nulo)', $permission, $remove, destructive: true, confirmationLabel: null),
                new ResourceActionDefinition('purge-bulk', 'Remover selecionados', $permission, $remove, bulk: true, destructive: true),
                new ResourceActionDefinition('purge-legacy', 'Remover (texto legado)', $permission, $remove, destructive: true, confirmationLabel: 'Confirm this action'),
                new ResourceActionDefinition('purge-html', 'Remover (HTML)', $permission, $remove, destructive: true, confirmationLabel: 'Excluir <b>"definitivo"</b> & sem volta'),
            ],
        );
    }

    private function factory(P2Fixture $fixture): AdminGridFactory
    {
        return new AdminGridFactory(new AdminAuthorization(new AuthorizationManager($fixture, $fixture, AuthorizationTenantMode::STRICT_MULTITENANT, $fixture), $fixture));
    }

    private function context(P2Fixture $fixture): AdminRequestContext
    {
        $context = $fixture->resolve($fixture->request('GET', '/admin/items'));
        self::assertNotNull($context);

        return $context;
    }
}
