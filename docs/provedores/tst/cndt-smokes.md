---
status: em-andamento
atualizado: 2026-12-19
owner: OficialData
tags: [provedor, cndt, tst, smokes, ledger]
---

# CNDT/TST — ledger de smokes

> Append-only. Toda emissão REAL (dirige robô no sistema do TST + gasta OCR) entra aqui: data,
> alvo, classe, OCR, latência, custo. Origem gratuita — o custo é OCR nosso.

## 2026-09-14 — prova de vida durante o falso alarme de fonte caída

**Contexto:** o e-mail "CNDT fora do ar" disparou às 11:41 com evidência `3 alvos distintos falharam
em 10 min (códigos 0/0/0)`. A origem estava **intacta** — quem derrubou a fonte foi o breaker lendo
recusa-de-alvo como queda (três CNPJs de demonstração com DV inválido). Estes smokes são a prova de
vida que fechou o diagnóstico, e de quebra renderam as **duas classes que faltavam no ledger**.

**Instrumento:** `php artisan cndt:smoke <cnpj>` (OCR 2Captcha, caminho `rpa_cndt`).

| Alvo | Razão social | Classe | Regular | Certidão nº | Acerto 1ª | Total |
|---|---|---|---|---|---|---|
| `00.000.000/0001-91` | BANCO DO BRASIL SA | **POSITIVA** | não | 76293534/2026 | sim (1/1) | **15,4 s** |
| `47.960.950/0001-21` | MAGAZINE LUIZA S/A | **POSITIVA** | não | 76293937/2026 | sim | ~10 s |
| `07.526.557/0001-00` | AMBEV S.A. | **POSITIVA_COM_EFEITO_NEGATIVA** | **sim** | 76294034/2026 | sim | ~10 s |

Antes dos três, checagem de alcance a R$ 0: `GET /api/captcha` pelo proxy residencial BR deu `200`
**3/3** (3,1 s / 6,0 s / 2,8 s), saída `191.177.145.54`. Direto do host e do contêiner: `000` em
20 s — esperado, o TST bloqueia o IP do datacenter desde a migração.

**Custo:** 3 solves 2Captcha (~R$ 0,045). Origem: **R$ 0,00**. Nenhum lote, nada cobrado de cliente.

### Achados

- 🔴 **`códigos 0/0/0` no e-mail do breaker é robô próprio**, não "código zero da origem": o código
  real (`DOCUMENTO_RECUSADO`) vive em `_codigo` no payload e nunca chegava ao breaker. Foi o que mais
  atrasou o diagnóstico — o operador procura um código HTTP que não existe nesse caminho.
- As duas classes pendentes no ledger desde 2026-09-01 **foram medidas aqui**. Alvo garantido para
  reproduzir: BB/Magalu → `POSITIVA`; Ambev → `POSITIVA_COM_EFEITO_NEGATIVA`.
- Correções que saíram deste episódio: `docs/plataforma/camada-consultas/saude-fontes.md` (log
  2026-09-14).

## 2026-09-05 — reemissão pelo caminho HTTP (o TST trocou de stack)

