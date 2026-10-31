---
status: em-andamento
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, evidencias, sefaz-pe]
---

# SEFAZ-PE — ledger append-only

[Contrato e estado](README.md)

## 31/10/2026 — descoberta, sem emissão

- Chrome153 no RPA CJF: GPF→SSO SEFAZ→broker gov.br→login200; página de login com
  hCaptcha invisível, sem interação. GET inicial, nenhuma operação de autenticação.
- Chrome90 gov.br existente: abas novas GPF e GCC chegaram ao login; encerradas após
  medição. Sem credencial/cookie exportado nem alteração nas abas dos outros serviços.
- Nenhum CPF/CNPJ enviado, solver, proxy tarifado, emissão ou chamada InfoSimples. CustoR$0.
- Capturas sanitizadas em `assets-privados/cnd-estadual-descoberta-20261031/`, manifesto SHA256.
- Formulário, autorização de terceiro, POST, documento, veredito, datas, dedup e janela
  operacional ainda desconhecidos. Dependência concreta: autenticação humana no perfil preservado.

## 31/10/2026 — acesso humano preparado

- VNC temporário solicitado pelo usuário, autenticado, prazo30min e somente rede Docker/túnel SSH.
  Nova aba GPF deixada no login gov.br e instruções entregues para login/2FA/consentimento humanos,
  parando antes de emissão. Demais abas e perfil preservados; nenhuma credencial exportada.
- Autenticação/formulário ainda não comprovados; aguardar operador. Não há emissão/custo.
