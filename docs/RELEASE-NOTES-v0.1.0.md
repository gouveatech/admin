# gouveatech/admin v0.1.0

Primeira versão estável do GouveaTech Admin: painéis administrativos renderizados no servidor (PHP-first), com recursos CRUD declarativos para aplicações do GouveaTech Framework.

```text
composer require gouveatech/admin:^0.1
```

Requisitos: PHP `>=8.1 <8.6`. Testado na CI em PHP 8.1, 8.2, 8.3, 8.4 e 8.5, em Ubuntu e Windows, com Chrome real nos dois sistemas.

## Recursos

- **Painel PHP-first.** Kernel PSR-7 (`AdminKernel`) com shell, navegação autorizada, breadcrumbs, identidade, busca global e dashboard. Não há JavaScript obrigatório: as operações essenciais são formulários HTML com POST/Redirect/GET.
- **CRUD declarativo.** `ResourceDefinition` descreve campos, colunas, formulários, permissões por operação e ações. A aplicação fornece os dados por `ResourceRepositoryInterface`.
- **Form Builder e DataGrid.** A listagem usa o DataGrid 0.1.0, com links por registro (ver, editar, excluir) filtrados por permissão. Formulários de criação e edição usam o Form Builder 0.1.1 em `pt_BR`, preservando campos somente leitura.
- **Authorization.** Cada rota, link e ação é autorizada no servidor pelo Authorization 0.1.0. Falhas de provider, permissão revogada e contexto não confiável falham fechado (401/403/404).
- **Isolamento multitenant.** O tenant vem do contexto resolvido pela aplicação e é validado pela associação do principal. Registros de outro tenant não são exibidos nem alterados, nem por requisição direta.
- **Proteção CSRF e replay.** O CSRF vem do Security 0.1.1. Cada token de POST mutável é consumido uma vez (409 no replay). O guard nativo descarta tokens expirados e não bloqueia sessões movimentadas.
- **Dashboard e navegação.** Integração com Dashboards 0.1.0; itens de navegação, grupos e busca respeitam permissão e tenant.
- **`make:crud` opcional.** Com `gouveatech/console` e `gouveatech/generators` instalados, o comando gera um provider de recurso e um teste inicial de forma determinística, sem sobrescrever arquivos e sem deixar lote parcial. Sem esses pacotes o Admin funciona normalmente.
- **CSS externo determinístico.** Inclui Design System, UI, Form Builder, DataGrid, Dashboards e o layout Admin; compatível com CSP estrita, temas claro e escuro e link "Ir para o conteúdo".

## Garantias de qualidade

- Auditoria independente P2 (GT-FRAMEWORK-082) aprovada. Os 13 defeitos encontrados foram corrigidos e cobertos por regressões.
- 40 testes PHPUnit, 8756 asserções, sem skips. PHPStan no nível máximo, sem baseline.
- Prova de consumidor limpo, só com runtime e com autoload padrão e classmap autoritativo.

## Limitações conhecidas

- Os textos internos do DataGrid 0.1.0 ("Search", "Actions", "Rows per page", estados vazios) são fixos em inglês. A tradução depende de uma versão futura do DataGrid.
- Controle de edição concorrente (lost update) e transações são responsabilidade da aplicação. `docs/resource.md` documenta o padrão de campo de versão.
- O guard nativo de replay (`NativeSessionAdminPostReplayGuard`) exige session handler com locking compartilhado entre workers. Para outros backends, injete um `AdminPostReplayGuardInterface` com consumo atômico.
- As verificações de acessibilidade são instrumentais e não representam certificação WCAG.
- O Admin não define autenticação, modelo de dados, regras de negócio nem armazenamento: a aplicação fornece esses contratos.

## Conteúdo do pacote

O pacote distribuído contém `src/`, `resources/`, `examples/`, a documentação pública (`README.md`, `ARCHITECTURE.md`, `SECURITY.md`, `THREAT-MODEL.md`, `CHANGELOG.md`, `docs/`), `composer.json` e `LICENSE` (MIT). Testes, scripts de desenvolvimento, CI, `composer.lock` e relatórios de missão ficam fora (`export-ignore`).
