---
status: em-andamento
atualizado: 2026-12-15
owner: OficialData
tags: [pje, tribunais, consulta-processual, http, advocacia, tjdft, trf3, tjba]
---

# PJe Consulta Pública **2.x** — a API REST que a família 1.x nunca teve

TJDFT usa HTTP direto. TJRN e TRF3 2º grau usam a ponte do navegador. O código do TJBA 1º e 2º
graus migrou para esta família em 15/12/2026, com prova de consulta real pendente.
> Irmã mais velha e o que a derrubou: [`pje-consulta-publica.md`](pje-consulta-publica.md).
> Rito de fonte vendável: [`contrato-fonte-comercial.md`](contrato-fonte-comercial.md).
> Conferência de tribunal: [`../../verticais/advocacia/conferencia-tribunais.md`](../../verticais/advocacia/conferencia-tribunais.md).

## 1. Contexto

Demanda: fechar a **pesquisa processual nas praças do Brasil Salomão** (RJ, SP, MG, BA, DF — §7 de
[`certidoes-distribuicao-nacional.md`](../../verticais/advocacia/certidoes-distribuicao-nacional.md)).
O produto certidão já cobre as cinco; a pesquisa processual cobria só SP, MG e RJ. **BA e DF não
tinham nada**, e o federal faltava em SP (TRF3) e nas duas (TRF1).

A recon de 2026-09-19 mediu as quatro portas e achou uma **terceira família de PJe**, que não é nem
o RichFaces 1.x (removido em 14/09) nem o `pje-consulta-api` dos 22 TRTs (que só busca por número):
uma SPA Angular com **API REST versionada**, busca pública por CPF/CNPJ e **paginação de verdade**.

## 2. O contrato, medido

```
GET https://pje-consultapublica-api.tjdft.jus.br/v1/processos?page=0&documento=00000000000191
```

```json
{
  "status": "ok",
  "code": "200",
  "messages": ["Sua consulta retornou muitos processos e somente os 300 primeiros serão exibidos. Por favor, refine sua pesquisa."],
  "result": [
    {
      "idProcesso": "1tEBovk0Ys0WWsVOWOhfXx…",
      "numeroProcesso": "0004642-62.1991.8.07.0001",
      "classe": "EXECUÇÃO DE TÍTULO EXTRAJUDICIAL",
      "classeSigla": "ExTiEx",
      "assunto": "Valor da Execução / Cálculo / Atualização",
      "ultimaMovimentacao": "Juntada de Petição de petição (09/09/2026 17:17:16)",
      "partes": {
        "poloAtivo":   { "nomeParte": "BANCO DO BRASIL SA", "qntOutros": 0, "sigiloso": false, "suspenso": false },
        "poloPassivo": { "nomeParte": "ANTONIO RENOR ZAPELINI", "qntOutros": 1, "sigiloso": false, "suspenso": false }
      }
    }
  ],
  "pageInfo": { "current": 1, "last": 10, "size": 30, "count": 300 }
}
```

| Fato | Medida |
|---|---|
| **Responde a `curl` puro** | ✅ TJDFT: HTTP 200 do egresso de produção, **sem navegador, sem captcha, sem proxy** |
| `size` | **funciona, e o teto real é 2.000** — `size=5000` devolve os mesmos 2.000 (1.104.353 bytes, byte a byte), em ~1,4 s |
| Paginação | existe (`page` base zero), mas ficou **sem uso**: com `size=2000` tudo cabe numa passagem |
| Truncamento | a origem **declara** em `messages[]`. É o que separa "acervo maior que o teto" de "nada consta" |
| Ordenação | 🔴 **fixa no mais ANTIGO, e não se inverte** — `sort`, `orderBy`, `ordenacao` e `direction` testados: todos ignorados em silêncio |
| Tribunal | `GET /v1/config/codigo-tribunal` → `"8.07"` |

🔴 **Os "300" da primeira medição não existiam.** Eram o `size` padrão de 30 × 10 páginas: com
`size=100` o `count` continua 300, com `size=500` vai a 500, com `size=2000` vai a 2.000. Nada
disso era acervo — e é a mesma armadilha que criou a lenda do "teto de 30" na família 1.x.

### 2.1 🔴 O teto corta o RECENTE — e o antigo não é morto

