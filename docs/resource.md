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

Os ids devolvidos pelo repositório seguem `AdminRecord::isValidId()`: até 128 bytes, sem caracteres de controle, `/` ou `\`, e diferentes de `.`, `..` e `new`. Qualquer outro caractere (espaço, `%`, `&`, aspas, acentos) funciona, porque o Admin codifica o id uma vez nos links e o decodifica uma vez na rota.

Campos de form, coluna, busca, filtro e detalhes precisam existir em `fields`. Admin recusa rotas conflitantes, campos não declarados, forms que não fazem POST, permissões sem tipo e ações duplicadas. Consulte `src/ResourceDefinition.php` e `src/ResourceRepositoryInterface.php` como contratos públicos.

## Listagem, formulários e concorrência

A grade recebe, além das colunas declaradas, a coluna reservada `gt-admin-record` com links para o detalhe, a edição e a confirmação de exclusão, filtrados pela permissão atual de cada operação. Não use ids de coluna iniciados por `gt-admin`.

Formulários são renderizados e validados com o locale `pt_BR` do painel. Na edição, os valores atuais do registro são passados ao Form Builder como dados iniciais: campos `readonly` e `disabled` continuam exibidos depois de um erro de validação e nunca são lidos da requisição.

O Admin não detecta edição concorrente (dois administradores salvando o mesmo registro). O CSRF de uso único impede a repetição do mesmo envio, não a gravação baseada em uma leitura antiga. Quando o domínio exigir, a aplicação acrescenta um campo de versão (por exemplo `Field::hidden('version')`) e o repositório recusa `update` cuja versão não corresponda, devolvendo `null` (o Admin responde 404 sem gravar) ou lançando exceção (o Admin responde 500 sem expor detalhes). `create`, `update` e `delete` devem ser atômicos no armazenamento da aplicação; o Admin não abre transação.

Os textos internos do DataGrid 0.1.0 ("Search", "Actions", "Rows per page", estados vazios) são fixos em inglês no pacote publicado e não podem ser traduzidos pelo Admin sem alterar o DataGrid.
