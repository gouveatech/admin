# Instalação e integração

## Estado do pacote

`gouveatech/admin` está em P1 e ainda não foi publicado. Não execute `composer require gouveatech/admin` como prova de instalação pública; a publicação depende da auditoria P2 e das fases posteriores.

Requisitos previstos: PHP `>=8.1 <8.6`, pacotes de runtime de `composer.json`, extensão PDO apenas para o exemplo SQLite e Composer 2 para instalar dependências.

## Registrar no router

Depois que uma distribuição pública estiver autorizada, a aplicação instala o pacote pelo canal oficial e registra seu handler PSR-7 no router já existente. O fluxo mínimo é:

1. Resolver o usuário autenticado e seu contexto de autorização.
2. Criar providers de permission assignment, role assignment e membership que implementem os contratos de Authorization.
3. Configurar `AdminPanelDefinition`, `ResourceDefinition`, repositório e `ResourceRegistry`.
4. Criar `AdminKernel` com `CsrfProtector` e `ResponseFactoryInterface`.
5. Montar o kernel sob a rota protegida do painel.
6. Servir `AdminStylesheet::contents()` em uma URL same-origin e usar essa URL como `stylesheetHref`.
7. Se quiser o aviso progressivo de envio, servir `AdminLoadingModule::contents()` como JavaScript same-origin e configurar `progressiveScriptHref`; permita `script-src 'self'` na CSP. As telas e mutações essenciais funcionam sem esse módulo.

O kernel usa `NativeSessionAdminPostReplayGuard` por padrão, ligado ao seu `CsrfProtector`, e precisa de sessão PHP ativa antes de processar mutações; sessões abertas com `read_and_close` ou já fechadas fazem toda mutação ser recusada (409). Se o consumidor usar outro armazenamento ou workers sem locking compartilhado da sessão, injete `AdminPostReplayGuardInterface` com consumo atômico; o Admin recusa o mesmo token de CSRF depois da primeira mutação aceita.

Não passe identidade ou tenant de query/form para `AdminRequestContext`. Use o principal autenticado e o tenant resolvido pelo backend.

## Exemplo executável

Veja `examples/support/DemoKernelFactory.php` e `examples/public/index.php`. O demo usa sessões e SQLite em diretório próprio; seus usuários e registros são sintéticos. A configuração de armazenamento de produção da aplicação não é alterada.

## Dependências

Authorization, Dashboards, DataGrid, Design System, Form Builder, Security, UI e PSR-7 são dependências de runtime. Console e Generators são opcionais: só são necessários para registrar e executar `make:crud`. Assets é opcional: a P1 fornece `AdminStylesheet::contents()` para servir a folha externa. UI Live não é obrigatório nem necessário para as operações essenciais.

## `make:crud`

`CrudScaffolder` recebe o `ProjectWriter` e a mesma raiz do projeto: `new CrudScaffolder(new ProjectWriter($root), $root)`. A raiz é usada só para desfazer um lote interrompido; se o segundo arquivo for recusado, o primeiro e os diretórios criados pela chamada são removidos e nenhum CRUD parcial fica no projeto.

## Consumidor limpo

`composer consumer` (`scripts/consumer-check.php`) instala esta árvore num consumidor descartável com as dependências públicas estáveis e sem pacotes de desenvolvimento, e processa listagem, criação, replay e detalhe com o autoload padrão e com o autoritativo. Console e Generators precisam continuar ausentes. A prova não publica o pacote.
