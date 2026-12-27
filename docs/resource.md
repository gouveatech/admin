# Resource declarativo

`ResourceDefinition` recebe identificador, labels, rota, campos, detalhes, `GridDefinition`, forms POST, mapa de permissões, repositório, escopo e ações. O grid e os forms vêm das bibliotecas públicas; Admin não inventa schema.

Exemplo executável completo: `examples/support/DemoKernelFactory.php`. O trecho abaixo mostra a forma da declaração:

```php
$grid = (new GridBuilder('records', 'Registros'))
    ->column('name', 'Nome', 'name', sortable: true)
    ->column('status', 'Status', 'status')
    ->searchable('name')
    ->locale('pt-BR')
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

Na versão Admin 0.1.0 publicada, os textos internos do DataGrid 0.1.0 ("Search", "Actions", "Rows per page" e estados vazios) continuam fixos em inglês. O suporte descrito a seguir pertence ao snapshot Admin ainda não publicado desta missão e exige DataGrid `^0.1.1`.

## Locale e confirmação de ações

No snapshot de desenvolvimento que exige DataGrid `^0.1.1`, cada grade mantém o locale de sua própria definição. Use `->locale('pt-BR')` ou `->locale('en-US')`; sem configuração, o DataGrid conserva o padrão inglês legado. Grids com locales diferentes podem coexistir no mesmo painel. O Admin ignora qualquer `locale` enviado por query ou POST para escolher a linguagem da grade.

Uma ação destrutiva usa a confirmação padrão localizada quando `confirmationLabel` é omitido:

```php
$archive = new ResourceActionDefinition(
    'archive',
    'Arquivar',
    new PermissionName('records.delete'),
    $handler,
    destructive: true,
);
```

O texto padrão é escolhido pelo locale do DataGrid. Se a aplicação informar `confirmationLabel: 'Confirmar arquivamento'`, o texto é conteúdo próprio e permanece exatamente igual em qualquer locale. O contrato público `confirmationLabel` continua sendo `string` para o caso omitido e mantém o valor inglês legado; a integração usa um indicador explícito para distinguir omissão de valor informado.

### Resultado do handler

O handler de `ResourceActionDefinition` pode retornar qualquer valor `mixed`. O retorno literal `false` indica que a operação não foi concluída: o Admin responde HTTP 409 com uma mensagem segura em vez de redirecionar como sucesso. Retornar `true`, `null` (inclusive por um handler `void`) ou qualquer outro valor, como `0`, `''` ou `[]`, preserva o redirecionamento HTTP 303.

| O que aconteceu | Resposta | Handler |
|---|---|---|
| Retornou `false` | 409 | executou uma vez |
| Retornou qualquer outro valor | 303 | executou uma vez |
| Lançou exceção, inclusive `InvalidArgumentException` | 500 genérico | executou, talvez em parte |
| Lançou `AccessDeniedException` do Admin | 404 | executou, talvez em parte |
| CSRF inválido, token já usado, seleção, confirmação ou permissão recusadas | 400 | não executou neste envio |

**409 e 500 não significam que nada mudou.** O Admin não chama o handler novamente e não desfaz efeitos que ele já tenha realizado. Por isso as páginas avisam que parte da operação pode ter sido aplicada e pedem para conferir o estado atual antes de um novo envio. Quando a operação exigir atomicidade, abra uma transação no handler e desfaça-a antes de retornar `false` ou lançar a exceção.

O token do envio é consumido antes do handler, seja qual for o resultado. Recarregar a página de resposta reenvia o mesmo token e recebe 400 sem executar nada. Abrir a lista de novo gera outro token, e um envio com ele é uma nova execução legítima: o token impede a repetição do mesmo envio, não torna a operação idempotente. Se repetir a operação for perigoso, o handler deve verificar o estado do registro ou usar uma chave de idempotência própria.

Em relação ao comportamento anterior, handlers que retornavam `false` como sentinela de sucesso passam a produzir 409 e devem usar outro retorno para indicar conclusão. Handlers que lançavam `InvalidArgumentException` para sinalizar uma recusa recebiam 400 e passam a receber 500; retorne `false` nesse caso.

Labels de colunas, filtros, formulários e ações são fornecidos pela aplicação e não são traduzidos pelo locale interno do DataGrid. Os textos integrados cobertos aqui são os rótulos próprios do DataGrid e a confirmação destrutiva padrão.
