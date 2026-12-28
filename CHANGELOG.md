# Changelog

## 0.2.1 — 2026-12-28

- Composer requirements now accept the source-available releases of the GouveaTech libraries: `gouveatech/authorization` ^0.1.0 || ^0.2.1, `gouveatech/dashboards` ^0.1.0 || ^0.2.0, `gouveatech/datagrid` ^0.1.1 || ^0.2.0, `gouveatech/design-system` ^0.1.0 || ^0.2.0, `gouveatech/form-builder` ^0.1.1 || ^0.2.0, `gouveatech/security` ^0.1.0 || ^0.2.0, `gouveatech/ui` ^0.1.1 || ^0.2.0.
  Without this, this package could not be installed together with their newer versions.
- `LICENSE` now names this release among the versions it applies to. The license terms are unchanged.
- PHP code, APIs and behavior are unchanged.

## 0.2.0 — 2026-12-28

- Aplica ao Admin os termos source-available combinados de MIT, Commons Clause 1.0 e do adendo GouveaTech de integração comercial e atribuição.
- Mantém permissão para integração gratuita e para produtos e SaaS comerciais com funcionalidade substancial independente; restringe a venda independente do Admin ou de derivado substancialmente equivalente.
- Não altera código runtime, API pública, dependências, requisitos ou comportamento.
- As versões publicadas `0.1.0` e `0.1.1` permanecem sob os termos MIT distribuídos com aquelas versões.

## 0.1.1 — 2026-12-27

Versão de correção: idioma por grade com o DataGrid 0.1.1 e resultado das ações personalizadas. Código aprovado nas auditorias independentes GT-FRAMEWORK-088 e GT-FRAMEWORK-088B (commit `9a2729d786d39f18bff17012e9279c4d1e51b7a1`).

Alterações de comportamento em relação à 0.1.0:

- handler de ação que retorna exatamente `false`: de 303 para 409;
- handler de ação que lança `InvalidArgumentException` ou subclasse: de 400 para 500 genérico;
- requisito de runtime `gouveatech/datagrid`: de `^0.1.0` para `^0.1.1`.

### Resultado das ações personalizadas (GT-FRAMEWORK-088A)

- Admin agora preserva o `ActionResult` do DataGrid: o retorno literal `false` do handler responde 409 com mensagem segura; a ação não é apresentada como sucesso.
- `true`, `null`/`void` e os demais valores `mixed` continuam com o redirecionamento 303. Handlers que usavam `false` como sentinela de sucesso devem devolver outro valor.
- Acrescenta regressões para retornos, lote, ação destrutiva confirmada, CSRF, replay, permissão, tenant e submissão sem JavaScript; o handler continua sendo chamado uma única vez.

### Auditoria P2 (GT-FRAMEWORK-088B)

- Corrige a exceção `InvalidArgumentException` (ou subclasse) lançada pelo handler, que aparecia como recusa 400 anterior à execução; agora segue o 500 genérico como qualquer outra exceção. Handlers que a usavam para recusar a operação devem retornar `false`.
- Corrige as mensagens de falha após um POST: a resposta 409, o reenvio 400 e as falhas 400/500 inesperadas avisam que a operação pode ter sido aplicada e pedem a conferência do estado atual, em vez de sugerir nova tentativa. As leituras mantêm o texto anterior.
- Documenta efeitos parciais, consumo do token e idempotência das ações, e corrige em `SECURITY.md` o status do reenvio de ações da grade (400).
- Acrescenta sondas independentes de retorno, exceção, efeito parcial, recusas adversariais, escaping e corrida entre três processos PHP; amplia o consumidor e o Chrome com a página 409 em todas as larguras e temas e o reenvio por recarga.

### Idioma do DataGrid por grade (GT-FRAMEWORK-087)

