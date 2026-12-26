# GT-FRAMEWORK-088-ADMIN-I18N-P2 — Auditoria independente da integração de locale

> **Retomada**
> P2 APROVADA. O runtime da P1 (`src/` em `c94c809`) não tinha defeito material; a auditoria acrescentou provas independentes em `25b2428` (funcional, CI 52019898247 17/17).
> Decisões fechadas: o shell próprio do Admin continua em pt-BR (comportamento legado, fora do escopo); catálogos I18n e formatadores próprios não passam pelo Admin (evolução futura); `lang` por parte depende de contrato novo do DataGrid.
> Bloqueio atual: nenhum.
> Próximo passo: GT-FRAMEWORK-089-ADMIN-I18N-P3-P4 (reservada para 27/12/2026). Esta missão não cria tag, Release nem versão Packagist.

## Veredito

**P2 APROVADA.**

- A correção do locale funciona: o locale do `GridDefinition` chega intacto ao DataGrid, e request, query e POST não o substituem.
- As confirmações estão corretas: a omissão usa o padrão localizado do DataGrid, e o texto explícito, inclusive `Confirm this action`, permanece literal.
- A API legada está preservada, e o DataGrid público v0.1.1 (`a0c00ea`) está integrado sem I18n obrigatório.
- A segurança não regrediu em nenhum dos três modos de locale. O consumidor mínimo e as sondagens adversariais passaram, e a CI integral está verde.
- Não restou defeito material no escopo.

## Baseline auditado

| Item | Valor |
|---|---|
| Repositório | `gouveatech/admin`, branch `main` |
| HEAD entregue (P1) | `c94c80940c2dded0ff47e46f41e2529bc43254c4` |
| Commits da P1 | `df8d21e` (funcional), `7c6e6d0` (regressão + relatório), `c94c809` (registro de CI) |
| Base anterior | `ab2cb76086c0d0c67ae84bf708405df73e92cb86` (Admin 0.1.0 publicado) |
| CI P1 | `Admin P1 CI` 52016764757: 17/17 sucesso. `Published package regression` 52016764674: 16/16 sucesso (conferido pela API) |
| DataGrid travado | `v0.1.1`, source e dist `a0c00ea7a14210ca157b71f8dff27c4309f7a483` |

O preflight confirmou o checkout em `c94c809`, igual a `origin/main`, com árvore limpa e sem reservas de outro agente.

## Escopo e método

Li o diff integral `ab2cb76..c94c809` (14 arquivos) e o código do DataGrid 0.1.1 instalado. Arquivos examinados:

- `GridDefinition`, `GridAction`, `GridBuilder`, `HtmlGridRenderer`, `GridMessages` e `DataGrid`;
- `AdminGridFactory`, `ResourceActionDefinition`, `AdminKernel`, `AdminLayout` e `CrudScaffolder`.

Também li os relatórios 082, 083, 085, 086 e 087. Os achados abaixo vêm do código e de sondagens próprias, não do relatório da P1. As sondagens usam o fixture `P2Fixture` e recursos montados pela própria auditoria, não o demo da P1.

### Análise do código

- **`AdminGridFactory::create()`** reconstrói o `GridDefinition` posicionalmente, e `locale` é o último parâmetro do construtor 0.1.1. Nenhum outro argumento é perdido: catálogo e formatador ficam no `HtmlGridRenderer`, não na definição. Não há estado estático em `src/`, então cada requisição monta objetos novos.
- **Ações:** o Admin entrega ao `GridAction` o resultado de `confirmationLabelOverride()`. É `null` quando o rótulo foi omitido e a string literal quando foi informado. O renderer do DataGrid decide pela flag `usesDefaultConfirmationLabel` (linhas 314 e 343 de `HtmlGridRenderer`), nunca por comparação de texto.
- **`ResourceActionDefinition`** mantém `public readonly string $confirmationLabel`, com o valor legado `Confirm this action`. O construtor aceita `?string` com padrão `null`, e omissão e `null` são equivalentes. Os limites do Admin (rótulo até 120 bytes, confirmação até 160) são mais estritos que os do DataGrid (200), então tudo o que o Admin aceita o DataGrid também aceita.
- **Confirmação por tipo de ação:** só ações destrutivas renderizam a caixa obrigatória. A não destrutiva não mostra confirmação em nenhum locale. O formulário em lote usa a confirmação da primeira ação destrutiva em lote, comportamento do DataGrid.
- **Gerador:** o `make:crud` não emite rótulo de confirmação, então código gerado não anula a localização.

