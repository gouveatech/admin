# GT-FRAMEWORK-087-ADMIN-I18N-P1 — Integração de locale do DataGrid

> **Retomada**
> A integração foi corrigida e o consumidor público verificou DataGrid v0.1.1, fonte/dist e ambos os autoloads.
> `GridDefinition::$locale` pertence à definição; confirmação omitida é padrão localizado; texto explícito permanece literal.
> O commit funcional `df8d21e731c6ff88b81cbeb63a37ffbcf481024b` e o commit de relatório/regressão `7c6e6d02b134b91af8245020641cb3050008828b` passaram em 17/17; a regressão Packagist também passou.
> A CI final do commit documental `c94c80940c2dded0ff47e46f41e2529bc43254c4` também passou: `Admin P1 CI` 52016764757 em 17/17 e regressão Packagist 52016764674 em 16/16 (registro conferido pela API do GitHub na auditoria GT-FRAMEWORK-088).
> Próximo passo: auditoria independente P2 (GT-FRAMEWORK-088). A versão Admin 0.1.1 ainda não foi publicada nesta P1.

## Veredito

**P1 implementada; CI integral final aprovada** (`c94c809`, run 52016764757, 17/17 — atualização documental registrada na GT-FRAMEWORK-088). A versão publicada do Admin continua `0.1.0`; esta missão não cria tag, release, versão Packagist do Admin nem deploy.

## Escopo e causa

- Repositório: `gouveatech/admin`, branch `main`.
- Base local e remota confirmada antes das alterações: `ab2cb76086c0d0c67ae84bf708405df73e92cb86`.
- DataGrid público requerido: `^0.1.1`, tag/código publicado em `a0c00ea7a14210ca157b71f8dff27c4309f7a483`.
- Os relatórios DataGrid 085/086 registraram que Admin 0.1.0 descartava o locale ao reconstruir `GridDefinition` e encaminhava o rótulo inglês legado da confirmação como texto explícito.
- Reproduzi a integração antes da correção: as regressões novas falharam nos locales e no tratamento do padrão; o teste de autorização anterior continuou passando.

## Correções

- `AdminGridFactory` passa o locale original ao último argumento de `GridDefinition` e envia `null` ao `GridAction` quando o rótulo de confirmação não foi definido.
- `ResourceActionDefinition::$confirmationLabel` continua `public readonly string`, com o valor legado `Confirm this action` quando omitido. O argumento aceita `null` e um indicador explícito distingue omissão de um texto informado igual ao legado.
- A dependência runtime DataGrid mudou de `^0.1.0` para `^0.1.1`. Não foi adicionada dependência runtime de `gouveatech/i18n`.
- O demo sintético possui grids sem locale, `en-US` e `pt-BR` no mesmo painel. O tamanho padrão de página permaneceu 20; paginação reduzida é solicitada no próprio teste.
- README, CHANGELOG, instalação e Resource distinguem o snapshot desta missão da versão Admin 0.1.0 publicada.

## Regressões

- Locale padrão legado e `en-US` renderizam inglês; `pt-BR` renderiza português. Grids alternados e repetidos não compartilham estado.
- Query `locale` não troca a definição. POST com locale adulterado permanece submetido à definição do servidor.
- Confirmação destrutiva omitida e bulk recebem o padrão do DataGrid; o texto inglês legado explicitamente informado e outro texto customizado permanecem literais.
- POST destrutivo sem confirmação retorna 400 e não altera o registro; POST autorizado e confirmado individual e em lote retorna 303 e altera apenas os registros sintéticos selecionados.
- Permissão, isolamento por tenant, CSRF, busca, filtro, paginação e escaping de HTML seguem cobertos. A suíte anterior de P2 continua no conjunto integral.

## Homologação do consumidor Composer

`composer consumer` instalou em diretório descartável o candidato Admin por path como pacote sob teste; todas as dependências, inclusive DataGrid, foram resolvidas pelo Packagist. O consumer não declarou repositório para DataGrid, alias, versão dev ou override manual.

- 20 pacotes resolvidos, todos os pacotes de runtime GouveaTech em versões estáveis. `gouveatech/i18n` não foi instalado.
- DataGrid `v0.1.1`; `source.reference` e `dist.reference`: `a0c00ea7a14210ca157b71f8dff27c4309f7a483`.
- Autoload Composer padrão e `--classmap-authoritative` passaram nos mesmos requests de listagem, criação, replay, detalhe, três locales e confirmações.
- Em ambos: listagem 200, criação 303, repetição 409, detalhe 200; locale legado/en-US/pt-BR, confirmação padrão localizada e confirmação customizada foram verificadas.

## Qualidade local

- `composer validate --strict`: passou.
- `composer lint`: passou, 56 arquivos PHP.
- `composer test`: 52 testes, 8.837 assertions, sem skips, warnings ou risky tests.
- `composer analyse`: PHPStan máximo, sem erros.
- `composer audit --locked`: nenhum advisory.
- `composer browser`: Chrome `159.0.8154.113`, 16 combinações de viewport e tema; rotas legado, en-US e pt-BR verificadas; CRUD e fallback completo sem JavaScript passaram. Dados exclusivamente sintéticos em SQLite temporário.
- `composer consumer`: passou nos dois modos de autoload descritos acima.
- A chamada local direta `composer minimal-runtime` foi feita no checkout com `require-dev` instalado e corretamente detectou Console nesse `vendor`. O job CI de runtime mínimo instala `--no-dev` antes da mesma verificação; a homologação local equivalente do consumer sem `require-dev` passou.
- Code Audit `scan --changed`: zero achados. Git metadata do commit funcional: zero achados.

## Commits, CI e limites

- Commit funcional/documental: `df8d21e731c6ff88b81cbeb63a37ffbcf481024b` (`fix(admin): preserve DataGrid locale integration`), autor e committer Angelo Gouvea, push fast-forward para `main` concluído.
- CI `Admin P1 CI`: run `52015738151`, concluído com sucesso, **17/17 jobs** — PHP 8.1–8.5 em Ubuntu/Windows, Chrome real Ubuntu/Windows, runtime mínimo e Code Audit/git-meta.
- Workflow `Published package regression`: run `52015738149`, concluído com sucesso; testou o Admin 0.1.0 já publicado sem mudar o artefato.
- O commit `7c6e6d02b134b91af8245020641cb3050008828b` contém a regressão autorizada com locale adulterado em POST e este relatório; CI `52016351602` concluiu **17/17 jobs**. A regressão Packagist `52016351734` também concluiu com sucesso.
- O commit documental final `c94c80940c2dded0ff47e46f41e2529bc43254c4` (`docs(mission): record final Admin locale CI`) concluiu `Admin P1 CI` run `52016764757` com **17/17 jobs** e `Published package regression` run `52016764674` com 16/16 jobs. Esta linha foi acrescentada na auditoria GT-FRAMEWORK-088 a partir da API pública do GitHub; os registros anteriores foram preservados.
- A conexão `git fetch` do ambiente falhou pelo proxy do sandbox; o GitHub API confirmou `main` em `ab2cb760` antes do commit e em `df8d21e` depois do push. Não houve force push.
- Não foi publicada uma versão Admin que inclua estas alterações; consumidores que ainda instalam Admin 0.1.0 continuam recebendo o contrato já publicado. O browser test foi local com Chrome real e CI deve confirmar Ubuntu/Windows.

## Próximo marco

A CI final foi confirmada (ver acima). A auditoria independente P2 é a GT-FRAMEWORK-088; a publicação do Admin requer sua fase própria (GT-FRAMEWORK-089) e esta P1 não a antecipa.
