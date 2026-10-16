---
status: concluido
atualizado: 2026-10-16
owner: OficialData
tags: [plataforma, cetesb, ambiental, utam, datageo]
---

# Áreas Contaminadas (CETESB) — contrato medido e fonte no ar

> **NO AR desde 2026-08-26**, como `cetesb_areas_contaminadas`. Tudo abaixo foi MEDIDO contra a
> origem real, custo R$ 0,00 — a página segue valendo como contrato da origem, não como plano.
> Contexto do pedido: item 4 da [`../../verticais/utam.md`](../../verticais/utam.md) ("Certidões
> CETESB — licenciamentos **e passivos** ambientais"). O irmão, já no ar, é o licenciamento, em
> [`cetesb.md`](cetesb.md).
>
> 🔴 **A origem NÃO é a CETESB.** É o **DataGEO**, a infraestrutura de dados espaciais da SEMIL/SIMA
> (IDE-SP, integrada à INDE). O portal `cetesb.sp.gov.br` está atrás de AWS WAF Bot Control e
> responde `202` a tudo — inclusive a `wp-content/uploads/*.pdf` e ao WebFetch. O dado que ele
> publica está servido em WFS aberto em outro host.

## Estado

| Peça | Estado |
|---|---|
| Medição da origem | ✅ concluída (esta página) |
| Desenho | ✅ **consulta AO VIVO por `cql_filter`**, casando por razão social (+ município quando o alvo é de SP) |
| Provider | ✅ `app/Services/Consultas/Providers/DataGeoProvider.php` |
| Fonte | ✅ `app/Services/Consultas/Fontes/Advocacia/CetesbAreasContaminadasFonte.php` (`cetesb_areas_contaminadas`, R$ 1,00, PF **e** PJ) |
| Registro | ✅ registry, presenter (ORDEM, `SIGLAS_DADOS`, sujeito, `CONTAGEM_STRIP`, `SEM_VEREDITO`, `blocoConsultaPublica`, rótulos), `config/consultas.php`, `config/advocacia.php`, `config/orgaos.php` |
| Gate | ✅ ligado em `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` + `config:cache` em app, 3 workers e scheduler, `queue:restart`, `view:clear` (2026-08-26) |
| Vitrine | ✅ grupo **Ambiental**, vendável em PJ e PF, R$ 1,00 |
| Testes | ✅ `tests/Unit/Advocacia/CetesbAreasContaminadasFonteTest.php` (14) + entrada no `FontesNovasRenderizamCardTest` |
| Smoke real | ✅ 3 chamadas, R$ 0,00: acerto (`MONDELEZ BRASIL` → 1 área em Bauru), negativa (`ZZQQ...` → `NAO_ENCONTRADO`) e filtro por município (`PETROBRAS DISTRIBUIDORA` + `SAO PAULO` → 2 áreas) |

### O que ficou diferente do plano

1. **Há teto, e há total real.** O plano dizia "não paginar, a base inteira sai num `GET`". Sai —
   mas `count` do WFS funciona como teto e **`totalFeatures` continua trazendo o total do filtro**
   (medido: `%POSTO%` com `count=1` devolve `totalFeatures: 3401`). Então detalha-se até
   `DATAGEO_MAX_FEICOES` (200) e o resultado declara quantas ficaram de fora.
2. **O município vai como ESQUELETO, não como igualdade.** `Municipio='SÃO PAULO'` casa 2.765 e
   `'SAO PAULO'` casa zero — e o município do alvo chega sem acento pelo dump da RFB. O filtro
   troca cada vogal e cada `C` por `_` (o curinga de um caractere do `ILIKE`): `S__ P__L_` casa as
   duas grafias, e foi conferido contra a origem. Igualdade exata teria produzido "nada consta"
   falso, que é afirmação.
3. **Município de alvo de FORA de SP nunca entra no filtro.** A base é paulista: filtrar por
   Curitiba devolveria zero sempre. Alvo de outra UF consulta o estado inteiro — que é justamente
   o caso que interessa descobrir (filial ou terreno em SP).
4. **O núcleo do nome para em 3 tokens.** O filtro é `%núcleo%`, então cortar a cauda só aumenta o
   casamento (`%TELECOMUNICACOES DE SAO%` casa a linha que grafa `... DE SAO PAULO S.A.`). Isso
   NÃO vira busca por marca: `PETROLEO BRASILEIRO S A PETROBRAS` continua não casando
   `PETROBRAS DISTRIBUIDORA` — e está certo, é outro CNPJ.
5. **`coordenadas` virou coluna.** Num casamento por NOME, o ponto é o que permite conferir a área
   no mapa antes de atribuí-la ao consultado.

## O contrato, medido

```
GET https://datageo.ambiente.sp.gov.br/geoserver/datageo/ows
    ?service=WFS
    &version=2.0.0
    &request=GetFeature
    &typeNames=datageo:VWM_AREAS_CONTAMINADAS_GEODADOS_CETESB_PTO
    &outputFormat=application/json
    &cql_filter=Razao_Social ILIKE '%FULANO%' AND Municipio='SÃO PAULO'
```

| Fato | Medido |
|---|---|
| Host | `datageo.ambiente.sp.gov.br` — GeoServer, sem WAF, sem login, sem captcha. `robots.txt` = `Disallow:` vazio |
| WFS **global** | 🔴 **DESABILITADO** em `/geoserver/wfs` (`Service WFS is disabled`). Foi isso que escondeu a base nas medições de agosto |
| WFS **por workspace** | ✅ **habilitado** em `/geoserver/datageo/ows` e `/geoserver/datageo/wfs` |
| Camada | `datageo:VWM_AREAS_CONTAMINADAS_GEODADOS_CETESB_PTO` — *Áreas Contaminadas e Reabilitadas*, **7.271** feições |
| Camada irmã | `..._FILTRO_SEM_POSTOS_...` — 2.614. A diferença (4.657) é posto de combustível. **Usar a completa** |
| Operações úteis | `GetFeature` · `resultType=hits` (só a contagem) · `DescribeFeatureType` · `cql_filter` com `ILIKE` |
| Paginação | 🔴 `startIndex` devolve `ows:ExceptionReport`. Não paginar — a base inteira sai num `GET` (5,8 MB em 3 s) |
| Latência real | **~1,8 s** do `oficialdata-app-1` para filtro largo devolvendo 1 MB (3 medições, idênticas) |
| Imagem da origem | `GET /geoserver/wms` `request=GetMap` aceita o **mesmo `cql_filter`** e devolve PNG (`image/png`, testado 600×300) |
| Custo | **R$ 0,00** — origem pública, como CETESB licenciamento e SIAM |

**Campos** (`DescribeFeatureType`, idênticos nas duas camadas):

`OBJECTID` · `Razao_Social` · `Atividade` · `Classificacao_Atual` · `Data_Classificacao` ·
`Grupo_Contaminante` · `Contaminante` · `Data_Atualizacao` · `Meios_Impactados` · `Endereco` ·
`Localizacao` · `Complemento` · `Bairro` · `Distrito` · `CEP` · `Municipio` · `MGEOM` (ponto,
`EPSG:4674`).

Exemplo de feição, como veio:

```json
{"OBJECTID":65,"Razao_Social":"PETROBRAS DISTRIBUIDORA S. A - BAPLAN",
 "Atividade":"Bases de armazenamento de combustíveis",
 "Classificacao_Atual":"Área Reabilitada para o Uso Declarado (AR)",
 "Data_Classificacao":"Jun 21 2021 12:00AM","Grupo_Contaminante":"COMBUSTÍVEIS AUTOMOTIVOS/SOLVENTES AROMÁTICOS",
 "Contaminante":"","Data_Atualizacao":"Feb 13 2025 12:47PM","Meios_Impactados":"Águas Subterrâneas",
 "Endereco":"RODOVIA SP 332, S/N","Localizacao":"RODOVIA SP 332, S/N","Complemento":"","Bairro":"",
 "Distrito":"","CEP":"13146-076","Municipio":"PAULÍNIA"}
```

Vocabulário fechado de `Classificacao_Atual` (contagem da base inteira — é o que a UI vai rotular):

| Registros | Valor |
|---|---|
| 2.659 | Área Reabilitada para o Uso Declarado (AR) |
| 1.475 | Área em Processo de Monitoramento para Encerramento (AME) |
| 1.073 | Área Contaminada em Processo de Remediação (ACRe) |
| 837 | Área Contaminada com Risco Confirmado (ACRi) |
| 812 | Área Contaminada sob Investigação (ACI) |
| 415 | Área Contaminada em Processo de Reutilização (ACRu) |

## Por que acreditar que é o cadastro oficial

- **Ordem de grandeza publicada bate:** fontes públicas falam em ~7.500 áreas no estado e ~2.800 na
  capital; a camada tem **7.271** e **2.765 em SÃO PAULO**.
- **O manual da própria CETESB manda para lá** (Manual de Gerenciamento de Áreas Contaminadas,
  seção *Divulgação das Informações*: DataGEO → Gerenciamento → Áreas Contaminadas → Áreas
  Contaminadas e Reabilitadas). ⚠️ Corroboração **indireta** — a página está no WAF, foi lida por
  snippet de busca, não fetchada.
- **Frescor de tempo real:** `Data_Atualizacao` mais nova = `Aug 24 2026`, dois dias antes da
  medição; 65 registros em agosto/2026, 840 no ano. A CETESB abandonou a publicação anual em 2022.
- **DataGEO publica OGC por desenho**, não por descuido: é a IDE-SP da SEMIL, catalogada na INDE.

**O que NÃO foi possível provar:** diff registro a registro contra a relação publicada pela própria
CETESB — o portal não abre para nós. Se um dia abrir, é a conferência que falta.

## 🔴 A pedra que decide o produto: não existe CNPJ na base

A busca é por **nome e endereço**, não por documento. Consequências que precisam sobreviver ao
código e à tela:

- O resultado é **indício**, não certidão em nome do CNPJ/CPF. Nunca escrever "o documento X tem
  passivo ambiental" — escrever "N área(s) em nome semelhante ao do consultado, no município Y".
- **PF entra pelo mesmo caminho que PJ.** Não há campo de documento para discriminar, então o gate
  de tipo de pessoa não faz sentido aqui (ao contrário do licenciamento, onde `cgc` tem
  `maxlength="14"` e PF é impossível — ver [`cetesb.md`](cetesb.md)).
- Falso-positivo é estrutural: **231 nomes repetidos** na base, **51 nomes com menos de 12
  caracteres** (`JBS S.A`, `EATON LTDA`, `KLABIN SA`), **3.401 contendo `POSTO`**.
- **CEP não desempata sozinho:** 4.854 CEPs distintos, **1.219 com mais de uma área**, um deles com
  53 (CEP genérico de Paulínia).

## Sujeira medida na base (tratar no normalizador, não no filtro)

| Campo | Sujeira | Efeito |
|---|---|---|
| `Municipio` | acentuado e em caixa alta | `Municipio='SÃO PAULO'` casa **2.765**; `'SAO PAULO'` casa **zero**. Enviar o nome COM acento, ou usar `ILIKE` sem acento nenhum não resolve — o `ILIKE` do GeoServer não faz `unaccent` |
| `CEP` | `4277010  `, `80210-00 `, `14770000`, `13146-076` | 7/8 dígitos, com e sem hífen, com espaço à direita. 15 vazios. Normalizar dos dois lados antes de comparar |
| `Atividade` | vazia em **1.574** registros | Coluna some da linha, não vira "sem atividade" |
| `Razao_Social` | vazia em **46** | Registro sem nome não casa por nome — e não deve sumir da contagem quando o filtro for por município |
| `Data_Classificacao` | 3 linhas com ano impossível (`2102`, `3024`, `9022`) | Nunca fazer `Carbon::parse` sem guarda; formato é `Mon d yyyy h:mmAM` em inglês, não `d/m/Y` (ver [[project-databr-parse-icone-painel]]) |
| `Contaminante` | quase sempre vazia; quem tem conteúdo é `Grupo_Contaminante` | Exibir o grupo, cair para o específico quando houver |

## Desenho aprovado (2026-08-26)

**Consulta ao vivo, uma requisição, sem base local.** Sem ingestão semanal: a base é pequena, mas
tabela local envelhece, exige comando, doc de frescor e não ganha nada que o `ILIKE` já não dê. Se
um dia o casamento exigir trigrama/`unaccent`, aí a ingestão se justifica — **e só aí**.

Filtro: `Razao_Social ILIKE '%<núcleo do nome>%'`, mais `Municipio='<município do alvo>'` **quando o
alvo tiver município no cadastro**. Sem município, consulta o estado inteiro e devolve tudo que
casou — com a coluna de município à vista, é o usuário quem descarta.

⚠️ **O "núcleo do nome"**: `razao_social` da Receita traz `LTDA`, `S.A.`, `- FILIAL`, etc. Filtrar
com a razão social inteira quase nunca casa (a base grafa `EATON LTDA.` com ponto, `S/A` com barra).
Tirar sufixo societário e pontuação antes de montar o `ILIKE`, e nunca filtrar com string com menos
de ~4 caracteres úteis — `%SA%` casaria a base inteira.

**Cruzamento com o licenciamento fica para depois.** `cetesb_licenciamento` recebe CNPJ e devolve
endereço/CEP/município das unidades; casar as áreas contra ESSES endereços amarraria o resultado ao
documento em vez do nome. É a melhoria natural — abrir quando aparecer caso real de homônimo, não
antes, para não acoplar duas fontes de vitrine.

## Como foi implementado

### 1. Provider

`app/Services/Consultas/Providers/DataGeoProvider.php` — **novo**, gêmeo do `CetesbProvider` na
forma (`billable: false`, `price: 0.0`), mas devolvendo JSON, não HTML.

- `nome()` = `datageo`. Registrar em `config/consultas.php` → `providers_gratuitos` (linha 66, hoje
  `['minhareceita', 'cetesb', 'siam', 'rfb_dump']`) e criar o bloco `providers.datageo`
  (`base_url`, `timeout`, `max_feicoes`, `user_agent`) espelhando `providers.cetesb` (linha 84).
- Usar o trait `Providers\Concerns\ColetaPaginasDaOrigem` — a procedência (URL, params, HTTP, bytes,
  SHA-256) é o que sustenta o comprovante desta família de fontes.
- Status: `200` com `features: []` → **`nao_encontrado`** (é negativa legítima); `>= 500` ou
  `ExceptionReport` no corpo → **`retry`**; corpo que não é `FeatureCollection` → **`retry`**,
  nunca "nada consta". Mesma regra do `CetesbProvider`, e pelo mesmo motivo (inventar negativa em
  fonte ambiental é o bug do `certidao_tcu` com o sinal invertido).
- Teto `max_feicoes` (sugerido 200) cortando o que vai para o `raw`, com a contagem real vinda de
  `totalFeatures` — a linha cortada precisa aparecer como "não detalhada", nunca como inexistente.

### 2. Fonte

`app/Services/Consultas/Fontes/Advocacia/CetesbAreasContaminadasFonte.php`, chave
**`cetesb_areas_contaminadas`**. Copiar a POSTURA do `CetesbLicenciamentoFonte`:

- `implements Fonte, FonteSemComprovanteDaOrigem` — a origem não emite documento nenhum.
- **`status_consulta`, nunca Positiva/Negativa.** Aqui o motivo é ainda mais forte que no
  licenciamento: sem CNPJ na base, um "Positiva" seria veredito sobre um casamento de nome.
- `aceitaPessoa()` = `['PF', 'PJ']` direto (sem gate de env por tipo — não há entrada por documento
  a liberar).
- `pronta()` = chave em `advocacia.fontes_publicas_liberadas`, como CETESB e SIAM.
- `aplicavelPara($alvo)` = tem `razao_social`/`nome` com núcleo ≥ 4 caracteres. Sem nome →
  INDISPONÍVEL **sem cobrar**, com `motivoIndisponivel()` dizendo que a consulta é por nome.
- `custoCreditos()` = `config('consultas.fontes.cetesb_areas_contaminadas')`, novo item no bloco de
  preços (linha ~859), R$ 1,00 default via `CONSULTA_CREDITOS_CETESB_AREAS_CONTAMINADAS`, com o
  mesmo comentário de origem gratuita que CETESB/SIAM já carregam.
- `normalizar()` devolve `registros[]` **plano** (uma linha por área) + `total_areas` +
  `classificacoes` (contagem por tipo) + `mensagem` + `consultado_em`.
- Mensagem do `nao_encontrado` **não pode afirmar regularidade**: "Nenhuma área em nome semelhante
  ao do consultado consta no cadastro de áreas contaminadas da CETESB. A consulta cobre apenas o
  estado de São Paulo, casa por **nome**, não por CNPJ/CPF, e não atesta ausência de passivo
  ambiental."

Colunas do comprovante (`colunasComprovante()`): `area` (razão social do registro) · `municipio` ·
`endereco` · `bairro` · `cep` · `atividade` · `classificacao` · `classificacao_em` ·
`grupo_contaminante` · `meios_impactados` · `atualizado_em`.

### 3. Registro (os pontos que, se ficarem de fora, fazem a fonte cobrar e não aparecer)

Ver [[project-fonte-dado-sem-veredito]] — 10 fontes já cobraram invisíveis por pular um destes.

| Onde | O que |
|---|---|
| `app/Providers/AppServiceProvider.php` (~linha 188) | instanciar a fonte no registry |
| `ResultadoDetalhePresenter` const de ORDEM (~linha 65) | `cetesb_areas_contaminadas` junto de `cetesb_licenciamento` |
| `ResultadoDetalhePresenter` **`SIGLAS_DADOS`** (~linha 181, const que começa na 160) | `'cetesb_areas_contaminadas' => 'CETESB-AC'`. ⚠️ **`SIGLAS_DADOS`, não `SIGLAS`** — `SIGLAS` é a lista de REGULARIDADE e pinta chip de veredito; foi de lá que CETESB e SIAM tiveram de sair depois do lote 372. `TodaFonteRenderizavelTest` reprova chave nas duas |
| `ResultadoDetalhePresenter` sujeito da frase (~linha 323) | `'A CETESB (órgão ambiental de São Paulo)'` |
| `ResultadoDetalhePresenter` `CONTAGEM_STRIP` (~linha 382) | `['total_areas', 'área', 'áreas']` |
| `ResultadoDetalhePresenter` `SEM_VEREDITO` (~linha 390) | incluir — chip de contagem, não badge |
| `ResultadoDetalhePresenter` `blocoConsultaPublica` (~linha 689) | incluir na lista, senão cai no `blocoCertidao` e **descarta a relação inteira** |
| `ResultadoDetalhePresenter` rótulos de coluna (~linha 2082) | um rótulo por chave de `colunasComprovante()` — chave sem rótulo é descartada em silêncio |
| `config/consultas.php` (~421) | `'cetesb_areas_contaminadas' => 'ambiental'` (bucket) |
| `config/consultas.php` (~519) | rótulo: `'Áreas Contaminadas de São Paulo (CETESB)'` |
| `config/orgaos.php` (~467) | `'cetesb_areas_contaminadas' => 'cetesb'` — a marca já existe (`images/orgaos/cetesb.png`) |

### 4. Gate

`.env` de produção: acrescentar `cetesb_areas_contaminadas` a
`ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` (a linha já tem CETESB e SIAM). Depois:
`config:cache` como `www-data` em **app + 3 workers + scheduler**, `queue:restart`, `view:clear`.
Rota nova não há, então `route:cache` não entra.

### 5. Testes

- `tests/Unit/Advocacia/CetesbAreasContaminadasFonteTest.php`, no molde do
  `CetesbLicenciamentoFonteTest`: normalização de sucesso, `nao_encontrado` com a mensagem que NÃO
  afirma regularidade, `aplicavelPara` sem nome, núcleo do nome curto demais, município acentuado.
- Teste do provider com `Http::fake()`: `FeatureCollection` vazio → `nao_encontrado`;
  `ExceptionReport` → `retry`; corpo não-JSON → `retry`.
- **Dois testes já existentes cobrem o registro sozinhos — rodar os dois antes de qualquer tela:**
  `tests/Unit/Advocacia/TodaFonteRenderizavelTest.php` (fonte registrada tem de estar na `ORDEM`,
  ter sigla em `SIGLAS` **ou** `SIGLAS_DADOS`, nunca nas duas, e nenhuma chave órfã) e
  `tests/Feature/Consultas/FontesNovasRenderizamCardTest.php` (o card não pode sair VAZIO). Eles
  falham sozinhos se algum dos pontos da tabela acima ficar de fora — é a rede que faltava no lote
  275.

```bash
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Unit/Advocacia/CetesbAreasContaminadasFonteTest.php \
  tests/Unit/Advocacia/TodaFonteRenderizavelTest.php tests/Feature/Consultas/FontesNovasRenderizamCardTest.php'
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pint app/Services/Consultas/Fontes/Advocacia/CetesbAreasContaminadasFonte.php app/Services/Consultas/Providers/DataGeoProvider.php'
```

### 6. Smoke (custo R$ 0) — o que foi rodado

⚠️ O comando exige `--cnpj` ou `--cpf`, mas **quem endereça esta fonte é o `--nome`** (a base não
tem documento). Com `--com-cadastro` o nome vem da RFB, como em produção.

```bash
# acerto: 1 área em Bauru
php artisan consulta:smoke-fonte cetesb_areas_contaminadas --cnpj=33000167000101 \
  --nome="MONDELEZ BRASIL LTDA" --force > /tmp/smoke_ac_hit.txt 2>&1
# negativa legítima
... --nome="ZZQQ EMPRESA INEXISTENTE LTDA"        → status_consulta NAO_ENCONTRADO
# filtro por município (esqueleto S__ P__L_)
... --nome="PETROBRAS DISTRIBUIDORA S/A" --uf=SP --municipio="SAO PAULO"  → 2 áreas
```

✅ O comando **serve a origem gratuita** apesar da descrição dizer "InfoSimples": ele resolve o
provider pela FONTE (`ProviderResolver`) e avisa "Origem GRATUITA" quando o provider está em
`consultas.providers_gratuitos` — é como CETESB e SIAM foram validados, e é por isso que
`datageo` entrou naquela lista.

⚠️ Rodar smoke depois de mexer em `config/*.php` exige `php artisan config:cache` no `app` antes:
`bootstrap/` não é montado, e sem isso `consultas.providers.datageo.base_url` resolve vazio.

### 7. Registrado ao terminar

- [x] Esta página: `status: concluido` + o que mudou de fato.
- [x] [`cetesb.md`](cetesb.md): o passivo saiu de "base encontrada" para "no ar".
- [x] [`../../verticais/utam.md`](../../verticais/utam.md): item 4 da tabela **A lista da UTAM,
      hoje** — lida da VITRINE, não do `FonteRegistry` ([[feedback-registry-nao-e-vitrine]]).
- [x] `docs/backlog.md`: 1 linha.
- [x] Memória `project-utam-expansao-fontes`.

## Achado adjacente, fora do pedido

A mesma porta serve `datageo:VWM_ACIDENTES_AMBIENTAIS_CETESB_2026_PTO` — **acidentes ambientais da
CETESB, camada por ano, atualizada**. Não faz parte do pedido da UTAM; anotar no backlog se
interessar ao vertical.


## Vigilância periódica sem sessão — 16/10/2026

DataGEO/SEMIL: `DescribeFeatureType` da camada `datageo:VWM_AREAS_CONTAMINADAS_GEODADOS_CETESB_PTO`, conferindo nome da camada e campos Razao_Social/Municipio/Classificacao_Atual/MGEOM. Não usa GetFeature, filtro por empresa, geometria ou documento. A aprovação deste schema não prova o licenciamento CETESB.

Canário público integrado ao mesmo `JuntasSessaoVigia`: GET sem alvo, solver ou emissão; aprovado a cada6h, falha retestada a cada10min, silêncio após6h20min. Forma/autenticação/configuração recusadas têm motivo próprio; rede/bloqueio sem aprovação por20min gera aviso. Mesmo e-mail/Telegram, lembrete6h e recuperação. Não altera oferta, preço, gate ou status comercial; sessão/manutenção de login não se aplicam. A prova não é consulta integral de alvo.

Prova direta em16/10/2026 04:02:49–04:02:51 UTC: 24 alvos HTTP200/VIVO (21 schemas GeoSampa, schema DataGEO, formulários SIAM e SPU), cobrindo12 fontes. Espelho sanitizado em `rpa/canarios-publicos/status.json` no disco local conserva expectativa de relato após limpeza do cache. Testes de falha/recuperação, camadas independentes, silêncio, opções CPF/CNPJ, rede/contrato/401/WAF, CLI e regressão:69 cenários/268 asserções aprovados; Pint em7 arquivos. Notificações/HTTP simulados nos testes; prova real executada com `--sem-aviso`. Evidência privada: `assets-privados/saude-canarios-publicos-20261016/`.