A ordenação é crescente, então o corte cai sempre sobre o que foi distribuído por último. Com
`size=2000` o Banco do Brasil sai com **1991–2019 e nenhum processo de 2020 em diante**.

⚠️ **Mas "antigo" aqui não quer dizer "morto", e a primeira leitura desta ficha errava nisso:** dos
2.000, **1.220 (61%) foram movimentados em 2025–2026**. São execuções de banco dos anos 90 ainda
tramitando. O que o teto esconde não é processo encerrado — é processo **recém-distribuído**.

⚠️ O ano do NÚMERO não é a data de autuação no PJe: acervo migrado é autuado no sistema muito depois
de ajuizado. Filtrar por janela não devolve "processos daquele ano" — devolve o que o PJe autuou ali.

### 2.2 A alavanca: o filtro de data

`dataAutuacaoInicio` e `dataAutuacaoFim`, em **ISO `YYYY-MM-DD`**. Prova de que o nome é lido: em
`dd/mm/aaaa` a resposta vem **sem `result` e sem `pageInfo`**, enquanto os nomes inventados
(`dataInicio`, `autuacaoDe`, `dtAutuacaoDe`, `dataDeAutuacao`) são ignorados em silêncio e devolvem
o mesmo conjunto do pedido sem filtro.

🔴 **O teto vale DEPOIS do filtro** — é o que torna a janela a única forma de passar dele.

🔴 **E janela FIXA não resolve.** Uma janela que estoura o teto sofre o mesmo corte pelo mais antigo,
ou seja, volta a esconder o recente, que é a única razão de ela existir. Medido no Banco do Brasil:

| janela | processos | coube? |
|---|---|---|
| 24 meses | 2.000 | ❌ cortou — e **nenhum processo de 2026 apareceu** |
| 12 meses | 2.000 | ❌ cortou |
| 6 meses | 2.000 | ❌ cortou |
| **3 meses** | **1.320** | ✅ |

Por isso a janela **estreita até caber** (`janelas_recentes_meses`, de 24 a 3). O que couber é o
período recente COMPLETO; o que a escada não alcançar é declarado em `acervo_excede`.

## 3. Quem está nesta família

A varredura de DNS de 19/09/2026 cobriu 27 TJs e 6 TRFs. A tabela inclui migrações posteriores.

| Tribunal | Host | Estado medido |
|---|---|---|
| **TJDFT** | `pje-consultapublica.tjdft.jus.br` · API em `…-api.tjdft.jus.br` | 🟢 **no ar, HTTP puro, 2.000 por busca** |
| **TRF3** | `pje1g-consultapublica.trf3.jus.br` (API no MESMO host) | 🟡 no ar, mas atrás de **Akamai Bot Manager** (`/akam/…`): `curl` morre, Chrome honesto passa. Teto **30**, `last: 1` |
| TJBA 1º e 2º | `pje1g-consulta-api.tjba.jus.br` e `pje2g-consulta-api.tjba.jus.br` | Busca por documento e reuso do ticket confirmados em 15/12/2026. Tencent nos dois e ISP BR no 2º. Filtros de data com ticket próprio pendentes. |
| TRF1 | `pje1g/2g-consultapublica.trf1.jus.br` | 🔴 o host existe e **serve PJe 1.x** (48.338 bytes, assinatura RichFaces). Não migrou |
| TJAC | `pje-consultapublica.tjac.jus.br` | 🔴 DNS existe, `/v1/processos` devolve 404 (app não publicada). Já coberto por e-SAJ |

⚠️ **DNS não é aplicação.** TRF1 e TJAC têm o nome e não têm a API — foi o que evitou prometer a 1ª
Região (13 estados + DF) com base num `getent hosts`.

### 3.1 🟢 O 2º grau existe — e o host é `pje2i`

Achado em 2026-09-19, depois de a primeira medição concluir (errado) que não havia 2ª instância.

🔴 **O erro foi procurar a coisa errada:** eu buscava origem `0000` no número CNJ (ação originária
do tribunal) e não achava nenhuma em 7.180 processos. Mas **no PJe o recurso MANTÉM o número do
processo de origem** — só ação originária recebe `0000`. A ausência dela não diz nada sobre 2º grau.

