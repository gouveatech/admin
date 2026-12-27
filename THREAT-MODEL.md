# Threat model

## Ativos

- Registros administrativos e dados de tenant.
- Identidade, permissões e membership fornecidos pela aplicação.
- Integridade das mutações CRUD.
- Tokens CSRF, rotas de painel e assets.

## Atores e entradas não confiáveis

Usuários autenticados sem permissão, usuários de outro tenant, visitantes sem sessão, atacantes remotos e clientes que enviam requisições adulteradas. Entradas incluem path, ID, query, ordenação, filtros, formulários, tokens, seleções do DataGrid, labels/configurações e nomes do gerador CLI.

## Limites de confiança

O resolver da aplicação fornece principal e tenant confiáveis. Authorization e membership decidem permissões. O kernel protege o fluxo HTTP e revalida registros. O repositório da aplicação controla SQL, schema e mutações; é um limite de confiança explícito. Componentes customizados e `TrustedHtml` também são código confiável.

## Abusos considerados

- Acesso direto por URL a registro de outro tenant.
- Filtros ou dados de formulário tentando atribuir tenant ou permissão.
- POST sem CSRF, token inválido, replay de token já consumido ou método GET para exclusão.
- XSS em labels, dados, mensagens e breadcrumbs.
- Falha ou exceção do serviço de autorização.
- Busca e grade que tentam revelar registros fora do contexto.
- Traversal, symlink, sobrescrita e namespace malicioso em `make:crud`.

## Mitigações e evidências

Authorization fail-closed e membership explícito; queries e contagens do demo SQLite com tenant obrigatório; teste de tentativas cruzadas por listagem, busca, URL, formulário e ação; POST/CSRF e consumo atômico do token antes da mutação; validação de configuração; escaping da UI; ProjectWriter sem overwrite; testes unitários, integração e Chrome real em dois tenants sintéticos.

## Risco residual

Admin não pode tornar seguro um repositório consumidor que ignore o contexto ou execute mutações antes de aplicar o filtro. O guard nativo requer sessão PHP ativa com locking compartilhado entre workers; outro backend deve fornecer consumo atômico e compartilhado. O token de uso único impede repetir o mesmo envio, mas um novo token permite uma nova execução: ações que falham depois de um efeito parcial precisam de transação ou idempotência na aplicação. CSRF de uso único não é controle de concorrência otimista: perda de atualização entre dois administradores é tratada pela aplicação com versão no registro. Ids são decodificados uma vez por segmento, o que fecha a confusão entre ids codificados e decodificados. Autorização de negócio mais fina, rate limits, logs de auditoria e controles de deployment pertencem à aplicação. A auditoria independente GT-FRAMEWORK-082 revisou esses limites e acrescentou as regressões correspondentes.
