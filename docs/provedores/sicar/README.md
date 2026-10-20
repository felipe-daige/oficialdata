---
status: em-andamento
atualizado: 2026-10-20
owner: OficialData
tags: [provedor, origem, sicar]
---

# SICAR — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `sicar_wfs` (próprio, `car_imovel`) e `infosimples`
(`car_demonstrativo`, e `car_imovel` quando `CONSULTAS_CAR_IMOVEL_PROVIDER=infosimples`).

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

## Demonstrativo — ainda na revenda

`car_demonstrativo` segue na InfoSimples (R$ 0,24). Caminho próprio identificado: API do
`car.gov.br`, `GET /imovel/demonstrativo/{car}/gerarComRecaptcha?recaptchaResponse=` (JSON) e
`/pdf/demonstrativo/{car}/gerarComRecaptcha` (PDF), atrás de **reCAPTCHA v2** (sitekey público em
`GET /recaptcha`; `/recaptcha/habilitado` = `true`). Resolver com `RecaptchaV2Cascata`, sem
navegador. Formato do JSON **não medido**: exige token pago do solver (~R$ 0,01–0,02 por chamada),
só com aprovação.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [x] 20/10/2026 — `car_imovel` migrada para o WFS próprio (`sicar_wfs`), prova real sem custo.
- [ ] `car_demonstrativo` pelo `car.gov.br` + reCAPTCHA v2 (aguarda aprovação do custo do token).
- [ ] API pública das duas fontes (`EspecificacaoApi` + `CatalogoApisProprias`), depois do caminho próprio.
- [x] 20/10/2026 — CAR na cota ordinária (`planos.ordinarias`, decisão do Felipe). `car_imovel` já conta; `car_demonstrativo` conta quando o custo cair abaixo de `planos.reserva_ordinaria`.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
- 2026-10-20 — `car_imovel` sai da InfoSimples para o WFS público do SICAR (R$ 0); demonstrativo mapeado, ainda na revenda.
