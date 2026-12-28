# Instruções para agentes

- Leia primeiro `AGENTS.md` do workspace e o relatório ativo em `docs/mission/`.
- As tags publicadas (v0.1.0, v0.1.1 e v0.2.0) são imutáveis; nova versão exige auditoria e missão de release próprias. Não altere pacotes irmãos nem faça deploy.
- Preserve os contratos públicos das dependências; não invente métodos a partir de nomes.
- Trate identidade e tenant como contexto do servidor; dados do cliente nunca atribuem autorização.
- O CSRF validado é consumido uma vez por POST mutável; para armazenamento sem sessão PHP, injete guard atômico.
- Toda falha corrigível identificada deve ser corrigida e testada antes de qualquer release.
- Não declare certificação WCAG com o relatório instrumental do Chrome.
- A geração `make:crud` deve continuar segura, determinística e sem overwrite.
