---
status: concluido
atualizado: 2026-09-29
owner: OficialData
tags: [rpa, trf3, trf6, justica-federal, certidao, caminho-direto, custo-zero, turnstile, recaptcha]
---

# TRF3 e TRF6 — certidões da Justiça Federal por caminho próprio

## Contexto

Ordem (1) da escada nova de planos ([memory `project_planos_vs_jusfy_2026_09`]): tirar da revenda
toda certidão inclusa. O CJF unificado cobre só TRF1 a TRF5, então São Paulo/Mato Grosso do Sul
(TRF3 fora da unificada para a vendida `certidao_trf3`) e Minas Gerais (TRF6) tinham fontes próprias
na InfoSimples:

| Vendida | Revenda | Ledger `provedor_custos` até 2026-09-28 |
|---|---|---|
| `certidao_trf3` | `tribunal/trf3/certidao-distr` | **pausada** no painel deles; nunca vendeu (0 chamadas) |
| `certidao_trf6_civel` / `_criminal` | `tribunal/trf6/certidao` | 4 chamadas, R$ 0,24 cada |

As três certidões são **gratuitas na origem** (Res. CNJ 121/2010 e CJF 680/2020).

## Estado atual

- [x] Recon grátis dos três portais (bundle, rotas Ziggy, `app/info`, catálogos abertos) — 2026-09-28
- [x] Captcha de cada portal resolvido sem solver pago (autorizado pelo dono em 2026-09-28)
- [x] Robôs `POST /trf3/certidao` e `POST /trf6/certidao` no nó `rpa-cjf` (imagem delta `rpa-20260928-cjf-h-amd64`)
- [x] eproc do TRF6 por HTTP no Laravel (`EprocCertidaoCliente`)
- [x] Providers `rpa_trf3` / `rpa_trf6`, fontes diretas, par no `CaminhoDiretoResolver`
- [x] Testes: node (10) + unit (18) + motor (3), mutação no resolver e na âncora do eproc derruba 4
- [x] **NO AR em 2026-09-29**: liberadas em `advocacia.fontes_publicas_liberadas`, `config:cache` em
      app/scheduler/workers, workers com PID novo
- [x] E2E dentro do `worker-2` (registry → resolver → provider → normalizar, sem lote): TRF3 negativa
      e positiva (42 processos), TRF6 negativa nos dois portais e Positiva pelo eproc
- [ ] Acompanhar a 1ª consulta de cliente de cada uma

## Tipos sem gêmea paga (2026-09-29)

Os robôs aceitam todos os tipos dos formulários; entraram no catálogo como vendidas por si (preço
na própria chave, `consultas.fontes.*`, R$ 0 de provedor):

| Chave | Tipo | Pessoa | Prova |
|---|---|---|---|
| `certidao_trf3_criminal` | TRF3 `CRIMINAL` | PF e PJ | 2026/000006733344 (casa) e 2026/000006733363 (Mercado Livre), negativas, 14–25 s |
| `certidao_trf6_eleitoral` | TRF6 `eleitoral`, PJe + eproc | **só PF** | 17576103/2026 e 17576111/2026 (CPF autorizado), negativas, 13–16 s |

- **TRF6 eleitoral só CPF por decisão de produto**: os backends dos dois portais emitem para CNPJ, mas a
  tela do PJe recusa CNPJ nesse tipo.
| `certidao_trf3_eleitoral` | TRF3 `ELEITORAL` | **só PF** | 2026/000006733379 e 2026/000006733412 (CPF autorizado), 14–15 s |

- 🔴 **TRF3 com CPF (qualquer tipo) não saía** até a imagem `cjf-i`: com CPF o campo "Nome" some, o
  layout muda e o clique de MOUSE no `<a id="submit">` não envia (nenhum POST; o robô esperava 90 s e
  desistia — foi o lote 797). Conserto: clique e, se em 3 s não saiu o `POST /Gerar`, o robô dispara o
  handler do próprio site (`$('#submit').triggerHandler('click')`), que valida e chama
  `document.forms[0].submit()`. O eleitoral (só CPF) nasceu desse conserto.
- **Origem instável sob rajada:** depois de ~15 pedidos em minutos o `/Gerar` ficou em branco ou a Akamai
  derrubou a conexão (`ERR_HTTP2_PROTOCOL_ERROR`). O robô agora desiste em 45 s (era 90) e devolve
  `FONTE_EM_MANUTENCAO` (retry, sem cobrar). Visto 2 de 3 no eleitoral em sequência de testes.

## O achado que muda o produto: o TRF6 tem DOIS portais

