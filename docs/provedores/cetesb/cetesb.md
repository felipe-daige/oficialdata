---
status: em-andamento
atualizado: 2026-10-20
owner: OficialData
tags: [plataforma, rpa, cetesb, ambiental, utam]
---

# CETESB — licenciamento ambiental de São Paulo

> 🔴 **Venda SUSPENSA à mão em 20/10/2026, 19:31 BRT** (decisão do Felipe; `fora` + `origem=manual`).
> Reativar só depois de uma consulta real conferida, pela entrada nova, nunca porque uma página voltou a
> responder.
>
> 🔴 **20/10/2026, 18:30 BRT:** o POST `processo_resultado.asp` usado pelo provider também responde
> `404` ("File or directory not found", IIS), com corpo vazio e sem documento; o GET de
> `processo_resultado.asp`/`processo_resultado2.asp` idem, e a raiz `/cetesb/` dá `403`. A aplicação
> ASP sumiu desse caminho: a consulta não funciona hoje, embora `cetesb_licenciamento` siga `pronta()` e
> "operacional" (nenhuma chamada real em `fonte_chamadas`). Sem teste de porta até achar a entrada nova.

> **Revisão16/10/2026:** o GET de sondagem à entrada histórica `processo_consulta.asp` devolveu404. Não foi executado o POST `processo_resultado.asp` usado pelo provider, então isto não comprova queda da consulta nem nova homologação. A medição200 de agosto abaixo é histórica. Não entrou no canário periódico uma página que a implementação atual não abre; revalidar a porta realmente usada continua pendente. DataGEO é outra origem, com schema aprovado e vigilância própria no [contrato irmão](cetesb-areas-contaminadas.md#vigilância-periódica-sem-sessão--16102026).

> ✅ **NO AR (código) em 2026-08-23 — e NÃO é RPA.** O levantamento abaixo abriu como "alvo 2 de
> RPA"; a medição derrubou a premissa. `processo_consulta.asp` responde `200` a `curl` puro do
> `oficialdata-app-1`: sem WAF, sem captcha, sem login, sem chromium. Virou **provider HTTP
> gratuito** (`CetesbProvider`), gêmeo do `MinhaReceitaProvider` — o container de RPA não entra no
> caminho. Custo de provedor: **R$ 0 por consulta**.
>
> ⚠️ Este doc continua em `plataforma/rpa/` só porque foi ali que o levantamento nasceu e é para lá
> que apontam os links existentes. **Nada aqui usa a fundação RPA** — e desde 2026-08-26 o passivo
> ambiental também não vai usar: a base está em API aberta no DataGEO da SIMA/SP, ver
> [Passivos ambientais](#passivos-ambientais--no-ar-em-2026-08-26-como-cetesb_areas_contaminadas-custo-r-0).
> Pedido de origem: item 4 da [`../../verticais/utam.md`](../../verticais/utam.md) — "Certidões
> CETESB, CNPJ e CPF". Fundação (container, sessão, mutex, canário, arquivador) e o checklist de
> alvo novo estão em [`README.md`](../../plataforma/rpa/README.md).

## Por que não é provedor comercial

Varredura no catálogo InfoSimples (810 slugs, painel autenticado, 2026-07-29): **zero ocorrência**
de `cetesb`, `licenc` ambiental, `ambient` ou `cadri`. O que temos de ambiental é **federal** —
IBAMA (débitos, embargos, autuações, regularidade) e CAR, já implementados. CETESB é a camada
**estadual paulista**, e não há porta de provedor.

## O que o cliente quer (respondido em 2026-08-23)

> "Certidões CETESB (**licenciamentos ambientais**, **passivos ambientais**) — CNPJ e CPF"

São **duas bases diferentes**, com viabilidades opostas — ver medições abaixo.

## Medições de 2026-08-22/23 (navegador real no container de RPA, R$ 0)

| Alvo | Status | Veredito |
|---|---|---|
| `cetesb.sp.gov.br/**` (portal) | 202 + `AwsWafIntegration` | 🔴 **AWS WAF Bot Control**. `Max challenge attempts exceeded` mesmo com Chromium real e UA de navegador. É o muro mais duro da família |
| `licenciamento.cetesb.sp.gov.br/` (raiz) | 202 + WAF | 🔴 idem |
| **`licenciamento.cetesb.sp.gov.br/cetesb/processo_consulta.asp`** | 200 | ✅ **ABERTO — sem WAF, sem captcha.** É o caminho |
| `autenticidade.cetesb.sp.gov.br/autentica.php` | 200 | ✅ aberto; valida documento por **tipo + número**, não busca por CNPJ. Serve para conferir autenticidade de uma licença já em mãos |
| `sistemasinter.cetesb.sp.gov.br/areascontaminadas/` | 404 | — |
| `areascontaminadas.cetesb.sp.gov.br` | DNS não resolve | — |
| `dados.sp.gov.br` (API CKAN) | timeout do container **e do host** (2026-08-26) | 🔴 abandonado |
| **`datageo.ambiente.sp.gov.br/geoserver/datageo/ows`** (WFS) | 200 | ✅ **é aqui que está o passivo ambiental** (2026-08-26) |

### Licenciamento ambiental — ✅ IMPLEMENTADO 2026-08-23

`processo_consulta.asp` é formulário ASP legado. **POST** para `processo_resultado.asp`, campos:

| Campo | Rótulo na tela |
|---|---|
| `sd` | Nº Solicitação |
| **`cgc`** | **CNPJ** |
| `razao` | Razão Social |
| `endereco` | Endereço |
| `cep` | CEP |

"Preencha apenas um dos campos" — é busca por UM critério, não filtro combinado.

Submissões reais (grátis, sem cobrança, 2026-08-23):

- **CNPJ com processos** (Telefônica, `02558157000162`): devolve a lista — razão social, **município** e
  **logradouro** por ocorrência. Mais de uma linha por CNPJ (uma por unidade/endereço).
- **CNPJ sem processo** (`44230464000160`, o escritório da UTAM): `Nenhuma Ocorrência Encontrada`.
  Negativa legítima, e é o shape que o normalizador vai ter de distinguir de erro.
- **CPF** (`11144477735`, fictício): também `Nenhuma Ocorrência Encontrada` — **inconclusivo**. O
  campo é `cgc` genérico e o backend não recusou 11 dígitos, mas sem um CPF real COM processo não
  dá para afirmar que a base indexa pessoa física. ⚠️ Não prometer CPF antes disso.

### O que foi construído (2026-08-23)

| Peça | Papel |
|---|---|
| `app/Services/Consultas/Cetesb/LicenciamentoParser.php` | HTML → estrutura. Nível 1 lê a **querystring** dos anchors (`nmuncp`, `nseqnc`); nível 2 casa `<b>RÓTULO</b> - VALOR` e aceita `<tr>` de 7 células cuja 2ª seja `dd/mm/aaaa` |
| `app/Services/Consultas/Providers/CetesbProvider.php` | HTTP + classificação. `billable: false`, `price: 0.0` |
| `app/Services/Consultas/Fontes/Advocacia/CetesbLicenciamentoFonte.php` | `chave: cetesb_licenciamento`, fonte de **DADO** |
| `config/consultas.php` | bloco `providers.cetesb` (`base_url`, `timeout`, `max_unidades`, `pausa_ms`) + grupo `ambiental`, rótulo e preço |
| `config/advocacia.php` | esfera `estadual`, grupo `ambiental`, entrada de vitrine com `uf_escopo: SP` |
| `ResultadoDetalhePresenter` | 4 registros (ORDEM · SIGLAS · sujeito da frase · arm de `blocoConsultaPublica`) + 7 rótulos de coluna |
| `tests/Unit/Advocacia/CetesbLicenciamentoFonteTest.php` | 9 testes, 55 asserções |

**Decisões que não se devem reabrir sem motivo novo:**

- 🔴 **É fonte de DADO, não de veredito.** Ter licenciamento é o estado NORMAL de quem opera
  atividade regulada — a AUSÊNCIA é que pode ser o problema. Normalizar como fonte de lista
  (`Negativa = nada consta` / `Positiva = N ocorrências`) acusaria de irregular justamente a empresa
  em dia. É o bug do `certidao_tcu` (2026-07-29) com o sinal invertido. Contrato: `status_consulta`.
- **Não é certidão.** A tela não devolve documento com código de autenticidade, então a fonte não
  alimenta `certidoes` nem os alertas de vencimento. O texto do "nada consta" diz explicitamente que
  **não atesta regularidade ambiental**.
- **Página irreconhecível vira `retry`, nunca "nada consta".** Só a frase literal
  `Nenhuma Ocorrência` autoriza a negativa; `202` (assinatura do WAF) e layout mudado viram
  indisponibilidade. Inventar negativa numa fonte ambiental é o erro caro aqui — e como a origem é
  grátis, não há cobrança para doer e avisar.
- **`registros[]` é PLANO** (unidade × solicitação achatada), porque `blocoConsultaPublica` lê lista
  rasa. Aninhado, o presenter cairia no `blocoCertidao` e descartaria a relação inteira.
- **Teto `max_unidades` (12) corta o DETALHE, não a relação.** Unidade acima do teto continua na
  lista, marcada `Detalhamento não aberto` — nunca insinua ausência de processo. `pausa_ms` (350)
  é educação com origem pública gratuita: é o que mantém a porta aberta.
- **Sem marca em `config/orgaos.php`.** Não há ativo local confiável da CETESB e `orgaos.marcas` é
  coberto por teste que exige o arquivo em `public/`. A vitrine usa o monograma, como `cnd_estadual`.

**Três bugs que a medição contra a origem real pegou, e que os testes travam:**

1. A querystring traz `muni=SÃO PAULO` com o acento **cru e com espaço**. Cortar o match no primeiro
   branco perdia `nmuncp`/`nseqnc` — **7 de 11 unidades da Telefônica sumiam**.
2. Entre `</b>` e o hífen a origem fecha um `</font>`, então `- ` sobrava colado em 7 de 10 valores.
3. Com "Descrição da Atividade" **vazia**, o separador guloso atravessava `</td>` e o valor saía
   `SD Nº` — o cabeçalho da tabela seguinte.

**✅ VENDENDO em produção desde 2026-08-24.** `cetesb_licenciamento` no gate
`ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`, `config:cache` nos 5 contêineres (app + 3 workers +
scheduler), `queue:restart` e `view:clear`. Vitrine com 84 fontes em PJ; app respondendo `200`.

Validado pela via oficial antes de ligar (`consulta:smoke-fonte`, custo R$ 0):

| Alvo | Resultado |
|---|---|
| `02558157000162` (Telefônica) | `SUCESSO` — 11 unidades, 12 solicitações com processo/objeto/situação/data |
| `44230464000160` (Brasil Salomão e Matthes) | `NAO_ENCONTRADO` — a negativa legítima, com o texto que **não** afirma regularidade |

- [ ] CPF real COM processo para decidir PF (gate `cetesb_licenciamento_pf`) — ver pergunta 1
      abaixo. Até então o card aparece para PF **em manutenção**, não sumido (conferido na vitrine:
      81 fontes em PF, esta entre as visíveis não-selecionáveis)

### Passivos ambientais — ✅ NO AR em 2026-08-26 como `cetesb_areas_contaminadas` (custo R$ 0)

**O caminho não é a CETESB — é o DataGEO da SIMA/SP**, o repositório oficial de dados geoespaciais
do estado, que é para onde o próprio Manual de Gerenciamento de Áreas Contaminadas manda ir
(*Gerenciamento → Áreas Contaminadas → Áreas Contaminadas e Reabilitadas*). O portal
`cetesb.sp.gov.br` segue fechado (`202` do AWS WAF **inclusive em `wp-content/uploads/*.pdf`**, e a
busca por WebFetch também volta vazia), mas o dado que ele publica está servido em API aberta em
outro host.

| Item | Medido em 2026-08-26 |
|---|---|
| Host | `datageo.ambiente.sp.gov.br` — GeoServer, **sem WAF**, sem login, `robots.txt` com `Disallow:` vazio |
| Camada | `datageo:VWM_AREAS_CONTAMINADAS_GEODADOS_CETESB_PTO` — *Áreas Contaminadas e Reabilitadas* (**7.271** registros). A irmã `..._FILTRO_SEM_POSTOS_...` tem 2.614: a diferença (4.657) é posto de combustível |
| WFS global | 🔴 **desabilitado** em `/geoserver/wfs` (`Service WFS is disabled`) — foi o que escondeu a base até agora |
| WFS por workspace | ✅ **HABILITADO** em `/geoserver/datageo/ows` (e `/datageo/wfs`): `GetFeature`, `resultType=hits`, `outputFormat=application/json`, **`cql_filter` com `ILIKE`** |
| Dump completo | 5,8 MB em **3 s** — a base inteira cabe num `GET` |
| Frescor | **Tempo real, medido**: `Data_Atualizacao` mais nova é **`Aug 24 2026`** (dois dias antes da medição), 65 registros atualizados em agosto/2026 e 840 no ano. A CETESB abandonou a publicação anual em 2022 — o cadastro é contínuo, e o DataGEO acompanha |
| Fidelidade | Não dá para diferenciar contra a relação da própria CETESB (portal no WAF). A conferência possível foi por **ordem de grandeza publicada**: fontes públicas falam em ~7.500 áreas no estado e ~2.800 na capital; a camada tem **7.271** e **2.765 em SÃO PAULO** |
| Alcance do container | ✅ testado do `oficialdata-app-1` (`200`) — ao contrário de `dados.sp.gov.br`, que dá timeout |
| Imagem da origem | ✅ `GetMap` devolve PNG da camada **com o mesmo `cql_filter`** — é tela de origem de verdade para o comprovante, sem segunda visita ao portal |

**Campos** (`DescribeFeatureType`): `Razao_Social` · `Atividade` · `Classificacao_Atual` ·
`Data_Classificacao` · `Grupo_Contaminante` · `Contaminante` · `Data_Atualizacao` ·
`Meios_Impactados` · `Endereco` · `Localizacao` · `Complemento` · `Bairro` · `Distrito` · `CEP` ·
`Municipio` + ponto (`EPSG:4674`).

🔴 **Não existe CNPJ nem CPF na base** — é a diferença dura para o licenciamento, onde o `cgc` é
campo de busca. Aqui o alvo entra por **razão social** (`ILIKE`) e por **endereço/CEP/município**,
o que muda a natureza do resultado: é *indício por identidade declarada*, não certidão em nome do
documento. Homônimo e filial em endereço de terceiro são falso-positivo estrutural; a UX tem de
mostrar os campos e deixar o usuário confirmar, nunca afirmar "o CNPJ X tem passivo".

⚠️ **`CEP` vem sujo** (`4277010  `, `80210-00 `, `14770000`, `13146-076` — 8/7 dígitos, com e sem
hífen, com espaço à direita) e `Municipio` vem **acentuado e em caixa alta** (`Municipio='SÃO
PAULO'` casa 2.765; `'SAO PAULO'` casa **zero**). Normalizar dos dois lados antes de comparar.

Classificação atual da base inteira — o vocabulário do veredito:

| Registros | `Classificacao_Atual` |
|---|---|
| 2.659 | Área Reabilitada para o Uso Declarado (AR) |
| 1.475 | Área em Processo de Monitoramento para Encerramento (AME) |
| 1.073 | Área Contaminada em Processo de Remediação (ACRe) |
| 837 | Área Contaminada com Risco Confirmado (ACRi) |
| 812 | Área Contaminada sob Investigação (ACI) |
| 415 | Área Contaminada em Processo de Reutilização (ACRu) |

**Desenho de 2026-08-26: consulta AO VIVO por `cql_filter`**, sem base local — a ingestão semanal
só se justificaria se o casamento passasse a exigir trigrama/`unaccent`.

✅ **Entregue no mesmo dia** como `cetesb_areas_contaminadas` (`DataGeoProvider` +
`CetesbAreasContaminadasFonte`), R$ 1,00, **PF e PJ**, grupo Ambiental da vitrine, gate ligado no
`.env` de produção. Fonte de DADO: `status_consulta`, sem Positiva/Negativa — o casamento é por
NOME, e veredito sobre homônimo seria acusação.

📄 **Contrato completo, sujeira medida e o que ficou diferente do plano:
[`cetesb-areas-contaminadas.md`](cetesb-areas-contaminadas.md)**.

## Perguntas em aberto — responder ANTES de qualquer código

1. ~~Que documento a UTAM quer?~~ ✅ respondido: licenciamentos + passivos ambientais.
2. **Existe canal oficial?** (passo 1 do checklist) — API, convênio, Web Service, dado aberto.
   CETESB publica dados no portal de dados abertos do estado; verificar antes de automatizar tela.
3. **Termos de uso do SERVIÇO específico**, não do portal (passo 2). No ONR a vedação a robô era
   escopada em um serviço só — leitura genérica teria matado o projeto à toa.
4. **Tipo de captcha** em cada tela. reCAPTCHA endurece; captcha simples, não. Só um navegador
   real responde isso.
5. **Entrada é CNPJ/CPF?** Várias bases ambientais endereçam o **empreendimento** (número de
   processo, cadastro, endereço), não o documento do titular — foi o caso do AVCB da PM-SP. Se for
   assim, muda a UX antes de mudar o motor.

## Próximos passos concretos

1. **CPF com processo real** — pedir um à UTAM (ou a qualquer produtor rural/autônomo licenciado em
   SP). É o que decide se o item 4 entrega PF ou só PJ. Custo: R$ 0.
2. ~~**Achar a base de passivos.**~~ ✅ **ACHADA E ENTREGUE em 2026-08-26** — DataGEO/SIMA, WFS por
   workspace, 7.271 registros, R$ 0. A `Fonte` `cetesb_areas_contaminadas` está no ar (consulta ao
   vivo, sem base local). A base **não tem CNPJ**: o casamento é por razão social e endereço, e o
   resultado é indício, não certidão — a mensagem e o chip dizem isso ao cliente.
3. **Termos de uso do serviço específico** (passo 2 do checklist) — o `processo_consulta.asp` é
   consulta pública de andamento; ler a vedação do SERVIÇO, não a do portal.
4. Só então: endpoint no container de RPA + `Fonte` no motor. O alvo entrega **parser + seletores +
   DTO**; infraestrutura já existe.

⚠️ **O WAF do portal não bloqueia o projeto, mas define o desenho:** tudo que dependa de
`cetesb.sp.gov.br` está fechado para automação; o que está aberto são os sistemas legados em
subdomínios próprios (`licenciamento`, `autenticidade`). Preferir sempre esses.
