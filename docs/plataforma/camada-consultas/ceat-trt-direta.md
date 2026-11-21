---
status: em-andamento
atualizado: 2026-10-01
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

**Busca processual nacional (13/11/2026):** a mesma emissão, com o TRT fixo, roda nas 24 regiões
dentro da busca da API (`CeatDigitalTrtNacionalFonte`, `ceat_trt_digital_nacional_trt{N}`) — ver
[busca nacional §10](../api/busca-processual-nacional.md). Tirar a direta da lista de liberadas tira
as 24 da busca também.

**Física na busca nacional (16/11/2026):** `CeatTrtNacionalFonte` (`ceat_trt_nacional_trt{N}`) roda a
física com o TRT fixo só nos TRTs sem estratégia `pje` (1, 2, 3, 5, 7, 11, 15, 18, 21), e só onde o
caminho direto está pronto. Gate = liberação da `ceat_trt_direta`. Ver
[busca nacional §11](../api/busca-processual-nacional.md).

## CEAT "física" (`ceat_trt`) — `ceat_trt_direta`, um sistema por TRT

A `ceat_trt` não tem contrato único: cada TRT emite a CEAT oficial no SEU sistema. A fonte direta
é uma só (`CeatTrtDiretaFonte`, preço da vendida) e o provider `ceat_direta`
(`CeatDiretaProvider`) roteia por tribunal. Todas as estratégias devolvem o mesmo `data[0]`
(veredito, número, código, emissão, validade, `acervo`, documento certificado × consultado,
processos por vara, PDF). TRT sem estratégia = a revenda segue.

| Estratégia | TRTs | Sistema | Acervo | Captcha / egresso |
|---|---|---|---|---|
| `pje` | 4, 6, 9, 10, 12, 13, 14, 16, 17, 19, 20, 23, 24 | app de certidões do PJe (a CEAT oficial do tribunal É ele; a revenda já entregava esse documento). TRT24: selo "100% PJe" — não há acervo físico. TRT20: a página oficial de certidões só leva ao app do PJe | eletrônico | como a digital |
| ~~`legado`~~ | 1 | `ceat.trt1.jus.br` (JSF "feitosTrabalhistas") | **só físico** (SAPWeb) | reCAPTCHA Enterprise caixa visível, CapSolver pela mesma sessão residencial. 🔴 **DESLIGADO desde 2026-10-01** (`CEAT_LEGADO_TRTS=3`): token recusado 4 de 4. A física do RJ voltou à revenda (validada: `tribunal/trt1/ceat`, `200`, 132 s) |
| `legado` | 3 | `certidao.trt3.jus.br` (mesmo sistema) | físico (SIAP1/2) + PJe | imagem 5 chars, direto |
| `trt2` | 2 | `aplicacoes10.trt2.jus.br/certidao_trabalhista_eletronica` | **só físico** | sem captcha, direto; exige o NOME do alvo |
| `trt15` | 15 | `ceat.trt15.jus.br/ceat/certidaoAction.seam` (RichFaces) | físico + eletrônico | CONTA em imagem; residencial |
| `trt21` | 21 | `apps.trt21.jus.br/certidao-web` — `GET service/certidao/portipo/{CPF\|CNPJ}?documento=…&tipoNome=R` → PDF | físico (SAP1/2) + PJe | AWS WAF com captcha: `aws-waf-token` do CapSolver na mesma sessão residencial, ~1 em 2 não abre (até 3 voltas); o reCAPTCHA v3 do app está desligado |
| `rpa` | 7, 18 (5 e 11 prontos, fora da lista) | nó `rpa-ceat` (`POST /ceat/emitir`, `CeatRpaProvider` + parser `CeatRpaDocumento`) — detalhe abaixo | 5, 11, 18: físico + eletrônico · 7: **só físico** (SPT-1/SPT-2) | ver §"Rota de navegador" |

- 🔴 **Seção "só pelo nome" = possível homônimo** (TRT1 e TRT2 imprimem processos de réus SEM
  CPF/CNPJ achados pela grafia do nome). Fica fora do total e de `processos_cnpj`, num grupo
  rotulado, e a mensagem avisa.
- TRT15: POST na URL LIMPA — o `;jsessionid=` do action conflita com o cookie do balanceador (302
  e sessão perdida). O OCR da conta devolve ora a expressão, ora o resultado.
