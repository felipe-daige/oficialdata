---
status: em-andamento
atualizado: 2026-09-28
owner: OficialData
tags: [rpa, mpf, certidao, caminho-direto, custo-zero, turnstile]
---

# MPF — Certidão Negativa por robô próprio

## Contexto

`certidao_mpf` sai pela InfoSimples (`mpf/certidao-negativa`). Ledger `provedor_custos` em
2026-09-28: **26 chamadas (31/08–24/09), média R$ 0,252, máx R$ 0,26**, todas `200`. A certidão é
gratuita na origem. Faz parte da ordem (1) da escada nova de planos (memory
`project_planos_vs_jusfy_2026_09`): tirar da revenda toda certidão inclusa.

## Estado atual

- [x] Fase 0 — recon grátis pelo bundle (2026-09-28)
- [x] Viabilidade medida do IP de produção (PJ positiva, PF negativa, CNPJ da casa negativa)
- [x] Robô `POST /mpf/certidao` (`docker/rpa/src/mpf/certidao.js`) + `src/navegador-honesto.js` +
      `testes/mpf.test.js` (8)
- [x] Laravel: `RpaMpfProvider` (`rpa_mpf`), `CertidaoMpfDocumento`, `CertidaoMpfDiretaFonte`
      (`certidao_mpf_direta`, preço da chave vendida), par no `CaminhoDiretoResolver`
- [x] Testes: `tests/Unit/Advocacia/CertidaoMpfDiretaFonteTest.php` (12) e, pelo motor,
      `tests/Feature/Advocacia/CertidaoMpfDiretaMotorTest.php` (2). Mutação do resolver e da
      conferência de documento derruba 3
- [x] **NO AR em 2026-09-28** no nó `rpa-cjf` (imagem `rpa-20260928-cjf-f-amd64`), liberada em
      `advocacia.fontes_publicas_liberadas`, `config:cache` em app/workers/scheduler, workers com PID
      novo. E2E: `RpaClient` do app-1 (Petrobras, positiva, 5 procedimentos, 16 s) e
      fonte→provider→normalizar no `worker-2` (CNPJ da casa, negativa, 17 s)
- [ ] 1ª consulta de cliente pelo `ProcessarConsultaJob` (conferir PDF adotado no card)
- [ ] Latência: 8,5 s no contêiner descartável × 16–17 s no nó — medir a repartição antes de mexer

## Contrato (medido no bundle `certidao/certidao.controller.js`, AngularJS)

Front `https://aplicativos.mpf.mp.br/ouvidoria/app/cidadao/certidao` (html5Mode — **sem `#`**; com
`#/certidao` o app cai no login do gov.br). REST em `/ouvidoria/rest/v1/publico/certidao`:

| Verbo | Rota | Captcha | O que é |
|---|---|---|---|
| GET | `/consultar?tipoPessoa=F\|J&documento=` | não | nome na Receita. DV errado → `400 "CNPJ inválido!"`; com máscara → `400 "Erro na consulta"` |
| GET | `/emitir?tipoPessoa=&documento=&recaptcha=<token>` | **Turnstile** | `{success, data: <selo 32 hex>}` |
| GET | `/download/{selo}` | não | o PDF, **anônimo** (sem cookie nem token). Selo inexistente → `400 "Selo inválido"` |
| GET | `/validar?hash=&recaptcha=` | Turnstile | validação pública do selo |

Envelope: `{total, success, messages[], error:{errorCode, message}, data}`.

## Medições (2026-09-28, IP `179.199.144.223`)

| Pergunta | Resposta |
|---|---|
| Captcha? | **Cloudflare Turnstile** interativo (sitekey `0x4AAAAAACMhejJkLsBWVaMb`), validado no servidor: sem token → `"Captcha não foi enviado"`, token falso → `"Captcha incorreto!"` |
| Chrome honesto passa? | ✅ Checkbox clicado com `page.mouse` → token em ~1 s, **sem desafio de imagem** |
| Navegador compartilhado (`navegador.js`, stealth + perfil)? | ❌ 3/3 sem token |
| `spawn` + `connect` SEM `--disable-blink-features=AutomationControlled`? | ❌ widget preso em "Verificando..." |
| PJ | ✅ Petrobras: **CONSTA**, 5 procedimentos (etiqueta + ofício/membro), 2 páginas |
| PF | ✅ CPF autorizado: NADA CONSTA |
| Documento ruim no `emitir` | DV errado → `"Parametros inválidos."`; DV certo fora da Receita → `"CPF/CNPJ inexistente/inválido"` → `fatal`, sem cobrar, origem respondeu |
| Latência | 8,5 s (contêiner descartável) · 16–17 s no nó `rpa-cjf` (Chrome frio por pedido) |

