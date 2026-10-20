---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, sicar]
---

# SICAR — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-10-20 — sondagem do caminho próprio, R$ 0

Escopo: GETs públicos a partir da VPS de produção (SP), sem token de captcha e sem chamada à
InfoSimples. CAR de teste é o do ledger da InfoSimples de 31/08 (Araçuaí/MG).

- **Dados do imóvel = WFS público do GeoServer do SICAR, sem captcha nem navegador.**
  `https://geoserver.car.gov.br/geoserver/sicar/wfs`, uma camada por UF (`sicar:sicar_imoveis_<uf>`,
  27 camadas), `GetFeature` + `outputFormat=application/json` + `CQL_FILTER=cod_imovel='<CAR>'`.
  `200` em 0,13 s, 1 feição: `cod_imovel`, `status_imovel` (`AT`), `dat_criacao`, `data_atualizacao`,
  `area` (684,5179), `condicao` ("Aguardando análise"), `uf`, `municipio`, `cod_municipio_ibge`,
  `m_fiscal`, `tipo_imovel` (`IRU`) e o polígono (`MultiPolygon`, SIRGAS 2000/EPSG:4674). Bate com o
  `200` pago de 31/08. Não há titular/CPF/CNPJ na camada: a busca continua sendo pelo número do CAR.
- **Demonstrativo = API do `car.gov.br` atrás de reCAPTCHA v2.**
  `GET /imovel/demonstrativo/{car}/gerarComRecaptcha?recaptchaResponse=` (JSON) e
  `/pdf/demonstrativo/{car}/gerarComRecaptcha` (PDF). `/recaptcha/habilitado` = `true`; sitekey
  público em `GET /recaptcha`. Sem token válido: `200` com `status: "e"`, "Ocorreu um erro ao validar o
  reCAPTCHA". Formato da resposta JSON **não medido** (exige token pago do solver).
- O "403/500 a IP de datacenter" anotado em 31/08 no ledger da InfoSimples foi medido na VPS alemã,
  antes da migração de 06/09; a partir da VPS de SP as duas origens respondem direto.

Limitação: nenhum demonstrativo real foi obtido; termos de uso do SICAR não lidos.
