# Resource declarativo

`ResourceDefinition` recebe identificador, labels, rota, campos, detalhes, `GridDefinition`, forms POST, mapa de permissões, repositório, escopo e ações. O grid e os forms vêm das bibliotecas públicas; Admin não inventa schema.

Exemplo executável completo: `examples/support/DemoKernelFactory.php`. O trecho abaixo mostra a forma da declaração:

```php
$grid = (new GridBuilder('records', 'Registros'))
    ->column('name', 'Nome', 'name', sortable: true)
    ->column('status', 'Status', 'status')
    ->searchable('name')
    ->build();

$fields = [
    Field::text('name')->label('Nome')->required()->maxLength(120),
    Field::text('status')->label('Status')->required()->rules('in:open,closed'),
];
$create = Form::post('records-create')->title('Novo registro')->add(...$fields)->submit('save', 'Criar')->build();
$edit = Form::post('records-edit')->title('Editar registro')->add(...$fields)->submit('save', 'Salvar')->build();

$resource = new ResourceDefinition(
    'records', 'Registro', 'Registros', '/records', ['name', 'status'], ['name', 'status'],
    $grid, $create, $edit,
    [
        'index' => new PermissionName('records.index'),
        'view' => new PermissionName('records.view'),
        'create' => new PermissionName('records.create'),
        'update' => new PermissionName('records.update'),
        'delete' => new PermissionName('records.delete'),
    ],
    $repository,
    AuthorizationResourceScope::TENANT_SCOPED,
);
```

Configure permissões reais da aplicação; os nomes acima são apenas exemplos e não formam um catálogo obrigatório. `ResourceRepositoryInterface` recebe contexto confiável em cada operação. Os métodos de leitura e mutação precisam aplicar tenant e identidade em suas próprias queries.

Campos de form, coluna, busca, filtro e detalhes precisam existir em `fields`. Admin recusa rotas conflitantes, campos não declarados, forms que não fazem POST, permissões sem tipo e ações duplicadas. Consulte `src/ResourceDefinition.php` e `src/ResourceRepositoryInterface.php` como contratos P1.