O rodapé dos dois PDFs declara, e a medição confirmou:

| Portal | Cobre | Numeração |
|---|---|---|
| `sistemas.trf6.jus.br/certidao` | PJe + legados (eJur 1G, JEF Virtual, Processual/Juris/Oracle) | `17572688/2026` |
| `certidao.trf6.jus.br` | **eproc** | `4709117/2026` |

A revenda consulta **só o primeiro** (o número do smoke dela, `17332234/2026`, é da mesma série).
No mesmo dia, o Mercado Livre saiu **NEGATIVA no PJe** e com registro no **eproc**: a revenda
entregaria "nada consta" com processo correndo. A direta consulta os dois e só dá Negativa com as
duas metades negativas.

## Contratos medidos (2026-09-28, IP de produção)

### TRF3 — `web.trf3.jus.br/certidao-regional` (ASP.NET MVC)

- Borda **Akamai Bot Manager**: `curl` leva reset no HTTP/2 e timeout no HTTP/1.1. Só navegador.
- Formulário `SolicitarDadosCertidao`: `#Tipo` (`CIVEL|CRIMINAL|ELEITORAL`), `#TipoDeDocumento`
  (`CPF|CNPJ|PF_DOC_NAO_INFORMADO|PJ_DOC_NAO_INFORMADO`), `#Documento` (máscara jQuery), `#Nome`
  (opcional — o tribunal resolve pelo documento), `#TipoDeAbrangencia` (`REGIONAL|SJSP|SJMS|TRF`).
- **Cloudflare Turnstile** (sitekey `0x4AAAAAACw6VaAypDUPAQEh`): o `navegador-honesto.js` ganha o
  token em 1–15 s, às vezes sem clique, às vezes com 1–2 cliques de mouse no checkbox.
- "Emitir certidão" é `<a href="#">` que submete por JS → `POST /Gerar` devolve a certidão em
  **HTML**. O robô imprime a própria página (`page.pdf`, CSS de impressão do tribunal).
- Positiva lista cada processo: `Registro n.`, `Classe`, `Situação`, `Vara`, `Juízo`, `Tipo de Parte`.
- Desfechos: "NÃO CONSTAM"/"CONSTAM"; aviso "CNPJ inválido" em `#encapsula_validacao`;
  **"Ocorreu um evento inesperado"** para litigante gigante (CAIXA, 2 de 2, com e sem nome).

### TRF6 PJe — `sistemas.trf6.jus.br/pgp-api/api` (Angular)

| Verbo | Rota | O que é |
|---|---|---|
| GET | `certidao/tipo/s` | `[{id:1,Cível},{id:2,Criminal},{id:3,Para fins eleitorais}]` — sem captcha |
| GET | `V2/orgao` | SJMG (1º grau) + TRF6 (2º grau) — sem captcha |
| POST | `certidao` | `{spec:{"@type":PFS\|PJS, tipo, secoes:[órgãos], requerente:{documento, isPessoaFisica}}}` + header `x-token` |

- **reCAPTCHA v3.** 🔴 A chave do bundle (`6Le8WeUU…`) NÃO é a validada; a certa (`6LdAvVAg…`)
  chega em tempo de execução no `api.js?render=` que o app carrega. O robô lê dali.
- Respostas: `200 application/pdf` = negativa · `403` JSON `{id, nome…}` = há registro (abre pedido
  de análise) · `403` "recaptcha V3 falhou" = token recusado · sem token = `500`.

### TRF6 eproc — `certidao.trf6.jus.br` (Laravel + Inertia)

- `GET /consulta` → `GET /captcha/api/default` (`{key, img}`) → `POST /consulta {documento,
  tipoCertidao, captcha, captchaKey}` (JSON + `X-Inertia` + `X-XSRF-TOKEN`).
- 302 → `/certidao/{codigo}` (componente `Certidao/Negativa`, PDF em `/certidao/download/{codigo}`)
  ou → `/analise/{codigo}` (`Analise/FormularioPJ|PF`) = há registro.
- **Captcha matemático do mews/captcha** ("14 + 3"): a `key` é o `bcrypt` da resposta, então
  `password_verify` local acha em ~4 s. R$ 0, sem OCR.
- ⚠️ Seguir o 302 **com** cabeçalho de Inertia volta `409` + `X-Inertia-Location`; o cliente segue
  com GET normal e lê o `data-page` do HTML.

## Desenho

