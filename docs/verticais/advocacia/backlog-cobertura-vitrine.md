---
status: concluido
atualizado: 2026-08-27
owner: OficialData
tags: [verticais, advocacia, backlog-cobertura-vitrine]
---

# Backlog — cobertura das fontes na vitrine (`/app/consultas`)

Levantamento de 2026-08-13. Objetivo: nenhuma fonte de cobertura PARCIAL pode ser vendida sem dizer,
antes do pagamento, até onde ela alcança. Duas fontes já estão resolvidas e servem de padrão.

## Padrão já implementado

| Fonte | Como diz a cobertura | Fonte única da lista |
| --- | --- | --- |
| `cnd_municipal` | chip `N municípios` → modal pesquisável por município/UF | `CndMunicipalFonte::coberturaPorUf()` |
| `certidao_trf` | chip `TRF1 a TRF5` → modal pesquisável por UF/estado/região | `CertidaoTrfFonte::coberturaPorRegiao()` |
| `ceat_trt` | chip `26 de 27 UFs` → modal pesquisável por UF/estado/TRT/município de SP | `CeatTrtFonte::coberturaPorTrt()` |
| `registradores_matricula` | chip `3.090 municípios` → modal pesquisável, aba "visualização" | `CoberturaOnr` (snapshot medido) |
| `registradores_certidao` | chip `3.347 municípios` → mesmo modal, aba "certidão" | `CoberturaOnr` (snapshot medido) |

Mecanismo: `advocacia.catalogo_fontes.{chave}.especificidades[] = ['rotulo', 'texto', 'peso', 'modal']`.
Com `modal` preenchido, `consulta/fontes.blade.php` troca o chip de tooltip por **botão** que abre o
painel; sem ele, chip normal. O mesmo `texto` é reaproveitado no resultado pós-compra, que não tem
modal — por isso a frase precisa se sustentar sozinha.

Desde 2026-08-24, o canvas `/app/investigacao` também consome esse mesmo campo nas três ações ONR,
inclusive nas ofertas registrais dentro do nó de imóvel. Os badges abrem os partials canônicos de
Pesquisa Prévia e documentos registrais; lista, busca, diferença entre serviços, emolumento e data
de medição não são copiados para o canvas.

### O painel da CEAT saiu como PARTIAL (2026-08-13)

`resources/views/autenticado/partials/cobertura-ceat.blade.php` — incluída pela vitrine **e pelo
`/app/status`**. O status listava a CEAT como "Operacional" enquanto 7 UFs não conseguiam emitir:
cobertura parcial não é incidente, a integração está de pé e mesmo assim não atende aquela sede.
A linha ganhou a frase ("Sem CEAT agora em AM, AP, CE, MA, PA, RR, SE…") e o botão que abre o mesmo
painel. Os painéis da CND e do TRF continuam inline em `consulta/fontes.blade.php` — migrar os dois
para partial é o próximo passo do mesmo caminho.

Três estados, porque os remédios são diferentes: `disponivel`, `fora_do_ar` (config
`consultas.ceat.trts_indisponiveis`, volta sozinho) e `sem_ceat` (TRT22, permanente). O rótulo do
chip declara só a ausência PERMANENTE (`26 de 27 UFs`) — o que está fora do ar hoje é estado de
runtime e vive no painel, que lê a config a cada render; congelado no config, envelheceria dentro do
`config:cache`.

⚠️ Vocabulário: no `/app/status` o usuário lê **"indisponível no momento"**, nunca "fora do ar" nem
"degradado" (`StatusPaginaTest`). Como o painel abre nas duas telas, ele segue essa regra também na
vitrine. (`CeatTrtFonte::motivoIndisponivel()` ainda diz "fora do ar no provedor" no resultado da
consulta — texto anterior a isto, não coberto pelo teste.)

### ONR: são DUAS coberturas, e a diferença estava escondendo venda (2026-08-14)

Medido na cascata pública (`php artisan onr:medir-cobertura`, sem custo, 27 UFs × 2 serviços):

| Serviço | Municípios | Fonte |
| --- | --- | --- |
| Visualização da matrícula | **3.090** | `registradores_matricula` |
| Certidão de inteiro teor | **3.347** | `registradores_certidao` |

A da certidão CONTÉM a da visualização: **257 municípios em 17 UFs** emitem inteiro teor sem
oferecer visualização, e zero no sentido contrário. O Amapá é o extremo — 1 município na
visualização (Laranjal do Jari) contra 15 na certidão, Macapá inclusive. Depois: CE +50, RN +44,
PE +38, MA +29, BA +21.

