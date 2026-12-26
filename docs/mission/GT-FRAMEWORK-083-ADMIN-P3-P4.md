# GT-FRAMEWORK-083-ADMIN-P3-P4 — Release e homologação pública do Admin 0.1.0

> **Retomada**
> `gouveatech/admin` v0.1.0 publicado: tag anotada `a389d09` → `8386238`, GitHub Release 498737164, Packagist com hook 730236438.
> Decisões fechadas: o dist exclui tests, scripts, CI, docs/mission, docs/ai e composer.lock; a prova funcional pública fica em `.github/published/`, fora da tag.
> Nenhum bloqueio.
> Próximo passo: definido pelo proprietário (Onda 3: framework/skeleton ou I18n do DataGrid em missão própria).

## Veredito

**PUBLICAÇÃO COMPLETA.** P3 (GitHub Release) e P4 (Packagist e consumidor público) estão aprovadas, com todas as evidências exigidas.

## Identificação

| Item | Valor |
|---|---|
| Repositório | https://github.com/gouveatech/admin (`main`) |
| Pacote | `gouveatech/admin`, namespace `GouveaTech\Admin\`, PHP `>=8.1 <8.6`, licença MIT |
| SHA funcional aprovado (P2) | `18f4b4020e97fe68b0737d8f81b66801e8c3f13d` |
| SHA do candidato lançado | `83862388e714a06715fab0723c2203701d36a10e` (`chore(release): prepare Admin 0.1.0`) |
| Tag | `v0.1.0`, anotada, objeto `a389d09fc257a06d46343918c5a501ba556d6fe0` |
| Tagger | `Angelo Gouvea <256850759+angelogouvea-lab@users.noreply.github.com>` |
| Mensagem da tag | "gouveatech/admin v0.1.0 — First stable release…", citando P1 081, P2 082, o SHA funcional e a CI 51990820585 |
| GitHub Release | https://github.com/gouveatech/admin/releases/tag/v0.1.0 (id 498737164, estável, única) |
| Packagist | https://packagist.org/packages/gouveatech/admin |

## Pré-release (candidato `8386238`)

O commit candidato muda apenas documentação e `.gitattributes`. O diff de `composer.json`, `composer.lock`, `src`, `resources`, `examples`, `tests`, `scripts`, `phpunit.xml.dist` e `phpstan.neon.dist` contra o SHA aprovado na P2 sai vazio. O workflow `Stable release` repete essa verificação antes de publicar.

- **CHANGELOG:** seção `0.1.0 — 2026-12-26`, que reúne P1 e P2 e lista as limitações.
- **Notas de release:** `docs/RELEASE-NOTES-v0.1.0.md`.
- **Afirmações obsoletas removidas:** "P1", "ainda não publicado" e "P2 pendente" saíram de README, `docs/installation.md`, SECURITY, THREAT-MODEL, ARCHITECTURE, `docs/resource.md` e `docs/ai/README.md`. O histórico das missões foi preservado.
- **`.gitattributes`:** `export-ignore` em `tests`, `scripts`, `.github`, `docs/mission`, `docs/ai`, `phpunit.xml.dist`, `phpstan.neon.dist`, `composer.lock`, `.gitignore` e `.gitattributes`.
- **Validação local:**
  - `composer validate --strict`, `lint` (54 arquivos), `test` (40 testes, 8756 asserções, sem skips, warnings ou riscos), `analyse` (PHPStan máximo, sem erros) e `audit --locked`: todos aprovados;
  - `composer browser` e `composer consumer`: verdes.
- **CI do candidato:** [51990820585](https://github.com/gouveatech/admin/actions/runs/51990820585), 17/17. Cobre PHP 8.1–8.5 × Ubuntu/Windows (10), runtime-only com o consumidor limpo nos dois autoloads (4), Chrome real Ubuntu/Windows (2) e Code Audit + git-meta (1).
- Antes da tag: nenhuma tag, Release ou pacote Packagist preexistente.

## P3 — GitHub Release

- **Tag:** anotada, criada localmente com a identidade oficial e enviada por push normal (`refs/tags/v0.1.0`).
- **Publicação:** pelo workflow `Stable release` ([51991342507](https://github.com/gouveatech/admin/actions/runs/51991342507)), disparado pela CI verde de `c7ba52e` (51991199292, 17/17). O workflow:
  - verifica que a tag é anotada e aponta para `8386238`;
  - verifica os dois diffs funcionais vazios;
  - gera `git archive`, confere a ausência de testes e CI e a presença de `src/AdminKernel.php`, `resources/css/admin.css` e `LICENSE`;
  - publica com o token do repositório, sem token pessoal.
  O run 51992144635 em `8242dc8` encontrou a Release existente e não alterou nada.
- **Artefatos:**
  - `gouveatech-admin-v0.1.0.zip`: 70.488 bytes, SHA-256 `ebd6d589fc9e3bf8909fd7dbb92faa701e55c05b22ce25e6647b071881c29ce5`. Confere com o `.sha256` publicado.
  - Zipball do Packagist: 70.620 bytes, SHA-256 `4348dfc41e177d0d8c4cc25fc92587f48e1c7b7d076bd98f7f0d734d6c2c38bb`.
- **Conteúdo do pacote:** 55 arquivos — `src/` (32 arquivos PHP), `resources/css/admin.css`, `resources/js/admin-loading.mjs`, `examples/`, `docs/` público, README, ARCHITECTURE, SECURITY, THREAT-MODEL, CHANGELOG, `composer.json` e LICENSE. Testes, scripts, CI, relatórios e `composer.lock` estão ausentes. O ZIP da Release, o zipball e o vendor instalado são idênticos a `git archive v0.1.0` (`diff -r` limpo; os hashes dos ZIPs diferem só pela compressão).
- **Descrição da Release:** painel PHP-first, CRUD declarativo, Form Builder e DataGrid, Authorization, isolamento multitenant, CSRF e replay, dashboard e navegação, `make:crud` opcional, PHP 8.1–8.5 e as limitações.

## P4 — Packagist

| Evidência | Resultado |
|---|---|
| A. Página e repositório | Pacote criado pela sessão autorizada do proprietário (`packages/submit`), sem token novo. Repositório `github.com/gouveatech/admin`. |
| B. Versão indexada | `p2/gouveatech/admin.json`: só `v0.1.0`, com `source.reference` = `dist.reference` = `83862388e714a06715fab0723c2203701d36a10e`. |
| C. Auto-update | Página: "This package is auto-updated." |
| D. Webhook | GitHub Hook Sync oficial (`/trigger-github-sync/`) criou um hook único, id `730236438`, para `https://packagist.org/api/github` (push e repository_advisory), com "Last delivery was successful.". O push normal de `8242dc8` levou `dev-main` (`p2/gouveatech/admin~dev.json`) a `8242dc80e992f9abde3f50ff0e03dc9913b4cdfc`, igual ao `main` do GitHub, sem acionamento manual. O alinhamento final está na seção "Commits". |
| E. Instalação pública | `composer require gouveatech/admin:0.1.0 nyholm/psr7:^1.8` num projeto descartável, sem path repository, alias, `dev-main` ou cópia local. Instalou `gouveatech/admin v0.1.0` e 19 dependências estáveis, sem pacotes dev. `composer audit` limpo. |
| F. Integridade | `diff -r` entre `git archive v0.1.0` e `vendor/gouveatech/admin`: idêntico (55 arquivos). |

