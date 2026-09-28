---
status: em-andamento
atualizado: 2026-09-28
owner: Claude
tags: [ceat, trt, pje, certidao, caminho-direto]
---

# CEAT dos TRTs por caminho direto (digital e física)

## Contexto

`ceat_trt` (física) e `ceat_trt_digital` (eletrônica) saíam pela InfoSimples (`tribunal/trt{n}/ceat`
e `…/ceat-digital`, R$ 0,20–0,24, `607` billable em metade dos TRTs; o digital só em TRT2/7/10).
Meta da escada nova (R$ 47/99/247/899): certidão inclusa perto de R$ 0. Volume em
`provedor_custos` até 2026-09-28: ~35 chamadas, quase todas smoke de 2026-09-11.

## Estado atual — NO AR nos 24 TRTs desde 2026-09-28 (só a DIGITAL)

`ceat_trt_digital_direta` (`CeatDigitalTrtDiretaFonte`, provider `pje_certidoes` =
`PjeCertidoesProvider`, parser `PjeCertidoes\CeatPjeDocumento`), liberada em
`advocacia.fontes_publicas_liberadas`. O `CaminhoDiretoResolver` troca a vendida pela direta quando
o TRT competente está em `consultas.providers.pje_certidoes.trts` (env `PJE_CERTIDOES_TRTS`) e o
egresso dele está de pé (`Egresso::pronto('trt{n}_pje_certidoes')`). Senão a vendida segue.

- **Cobertura:** os 24 TRTs. 11 saem direto; 12 pelo residencial (`trts_residencial`), que RECUSAM
  sem ele; o TRT16 usa reCAPTCHA v2 (`RecaptchaV2Cascata`). A revenda cobria 3.
- **Captcha:** o provider lê `tipoDeCaptcha` do `/propriedades` a cada emissão — INTERNO (imagem,
  2Captcha, R$ 0,015), RECAPTCHA (token no corpo em `respostaDoReCaptcha`, ~R$ 0,02) ou NENHUM.
- **Custo:** R$ 0,015–0,02 + banda do residencial nos 12 (contra R$ 0,24). Preço de venda = o da
  vendida (`CONSULTA_CREDITOS_CEAT_TRT_DIGITAL`).
- **Tempo:** alvo grande é lento — BB = 9 s (TRT23) a 110 s (TRT1, residencial, 7.932 processos).
  `timeout` por chamada HTTP = 150 s.
- **Saída de emergência:** tirar `ceat_trt_digital_direta` da lista de liberadas + `config:cache`
  em app/worker/scheduler + `queue:restart` (conferir PID). Sem deploy.

## CEAT "física" (`ceat_trt`) — `ceat_trt_direta`, um sistema por TRT

A `ceat_trt` não tem contrato único: cada TRT emite a CEAT oficial no SEU sistema. A fonte direta
é uma só (`CeatTrtDiretaFonte`, preço da vendida) e o provider `ceat_direta`
(`CeatDiretaProvider`) roteia por tribunal. Todas as estratégias devolvem o mesmo `data[0]`
(veredito, número, código, emissão, validade, `acervo`, documento certificado × consultado,
processos por vara, PDF). TRT sem estratégia = a revenda segue.

