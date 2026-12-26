# GT-FRAMEWORK-082-ADMIN-P2 — Auditoria independente do Admin

> **Retomada**
> Auditoria P2 concluída; 13 defeitos (D1–D13) reproduzidos, corrigidos e cobertos por regressão no commit funcional `18f4b4020e97fe68b0737d8f81b66801e8c3f13d`.
> Decisões fechadas: id decodificado uma vez só; o guard nativo depende do bloqueio de sessão; concorrência otimista e transações cabem à aplicação; rótulos em inglês do DataGrid 0.1.0 são limitação upstream.
> Nenhum bloqueio aberto.
> Próximo passo: missão P3 (tag, Release, Packagist), que só começa por ordem do proprietário. Ela não foi iniciada aqui.

## Veredito

**APROVADO.** Nenhum bloqueador material e nenhum defeito tecnicamente corrigível permanecem no escopo P2. A aprovação não publica o Admin: não há tag, GitHub Release ou cadastro no Packagist.

## Identificação

- Repositório: `https://github.com/gouveatech/admin` (`main`).
- SHA funcional P1 auditado: `e9040029682547e1a0d4deaa7f44f30de5abf420`. SHA documental P1: `890d9994830ed8bd60f78c572d5f788e5602345c`.
- SHA funcional final (P2): `18f4b4020e97fe68b0737d8f81b66801e8c3f13d`.
- CI funcional final: 51988835059, **17/17 jobs aprovados**.
- Agente: Claudinho (Claude Code). A implementação P1 foi feita pela Capivara.

## Metodologia

1. Li o código-fonte de `src/`, `resources/`, `scripts/`, `tests/` e `examples/` antes do relatório P1. Também li os contratos das dependências publicadas: Authorization 0.1.0, DataGrid 0.1.0, Form Builder 0.1.1, Security 0.1.1, Session 0.1.1, Ui 0.1.1, Core 0.1.0 e Generators.
2. Rodei a suíte existente no SHA original.
3. Escrevi sondagens adversas próprias (scripts descartáveis, já removidos) contra:
   - o kernel PSR-7;
   - o exemplo SQLite com os tenants sintéticos alpha e beta;
   - o guard de replay com dois processos PHP reais;
   - o `make:crud`;
   - o Chrome real via CDP.
4. Reproduzi cada achado antes de corrigi-lo e criei uma regressão para ele.
5. Rodei as regressões contra o código original (autoloader prioritário apontando para `e904002`): **11 das 15 regressões falham no código P1**. As 4 que passam cobrem comportamentos que já estavam corretos (anônimo 401, isolamento de dashboard/busca, recusa de replay e corrida entre processos).
6. Reexecutei a homologação completa e a matriz CI.

### Arquivos examinados

- Contratos e definições: `AdminKernel`, `AdminPanelDefinition`, `ResourceDefinition`, `ResourceRegistry`, `ResourceRepositoryInterface`, `AdminContextResolverInterface`, `AdminDashboardProviderInterface`, `AdminSearchProviderInterface`, `AdminComponentRendererInterface`.
- Implementação: `AdminLayout`, `AdminGridFactory`, `AdminGridDataSource`, `AdminRecord`, `AdminUrl`, `NativeSessionAdminPostReplayGuard`, `Generation/*`, `Console/*`, `resources/css/admin.css`, `resources/js/*`.
- Exemplo, scripts e workflow: `examples/`, `scripts/browser-check.php`, `scripts/minimal-runtime.php`, `.github/workflows/ci.yml`.
- Documentação: `ARCHITECTURE.md`, `SECURITY.md`, `THREAT-MODEL.md`, `docs/*.md`.

## Defeitos encontrados e corrigidos

