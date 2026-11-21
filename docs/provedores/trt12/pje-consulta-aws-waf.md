---
status: concluido
atualizado: 2026-11-13
owner: OficialData
tags: [judicial, tribunal, trt12, aws-waf, pje-consulta-api, rpa-tjes]
---

# TRT12 — consulta processual atrás do AWS WAF

[Visão geral](README.md) · [Fontes](fontes.md) · [Contrato da família PJe/TRTs](../../produtos/monitoramento-processos/proxy-residencial-e-os-24-trts.md)

## O que a borda faz (medido em 13/11/2026, só GETs grátis)

| Cliente | `/consultaprocessual/` | `/pje-consulta-api/api/*` |
|---|---|---|
| `curl`/Laravel direto (datacenter) | — | `403` CloudFront (919 b) |
| `curl`/Laravel pelo residencial, sem cookie | `202` + desafio JS | `403` CloudFront |
| Chrome honesto + residencial | `202` → token em ~10 s → "Consulta Processual" | `400 ARQ-033` (passou a borda) |
| Laravel com o token, **na mesma sessão residencial** | — | `propriedades` `200`, `dadosbasicos` `400 ARQ-033` |
| Laravel com o token, **noutra sessão** ou direto | — | `403` |
| Laravel com token + mesma sessão, **sem `sec-ch-ua`/`Sec-Fetch-*`** | — | `403` (remedido no deploy) |
| idem **com** client hints (UA da config ou do Chrome) | — | `200` |

- É a ação **Challenge** do AWS WAF (`challenge.js`, sem imagem). O `403` da remedição anterior era de chamada sem o token, não de regra no caminho.
- 🔴 **Client hints obrigatórios:** sem `sec-ch-ua` e `Sec-Fetch-*` o token válido no mesmo IP leva `403`. `PjeConsultaApiProvider::cabecalhosDeNavegador()` os monta coerentes com o UA da config; o renovador e o provider usam.
- 🔴 **O token é preso ao IP de saída.** Por isso o token e a sessão residencial (`session-<id>` do IPRoyal) andam juntos.
- O cookie diz ~4 dias de validade. Ainda valia 5 min depois na mesma sessão. A validade que usamos é a da sessão pegajosa (`lifetime-30m`), com folga: **20 min**.

## Como roda

1. `PjeConsultaApiProvider::consultar()` vê `aws_waf: true` no portal (`consultas.providers.pje_consulta_api.portais.trt12`) e pede o passaporte a `PassaporteAwsWaf::obter('trt12')`.
2. Sem passaporte válido, `RenovadorAwsWaf` sorteia `waf<hex>`, chama `RpaClient::awsWafToken()` → `POST /aws-waf/token` no nó **`rpa-tjes`** (`docker/rpa/src/tjes/aws-waf.mjs`). O Chrome honesto entra pela ponte com **essa** sessão e devolve o token.
3. O renovador confere o par em `propriedades` (`200`) antes de guardar. Token recusado não vira passaporte.
4. As três chamadas da família (dadosbasicos → captcha → ficha) saem pela sessão do passaporte, com `Cookie: aws-waf-token=…`. Não trocam de nó entre tentativas, porque isso mataria o token.
5. `403` no meio: o passaporte é invalidado e a consulta responde `retry` (`MSG_AWS_WAF`). A próxima consulta renova.

Lock por portal: consultas simultâneas abrem **um** Chrome. Custo por renovação: ~10 s de Chrome e ~0,6 MB de residencial, sem captcha pago. O captcha do PJe continua no mesmo valor da família, ~R$ 0,015 por processo.

## Configuração

| Chave | Valor |
|---|---|
| `consultas.providers.pje_consulta_api.portais.trt12` | `url`, `via_proxy_residencial: true`, `aws_waf: true` |
| `consultas.providers.pje_consulta_api.aws_waf.validade_min` | `PJE_AWS_WAF_VALIDADE_MIN`, 20 |
| `consultas.providers.pje_consulta_api.aws_waf.veto_min` | `PJE_AWS_WAF_VETO_MIN`, 60: lembra o "não" do CAPTCHA de imagem |
| `rpa.tjes.base_url` | o `/aws-waf/` é roteado ao nó TJES (`RpaClient::baseUrlDe`) |
| `rpa.tjes.timeout_waf` | `RPA_TJES_TIMEOUT_WAF`, 90 s |
| imagem do nó | `felipedaige/oficialdata:rpa-20261113-tjes-waf-a-amd64` (`docker/rpa/Dockerfile.tjes-waf`) |

## O que NÃO cobre — TRT3

O TRT3 usa a ação **CAPTCHA** do AWS WAF (`captcha.js` + `captcha-container`, grade de imagens). O Chrome honesto ganha o token do desafio silencioso, mas a API segue em `405`. `aws-waf.mjs` devolve `CAPTCHA_VISIVEL`, não recuperável, e o passaporte veta por 60 min. O voucher pago do 2Captcha (`AmazonTask`, `ceat/comum.js::passarAws`) foi medido com OK do Felipe em 13/11: aplicado sem erro, mas a borda continuou pedindo o CAPTCHA; nenhuma saída hoje. O nó já recebe `TWOCAPTCHA_KEY` para essa medição.

## Estado

- [x] Medição da borda e do vínculo ao IP (13/11/2026)
- [x] Rota `POST /aws-waf/token` no nó (testes `docker/rpa/testes/tjes.test.mjs`); função real exercida no nó vivo a partir de `/tmp`: TRT12 deu token em 9,9 s, TRT3 deu `CAPTCHA_VISIVEL`
- [x] Passaporte, renovador, provider e as fontes `trt12_pje_consulta_api_{primeiro,segundo}_grau` (testes `tests/Unit/Consultas/AwsWaf/AwsWafTrt12Test.php`)
- [x] Recriar o `rpa-tjes` na imagem `tjes-waf-a` + `config:cache` + `queue:restart` (13/11, 22h)
- [x] Smoke de um processo real: `0001082-19.2026.5.12.0027`, sucesso em 25,3 s, 1 captcha (~R$ 0,015), OK do Felipe
- [x] Liberar as duas chaves em `$fontesPublicasValidadas` (`config/advocacia.php`) e nas listas do `FontesSpPublicacaoTest`

## Log

- 2026-11-13 — Borda medida, token preso ao IP provado, caminho completo implementado; falta deploy do nó, smoke pago e liberação.
- 2026-11-13 — Deploy do nó; 1º smoke deu `retry` (403 na conferência): faltavam client hints. Corrigido; smoke sucesso em 25,3 s; gate aberto.
- 2026-11-13 — TRT3 com voucher pago: 3 vouchers AmazonTask (1 sem solução em 120 s, 2 aplicados com `submit ok`) e a página voltou ao CAPTCHA nos dois; API seguiu `405`. Parado.
