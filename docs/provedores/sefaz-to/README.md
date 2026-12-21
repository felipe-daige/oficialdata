---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [provedor, sefaz-to, cnd-estadual]
---

# SEFAZ-TO: CND estadual própria (robô com reCAPTCHA pago), aberta em 14/12/2026

[Origens](../origens.md) · [Frente estadual](../sefaz-estaduais/caminho-proprio.md)

## Diagnóstico de impressão

- [x] 21/12/2026 · O robô registra `SEFAZ_TO_FALHA` com etapa e código no journal. Testes
  locais com CDP simulado. [Evidência de 16/12](smokes.md). Pendente de publicação.

Na etapa `IMPRIMIR`, o journal e a recusa distinguem o POST do botão (`http_impressao`)
do relatório na página (`http_pdf`). Os campos HTTP preservam o primeiro status diferente
de 200. Se a página viu o relatório, mas `fetch_pdf` é falso, o Fetch não pausou a resposta.
`nova_aba` indica que a página abriu outra aba. `pdf_na_aba` indica que o destino observado
foi o relatório oficial. `http_pdf_aba` pode ser nulo se a resposta preceder o evento de
abertura. Status nulo significa que o observador não viu o status. `falha_rede` e
`falha_leitura` separam erro de rede de erro ao ler o corpo pelo CDP. Nenhuma URL, texto
da página, credencial ou mensagem bruta de exceção entra nesses registros.

A captura continua na página de origem. Se a telemetria confirmar o PDF em uma aba filha,
armar a interceptação antes do clique, vinculada à página que abriu a aba, e ler o corpo
do primeiro PDF válido na própria resposta. Manter um único clique, sem refazer a requisição,
e conferir a identidade no original.

## Estado vigente: 14/12/2026

**Aberta a clientes em 14/12/2026, 17h** (tela e API `cnd-estadual-to`, faixa própria). O trabalho de 10/12/2026 ficou sem commit numa worktree e
foi recuperado em 14/12/2026. Unidade `oficialdata-sefaz-to` no `rpa-cjf`, porta 3030, chave do 2Captcha em
`/etc/oficialdata-sefaz-to.env` (`root:600`), teto US$ 3/mês no livro `/estado/sefaz-to-api/autonomo-livro.jsonl`,
modelo em `docker/rpa/infra/oficialdata-sefaz-to.service.in`, `RPA_SEFAZ_TO_BASE_URL=http://rpa-cjf:3030`.
A 1ª emissão pela unidade perdeu o PDF na impressão (sessão CDP aberta tarde, corrigido no PR #405); a 2ª,
na release `d9c1b248-d042db642ad6`, entregou a negativa nº 8817410 em 76 s. Fechar sem deploy: apagar a
linha do `.env`, `config:cache` e `queue:restart` (o TO volta à revenda). Ver [smokes](smokes.md).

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

## Release nova do robô

`git archive origin/main docker/rpa` para `/estado/sefaz-to-api/releases/<commit8><manifesto8>/` no
`rpa-cjf` (por `tar` via `docker exec`, nunca `docker cp`), `node_modules` como link para
`/app/node_modules`, `SHA256SUMS` conferido, `node --test testes/sefaz-to-certidao.test.mjs` com a fixture
posta e retirada de `/estado/sefaz-to-api/tests/`, unidade gerada do modelo com `@REVISAO@`/`@RELEASE@`,
`daemon-reload` e restart só desta unidade. `/estado` mora na camada do contêiner: recriar o `rpa-cjf` apaga
as releases.

Ledger: [smokes.md](smokes.md).