Dependências runtime instaladas: assets 0.1.0, authentication 0.1.1, authorization 0.1.0, core 0.1.0, dashboards 0.1.0, datagrid 0.1.0, datalayer 0.2.0, design-system 0.1.0, form-builder 0.1.1, security 0.1.1, session 0.1.1, ui 0.1.1, validator 0.1.0, nyholm/psr7 1.8.3 e PSR. Console, Generators, PHPUnit e PHPStan ficaram ausentes. Source e dist coincidem em todos os pacotes.

## Prova funcional no consumidor público

O script `.github/published/public-consumer.php` fica fora da tag e roda no consumidor descartável que usa só o vendor do Packagist. Ele monta uma aplicação sintética de dois tenants (alpha e beta) com duas contas (`owner-a` com todas as permissões e `viewer-a` só com índice e visualização), usando o `NativeSessionAdminPostReplayGuard` e sessão PHP real.

As 20 verificações passaram com o autoload padrão e com o classmap autoritativo (542 classes):

- Console e Generators ausentes;
- painel renderizado;
- listagem DataGrid com links por registro;
- listagem sem registros de beta;
- formulário do Form Builder;
- criação (303 para `/admin/items/n1`);
- replay recusado (409, sem segundo registro);
- visualização;
- edição persistida;
- `viewer-a` sem acesso à exclusão (403), com POST de exclusão recusado (403, registro preservado) e criação recusada (403);
- registro de beta inalcançável por show e edit (404);
- exclusão de registro de beta recusada (404, preservado);
- tenant sem associação recusado (403);
- exclusão autorizada (303) e registro removido (404);
- folha de estilo distribuída;
- dados de beta intactos.