- PDFs lidos pelo extrator PHP (texto achatado, acento vira `?`) — regex tolerante, sem depender
  da ordem das linhas.

### Rota de navegador — nó `rpa-ceat` (TRT5, 7, 11, 18) — 2026-09-29

**Cobertura publicada:** a vitrine e o `/app/status` leem `CeatTrtFonte::coberturaPorTrt()`, que conta
como DISPONÍVEL o TRT com caminho direto pronto (`CeatDiretaProvider::pronta`). Com a rota no ar:
**26 de 27 UFs** — fora só PI (TRT22, sem sistema). Lista de TRTs: `CEAT_RPA_TRTS`;
tirar um devolve ele à revenda, sem deploy (`config:cache` + `queue:restart`). Padrão hoje: `7,18`.

**Onde o operador vê o caminho de cada TRT:** `/app/admin/provedores`, tabela "CEAT por TRT — por onde
sai agora" (`App\Support\Consultas\CaminhosCeat`, mesmas regras do resolver).

Código: robô em `docker/rpa/src/ceat/` (um arquivo por TRT + `comum.js` + despachante `certidao.js`),
provider `CeatRpaProvider`, parser `PjeCertidoes\CeatRpaDocumento`, pontos de egresso
`trt{n}_ceat_rpa` (onde = compose). O robô emite, grava o PDF em `storage/app/rpa/ceat/` e devolve o
texto do `pdftotext -layout`; o Laravel decide o veredito, lê e APAGA o PDF (a fonte o arquiva).

| TRT | Sistema | Como sai | Medido (CNPJ da casa · Banco do Brasil) |
|---|---|---|---|
| 5 | `www.trt5.jus.br/certidao-eletronica/1` (Drupal) | residencial; desafio JS da AWS (o Chrome passa) → captcha VISUAL → 2Captcha `AmazonTask` com o nosso proxy → `ChallengeScript.submitCaptcha(voucher)` + reload (até 5). Formulário → "Verificar" → `#trt5-ceat-emitir`. 🔴 O "relatório" (`/exibe-relatorio`) é **HTML** para imprimir: o robô abre na mesma aba e gera o PDF pelo `page.pdf()` | negativa 146 s (2 vouchers) · positiva **2.910** processos, 133 s (1 voucher). 2 de 4 corridas morreram no desafio: por isso o despachante refaz com IP novo |
| 7 | API `api-servicos.trt7.jus.br/api/processos-fisicos/certidao/acoes-trabalhistas?cpfCnpj=` | 🟢 **HTTP puro, sem captcha, IPv4 direto** — o front Angular devolve o mesmo `index` para toda URL, mas a API que ele chama é aberta (contrato lido do bundle `main.*.js`). No nó só pelo `pdftotext`: a positiva usa fonte com glifos que o extrator PHP da casa não decodifica (a frase do veredito vira `????`) | negativa 3,5 s · positiva **3.205**, 16–19 s, 760 KB. A tabela lista co-réus (inclusive PF com CPF) e parte o número CNJ em duas linhas — o parser casa as metades pela ordem |
| 11 | `certtrab.trt11.jus.br/ceat` (PrimeFaces) | **ISP** do IPRoyal (IP fixo; direto = `403` do CloudFront). Desafio AWS em cada navegação (com recarga quando o botão seguinte não aparece); rádio → documento (máscara) → blur monta o reCAPTCHA v2 (`6LewexUTAAAAAN9UITeiyvGLBUBx3OeHRENSQEbr`, token do 2Captcha no `g-recaptcha-response`) → "Confirmar" (AJAX) → "Baixar" (anexo, pasta de download do Chrome). A borda também barra o AJAX com `405` + captcha no CORPO: voucher desse corpo, `challenge.js` carregado na página, reenvio. 🔴 **Toda emissão NOVA dá `504`** no "Confirmar" (limite de 60 s do CloudFront), até de CNPJ sem processo; a origem termina depois e guarda a certidão, e o pedido seguinte a devolve — o robô espera 60 s/120 s e pede de novo | negativa 50–104 s ✅ (CNPJ novo de SC: `504` na 1ª, certidão na 2ª). **Positiva: não sai por caminho nenhum** — BB, Petrobras (repetida 1 h depois), Ambev, Atacadão e Renner dão `504` sempre e nunca ficam guardadas. TRT11 FORA de `CEAT_RPA_TRTS`; segue na revenda |
| 18 | `sistemas.trt18.jus.br/consultasPortal/pages/Processuais/Certidao.seam` (Seam) | IPv4 direto, Chrome (HTTP puro não rende o formulário). Requerente = **dono da conta** (`SolicitanteConta`: `nome_solicitante` + `cpf_solicitante`; sem ele a fonte não se aplica — nunca identidade inventada). Captcha numérico de 5 dígitos (imagem por `fetch` na página → 2Captcha) → "Verificar" → painel "Confirma emissão para <nome na Receita>?" → download. 🔴 A aba "em andamento" emite UM grau por vez (`procs1G`/`procs2G`): o robô pede os DOIS e junta com `pdfunite` | negativa 27 s (1º grau) / 53 s (dois graus) · positiva BB **243** (1º grau + originárias do 2º), 55–77 s |

