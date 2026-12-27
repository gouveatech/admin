# gouveatech/admin v0.1.1

Versão de correção do GouveaTech Admin. As grades passam a respeitar o idioma definido pela aplicação, e o resultado das ações personalizadas passa a aparecer na resposta HTTP.

```text
composer require gouveatech/admin:^0.1.1
```

Requisitos: PHP `>=8.1 <8.6` e `gouveatech/datagrid` `^0.1.1`, instalado pelo Composer com as demais dependências. Testado em PHP 8.1 a 8.5, em Ubuntu e Windows, com Chrome real nos dois sistemas.

## Leia antes de atualizar

Duas respostas mudaram para ações definidas com `ResourceActionDefinition`:

| O handler da ação | 0.1.0 | 0.1.1 |
|---|---|---|
| Retorna exatamente `false` | 303, como sucesso | **409** |
| Lança `InvalidArgumentException` ou subclasse | 400 | **500 genérico** |
| Retorna `true`, `null`, `void`, `0`, `""`, `[]` ou outro valor | 303 | 303 |
| Lança outra exceção | 500 genérico | 500 genérico |
| Lança `AccessDeniedException` do Admin | 404 | 404 |

- Se o seu handler retorna `false` para indicar sucesso, passe a retornar outro valor.
- Se ele lança `InvalidArgumentException` para recusar a operação, retorne `false`.

As recusas anteriores ao handler não mudaram: CSRF inválido, reenvio, seleção, confirmação ausente ou permissão da ação negada continuam em 400.

## Idioma por grade

Cada grade usa o locale da própria definição. Sem configuração, continua em inglês, como na 0.1.0. Grades em idiomas diferentes podem conviver no mesmo painel, e parâmetros da requisição não trocam o idioma.

```php
$grid = (new GridBuilder('records', 'Registros'))
    ->column('name', 'Nome', 'name')
    ->locale('pt-BR') // ou 'en-US', o padrão
    ->build();
```

## Confirmação de ações destrutivas

Sem `confirmationLabel`, o texto padrão segue o idioma da grade. Quando informado, o texto é preservado exatamente como foi escrito:

```php
// Texto padrão: "Confirmar esta ação" em pt-BR, "Confirm this action" em en-US.
new ResourceActionDefinition('archive', 'Arquivar', $permission, $handler, destructive: true);

// Texto da aplicação, igual em qualquer idioma.
new ResourceActionDefinition('archive', 'Arquivar', $permission, $handler, destructive: true, confirmationLabel: 'Confirmar arquivamento');
```

## Efeitos parciais e novo envio

- O Admin **não desfaz** o que o handler já tiver feito antes de retornar `false` ou lançar uma exceção. Se a operação precisa ser atômica, use uma transação da aplicação.
- Depois de um POST que falha, as páginas pedem para conferir o estado atual, em vez de sugerir nova tentativa.
- O mesmo envio nunca é executado duas vezes: o token é consumido antes do handler, com qualquer resultado.
- Um novo envio, com token novo, é uma nova execução. O Admin não torna a operação idempotente.

## Segurança

Autorização por operação e por registro, isolamento entre tenants, CSRF, proteção contra reenvio e escape de HTML foram verificados novamente nos dois idiomas e com o idioma omitido. Mensagens de falha não expõem exceções. Três processos PHP simultâneos com o mesmo token executam a ação uma única vez.

## Compatibilidade

As assinaturas de `ResourceActionDefinition` usadas na 0.1.0 continuam válidas. Além das mudanças da tabela acima, as páginas de falha após um POST têm novos textos.

## Limitações conhecidas

- O idioma por grade cobre os textos do DataGrid. O restante da interface do Admin e as páginas de erro são em português do Brasil.
- Rótulos de colunas, filtros, formulários e ações são conteúdo da aplicação e não são traduzidos.
- Edição concorrente, transações e idempotência são responsabilidade da aplicação.
- O kernel não registra exceções em log; registre-as no handler ou no repositório.
- O guard nativo de reenvio exige sessão PHP com locking compartilhado entre workers. Para outros backends, injete um `AdminPostReplayGuardInterface` com consumo atômico.
- As verificações de acessibilidade são instrumentais e não representam certificação WCAG.

## Conteúdo do pacote

`src/`, `resources/`, `examples/`, documentação pública, `composer.json` e `LICENSE` (MIT). Testes, scripts de desenvolvimento, CI, `composer.lock` e relatórios de missão ficam fora. Histórico completo no [CHANGELOG](https://github.com/gouveatech/admin/blob/v0.1.1/CHANGELOG.md).
