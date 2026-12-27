# GT-FRAMEWORK-089-ADMIN-I18N-P3-P4 — Release e homologação pública do Admin 0.1.1

> **Retomada**
> `gouveatech/admin` v0.1.1 publicado: tag anotada `152de20` → `9b80a3b`, GitHub Release 499566535, Packagist indexado pelo hook 730236438.
> Decisões fechadas: a v0.1.0 fica intacta; a regressão publicada cobre as duas versões; a prova pública das correções fica em `.github/published/public-actions.php`, fora da tag.
> Nenhum bloqueio.
> Próximo passo: GT-OPS-001-WORKSPACE-CLEANUP e, depois, a Onda 3 com `gouveatech/framework` (não iniciados).

## Veredito

**PUBLICAÇÃO COMPLETA.** A P3 (tag e GitHub Release) e a P4 (Packagist e consumidor público) estão aprovadas, com as seis evidências. O ADM está atualizado.

## Identificação

| Item | Valor |
|---|---|
| Pacote | `gouveatech/admin`, namespace `GouveaTech\Admin\`, PHP `>=8.1 <8.6`, licença MIT |
| Repositório | https://github.com/gouveatech/admin (`main`) |
| SHA funcional aprovado (P2 088B) | `9a2729d786d39f18bff17012e9279c4d1e51b7a1` |
| SHA do candidato e do commit lançado | `9b80a3b6c6c558f862cfcc7304a43212f96993f2` (`chore(release): prepare Admin 0.1.1`) |
| Tag | `v0.1.1`, anotada, objeto `152de20ecf588636cf0905452b02e7420a16a473` |
| Tagger | `Angelo Gouvea <256850759+angelogouvea-lab@users.noreply.github.com>` |
| GitHub Release | https://github.com/gouveatech/admin/releases/tag/v0.1.1 (id 499566535, estável, 27/12/2026 13:10:53 UTC) |
| Workflow de publicação | `Stable release`, run [52113514741](https://github.com/gouveatech/admin/actions/runs/52113514741) |
| Packagist | https://packagist.org/packages/gouveatech/admin |

A versão reúne as missões 087 e 088 (idioma encaminhado ao DataGrid 0.1.1) e 088A e 088B (resultado das ações da grade: `false` responde 409, falha do handler responde 500).

## Integridade do candidato

O diff entre `9a2729d` e `9b80a3b` é vazio em `composer.json`, `composer.lock`, `src`, `resources`, `examples`, `tests`, `scripts`, `phpunit.xml.dist`, `phpstan.neon.dist` e `.gitattributes`. O commit muda apenas o workflow de release e a documentação: CHANGELOG, README, SECURITY, `docs/ai/README.md`, `docs/installation.md`, `docs/resource.md` e as notas em `docs/RELEASE-NOTES-v0.1.1.md`.

### Homologação local (Windows, PHP 8.5.13)

| Verificação | Resultado |
|---|---|
| `composer validate --strict`, `audit --locked` | Aprovados |
| Lint | 60 arquivos |
| PHPUnit | 130 testes, 10.252 asserções |
| PHPStan nível máximo | Sem erros, sem baseline |
| Chrome real | 85 verificações, 0 falhas |
| Consumidor limpo e runtime mínimo | Aprovados; classmap autoritativo com 533 classes |
| Code Audit e git-meta | 0 achados, inclusive em `v0.1.0..9b80a3b` |

### CI do candidato

- `Admin P1 CI` [52113084742](https://github.com/gouveatech/admin/actions/runs/52113084742): 17/17.
- `Published package regression` [52113084705](https://github.com/gouveatech/admin/actions/runs/52113084705): 16/16, ainda sobre a v0.1.0.

## P3 — Tag e GitHub Release

A tag foi criada com a identidade oficial e enviada por push normal. O workflow publica por versão e só dispara com o push da tag ou por execução manual a partir de `main`; um push documental não o aciona. Antes de publicar, ele confere:

- tag anotada, apontando para um commit de `main`;
- diff funcional vazio contra o SHA aprovado;
- changelog datado e notas da versão;
- CI verde do commit lançado;
- conteúdo do ZIP.

**Idempotência.** Depois da publicação, o workflow foi executado manualmente para as duas versões e passou: v0.1.1 em [52114349361](https://github.com/gouveatech/admin/actions/runs/52114349361) e v0.1.0 em [52114748728](https://github.com/gouveatech/admin/actions/runs/52114748728). Com a Release existente, ele só a compara com a tag. Ids, datas e digests dos arquivos das duas Releases continuaram iguais.

**Preservação da v0.1.0.** A tag segue em `a389d09` → `8386238` e a Release 498737164 mantém os arquivos de 26/12/2026.

## P4 — As seis evidências

| Evidência | Resultado |
|---|---|
| A. Página e origem | Pacote único, com origem em `github.com/gouveatech/admin`. |
| B. Versão indexada | v0.1.1 com source = dist = `9b80a3b6c6c558f862cfcc7304a43212f96993f2`. A v0.1.0 continua em `8386238`. |
| C. Auto-update | A página informa "This package is auto-updated.", atualizada às 13:10:41 UTC, sem acionamento manual. |
| D. Webhook | Hook único `730236438` para `https://packagist.org/api/github`, com "Last delivery was successful.". O push normal de `7bf510f` levou `dev-main` ao mesmo SHA de `main`. |
| E. Instalação pública | `composer require gouveatech/admin:0.1.1` em projeto limpo, só com o Packagist: 19 pacotes, sem pacotes de desenvolvimento, `composer audit` limpo. |
| F. Integridade | ZIP da Release, zipball do Packagist e vendor idênticos a `git archive v0.1.1`. |

