# GT-FRAMEWORK-088B-ADMIN-ACTION-RESULT-P2 — Auditoria independente do resultado das ações

> **Retomada**
> Feito e provado: contrato 409/303/500 auditado; 3 defeitos corrigidos em `9a2729d`, CI 17/17 e regressão publicada 16/16.
> Decisões fechadas: só `false` estrito é 409; `AccessDeniedException` do handler continua 404; replay de ação da grade continua 400; sem transação genérica no Admin.
> Bloqueio: nenhum. Próximo passo: GT-FRAMEWORK-089-ADMIN-I18N-P3-P4 (release 0.1.1), ainda não iniciada.

## Veredito

**P2 APROVADA**, após correção. Nenhum defeito material aberto. Nada foi publicado: sem tag, Release ou Packagist.

## Baseline

| Item | Valor |
|---|---|
| Baseline anterior | `b08ac8984fe763e9d1293b04b962e5569d9fdd46` |
| Implementação P1 | `57d568ca56f03471bd7611a3970bf49d954964bb` |
| HEAD entregue pela P1 | `fbdf2b27982cf947d9046d01637ae5d19f592b9f`, local igual ao remoto e árvore limpa |
| DataGrid | `v0.1.1`, `a0c00ea7a14210ca157b71f8dff27c4309f7a483`, sem alteração |
| **SHA funcional aprovado** | `9a2729d786d39f18bff17012e9279c4d1e51b7a1` |
| SHA documental final | o commit deste relatório; um arquivo não pode conter o próprio SHA, que consta na entrega |

## Contratos auditados

`ActionDispatcher` chama o handler em um único ponto, depois de CSRF, confirmação, seleção, recarga e autorização. `ActionResult::value` guarda o retorno sem conversão, e o kernel compara com `=== false`.

| Situação | HTTP | Execuções |
|---|---:|---:|
| `false` | 409 | 1 |
| `true`, `null`, `void`, `0`, `0.0`, `"0"`, `""`, `"false"`, `[]`, `[false]`, objetos, `ActionResult` com `false` interno, closure | 303 | 1 |
| Qualquer exceção do handler, exceto a linha seguinte | 500 genérico | 1 |
| `AccessDeniedException` do Admin lançada pelo handler | 404 | 1 |
| Recusa anterior ao handler | 400 | 0 |

A tabela foi verificada em ações individuais e em lote, destrutivas e não destrutivas; os retornos, também com locale omitido, en-US e pt-BR.

## Defeitos encontrados e corrigidos

As sondas foram escritas e executadas antes da correção; os três defeitos foram reproduzidos.

| # | Gravidade | Defeito | Causa raiz | Correção |
|---|---|---|---|---|
| D1 | Média | `InvalidArgumentException` ou `InvalidGridStateException` lançada pelo handler respondia 400 "não pôde ser validada", mesmo depois de uma mutação | O kernel captura esses tipos em volta de toda a chamada, sem separar a recusa do DataGrid da falha da aplicação. Anterior à 088A | `AdminGridFactory` converte a exceção do handler em outro tipo, preservando a original em `previous`; ela segue o 500 genérico |
| D2 | Média | 409, 500 e replay 400 sugeriam "tente novamente", embora a operação pudesse ter sido aplicada em parte ou, no replay, por inteiro | Texto único para falhas anteriores e posteriores à execução | As páginas avisam do possível efeito e pedem a conferência do estado atual. As falhas genéricas de outros POSTs, como criação e edição, tinham o mesmo risco e receberam o mesmo cuidado, sem mudar o status. As leituras mantêm o texto |
| D3 | Baixa | `SECURITY.md` dizia que todo reenvio recebe 409; ações da grade respondem 400. O relatório 088A não tinha a CI do HEAD documental | Documentação desatualizada | Texto corrigido e adendo datado na 088A, sem alterar a evidência original |

## Efeitos parciais

O 409 não implica rollback. A sonda altera um registro de um lote, retorna `false` e confirma que a alteração permanece, que a página avisa disso e que o handler não roda de novo. O Admin não promete atomicidade: `docs/resource.md` orienta a desfazer a transação da aplicação antes de retornar `false`.

## Replay e idempotência