**Contexto:** a CNDT parou de emitir em 2026-09-04 17:06 (`FORMA_INESPERADA`, "a landing não trouxe
o botão Emitir Certidão"). Causa: o TST publicou a modernização do portal — JSF 1.2 + RichFaces
viraram uma **API JSON stateless**. O recon de R$ 0 está na §4 do SDD; o navegador saiu do caminho.

**Instrumento:** `php artisan cndt:smoke 19131243000197 --ocr=2captcha` (já pelo código novo).
**Alvo:** `19.131.243/0001-97` — OPEN KNOWLEDGE BRASIL (MATRIZ E FILIAIS), regular.

| Rodada | OCR | Solves | Acerto 1ª | Classe | Certidão nº | Desafio | OCR | Emissão | Total |
|---|---|---|---|---|---|---|---|---|---|
| 1 | 2Captcha | 1 | **sim (1/1)** | NEGATIVA | 74662617/2026 | 2787 ms | 5317 ms | 2043 ms | **10,1 s** |

Antes disso, um `POST /api/certidao` manual com o captcha lido a olho (BANCO DO BRASIL,
`00.000.000/0001-91`) provou o contrato e rendeu a fixture de classificação — certidão
`74662334/2026`, POSITIVA COM EFEITO DE NEGATIVA, 10 páginas.

**Custo:** 1 solve 2Captcha (~R$ 0,015). Origem: **R$ 0,00**. Nada cobrado do cliente, nenhum lote.

### Achados

- ✅ **Duas chamadas HTTP bastam**, sem navegador: `GET /api/captcha` → `{token, imagem, audio}`;
  `POST /api/certidao` `{cpfCnpj, tokenDesafio, resposta, email}` → `application/pdf`.
- ✅ **10,1 s ponta a ponta**, contra os 13 s do p50 declarado no contêiner — e sem custo de RSS,
  lane de concorrência ou rebuild de imagem.
- 🔴 **A classe mudou de grafia e o parser antigo erraria o VEREDITO.** O PDF traz `CERTIDÃO
  POSITIVA DE DÉBITOS TRABALHISTAS` + `COM EFEITO DE NEGATIVA` (**singular**, em duas linhas); o
  contrato registrava `COM EFEITOS DE NEGATIVA` (plural, com `EM NOME DO(A)` no meio), grafia que
  não existe no documento. Com o plural, um alvo REGULAR (débito garantido ou suspenso) era lido
  como "Positiva" e acusado de "consta". As duas grafias ficaram aceitas.
- 🔴 **O texto do PDF sai em WinAnsi, não UTF-8.** `CERTIDÃO` chega como `CERTID\xC3O`: comparar
  direto contra a frase acentuada não casa, e o texto ainda estouraria o `json_encode` do
  `resultado_dados` (jsonb). A conversão é obrigatória.
- ⚠️ **`422` sai ANTES do captcha.** A origem valida o CPF/CNPJ primeiro — alvo ruim não queima OCR.
- ⚠️ **A validação mudou de endereço:** `inicio.faces` virou `307` para a raiz, e o formulário de
  conferência agora é `/consultarCertidao`.

## 2026-09-01 — F2, emissão provada ponta a ponta

**Autorização:** Felipe (explícita). `RPA_CNDT_PERMITIR_EMISSAO=true` temporário no contêiner.
**Instrumento:** `php artisan cndt:smoke 19131243000197 --fixtures`.
**Alvo:** `19.131.243/0001-97` — OPEN KNOWLEDGE BRASIL (MATRIZ E FILIAIS), regular.

| Rodada | OCR | Solves | Acerto 1ª | Classe | Certidão nº | Latência total |
|---|---|---|---|---|---|---|
| 1 | CapSolver | 2 | não (1/2) | NEGATIVA | 73869460/2026 | ~15 s |
| 2 | CapSolver | 6 | não (1/6) | NEGATIVA | 73871062/2026 | ~44 s |
| 3 | 2Captcha | 1 | **sim (1/1)** | NEGATIVA | 73871745/2026 | ~13 s |

**Custo:** ~8 solves CapSolver (~US$ 0,008) + 1 solve 2Captcha (~R$ 0,015). Origem: **R$ 0,00**.
Nada cobrado do cliente, nenhum lote criado.

### Achados

- ✅ **Emissão + download + classificação funcionam.** O PDF do TST traz o texto num stream
  `FlateDecode` (não é só imagem — só o brasão é JPEG). `textoDoPdf` infla e lê título + nº.
- 🔴 **Captcha do TST derruba o CapSolver:** ~25% de acerto na 1ª (8 solves). **2Captcha resolveu
  de primeira** (amostra 1). Decisão em aberto #4 do SDD: **usar `RPA_CNDT_OCR_PROVIDER=2captcha`**
  (mais lento ~5 s, mais caro ~R$ 0,015, mas confiável). Áudio (WAV) fica de contingência.
- 🔴 **2 bugs do F1 corrigidos no smoke:** (a) o container devolvia `pdfCaminhoLaravel: app/rpa/…`
  e `adotarArquivoDoRpa` exige `rpa/…`; (b) a detecção de sucesso/erro era por PRESENÇA de
  `#divSucesso`/`#divErro`/frase (que estão sempre no DOM) e por regex de `pfnc` no innerHTML
  (a `emissao-view.html` limpa já traz `pfnc=` hard-coded) — falso-positivo em toda página.
  Agora: sucesso = `podeFazerDownload=='true'`, erro = `.erros li`, PDF por CDP download.
- **Latência:** desafio (chromium + JSF + `GET /api`) ~6–8 s · OCR CapSolver ~0,2 s / 2Captcha ~5 s
  · emissão + download incluídos. Ponta a ponta com 2Captcha na 1ª: ~13 s.
- **Fixture capturada:** `assets-privados/referencias/cndt/pdf-negativa.pdf` (86 KB). **Faltam**
  `pdf-positiva-efeito` e `pdf-positiva` — exigem CNPJ com débito trabalhista (garantido/suspenso e
  exigível); nenhum à mão.

## 2026-09-01 — F4, emissão pelo caminho de código novo (contrato tipado)

**Autorização:** Santiago, em nome do Felipe (explícita). **Instrumento:** `php artisan cndt:smoke
19131243000197 --fixtures`. **Alvo:** `19.131.243/0001-97` — OPEN KNOWLEDGE BRASIL, regular.

| Rodada | OCR | Solves | Acerto 1ª | Classe | Certidão nº | Latência |
|---|---|---|---|---|---|---|
| 1 | 2Captcha (`wnfm95`) | 1 | **sim** | NEGATIVA | 73893848/2026 | desafio 7,1 s + OCR 5,3 s = **13,7 s** |

**Custo:** 1 solve 2Captcha (~R$ 0,015). Origem: **R$ 0,00**. Nada cobrado, nenhum lote criado.

### Achados

- ✅ **O caminho F4 emite igual.** `RpaCndtProvider::sucesso()` agora constrói `CndtResultadoV1` e
  serializa via `paraProvider()`; `CndtFonte::mapearSucesso()` reidrata e projeta. O `data[0]` e o
  bloco de `resultado_dados` saem idênticos ao caminho F2/F3 — o smoke passou sem ajuste.
- ✅ **`latenciaP50 = 13 s` do manifesto confirmado** (13,7 s ponta a ponta, 1ª tentativa). `p95`
  segue `null` até o 1º lote real.
- Exemplo real regravado do resultado desta rodada: `tests/Fixtures/Consultas/cndt-v1-exemplo.json`
  (nº 73893848/2026). É a mesma fixture que `CndtFonteTest` lê e que `manifesto.exemplo` publica.
- `RPA_CNDT_PERMITIR_EMISSAO` **fica ligada** — é o estado de go-live da F3 (o lembrete do comando
  de desligar vale para quem liga a trava só para o smoke, não para produção em `rpa_cndt`).

### Pendente

- [ ] Fixtures das classes `POSITIVA_COM_EFEITO_NEGATIVA` e `POSITIVA` — **classes já MEDIDAS em
      2026-09-14** (Ambev e BB/Magalu, ver a entrada daquele dia); falta só salvar os PDFs como
      fixture com `--fixtures`.
- [x] F3: `CONSULTAS_CNDT_PROVIDER=rpa_cndt` em produção; `CndtFonte::pronta()` segue o gate do
      provider ativo. Canário pós-flip 14/14 e saúde inicial operacional em 2026-09-01.
- [x] F4: contrato tipado (`CndtResultadoV1`) + `manifesto()` + card de API própria
      (`EspecificacaoCndt`, `integravel()=false`). Emissão real pelo caminho novo provada acima.
- [x] 2026-10-16: endpoint `/v1/consultas/cndt` aberto (beta, R$ 0,30) — prova paga abaixo.

## 2026-10-16 — primeira CNDT pela API pública (`POST /v1/consultas/cndt`)

Autorizada pelo Felipe. Conta interna #1, token temporário só com `consultas:cndt` (revogado em
seguida), alvo `19131243000197` (OPEN KNOWLEDGE BRASIL).