**Dependências instaladas (evidência E).** DataGrid v0.1.1 (`a0c00ea`), assets 0.1.0, authentication 0.1.1, authorization 0.1.0, core 0.1.0, dashboards 0.1.0, datalayer 0.2.0, design-system 0.1.0, form-builder 0.1.1, security 0.1.1, session 0.1.1, ui 0.1.1, validator 0.1.0 e as interfaces PSR. Source e dist coincidem em todos os pacotes GouveaTech.

### Comparação dos artefatos

| Artefato | Bytes | SHA-256 |
|---|---|---|
| `gouveatech-admin-v0.1.1.zip` (Release) | 78.392 | `4a504ea45b1f37184280d6fd298e48180c48702915237cdb21bc37372cc054fe` |
| Zipball do Packagist | 78.526 | `e9b3dbda971192b12147038f7317dafce9d6fa9207b480de504acec780604494` |

O hash do ZIP confere com o `.sha256` publicado. Os dois hashes diferem pelo empacotamento: extraídos, os 56 arquivos são iguais entre si, ao vendor e ao `git archive` (`diff -r` limpo). Testes, scripts, CI, relatórios, `docs/ai` e `composer.lock` ficam fora do pacote.

## Prova no pacote público

As provas usam dados sintéticos e só o vendor instalado do Packagist, com `nyholm/psr7` como implementação PSR-7. Passaram com o autoload padrão e com o classmap autoritativo (544 classes).

- **`public-actions.php`, 450 verificações:** idioma da grade e contrato de resultado das ações.
- **`public-consumer.php`, 20 verificações:** o mesmo roteiro da v0.1.0, com CRUD, autorização, replay e isolamento entre tenants.
- **Compatibilidade:** as páginas que só usam a API da 0.1.0 saem idênticas, byte a byte, nas versões públicas 0.1.0 e 0.1.1 (52.995 bytes, SHA-256 `c1647ad4dabe804c68363902ca4f98db219504bd6de5cb5654a2701c9626070b`).
- **Runtime mínimo:** 31 tipos carregados. Só `AdminCrudCommand` depende do Console, que é opcional e não estava instalado.

### Segurança