- O token é consumido antes do handler, com qualquer resultado. O mesmo token recebe 400 e zero execuções adicionais após `true`, `false` ou exceção.
- Um token novo é uma nova submissão legítima e executa novamente. A documentação agora diz que o token não torna a operação idempotente.
- Concorrência: três processos PHP, com kernel completo e sessão nativa compartilhada, enviam o mesmo token. Um executa e dois recebem 400, nos casos `true`, `false` e exceção.
- CSRF inválido ou emitido para outra sessão não chega ao handler.

## Segurança, multitenancy e i18n

26 cenários de recusa, cada um nos três modos de locale, com handler que retornaria `false`: zero execuções e os dois tenants intactos.

- 400: CSRF ausente, inválido, em array ou de outra sessão; registro de outro tenant, inexistente, manipulado, em array ou ausente; ação desconhecida, em array ou de outra grade; confirmação ausente ou não literal; permissão da ação ou de um registro negada; lote com id forjado, índice fora da página, vazio ou com registro negado.
- 403: listagem negada, associação revogada ou tenant ausente. 401: anônimo. 405: PUT. GET com parâmetros de ação responde 200 e não executa.
- A página 409 escapa a configuração e não revela token, registro, corpo enviado nem exceção.
- As suítes das missões 087 e 088 passaram sem alteração.

## Compatibilidade

- `false` passa a indicar falha, como documentado na P1.
- **Novo nesta P2:** handlers que lançavam `InvalidArgumentException` para recusar a operação recebiam 400 e passam a receber 500. Devem retornar `false`. Registrado em `CHANGELOG.md` e `docs/resource.md`.
- As assinaturas públicas de `ResourceActionDefinition` e do DataGrid não mudaram.

## Qualidade

| Verificação | Resultado |
|---|---|
| PHPUnit, PHP 8.5.13 e 8.1.25 locais | 130 testes, 10.252 asserções (eram 75 e 9.053), sem falhas, skips, warnings ou risky |
| PHPStan máximo | zero erros, sem baseline |
| `composer validate --strict`, lint, `audit --locked` | válido, 60 arquivos, sem advisories |
| Chrome 159 real | 85 verificações, zero falhas |
| Consumidor Composer | 20 pacotes públicos estáveis, autoload padrão e autoritativo, sem require-dev |
| Runtime mínimo | 533 classes no mapa autoritativo, 9 classes verificadas, audit limpo |
| Code Audit e git-meta | zero achados |

**Chrome:** 409 com e sem JavaScript; página 409 medida em 1920, 1440, 1366, 1280, 1024, 768, 390 e 320 px, nos temas claro e escuro; recarga real reenviando o POST e recebendo 400; confirmações, CSP, CRUD e tenants. No duplo clique o Chrome emitiu um único POST, portanto esse caso não prova concorrência; a prova é a corrida entre processos.

**Consumidor:** nas três grades, falha parcial com `false` responde 409 e com exceção responde 500; o replay responde 400, com uma única execução. O Admin foi instalado a partir desta árvore: isto não é homologação pública do novo Admin.

## CI

| Commit | `Admin P1 CI` | `Published package regression` |
|---|---|---|
| `fbdf2b2` (HEAD da P1) | [52106333416](https://github.com/gouveatech/admin/actions/runs/52106333416), 17/17 | [52106333625](https://github.com/gouveatech/admin/actions/runs/52106333625), 16/16 |
| `9a2729d` (funcional aprovado) | [52109234710](https://github.com/gouveatech/admin/actions/runs/52109234710), 17/17 | [52109234773](https://github.com/gouveatech/admin/actions/runs/52109234773), 16/16 |

A matriz cobre PHP 8.1 a 8.5 em Ubuntu e Windows, Chrome nos dois sistemas, runtime mínimo, consumidor, Code Audit e git-meta. A regressão publicada testa o Admin 0.1.0 do Packagist, não esta correção. O workflow `Stable release` também roda a cada push e encerra sem publicar.

## Limitações

- Rollback e idempotência de negócio cabem à aplicação.
- O DataGrid usa a mesma exceção para CSRF inválido e replay, então a página 400 é comum aos dois casos.
- O kernel não registra exceções em log; a aplicação deve registrá-las no handler.
- As páginas de erro do Admin são em pt-BR fixo, como já aceito na 088.
- As medições no Chrome são instrumentais e não constituem certificação WCAG.
