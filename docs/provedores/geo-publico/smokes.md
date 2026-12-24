---
status: em-andamento
atualizado: 2026-12-24
owner: OficialData
tags: [provedor, geo-publico, ambiental, rural]
---

# Consultas de leitura em 24/12/2026

Custo nas origens de R$ 0,00. Amostras gratuitas obtidas por HTTP e reduzidas para os
[testes locais](../../../tests/Fixtures/GeoPublico/). Não houve consulta no produto em produção.

- **Ibama.** O filtro da raiz da SLC devolveu Balsas/MA (2008, matriz) e Jaborandi/BA
  (25/11/2026, filial). O atributo `cpf_cnpj_embargado` veio com 14 dígitos. Os registros são
  de CNPJs completos diferentes. O teste cobre a raiz, a filial isolada e documentos de outra raiz.
  A amostra de autos confirmou os campos de data, valor, situação, cancelamento e área.
- **ICMBio.** Em 150 feições lidas pelo campo `cpf_cnpj`, 114 tinham 11 dígitos e 27 tinham
  14, todos sem máscara. Houve seis nulos e três números curtos. A consulta exige o tamanho
  completo para vincular um registro. O teste usa o GeoJSON sem CPF ou nome de pessoa.
- **TerraBrasilis.** Feição real do PRODES Amazônia Legal e esquema da camada. A fixture reduz
  os totais do envelope à amostra de uma feição.
- **Funai.** A conexão PHP inicial recusou a cadeia incompleta. O certificado intermediário
  Sectigo, obtido pelo endereço de emissão do servidor, foi validado pelo OpenSSL. O PHP com
  verificação ativa e o PEM no host da Funai recebeu HTTP 200 em `GetFeatureInfo`.
  Propriedades observadas: `gid`, `terrai_codigo`, `terrai_nome`, `etnia_nome`, `municipio_nome`, `uf_sigla`, `superficie_perimetro_ha`, `fase_ti`, `modalidade_ti`, `reestudo_ti`, `cr`, `faixa_fronteira`, `undadm_codigo`, `undadm_nome`, `undadm_sigla`, `dominio_uniao`, `data_atualizacao`, `epsg`.
- **SICAR.** Manutenção registrada na referência. Testes desacoplados da rede.

A prova real ponta a ponta de `ambiental_documento` ainda está pendente. A consulta por raiz
separa os registros por estabelecimento na apresentação.

- **Revisão do PR #819.** O intermediário R36 é idêntico ao versionado no RPA. O leitor
  e o canário passaram a somá-lo ao bundle do sistema. A revisão tem validação local e
  a nova prova de rede fica para a homologação.

## 24/12/2026, produção (f30548e78), R$ 0

- `ambiental_documento` pelo `GeoPublicoProvider`, alvo público SLC Agrícola. Raiz
  89.096.457: 2 embargos e 28 autos do Ibama em 10 estabelecimentos. Só 89.096.457/0025-22
  (Jaborandi/BA): 1 embargo (TAD 8FLSO6L2, 25/11/2026) e 3 autos. Só 89.096.457/0001-55
  (Balsas/MA): 1 embargo (TAD 392357, 14/05/2008) e 2 autos. CPF sintético: nada consta nas
  três bases. `billable` falso em todas.
- Na 1ª rodada, a base de autos do Ibama passou de 20 s em três consultas seguidas e voltou
  a responder em 0,2 s minutos depois; o bloco disse qual base faltou e não deu nada consta.
- Na raiz, o INDE devolveu `Request Rejected` ao `LIKE`; trocado por `strStartsWith`,
  conferido por curl no mesmo servidor (prefixo com e sem máscara). Fonte aberta no mesmo PR.

