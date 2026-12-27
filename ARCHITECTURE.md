# Arquitetura

## Limites

`AdminKernel` recebe requisições PSR-7 e compõe `AdminLayout`, `AdminGridFactory`, `FormProcessor`, `FormRenderer`, `DashboardRenderer` e `CsrfProtector`. A aplicação integra o handler ao router que já usa. Admin não inicializa autenticação nem escolhe a persistência.

`AdminPanelDefinition` configura título, marca, rota base, modo de tema, grupos de navegação, busca, dashboard, stylesheet e componentes opcionais. `ResourceDefinition` liga uma rota a campos declarados, uma grade, formulários, permissões da aplicação, escopo, ações e `ResourceRepositoryInterface`.

## Fluxo de uma requisição

1. O kernel valida e normaliza o caminho e resolve `AdminRequestContext` a partir da identidade autenticada da aplicação.
2. As permissões de dashboard, menu, busca, recurso, operação e ação são consultadas no Authorization. Uma exceção ou falha do manager nega acesso.
3. O DataGrid recebe fonte paginada e escopada pelo contexto confiável. Ações são POST, verificam CSRF, consomem o token uma vez, recarregam registros e reaplicam autorização.
4. Form Builder valida os campos e CSRF antes de entregar `ValidatedData` ao repositório. Admin consome o token validado antes da mutação para recusar replay; a tela não aceita tenant ou permissão como autoridade.
5. Mutações bem-sucedidas respondem com `303` para seguir Post/Redirect/Get. Exclusão só ocorre em POST com CSRF e confirmação explícita. Uma ação cujo handler retorna `false` responde `409`, e uma exceção do handler responde `500`; nenhum dos dois implica rollback (veja `docs/resource.md`).
6. UI escapa texto e atributos; Admin retorna documentos HTML com CSS externo e sem script inline.

## Persistência e tenancy

O pacote não define schema nem ORM. O repositório deve filtrar `page`, contagens, busca e `find` pelo tenant de `AdminRequestContext`. `create`, `update`, `delete` e ações customizadas devem executar mutações atômicas já limitadas ao tenant e à identidade do registro. Não basta filtrar a tela ou conferir o tenant depois de uma mutação.

No escopo tenant, `AdminAuthorization` exige `TenantMembershipProviderInterface`, um tenant confiável e associação positiva. Contexto ausente, membership falso ou exceção falham fechado. Recursos globais usam escopo global, sem tenant implícito.

`NativeSessionAdminPostReplayGuard` registra o token validado e consumido por até 24 horas. O kernel o cria com o próprio `CsrfProtector`: um token que o protector já não aceita (expirado ou removido do armazenamento limitado) não pode ser reapresentado e é esquecido, então o conjunto retido fica do tamanho do armazenamento CSRF e uma sessão movimentada não é bloqueada. Sem protector, o guard retém até 4096 tokens e, cheio, recusa novos POSTs (falha fechada). Para impedir corrida entre workers, o handler da sessão precisa oferecer locking compartilhado; aplicações sem esse recurso devem injetar um `AdminPostReplayGuardInterface` com consumo atômico. Tokens CSRF inválidos e formulários com erros não são consumidos, para permitir correção do formulário.

## CSS e CSP

`AdminStylesheet::contents()` compõe as folhas distribuídas pelos pacotes UI, Form Builder, DataGrid e Dashboards e a folha do Admin em ordem determinística. O consumidor serve o resultado em uma rota estática própria (o demo usa `/assets/gouveatech/admin/admin.css`). O pacote não insere CSS inline.

`progressiveScriptHref` é opcional. Quando configurado, `AdminLayout` referencia um módulo ES same-origin fornecido por `AdminLoadingModule::contents()`, que anuncia visualmente o envio de formulários mutáveis. A tela não depende dele e não emite JavaScript inline. A política do demo usa `script-src 'self'`; consumidores que não configurarem o módulo podem omitir a diretiva de script.

## Extensão

Composição por providers e interfaces permite substituir dashboard, busca, resolução de contexto e componentes. `make:crud` integra opcionalmente os contratos públicos de Console e Generators; essas dependências só são necessárias para registrar e executar o comando. Seus arquivos são um ponto inicial e continuam ejetáveis. A aplicação mantém as regras e a persistência.

## Compatibilidade

A superfície pública pretendida está em `src/`. Integrações adicionais com Core, MVC, DataLayer, Multitenant, Assets ou UI Live não são impostas onde o Admin não precisa delas. Não há estado global de autorização mutável no pacote.

## Rotas e identificadores

O kernel divide o caminho bruto da requisição em segmentos e decodifica cada segmento uma única vez; todo link e redirect do Admin codifica o id com `rawurlencode`. Assim um id como `a%41` nunca é lido como `aA`. `AdminRecord::isValidId()` define o contrato do id: até 128 bytes, sem caracteres de controle, sem `/` ou `\`, diferente de `.`, `..` e `new` (segmento reservado da criação). A rota `search` logo abaixo da base do painel é reservada para a busca global, e o kernel recusa recurso que a sombreie ou item de navegação que aponte para recurso não registrado.

A listagem acrescenta a coluna reservada `gt-admin-record` com links "Ver", "Editar" e "Excluir" por registro; cada link só aparece quando a permissão atual permite a operação, e a rota confere a permissão de novo. Ids de coluna iniciados por `gt-admin` são reservados.
