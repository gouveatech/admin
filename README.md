# GouveaTech Admin

Painéis administrativos renderizados no servidor, com recursos CRUD declarativos para aplicações PHP do GouveaTech Framework. Esta árvore contém a implementação P1 da missão GT-FRAMEWORK-081; ainda não há versão pública publicada para instalar pelo Packagist.

## O que a P1 entrega

- Shell com navegação autorizada, cabeçalho, identidade, breadcrumbs, busca e dashboard.
- Recursos tipados com grade, formulários de criação e edição, detalhes, exclusão confirmada e ações POST.
- Adaptadores para Authorization, DataGrid, Form Builder, Dashboards e CSRF do Security.
- Escopo de tenant validado por associação do principal ao tenant; a aplicação continua dona das consultas e gravações.
- Proteção de replay por token de CSRF consumido uma vez, além da validação CSRF, sem bloquear sessões movimentadas.
- Listagem com links por registro (ver, editar, excluir) filtrados pela permissão atual e ids roteados com uma única decodificação.
- CSS externo determinístico que inclui Design System, UI, Form Builder, DataGrid, Dashboards e o layout Admin.
- Comando opcional `make:crud` que gera um provider e um teste inicial sem sobrescrever arquivos existentes.
- Anúncio de progresso pós-submit opcional por módulo ES same-origin; as ações essenciais continuam em formulários HTML tradicionais.
- Operações essenciais por formulários HTML, sem JavaScript obrigatório.

## Requisitos

PHP `>=8.1 <8.6`. Os pacotes de runtime estão declarados em [composer.json](composer.json). A P1 não adiciona Laravel, Node.js, React, Vue ou Tailwind.

O pacote ainda não está publicado. As instruções para a integração pretendida e a lista exata de responsabilidades estão em [instalação](docs/installation.md), [Resource](docs/resource.md) e [autorização](docs/authorization.md).

## Demo sintético

Depois de instalar as dependências desta árvore, execute:

```powershell
php -S 127.0.0.1:8080 examples/public/index.php
```

Abra `http://127.0.0.1:8080/__demo/login`. As contas `owner-a`, `editor-a` e `viewer-b` são identidades fixas de demonstração. O demo cria SQLite local e não usa dados reais. Consulte [demo](docs/examples.md) para caminhos isolados e detalhes.

## Testes

```text
composer validate --strict
composer lint
composer test
composer analyse
composer audit --locked
composer browser
```

`composer browser` usa Chrome real, valida os sete viewports do roadmap em temas claro e escuro, operações CRUD, CSP e o fluxo HTML sem JavaScript. O teste gera `build/browser/report.json`.

## Limites

Admin não define autenticação, permissões, modelo de dados, regras de negócio, tenancy ou armazenamento. O consumidor fornece esses contratos e deve aplicar escopo de tenant nas consultas e mutações. UI Live não é dependência da P1. Admin não declara certificação WCAG; as verificações de navegador são instrumentais.

Veja [arquitetura](ARCHITECTURE.md), [segurança](SECURITY.md), [threat model](THREAT-MODEL.md) e [CHANGELOG](CHANGELOG.md).