🔴 **Bug que a medição expôs:** `CotacaoRiDigital::municipios()` fixava o serviço em VISUALIZAÇÃO, e
essa lista única alimentava o autocomplete (`ConsultaController::municipiosCartorio`) e a mensagem
de `RegistradoresCertidaoFonte::motivoIndisponivel()`. Pedido de certidão em Macapá ouvia *"o
município não existe no cadastro de cartórios do ONR"* — falso, para 257 municípios vendáveis.
Corrigido: `municipios($uf, $servico)` com o serviço na chave de cache
(`CotacaoRiDigital::chaveCacheMunicipios()`, fonte única — as cópias soltas nos testes só
apareceram quando quebraram), endpoint com allowlist de fonte e o JS chaveando a lista por
UF+fonte.

🔴 **O quarto consumidor passou batido na primeira leva e a revisão pegou**: o curto-circuito
DENTRO de `cotacao()` (`CotacaoRiDigital.php`, guard antes da cascata) seguia usando a lista da
visualização. Efeito: a certidão nem chegava a ser cotada nos 257 municípios que só ela atende — em
Macapá, contra uma lista de um item —, e sem preço o gate deixava insendável justo a fonte que ali é
a única que funciona. Ao mexer nessa lista, procurar TODOS os consumidores: autocomplete, mensagem
de indisponível, `municipioParecido()` e o guard da cotação. Sem fonte marcada, a lista servida é a MAIOR (certidão): superconjunto não marca
município válido como inexistente.

Painel: `partials/cobertura-onr.blade.php`, com abas por documento. A lista vai como **JSON
(47 KB) e vira DOM só no clique** — 3.347 chips prontos seriam ~670 KB em toda carga de duas
páginas. Snapshot em `CoberturaOnr` + comando `onr:medir-cobertura` (imprime o diff da medição
anterior); a data medida aparece no rodapé do painel, porque mapa hardcoded apodrece calado.

As duas fontes **não tinham linha** no catálogo do `/app/status` (o seeder deriva de
`advocacia.grupos` e não rodava desde que elas entraram) — sem linha, o breaker automático as
ignorava em silêncio. `db:seed --class=IntegracaoStatusSeeder` criou as duas e reconciliou o nome
de 4 certidões, tirando o sufixo "(2 etapas)" que não existe mais em `consultas.fonte_nome`.

### Escopo por UF: aviso antes de pagar, gate só onde o vazio é estrutural (2026-08-14)

Chip diz a abrangência, mas não impedia nada: um CNPJ de MS marcava a ficha da JUCESP e a consulta
rodava. Só `ceat_trt`, `certidao_tjms` e `certidao_tjrj` recusavam por UF (`aplicavelPara` →
INDISPONÍVEL sem cobrar).

**Gate novo:** `JucespCompletaFonte::aplicavelPara()` exige `uf === 'SP'`. É o único caso em que o
alvo de fora volta VAZIO por construção — a JUCESP é o registro das empresas arquivadas em São
Paulo — e o `612` ("nada encontrado") é **billable**: o cliente pagava por um vazio que não diz
nada da empresa. Filial paulista de matriz de fora continua atendida (a filial tem CNPJ próprio, e
é a UF dele que o cadastro injeta). Sem UF também recusa, como CEAT e TJMS: em PJ o cadastro grátis
é a 1ª fonte de todo lote e traz a UF autoritativa da RFB, então UF vazia significa Receita fora do
ar — recusar adia uma consulta, chutar gasta dinheiro que não volta.

**Não ganharam gate, de propósito:** `pge_sp_divida_ativa`, `pref_sp_*`, `mp_sp_inquerito_civil`,
`trf2/trf3/trf5`, `jucesp_nire_socio`. Empresa de MS pode ter ICMS inscrito em SP, IPTU na capital,
inquérito no MP-SP ou processo no TRF5 — e sócio de qualquer estado pode ter empresa paulista, que
é justamente o que a busca inversa procura. Bloquear por domicílio produziria falso negativo.

**Aviso na vitrine:** `uf_escopo` (+ `uf_escopo_bloqueia`) no config vira JSON para o JS, que cruza
com a UF dos alvos selecionados e escreve no resumo, acima do Executar: *"PGE-SP — Dívida Ativa:
cobre SP, e o alvo é de MS. Pode não haver o que encontrar."* Quem bloqueia troca o final por *"Não
roda para eles, e não é cobrada."* Alvo sem UF conhecida não gera aviso — alertar antes do cadastro
seria ruído em cima de todo mundo. `EscopoUfFontesTest` amarra as duas pontas: quem declara
`uf_escopo_bloqueia` tem de recusar mesmo em `aplicavelPara`.

