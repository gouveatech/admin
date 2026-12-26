# Demo

O exemplo em `examples/public/index.php` monta uma aplicação descartável e sintética. O banco usa SQLite com dois tenants e cinco registros fixos. A pasta de sessão e o banco podem ser apontados para diretórios temporários por `GOUVEATECH_ADMIN_DEMO_SESSION_PATH` e `GOUVEATECH_ADMIN_DEMO_DB`.

No PowerShell:

```powershell
$env:GOUVEATECH_ADMIN_DEMO_SESSION_PATH = "$PWD\examples\.runtime\sessions"
$env:GOUVEATECH_ADMIN_DEMO_DB = "$PWD\examples\.runtime\admin.sqlite"
php -S 127.0.0.1:8080 examples/public/index.php
```

Abra `http://127.0.0.1:8080/__demo/login`:

- `owner-a`: tenant A, CRUD e ação de fechar.
- `editor-a`: tenant A, sem exclusão.
- `viewer-b`: tenant B, somente leitura.

As escolhas são IDs sintéticos fixos e viram principal/tenant no servidor. O demo configura cookie host-only para funcionar em `127.0.0.1`; não é configuração global do PHP. Não aponte o banco para produção.

Para validar em Chrome real, execute `composer browser`. O arquivo de evidência fica em `build/browser/report.json`; o artefato inclui métricas de viewport, contraste instrumental, erros de console, respostas HTTP esperadas, CSP e caminhos CRUD.
