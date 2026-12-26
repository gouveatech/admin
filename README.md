# GouveaTech Admin

Painéis administrativos renderizados no servidor, com recursos CRUD declarativos para aplicações PHP do GouveaTech Framework. Versão estável atual: `0.1.0`, distribuída pelo Packagist como `gouveatech/admin`.

## Recursos

- Shell com navegação autorizada, cabeçalho, identidade, breadcrumbs, busca e dashboard.
- Recursos tipados com grade, formulários de criação e edição, detalhes, exclusão confirmada e ações POST.
- Adaptadores para Authorization, DataGrid, Form Builder, Dashboards e CSRF do Security; o locale pertence a cada definição de grid.
- Escopo de tenant validado por associação do principal ao tenant; a aplicação continua dona das consultas e gravações.
- Proteção de replay por token de CSRF consumido uma vez, além da validação CSRF, sem bloquear sessões movimentadas.
- Listagem com links por registro (ver, editar, excluir) filtrados pela permissão atual e ids roteados com uma única decodificação.
- CSS externo determinístico que inclui Design System, UI, Form Builder, DataGrid, Dashboards e o layout Admin.
- Comando opcional `make:crud` que gera um provider e um teste inicial sem sobrescrever arquivos existentes.
- Anúncio de progresso pós-submit opcional por módulo ES same-origin; as ações essenciais continuam em formulários HTML tradicionais.
- Operações essenciais por formulários HTML, sem JavaScript obrigatório.

## Requisitos

PHP `>=8.1 <8.6`. Os pacotes de runtime estão declarados em [composer.json](composer.json). Admin não adiciona Laravel, Node.js, React, Vue ou Tailwind.

```text
composer require gouveatech/admin:^0.1
```

As instruções de integração e a lista exata de responsabilidades estão em [instalação](docs/installation.md), [Resource](docs/resource.md) e [autorização](docs/authorization.md).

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

`composer browser` usa Chrome real, valida os sete viewports do roadmap em temas claro e escuro, operações CRUD, CSP e o fluxo HTML sem JavaScript. O teste gera `build/browser/report.json`.

## Limites

Admin não define autenticação, permissões, modelo de dados, regras de negócio, tenancy ou armazenamento. O consumidor fornece esses contratos e deve aplicar escopo de tenant nas consultas e mutações. UI Live não é dependência. Admin não declara certificação WCAG; as verificações de navegador são instrumentais.

O snapshot de desenvolvimento desta missão requer DataGrid `^0.1.1`, com textos internos em `en-US` ou `pt-BR` e confirmação destrutiva padrão localizada por grid. A versão Admin `0.1.0` já publicada continua ligada ao contrato de DataGrid que foi distribuído com ela até uma release futura do Admin. Controle de edição concorrente e transações são responsabilidade da aplicação; o guard nativo de replay exige session handler com locking compartilhado.

Veja [arquitetura](ARCHITECTURE.md), [segurança](SECURITY.md), [threat model](THREAT-MODEL.md) e [CHANGELOG](CHANGELOG.md).