## Testes adversariais novos

Arquivo `tests/Integration/AdminI18nP2AuditTest.php`: 18 casos, 180 asserções.

| Prova | O que garante |
|---|---|
| Reflexão sobre o construtor de `GridDefinition` | Todo parâmetro exceto `columns` e `actions` sai do Admin idêntico ao de entrada, com valores não padrão: filtros, busca, ordenação, tamanhos, `maxPage`, `maxSearchLength` e `locale`. Uma futura versão do DataGrid com parâmetro novo derruba o teste em vez de ser descartada em silêncio. |
| Flags das ações | Omitido, `null` explícito e lote chegam como padrão. `Confirm this action` explícito e texto com HTML chegam como texto do consumidor. |
| Renderização por locale | Contagem exata das confirmações. pt-BR: 3 "Confirmar esta ação" e 1 "Confirm this action" explícito. en-US e omitido: 4 "Confirm this action". Texto com `<b>`, aspas e `&` sai escapado, sem HTML ativo. 5 caixas obrigatórias: 4 na linha e 1 no lote. Nenhuma na ação não destrutiva. |
| Matriz de rejeição × 3 locales | Status exatos e idênticos em omitido, en-US e pt-BR. Nenhum dado do tenant alpha ou do beta muda (detalhe na tabela abaixo). |
| Ações aceitas × 3 locales | Exclusão confirmada e ação não destrutiva retornam 303 em todos. Só os registros escolhidos do tenant atual mudam, e o tenant beta fica intacto. |
| Fibers intercalados | 4 renderizações (pt-BR, en-US, pt-BR, en-US) suspensas dentro do formatador e retomadas em ordem invertida. Cada saída mantém seus próprios rótulos e confirmação. |
| Superfície de `ResourceActionDefinition` | Propriedade pública readonly `string`, não anulável. Ordem e nomes dos 7 parâmetros, com padrão `null`. Chamada posicional com e sem o 7º argumento, e nomeada com `null`. |
| Limites | 160 bytes multibyte (`ã` × 80) aceito. 161 bytes, vazio, espaço e `\t\n` recusados. Texto com espaços nas bordas preservado literalmente. |
| Locale inválido | `fr-FR`, `pt_BR`, `PT-BR`, `en` e vazio são recusados pelo DataGrid antes de chegarem ao Admin. |

Status medidos na matriz de rejeição:

| Cenário | omitido | en-US | pt-BR |
|---|---|---|---|
| CSRF ausente | 400 | 400 | 400 |
| CSRF inválido | 400 | 400 | 400 |
| CSRF repetido (replay) | 400 | 400 | 400 |
| Id de outro tenant | 400 | 400 | 400 |
| Id inexistente | 400 | 400 | 400 |
| Destrutiva sem confirmação | 400 | 400 | 400 |
| Lote com id forjado | 400 | 400 | 400 |
| Ação desconhecida | 400 | 400 | 400 |
| Permissão negada | 403 | 403 | 403 |
| GET com parâmetros de ação | 200, sem executar | 200, sem executar | 200, sem executar |

**Prova de que os testes detectam regressão.** Apliquei três mutações temporárias em `src/`, cada uma restaurada a partir de cópia, com `git status` limpo ao final:

| Mutação | Falhas provocadas |
|---|---|
| Remover o encaminhamento do locale | 4 |
| Passar `$definition->confirmationLabel` em vez do override | 3 |
| Detectar o padrão comparando com `Confirm this action` | 2 |

## Achados classificados

### Defeitos de runtime

Nenhum. O código de produção da P1 está correto e não foi alterado.

### Lacunas de verificação (corrigidas nesta P2)