| Protocolo | Aceite | Concluído | Classe | Certidão | Cobrado |
|---|---|---|---|---|---|
| 982 | 12:09:19 `202` (`price: 0.3`, `billable: true`) | 12:09:37 `200` | NEGATIVA (`regular: true`) | 87539600/2026 | **R$ 0,30** (saldo 89,59 → 89,29; `consulta_lote` −0,30) |

- ✅ `data[0]` = contrato v1 publicado: `versao`, `classe`, `regular`, `conseguiu_emitir_negativa`,
  datas ISO (`2026-10-16`/`2027-04-14`), `validador_url`, `documento_url`. Nenhum caminho de disco.
- ✅ `GET /v1/consultas/982/documento` → `200`, `Content-Type: application/pdf`, PDF 1 página.
- ✅ Mesmo `POST` com a mesma `Idempotency-Key` → `202` com `Idempotent-Replayed: true`, nenhum lote
  novo, nenhuma cobrança.
- Origem R$ 0,00; custo nosso ~1 solve 2Captcha (~R$ 0,015) + proxy BR.
- ⚠️ Ao publicar, `/openapi.json` respondeu `500` por alguns minutos: o exemplo concluído da spec
  lia `tests/Fixtures/…`, que não existe no contêiner de produção. Exemplo agora é literal na spec;
  3 respostas `500` no log, todas do nosso IP.

