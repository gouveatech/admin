# GT-FRAMEWORK-081-ADMIN-P1 — Implementação e homologação funcional

> **Retomada**
> Implementação funcional aprovada no commit `e9040029682547e1a0d4deaa7f44f30de5abf420`; CI pública 51983980752 passou em 17/17 jobs.
> Decisões fechadas: renderização PHP-first, contratos de dados e tenancy fornecidos pela aplicação, Console/Generators opcionais.
> Não há defeito P1 conhecido; a auditoria independente P2 ainda precisa ser executada.
> Próximo passo: encaminhar este pacote ao Claudinho para P2; não criar tag, Release ou publicação Packagist.

## Veredito

**P1 CONCLUÍDA — implementação funcional e homologação P1 aprovadas.** A conclusão não representa aprovação da auditoria P2 nem publicação do pacote.

## Identificação e commits

- Repositório: `https://github.com/gouveatech/admin` (`main`).
- Pacote Composer: `gouveatech/admin`, ainda não publicado.
- Commit funcional: `e9040029682547e1a0d4deaa7f44f30de5abf420`.
- Base: `643f587b389414e29750ae528f7bc78b5fe1e14b`.
- Licença: MIT, preservada.
- Commit deste relatório: registrado no histórico Git após a validação do commit funcional.

## Arquitetura entregue

A biblioteca fornece um painel administrativo renderizado no servidor. A composição usa contratos pequenos e tipados: `AdminPanelDefinition`, `ResourceDefinition`, `ResourceRegistry`, `ResourceRepositoryInterface`, `AdminContextResolverInterface`, `AdminDashboardProviderInterface`, `AdminSearchProviderInterface`, `AdminComponentRendererInterface` e `AdminKernel`.

O layout cobre navegação autorizada, agrupamentos, breadcrumbs, identidade, busca, dashboard, conteúdo, feedback e estados de erro/vazio. Os recursos declarativos definem colunas, formulários, operações, permissões, ações e adaptadores. O ciclo CRUD usa DataGrid para listagem, Form Builder para formulários, Authorization para decisões e Security para CSRF. Escritas usam POST/Redirect/GET; exclusão e ações mutáveis exigem POST, CSRF e autorização no servidor.

O contexto da requisição carrega principal e tenant resolvidos pela aplicação. O Admin falha fechado e verifica o acesso ao registro antes da apresentação ou mutação. A aplicação permanece responsável por consultas e gravações tenant-scoped, autenticação, regras de negócio, armazenamento e modelo de dados.

O CSS é externo e determinístico. Há um módulo ES same-origin opcional para indicar progresso após submissão; JavaScript não é necessário para os caminhos essenciais. O exemplo utiliza SQLite descartável e identidades/records sintéticos de dois tenants.

## Contratos e dependências