## Feito — `protestos` (IEPTB nacional) NO AR pela Direct Data — 2026-08-27

Único item aberto, e em 2026-08-27 ele **trocou de fornecedor, não de pergunta**: a chave saiu da
InfoSimples (`ieptb/protestos`, pausada por `615` + login GOV.BR + 80 req/dia) e passou para a
Direct Data (`ProtestosOnline`, sem login). Contrato:
[`../../provedores/directdata/README.md`](../../provedores/directdata/README.md) §6.

**Vendendo desde 2026-08-27**, depois de 2 chamadas de smoke (≈ R$ 7,00, ledger em
[`../../provedores/directdata/smokes.md`](../../provedores/directdata/smokes.md)). Gates: provedor
ligado, chave liberada e **fora** de `CONSULTAS_FONTES_PAUSADAS`, onde era resíduo do `615` da
origem antiga.

**A cobertura ficou auto-declarada, e é a melhor resposta possível para a pergunta que estava
aberta.** A Direct Data devolve `protestos[].estado` com total e valor **por UF**, então a própria
consulta mostra onde encontrou — não é preciso declarar cobertura na vitrine por suposição. No alvo
de smoke ela achou **4 títulos em 3 municípios**, contra 3 que o `cenprot_sp_protestos` achou em
julho no mesmo alvo: base atual, e mais completa que a irmã paulista no caso medido. O irmão segue
de pé e declarando `Só São Paulo` — ele continua sendo quem entrega o **nome do cartório**, que esta
não traz.

**Preço:** escada por tier (Corporativo R$ 4,00 · Escritório R$ 4,50 · Equipe R$ 5,00 · demais
R$ 5,90), a primeira fonte do catálogo com escada PRÓPRIA — as InfoSimples usam o número único
`preco_avulsa_infosimples`, que não serve para um custo de R$ 3,50.

## Feito — restrição simples (chip + tooltip, sem modal) — 2026-08-14

As 15 declaram, com `peso => 3` (PESO_REQUISITO) para não caírem no "+N", que é `span` e não abre
nada. Rótulo ≤ 20 chars — teto medido no navegador em 1280 e 390; acima disso vira reticências.
`CoberturaChipsVitrineTest` guarda a declaração e o teto.

| Fontes | Chip | O que o chip evita |
| --- | --- | --- |
| `jucesp_completa`, `jucesp_nire_socio` | `Só SP` | empresa de outra UF está na Junta do estado dela |
| `pref_sp_cadin`, `pref_sp_ccm` | `Só município de SP` | CADIN e inscrição municipal existem em toda cidade |
| `pref_sp_divida_ativa` | `Só SP, placa ou SQL` | a origem não busca por CPF/CNPJ |
| `pge_sp_divida_ativa` | `Só estado de SP` | dívida ativa federal é PGFN, municipal é da prefeitura |
| `mp_sp_inquerito_civil` | `Só o MP de SP` | MPF e MPT têm bases próprias |
| `certidao_tjms` | `Só MS, cível` | não é criminal, não alcança outro estado |
| `certidao_trf3` | `Só SP e MS` | as outras UFs saem na certidão unificada (regiões 1 a 5) |
| `falencias` | `Base, não certidão` | cadastro nacional ≠ certidão do distribuidor da comarca |
| `mandado_prisao` | `Não é antecedentes` | BNMP só tem mandado vigente, não processo nem condenação |
| `cnj_seeu_processos` | `Só execução penal` | adesão ao SEEU varia por tribunal |
| `tse_processos` | `Só o TSE, eleitoral` | não cobre os TREs |
| `trf2_processos` | `Só RJ e ES, eproc` | acervo antigo (Apolo) fica de fora |
| `trf5_processos` | `Só a 5ª Região` | AL, CE, PB, PE, RN e SE |

O chip de credencial virou **`Certificado digital`** (era `Certificado`): sozinha, a palavra lia
como CERTIDÃO num catálogo cheio delas, e são coisas opostas — uma é o documento que o usuário
recebe, a outra é a credencial que ele precisa ter antes de comprar. Com 19 chars ele não divide
mais o rodapé com um rótulo longo, e foi por isso que a restrição da JUCESP encolheu para `Só SP`:
com `Só empresa de SP` ao lado, os DOIS chips apareciam cortados.