🔴 **E o host não se adivinha:** `pje2g-consultapublica`, `pje-consultapublica-2g`, `pje2g`, `pjesg`
e `consultaunificada` foram testados — **nenhum existe**. O nome certo é **`pje2i`** ("2ª
instância"), e saiu da página `/pje` do próprio tribunal, que lista as portas. Header
(`X-Grau-Instancia`) e param (`grau`, `instancia`, `segundoGrau`) também não existem nesta família.

**É acervo genuinamente diferente** (Banco do Brasil, mesmo dia):

| | 1º grau | 2º grau (`pje2i`) |
|---|---|---|
| processos | 7.180 | 4.356 |
| classe mais comum | Procedimento Comum Cível (2.033) | **Apelação Cível (1.102)** |
| classes de recurso | **0** de 7.180 | a maioria |

⚠️ Sobreposição de 320 de 2.000 é o recurso carregando o número de origem — não é duplicata.

### 3.2 Opções por portal e grau

Os portais ficam em `consultas.providers.pje_consulta_publica.portais`. Com `captcha: true`,
o provider lê `GET /v1/captcha/configuracao` na abertura de cada pesquisa. `TENCENT`
usa a chave retornada em `result.chave`, a URL do `frontend` e o `TencentCaptcha`.
A busca envia `tencentTicket` e `tencentRandstr`. Uma troca para `RECAPTCHA` requer
homologar o parâmetro de envio. Até lá a consulta volta `retry` antes de criar uma tarefa no solver.

Com `proxy_isp: true` e o `ponto_egresso` do portal, `Egresso` usa
`rpa.proxy_isp` na configuração do desafio, na busca e na ficha. O solver não recebe a saída: a
origem aceita ticket nascido em outro IP, e o 2º grau do TJBA falhou nas duas vezes em que o ISP foi ao solver.
Sem ISP disponível a consulta retorna `retry`. As duas opções ficam desligadas por padrão.

`max_paginas` habilita a leitura das páginas do contrato 2.x. O TJBA pede 2.000 linhas por
página, como o TJDFT, e lê até 10 por pesquisa se a origem servir menos que isso. O servidor recebe `page` base zero. As páginas do mesmo filtro usam
o ticket da primeira. Se uma página posterior falhar ou a origem declarar corte, o resultado
entrega o que leu e avisa que a relação é parcial. O custo acompanha o número de soluções obtidas.
A origem confirmou a reutilização do ticket no mesmo filtro em 15/12/2026. A opção
`particionar_por_autuacao` habilita a divisão por datas quando a relação fica incompleta.
O TJBA usa um ticket por faixa, agrupa os captchas de cada nível e pesquisa primeiro as
faixas mais recentes. Os detalhes de orçamento, pendências e smoke ficam no
[contrato TJBA](../../provedores/tjba/sistemas.md#partição-por-data-de-autuação-na-api-2x).

## 4. Limites

- ~~**Ficha do processo não medida.**~~ 🟢 **RESOLVIDO em 2026-09-19 — ver §5.2.** A primeira
  medição errou o caminho: testou `/v1/processos/{id}` (que é `404`) e `/processo/{id}` (rota do
  SPA, não da API). Os endpoints reais são `/v1/processos/{id}/dados`, `/movimentacoes`,
  `/poloAtivo`, `/poloPassivo` e `/documentos`.
- **Valor da causa e nome do juiz não existem nesta origem, e não há outro caminho no DF.**
  Três frentes medidas em 2026-09-19, todas negativas:

  | frente | resultado |
  |---|---|
  | e-SAJ / eproc no TJDFT | **não existem** — DNS vazio em `esaj.`, `eproc.`, `eproc1g.tjdft.jus.br`. O DF é PJe-only |
  | endpoints extras da API | 8 tentados (`/valorCausa`, `/detalhes`, `/complementos`, `/caracteristicas`…), **todos 404** |
  | **DataJud (CNJ)** | o índice `api_publica_tjdft` tem 14 campos e **`valorCausa` não é um deles** |

  ⚠️ O nome do juiz APARECE no texto das movimentações ("Conclusos para decisão para Juiz(a)
  FULANA"), mas extraí-lo por regex seria heurística sobre texto livre — dado inventado com cara de
  campo. Fica como gap, não como implementação.
- ~~**2º grau do TJDFT não provado.**~~ 🟢 **RESOLVIDO no mesmo dia — ver §3.1.**

## 5. Desenho

**A família herda a base do e-SAJ, como o eproc herdou** — o contrato do `raw` é o mesmo
(`data[0].processos[]`), então `ProcessosDeRelacaoSimples`, `PersistenciaProcessos`, o
`TribunalRouter` e o `FonteTetoDeRelacao` funcionam sem uma linha de mudança.

| Peça | Papel |
|---|---|
| `Providers\PjeConsultaPublicaProvider` | fala a API com `size` alto, **estreita a janela de data até caber no teto**, soma e deduplica |
| `Fontes\Advocacia\PjeConsultaPublicaProcessosFonteBase` | o que muda em relação ao e-SAJ: slug, custo R$ 0,00, teto por portal |
| `Fontes\Advocacia\TjdftPjePrimeiroGrauFonte` | 1º grau — `tjdft_pje_primeiro_grau`, CNJ `8.07` |
| `Fontes\Advocacia\TjdftPjeSegundoGrauFonte` | 2º grau — `tjdft_pje_segundo_grau`, no host `pje2i` |

Mapa de campos (o alvo é o que `EsajProcessosFonteBase::linha()` lê):

| API 2.x | `processos[]` |
|---|---|
| `numeroProcesso` | `processo` |
| `classe` | `classe` |
| `assunto` | `assunto` |
| `partes.poloAtivo.nomeParte` / `poloPassivo.nomeParte` | `polo ativo` / `polo passivo` + `partes_rotulos` |
| `ultimaMovimentacao` (`texto (dd/mm/aaaa hh:mm:ss)`) | `ultimas_movimentacoes[0] = {movimento, data}` |
| `pageInfo.{current,last,count}` | `pagina_atual`, `paginas`, `total_encontrado` |
| `messages[]` com truncamento | teto declarado → `relacao_limitada` |

**A escada da janela, quando a busca bate no teto:** 24 → 12 → 6 → 3 meses, parando na primeira que
couber. Cada resposta é somada (nenhuma tentativa se perde) e a deduplicação é pelo **número CNJ**,
nunca pelo `idProcesso` — este é token efêmero e muda entre chamadas para o mesmo processo.

⚠️ **Alvo normal não dispara nada disso:** a segunda busca só sai quando a primeira enche o teto.
Brasil Salomão (2 processos) e CEMIG (12) resolvem em UMA chamada de 0,1 s — carga extra em servidor
público gratuito só quando há motivo medido.

🔴 **`parte_consultada` sai VAZIA.** A API devolve só o NOME das partes, nunca o documento — e a
consulta é por CPF/CNPJ. Preencher o polo por semelhança de nome seria afirmar no chute qual lado o
alvo ocupa, que é o pecado que o `total_movimentacoes` já cometeu contra trilha não servida.
Silêncio da origem é silêncio nosso.

### 5.1 🔴 Endereçar por NÚMERO — o que faz a fonte servir o monitoramento

`GET /v1/processos?numeroProcesso=0712075-03.2024.8.07.0007` devolve o processo único.

⚠️ **Só COM máscara.** Os mesmos 20 dígitos sem pontuação (`07120750320248070007`) devolvem
**zero** — e o `params()` da base entrega justamente a versão sem máscara, porque ela faz
`preg_replace('/\D/', '')`. Por isso o provider remonta o CNJ antes de perguntar. Sem isso a busca
por número volta vazia em silêncio, que num monitoramento se lê como "o processo sumiu do tribunal".

🔴 **O defeito que isso corrigiu, achado em 2026-09-19 ao liberar para produção:** o
`TribunalRouter` escolhe a fonte só por TRIBUNAL e GRAU, então ele já apontava para o TJDFT em
qualquer número `8.07` — e a consulta morria em `fatal` ("endereça a parte por CPF/CNPJ"). Tribunal
coberto que falha sempre é pior que tribunal descoberto, que é a mesma trava do `via_navegador`.

Provado em produção depois do conserto: número real → `sucesso`, 1 processo, partes e última
movimentação corretas; número inexistente → `nao_encontrado`, nunca `fatal`.

### 5.2 🔴 A FICHA — sem ela a fonte não serve o monitoramento

A relação traz 6 campos e a ÚLTIMA movimentação. Foro, vara, distribuição, partes com documento e a
TRILHA só existem na ficha, em 4 chamadas por processo (R$ 0,00 cada):

| endpoint | entrega |
|---|---|
| `/v1/processos/{id}/dados` | `dataDistribuicao`, **`jurisdicao`** (= foro), **`orgaoJulgador`** (= vara), assunto completo com códigos CNJ, endereço |
| `/v1/processos/{id}/movimentacoes?page=0` | a trilha, com data e documento |
| `/v1/processos/{id}/poloAtivo` · `/poloPassivo` | partes **com CPF/CNPJ** e advogados com OAB |
| `/v1/processos/{id}/documentos?page=0` | peças (não consumido) |

🔴 **O defeito que isso corrigiu, achado pelo usuário em produção:** os processos 11264 e 11265
gravaram com `foro`, `vara`, `distribuicao_em` e `valor_acao` NULOS e **1 movimentação** — a tela do
processo saía vazia, enquanto um processo do eproc na mesma tela trazia 59 movimentações, foro, vara
e valor. Depois da ficha: **15 movimentações cada**, foro, vara e distribuição preenchidos.

🟢 **E a ficha resolve o `parte_consultada`, que a §5 dava como impossível:** ela publica o
DOCUMENTO de cada parte (`"NOME - CNPJ: 44.230.464/0001-60 (EXEQUENTE)"`), então o polo do alvo sai
por documento, não por semelhança de nome. Hoje a linha diz `Exequente: BRASIL SALOMAO E MATTHES
ADVOCACIA`.

⚠️ **O `idProcesso` é EFÊMERO** — muda entre chamadas para o mesmo processo. Por isso a ficha só se
abre na MESMA passagem que trouxe a relação, e a fonte **não** implementa `FonteFichaCompletavel`:
guardar o id para completar depois devolveria `404`. Quem precisa completar mais tarde refaz a busca.

⚠️ Teto de **25 fichas** por consulta (`max_fichas`), o mesmo do e-SAJ e do eproc: são 4 chamadas por
processo, e uma parte grande devolve milhares — sem teto, uma varredura viraria dezenas de milhares
de requisições num servidor público gratuito.

🔴 **Ficha ilegível NÃO apaga o que a relação trouxe.** Trilha vazia (contrato mudou, manutenção)
deixaria o processo com "0 movimentações" — afirmação sobre trilha que a origem serviu. Menos dado
nunca vence mais dado; coberto por teste.

### 5.3 🔴 `size` na FICHA — o mesmo erro, cometido duas vezes

A origem pagina **de 15 em 15** dentro da ficha (partes, de 10 em 10), e a primeira implementação
pediu o default em todos os endpoints. Medido no `0712075-03.2024.8.07.0007`:

| coleção | com o default | real |
|---|---|---|
| movimentações | 15 | **132** |
| documentos | 15 | **73** |
| partes do polo passivo | 8 (coube) | 8 — mas o corte estava a **duas partes** de distância |

🔴 **É o MESMO erro do `size` da relação**, cometido de novo um nível abaixo: uma fatia com cara de
total, sem nada avisar. Quem lê "15 movimentações" conclui que o processo tem 15.

Hoje `tamanho_ficha` (500) vale para as quatro coleções. Pedir alto **não** multiplica requisição —
ao contrário, evita as 9 idas que montariam a mesma trilha.

### 5.4 O que a fonte entrega, contra as irmãs (acervo real, 2026-09-19)

| fonte | foro | vara | juiz | valor | **mov/processo** |
|---|---|---|---|---|---|
| **`tjdft_pje_primeiro_grau`** | **100%** | **100%** | 0% | 0% | **83,5** |
| `tjsp_esaj_primeiro_grau` | 98% | 100% | 100% | 96% | 43,7 |
| `tjmg_eproc_primeiro_grau` | 45% | 48% | 48% | 48% | 44,0 |
| `tjrj_eproc_segundo_grau` | 0% | 100% | 100% | 100% | 31,9 |
| `tjmg_pje_processos` (PJe 1.x, fora de venda) | 0% | 100% | 0% | 0% | 14,5 |
| `tjma_pje_processos` (PJe 1.x, fora de venda) | 0% | 100% | 0% | 0% | 14,6 |

⚠️ A média do TJDFT é de **amostra pequena** (2 processos) — não se compara de igual com as demais.

O que a tabela sustenta: a 2.x **não é a 1.x**. Onde a família antiga dava 0% de foro e 14 atos, esta
dá 100% e a trilha inteira desde a distribuição. O que falta (juiz, valor) falta na ORIGEM, não na
leitura — §4.

### 5.5 A decisão de VENDER com o gap declarado (2026-09-19)

O valor da causa não existe nesta origem (§4), e a régua do projeto — *"prefiro não vender do que
vender algo incompleto"*, que tirou o PJe 1.x de venda em 11/09 — foi posta à prova aqui.

**O que decidiu foi a diferença entre gap e mentira.** A 1.x cortava em 30 **em silêncio**, servia os
mais antigos e afirmava "30 processos localizados" como se fosse o acervo. Aqui entregamos tudo que
a origem publica, declaramos o corte quando existe e campo ausente fica **nulo** — nunca preenchido
no chute.

E o catálogo não sustentaria a régua "só vendo o que cobre tudo": **3 das 15 fontes processuais à
venda têm valor da causa em menos de 50%** — `tjal_esaj_segundo_grau` (20%), `tjmg_eproc_primeiro_grau`
(48%) e `tjam_esaj_segundo_grau` (0% de vara e juiz, **0,7** movimentação por processo). Barrar o
TJDFT e manter aquelas seria incoerente.

**O aviso sai nos DOIS lados, de uma declaração só:**

| onde | mecanismo |
|---|---|
| **antes** da compra | chip em `catalogo_fontes.{chave}.especificidades` (no "+N", porque nas pesquisas o slot é do `Não é certidão`, que responde a pergunta anterior: *é isto que você quer comprar?*) |
| **depois** da compra | campo `leitura` do MESMO chip → `RessalvaDeLeitura`, que alimenta resultado, e-mail de entrega **e a tela do processo** |

🔴 **A tela do processo (`/app/processos/{id}`) ficou de fora na primeira volta** — achado pelo
usuário em produção, no 11265. A ressalva saía na vitrine, no resultado e no e-mail, mas o processo
persistido é onde o cliente volta DEPOIS, e ali o KPI "Valor da ação" exibia `—` com cara de defeito
nosso. Corrigido em `ProcessosController::show` (`ressalvasFonte`) + bloco na `show.blade.php`, logo
abaixo da faixa de KPIs, no token âmbar de atenção. Teste: `RessalvaNaTelaDoProcessoTest`.

⚠️ A LISTA (`_linha-processo.blade.php`) não precisou: ela **omite** o campo quando nulo
(`@if($p->valor_acao !== null)`), então não há `—` enganoso — e ressalva em lista seria ruído.

Duas ressalvas por fonte: a do valor e a do GRAU (um "nada consta" no 1º grau não afirma ausência no
tribunal — as classes de recurso vivem no outro acervo). Travadas em
`PjeConsultaPublicaTjdftTest` e `ChipUnicoVitrineTest`.

### 5.6 O JUIZ e o RELATOR, lidos do movimento padronizado

A ficha desta origem **não tem campo de juiz nem de relator**. Mas a tabela de movimentos do CNJ
tem, e o texto é GERADO pelo sistema — não é redação de servidor, então extrair dali não é
heurística sobre texto livre:

| grau | grafia medida |
|---|---|
| 1º | `Conclusos para decisão para Juiz(a) LIVIA LOURENCO GONCALVES.` |
| 2º | `Conclusos para Relator(a) - Magistrado(a) ROMULO DE ARAUJO MENDES` |

A base do e-SAJ publica isto como `juiz` no 1º grau e `relator` no 2º — desembargador não é juiz, e
o presenter tem rótulos distintos. O provider preenche só `juiz`; quem traduz é ela.

Três guards, e cada um nasceu de um caso REAL:

1. 🔴 **`.*` guloso na regex.** Os dois rótulos aparecem na mesma frase no 2º grau, e a alternância
   sozinha casa o mais à ESQUERDA — devolvendo o literal `- Magistrado(a) ROMULO…` como nome.
   Guloso, o motor recua até o ÚLTIMO rótulo, que é o vizinho do nome.
2. 🔴 **ÓRGÃO não é relator.** No `0743720-33.2025.8.07.0000` o movimento mais RECENTE é
   *"Conclusos para admissibilidade recursal - Magistrado(a) **Presidência do Tribunal**"* — no REsp
   quem faz o juízo de admissibilidade é a Presidência. Sem o guard o card exibia
   "Relator: Presidência do Tribunal", que é o ESTÁGIO atual, não quem relata. Pular o órgão faz a
   busca seguir e achar a pessoa (`ROMULO DE ARAUJO MENDES`, medido).
3. **Dígito ou vírgula no nome** ⇒ descarta: *"Juiz(a) de Direito, nos termos do art. 93, IX"* é
   continuação de frase, não identificação de pessoa.

⚠️ Vence o mais RECENTE (juiz muda por substituição, promoção, redistribuição), e sem nome o campo
fica **ausente** — nunca um chute.

## 6. Gaps

| # | Gap | O que destrava |
|---|---|---|
| 1 | 2º grau do TJDFT | achar acervo de origem `0000` na própria API, ou o host separado |
| 2 | Ficha do processo | descobrir o endpoint de detalhe (abre em aba nova, fora do XHR) |
| 3 | TRF3 | passar pelo Akamai (Chrome honesto já passa) + varredura por janela de data contra o teto de 30 |
| 4 | TJBA 2.x | Confirmar filtros de autuação com ticket próprio, busca por CNJ e ficha na origem real. [Contrato](../../provedores/tjba/sistemas.md) |

## 7. Testes

`tests/Unit/Advocacia/PjeConsultaPublicaTjdftTest.php` — normalização da relação, teto declarado,
`parte_consultada` vazia, página vazia = `nao_encontrado`.

## 8. Decisões

- **Entra pela base do e-SAJ, não por família própria** — o `raw` é idêntico ao que o `EprocProvider`
  já produz, e duplicar o normalizador faria dois lugares para consertar o mesmo bug.
- **Teto declarado nunca vira "nada consta"** — `count` no teto **com** `messages[]` de truncamento
  é acervo maior que o teto, e o card diz isso.
- A origem é pública. Nos portais com captcha, cada solução obtida compõe o `price` da operação.
  No TJBA o valor unitário vem de `consultas.providers.tjba_pje.custo_captcha`.

## 9. Log de progresso

- **2026-12-15** — Código do TJBA 1º e 2º grau migra para a API 2.x, com captcha e egresso por portal. Fetch, custo, paginação e ficha foram exercitados com HTTP simulado.

- **2026-09-19** — 🟢 **ONDA 1 ENTREGUE.** `PjeConsultaPublicaProvider` +
  `PjeConsultaPublicaProcessosFonteBase` + `TjdftPjePrimeiroGrauFonte`, registrados no
  `ProviderResolver`, no `FonteRegistry`, no presenter e nas 6 chaves de config. 7 testes de
  unidade verdes, Pint limpo.

  **Smoke contra a origem real, pela cadeia completa (fonte → resolver → provider → normalizar):**

  | alvo | desfecho |
  |---|---|
  | Brasil Salomão `44230464000160` | Positiva · **2** · 0,1 s · sem corte |
  | CEMIG `06981180000116` | Positiva · **12** · 0,1 s · sem corte |
  | Banco do Brasil `00000000000191` | Positiva · **7.180** · 3,0 s · janela de **3 meses** coube, `acervo_excede: false` |

  🔴 **O que a escada da janela vale, no mesmo alvo:** de **30 processos de 1991–2003** (o que a
  origem entrega sem tratamento) para **7.180 de 1991 a 2026** — com **2.816 de 2026**, 1.878 de
  2025 e 6.004 movimentados em 2026.

  A linha volta com `Polo ativo: BANCO DO BRASIL SA; Polo passivo: ANTONIO RENOR ZAPELINI e outros
  (1)`, última movimentação com data parseada (`2026-09-09`) e **sem `parte_consultada`** — que é o
  campo que esta origem não tem como preencher sem chutar.

- **2026-09-19** — recon das 4 portas das praças (TJBA, TJDFT, TRF1, TRF3) do egresso de produção.
  Achada a família 2.x, contrato medido, filtro de data descoberto por varredura de nomes, DNS dos
  27 TJs + 6 TRFs varrido. Duas correções de registro geradas: os "30" da 1.x eram `pageInfo.size`
  (ela **pagina**), e o TJBA é barrado por TCaptcha, não por "campo obrigatório escondido".