🔴 **Armadilhas pagas nesta rota:**

- **Máscara comendo dígito:** no TRT11 o 1º dígito foi parar no fim e a certidão saiu para
  `31.129.700/0010-76` no lugar de `63.112.970/0001-07` — veredito de outra empresa. `digitarComMascara`
  põe o cursor em 0 e confere o valor final; a fonte ainda recusa certidão de outro documento
  (INDETERMINADO), e o teste cobre os dois lados.
- **Saída por TRT:** o TRT5 bloqueia IP de fora do Brasil (`/acesso-localizacao-atual`) — o ISP do
  IPRoyal não passa, só o residencial `country-br`; o TRT11 aceita o ISP (IP fixo, custo fixo, sem
  franquia de GB). `RPA_CEAT_ISP_TRTS` (padrão `11`) escolhe; sem ISP, cai no residencial.
- **`402` do IPRoyal = nosso saldo**, não a origem. A ponte registra e o erro sai como
  `CREDENCIAL_RECUSADA` "sem saldo" — sem isso o sintoma era "o TRT não abriu".
- O semáforo global do nó é 1: a rota NÃO usa `emFila`; há uma fila por TRT (até 3 Chromes, 2 GB).
- Custo de captcha por certidão (em `provedor_custos` pelo `price`): voucher AWS ~R$ 0,008, reCAPTCHA
  ~R$ 0,015, imagem ~R$ 0,004 (TRT18 compra 2). TRT7: R$ 0.

Não fazem parte da rota: **8** (`cnt.trt8.jus.br`, reCAPTCHA v3 aceito, mas a origem devolvia `500`
em todo critério) e **22** (`siscle.trt22.jus.br/CEAT/`, `404 default backend`). Reverificados em
2026-09-29 — ver Log.

🔴 Dependência: TRT5, 11 (e a digital de 12 TRTs, TRT1, TRT15, TRT21) saem pelo **residencial do
IPRoyal**. Em 2026-09-28 **e de novo em 2026-09-29 (~01:38 SP)** o saldo zerou (`402`) e todos esses
pontos caem juntos; vencimento e consumo em `/app/admin/provedores` (`provedores.mensalidades.iproyal_*`).

### Deploy do nó `rpa-ceat` (2026-09-29)

Mesma receita do CJF (`rpa/cjf-certidao-unificada.md` §Deploy): a imagem do `rpa-1` não é deste
working tree e recriá-lo mata o login gov.br. Imagem **delta** `rpa-20260929-ceat-amd64` =
`FROM rpa-20260928-cjf-h-amd64` + `src/ceat/` + `navegador-honesto.js` (aceita args extras, p/ o
`--proxy-server` da ponte) + o `servidor.js` DELA com a rota + `testes/ceat.test.js`. Contexto de
build em `assets-privados/rpa/releases/20260929-ceat/` (local).

```bash
docker run --rm --entrypoint cat felipedaige/oficialdata:rpa-20260928-cjf-h-amd64 /app/src/servidor.js > src/servidor.js
# reaplicar o import de ./ceat/certidao.js e a linha 'POST /ceat/emitir'; copiar src/ceat e o navegador-honesto.js da árvore
docker build -t felipedaige/oficialdata:rpa-<data>-ceat-<letra>-amd64 .
docker compose --profile rpa up -d --no-deps rpa-ceat
docker exec oficialdata-rpa-ceat-1 sh -c 'cd /app && node --test testes/ceat.test.js'
```

