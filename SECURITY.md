# Segurança

## Reporte responsável

Use o canal privado de segurança do repositório GitHub `gouveatech/admin`. Não inclua credenciais, tokens, dados de clientes ou dumps em issues públicas.

## Controles

- Caminhos, rotas, nomes e configurações são tipados e validados; redirects aceitam apenas caminhos internos.
- A identidade vem de `AdminContextResolverInterface`; dados submetidos não escolhem principal, permissões nem tenant.
- Admin reaplica Authorization no servidor. Ocultar um item não protege uma rota.
- O escopo tenant precisa de associação confirmada. Exceção, membership ausente ou autorização indisponível negam acesso.
- Forms e ações mutáveis usam POST e CSRF. Exclusão exige confirmação separada e não é executada por GET.
- Após validar o CSRF, cada POST mutável consome o token uma vez. Reenvios são recusados sem executar nada, com `409` nos formulários e na exclusão e `400` nas ações da grade; formulários inválidos mantêm o token para permitir correção.
- Campos enviados passam pelo Form Builder; o repositório recebe `ValidatedData`, não o corpo arbitrário do navegador.
- Renderização de texto e atributos usa UI. Componentes customizados que retornam `TrustedHtml` pertencem ao código confiável do consumidor.
- Mensagens de falha não expõem exceções internas. CSS e documentos usam política CSP compatível com recursos externos. O módulo opcional de progresso é same-origin, externo e pode ser desativado sem afetar os fluxos essenciais.
- Depois de um POST que pode ter alterado dados, as páginas de falha pedem a conferência do estado atual em vez de sugerir a repetição. Exceções do handler de uma ação respondem `500` genérico e não se confundem com a recusa `400` anterior à execução.
- `make:crud` rejeita identificadores e caminhos inseguros; ProjectWriter protege escrita fora do projeto, symlinks e sobrescrita.

## Responsabilidades do consumidor

O consumidor deve autenticar antes de montar o kernel, fornecer providers confiáveis, limitar toda consulta e mutação ao escopo de tenant, validar regras de negócio e implementar gravações atômicas. O guard padrão exige uma sessão PHP ativa cujo handler ofereça locking compartilhado (o handler `files` padrão oferece; a P2 provou com dois processos PHP que o mesmo token é aceito uma única vez); aplicações com outro mecanismo ou sem esse locking devem injetar um `AdminPostReplayGuardInterface` cuja operação `consume()` seja atômica entre os workers. A aplicação também deve proteger a rota de assets e escolher uma política CSP adequada ao restante do produto.

Consulte [THREAT-MODEL.md](THREAT-MODEL.md) e [guia multitenant](docs/multitenant.md). A CI mede comportamento instrumental e não representa certificação WCAG nem substitui auditoria de segurança da aplicação.

## Auditoria P2

A auditoria independente GT-FRAMEWORK-082 corrigiu a dupla decodificação de ids (um id codificado podia abrir, editar ou excluir outro registro), o bloqueio da sessão pelo guard de replay após 4096 POSTs e outros defeitos descritos no [relatório da auditoria](https://github.com/gouveatech/admin/blob/main/docs/mission/GT-FRAMEWORK-082-ADMIN-P2.md). Edição concorrente com leitura antiga continua responsabilidade da aplicação (`docs/resource.md`).

Para a versão 0.1.1, a auditoria GT-FRAMEWORK-088B verificou o resultado das ações personalizadas: exceções do handler que apareciam como requisição recusada e mensagens que incentivavam repetir uma operação talvez já aplicada foram corrigidas. O [relatório](https://github.com/gouveatech/admin/blob/main/docs/mission/GT-FRAMEWORK-088B-ADMIN-ACTION-RESULT-P2.md) lista os cenários de CSRF, replay, tenant, permissão e concorrência provados.
