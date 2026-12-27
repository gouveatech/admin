# GT-FRAMEWORK-088A-ADMIN-ACTION-RESULT-P1 — Resultado das ações

> **Retomada**
> A regressão foi reproduzida no baseline: `false` recebia 303; a correção estrita agora retorna 409. A suíte local tem 75 testes/9.053 asserções, e Chrome e consumidor passaram.
> Contrato fechado: só `ActionResult::value === false` indica falha; `true`, `null`/`void` e todos os demais valores continuam com 303. O handler não é reexecutado.
> CI do commit funcional e regressão do pacote publicado verdes: 17/17 e 16/16; a alteração posterior é somente deste relatório.
> Bloqueio: nenhum. Próximo marco: auditoria independente P2 da missão 088B.

## Veredito

**P1 funcional implementada e homologada; CI pública do commit funcional verde.**

O Admin agora captura o `ActionResult` do DataGrid. Quando `value` é exatamente `false`, responde HTTP 409 com mensagem genérica e segura. Qualquer outro retorno mantém o redirecionamento 303. Não houve alteração no DataGrid nem no contrato de `ResourceActionDefinition` além da documentação do retorno.

## Baseline e causa

| Item | Valor |
|---|---|
| Repositório | `gouveatech/admin`, branch `main` |
| HEAD documental P2 | `b08ac8984fe763e9d1293b04b962e5569d9fdd46` |
| SHA funcional aprovado | `25b24287790f58b66695431f155e56345668f32e` |
| DataGrid público | `^0.1.1`, `ActionResult` com `actionId`, `recordIds` e `value` |

`AdminKernel::resourceIndex()` chamava `DataGrid::handleAction()` sem guardar o resultado e sempre respondia 303 depois da execução. Assim, um handler que devolvia `false` parecia bem-sucedido. O teste de regressão foi criado e executado antes da correção: falhou no assert do status com **303 recebido, 409 esperado**. Após a alteração, passou.

## Contrato HTTP

| Resultado ou condição | Status | Handler executado |
|---|---:|---:|
| Handler retorna `false` | 409 | uma vez |
| Handler retorna `true`, `null`, `void`, `0`, `''`, `[]` ou outro valor | 303 | uma vez |
| Exceção inesperada do handler | 500 genérico | uma vez |
| CSRF ausente/inválido, replay, id fora do tenant, confirmação destrutiva ausente | 400 | não |
| Permissão negada para abrir o recurso | 403 | não |
| Permissão da ação negada depois de abrir o recurso | 400 | não |

A resposta 409 não revela valores do handler. Nenhuma chamada adicional é feita. O Admin não desfaz mutações que o handler possa ter realizado antes de devolver `false`; atomicidade e rollback continuam a cargo da aplicação.

### Compatibilidade

Handlers `void`, que retornam `null`, continuam bem-sucedidos. `true` e todos os demais valores mistos também mantêm 303. Um consumidor que usava `false` como sentinela de sucesso passa a receber 409 e deve retornar outro valor para indicar conclusão. Exceções genéricas preservam o caminho 500 já existente.

## Regressões e homologação local

- Novo `AdminActionResultRegressionTest`: retorno individual `false`; `true`, `null`, `void`, `0`, string vazia, array vazio e texto; retorno `false` em lote; ação destrutiva confirmada; CSRF, replay, permissão da rota e permissão específica da ação, tenant; número de chamadas; ausência de mutação; exceção inesperada.
- A suíte anterior de 70 testes mais as 5 novas passou: **75 testes, 9.053 asserções**, sem skips, warnings ou testes arriscados.
- Chrome real em Windows: **80 verificações, zero falhas**. Inclui formulário sem JavaScript que recebeu 409 na ação `false`, confirmou a mensagem segura e conferiu que o registro sintético não mudou; os fluxos existentes CRUD, locale, confirmação destrutiva, CSP e layout também passaram.
- Consumidor Composer isolado: 20 pacotes, dependências estáveis públicas, autoload padrão e classmap autoritativo. O Admin candidate é carregado localmente para testar a mudança ainda não publicada. Em ambos os modos, a ação `false` respondeu 409 sem mutação; CSRF, replay, tenant, permissão, locale e ação destrutiva permaneceram conforme o contrato.
- Runtime mínimo em cópia temporária sem `require-dev`: 18 dependências runtime instaladas, classmap autoritativo com 533 classes, nove classes Admin verificadas, integrações opcionais Console/Generators ausentes e `composer audit --no-dev --locked` sem advisories. A cópia foi removida.

## Qualidade local

| Verificação | Resultado |
|---|---|
| `composer validate --strict` | válido |
| `composer lint` | 58 arquivos |
| `composer test` | 75 testes, 9.053 asserções |
| `composer analyse` | PHPStan máximo, sem erros e sem baseline |
| `composer audit --locked` | sem advisories |
| `composer browser` | Chrome real, 80 verificações, zero falhas |
| `composer consumer` | aprovado em autoload padrão e autoritativo |
| runtime sem dev | aprovado; classmap autoritativo e audit limpo |
| Code Audit `scan --changed` | zero achados |
| git-guard | hooks commit-msg, pre-commit e pre-push ativos |

## CI e Git

A CI pública tem matriz PHP 8.1–8.5 em Ubuntu/Windows, Chrome real em ambos os sistemas, runtime sem dev em PHP 8.1 e 8.5, consumidor mínimo, Code Audit e git-meta. Ambas as workflows do push funcional foram consultadas pela API e completaram todos os jobs.

| Item | SHA/resultado |
|---|---|
| SHA funcional aprovado herdado | `25b24287790f58b66695431f155e56345668f32e` |
| Commit funcional e relatório inicial | `57d568ca56f03471bd7611a3970bf49d954964bb` |
| `Admin P1 CI` | [52105739203](https://github.com/gouveatech/admin/actions/runs/52105739203) — 17/17 sucesso |
| `Published package regression` | [52105739273](https://github.com/gouveatech/admin/actions/runs/52105739273) — 16/16 sucesso |
| Commit documental final | este relatório, em commit somente documental após `57d568c`; SHA do HEAD final na entrega |
| Tag, GitHub Release e Packagist | não iniciados, fora desta P1 |

### Adendo da auditoria P2 (GT-FRAMEWORK-088B, 27/12/2026)

O HEAD documental desta P1 é `fbdf2b27982cf947d9046d01637ae5d19f592b9f`. As execuções abaixo terminaram depois da redação do relatório e foram conferidas pela API do GitHub. O restante do texto foi mantido como evidência histórica.

| Workflow no HEAD documental | Resultado |
|---|---|
| `Admin P1 CI` | [52106333416](https://github.com/gouveatech/admin/actions/runs/52106333416) — sucesso |
| `Published package regression` | [52106333625](https://github.com/gouveatech/admin/actions/runs/52106333625) — sucesso |

A P2 alterou dois pontos descritos aqui: `InvalidArgumentException` lançada pelo handler respondia 400, e não 500 como a tabela indicava para exceções inesperadas; e as mensagens deixaram de sugerir nova tentativa. Veja `GT-FRAMEWORK-088B-ADMIN-ACTION-RESULT-P2.md`.

## Limitações

- As execuções locais foram feitas em Windows com PHP 8.5.13; a matriz completa PHP 8.1–8.5 e Ubuntu será provada pela CI.
- Não há garantia de rollback automático de efeitos anteriores ao `false`.
- Nenhuma tag, release, cadastro Packagist, alteração em outro repositório ou produção foi feita.
