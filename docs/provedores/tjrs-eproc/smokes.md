---
status: em-andamento
atualizado: 2026-09-20
owner: OficialData
tags: [provedor, tjrs, smokes]
---

# Evidência operacional — TJRS

Ledger append-only. **Nenhuma consulta positiva ou CAPTCHA pago.**

- 2026-09-20 — GET dos formulários `eproc1g`/`eproc2g`: HTTP 403. Pelo container: 403, 9 bytes. Repetição do 1º grau via proxy residencial configurado: 403, 9 bytes. Sem processo consultado. A medição histórica de acesso por proxy não se reproduziu.

- 2026-09-20 — Reprodução independente da medição relatada por Claude às 21:40: GET direto em `eproc1g` e `eproc2g`, UA `Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36`: **403, 9 bytes nos dois**. User-Agent de navegador não removeu a recusa. Nenhum CAPTCHA ou consulta processual; R$ 0. Evidência temporária `/tmp/recheck-sul-results.json`.

## 2026-09-21 — O 403 NÃO é egresso: o eproc do TJRS está atrás do SSO do PDPJ

Quatro combinações, todas `403` com 9 bytes de `Forbidden`, nos dois graus:

| tentativa | resultado |
|---|---|
| `curl`, UA padrão | 403 / 9B |
| `curl`, UA de Chrome 153 | 403 / 9B |
| `curl` + **proxy residencial** | 403 / 9B |
| `curl`, jogo COMPLETO de cabeçalhos do Chrome (`sec-ch-ua`, `Sec-Fetch-*`, HTTP/2) | 403 / 9B |
| **Google Chrome 153 real** (spawn + `puppeteer.connect`, do IP de produção) | 403 / 160B |

Navegador honesto de verdade também leva 403, então **não é impressão digital de TLS**, não é
User-Agent e não é egresso. A medição anterior, que atribuía o bloqueio ao IP e recomendava proxy,
está superada — e a recomendação de proxy nunca teve fundamento medido.

**O que é:** `Server: cloudflare`, e a raiz do app entrega a resposta.
`https://eproc1g.tjrs.jus.br/eproc/` redireciona para
`sso.cloud.pje.jus.br/auth/realms/pje/broker/tjrs/login?...&client_id=eproc-tjrs-1g` — título
`Entrar em PDPJ`. O eproc do TJRS inteiro vive atrás do SSO do PDPJ; o `403` na ação
`processo_consulta_publica` é a borda recusando quem não tem sessão, não um WAF a ser vencido.

Procurados e inexistentes: `eprocwebcon.tjrs.jus.br`, `eproccon.tjrs.jus.br`,
`consulta.tjrs.jus.br` (sem DNS) e os caminhos `/consulta1g`, `/eproc_prod_1g` (404). **O TJRS não
repete o desenho do TJSC**, que publica a consulta num host separado e aberto.

🔴 **Consequência para o plano:** a porta do TJRS é a MESMA do TJSP — conta GOV.BR —, e a máquina
de sessão para ela já está no ar (`docs/verticais/advocacia/certidoes-govbr-eproc.md`: login humano
uma vez por VNC, cookie sustentado por toque de 20 min). O próximo passo do TJRS é **importar
sessão**, não vencer bloqueio. Falta provar que a conta Prata do titular abre a consulta do TJRS —
pode exigir OAB.