| Estratégia | TRTs | Sistema | Acervo | Captcha / egresso |
|---|---|---|---|---|
| `pje` | 4, 6, 9, 10, 12, 13, 14, 16, 17, 19, 20, 23, 24 | app de certidões do PJe (a CEAT oficial do tribunal É ele; a revenda já entregava esse documento). TRT24: selo "100% PJe" — não há acervo físico. TRT20: a página oficial de certidões só leva ao app do PJe | eletrônico | como a digital |
| `legado` | 1 | `ceat.trt1.jus.br` (JSF "feitosTrabalhistas") | **só físico** (SAPWeb) | reCAPTCHA Enterprise caixa visível, CapSolver pela mesma sessão residencial |
| `legado` | 3 | `certidao.trt3.jus.br` (mesmo sistema) | físico (SIAP1/2) + PJe | imagem 5 chars, direto |
| `trt2` | 2 | `aplicacoes10.trt2.jus.br/certidao_trabalhista_eletronica` | **só físico** | sem captcha, direto; exige o NOME do alvo |
| `trt15` | 15 | `ceat.trt15.jus.br/ceat/certidaoAction.seam` (RichFaces) | físico + eletrônico | CONTA em imagem; residencial |
| `trt21` | 21 | `apps.trt21.jus.br/certidao-web` — `GET service/certidao/portipo/{CPF\|CNPJ}?documento=…&tipoNome=R` → PDF | físico (SAP1/2) + PJe | AWS WAF com captcha: `aws-waf-token` do CapSolver na mesma sessão residencial, ~1 em 2 não abre (até 3 voltas); o reCAPTCHA v3 do app está desligado |

- 🔴 **Seção "só pelo nome" = possível homônimo** (TRT1 e TRT2 imprimem processos de réus SEM
  CPF/CNPJ achados pela grafia do nome). Fica fora do total e de `processos_cnpj`, num grupo
  rotulado, e a mensagem avisa.
- TRT15: POST na URL LIMPA — o `;jsessionid=` do action conflita com o cookie do balanceador (302
  e sessão perdida). O OCR da conta devolve ora a expressão, ora o resultado.
- PDFs lidos pelo extrator PHP (texto achatado, acento vira `?`) — regex tolerante, sem depender
  da ordem das linhas.

### Faltam (sistema próprio com o físico) — medido em 2026-09-28

A revenda segue nesses TRTs (a direta não se aplica). O bloqueio comum é o **desafio JavaScript do
AWS WAF** (`202` de corpo vazio): o CapSolver resolve o WAF com captcha visual (TRT21) mas não o
desafio JS (`Failed to solve the captcha: 1006`, com ou sem `awsKey/awsIv/awsContext/awsChallengeJS`).
O caminho que resta é um navegador de verdade — rota nova no RPA, que exige imagem delta em nó
próprio (ver memória `project_rpa_imagem_diverge_working_tree`).

| TRT | Sistema | Bloqueio |
|---|---|---|
| 5 | `www.trt5.jus.br/certidao-eletronica/1` (físico + PJe) | desafio JS do AWS WAF (`202`), CapSolver `1006` |
| 7 | `portaldeservicos.trt7.jus.br/processos_fisicos/` (SPA Angular, só físico) | toda URL, inclusive os `.js`, devolve o mesmo `index` — anti-robô; precisa navegador |
| 8 | `cnt.trt8.jus.br` — `POST /certidao/emitir?recaptchaToken=` (JSON `{usuarioCadastro:"SistemaCNT", tipoCertidao:"RECLAMADA", criterio:RAIZ_CNPJ\|CPF\|NOME, valor}`), reCAPTCHA v3 `6LcG3sYqAAAAAJbVqhLY4PjVbaDMHTUEcWSOMAh1`, resposta = PDF em base64 | o token v3 do CapSolver PASSA (sem ele: `400 Falha na validação do reCAPTCHA`), mas a origem devolve `500 Erro interno` nos três critérios, direto e pelo residencial — reverificar |
| 11 | `certtrab.trt11.jus.br/ceat/certidaoTrabalhista/emiteCertidao.xhtml` (PrimeFaces; APT físico + PJe), reCAPTCHA v2 `6LewexUTAAAAAN9UITeiyvGLBUBx3OeHRENSQEbr` | fluxo AJAX PROVADO até o veredito (negativa do CNPJ da casa: "não consta em tramitação"), mas o download (`idBaixar`) leva o desafio JS do AWS WAF; e positiva grande (BB, Samsung) estoura o `504` de 60 s do CloudFront |
| 18 | `sistemas.trt18.jus.br/consultasPortal/pages/Processuais/Certidao.seam` (Seam/RichFaces, IPv4 direto) | a aba "Ações em andamento" (A4J) não devolve o formulário por HTTP — fluxo depende de JS; mapear num navegador |
| 22 | `siscle.trt22.jus.br/CEAT/` (APT físico + PJe) | **fora do ar**: `404 default backend` (ingress sem rota) pelo IPv4 e pelo residencial; a revenda também não tem CEAT do TRT22 |

