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

## 2026-10-20 — demonstrativo real com reCAPTCHA pago (~R$ 0,01)

Escopo: 1 token reCAPTCHA v2 do 2Captcha (aprovado pelo Felipe; executado por ele no terminal),
CAR `MG-3103405-4266D811310B4471B6F18330051D1255` (Araçuaí/MG), da VPS de SP.

- Sessão `GET /` 200 (cookies `SICARCOOKIE_FLASH/SESSION/ERRORS`); sitekey `GET /recaptcha`.
- Token em **94,9 s**. `GET /imovel/demonstrativo/{car}/gerarComRecaptcha` → 200, JSON 1.654 bytes,
  `status: "s"`. Fixture: `tests/Fixtures/Sicar/demonstrativo-mg-aracuai.json`.
- Conteúdo: Ativo, Aguardando análise, 684,5179 ha, 10,531 MF, registro 26/03/2021, retificação
  27/12/2022; RL mínima 135,9059 ha, declarada 0, `areaRLExcedentePassivo` **-135,9059** (passivo),
  `situacaoRL` "Não Analisada"; servidão 4,99 ha; sobreposição com outros imóveis 5,59 ha.
- PDF `/pdf/demonstrativo/...` com o MESMO token: 200 JSON `status: "e"` "erro ao validar o
  reCAPTCHA" → token é de uso único.

Limitação: o `SicarDemonstrativoProvider` em si ainda não rodou contra a origem (só o fluxo à mão).

## 2026-10-20 — `SicarDemonstrativoProvider` pelo motor, captcha pago (~R$ 0,02)

`consulta:smoke-fonte car_demonstrativo --car=MG-3103405-4266D811310B4471B6F18330051D1255`
(aprovado e liberado pelo Felipe; corrida 2Captcha × CapSolver, os dois tokens pagos). Sem saldo,
sem persistir. Resultado `sucesso`, `billable: false`, `price: 0`; normalizado igual à descoberta:
Ativo, Aguardando análise, RL mínima 135,9059, `passivo_reserva_legal` -135,9059, servidão 4,99,
sobreposição com outros imóveis 5,5878. ⚠️ O aviso do comando diz "PAGA ao InfoSimples": texto
genérico do `consulta:smoke-fonte`, a chamada foi ao car.gov.br.


## 2026-10-20 — justificativa do orçamento das duas APIs, sem rede

Regressões HTTP locais de `car-imovel` e `car-demonstrativo` comprovam motivo do preço,
situação da cota, trial, acordos e piso. Orçar na cota retorna R$0 com consumo previsto de1
unidade; sem cota retorna a tarifa de teste R$2,99. Banco de testes isolado, HTTP externo
bloqueado, nenhum lote, transação de saldo ou consumo de franquia criado pelo orçamento.
Nenhuma consulta à origem, captcha ou nova homologação do SICAR.
Contrato e testes em [API](../../plataforma/api/README.md#justificativa-do-orçamento-e-situação-da-cota--20102026).

## 2026-10-21 — PDF oficial do demonstrativo com token novo (~R$ 0,01)

1 token reCAPTCHA v2 do 2Captcha (só ele, sem corrida), aprovado pelo Felipe. CAR de Araçuaí/MG.
Token em 27,2 s; `GET /pdf/demonstrativo/{car}/gerarComRecaptcha` → 200 `application/pdf`,
`attachment; filename="Demonstrativo_<CAR>.pdf"`, 12.306 bytes, 21,4 s de geração. OpenPDF, 3
páginas: "Demonstrativo da Situação das Informações Declaradas no CAR" — inscrição 26/03/2021,
retificação 27/12/2022, 684,52 ha, 10,53 MF, centroide, condição, cobertura do solo, Reserva Legal.
Conclusão: o PDF oficial exige um token PRÓPRIO; integrado como 2º token no provider.

## 2026-10-21 — ponta a ponta pela API com PDF oficial (lote 1039)

`POST /v1/consultas/car-demonstrativo` (conta 1, token "Testes", feito pelo Felipe). Lote 1039,
`SUCESSO`, R$ 0 (cota). Comprovante arquivado = PDF oficial do SICAR (OpenPDF, 3 páginas, 12.304
bytes), sem `comprovante_sintetico`; `comprovante_bytes_base64` fora do bloco persistido.