1. **Consumidor isolado** (`scripts/consumer-check.php`). Provava listagem, criação, replay, detalhe e textos localizados, mas não exercia:
   - confirmação destrutiva;
   - rejeição de CSRF;
   - isolamento entre tenants;
   - negação de permissão.

   A seção 11 da missão exige essas provas. Agora o consumidor tem dois tenants sintéticos e um handler que realmente altera o estado. Ele exige, nas três grades e nos dois modos de autoload:
   - 400 para CSRF ausente, CSRF inválido, POST sem confirmação e id de outro tenant, sem nenhuma mutação;
   - tenant beta nunca listado;
   - 303 para o arquivamento confirmado, aplicado só ao alpha;
   - 403 na listagem e na ação quando a permissão é negada, sem mutação.
2. **Chrome** (`scripts/browser-check.php`). Nas rotas en-US e pt-BR só conferia os textos. Agora, em cada uma das 16 combinações de largura e tema, ele mede:
   - transbordamento horizontal;
   - campos sem rótulo;
   - confirmações sem rótulo ou fora da viewport;
   - links de registro fora da viewport.

   O script também executa uma ação destrutiva pt-BR real. Sem a caixa marcada, o formulário é inválido, o clique não navega e o banco continua `open`. Depois de um clique real no rótulo "Confirmar esta ação" e no botão, só o registro escolhido passa a `closed`.
3. **Teste de segurança da P1.** `testLocaleDoesNotChangeAuthorizationTenantIsolationOrActionOutcomes` comparava os status dos locales entre si sem fixar o valor esperado. O arquivo da P1 foi preservado. A matriz nova fixa os valores exatos e cobre os cenários que faltavam.

### Documentação corrigida

O relatório 087 ainda dizia "aguardando CI integral final" e não registrava a CI do `c94c809`. Atualizei o veredito, a Retomada e a seção de CI com os runs 52016764757 (17/17) e 52016764674 (16/16), conferidos pela API. As evidências anteriores da P1 foram preservadas e a atualização está identificada como feita na 088.

### Comportamento legado preservado (fora do escopo)

- **O shell do Admin é pt-BR fixo:**
  - documento `lang="pt-BR"`;
  - coluna "Registro" e links "Ver", "Editar" e "Excluir";
  - "Listar …", "Novo …", páginas de erro e de exclusão.

  Numa grade en-US, os textos do DataGrid saem em inglês ao lado desses textos próprios do Admin. Isso já ocorria no 0.1.0, quando toda grade era inglesa. A 087 integra o locale do DataGrid e não internacionaliza o Admin; um sistema de tradução do shell seria evolução futura, não correção desta integração.
- **Handler que devolve `false`:** a ação continua redirecionando com 303, sem mensagem de falha. É comportamento anterior à 087 e independe de locale.

### Limitações reais

- **Idioma de partes.** Uma grade en-US dentro do documento `lang="pt-BR"` não marca `lang` nos textos do DataGrid. O `HtmlGridRenderer` 0.1.1 não emite `lang` e não oferece ponto de extensão para isso. Envolver a grade inteira num `lang` marcaria errado os títulos de coluna em português fornecidos pela aplicação. A correção exige contrato novo no DataGrid, e esta missão proíbe alterá-lo.
- **Catálogos e formatador.** O Admin usa o `HtmlGridRenderer` padrão, sem `CatalogLoaderInterface` nem formatador próprio. As sobrescritas de catálogo por locale do DataGrid 0.1.1 não estão disponíveis pelo Admin. Isso mantém o I18n opcional e é evolução futura.
- **`make:crud`.** Gera grades sem locale, o que dá o padrão en-US, como no 0.1.0. A aplicação define o locale no `GridBuilder` gerado.
- **Bancos e plataforma.** O teste em Chrome usa SQLite temporário com dados sintéticos. Há verificações instrumentais de acessibilidade, sem certificação WCAG.

## Composer e runtime mínimo