## 🔴 CEAT Digital: só o acervo ELETRÔNICO

A certidão imprime *"Esta certidão não contempla processos físicos, nem processos arquivados
definitivamente"*, e lista as classes do polo passivo cobertas no 1º e 2º grau. Por isso o par do
resolver é `ceat_trt_digital → ceat_trt_digital_direta`, e a `ceat_trt` não tem par. A certidão por
CPF avisa ainda que **não contempla o BNDT** — que é a CNDT, fonte separada.

## Contrato (lido do bundle `main.acdefe9e3c08526c22a9.js`, provado ponta a ponta)

```
base = https://pje.trt{n}.jus.br/pje-certidoes-api/api
GET  {base}/propriedades                     -> {tipoDeCaptcha: INTERNO|RECAPTCHA|NENHUM, chaveDeSiteDoReCaptcha?}
POST {base}/captcha            corpo = CORPO -> {token, imagem (jpeg 300x90, [a-z0-9]{6})}
POST {base}/captcha/solucao    corpo = CORPO, headers PJe-Captcha-Token-Desafio / PJe-Captcha-Resposta-Desafio
                                             -> header PJe-Captcha-Token-Acesso
POST {base}/certidoes/trabalhistas/emissao   corpo = CORPO, header PJe-Captcha-Token-Acesso -> 201 {codigo}
GET  {base}/certidoes/trabalhistas/{codigo}  -> {conteudoHTML}   (anônimo)

CORPO = {"criterioDeEmissao": "RAIZ_DE_CNPJ"|"CPF"|"NOME", "nome": "", "numeroDoDocumento": "00.000.000"}
```

- 🔴 **O token de acesso é amarrado ao CORPO**: reusado com outro documento, a emissão devolve
  `498 "Resposta de CAPTCHA inválida para esta requisição"`. Um captcha por certidão.
- `GET /captcha` dá `405 ARQ-015` — é `POST`, com o corpo da emissão. Há versão em áudio
  (header `auditivo: true`).
- PJ pesquisa pela **raiz** (grupo econômico); PF pelo CPF formatado; NOME pela grafia exata,
  com `(H)` nos processos que podem ser de homônimo (a fonte não usa NOME).
- `conteudoHTML` = `<article class="certidao">`: `span.codigo-certidao`, `p.linha-tribunal-certidao`,
  veredito no `<strong>` da frase "Certifica-se" (`NÃO CONSTAM` / `CONSTAM` — as observações dizem
  "não contempla" em qualquer desfecho, então não servem de veredito),
  `span.documento-pesquisado-certidao`, `span.nomes-com-documento-certidao`, pares
  `p.grupo-de-processos-certidao` + `ul.processos-certidao`, `p.horario-de-emissao-certidao`.
  Não imprime validade.
- Emissão de alvo grande é lenta: raiz do Banco do Brasil = 9 s (TRT23, 996 processos) a 29 s
  (TRT15, 6.576). A fonte grava até 500 números (`MAX_PROCESSOS_GRAVADOS`) e conta o total
  inteiro; o PDF (dompdf sobre o `<article>`, 158–871 KB) leva a lista completa.

## Censo pelo IPv4 (2026-09-28)

🔴 **Medir SEMPRE com `curl -4`.** O host sai por IPv6 quando o tribunal publica AAAA, os containers
não. O 1º censo (do host) deu 16 TRTs abertos; pelo IPv4, que é o que o worker usa, são 11. O
TRT22 denunciou: `200` no curl do host e `403` no PHP do container, com o mesmo IPv4 de saída.

