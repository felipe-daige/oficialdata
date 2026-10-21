---
status: em-andamento
atualizado: 2026-10-20
owner: OficialData
tags: [provedor, origem, sicar]
---

# SICAR — fontes e integrações

## Motivo do preço no orçamento da API — 20/10/2026

- [x] As duas consultas CAR publicam justificativa de preço e situação da cota. O valor zero
  coberto pela franquia vem com `coberto_pela_cota` e consumo previsto, sem reservar unidades;
  preço avulso, acordos e piso seguem a cobrança vigente. [Contrato compartilhado](../../plataforma/api/README.md#justificativa-do-orçamento-e-situação-da-cota--20102026).

Log20/10/2026 — Contrato do orçamento validado com rede bloqueada, sem captcha ou consulta ao
SICAR; registro no [ledger](smokes.md).

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `sicar_wfs` (próprio, `car_imovel`), `sicar_demonstrativo`
(próprio, `car_demonstrativo`) e `infosimples` (a revenda, quando o env de cada fonte volta para ela).

## Caminho próprio — `car_imovel` pelo WFS do SICAR (20/10/2026)

No ar desde 20/10/2026 (`SicarWfsProvider`, default de `consultas.car_imovel_provider`). R$ 0,
sem captcha, sem navegador, sem proxy: a VPS de SP fala direto com a origem. Voltar à revenda =
`CONSULTAS_CAR_IMOVEL_PROVIDER=infosimples` + `config:cache` + reciclar workers. Sem fallback pago.

| Item | Valor |
|---|---|
| Base | `https://geoserver.car.gov.br/geoserver/sicar/wfs` (`consultas.providers.sicar_wfs.base_url`) |
| Requisição | `GET ?service=WFS&version=1.0.0&request=GetFeature&outputFormat=application/json&typeName=sicar:sicar_imoveis_<uf>&CQL_FILTER=cod_imovel='<CAR>'` |
| Camadas | 27, uma por UF; a UF é o prefixo do número |
| Número do CAR | `UF-IBGE7-código`, maiúsculo, **sem os pontos do recibo** (o site do SICAR remove igual). Validado antes de entrar no CQL; fora do formato = `fatal` sem cobrança |
| Campos | `cod_imovel`, `status_imovel` (`AT`/`PE`/`SU`/`CA`), `dat_criacao`, `data_atualizacao`, `area` (ha), `condicao`, `uf`, `municipio`, `cod_municipio_ibge`, `m_fiscal`, `tipo_imovel` (`IRU`/`AST`/`PCT`), geometria `MultiPolygon` em SIRGAS 2000 (EPSG:4674) |
| Não encontrado | JSON válido com `features: []` → `nao_encontrado` |
| Erro da origem | 🔴 vem com **`200` e XML** (`ServiceExceptionReport`) → `retry`, nunca "não encontrado" |
| Geometria | guardada no resultado (fora de `dados`) até `sicar_wfs.max_vertices` (5000); acima, só a contagem |
| Comprovante | ficha nossa (`FonteComprovanteFicha` + `FonteSemComprovanteDaOrigem`); a origem não emite documento |
| Canário | `http_sicar` (DescribeFeatureType da camada de MG) |

⚠️ A camada **não tem titular, CPF nem CNPJ**: a busca é sempre pelo número do CAR.

## Caminho próprio — `car_demonstrativo` pelo car.gov.br (20/10/2026)

No ar desde 20/10/2026 (`SicarDemonstrativoProvider`, default de
`consultas.car_demonstrativo_provider`). HTTP puro + reCAPTCHA v2 comprado (`RecaptchaV2Cascata`),
sem navegador. Voltar à revenda = `CONSULTAS_CAR_DEMONSTRATIVO_PROVIDER=infosimples`. Sem fallback pago.

| Passo | Requisição |
|---|---|
| 0. Existência | WFS acima (de graça). `features: []` → `nao_encontrado` **sem comprar captcha** |
| 1. Sessão | `GET https://car.gov.br/` (cookies `SICARCOOKIE_*`) |
| 2. Sitekey | `GET /recaptcha` → `{"recaptcha": "<sitekey>"}`, lido a cada consulta |
| 3. Token | reCAPTCHA v2 para `https://car.gov.br/#/consultar` (2Captcha levou 95 s na medição) |
| 4. Demonstrativo | `GET /imovel/demonstrativo/{car}/gerarComRecaptcha?recaptchaResponse=` |

- Resposta: `{status: "s", mensagem, dados: {cabecalho{codigo, statusImovel, condicaoAnalise, area,
  modulosFiscais, municipio, estado, dataRegistro, dataRetificacao, dataAnalise, centroide…},
  areas{situacaoRL, areaRLMinimaExigidaLei, areaRLDeclarada, areaRLP, areaRLA, areaRLANA,
  areaRLExcedentePassivo, areaAPP, areaUsoRestrito, areaRVN, areaServidaoAdministrativa,
  areaSobreposicao{OutrosImoveis,TI,UC,Assentamento}…}, restricoes[], temTI, temTQ}}`.
- 🔴 **Sinal do passivo: positivo = excedente, negativo = passivo** (é como o site exibe). O card
  dizia o contrário até 20/10/2026.
- 🔴 **Token vale UMA chamada.** O **PDF oficial** ("Demonstrativo da Situação das Informações
  Declaradas no CAR", 3 páginas) sai com um 2º token: `GET /pdf/demonstrativo/{car}/gerarComRecaptcha`
  (provado em 21/10: token 27 s, PDF 21 s). Vira o comprovante (`comprovante_bytes_base64`); se falhar,
  o dado sai igual e o comprovante é a ficha nossa. Desliga em `sicar_demonstrativo.pdf_oficial`.
- 🔴 O site trata todo `status != "s"` como "CAR não encontrado", inclusive captcha recusado. Aqui
  isso é `retry`; o "não encontrado" só sai do WFS.
- Custo: 2 tokens por consulta (JSON + PDF), ~R$ 0,02–0,04 com a corrida 2Captcha × CapSolver. Tempo: ~1–3 min.
  `CustoFonte` dá R$ 0 (provider fora de `provedores_pagos`), como SIGEF/BCB.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [x] 20/10/2026 — `car_imovel` migrada para o WFS próprio (`sicar_wfs`), prova real sem custo.
- [x] 20/10/2026 — `car_demonstrativo` pelo `car.gov.br` + reCAPTCHA v2 (`sicar_demonstrativo`).
- [x] 20/10/2026 — API das duas (`car-imovel`, `car-demonstrativo`), R$ 2,99 (`api.precos_por_fonte`).
- [x] 20/10/2026 — Smoke do `car_demonstrativo` pelo motor (`consulta:smoke-fonte`), provider próprio contra a origem real: `sucesso`.
- [x] 20/10/2026 — CAR na cota ordinária (`planos.ordinarias`, decisão do Felipe). `car_imovel` já conta; `car_demonstrativo` conta quando o custo cair abaixo de `planos.reserva_ordinaria`.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
- 2026-10-20 — `car_imovel` sai da InfoSimples para o WFS público do SICAR (R$ 0); demonstrativo mapeado, ainda na revenda.
- 2026-10-20 — `car_demonstrativo` sai da InfoSimples (car.gov.br + reCAPTCHA v2); sinal do passivo corrigido; as duas na cota e na API a R$ 2,99.
