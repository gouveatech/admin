# Changelog

## Unreleased — GT-FRAMEWORK-082 Admin P2 (auditoria independente)

- Corrige a dupla decodificação de ids: cada segmento é decodificado uma vez, links usam `rawurlencode` e `AdminRecord::isValidId()` define o contrato do id.
- Acrescenta à listagem links por registro para ver, editar e excluir, filtrados por permissão.
- `NativeSessionAdminPostReplayGuard` aceita o `CsrfProtector` e esquece tokens que ele já não aceita; a sessão não é mais bloqueada após 4096 POSTs.
- Formulários usam locale `pt_BR`; a edição preserva campos `readonly`/`disabled` após erro de validação; a criação tem um único título.
- Busca global conta caracteres (não bytes) e recusa UTF-8 inválido.
- O `Ui` injetado vale para formulários e dashboard; o kernel recusa recurso na rota `search` e navegação para recurso inexistente; ação de grade recusa registro diferente do pedido.
- Link "Ir para o conteúdo" no layout.
- `make:crud` desfaz o lote interrompido (`CrudScaffolder` passa a receber a raiz do projeto).
- O navegador real executa sempre o fluxo sem JavaScript, com asserções; nova prova de consumidor limpo (`composer consumer`).

## Unreleased — GT-FRAMEWORK-081 Admin P1

- Implementa shell PHP-first, recurso CRUD declarativo, autorização por operação e tenant, CSRF, integração com DataGrid/Form Builder/Dashboards e CSS externo.
- Adiciona demonstração isolada com SQLite e contas sintéticas.
- Adiciona `make:crud` determinístico e ejetável por Console/Generators.
- Adiciona testes, navegador Chrome real e matriz CI PHP 8.1–8.5 em Ubuntu e Windows.
- Sem tag, GitHub Release ou publicação Packagist nesta fase.