- Namespace `GouveaTech\Admin\`; PHP `>=8.1 <8.6`.
- Runtime obrigatório: `gouveatech/authorization`, `gouveatech/dashboards`, `gouveatech/datagrid`, `gouveatech/design-system`, `gouveatech/form-builder`, `gouveatech/security`, `gouveatech/ui`, `psr/http-factory` e `psr/http-message`, conforme os intervalos em `composer.json`.
- `gouveatech/console` e `gouveatech/generators` são opcionais no runtime. Quando instalados, podem registrar `make:crud`; o scaffolder produz saídas determinísticas, oferece preview sem escrita, recusa sobrescrita e valida o destino.
- O guard de replay padrão consome cada token CSRF validado uma vez na sessão PHP padrão. Consumidores com outro handler de sessão devem fornecer `AdminPostReplayGuardInterface` com consumo atômico/compartilhado.
- UI Live é opcional e não é necessário para renderização ou operações P1.

## Funcionalidades e segurança

- CRUD completo com busca, paginação, ordenação, filtros, detalhes, validação, ações de grade e mensagens de resultado.
- Autorização aplicada a menus, rotas, operações, registros e ações; esconder um item de menu não substitui autorização.
- Proteção contra acesso direto por ID, mass assignment de campos protegidos, redirects inseguros, entrada inválida, XSS por escaping contextual e mutações via GET.
- Escopo de tenant conferido no contexto e no repositório do exemplo. URL, formulário e ação de grade não podem definir permissões ou trocar tenant.
- Um POST com o mesmo token CSRF não pode duplicar criação ou repetir ação. O CSRF upstream valida o token, mas não o consome; o guard do Admin complementa esse contrato.
- `ResourceDefinition` rejeita configuração de formulário que desligue CSRF, pois a execução mutável do Admin depende do replay guard.
- O gerador de CRUD não inventa schema, papel ou política da aplicação e não sobrescreve arquivos existentes.

## Demonstração e testes locais

Ambiente observado: Windows, PHP 8.5.13, Chrome real 159.0.8154.113.

`composer check` passou após a correção de isolamento do teste de sessão:

- `composer validate --strict`: válido.
- Lint: 50 arquivos PHP aprovados.
- PHPUnit: 21 testes, 91 assertions, sem skips, warnings ou falhas.
- PHPStan no nível máximo, sem baseline: zero erros.
- `composer audit --locked`: nenhum advisory de segurança.
- Runtime sem dependências de desenvolvimento e autoload autoritativo: classes e estilos do pacote resolvidos; Console e Generators ausentes do runtime mínimo.

O teste do guard inicialmente herdava `session.save_path` de `C:\xampp\tmp`, indisponível para o processo. O teste foi corrigido para usar `sys_get_temp_dir()` e restaurar a configuração anterior; nenhuma ACL ou configuração global foi alterada.

### Chrome real

`composer browser` passou sem falhas em Chrome real. O relatório local registra 30 cenários, zero falhas e zero erros de navegador. O conjunto cobre login sintético, listagem, formulário inválido (HTTP 422), criação, edição, ação de grade, ação customizada, exclusão e tentativa de acesso cruzado a registro (HTTP 404).

A matriz visual mediu largura CSS efetiva em 1920, 1440, 1366, 1280, 1024, 768 e 390 px, em temas claro e escuro, além de 320 px. São 16 combinações instrumentais; todas sem overflow horizontal e sem campo sem label. O foco de teclado foi observado como outline sólido de 3 px. Contraste medido: texto principal 15,04:1 no claro e 16,50:1 no escuro; botão 6,73:1 e 8,22:1, respectivamente.

O fluxo separado sem JavaScript passou: login, DataGrid, formulário inválido, navegação até o detalhe e exclusão. As evidências são instrumentais; não constituem certificação WCAG nem teste com tecnologia assistiva.

## CI e auditoria

- Workflow: `Admin P1 CI`.
- Commit funcional: `e9040029682547e1a0d4deaa7f44f30de5abf420`.
- Run: `51983980752` — **17/17 jobs aprovados**.
- Cobertura: PHP 8.1, 8.2, 8.3, 8.4 e 8.5 em Ubuntu e Windows; Chrome real em Ubuntu e Windows; instalação runtime-only com classmap autoritativo em PHP 8.1 e 8.5 nos dois sistemas; Code Audit e git-meta.
- `gtaudit.py scan --changed`: 71 arquivos escaneados, zero achados.
- `gtaudit.py git-meta --range origin/main..HEAD`: um commit verificado, zero achados; identidade autorizada preservada.
- O workflow usa versões atuais das Actions compatíveis com Node 24; permissões do workflow limitadas a `contents: read`.

## Limitações e próxima etapa

- A P2 independente pelo Claudinho continua pendente. Nenhuma aprovação P2 é reivindicada.
- Nenhuma tag, GitHub Release, publicação Packagist ou deploy foi feito, conforme o escopo P1.
- A aplicação consumidora mantém a responsabilidade de autenticar usuários, implementar permissões e regras de negócio, fornecer armazenamento e limitar toda consulta/mutação ao tenant. Custom session handlers precisam fornecer guard atômico apropriado.
- Não foram alegadas certificação WCAG, testes físicos ou testes com tecnologia assistiva.
- Não há outro bloqueio P1 conhecido. O relatório e a implementação ficam prontos para a auditoria P2.
