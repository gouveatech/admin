# Autorização

Admin não define papéis. O consumidor fornece `AuthorizationManagerInterface`, principals e permissões com os nomes do próprio produto.

`AdminAuthorization` executa a decisão para painel, busca, menu, recurso, operação, registro e ações. Falhas e exceções do manager negam. Um menu oculto é apenas apresentação: cada rota verifica a permissão no servidor.

`AdminContextResolverInterface` recebe a requisição e retorna `AdminRequestContext` baseado na autenticação da aplicação ou `null`. Não trate `AuthorizationPrincipal` como permissão; o manager ainda precisa decidir cada `PermissionName`.

Para recurso tenant-scoped, injete um `TenantMembershipProviderInterface` e use `AuthorizationTenantMode::STRICT_MULTITENANT`. Sem tenant confiável ou membership positivo, a consulta não deve continuar. A aplicação deve filtrar também as queries do repositório.

`examples/support/DemoAccess.php` demonstra providers para identidades fictícias. Seus nomes e decisões não devem ser copiados como política de produção.
