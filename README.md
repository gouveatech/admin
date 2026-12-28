# GouveaTech Admin

Painéis administrativos renderizados no servidor, com recursos CRUD declarativos para aplicações PHP do GouveaTech Framework. Versão estável atual: `0.2.0`, distribuída pelo Packagist como `gouveatech/admin`.

## Recursos

- Shell com navegação autorizada, cabeçalho, identidade, breadcrumbs, busca e dashboard.
- Recursos tipados com grade, formulários de criação e edição, detalhes, exclusão confirmada e ações POST.
- Adaptadores para Authorization, DataGrid, Form Builder, Dashboards e CSRF do Security; cada grade tem seu próprio idioma, `en-US` (padrão) ou `pt-BR`, inclusive na confirmação de ações destrutivas.
- Escopo de tenant validado por associação do principal ao tenant; a aplicação continua dona das consultas e gravações.
- Proteção de replay por token de CSRF consumido uma vez, além da validação CSRF, sem bloquear sessões movimentadas.
- Resultado das ações personalizadas refletido no HTTP: o handler que retorna `false` responde 409, sem ser apresentado como sucesso.
- Listagem com links por registro (ver, editar, excluir) filtrados pela permissão atual e ids roteados com uma única decodificação.
- CSS externo determinístico que inclui Design System, UI, Form Builder, DataGrid, Dashboards e o layout Admin.
- Comando opcional `make:crud` que gera um provider e um teste inicial sem sobrescrever arquivos existentes.
- Anúncio de progresso pós-submit opcional por módulo ES same-origin; as ações essenciais continuam em formulários HTML tradicionais.
- Operações essenciais por formulários HTML, sem JavaScript obrigatório.

## Requisitos

PHP `>=8.1 <8.6`. Os pacotes de runtime estão declarados em [composer.json](composer.json). Admin não adiciona Laravel, Node.js, React, Vue ou Tailwind.

```text
composer require gouveatech/admin:^0.2.0
```

Quem atualiza da `0.1.0` deve ler as [alterações de comportamento](docs/RELEASE-NOTES-v0.1.1.md): ações cujo handler retorna `false` passam a responder 409, e `InvalidArgumentException` lançada pelo handler passa de 400 para 500.

As instruções de integração e a lista exata de responsabilidades estão em [instalação](docs/installation.md), [Resource](docs/resource.md) e [autorização](docs/authorization.md).

## Licença

O Admin `0.2.0` é source-available sob os termos combinados da licença MIT, Commons Clause 1.0 e do adendo GouveaTech de integração comercial e atribuição. O uso, modificação e integração são gratuitos; produtos comerciais e SaaS com funcionalidade substancial independente são permitidos. A venda independente do Admin ou de um derivado substancialmente equivalente continua restrita, e os avisos de autoria e licença devem ser preservados. As versões publicadas `0.1.0` e `0.1.1` mantêm os termos MIT distribuídos com aquelas versões. Consulte [LICENSE](LICENSE).

## Demo sintético

Num checkout do repositório, depois de `composer install`, execute:

```powershell
php -S 127.0.0.1:8080 examples/public/index.php
```

Abra `http://127.0.0.1:8080/__demo/login`. As contas `owner-a`, `editor-a` e `viewer-b` são identidades fixas de demonstração. O demo cria SQLite local e não usa dados reais. Consulte [demo](docs/examples.md) para caminhos isolados e detalhes.

## Testes

Num checkout do repositório (testes e scripts não fazem parte do pacote distribuído):

```text
composer validate --strict
composer lint
composer test
composer analyse
composer audit --locked
composer browser
composer consumer
```

`composer browser` usa Chrome real, valida oito larguras (1920 a 320 px) em temas claro e escuro, operações CRUD, CSP e o fluxo HTML sem JavaScript. O teste gera `build/browser/report.json`.

## Limites

Admin não define autenticação, permissões, modelo de dados, regras de negócio, tenancy ou armazenamento. O consumidor fornece esses contratos e deve aplicar escopo de tenant nas consultas e mutações. UI Live não é dependência. Admin não declara certificação WCAG; as verificações de navegador são instrumentais.

O idioma por grade vale para os textos do DataGrid `^0.1.1`; o restante da interface do Admin é em português do Brasil. Controle de edição concorrente, transações e idempotência das ações são responsabilidade da aplicação: uma resposta 409 ou 500 não desfaz efeitos já aplicados; o guard nativo de replay exige session handler com locking compartilhado.

Veja [arquitetura](ARCHITECTURE.md), [segurança](SECURITY.md), [threat model](THREAT-MODEL.md) e [CHANGELOG](CHANGELOG.md).
