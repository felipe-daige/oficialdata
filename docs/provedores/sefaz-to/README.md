---
status: em-andamento
atualizado: 2026-12-14
owner: OficialData
tags: [provedor, sefaz-to, cnd-estadual]
---

# SEFAZ-TO: CND estadual própria (robô com reCAPTCHA pago)

[Origens](../origens.md) · [Frente estadual](../sefaz-estaduais/caminho-proprio.md)

## Estado vigente: 14/12/2026

**Robô implantado, ainda fechado a clientes.** O trabalho de 10/12/2026 ficou sem commit numa worktree e
foi recuperado em 14/12/2026. Unidade `oficialdata-sefaz-to` no `rpa-cjf`, porta 3030, chave do 2Captcha em
`/etc/oficialdata-sefaz-to.env` (`root:600`), teto US$ 3/mês no livro `/estado/sefaz-to-api/autonomo-livro.jsonl`,
modelo em `docker/rpa/infra/oficialdata-sefaz-to.service.in`. Enquanto `RPA_SEFAZ_TO_BASE_URL` estiver vazia,
`CndEstadualDiretaToFonte::pronta()` é `false` e a CND de TO sai pela revenda. A 1ª emissão pela unidade
(14/12) perdeu o PDF na impressão; ver [smokes](smokes.md).

**Robô (`docker/rpa/src/sefaz-to/certidao.mjs`):** portal GeneXus público da SEFAZ-TO. Chrome honesto,
documento posto no campo por script (digitar mandava os dígitos ao CPF, que é o foco do GeneXus), token do
reCAPTCHA v2 pago no 2Captcha (`RecaptchaV2TaskProxyless`, US$ 0,0155) injetado no `g-recaptcha-response` e
no callback do widget. "Confirmar" leva a `hecwbimp`, "Imprimir CND" abre o PDF oficial em `arecrpcnd`, e os
bytes saem pelo CDP `Fetch` (lidos da página vêm a casca HTML do visualizador). Reserva por pedido antes de
qualquer ato; repetir o pedido devolve o que foi gravado, nunca reemite. Rotas `POST /sefaz-to/certidao` e
`POST /sefaz-to/recuperar` no atendente estadual (`sefaz-estaduais/servidor.mjs`, UF `TO`).

**Laravel:** `SefazToCertidaoProvider` (`sefaz_to_certidao`, CNPJ ou CPF, sem retry automático nem revenda
por baixo), `CertidaoToDocumento`, `CndEstadualDiretaToFonte` (gate `cnd_estadual_direta_to`),
`RpaClient::sefazToCertidao` (`rpa.sefaz_to.base_url`, timeout 300 s). A API `cnd-estadual-to` passa à faixa
própria; o preço cobrado segue a fonte efetiva (`api.faixa_por_uf_chaves`), então enquanto o robô não está
no ar a chamada sai e é cobrada como revenda.

## Para ligar

1. Release do `src/` no nó CJF e unidade `oficialdata-sefaz-to.service` no molde da RO (chave do 2Captcha
   em arquivo `root:600`, teto mensal, `RPA_ESTADUAIS_UFS=TO`, porta própria).
2. Uma emissão de conferência no CNPJ da casa pela unidade nova (custo do token, com OK do Felipe).
3. `RPA_SEFAZ_TO_BASE_URL` no `.env`, `config:cache` em app, workers e scheduler, `queue:restart` e PID novo.

Ledger: [smokes.md](smokes.md).
