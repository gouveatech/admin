<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Tests\Unit;

use GouveaTech\Admin\AdminPanelDefinition;
use GouveaTech\Admin\AdminRecord;
use GouveaTech\Admin\NavigationGroup;
use GouveaTech\Admin\ResourcePage;
use GouveaTech\Admin\ResourceDefinition;
use GouveaTech\Admin\ResourceRepositoryInterface;
use GouveaTech\Admin\ResourceRegistry;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\FormBuilder\Definition\Form;
use GouveaTech\FormBuilder\Field;
use GouveaTech\Ui\Theme\ThemeMode;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DefinitionValidationTest extends TestCase
{
    public function testNavigationGroupRejectsUntypedItems(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new NavigationGroup('Operations', [new \stdClass()]);
    }

    public function testPanelRejectsUntypedNavigationGroups(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AdminPanelDefinition(
            'Administration',
            'Example',
            '/admin',
            ThemeMode::Auto,
            [new \stdClass()],
            new PermissionName('admin.dashboard'),
        );
    }

    public function testRecordRejectsNonStringFieldKeys(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AdminRecord('record-1', null, [1 => 'unexpected']);
    }

    public function testPageRejectsUntypedRecords(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ResourcePage([new \stdClass()], 1, 1, 10);
    }

    public function testRegistryRejectsUntypedResources(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ResourceRegistry([new \stdClass()]);
    }

    public function testResourceRejectsFormsThatExplicitlyDisableCsrf(): void
    {
        $grid = (new GridBuilder('records', 'Records'))
            ->column('name', 'Name', 'name')
            ->build();
        $protected = Form::post('records-protected')->add(Field::text('name'))->submit('save', 'Save')->build();
        $unprotected = Form::post('records-unprotected')
            ->withoutCsrf('This form has no cookie-authenticated endpoint.')
            ->add(Field::text('name'))
            ->submit('save', 'Save')
            ->build();

        $this->expectException(InvalidArgumentException::class);
        new ResourceDefinition(
            'records',
            'Record',
            'Records',
            '/records',
            ['name'],
            ['name'],
            $grid,
            $unprotected,
            $protected,
            ['index' => new PermissionName('records.index')],
            $this->createMock(ResourceRepositoryInterface::class),
        );
    }
}