| Desfecho no IPv4 | TRTs |
|---|---|
| `200`, captcha INTERNO — direto | 3, 6, 8, 9, 10, 11, 15, 18, 20, 23, 24 |
| `200`, reCAPTCHA v2 (`6Lc3gIwUAAAAAJbnu7WMdqYXdpfGJGynnwNGpr7h`) — direto | 16 |
| `403`/`405` no IPv4, `200` no IPv6 — residencial | 4, 12, 13, 19, 22 |
| `403` nos dois — residencial | 1, 2, 5, 7, 14, 17, 21 |

Residencial IPRoyal: `200` nos 12 (2026-09-28); o proxy ISP passa em só 4 deles. Nó do residencial
cai às vezes (TRT13 deu `ConnectionException` numa volta) — o provider repete a chamada uma vez.

⚠️ `CeatTrtFonte::SEM_CEAT = [22]` é verdade só para a revenda: o TRT22 tem o app e emite pelo
mesmo contrato, só barra o nosso IPv4.

## Gaps

- [ ] Primeiro lote real de cliente pelo worker (motor provado em teste; troca do resolver provada
      no processo de prod).
- [x] Os 12 TRTs que barram o IPv4: residencial pelo `App\Support\Egresso` (ponto por TRT).
      Alternativa não feita: IPv6 nos containers abriria 4, 12, 13, 19, 22 sem proxy.
- [x] TRT16: reCAPTCHA v2 pela `RecaptchaV2Cascata`.
- [ ] Vitrine da `ceat_trt_digital` ainda descreve a cobertura da revenda (TRT2/7/10 —
      `EscopoConsulta`, textos da fonte vendida).
- [ ] PF: a vendida só aceita PJ (gate de env); a direta já aceita PF.
- [x] Física: `ceat_trt_direta` no ar em 18 TRTs (1, 2, 3, 15 + os 12 cuja CEAT oficial é o app do PJe ou que são 100% PJe).
- [ ] Física nos TRTs 5, 7, 11, 18 (navegador para o desafio JS do AWS WAF / fluxo JS), 8 (origem em 500) e 22 (origem fora do ar).

## Testes

`tests/Unit/Advocacia/CeatDigitalTrtDiretaFonteTest.php` (14, HTML real em
`tests/Fixtures/PjeCertidoes/`) + `tests/Feature/Advocacia/CeatDigitalTrtDiretaMotorTest.php` (2,
pelo `ProcessarConsultaJob`). Mutação (veredito por `str_contains`, sem checagem de documento)
derruba 3.

## Log

- **2026-09-28** — Viabilidade: contrato do app de certidões do PJe lido do bundle; emissões
  manuais no TRT15 por raiz de CNPJ, CPF e NOME (captcha lido a olho, R$ 0). O texto prova que é o
  acervo eletrônico.
- **2026-09-28** — Construído e LIGADO: provider + parser + fonte direta + resolver. 5 emissões
  reais pelo provider com 2Captcha (TRT3, 10, 15, 23 sucesso; TRT22 recusado no IPv4), 4 de 4
  captchas aceitos, R$ 0,015 cada. Censo refeito pelo IPv4: 11 TRTs.
- **2026-09-28** — Os 24 TRTs: egresso residencial por tribunal nos 12 que barram o IPv4 e captcha
  lido do `/propriedades` (reCAPTCHA no TRT16). Smoke real, raiz do BB: TRT16 (reCAPTCHA, 49 s),
  TRT1, 2, 4, 13, 22 (residencial, 17–110 s) — 6 de 6 emitidas.
- **2026-09-28** — CEAT física direta (`ceat_trt_direta` + roteador `ceat_direta`): app do PJe nos
  11 TRTs em que ele é a CEAT oficial; legado JSF no TRT1 (só físico, reCAPTCHA Enterprise) e TRT3
  (físico + PJe); sistema próprio do TRT2 (físico, sem captcha) e do TRT15 (físico + eletrônico,
  captcha de conta). Smokes reais com o BB e o CNPJ da casa em todos.
- **2026-09-28** — TRT21 (AWS WAF com captcha via CapSolver + GET) e TRT20 (app do PJe) no ar:
  física em 18 TRTs. Reconhecimento dos 6 restantes registrado na tabela "Faltam".
