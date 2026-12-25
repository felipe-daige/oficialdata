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

## 24/12/2026, mapa por CAR, sondas públicas gratuitas

- O SICAR/BA respondeu HTTP 302 com `Location: manutencao`. A fixture `mapa-sicar-sintetico.json`
  usa um CAR fictício e um retângulo que inclui a coordenada do embargo em Jaborandi/BA.
- POST com `FILTER` GML `Intersects` na camada de embargos do ICMBio respondeu uma coleção
  JSON vazia válida em 0,21 s. A amostra foi guardada sem documentos pessoais.
- A leitura espacial do ArcGIS Ibama trouxe o polígono do TAD `8FLSO6L2` preservado na
  fixture. A requisição só selecionou os atributos do termo, sem CPF ou CNPJ.
- POST com `Intersects` no PRODES Cerrado retornou HTTP 200 em 1,38 s. A fixture é a
  primeira feição, de 2012, com o total do envelope reduzido à amostra. O GetCapabilities
  e os esquemas confirmaram os extents e `image_date` das seis camadas.
- O cenário de Jaborandi usa 34 chamadas simuladas, com 3 camadas PRODES e 25 pontos
  Funai. A mediana de sete execuções locais com HTTP simulado foi de 32 ms, incluindo
  normalização. O tempo ponta a ponta em rede depende do retorno do SICAR e da prova real.

## 24/12/2026, prova real do mapa reportada pela equipe

A equipe confirmou os cruzamentos com embargos, autos, PRODES, unidades de conservação e
terras indígenas. A revisão local cobre os anos dos recortes e a resolução da grade quando
uma feição confirmada não cobre pontos de amostra. A fonte segue fechada.

## 24/12/2026, mapa v2 com o código da worktree contra as origens reais, R$ 0

SICAR/BA ainda em manutenção; o polígono saiu da cópia do CAR no Ibama nos dois CARs públicos.

- `BA-2917359-1E24...` (Jaborandi): versão vigente de 06/2026, 25.111 ha calculados contra
  25.002,6 ha informados. 1 embargo e 3 autos da SLC, 8 parcelas do SIGEF (7 matrículas, CNS
  00.756-7 e 00.820-1, Piratini I e II na matrícula 5187), PRODES 2009 em diante cerca de
  15.360 ha, 5 CARs sobrepostos, sem UC, TI, assentamento, quilombola ou supressão. 28 chamadas
  em 8,2 s.
- `BA-2917359-78A2...`: versão de 05/2026, 7 parcelas do SIGEF, PRODES 2009 em diante cerca de
  553 ha, 8 CARs sobrepostos. 26 chamadas em 7,1 s.
- Defeitos achados e corrigidos antes do PR: `ultimo_valido=1` sem CAST dá 400; `flg_ativo='t'`
  sozinho repetia o mesmo CAR 3 vezes; o `resultOffset` do PAMGIA repetia feições; anéis de 2
  pontos derrubavam o tema de CARs vizinhos. Prova em produção pendente do deploy.

## 24/12/2026, mapa v2 em produção (40bbf8729), R$ 0

Tinker no `oficialdata-app-1`, `GeoPublicoProvider` com `ambiental/mapa`, `billable` falso e
preço 0 nas duas. SICAR/BA ainda em manutenção; polígono pela cópia do CAR no Ibama.

- `BA-2917359-1E24...`: sucesso completo, 12 fichas, 28 chamadas em 10,6 s. Mesmo resumo da
  prova com o código da worktree: 1 embargo, 3 autos, 1 pessoa (SLC), 8 parcelas do SIGEF,
  PRODES 2009 em diante cerca de 15.360 ha, 5 CARs sobrepostos.
- `BA-2917359-78A2...`: sucesso completo, 12 fichas, 26 chamadas em 8,9 s. 7 parcelas do SIGEF,
  PRODES 2009 em diante cerca de 553 ha, 8 CARs sobrepostos.

Fonte liberada no PR seguinte.

## 24/12/2026, crédito rural no mapa com o código da worktree, R$ 0

Monitor do Crédito Rural, servidores reais, SICAR ainda em manutenção (polígono pela cópia do Ibama).

- `BA-2917359-78A2...`: 2 operações. Banco do Brasil, 26/08/2020, R$ 2.929.995,00, poupança rural
  equalizada, gleba em cerca de 27% do imóvel. BNB, 25/06/2024, R$ 19.290.546,00, FNE, vencimento
  29/06/2025, gleba fora deste polígono (a operação lista outros 8 CARs, 4 SNCR e 2 CIB). 30
  chamadas em 10,1 s.
- `BA-2917359-1E24...`: nenhuma operação. As 7 glebas que "tocavam" o polígono eram de vizinhos,
  só na divisa; corrigido antes do PR. 30 chamadas.
- Defeitos achados antes do PR: `startIndex` no WFS dá erro do GeoServer; glebas vizinhas
  entravam pela divisa.

## 24/12/2026, crédito rural em produção (PR #832), R$ 0

Tinker no `oficialdata-app-1`, `billable` falso, 13 fichas no comprovante.

- `BA-2917359-78A2...`: as mesmas 2 operações (BNB R$ 19.290.546,00 ligada ao CAR com gleba fora
  do polígono; Banco do Brasil R$ 2.929.995,00 com gleba no imóvel). 30 chamadas em 15,8 s.
- `BA-2917359-1E24...`: nenhuma operação com recurso público publicada desde 2019. 30 chamadas em 10,2 s.