Duas ficam atrás do "+N" no card: `jucesp_nire_socio` e `cnj_seeu_processos`. As duas estão EM
MANUTENÇÃO — card não selecionável mostra a tarja de estado à esquerda e sobra um chip só, que fica
com o LGPD/Certificado (peso 4). Nada é vendido ali, e a frase continua no tooltip do "+N".

## Verificado — NÃO precisa

- `cnd_estadual`: `config('consultas.cnd_estadual.ufs_cobertas')` traz as **27 UFs**. Cobertura cheia.
- `certidao_tjrj` (`Só RJ`), `cenprot_sp_protestos` (`Só São Paulo`), `antecedentes_sp`
  (`Exige RG-SP ou CIN`), `tce_sp_apenados` (`Só impedimentos`), `sivisa_sp` (`Só SP, por cidade`),
  `tjsp_primeiro_grau`/`tjsp_segundo_grau` (chips de escopo do acervo) — já declaram.

## Regra de evidência

Cobertura se **mede**, não se copia da doc do provedor. A do `certidao_trf` saiu do PDF real
arquivado (uma folha por região; TRF6 nunca apareceu), não da página do CJF — que promete as seis
regiões. Smoke pago gasta crédito: pedir autorização antes de disparar.

## Categoria do card — o rótulo que o comprador lê primeiro (2026-08-26)

O card mostra o **rótulo do grupo** numa tarja em maiúsculas (`_catalogo-fontes.blade.php`,
`$grupo['label']`), e por baixo dele a descrição e os chips são TOOLTIP: nas fontes de repasse o
rodapé cabe em um chip, e o painel de cobertura já toma esse slot. Ou seja, para essas fontes o
grupo é praticamente a única frase visível sobre o que a consulta é.

Com `imoveis` sendo um balde só — *Imóveis e propriedade rural* — a certidão de inteiro teor do RI
Digital saía carimbada **PROPRIEDADE RURAL**, e um cliente escreveu perguntando se a plataforma
servia para imóvel urbano. Servia. O rótulo é que não dizia.

O corte é pela **entrada aceita pela fonte**, não pelo operador que responde:

| Grupo | Label | Fontes | Por quê |
| --- | --- | --- | --- |
| `imoveis_registro` | `Registro de imóveis` | `pesquisa_previa_bens`, `registradores_matricula`, `registradores_certidao`, `spu_dados_imoveis`, `spu_certidao_imoveis`, `pref_sp_valor_referencia` | matrícula + cartório (ou CPF/CNPJ) atende urbano e rural |
| `imoveis_rural` | `Imóvel rural` | `sigef_parcelas`, `car_imovel`, `car_demonstrativo`, `onr_mapa_registro`, `cafir_imovel`, `nirf_imovel`, `sncr_ccir` | exige identificador rural (CAR, NIRF/CIB, parcela do SIGEF) |

🔴 **`onr_mapa_registro` é do ONR e ainda assim mora no grupo RURAL.** `params()` só manda `car`, e
CAR é Cadastro Ambiental **Rural**. O título dizia *"ONR — Cartório e matrícula do imóvel"* e virou
**"ONR — Cartório do imóvel rural (por CAR)"**: o nome declara a entrada, senão o card fica
indistinguível das duas fontes de matrícula.

Pelo mesmo motivo os chips `Exige matrícula` de `registradores_matricula` e `registradores_certidao`
pararam de apontar para ela. O texto mandava quem "só tem o imóvel" pedir a serventia àquela fonte —
falso para imóvel urbano, que não tem CAR. Agora aponta para a **Pesquisa Prévia** (parte do
CPF/CNPJ) e cita o mapa do ONR só no caminho rural.

`pref_sp_divida_ativa` e `pref_sp_cadin` saíram de imóveis para **`passivo`**: são dívida do
contribuinte, e `consultas.fonte_etapa` já as classificava assim — a vitrine é que dizia outra coisa.

As três fontes de registro ganharam o chip **`Urbano e rural`** (sem peso: ele desfaz um
mal-entendido, não impede uma compra) e a mesma afirmação entrou na `descricao`, que alimenta a
busca por texto da vitrine (`data-busca`).

Guarda: `tests/Feature/Advocacia/GruposImoveisTest.php`. Consumidores que precisaram acompanhar a
chave nova: `$corCategoria` no partial (grupo ausente perde a cor), as duas landings de soluções
(`imobiliarias` somava o total de fontes de imóvel por uma chave só) e
`integracao_statuses.familia`, reconciliado pelo `IntegracaoStatusSeeder`.