## Regressão contra o pacote publicado

O workflow `Published package regression`, run [51991947655](https://github.com/gouveatech/admin/actions/runs/51991947655), passou em **16/16**:

- **Suíte da tag** (40 testes e 8756 asserções, `--fail-on-skipped`, warnings e riscos) contra `vendor/gouveatech/admin` em PHP 8.1–8.5 × Ubuntu/Windows, com autoload padrão e classmap autoritativo. Cada job confere versão e referências e faz `diff -r` com o `git archive` da tag. Os exemplos sintéticos vêm do pacote distribuído.
- **Chrome real** em Ubuntu e Windows com o harness da tag servindo os exemplos do vendor (idênticos aos da tag). Cobre os viewports nos temas claro e escuro, teclado, CSP estrita, CRUD e o fluxo sem JavaScript.
- **Consumidor runtime-only** em PHP 8.1/8.5 × Ubuntu/Windows. Confere que não há Console, Generators, UI Live, PHPUnit nem PHPStan e roda a prova funcional nos dois autoloads.

Os mesmos três fluxos foram executados localmente (Windows, PHP 8.5) antes do push e passaram.

## Commits e CI

| Commit | Conteúdo | CI |
|---|---|---|
| `8386238` | chore(release): prepare Admin 0.1.0 (alvo da tag) | 51990820585, 17/17 |
| `c7ba52e` | ci(release): publish Admin 0.1.0 from the verified tag | 51991199292, 17/17; Stable release 51991342507 |
| `8242dc8` | ci(published): regressão contra o Packagist | 51991947644, 17/17; regressão 51991947655, 16/16 |

Este relatório entra num commit documental posterior. O ADM registra a CI desse commit e o alinhamento final de `dev-main`.

Code Audit (`gtaudit scan`) e git-meta (`origin/main..HEAD`, política do git-guard) ficaram sem achados antes de cada push. O job de Code Audit e git-meta passou em todas as CIs.

## Limitações conhecidas (preservadas da P2)

1. Os textos internos do DataGrid 0.1.0 são fixos em inglês. A correção cabe a uma missão própria no DataGrid, que não foi alterado.
2. Controle de edição concorrente e transações são responsabilidade da aplicação consumidora. O padrão de campo de versão está documentado e foi provado na P2.
3. O guard nativo de replay depende de session handler com locking compartilhado.
4. As verificações de acessibilidade são instrumentais e não representam certificação WCAG.

## Escopo preservado

- Nenhuma alteração de produção, deploy ou biblioteca irmã.
- DataGrid intocado.
- Nenhuma tag movida.
- Nenhum token criado.
- Framework, skeleton e CMS não foram iniciados.
- Temporários próprios removidos.

## Pendências reais

Nenhuma no escopo P3/P4.