Credenciais só por env do compose (`RPA_PROXY_RESIDENCIAL_*` → `RPA_CEAT_PROXY_*`, `TWOCAPTCHA_KEY`).
Laravel: `rpa.ceat.base_url` (`RPA_CEAT_BASE_URL`, padrão `http://rpa-ceat:3000`) + `config:cache` em
app/worker/scheduler + `queue:restart` (conferir PID).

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
- [x] Vitrine: card da digital "24 TRTs"; painel da física conta o caminho direto (26 de 27 UFs desde a rota `rpa-ceat`).
- [ ] PF: a vendida só aceita PJ (gate de env); a direta já aceita PF.
- [x] Física: `ceat_trt_direta` no ar em 18 TRTs (1, 2, 3, 15 + os 12 cuja CEAT oficial é o app do PJe ou que são 100% PJe).
- [x] Física nos TRTs 7 e 18 pela rota de navegador `rpa-ceat` (2026-09-29).
- [ ] TRT5: provado (negativa + positiva), mas o voucher da AWS caiu para 1 em 5–7 na manhã de 2026-09-29 (~8 min por certidão, acima do prazo da consulta) — fora da lista, na revenda. Religar quando a taxa voltar (`CEAT_RPA_TRTS=5,7,18`); medir pelo log `ceat: voucher da AWS aplicado` do nó. **Remedido 2026-10-01 15h20:** segue ruim. 1 de 2 emissões saiu (89 s, 2 vouchers); a outra desistiu depois de 328 s e 10 vouchers, com troca de IP. Continua fora.
- [ ] TRT11: negativa provada (pelo ISP); positiva NÃO sai — toda pesquisa com processo estoura o `504` da borda e a origem não guarda. Reverificar de tempos em tempos; enquanto isso, revenda.
- [ ] 8 (origem em 500) e 22 (fora do ar) dependem do tribunal.

## Testes

`tests/Unit/Advocacia/CeatDigitalTrtDiretaFonteTest.php` (14, HTML real em
`tests/Fixtures/PjeCertidoes/`) + `tests/Feature/Advocacia/CeatDigitalTrtDiretaMotorTest.php` (2,
pelo `ProcessarConsultaJob`). Mutação (veredito por `str_contains`, sem checagem de documento)
derruba 3.

Rota `rpa-ceat`: `tests/Unit/Advocacia/CeatRpaTest.php` (12, texto REAL das 7 certidões em
`tests/Fixtures/PjeCertidoes/rpa_trt*.txt` — co-réus PF anonimizados no TRT7, requerente mascarado no
TRT18) + `docker/rpa/testes/ceat.test.js` (8: ponte com credencial no 1º CONNECT, `402` → sem saldo,
TRT18 sem requerente recusa, sessão residencial nova por pedido). Mutações (veredito do TRT18 pela
1ª seção; linha sem documento contada como do alvo) derrubam 2.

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
- **2026-09-29** — Cobertura publicada corrigida (caminho direto conta como disponível: 25/27 UFs;
  card da digital "24 TRTs"). Reconhecimento com Chrome real de TRT5 (voucher AWS via 2Captcha) e
  TRT18 (campos do formulário) registrado para a rota `rpa-ceat`.
- **2026-09-29** — Rota de navegador `rpa-ceat` NO AR para TRT5, 7 e 18 (física em 21 TRTs; 26 de 27
  UFs). Negativa (CNPJ da casa) e positiva (BB) reais em cada um: TRT5 2.910 processos (voucher AWS
  pelo 2Captcha), TRT7 3.205 (API aberta, sem captcha — o reconhecimento anterior não a tinha achado),
  TRT18 243 (dois graus, requerente = dono da conta). TRT11: negativa ok, positiva pendente (pesquisa
  longa na origem + residencial com `402`). E2E pelo `app-1` e smoke `consulta:smoke-fonte` no worker.
- **2026-09-29** — Reverificados: TRT8 segue `500` na emissão (`cnt.trt8.jus.br/certidao/emitir`,
  critérios `RAIZ_CNPJ` e `CPF`, token reCAPTCHA v3 do próprio Chrome — o front está no ar); TRT22
  segue `404 default backend`.
- **2026-09-29** — TRT11 pelo **ISP** (o residencial seguia `402`): negativa ok. Achado: toda emissão
  NOVA dá `504` na borda e a certidão fica guardada para o pedido seguinte — o robô agora espera e
  repete. Positivas (BB, Petrobras 1 h depois, Ambev, Atacadão, Renner) nunca completam: TRT11 segue
  fora. TRT5 pelo ISP: recusado por geolocalização (IP fora do Brasil) — fica no residencial.
