# Instruções para agentes

- Leia primeiro `AGENTS.md` do workspace e o relatório ativo em `docs/mission/`.
- Admin P1 não autoriza tag, release, Packagist, deploy ou alteração de pacotes irmãos.
- Preserve os contratos públicos das dependências; não invente métodos a partir de nomes.
- Trate identidade e tenant como contexto do servidor; dados do cliente nunca atribuem autorização.
- O CSRF validado é consumido uma vez por POST mutável; para armazenamento sem sessão PHP, injete guard atômico.
- Toda falha corrigível identificada deve ser corrigida e testada antes do handoff P2.
- Não declare certificação WCAG com o relatório instrumental do Chrome.
- A geração `make:crud` deve continuar segura, determinística e sem overwrite.
