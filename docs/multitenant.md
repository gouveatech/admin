# Multitenant

O tenant é resolvido no backend a partir da sessão e da aplicação. Admin não lê tenant do corpo, query, hidden field, route ou estado do DataGrid como autoridade.

Para recursos `TENANT_SCOPED`:

- `AdminAuthorization` exige `TenantMembershipProviderInterface` e valida o principal contra o tenant confiável.
- `AdminGridDataSource` fornece página, contagem e registros limitados pelo contexto.
- `find`, `update`, `delete` e callbacks devem consultar e mutar com tenant e ID na mesma operação atômica.
- A busca global filtra cada resultado pela permissão e tenant anexados pelo provider.
- O consumidor não deve expor dados em mensagens de erro nem em contagens agregadas sem escopo.

O demo tem `tenant-a` e `tenant-b`; as consultas de `DemoRepository` incluem `tenant_id` em todos os caminhos de dados. Os testes incluem troca de tenant, busca, URL direta, POST de formulário e ação de grade. Esses testes verificam o demo e o kernel, mas não substituem a revisão do repositório da aplicação consumidora.