- **2026-09-29 (manhã)** — Residencial recarregado. TRT5 pelo caminho de produção estourou os 600 s
  duas vezes: dos vouchers da AWS, só 2 de 14 abriram a página (de madrugada, 1 em 2), e ~8 min
  por certidão. Correções: prazo do pedido no nó (`RPA_CEAT_ORCAMENTO_MS`, 540 s; não abre volta nem
  compra voucher sem tempo), espera do 2Captcha limitada ao prazo, log por voucher, emissão que
  tolera a navegação do `POST 303` (dava "não emitiu" com a certidão pronta), +300 s de orçamento
  do job quando o lote tem `ceat_trt`. TRT5 saiu da lista (`CEAT_RPA_TRTS=7,18`) — segue na revenda.
- **2026-09-29** — Painel do operador: `/app/admin/provedores` mostra, por TRT, se a física e a
  digital saem pelo caminho próprio ou pela revenda (hoje: física 20 de 24, digital 24 de 24).

- **2026-10-01** — Teste ao vivo dos 30 caminhos (CNPJ `33560529000119`, negativa em todos os que
  emitiram). App do PJe: **23 de 24** (6–35 s, R$ 0,015). O TRT21 falha porque a própria API dele
  (`/pje-certidoes-api/api/propriedades`) responde `500 ARQ-001` pelo residencial: problema da
  origem, e a digital do RN fica indisponível sem cobrar (a revenda nunca teve). Física por sistema
  próprio: TRT2, 7, 15 e 21 ok. TRT3 ok, com o OCR de imagem errando 2 de 4 (a passada de auto-retry
  do job cobre). **TRT1 recusado 4 de 4** ("Não foi possível confirmar que a consulta é legítima"):
  saiu da rota por `ceat_legado.ativos` (`CEAT_LEGADO_TRTS`, padrão `3`), e o RJ voltou à revenda,
  validada ao vivo. Religar o TRT1 exige outro jeito de passar o reCAPTCHA Enterprise (provável
  Chrome honesto no `rpa-ceat`, como o TRT5). TRT5 remedido: segue fora (1 de 2, 10 vouchers na que
  falhou).
- **2026-10-01** — 🔴 **O residencial zerou em 2 dias, e 98% era o Chrome.** Medido no TRT1 com a
  ponte contando bytes por destino: 49 MB por pedido, sendo 37 MB de `optimizationguide-pa` e 12 MB de
  `*.gvt1.com` (modelos e atualização de componentes, rebaixados a cada pedido porque o perfil nasce
  limpo), contra 0,93 MB da origem + reCAPTCHA. A ponte (`comum.js`, `ehFundoDoChrome`) agora manda
  esses destinos DIRETO pelo IP do contêiner, sem bloquear (o navegador faz o mesmo, só não pela saída
  paga), e loga `ceat: consumo do proxy no pedido` com os KB. Imagem delta `rpa-20261001-ceat-b-amd64`
  (FROM a de 2026-09-29 + `comum.js` + teste); 11/11 testes do nó; TRT7 emitido depois do deploy.
- **2026-10-01** — **TRT1 pelo Chrome honesto: NÃO passa. Não refazer sem fato novo.** Três tentativas
  pelo `rpa-ceat` (residencial): (1) token `RecaptchaV2EnterpriseTask` do 2Captcha, pelo mesmo proxy e
  UA, injetado → *"Não foi possível confirmar que a consulta é legítima"*; (2) clique honesto na caixa
  → desafio de imagens; (3) desafio resolvido pelo 2Captcha `GridTask` (o Chrome clica, a
  classificação acertou) → o Google responde cada "Verificar" com um desafio NOVO (motos → bicicletas
  → ônibus, 5+ rodadas em 9 min). Sessão marcada como robô. Achados úteis para outra rota: a máscara do
  CNPJ come o 1º dígito se digitar antes dela montar (`digitarComMascara`); o `#recaptcha-anchor`
  chega depois do iframe (esperar visível); clique em ladrilho de iframe OOPIF é `elementHandle.click()`,
  coordenada de `boundingBox` + `page.mouse` não pega. TRT1 segue na revenda.