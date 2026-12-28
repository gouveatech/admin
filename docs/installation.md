# Instalação e integração

## Estado do pacote

Versão estável atual: `0.2.0`, publicada no Packagist.

```text
composer require gouveatech/admin:^0.2.0
```

Requisitos: PHP `>=8.1 <8.6`, pacotes de runtime de `composer.json`, extensão PDO apenas para o exemplo SQLite e Composer 2 para instalar dependências. A versão `0.2.0` altera os termos de licença, sem alterar contratos, código runtime ou dependências; versões anteriores mantêm os termos distribuídos com suas tags.

## Registrar no router

A aplicação instala o pacote pelo Composer e registra seu handler PSR-7 no router já existente. O fluxo mínimo é:

1. Resolver o usuário autenticado e seu contexto de autorização.
2. Criar providers de permission assignment, role assignment e membership que implementem os contratos de Authorization.
3. Configurar `AdminPanelDefinition`, `ResourceDefinition`, repositório e `ResourceRegistry`.
4. Criar `AdminKernel` com `CsrfProtector` e `ResponseFactoryInterface`.
5. Montar o kernel sob a rota protegida do painel.
6. Servir `AdminStylesheet::contents()` em uma URL same-origin e usar essa URL como `stylesheetHref`.
7. Se quiser o aviso progressivo de envio, servir `AdminLoadingModule::contents()` como JavaScript same-origin e configurar `progressiveScriptHref`; permita `script-src 'self'` na CSP. As telas e mutações essenciais funcionam sem esse módulo.

O kernel usa `NativeSessionAdminPostReplayGuard` por padrão, ligado ao seu `CsrfProtector`, e precisa de sessão PHP ativa antes de processar mutações; sessões abertas com `read_and_close` ou já fechadas fazem toda mutação ser recusada (409 em formulários e exclusão, 400 em ações da grade). Se o consumidor usar outro armazenamento ou workers sem locking compartilhado da sessão, injete `AdminPostReplayGuardInterface` com consumo atômico; o Admin recusa o mesmo token de CSRF depois da primeira mutação aceita.

Não passe identidade ou tenant de query/form para `AdminRequestContext`. Use o principal autenticado e o tenant resolvido pelo backend.

## Exemplo executável

Veja `examples/support/DemoKernelFactory.php` e `examples/public/index.php`. O demo usa sessões e SQLite em diretório próprio; seus usuários e registros são sintéticos. A configuração de armazenamento de produção da aplicação não é alterada.

## Dependências

Authorization, Dashboards, DataGrid `^0.1.1`, Design System, Form Builder, Security, UI e PSR-7 são dependências de runtime. A versão `0.1.0` do Admin aceitava DataGrid `^0.1.0` e não encaminhava o idioma da grade; a partir da `0.1.1` o DataGrid mínimo é `0.1.1`. Console e Generators são opcionais: só são necessários para registrar e executar `make:crud`. Assets é opcional: o pacote fornece `AdminStylesheet::contents()` para servir a folha externa. UI Live não é obrigatório nem necessário para as operações essenciais.

## Locale do DataGrid

O Admin preserva o locale já escolhido em cada `GridDefinition`. Configure `en-US` ou `pt-BR` no `GridBuilder`; definições sem locale mantêm o padrão `en-US` do DataGrid. O locale é propriedade da definição do grid: valores enviados por query ou formulário não trocam o idioma. Labels de colunas, filtros, recursos, formulários e ações continuam sendo conteúdo fornecido pela aplicação.

Quando `ResourceActionDefinition` destrutiva é criada sem `confirmationLabel`, o DataGrid 0.1.1 renderiza a confirmação padrão no locale daquela grade. Um `confirmationLabel` informado explicitamente é preservado exatamente como foi fornecido, inclusive se for igual ao texto inglês legado.

## `make:crud`

`CrudScaffolder` recebe o `ProjectWriter` e a mesma raiz do projeto: `new CrudScaffolder(new ProjectWriter($root), $root)`. A raiz é usada só para desfazer um lote interrompido; se o segundo arquivo for recusado, o primeiro e os diretórios criados pela chamada são removidos e nenhum CRUD parcial fica no projeto.

## Consumidor limpo

`composer consumer` (`scripts/consumer-check.php`) instala esta árvore num consumidor descartável com as dependências públicas estáveis e sem pacotes de desenvolvimento, e processa listagem, criação, replay e detalhe com o autoload padrão e com o autoritativo. Console e Generators precisam continuar ausentes. A prova não publica o pacote.