- Atualiza o requisito de runtime DataGrid para `^0.1.1`.
- Preserva o locale de cada `GridDefinition` ao criar a grade integrada; `en-US`, `pt-BR` e grids legados sem locale podem coexistir no mesmo painel.
- Encaminha a confirmação destrutiva padrão como valor ausente para que o DataGrid escolha o texto conforme o locale do grid. Valores explicitamente fornecidos continuam literais.
- Acrescenta regressões de locale, adulteração de query/POST, ações confirmadas individual e em lote, isolamento de tenant e prova de consumidor com dependências públicas.

### Auditoria P2 (GT-FRAMEWORK-088)

- Nenhuma alteração de runtime: a integração de locale e de confirmação da P1 foi confirmada sem defeito material.
- Acrescenta sondagens independentes: preservação de todos os argumentos de `GridDefinition` por reflexão, Fibers intercalados com locales diferentes, contrato público de `ResourceActionDefinition` e limites em bytes, e status idênticos e exatos em pt-BR, en-US e locale omitido para CSRF ausente, inválido ou repetido, id de outro tenant, id inexistente, confirmação ausente, lote forjado, ação desconhecida, permissão negada e GET.
- O consumidor Composer isolado passa a provar também a confirmação destrutiva, a rejeição de CSRF, o isolamento entre tenants e a negação de permissão nos três modos de locale.
- O teste em Chrome passa a medir transbordamento horizontal, rótulos e posição das confirmações nas grades en-US e pt-BR em todas as larguras e temas, e executa uma ação destrutiva pt-BR real: bloqueada pelo navegador sem a confirmação localizada e aplicada somente ao registro escolhido depois dela.

## 0.1.0 — 2026-12-26

Primeira versão estável. Reúne a implementação P1 (GT-FRAMEWORK-081) e as correções da auditoria independente P2 (GT-FRAMEWORK-082, aprovada no commit `18f4b4020e97fe68b0737d8f81b66801e8c3f13d`). O pacote distribuído exclui testes, scripts de desenvolvimento, CI e relatórios de missão (`export-ignore`).

Limitações conhecidas: textos internos do DataGrid 0.1.0 fixos em inglês; edição concorrente e transações a cargo da aplicação; o guard nativo de replay exige locking de sessão; verificações de acessibilidade instrumentais, sem certificação WCAG.

### Auditoria P2 (GT-FRAMEWORK-082)

- Corrige a dupla decodificação de ids: cada segmento é decodificado uma vez, links usam `rawurlencode` e `AdminRecord::isValidId()` define o contrato do id.
- Acrescenta à listagem links por registro para ver, editar e excluir, filtrados por permissão.
- `NativeSessionAdminPostReplayGuard` aceita o `CsrfProtector` e esquece tokens que ele já não aceita; a sessão não é mais bloqueada após 4096 POSTs.
- Formulários usam locale `pt_BR`; a edição preserva campos `readonly`/`disabled` após erro de validação; a criação tem um único título.
- Busca global conta caracteres (não bytes) e recusa UTF-8 inválido.
- O `Ui` injetado vale para formulários e dashboard; o kernel recusa recurso na rota `search` e navegação para recurso inexistente; ação de grade recusa registro diferente do pedido.
- Link "Ir para o conteúdo" no layout.
- `make:crud` desfaz o lote interrompido (`CrudScaffolder` passa a receber a raiz do projeto).
- O navegador real executa sempre o fluxo sem JavaScript, com asserções; nova prova de consumidor limpo (`composer consumer`).

### Implementação P1 (GT-FRAMEWORK-081)

- Implementa shell PHP-first, recurso CRUD declarativo, autorização por operação e tenant, CSRF, integração com DataGrid/Form Builder/Dashboards e CSS externo.
- Adiciona demonstração isolada com SQLite e contas sintéticas.
- Adiciona `make:crud` determinístico e ejetável por Console/Generators.
- Adiciona testes, navegador Chrome real e matriz CI PHP 8.1–8.5 em Ubuntu e Windows.