| Situação | Resposta |
|---|---|
| Handler devolve `false` | 409 |
| Handler lança exceção | 500 |
| Handler lança `AccessDeniedException` | 404 |
| Replay ou recusa prévia de ação da grade | 400 |
| Replay de formulário ou exclusão | 409 |
| Registro de outro tenant | 404, registro preservado |

O Packagist não lista avisos de segurança para o pacote.

## Regressão publicada

O workflow `Published package regression` passou a cobrir as duas versões. O run [52113892285](https://github.com/gouveatech/admin/actions/runs/52113892285), em `7bf510f`, passou em **32/32**, com 16 jobs por versão:

- suíte da tag em PHP 8.1–8.5, Ubuntu e Windows, nos dois autoloads;
- Chrome real, com e sem JavaScript, nos dois sistemas;
- consumidor só com runtime em PHP 8.1 e 8.5.

A `Admin P1 CI` do mesmo commit, [52113892212](https://github.com/gouveatech/admin/actions/runs/52113892212), passou em 17/17.

## Integração I2

A verificação usou uma cópia descartável da I2; o repositório dela não foi alterado.

| Cenário | Resultado |
|---|---|
| DataGrid 0.1.1, sem Admin | PHPUnit aprovado: 5 testes, 653 asserções |
| DataGrid 0.1.1 e Admin 0.1.1 | Autoload, lint, PHPStan, contratos de UI, geradores, concorrência do Scheduler, exemplos públicos e Chrome real aprovados. PHPUnit: 5 testes, 665 asserções, 1 falha |

A falha está em `ComposerDistributionTest.php:89`, que fixa em 37 o número de pacotes da I2. Com o Admin são 38. Não é incompatibilidade: o Admin pertence à Onda 3 e não faz parte da I2. O lock oficial da I2 continua no DataGrid 0.1.0.

## ADM

O roadmap, a sequência técnica e o catálogo do ADM registram a v0.1.1, a Release, o SHA lançado, as evidências P4 e o resultado da I2. É uma nova versão de pacote existente: o total permanece em **46 pacotes**. Commit `a6928574eac1a2c45e477b6b55bd859938e7a83e`, no repositório privado; a CI dele é a `Framework I2 integration` nº 11.

## Commits

| Commit | Conteúdo |
|---|---|
| `9b80a3b` | chore(release): prepare Admin 0.1.1 (alvo da tag) |
| `7bf510f` | ci(published): prove Admin 0.1.1 from Packagist alongside 0.1.0 |
| `7706808` | docs(mission): primeira versão deste relatório; `dev-main` acompanhou o push |

Os commits documentais são posteriores à tag e não acionam a release.

## Limitações

1. O idioma por grade cobre os textos do DataGrid. O restante da interface do Admin e as páginas de erro são em português do Brasil, e uma grade em inglês não recebe `lang` próprio, porque o DataGrid 0.1.1 não oferece esse ponto de extensão.
2. O Admin não expõe catálogos nem formatador próprios do DataGrid, e o `make:crud` gera grades sem idioma definido (padrão en-US).
3. Edição concorrente, transações e idempotência são responsabilidade da aplicação consumidora.
4. O kernel não registra exceções em log; o registro cabe ao handler ou ao repositório.
5. O guard nativo de replay depende de um session handler com locking compartilhado.
6. As verificações de acessibilidade são instrumentais e não representam certificação WCAG.
7. O detalhe de cada entrega do webhook exige a reautenticação do proprietário no GitHub e não foi aberto. A evidência D usa o estado da última entrega na lista de hooks e o avanço de `dev-main`.

## Encerramento e pendências

A correção conjunta de Admin e DataGrid está encerrada: DataGrid 0.1.1 e Admin 0.1.1 estão publicados e funcionam juntos a partir do Packagist. Não há pendência no escopo P3/P4.

Próximo marco: GT-OPS-001-WORKSPACE-CLEANUP e, em seguida, a Onda 3 com `gouveatech/framework`. Nenhum dos dois foi iniciado.