- **TRF3**: `docker/rpa/src/trf3/certidao.js` (fila própria `trf3`, Chrome honesto) → texto da tela +
  PDF no volume → `RpaTrf3Provider` → `CertidaoTrf3Documento` (veredito ancorado em "abaixo
  indicados,") → `CertidaoTrf3DiretaFonte`. Pede pelo **documento** (a revenda era nome-first).
- **TRF6**: `RpaTrf6Provider` roda o eproc primeiro (`EprocCertidaoCliente`, HTTP, grava o PDF em
  `storage/app/rpa/trf6/`), depois o robô `docker/rpa/src/trf6/certidao.js` (fila `captura`,
  navegador compartilhado) faz o PJe, `pdftotext` nas duas folhas e `pdfunite` num arquivo só.
  `CertidaoTrf6Documento` lê cada folha; `CertidaoTrf6DiretaFonteBase` junta:

  | PJe \ eproc | negativa | consta | indisponível |
  |---|---|---|---|
  | negativa | **Negativa** | Positiva | INDETERMINADO |
  | consta | Positiva | Positiva | Positiva |
  | ilegível | INDETERMINADO | Positiva | INDETERMINADO |

  "Consta" = o portal não emite negativa e abre pedido de análise manual. **Não preenchemos o pedido**
  (seria ato formal em nome do cliente). Na Positiva não vai PDF nem número: o único documento que
  existe é a negativa da outra metade.
- **Troca**: ramos explícitos em `CaminhoDiretoResolver::efetiva()`; preço é o da vendida.
  `CertidaoTrf3Fonte::pronta()` fica de pé se a revenda OU a direta estiver pronta, e sem a revenda
  liberada `aplicavelPara()` é `false` (alvo sem documento nunca cai no slug pausado).
- Sem validade: os 90 dias dos três documentos são do código de autenticidade.

## Deploy

Imagem **delta** no nó `rpa-cjf` (hoje `rpa-20260929-cjf-i-amd64`, sobre a `cjf-h`) (mesmo motivo do CJF/MPF — ver [`cjf-certidao-unificada.md`](cjf-certidao-unificada.md) §Deploy):
`rpa-20260928-cjf-h-amd64` = `FROM rpa-20260928-cjf-f-amd64` + `src/trf3/` + `src/trf6/` + o
`servidor.js` DELA com as duas rotas + `testes/trf3-trf6.test.js`. O Laravel roteia `/trf3/*` e
`/trf6/*` por `rpa.trf3.base_url` / `rpa.trf6.base_url` (`RpaClient::baseUrlDe`).

```bash
docker run --rm --entrypoint cat felipedaige/oficialdata:rpa-20260928-cjf-f-amd64 /app/src/servidor.js > src/servidor.js
# reaplicar os 2 imports + as rotas 'POST /trf3/certidao' e 'POST /trf6/certidao'
docker build -t felipedaige/oficialdata:rpa-<data>-cjf-<letra>-amd64 .
docker compose --profile rpa up -d --no-deps rpa-cjf
docker exec oficialdata-rpa-cjf-1 sh -c 'cd /app && node --test testes/trf3-trf6.test.js testes/mpf.test.js testes/cjf.test.js'
```

⚠️ A `cjf-g` foi ao ar com um defeito no TRF3 (trocar a abrangência DEPOIS de digitar o documento
fazia o próprio site acusar "CNPJ inválido", e a espera não olhava `#encapsula_validacao`). Nenhum
cliente viu: a direta só foi liberada na `cjf-h`.

## Positiva do TRF6: pedido de análise (em medição)

Os dois portais só emitem NEGATIVA pela internet; havendo registro, a certidão sai depois de análise
manual do tribunal, por e-mail. Contrato medido em 2026-09-29, só PJ:

| | eproc (`certidao.trf6`) | PJe (`sistemas.trf6`) |
|---|---|---|
| Formulário | `POST /analise/{codigo}` (Inertia + XSRF): `documento`, `telefone`, `email`, `inscricaoEstadual` (opcional) | `PUT certidao/{id}/requerimento` (FormData `requerimento` JSON + `x-token` reCAPTCHA `processarPichada`): e-mail ×2, endereço e observação opcionais, documentos comprobatórios **opcionais** |
| Depois | `302 /analise/enviada/{codigo}` → `Analise/EnviadaAnalise` | o tribunal manda **link de confirmação** por e-mail (`PUT certidao/{id}/requerimento/{token}`) — precisa ser clicado |

- PF exige nome da mãe, naturalidade, RG e nascimento — dados que não temos. **Fica fora.**
- Telefone: `advocacia.requerimento.telefone` (o mesmo do requerimento ao DEPRO). E-mail: um endereço
  do catch-all por pedido (`EmailPedidoCertidao`); resposta sem pedido aberto cai na quarentena
  (`CertidaoEmailQuarentena`, domínio `trf6.jus.br`).
- 🧪 **Pedido-teste real (1):** eproc, cível, Mercado Livre (`03007331000141`), 2026-09-29 06:24,
  código `01M3P7NR1TW4QX5XYA02ZYTEZ5`, resposta para `certidoes-d9df4075@oficialdata.com.br`.
  **Medir:** prazo, forma da resposta (PDF anexo? link?) e se a positiva lista os processos. A
  automação (pedido pelo motor + `FonteEntregaEmail`) só se constrói depois dessa resposta.

## Latência (produção)

| Certidão | Ponta a ponta |
|---|---|
| TRF3 (robô) | 13–27 s — o Turnstile varia de 1 a 15 s |
| TRF6 eproc (HTTP) | 4–7 s |
| TRF6 PJe (robô) + junção | 6–10 s |

## Gaps

- **Positiva do TRF6 sem relação de processos.** O tribunal só entrega a relação pelo pedido de
  análise, e isso não se automatiza. O card diz em qual portal há registro.
  - 🔴 **Tentado em 2026-09-29, bloqueado na origem:** completar a lista pela consulta processual do
    eproc (`eproc1g.trf6.jus.br`, a mesma da `trf6_eproc_processos`). O portal agora tem F5 com
    desafio JS e barra **datacenter e IP estrangeiro**: direto (Hostinger BR) → "Acesso Bloqueado";
    `curl` por ISP (🇬🇧 Londres) e mobile (🇮🇹 Milão) → desafio TSPD; **Chrome honesto** pelos
    mesmos dois → passa o desafio (33–37 s) e cai em "Acesso Bloqueado" com ID de suporte. Falta
    medir a única saída que sobra, **residencial BR** (IPRoyal com `402`, sem saldo). Consequência
    colateral: a própria `trf6_eproc_processos` (à venda, sem uso) não entrega desde então.
  - **2026-09-29 05:10 — pedido de liberação enviado** a `defesa.cibernetica@trf6.jus.br` (de
    `contato@`, assinado por Felipe Daige), IP `179.199.144.223`, ID de suporte `18311979261656418303`.
    Com o IP liberado, a lista volta por HTTP direto (só o captcha, ~R$ 0,015), sem residencial nem
    navegador. Contornar o bloqueio (residencial + Chrome) foi medido viável (~2,6 MB/acesso) e
    **descartado**: o tribunal bloqueou de propósito.
- **TRF3 para litigante gigante** ("evento inesperado") sai INDISPONÍVEL sem cobrar; não há outro
  caminho automático.
- A chave do reCAPTCHA do PJe é lida em tempo de execução; se o TRF6 ligar enforcement de score e o
  navegador compartilhado cair, trocar por `navegador-honesto.js` antes de pensar em solver.
- A mudança de mews/captcha para o modo não matemático quebraria o eproc (`resolverCaptcha` → null →
  INDETERMINADO do eproc, sem cobrar); o cliente registra `trf6-eproc` no log.

## Testes

- `docker/rpa/testes/trf3-trf6.test.js` — leitura das telas e do 403 do PJe (10)
- `tests/Unit/Advocacia/CertidaoTrf3Trf6DiretaFonteTest.php` — documentos sobre os textos reais
  (`tests/Fixtures/Trf3/`, `tests/Fixtures/Trf6/`), providers, tabela de veredito, captcha, resolver (18)
- `tests/Feature/Advocacia/CertidaoTrf3Trf6DiretaMotorTest.php` — pelo `ProcessarConsultaJob` (3)

## Log

- 2026-09-28 — recon dos três portais (R$ 0); pedidos de teste ao TRF3 (2026/000006717933 e
  seguintes), ao PJe (17571469/2026 e seguintes) e ao eproc (4707761/2026 e seguintes), CNPJs da casa,
  do Mercado Livre, da CAIXA e da Unimed-BH.
- 2026-09-29 — no ar pelo nó `rpa-cjf` (`cjf-h`), liberadas as três diretas; E2E no `worker-2`.
- 2026-09-29 — `certidao_trf3_criminal` e `certidao_trf6_eleitoral` no catálogo (sem gêmea paga).
- 2026-09-29 — imagem `rpa-20260929-cjf-i-amd64`: TRF3 com CPF consertado, espera do Turnstile por sondagem (−2 a 3 s), desistência em 45 s; `certidao_trf3_eleitoral` no catálogo. Rota do comprovante aceitava só letras na chave → 404 em toda fonte com dígito (lote 797); corrigida.