## 2026-10-16 — exemplos automáticos da integração (validação local)

Sem chamada ao TST, sem lote real, sem OCR e sem cobrança. `ExemplosIntegracaoApi` publica
templates Node.js/PHP-Laravel que geram e guardam a chave pelo ID interno do ERP, antes do POST.
Testes com HTTP/fetch simulados cobrem resposta perdida, repetição com a mesma chave/corpo,
GET após protocolo, pedido novo, janela vencida, alteração de dados e trava de concorrência.
Webhook mantido fechado. Esta validação comprova os exemplos; não acrescenta homologação da origem.

## 2026-10-18 — CNDT sem header obrigatório na API

Pedido do Felipe: token e dados bastam; `Idempotency-Key` opcional, com reconhecimento interno
do mesmo corpo/conta/endpoint durante24 h. Header explícito preservado para pedido novo.
33 testes/222 asserções com rede simulada: CNDT HTTP sem header aceita202 e replay preserva
protocolo, saldo e lote único; contratos/OpenAPI e inteiro teor incluídos. Sem TST/OCR: R$0.

## 2026-10-18 — política global de repetição interna

Política da CNDT estendida a todas as consultas: token e dados bastam;24 h de reaproveitamento
interno, com compatibilidade do header explícito.47 testes/470 asserções focados verdes, execução
Node/Postman simulada e24 cenas Chromium claro/escuro desktop/celular. Nenhuma ida ao TST/OCR;
custo externo R$0. [Contrato global](../../plataforma/api/README.md#proteção-interna-em-todas-as-consultas--18102026).

## 2026-10-18 — nova consulta por POST, sem replay automático por CPF/CNPJ

Esclarecimento do Felipe substitui a política por corpo das duas entradas anteriores. Sem header,
cada POST abre consulta nova com protocolo e débito próprios; GET acompanha o pedido aceito.
Compatibilidade com identificador explícito opcional mantida.44 testes/539 asserções e3/22 da
Pesquisa Prévia, Node/Postman e24 cenas claro/escuro desktop/celular, sem rede real. Sem TST/OCR,
custo R$0. [Contrato vigente](../../plataforma/api/README.md#cada-post-inicia-uma-nova-consulta--18102026).

## 2026-12-19 — Preço de assinante da Ficha

A certidão trabalhista usa a tabela de assinantes da Ficha. Catálogo consultado em leitura. Cotação simulada em teste de aplicação, sem emissão nem chamada paga.