| ID | Gravidade | Defeito reproduzido | Causa raiz | Correção | Regressão |
|---|---|---|---|---|---|
| D1 | Alta | `/admin/records/a%2541` abria o registro `aA`, e os links de editar e excluir apontavam para `aA`. Ids válidos (`O'Brien`, `a b`, `x?y`, `q#1`, `50%`, `<b>`, `a&b`) davam 400. | O path era decodificado uma vez inteiro e de novo por segmento; os links eram montados a partir do path decodificado. | O roteamento por segmentos decodifica cada um uma única vez (recusa controle, `/` e `\`). Links e redirects saem de `rawurlencode($id)`. Contrato `AdminRecord::isValidId`. | `testEncodedIdsAreDecodedOnce…`, `testUnaddressableIdsAreRefused` |
| D2 | Média | A listagem não tinha links por registro; o CRUD não era navegável pela grade. | Faltava uma coluna de ações. | Coluna `gt-admin-record` com Ver/Editar/Excluir, cada link condicionado à permissão da operação, com `aria-label` por registro. Ids `gt-admin*` reservados. | `testListingLinksFollowPermissions` + navegador |
| D3 | Média | O fluxo sem JavaScript nunca rodava em `composer browser` nem na CI (só com variável de ambiente, que pulava todo o resto) e não verificava resultado. | Gating por `GT_ADMIN_BROWSER_NOJS_ONLY`. | O fluxo sem JS roda sempre e verifica: isolamento da listagem, link da grade, erro pt-BR, criação, edição, exclusão e eventos do navegador. | `composer browser` (CI Ubuntu e Windows) |
| D4 | Baixa | Formulários com mensagens em inglês num painel pt-BR. | `ProcessOptions`/`RenderOptions` sem locale. | `withLocale('pt_BR')`. | `testFormsArePortuguese…` |
| D5 | Baixa | Valores readonly/disabled sumiam no re-render 422 da edição. | Os dados iniciais não eram passados ao processamento. | `withInitialData($record->values)`; o valor readonly continua sem ser aceito. | `testReadonlyValueSurvives…` |
| D6 | Média | Depois de 4096 tokens consumidos a sessão ficava bloqueada para POST; o estado chegou a 348 KB. | O registro de replay só crescia; não havia poda. | Cada token é guardado com expiração (`MAX_TTL` do Security). A partir de 128 entradas, o guard poda o que o `CsrfProtector` já não aceita. Sem protector, recusa (fail closed) quando cheio. Estado corrompido também falha fechado. | `testGuardNeverLocksOut…`, `testUnboundGuardCaps…` |
| D7 | Baixa | 150 caracteres acentuados eram recusados; UTF-8 inválido e NUL chegavam ao provider. | O limite era `strlen` (bytes) e não havia validação. | `/\A[^\x00-\x1f\x7f]{0,200}\z/u`. | `testSearchCountsCharacters…` |
| D8 | Baixa | Falha no segundo arquivo do `make:crud` deixava o primeiro gravado. | `ProjectWriter` é atômico por arquivo, e o lote não tinha desfazer. | O `CrudScaffolder` registra o que gravou e desfaz em caso de falha: apaga só arquivos cujo hash bate e remove os diretórios que criou. A raiz do projeto é validada. | `testInterruptedBatchLeavesNoPartialCrud` |
| D9 | Baixa | O `Ui` injetado era ignorado no dashboard e nos formulários. | Instâncias novas de `Ui` dentro do kernel. | O kernel usa `$this->ui->scope(...)`. | `testInjectedUiIsUsed` |
| D10 | Baixa | Um recurso em `/search` e item de navegação com `resourceId` desconhecido eram aceitos. | Faltava validação no construtor. | Ambos são recusados na construção. | `testAmbiguousConfigurationIsRefused` |
| D11 | Baixa | O título da criação diferia entre GET e POST inválido. | Dois textos distintos. | Título único `Novo …`. | `testFormsArePortuguese…` |
| D12 | Baixa | Ação da grade executava sobre outro registro quando o repositório respondia id diferente. | `findByIds` não conferia o id devolvido. | `AccessDeniedException` se o id divergir (404, sem mutação). | `testGridActionRefusesAForeignRecord` |
| D13 | Baixa | Não havia link de pular para o conteúdo. | Ausente no layout. | Skip link como primeiro elemento e `main` focável. | `testSkipLinkIsPresent` + teclado no navegador |

## Provas por área

### Autorização e autenticação

- Anônimo recebe 401 em todas as rotas, inclusive POST.
- Permissão revogada, membership revogada, exceção do provider e tenant ausente ou não confiável dão 403/404 sem dados.
- Links de navegação, ações e registros aparecem segundo a permissão: owner, editor e viewer conferidos.
- Proteção no servidor: um POST direto sem permissão é recusado mesmo sem o link na tela.

### Multitenancy

- O owner com todas as permissões em alpha não alcança registros de beta por GET nem POST: show, edit, delete, ações, busca, dashboard e listagem. O snapshot do banco fica idêntico antes e depois.
- No navegador sem JS, a listagem mostra só registros de alpha.

### CSRF e replay

- Token ausente, inválido ou de outro formulário é recusado.
- O replay do mesmo token dá 409.
- Dois processos PHP com o mesmo token aceitam exatamente uma vez (handler `files`, bloqueio de sessão).
- Com `read_and_close` o guard não consegue garantir o consumo atômico e recusa os dois POSTs. Isso está documentado como responsabilidade do consumidor em `docs/installation.md` e `SECURITY.md`.
- 4196 consumos seguidos não bloqueiam a sessão, e o replay continua recusado.

### CRUD

- Criar, ver, editar e excluir, com PRG, funcionam pelo kernel, pelo exemplo e pelo navegador.
- Mass assignment: campos readonly e `tenant_id` enviados são ignorados.
- A concorrência otimista com `Field::hidden('version')` foi provada pelo Admin: o primeiro save dá 303 e o save obsoleto dá 404, com o nome preservado (`testStaleEditIsRefusedWithTheDocumentedVersionField`).

### make:crud

- Saída determinística. O preview não grava, e o SHA do preview é igual ao do arquivo gravado.
- 25 entradas adversas foram recusadas: path traversal, nomes reservados do Windows (`con`), ponto e espaço finais, namespaces e rotas inválidos.
- Sobrescrita é recusada. O lote é atômico (D8).
- O recurso gerado roda no `AdminKernel` (listagem, criação e detalhe) e passa no PHPStan máximo.

### UI, CSP e acessibilidade

O Chrome real foi exercitado via CDP em 1920, 1440, 1366, 1280, 1024, 768, 390 e 320 px, nos temas claro e escuro. Em cada combinação:

- sem overflow horizontal;
- links de registro dentro do viewport;
- nenhum erro de console ou de CSP.

No teclado, o primeiro Tab chega ao skip link visível, Enter leva o foco a `main-content`, e a sequência de 23 controles tem outline visível. O fluxo essencial sem JavaScript foi coberto (D3).

São verificações instrumentais. **Não constituem certificação WCAG.**

### Composer e distribuição

- `scripts/consumer-check.php` (novo, também na CI) monta um consumidor limpo a partir dos arquivos versionados, com `--no-dev`. Resultado:
  - 20 pacotes, todas as dependências GouveaTech estáveis e publicadas: assets 0.1.0, authentication 0.1.1, authorization 0.1.0, core 0.1.0, dashboards 0.1.0, datagrid 0.1.0, datalayer 0.2.0, design-system 0.1.0, form-builder 0.1.1, security 0.1.1, session 0.1.1, ui 0.1.1, validator 0.1.0;
  - Console, Generators, PHPUnit e PHPStan ausentes;
  - requisições reais com autoload padrão e com classmap autoritativo: listagem 200, criação 303, replay 409, detalhe 200.
- O Admin não é declarado distribuído publicamente: o consumidor usa um path repository local de verificação.

## Comandos executados (local, Windows, PHP 8.5)

| Comando | Resultado |
|---|---|
| `composer validate --strict` | válido |
| `composer lint` | 54 arquivos aprovados |
| `composer test` | OK, **40 testes, 8756 asserções**, sem skips, warnings ou riscos |
| `composer analyse` | PHPStan nível máximo, sem erros e sem baseline |
| `composer audit --locked` | nenhuma advisory |
| `composer browser` | aprovado; três execuções consecutivas verdes |
| `php scripts/consumer-check.php` | aprovado |
| `composer minimal-runtime` | executado pela CI após `--no-dev`; localmente o vendor tem dependências de desenvolvimento, por isso a verificação local não se aplica |
| `gtaudit.py scan --changed` | 0 achados |
| `gtaudit.py git-meta --range origin/main..HEAD` | 0 achados |

## Testes acrescentados

- `tests/Integration/AdminP2RegressionTest.php`: 17 testes.
- `tests/Unit/CrudScaffolderTest.php`: 2 testes novos (atomicidade e recurso gerado rodando no kernel).
- `tests/Support/P2Fixture.php`: fixture de dois tenants.
- `tests/Support/replay-race.php`: processo filho da corrida.
- `scripts/consumer-check.php`.
- Fluxo sem JS, links de registro e teclado em `scripts/browser-check.php`.
- `AdminKernelTest`: a contagem da assertiva de replay agora usa a célula da grade, porque os `aria-label` também contêm o nome. A assertiva não foi afrouxada.

## Arquivos alterados

- `src/`: AdminKernel, AdminRecord, AdminGridFactory, AdminGridDataSource, ResourceDefinition, AdminLayout, NativeSessionAdminPostReplayGuard, Generation/CrudScaffolder.
- `resources/css/admin.css`.
- `scripts/`: browser-check.php e consumer-check.php (novo).
- `composer.json`, `.github/workflows/ci.yml`.
- Testes listados acima.
- Documentação: README, SECURITY, THREAT-MODEL, ARCHITECTURE, CHANGELOG, `docs/resource.md`, `docs/installation.md` e este relatório.

Nenhuma biblioteca publicada, integração, framework ou skeleton foi alterado.

## Commits e CI

- `18f4b4020e97fe68b0737d8f81b66801e8c3f13d` — fix(admin): correct the defects found by the P2 audit.
- CI funcional: https://github.com/gouveatech/admin/actions/runs/51988835059 — **17/17 jobs aprovados**: PHP 8.1–8.5 em Ubuntu e Windows (10), Runtime only em PHP 8.1/8.5 × Ubuntu/Windows (4, incluindo o consumidor limpo com autoload padrão e autoritativo), Real Chrome em Ubuntu e Windows (2) e Code Audit + Git metadata (1).
- Commit deste relatório: registrado no histórico Git após a CI funcional; a CI documental está na resposta final da missão.

## Limitações reais

- **DataGrid 0.1.0** tem rótulos fixos em inglês (paginação, filtros). É limitação upstream; recomenda-se uma missão específica no DataGrid. O Admin não altera a biblioteca publicada.
- **Lost update e transações** são responsabilidade da aplicação. O padrão documentado de campo de versão foi provado.
- **Guard nativo**: exige session handler com bloqueio. Com `read_and_close` ou handlers sem lock, ele falha fechado (409) e não garante consumo atômico; isso está documentado.
- **Acessibilidade**: verificações instrumentais, sem certificação WCAG.

## Pendências reais

Nenhuma no escopo P2. A P3 (tag, Release, Packagist) depende de missão própria.
