# Customização

Admin usa composição. O consumidor pode fornecer `AdminDashboardProviderInterface`, `AdminSearchProviderInterface` e `AdminComponentRendererInterface`; pode configurar grupos de `NavigationGroup`/`NavigationItem`, modo de tema e URL de stylesheet no `AdminPanelDefinition`.

Forms e grades são definidos com Form Builder e DataGrid. Ações customizadas são `ResourceActionDefinition` e reaplicam permissão por registro no POST. Repositório, contexto, identidade, regras e validação específica continuam no consumidor.

O callback de componente retorna `TrustedHtml`; só use markup criado por UI ou conteúdo que o próprio consumidor controla e sanitiza. Não passe dados do usuário para `TrustedHtml::fromTrustedSource()`.

Para estilos, sirva `AdminStylesheet::contents()` como CSS externo e ajuste `stylesheetHref`. Para anunciar o envio de formulários, sirva `AdminLoadingModule::contents()` como módulo ES externo e configure `progressiveScriptHref`; a CSP deve permitir `script-src 'self'`. Sem essa opção, os formulários continuam funcionais por POST tradicional. O bundle CSS não contém scripts. O tema pode ser Light, Dark ou Auto por `ThemeMode`.

O provider gerado por `make:crud` é ejetável: ajuste fields, regras de formulário, permissões, ações e repository para o domínio real.