Texto do PDF (JasperReports `CertidaoNegativa`): "…Ministério Público Federal, que: **NADA CONSTA**
contra NOME (CPF nº …)" ou "que: **CONSTA** contra NOME (CNPJ nº …) os seguintes registros:
Etiqueta Localização …", "Emitida gratuitamente pela internet em: dd/mm/aaaa HH:MM (#Válida por 30
dias#)", "Selo digital de segurança: <32 hex>" (= o id do download). Cobre só procedimentos
extrajudiciais **em tramitação** e **não sigilosos** (observações a e e).

⚠️ O `CertidaoPdfParser` (PHP puro) **não lê este PDF**: sem `/Length` a regex de stream casa do JPEG
do logo até o fim e engole o texto. Por isso o texto sai do `pdftotext` no nó de RPA.

## Desenho

- Robô: Chrome **honesto** novo por pedido (`comChromeHonesto`) → front → "Emitir Certidão" →
  clique no checkbox (até 3×, depois de o frame `challenges.cloudflare.com` existir) → `emitir` de
  dentro da página → baixa o PDF pelo selo (Node, sem aba) → `storage/app/rpa/mpf/` + texto.
  Fila própria `mpf` (serial). Token que não veio = `DESAFIO_ANTIBOT` (retry), não
  `CAPTCHA_VISIVEL` — ninguém resolve esse captcha à mão.
- Veredito pela frase ordenada ("que: NADA CONSTA contra" × "que: CONSTA contra"); nada casou →
  INDETERMINADO. Documento certificado ≠ consultado → INDETERMINADO.
- `data_validade` = emissão + dias que o PDF declara (30). A revenda gravava nula.
- Positiva lista os procedimentos no card ("Procedimentos encontrados").
- **Saída de emergência sem deploy:** tirar `certidao_mpf_direta` de
  `advocacia.fontes_publicas_liberadas` + `config:cache` + `queue:restart` — a revenda volta sozinha.

## Deploy

Mesma receita do CJF ([`cjf-certidao-unificada.md`](cjf-certidao-unificada.md) §Deploy): imagem
**delta** `rpa-20260928-cjf-f-amd64` = `FROM rpa-20260928-cjf-e-amd64` + `src/mpf/` +
`src/navegador-honesto.js` + o `servidor.js` DELA com a rota + `testes/mpf.test.js`. Mora no nó
`rpa-cjf` (sem proxy nem sessão, não precisa de nó próprio); o Laravel roteia `/mpf/*` por
`rpa.mpf.base_url` (`RpaClient::baseUrlDe`).

```bash
docker run --rm --entrypoint cat felipedaige/oficialdata:rpa-20260928-cjf-e-amd64 /app/src/servidor.js > servidor.js
# reaplicar import + rota 'POST /mpf/certidao', copiar src/mpf, navegador-honesto.js, testes/mpf.test.js
docker build -t felipedaige/oficialdata:rpa-<data>-cjf-<letra>-amd64 .
docker compose --profile rpa up -d --no-deps rpa-cjf
docker exec oficialdata-rpa-cjf-1 sh -c 'cd /app && node --test testes/mpf.test.js testes/cjf.test.js'
```

## Outras fontes do MPF — recon 2026-09-28 (R$ 0)

InfoSimples tem 3 slugs `mpf/`: `certidao-negativa` (esta), `processos` e `amazonia-protege`.

**Consulta processual (Aptus, `apps.mpf.mp.br/aptusmpf`)** — provável origem do `mpf/processos`
(não verificado). **HTTP puro, anônimo, sem captcha, 0,4–0,8 s:**

1. `GET /aptusmpf/portal?servidor=portal` (cookie de sessão)
2. `POST /aptusmpf/sistemas?modulo=portal` corpo `{}` → módulos e bases. Módulo público `portal`:
   bases `portal` (Todos), `portal-eleitoral`, `-pic`, `-ipl`, `-pp`, `-ic`, `-reco`, `-tac`,
   `-audiencia`
3. `POST /aptusmpf/protected/requisicao?modulo=0&sistema=portal&qOriginal=…&query_fields=idx_partes …`
   corpo `[]` → `{quantidadeDocumentos, documentos[], facets[]}`. Aspas da frase exata vão como
   `##§§ªªºº!!` (o front troca)

Medido: **as partes vêm SÓ com nome e polo** (`Autor - … / Réu - …`), nenhum CPF/CNPJ — CNPJ como
termo dá 0. Busca solta por nome é por palavra (11.307 para "PETROLEO BRASILEIRO"); frase exata dá
7.154 para a Petrobras, e **7.117 são AUTO JUDICIAL** (manifestação do MPF em processo judicial),
só 2 extrajudiciais. Ou seja: não é a lista de procedimentos do MPF contra a parte (isso a certidão
já dá — 5 para a Petrobras), é pesquisa de processos judiciais com atuação do MPF, por nome, com
risco de homônimo e sem documento para conferir. Sobrepõe a pesquisa processual por tribunal que o
catálogo já tem. **Decisão: não construir agora**; se vier, é HTTP no Laravel (sem RPA), vendido
como pesquisa, nunca certidão.

`mpf/amazonia-protege` não foi sondado (nicho ambiental).

## Log

- 2026-09-28 — Recon, viabilidade, robô, fonte direta e testes. NO AR no nó `rpa-cjf` (imagem f).