- **`composer.json`:** `gouveatech/datagrid: ^0.1.1`. O lock tem `v0.1.1` com source e dist `a0c00ea7a14210ca157b71f8dff27c4309f7a483`, resolvido do Packagist sem alias, `dev-main` ou repositório local.
- **Runtime mínimo, feito do jeito certo.** Exportei o HEAD com `git archive` para uma pasta descartável (o `export-ignore` exclui `scripts/`, então copiei só `scripts/minimal-runtime.php` do mesmo commit) e rodei `composer install --no-dev`. Resultado:
  - `installed.json` com `dev=false` e `dev-package-names=[]`;
  - 18 pacotes, entre eles 13 GouveaTech estáveis, com DataGrid `v0.1.1` em `a0c00ea`;
  - `gouveatech/i18n` ausente;
  - `minimal-runtime.php`: "Runtime-only autoload and stylesheet bundle passed for 9 classes", com Console e Generators ausentes;
  - `composer audit --locked --no-dev` sem advisories.

  A observação da P1 (o script acusa Console num checkout instalado com dev) é o comportamento correto do script, não defeito.
- **`composer consumer`:** o Admin candidato entra por path como pacote sob teste e todas as dependências vêm do Packagist. São 20 pacotes, o DataGrid confere com `a0c00ea` e o I18n não é instalado. Nos autoloads padrão e `--classmap-authoritative`:
  - listagem 200, criação 303, replay 409, detalhe 200;
  - locale legado, en-US e pt-BR corretos;
  - confirmação padrão localizada e personalizada literal;
  - a matriz de segurança descrita acima.

## Navegador real

`composer browser` com Chrome `159.0.8154.113`:
- temas claro e escuro × 1920, 1440, 1366, 1280, 1024, 768, 390 e 320 px (16 combinações);
- rotas legado, en-US e pt-BR;
- teclado e foco visível (sequência de 29 passos);
- CRUD e fluxo completo sem JavaScript: login, detalhe, formulário inválido, edição e exclusão;
- eventos de rede e console verificados em cada navegação, incluindo CSP.

Resultado: zero falhas, com as verificações novas de layout localizado e da ação destrutiva pt-BR incluídas. Dados exclusivamente sintéticos.

## Qualidade

| Verificação | Resultado |
|---|---|
| `composer validate --strict` | válido |
| `composer lint` | 57 arquivos |
| `composer test` | 70 testes, 9.017 asserções, sem skip, warning ou risky (`--fail-on-*`) |
| `composer analyse` | PHPStan nível máximo, sem baseline, sem erros |
| `composer audit --locked` | sem advisories |
| `composer consumer` e `composer browser` | aprovados |
| Code Audit `scan --changed` | 0 achados |
| `git-meta origin/main..HEAD` | 0 achados |

## Commits e CI

| Commit | Conteúdo | CI |
|---|---|---|
| `25b24287790f58b66695431f155e56345668f32e` | `test(admin): add independent P2 probes for the DataGrid locale integration`: teste novo, consumidor, Chrome e CHANGELOG | `Admin P1 CI` 52019898247: 17/17 sucesso. `Published package regression` 52019898350: 16/16 sucesso. `Stable release` 52020048013: sucesso sem publicar (a guarda do `release.yml` encerra porque `v0.1.0` já existe; nenhuma tag ou Release nova foi criada, conferido pela API) |
| commit `docs(mission)` seguinte | Este relatório e a atualização documental do 087 | CI do commit documental registrada no relato final da missão |

A matriz da CI cobre:
- PHP 8.1 a 8.5 em Ubuntu e Windows;
- Chrome real em Ubuntu e Windows;
- runtime mínimo `--no-dev`, consumidor Composer, Code Audit e git-meta.

Autor e committer: Angelo Gouvea. Push normal (fast-forward), sem force push.

- **SHA funcional aprovado:** `25b24287790f58b66695431f155e56345668f32e`. O código de runtime é idêntico ao do `c94c809`.
- **SHA documental final:** o commit que contém este relatório (filho de `25b2428`).

## Restrições respeitadas

- Nenhuma tag, GitHub Release ou versão Packagist.
- DataGrid, Framework e Skeleton intocados; nenhum deploy; nenhum teste manual pedido ao proprietário.
- Temporários próprios removidos e reservas liberadas.
- A publicação é a GT-FRAMEWORK-089-ADMIN-I18N-P3-P4 (27/12/2026).
