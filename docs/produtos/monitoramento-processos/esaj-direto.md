---
status: em-andamento
atualizado: 2026-09-25
owner: OficialData
tags: [produtos, monitoramento-processos, esaj, custo, fonte-gratuita]
---

# e-SAJ direto — a origem paga trocada por uma gratuita e melhor

> ✅ **Colégio Recursal do TJSP (`cposgcr`) LIGADO em 2026-09-19**, como SEGUNDA PORTA do
> `tjsp_esaj_segundo_grau` — não uma fonte nova (o `TribunalRouter` só admite uma por
> tribunal+grau). `EsajProvider::comColegioRecursal()` consulta `cposgcr` SEMPRE na página 1 da
> busca por documento, junto com o `cposg` (Câmaras), e mescla os dois: não é o padrão do eproc
> (só roda quando a porta principal diz vazio) porque medição mostrou interseção zero mesmo com o
> `cposg` farto — INSS deu 495 numa porta e 2 na outra, sem sobreposição. Ver §Colégio Recursal do
> TJSP.
>
> ✅ **F2 — TJCE, TJAC e TJAM LIGADOS em 2026-09-02.** Três tribunais novos pelo MESMO motor, sem
> uma linha de parser. Cobertura estadual do e-SAJ direto vai de 2 para 5 (SP, AL, CE, AC, AM).
> Smoke real ponta a ponta (`esaj:smoke`) nos três: `200`, R$ 0,00, ficha completa com partes,
> petições, audiências e **31 · 55 · 1.118** movimentações. Ver §Os três vetos que caíram.
>
> ✅ **Corporativo (`enterprise`) passa a incluir as seis fontes e-SAJ** em `fontes_inclusas`:
> preço R$ 0,00 para o plano de topo, em consulta avulsa, monitoramento de processo, vigilância de
> parte e dossiê. As fontes InfoSimples seguem cobradas — elas custam R$ 0,20 do nosso caixa por
> chamada; estas custam R$ 0,00.

## 🔴 A trilha do 1º grau do TJSP virou sob demanda (corrigido em 2026-10-01)

Entre 30/09 07:48 UTC e 01/10 o `show.do` do `cpopg` deixou de trazer as movimentações: a ficha vem
com o botão "Exibir movimentações" e `containerMovimentacoes` vazio. A lista mora em
`carregarMovimentacoesAjax.do?processo.codigo={codigoProcesso de $.saj.movimentacoes}`, de 5 em 5;
o cursor da 2ª página vem no input `cursorMovimentacoesPaginado`, os seguintes em
`trCursorMovimentacoes data-cursor` (mesmo endpoint, `cursor=`). Sem isto o parser marcava
`movimentacoes_nao_servidas` e o monitoramento do TJSP gravou zero por um dia.

- O `EsajProvider::comMovimentacoesSobDemanda` (ex-`…DoSegundoGrau`) passou a servir os dois graus:
  `cdProcesso` no 2º, `processo.codigo` no 1º, na mesma sessão da ficha.
- **Por número:** trilha inteira (até `max_paginas_movimentacao`, 60 páginas = 300 atos). Medido ao
  vivo: 111 atos em 11 s; 51 atos com o ato de 01/10.
- **Na relação por documento e no resultado único:** só `max_paginas_movimentacao_relacao` páginas
  (padrão 2 = 10 atos), porque 25 fichas × N páginas prenderiam o portal exclusivo. Ato que caia
  fora da janela vira `possivel_lacuna`.
- TJAL, TJCE e TJAC conferidos no mesmo dia: continuam servindo a trilha inline.
- Testes: `tests/Unit/Advocacia/EsajMovimentacoesSobDemandaTest.php` (fixtures reais
  `tjsp_cpopg_ficha_movimentacoes_sob_demanda` + 2 páginas de AJAX).

## Os três vetos que caíram (2026-09-02)

Os três tribunais estavam vetados na config com motivo escrito. Os três motivos eram de **medição
incompleta**, não da origem:

| tribunal | veto anterior | o que a medição de 2026-09-02 mostrou |
|---|---|---|
| TJCE | "não resolve o DNS daqui" | medido **só direto**, do host alemão. Pelo proxy BR: `200`, **665 processos** |
| TJAC | "não resolve o DNS daqui" | idem. Pelo proxy BR: `200`, **106 processos**, em dois CNPJs |
| TJAM | "`200` pelo proxy mas SEM o contador de processos" | o contador faltava porque a resposta era de **resultado único** — que no e-SAJ redireciona para a ficha e legitimamente não tem contador. Com réu de volume (Bradesco): contador presente, **8 processos** |

🔴 **A lição, que já tinha custado o TJAL:** "sem rota do nosso host" nunca foi a mesma coisa que
"o tribunal não atende". Todo veto de e-SAJ precisa ser medido nas DUAS rotas antes de virar
comentário no config — e o segundo erro (TJAM) mostra que a amostra também importa: um CNPJ com
1 processo produz uma resposta estruturalmente diferente de um com 600.

O contador vem com a **mesma classe CSS** (`resultadoPaginacao unj-font unj-lh-32 unj-caption`) nos
cinco portais, e o regex de `ProcessoParser` extrai os cinco. Markup idêntico ao do TJSP.

~~⚠️ **Só 1º grau nos três.** O `cposg` não passou: TJAM e TJAC devolvem `503`, TJCE devolve `404`.~~
🔴 **CAIU em 2026-09-02 — ver §O 2º grau que estava vetado por caminho e por eixo.**

### Medidos e FORA, com o motivo (revisado em 2026-09-02)

`esaj.tjrn.jus.br` → `403` nas duas rotas (WAF). `esaj.tjba.jus.br`, `tjpe`, `tjro`, `tjpb`,
`tjmt`, `tjmsp` → sem rota nas duas.

**Revisados e AGORA DENTRO:**
- ~~`esaj.tjms.jus.br` → `200` de 5,7 KB, página de indisponibilidade~~ — aqueles 5,7 KB eram o
  **shell Next.js do portal SAJ6** montado em `/esaj`, servido para qualquer rota inexistente. O
  TJMS está no ar em `cpopg5`/`cposg5`.

**Revisados e FORA por outro motivo:**
- `www3.tjsc.jus.br/cpopg` → existe e devolve formulário de 31 KB, mas a busca responde
  `"Bloqueio temporário do portal institucional"`. É o `200` falso outra vez, e desta vez **nem o
  tamanho denuncia** — só o texto.
- `www.tjse.jus.br` → não é SAJ. O permalink do DJEN mostra `tjnet/consultas/internet/
  respnumprocesso.wsp`: sistema proprietário. Idem TJMG (`juridico/sf/*.jsp`) e TJRJ
  (`gedcacheweb`).

🔴 **A família está FECHADA em SEIS tribunais** — TJSP, TJAL, TJCE, TJAC, TJAM, TJMS. Base da
afirmação: 660 combinações de host (22 padrões × 30 tribunais, os 3 militares incluídos) mais o
censo de permalinks do DJEN nos 27 estaduais (`mapa-sistemas-tribunais.md`). Não procurar um
sétimo sem uma origem nova.

## 🔴 A rota mudou de continente — remedido em 2026-09-10

Tudo que este documento chama de "daqui" foi medido do host **alemão** (Hetzner/Nuremberg). A
migração de 2026-09-06 levou a produção para **Hostinger/São Paulo, `x86_64`, IP `179.199.144.223`**.
Remedido do host novo, com `DOCPARTE` e **sem proxy nenhum**:

| sonda (direto, sem proxy) | 2026-09-10 | 2026-09-02 (via proxy BR) |
|---|---|---|
| TJAL `cpopg` · Bradesco `02558157000162` | **564** | 570 |
| TJAL `cposg5` · Bradesco | **vazio** | 456 |
| TJAL `cposg5` · Itaú `60701190000104` | **364** | — |
| TJCE `cposg5` · Bradesco | **431** | 431 |
| TJAC `cposg5` · Bradesco | **10** | 10 |
| TJMS `cposg5` · Bradesco | **vazio** | 783 |
| TJMS `cposg5` · Itaú | **459** | — |
| TJAM `cposgcr` · Bradesco | **318** | 1.857 |

Também por `curl` puro, o formulário dos quatro portais responde `200` direto, com DNS resolvendo em
0,02–0,37 s: TJAL 215 ms · TJCE 327 ms · TJAC 573 ms · TJAM 395 ms.

⚠️ **O `via_proxy => true` desses portais em `config/consultas.php` continua ligado** — a mudança de
valor é comportamento, não documentação, e não foi feita aqui. O que morreu é a **justificativa**
escrita ao lado dele ("não resolvem o DNS daqui"): daqui, agora, resolvem. TJCE e TJAC reproduziram
o total de 2026-09-02 **exato**, pelas duas rotas.

🔴 **E não generalize para as outras origens.** A CNDT provou o inverso no mesmo corte:
`cndt-certidao.tst.jus.br` responde `200` ao IP alemão e dá **5/5 timeouts** ao IP do datacenter
brasileiro. Estar no Brasil não dispensa proxy — cada origem exige medição própria. Ver
[`../../plataforma/egresso-e-proxies.md`](../../plataforma/egresso-e-proxies.md).

🔴 **A outra lição é sobre o alvo, e ela é nova.** O Bradesco sumiu do 2º grau do TJAL e do TJMS —
os dois que mediram 456 e 783 oito dias antes — enquanto o Itaú devolve 364 e 459 nesses mesmos
portais. Alvo único é canário mentiroso: teria acusado duas fontes sadias hoje. E contagem esperada
apodrece (TJAM: 1.857 → 318 no mesmo CNPJ). A asserção de um canário é **"devolveu acervo"**, nunca
"devolveu N". Protocolo de conferência:
[`../../verticais/advocacia/conferencia-tribunais.md`](../../verticais/advocacia/conferencia-tribunais.md).

## O 2º grau que estava vetado por caminho e por eixo (2026-09-02)

O `503`/`404` anotado acima era **verdadeiro, do endereço errado**. E a medição que o produziu
errou uma segunda coisa, mais sutil.

### Erro 1 — o caminho

O SAJ6 renomeou. E não é preciso adivinhar: **o portal publica o próprio menu**.

```bash
curl -s -x "$PX" https://esaj.tjms.jus.br/esaj/api/menus | head -c 400
# {"idServico":740000,"filhos":[... "titulo":"Consulta de Processos de 1º Grau",
#  "url":"https://esaj.tjms.jus.br/cpopg5/open.do" ...
```

| tribunal | caminho real do 2º grau |
|---|---|
| TJAL · TJCE · TJAC · TJMS | `cposg5/open.do` |
| **TJAM** | `cposgcr/open.do` — não tem SAJ6, `/esaj/api/menus` não responde |
| TJSP | `cposg/open.do` (segue na geração anterior) |

### Erro 2 — o eixo

A medição buscou por **número**, e com números tirados do DJEN cujo permalink **já apontava para
PJe ou eproc**. Teste circular: pediu ao SAJ um processo que mora em outro sistema.

Estes acervos respondem por **documento da parte**. `DOCPARTE`, mesmo CNPJ, via proxy, sem captcha:

| tribunal | processos | classes devolvidas |
|---|---|---|
| **TJAM** `cposgcr` | **1.857** | Apelação Cível |
| **TJMS** `cposg5` | **783** | Apelação Cível, Agravo de Instrumento |
| **TJAL** `cposg5` | **456** | Apelação Cível, Agravo, Embargos |
| **TJCE** `cposg5` | **431** | Recurso Inominado, Mandado de Segurança |
| **TJAC** `cposg5` | **10** | Apelação Cível, Recurso Inominado |

Contador na **mesma classe CSS** (`resultadoPaginacao unj-font unj-lh-32 unj-caption`) que o
`ProcessoParser` já extraía.

⚠️ **TJCE é TURMA RECURSAL, não Câmara.** O órgão que volta é "Fórum das Turmas Recursais" /
"2ª TURMA RECURSAL DOS JUIZADOS ESPECIAIS". Vender como "2ª instância do Tribunal de Justiça"
prometeria o recurso de vara cível comum, que **não** está neste acervo.

### 🔴 A inversão que o TJSP tinha ensinado errado

`TjspEsajSegundoGrauFonte::aceitaBuscaPorDocumento()` devolve `false`, e a medição está certa: o
`cposg` do TJSP responde "Não existem informações" a um CNPJ com 1.000 processos no 1º grau.

**Aquilo é medição do TJSP, não da família.** Generalizá-la manteve cinco acervos fora. Os portais
SAJ6 indexam o 2º grau por documento — e isso não fecha só a lacuna de 2ª instância: abre
**descoberta por CPF/CNPJ em grau recursal**, que não existia em nenhum lugar do produto.

### A armadilha que era NOSSA, e silenciosa

O conjunto de campos do formulário era escolhido comparando o **caminho** com a string `'cposg'`.
Com `cposg5`, a comparação vira `false`, o 1º grau manda `dadosConsulta.*` ao 2º grau, e o portal
devolve **o formulário com `200`** — que o parser lê como "nada consta". Num produto de prazo, é
assim que se perde intimação.

O teste agora é `grau_slug === 'segundo-grau'`, nunca o caminho, e há teste que afirma sobre os
**campos enviados** (`tests/Unit/Advocacia/EsajSegundoGrauSaj6Test.php`).

### Um número, mais de um recurso

No 2º grau um único número CNJ pode ter **mais de um registro** — recursos distintos do mesmo
processo. Aí o `search.do` devolve a RELAÇÃO em vez de redirecionar para a ficha, e o código
respondia `retry: "não respondeu num formato reconhecido"`. Medido no TJAC: **2 de 10** números.
`abrirRelacao()` foi extraído de `porDocumento()` e ligado no caminho por número.

### TJMS — tribunal novo, com uma assimetria

✅ **2º grau grátis e sem captcha** (783 processos).
🔴 **1º grau exige reCAPTCHA v3** — sitekey `6Ld7VI4aAAAAAFv5gK5ePhA9j1sXMdAjV3_WX4Gg`, assinatura
`api.js?render=`. Prova de que gateia a busca e não só a consulta por nome: `DOCPARTE` com dois
CNPJs diferentes devolveu **os mesmos 43.838 bytes**.

`tjms_esaj_primeiro_grau` nasce com **trava dupla**: fora de `fontes_publicas_liberadas` **e**
`pronta()` exigindo `ESAJ_TJMS_1G_CAPTCHA_PRONTO`. O gesto natural de quem abre tribunais em série
é adicionar a chave na lista — e isso sozinho não pode acender uma fonte que responde formulário.

### Colégio Recursal do TJSP (`cposgcr`) — segunda porta do 2º grau (2026-09-19)

`cposg` (Câmaras) e `cposgcr` (Colégio Recursal / Turma de Uniformização) são dois acervos
SEPARADOS do mesmo host, os dois indexados por documento. Remedido em 2026-09-19, direto (produção
em São Paulo desde 2026-09-06, sem proxy):

| CNPJ | `cposg` | `cposgcr` | interseção pg.1 |
|---|---|---|---|
| INSS `29979036000140` | 495 | 2 | 0 |
| Itaú `60701190000104` | — (não medido) | 499 | — |
| USP `63025530000104` | 193 | 90 | — |
| Metrô SP `62070362000106` | 355 | 8 | — |
| Bradesco `02558157000162` | 0 (vazio) | 0 (vazio) | — |

**Não é o padrão do eproc.** `porNumeroNoEproc` só roda depois de a porta principal dizer "não
existe" — aqui isso perderia justamente os alvos com MAIS volume: INSS tem 495 processos nas
Câmaras E 2 no Colégio Recursal, sem overlap. Gatear pela porta principal vazia teria escondido os
2. Por isso `comColegioRecursal()` consulta `cposgcr` **sempre** que a página é 1, independente do
que o `cposg` respondeu, e mescla os processos e o `total_encontrado` das duas.

`TribunalRouter` continua devolvendo UMA fonte por tribunal+grau: `cposgcr` não é uma terceira
fonte solta, é a segunda chamada de dentro do mesmo `tjsp_esaj_segundo_grau` — igual à porta do
eproc, mas com gatilho diferente (sempre, não só no vazio). Config:
`consultas.providers.esaj.portais.tjsp.colegio_recursal = 'cposgcr'`.

🔴 **Gap documentado, não escondido:** só a página 1 mescla. Da página 2 em diante a listagem é só
do `cposg` — as duas origens paginam 25 em 25 cada, de forma independente, e reconciliar os
cursores das duas não foi medido nem construído. O acervo do Colégio Recursal inteiro (até o teto
de `max_fichas`) já sai completo na página 1; o que falta é só o excedente acima do teto, igual a
qualquer relação truncada.

Testes: `tests/Unit/Advocacia/EsajColegioRecursalTest.php` (4, fixture real
`tests/Fixtures/Esaj/tjsp_cposgcr_relacao_documento.html`, mesmo CNPJ INSS da fixture `cposg` já
existente). Zero regressão: `tests/Unit/Advocacia` segue com as mesmas 9 falhas pré-existentes (as
que esperam decisão de preço/texto, não relacionadas a isto).

### Pendente medido, não construído

- **`www4.tjal.jus.br` é outro acervo.** Mesmo CNPJ, duas tentativas cada, estável: **749** contra
  **568** do `www2` que usamos (2º grau: 477 contra 456). Página 1 dos dois com **intersecção
  zero**. Não é superconjunto provado — trocar às cegas pode perder o que só o `www2` tem. Medir a
  união antes.

## Canonicidade: a fonte passou a responder por si

Antes de 2026-09-02, uma fonte processual nova precisava ser citada em **oito** lugares, e duas
listas paralelas já tinham divergido em silêncio:

🔴 **As três fontes e-SAJ estavam fora de `consultas.fonte_etapa`** desde que nasceram, e caíam no
default `'cadastrais'` — sendo processuais. O grupo errado lhes tirava o chip **"Não é certidão"**
na vitrine, no Clearance e no progresso do job. É exatamente o chip que existe porque o usuário 533
comprou pesquisa processual achando que levava certidão.

A correção: `EsajProcessosFonteBase` implementa `FonteAutoDescrita` e **deriva** grupo, sigla
(`TJCE-1`) e nome por extenso de `tribunal()` + `caderno()`, que ela já declarava. Quem lê o grupo
(`ProcessarConsultaJob`, `CatalogoFontesAvulsas`) e quem monta os rótulos
(`ResultadoDetalhePresenter`) passa por `App\Support\Consultas\MetadadosFonte`, que resolve na
ordem **config → fonte → default**. Config continua vencendo, porque é o que se edita sem deploy.

### Vitrine: o critério é troca de origem, não a família

Corrigido junto: `tjal_esaj_primeiro_grau` estava fora da vitrine sem se encaixar no argumento que
criou a exclusão. O argumento é "não duplicar card já vendido", e vale só para as gêmeas do TJSP.
Alagoas não existe no catálogo pago — a cobertura estava construída, no ar para o monitoramento e
**impossível de comprar** na consulta avulsa. TJAL, TJCE, TJAC e TJAM entram na vitrine; as duas
gêmeas do TJSP seguem fora, com o `TribunalRouter` escolhendo a gratuita por baixo.

## A próxima alavanca, já medida (2026-09-02)

Probe de consulta pública nas outras famílias, pelo proxy BR:

| família | tribunal | resultado |
|---|---|---|
| eproc | **TRF4** | `200` + formulário, **sem captcha** — e o TRF4 não existe no catálogo da InfoSimples |
| eproc | TJSC · TJRJ | `200` + formulário, **com captcha** |
| eproc | TJRS `403` · TJTO `404` | fechado / caminho a remedir |
| PJe | TJMG · TJBA · TJPE | `200` + formulário, **com captcha** (família inteira, um cliente serviria muitos) |
| Projudi | TJPR `200` (3,9 KB, suspeito) · TJGO `404` | a remedir |

O TRF4 é o alvo de melhor relação custo/retorno: sem captcha, e já temos cliente eproc funcionando
(o da consulta unificada do TJSP). O PJe é o de maior alcance, ao custo de ~R$ 0,01 de CapSolver
por consulta, igual ao eproc do TJSP.


> ✅ **F1 CONSTRUÍDA E PROVADA em 2026-09-01.** TJSP 1º grau e TJAL 1º grau lendo o portal público
> por HTTP direto, R$ 0,00. **23 testes da fonte + 3 do backfill**, todos verdes. Advocacia:
> 1.399 passando, as mesmas 4 falhas pré-existentes de antes. Monitoramento: 627 passando
> (baseline 624), as mesmas 3 falhas pré-existentes. **Zero regressão.**
> **Nenhuma chamada paga gasta na construção. Custo total: R$ 0.**
>
> ✅ **TJSP 1º E 2º GRAU LIGADOS em 2026-09-01**, depois de o bloqueio de cobertura cair por
> medição — ele tinha sido medido sobre **dado de seed**. Ver §O bloqueio que não existia.
>
> A fonte passou a cobrir os cinco desfechos reais do portal (ficha principal, ficha de incidente,
> segredo de justiça, acervo do eproc e nada consta), a entregar os sete campos que faltavam para
> igualar a fonte paga, e a ler o 2º grau. **24 testes novos**, todos verdes, com HTML real das
> duas portas. `tests/Unit/Advocacia`: **740 ✓ / 0 ✗**.
>
> ✅ **DEPLOIADA.** `config:cache` nos 5 containers + `queue:restart`, roteamento conferido em
> produção nos três caminhos (1º grau, 2º grau, eproc).
>
> ✅ **Busca por CPF/CNPJ da parte medida** no 1º grau — e a medição achou o bug do resultado
> único. Ver §Busca por CPF/CNPJ.
>
> **Irmão:** [`README.md`](README.md) — a feature de monitoramento que consome estas fontes ·
> [`expansao-tribunais.md`](expansao-tribunais.md) — a expansão pelo CATÁLOGO PAGO, que este
> trabalho contorna.

## O problema que isto resolve

O monitoramento processual pagava **R$ 0,20 por varredura** à InfoSimples e tinha **2 tribunais
vendáveis**. As duas coisas vinham da mesma causa: o catálogo do provedor tem 7 dos 27 estaduais, e
só 2 estavam provados.

O `README.md` já tinha diagnosticado a saída em 2026-08-19, na correção do benchmark:

> ⚠️ **A alavanca é a FONTE, não a etiqueta.** A Judit revende consulta por R$ 0,07–0,25 e a nossa
> custa R$ 0,20 (InfoSimples): quem cobra R$ 2/processo/mês tem raspagem própria ou lê o
> DataJud/DJEN do CNJ.

Este doc é a execução dessa conclusão pelo primeiro caminho: **raspagem própria**.

## O que foi medido (2026-09-01)

Tudo com `curl` puro, **do próprio `app-1`** (host alemão, Hetzner/Nuremberg). Sem token, sem
login, sem captcha, sem sessão, sem cookie e — no TJSP — sem proxy.

### O portal entrega MAIS que o provedor pago

Mesmo processo (`0041913-62.2006.8.26.0224`) nas duas origens, contra a fixture paga
`tests/Fixtures/Consultas/tjsp_primeiro_grau_por_processo.json`:

| campo | InfoSimples — R$ 0,20 | e-SAJ direto — R$ 0,00 |
|---|---|---|
| classe · assunto · foro · vara · juiz | ✅ | ✅ idêntico |
| valor da ação | R$ 724.808,06 | R$ 724.808,06 |
| distribuição · controle · área | ✅ | ✅ idêntico |
| partes + advogados | ✅ | ✅ idêntico |
| **movimentações** | **5** | **105** |
| **teor do ato** | ✅ inline, mas só no que cabe na janela de 5 | ✅ os 8 atos que têm teor |

🔴 **Não é empate, é vantagem.** O teto de 5 é do ENDPOINT do provedor, não do portal — é a
limitação que o `README.md` chama de *"não amplia a janela de 5"* e a razão de `possivel_lacuna`
existir. Aqui a janela é o processo inteiro, com o teor das decisões que o classificador de tier
hoje só consegue adivinhar pelo rótulo.

⚠️ **Correção de 2026-09-01 — a linha do teor estava ERRADA neste doc.** A versão anterior marcava
`teor do ato` como ❌ na InfoSimples. O provedor entrega teor sim: ele vem embutido no próprio
`movimento` (`"Remetido ao DJE … Teor do ato: Vistos. Cuida-se de embargos…"`). Recontado nas 7
fixtures pagas distintas de `tests/Fixtures/Consultas/`: **65 de 755 movimentos** trazem teor, ~1 em
12. No processo desta tabela a paga entrega **1** ato com teor — o único dos 8 que cabe na janela de
5 — e o portal entrega os **8**.

🔴 A vantagem da origem nova é o **VOLUME**, não a existência do campo. `TjspProcessosFonteBase`
sempre documentou isso certo (*"o texto carrega o teor do ato, não só o rótulo"*); quem divergia era
esta tabela, replicada em três docblocks. Afirmar que a paga não tem um campo que ela tem é o tipo
de erro que faz a decisão parecer mais óbvia do que é — e a decisão continua certa **sem** ele.

### Os dois endereçamentos

| chamada | resposta |
|---|---|
| `show.do?processo.codigo=…&processo.foro=…` | `200`, 149 KB, ~1,8 s — a ficha completa |
| `search.do?cbPesquisa=DOCPARTE&…=02558157000162` | `200`, **1.000 processos**, 25 por página |
| `search.do?cbPesquisa=NUMPROC&…` | `302` para a ficha certa |
| documento sem processo | `200` + "Não existem informações disponíveis" |
| 5 fichas em rajada, sem pausa | `200` em todas, nenhum bloqueio |

### O que NÃO se confirmou

⚠️ **Só o TJSP aceita IP estrangeiro.** `www2.tjal.jus.br` e `consultasaj.tjam.jus.br` **resolvem o
DNS** daqui e depois estouram o tempo na conexão; pelo proxy BR (a VM Oracle de São Paulo que o RPA
já usa) respondem `200` na hora — TJAL devolveu 2.000 processos com o MESMO parser, sem uma linha de
ajuste. É o mesmo padrão que [`../../plataforma/rpa/junta-comercial-ro.md`](../../provedores/jucer/junta-comercial-ro.md)
já registrou para portal de governo estadual.

⚠️ `esaj.tjac.jus.br` e `esaj.tjce.jus.br` **não resolvem DNS** desta VPS. `esaj.tjba.jus.br` e
`esaj.tjsc.jus.br` recusaram conexão; `esaj.tjrn.jus.br` devolveu `403`. Nenhum deles entra sem
smoke próprio.

## Arquitetura

🔴 **NÃO é RPA no sentido de chromium.** Nada abre browser, nada passa pelo container
`oficialdata-rpa`, nada entra em fila. É a terceira fonte da família CETESB/SIAM: portal público que
responde a HTTP direto. Quem tratar isto como RPA paga 1 GB de VPS e uma fila por uma requisição de
1,8 s. A única coisa que sai daqui para fora é o Turnstile da segunda porta, resolvido por API.

| camada | artefato |
|---|---|
| Parser (SAJ) | `app/Services/Consultas/Esaj/ProcessoParser.php` — HTML → estrutura. O HTML nunca sai daqui |
| Parser (eproc) | `app/Services/Consultas/Eproc/FichaParser.php` — a capa e os eventos da segunda porta |
| Provider | `app/Services/Consultas/Providers/EsajProvider.php` — HTTP, cookie por consulta, charset, as duas portas |
| Captcha | `App\Services\Captcha\CapSolver::resolverTurnstile()` — proxy obrigatório: Oracle se ligada, senão residencial com sessão pegajosa (`EsajProvider::saidaDoEproc`, desde 2026-09-25) |
| Fonte base | `app/Services/Consultas/Fontes/Advocacia/EsajProcessosFonteBase.php` — polos de rótulo aberto |
| Fontes | `TjspEsajPrimeiroGrauFonte` · `TjspEsajSegundoGrauFonte` · `TjalEsajPrimeiroGrauFonte` (via proxy) |
| Config | `consultas.providers.esaj` (portais, tetos, pausa, consulta unificada) · gate em `advocacia.fontes_publicas_liberadas` |
| Testes | `EsajProcessosFonteTest.php` (23 casos) + `EsajCoberturaTjspTest.php` (21 casos), fixtures de HTML REAL das duas portas |

### A decisão que torna isto reversível

🔴 **O `raw` do provider é deliberadamente o MESMO shape do endpoint pago** (`data[0].processos[]`,
com `ultimas_movimentacoes` como `[{data, movimento}]`). Consequências:

- `ProcessosDeRelacaoSimples`, `PersistenciaProcessos` e o `TribunalRouter` funcionam **sem uma
  linha de mudança**;
- se o portal fechar, volta-se ao provedor pago **desligando a chave** em
  `advocacia.fontes_publicas_liberadas` — a fonte paga está registrada logo atrás no
  `AppServiceProvider` e reassume sozinha.

É a mesma disciplina do diretório de RPA: *"RPA é ponte, não destino"* — o parser de HTML não vaza
para dentro da regra de negócio.

### Como o roteador escolhe

O `TribunalRouter` prefere fonte `pronta()` e, entre duas prontas do mesmo tribunal+grau, devolve a
**registrada primeiro**. Por isso a ordem no `AppServiceProvider` vale dinheiro: a gratuita entra
ANTES da `TjspPrimeiroGrauFonte`, e a paga fica atrás como rede de segurança. Isso vale para o
MONITORAMENTO; desde 2026-09-03 a gratuita também é o card da vitrine no 1º grau (ver abaixo).

### A vitrine — REVISADO em 2026-09-03

> Esta seção dizia que `tjsp_esaj_primeiro_grau` ficava **fora** da vitrine, para não pôr duas
> linhas "TJSP 1º grau" na tela. O diagnóstico estava certo e a conclusão invertida: manteve-se o
> card PIOR. Trocado em 2026-09-03.

✅ **`tjsp_esaj_primeiro_grau` É o card do 1º grau do TJSP.** A paga `tjsp_primeiro_grau` saiu da
prateleira e segue registrada como queda. O cliente paga o mesmo e recebe o que esta página já
media: **105 movimentações contra 5**, teor em 8 atos contra 1 — e o custo nosso cai de R$ 0,20
para R$ 0,00. No plano Corporativo (`enterprise`) sai por R$ 0,00.

🔴 **O 2º grau NÃO foi trocado, e é medição:** `tjsp_esaj_segundo_grau` tem
`aceitaBuscaPorDocumento() === false` — o `cposg` do TJSP não indexa por CPF/CNPJ, e a vitrine
vende por documento. O card da gratuita voltaria **sempre vazio**, então `tjsp_segundo_grau` (paga)
continua sendo a única porta de 2ª instância de SP por documento. Mesmo motivo que mantém o
`trt_processos` e os 44 pares da Justiça do Trabalho fora da vitrine.

⚠️ **"Liberada" continua diferente de "à venda"** — a distinção nasceu aqui em 2026-09-01 e segue
valendo para o 2º grau do TJSP, para o `datajud_historico` e para os 44 TRTs.
`FontesSpPublicacaoTest` trava as duas listas separadamente.

Detalhe das duas trocas (TJSP e TJMG): [`trocas-de-card-tjmg-tjsp.md`](trocas-de-card-tjmg-tjsp.md).

O `tjal_esaj_primeiro_grau` é outro caso: **abre cobertura NOVA**. Alagoas não existe no catálogo da
InfoSimples, então não havia como monitorar processo de lá a preço nenhum.

## O efeito no dinheiro

| | antes | depois |
|---|---|---|
| custo por varredura no TJSP (acervo SAJ) | R$ 0,20 | **R$ 0,00** |
| custo por varredura no TJSP (acervo eproc — ver ressalva abaixo) | R$ 0,20 **por nada** (`612`) | **~R$ 0,01, com ficha** |
| custo por varredura de processo em segredo | R$ 0,20 por registro vazio | **R$ 0,00, com a parede declarada** |
| margem do monitoramento (pior caso, 1 processo/1 chamada) | 66% | **100%** |
| margem da vigilância da parte, diária | R$ 2,80 | **R$ 7,00** |
| tribunais com busca por documento | 2 | 3 |
| movimentações por varredura, 1º grau | 5 | **todas** |
| movimentações por varredura, 2º grau | 5 | **todas** (via cursor do AJAX) |
| movimentações por varredura, eproc | — (não cobre) | **10** (janela pública, declarada) |

⚠️ **A cobertura da vigilância da parte ainda é o gargalo**, não o custo. Três tribunais não é
produto nacional — ver §Próximos passos.

### 🔴 O que os percentuais do censo NÃO dizem (2026-09-02)

Os 34% do eproc e os 43% do SAJ saem de **99 processos com comunicação no DJEN entre 25 e
28/08/2026**. Isso é a fatia de uma amostra de PUBLICAÇÕES em 4 dias — **não** é a composição do
acervo do TJSP, e muito menos a dos nossos clientes.

⚠️ **A amostra é enviesada para o eproc por construção.** Ele é o sistema NOVO: processo que nasce
lá é recente, e processo recente publica mais. Processo antigo e parado quase não aparece no DJEN.

**Medido no acervo REAL em 2026-09-02: 13 processos do TJSP, ZERO com sequencial `4xxxxxx`.** Todos
saem pelo e-SAJ, a R$ 0,00. A porta do eproc nunca foi acionada por processo de cliente.

O número segue útil para dimensionar risco de custo FUTURO — carteira nova com processo recente de
SP vai encostar no eproc. Não serve para descrever o custo de hoje, que é **zero**.

## Armadilhas medidas (as que já custaram bug)

1. **O total da relação vem ANTES da frase.** `"1000 Processos encontrados"` mora em
   `id="contadorDeProcessos"`; a primeira versão do parser casava o `1` de *"Mostrando de 1 até 25"*
   e declarava **1 processo numa parte com 1.000**. Erro silencioso do pior tipo: some em teste de
   acervo pequeno, onde 1 página realmente é o total.
2. **A ficha não é endereçável por número.** A chave real é o par opaco
   `(processo.codigo, processo.foro)`, estável por processo. Guardá-lo faz a segunda varredura
   custar 1 requisição em vez de 2.
3. **"Não existem informações disponíveis" é o nada consta, e vem com `200`.**
4. 🔴 **Página irreconhecível é `retry`, JAMAIS `nao_encontrado`.** Layout novo, WAF ou portal fora
   do ar não são ausência de processo. Num produto de PRAZO, afirmar "nada consta" com base numa
   página ilegível é exatamente como o cliente perde intimação sem nunca saber.
5. **O drill é TETADO** (`max_fichas`, 25). Uma parte grande tem 1.000 processos; sem teto, uma
   varredura viraria mil requisições a um servidor público gratuito — e é assim que se perde a
   porta. O que fica de fora é declarado em `fichas_truncadas`, nunca some.
6. **`DataBr::parse`, nunca `Carbon::parse`.** A origem manda `dd/mm/aaaa` e o Carbon lê
   `03/08/2026` como 8 de março — data errada vira movimentação "nova" no diff.
7. **Proxy é por tribunal.** Global penduraria o TJSP — que responde direto e é o maior acervo do
   país — numa VM que pode cair.

## 🔴 Backfill histórico — a armadilha que a janela funda cria

**Esta é a parte que quase entrou em produção quebrada, e a razão de a fonte ter sido desligada por
algumas horas em 2026-09-01.**

A vantagem da origem nova é também o seu risco. O motor de monitoramento foi construído inteiro em
cima da janela de **5** da fonte paga; o portal devolve **o processo inteiro**. Num processo que
**já era monitorado**, a primeira varredura pela origem nova traz dezenas de atos de anos atrás —
todos inéditos para o nosso banco, todos "novos" pelo hash.

Sem guarda, o efeito seria:

1. `NotificadorMovimentacoes` dispara **um alerta por ato antigo não-ruído** (≈53% do corpus). Os 8
   processos monitorados em 2026-09-01 são **todos do TJSP** — o cliente receberia dezenas de avisos
   sobre despachos de 2015 como se fossem de hoje.
2. `possivel_lacuna` vira **true falsamente**: com `$novas === count($movimentacoes)`, um processo
   que só ganhou histórico seria marcado como tendo buraco.

Num produto de PRAZO, o item 1 é o pior tipo de defeito: não quebra nada visivelmente, e **ensina o
usuário a ignorar o alerta que um dia vai importar.**

### A guarda

`PersistenciaProcessos::gravarUm` passou a ler `$maisAntigaConhecida` (o `MIN(data)` das
movimentações já gravadas), e:

- ato **anterior** a essa fronteira nasce com `notificada_em` preenchida — entra na timeline (que é
  o ganho da origem nova) sem nunca passar pela fila do notificador;
- ele conta em `movimentacoes_historicas`, **não** em `movimentacoes_novas` — somá-los diria
  "50 novidades" num processo parado há anos;
- a lacuna passa a comparar com `$daJanela = count($movimentacoes) - $historicas`. ⚠️ Sem esse
  desconto a lacuna deixaria de ser detectada **em silêncio** — o oposto do bug e igualmente ruim,
  e por isso há um teste dedicado a provar que a lacuna REAL continua acusando.

> **A regra em uma frase:** histórico anterior ao que já se conhecia não é novidade — é a janela
> ficando mais funda.

### ✅ Provado em produção (2026-09-02)

Primeira varredura real com a origem nova, no `1038911-30.2025.8.26.0506` — processo que já era
monitorado pela fonte paga, com 5 movimentações no banco (`MIN(data)` 26/05/2026):

| | |
|---|---|
| movimentações no portal | 104 (99 distintas — o portal repete 5 linhas idênticas) |
| gravadas | **99**, todas com hash distinto |
| anteriores ao `MIN(data)` conhecido | **92**, nascidas com `notificada_em` preenchido |
| alertas disparados | **1**, sobre o prazo real |

🔴 **Sem a guarda seriam dezenas de alertas sobre atos de 2025** num processo cujo único fato novo
é a sentença de 28/08. A mais antiga gravada é de 29/07/2025 e entrou na timeline sem passar pela
fila — que é exatamente o comportamento desenhado.

⚠️ **Isto vale para QUALQUER origem que amplie a janela**, não só o e-SAJ. O DJEN, o PJe e o eproc
vão cair na mesma armadilha quando chegarem.

## Efeito colateral bom: o mapa de tribunais fechou

`App\Support\Monitoramento\TribunalCnj` tinha só os 7 estados do catálogo pago, com um aviso
explícito de que preencher os outros 20 de memória poria um nome de estado ERRADO na página cujo
propósito é ser honesta.

🔴 **As 20 linhas novas não foram lembradas, foram MEDIDAS.** O DJEN devolve `siglaTribunal` ao lado
do número CNJ, então o par sigla↔`J.TR` sai de dado real: 5 comunicações por tribunal, na mesma
data, **20 de 20 com `distintos=1`** e nenhuma colidindo com as 7 linhas que já existiam —
incluindo o `8.25`=SE que o docblock citava como armadilha. Repetir a medição é uma requisição
gratuita por tribunal.

Agora a página de cobertura diz "TJAL — Alagoas" em vez de "8.02".

## 🔴 O bloqueio que não existia — a medição feita sobre dado de seed

**Este é o item mais importante do doc, e a correção mais cara que ele registra.**

A versão anterior desligou o TJSP com esta tabela: "medido nos 8 processos monitorados reais, o
`cpopg` acha 2 e devolve *Não existem informações* para 5". A conclusão que saiu dali — *"a
consulta pública do e-SAJ NÃO é o mesmo acervo do endpoint pago"* — governou a feature por horas e
motivou a proposta de encadeamento.

🔴 **Os 5 processos "que a InfoSimples enxerga e o portal não" são dados de demonstração.** Vêm de
`database/seeders/VideoDemoSeeder.php`, pertencem ao usuário `demo.video@oficialdata.com.br`,
foram criados todos no mesmo segundo (`15:24:08`) e trazem partes inventadas — *Metalúrgica
Boreal*, *Embalagens Vitória*, *Comercial Delta*, com a mesma advogada *Mariana Duarte* em todos.
Nenhum deles existe em tribunal nenhum, e nenhum deles foi consultado na InfoSimples: o histórico
no banco foi semeado junto.

Refeita a medição sobre os processos REAIS do acervo:

| processo | `cpopg` público | movs no banco (fonte paga) |
|---|---|---|
| `0017908-56.2026…0100` | ✅ 8 movimentações | 4 |
| `1038911-30.2025…0506` | ✅ 109 | 5 |
| `1044270-58.2025…0506` | ✅ 45 | — |
| `1045383-47.2025…0506` | ✅ 64 | — |
| `0148100-73.2009…0100` | ✅ 232 | — |

**5 de 5.** A lição não é sobre o e-SAJ: é que *"medido nos processos reais"* precisa incluir a
pergunta **quem criou estas linhas**. Um seeder de vídeo produziu uma tabela de cobertura
convincente, com números plausíveis, que apontava para o lado errado.

## Cobertura de verdade — censo de 99 processos reais

Números tirados do **DJEN** (comunicações do TJSP de 25 a 28/08/2026, 99 processos distintos com
movimentação recente), cada um consultado no `cpopg` público:

| desfecho | qtd | quem cobre | a InfoSimples cobre? |
|---|---|---|---|
| ficha principal | 27 | e-SAJ direto, R$ 0,00 | sim, janela de 5 |
| **ficha de INCIDENTE** | 16 | e-SAJ direto, layout próprio | sim |
| **segredo de justiça** | 21 | ninguém | ❌ registro VAZIO, `code 200`, **cobra R$ 0,20** |
| **nativo do eproc** (`4xxxxxx`) | 34 | consulta unificada, ~R$ 0,01 | ❌ `code 612`, **cobra R$ 0,20** |
| formulário devolvido | 1 | a investigar | — |

Os dois casos-limite foram provados com **chamada paga real**, não por inferência:

- `4001147-48.2025.8.26.0347` (eproc) → InfoSimples: `code 612`, `billable: true`, R$ 0,20. A
  unificada devolve a capa completa.
- `1008102-66.2025.8.26.0309` (segredo) → InfoSimples: `code 200` com **todos os 27 campos em
  branco**, R$ 0,20. Um consumidor desatento lê isso como "processo sem movimentação".

🔴 **Em nenhum cenário medido a origem paga entrega mais que a gratuita. Em dois ela entrega menos
e cobra.** É por isso que a saída não foi encadeamento até a InfoSimples: não há degrau nenhum
abaixo dela que ela cubra.

## Os cinco desfechos, e os três que estavam errados

Antes deste trabalho a fonte tratava bem dois desfechos de cinco. Nenhum dos três errados levantava
erro — é a família de defeito que ensina o cliente a confiar num acervo que está mentindo.

### 1. Ficha de incidente (16% dos processos ativos)

Cumprimento de sentença, execução de sentença e recursos têm cabeçalho PRÓPRIO: **sem
`id="numeroProcesso"`, sem `classeProcesso`, sem `assuntoProcesso`, sem `juizProcesso`**. Classe e
número vêm juntos dentro de um `unj-larger` ("Cumprimento de sentença (0003299-55.2016.8.26.0347)"),
a situação num `unj-tag` e o tipo num `unj-label`, todos sem `id`. Os dois layouts são separados no
HTML pelos comentários `<!--principal -->` e `<!-- incidente -->`.

Antes: registro sem número, sem classe e sem juiz — e registro sem número não casa com nada no
acervo.

⚠️ O bloco traz também um link `.processoPrinc` para o feito de origem. Ele virou
`processo_principal`, chave própria: mapeá-lo para `apensado` faria `VinculosProcesso` criar um
vínculo `apensado_a` e a linha do tempo afirmar *"Este processo foi apensado a outro"* sobre um
cumprimento de sentença.

### 2. Segredo de justiça (21%)

O processo EXISTE e o conteúdo está atrás da senha (Res. 121 do CNJ). O portal responde `200` com o
cabeçalho VAZIO e sem tabela de partes nem de movimentações. Virou desfecho próprio
(`ProcessoParser::acessoRestrito`), com `retry` e mensagem que nomeia o processo.

🔴 `retry`, nunca `nao_encontrado` — apagaria do acervo um processo que existe — e nunca `sucesso`,
que gravaria ficha vazia por cima de uma cheia. **É exatamente o que a InfoSimples faz aqui, e
cobrando.**

### 3. Acervo do eproc (34 dos 99 do censo)

Ver §A segunda porta.

## Paridade de campos — os sete que faltavam

Conferido contra `tests/Fixtures/Consultas/tjsp_primeiro_grau_p3.json`, resposta PAGA do mesmo
processo. A fonte passou a extrair `peticoes_diversas`, `audiencias`, `historico_classes`,
`incidentes`, `apensos`, `apensado` e a `situacao`.

🔴 **`apensos` não é enfeite.** `VinculosProcesso` o converte em `ProcessoVinculo`, que alimenta a
tela de apensos descobertos (`docs/verticais/advocacia/feats/apensos-e-processos-ligados.md`).
Trocar a origem paga pela gratuita sem ele teria apagado uma feature inteira sem um erro aparecer.

⚠️ **Divergência deliberada do shape pago:** a InfoSimples devolve a linha de placeholder do portal
como se fosse dado (`{"data": "Não há petições diversas vinculadas a este processo.", "tipo": null}`).
Aqui ela é descartada — repetir o defeito só para "ficar igual" poria uma frase de aviso dentro de
uma lista de datas.

### O polo de rótulo aberto

🔴 O e-SAJ nomeia o polo pela CLASSE processual, e o universo é aberto. Censo de 43 fichas: 12
rótulos distintos (`exeqte`, `exectdo`, `reqte`, `reqdo`, `reqda`, `exectda`, `perito`,
`interesdo`, `terintcer`, `gestor`, `conftefato`, `conjuge`) — **8 deles fora da lista fixa de
`ProcessosDeRelacaoSimples::chavesPolo()`**.

O caso concreto: no `1001136-51.2024.8.26.0009` a ré é *Telefonica Brasil S.A.* sob o rótulo
`reqda`. O parser lia; a fonte descartava; o processo era gravado **sem polo passivo**. A tela
mostrava o processo, só que sem a outra parte.

A correção não foi engordar a lista: o parser passou a **declarar** quais chaves são parte
(`partes_rotulos`), e `EsajProcessosFonteBase` monta os polos a partir disso. Rótulo novo do
tribunal passa a valer sozinho.

## 🔴 A fonte paga perde PARTE, não só movimentação (medido em 2026-09-01)

Isto não estava em doc nenhum, e é mais grave que a janela de 5.

O payload da InfoSimples para `tribunal/tjsp/primeiro-grau` tem **7 colunas de parte, fixas**:
`autor`, `reqte`, `reqdo`, `exectdo`, `fiadterc`, `indiciado`, `advogado`. Rótulo fora dessas 7 não
tem onde caber — `exeqte`, `embargte`, `embargdo`, `agravante`, `agravado`, `gestor`, `exectda`,
`reqda` simplesmente **não vêm na resposta**. Não é o nosso `chavesPolo()` descartando (`exeqte`
está lá desde sempre): é a origem que não manda.

Contagem sobre as **142 fichas pagas distintas** das fixtures de `tests/Fixtures/Consultas/`:

| | quantas |
|---|---|
| **sem NENHUMA parte** | 29 |
| com uma só parte (a outra some) | 81 |
| com 2+ | 32 |

**110 de 142 (77%) chegam com parte faltando.** No processo de referência
(`0041913-62.2006.8.26.0224`), o exequente é o **PROCON** — e a string `PROCON` não aparece em
lugar nenhum da resposta paga.

Provado no portal, nos mesmos três processos que a paga devolveu sem parte alguma:

| processo | classe | o que o portal devolve |
|---|---|---|
| `1003643-47.2024.8.26.0344` | Embargos à Execução Fiscal | `embargte` TELEFONICA BRASIL · `embargdo` PREFEITURA DE MARÍLIA |
| `1504554-41.2020.8.26.0344` | Execução Fiscal | `exeqte` PREFEITURA DE MARÍLIA · `exectda` Telefônica Brasil |
| `1000405-93.2019.8.26.0344` | Embargos à Execução Fiscal | `embargte` Telefônica Brasil · `embargdo` PREFEITURA DE MARÍLIA |

3 de 3 completos. 🔴 Acervo sem polo passivo **não casa em busca por parte** e a tela mostra
processo sem adversário — defeito silencioso, do tipo que só aparece quando o cliente pergunta por
que o processo dele não apareceu. Ver §O polo de rótulo aberto para a metade do problema que era
NOSSA.

## A segunda porta — o acervo do eproc

O TJSP roda DOIS sistemas, e o e-SAJ só enxerga o próprio. A `EsajProvider` pergunta à
**Consulta Processual Unificada** *depois* de o `cpopg` gratuito dizer "não existe" — 43% dos
processos fecham antes, a R$ 0,00; o resto custa ~R$ 0,01 de Turnstile.

```
POST https://eproc-consulta.tjsp.jus.br/consulta_1g/externo_controlador.php?acao=tjsp@consulta_unificada_publica/consultar
```

**Três travas medidas, todas já custaram tentativa:**

1. 🔴 **`instancia` NÃO aceita `1`.** Os códigos são `SP` (1º grau), `TJSP` (2º) e `TUR` (turma
   recursal). Valor errado devolve o formulário com `200` e o erro fica num
   `<textarea id="txaInfraValidacao" style="display:none">Instância inválida</textarea>`.
2. 🔴 **Turnstile amarrado ao IP** (sitekey `0x4AAAAAABC6galUOytMs1K-`). `AntiTurnstileTaskProxyLess`
   produz token recusado **em silêncio**. `CapSolver::resolverTurnstile()` exige proxy, e o POST sai
   pelo MESMO proxy BR — mesmo o TJSP respondendo direto no e-SAJ. `hdnInfraCaptcha` é cosmético.
3. 🔴 **`id="txtNumProcesso"` existe nas DUAS páginas** — na capa é um `<dd>` com o número, no
   formulário é o `<input>` onde se digita. Reconhecer a ficha pelo `id` fazia a página de captcha
   recusado passar por ficha. O que separa é o número CNJ estar ali como conteúdo.

⚠️ **A janela do eproc público é RASA: 10 eventos.** O link "Clique aqui para listar todos os
eventos" leva à TELA DE LOGIN. Aqui não vale a frase que vale para o e-SAJ ("a janela é o processo
inteiro") — e por isso o registro declara `janela_movimentacoes: ultimos_10_eventos_publicos`, para
ninguém acima assumir histórico completo. Ainda assim são 10 contra os **zero** que a fonte paga
entrega neste acervo.

## O 2º grau (`cposg`) — outro acervo, três diferenças

1. 🔴 **Nomes de campo diferentes no formulário.** O `cpopg` prefixa com `dadosConsulta.`; o `cposg`
   usa `dePesquisaNuUnificado`/`dePesquisa` e exige `localPesquisa.cdLocal=-1`. Mandar o conjunto do
   1º grau devolve o formulário de volta com `200`.
2. 🔴 **A ficha vem SEM movimentação nenhuma.** O portal as carrega por AJAX em
   `carregarMovimentacoesAjax.do?cdProcesso=…&cursor=…`, de 5 em 5, e cada página só entrega o
   cursor da seguinte. Parar na primeira devolveria **exatamente a janela de 5 da fonte paga**.
   Medido: ficha com 0 atos, 4 páginas, 19 atos.
   ⚠️ E **só a primeira página traz o `<tbody>`** — da segunda em diante vêm `<tr>` soltos. Recortar
   pelo tbody entregava 5 de 19.
3. ⚠️ **Não indexa por documento da parte.** `DOCPARTE` devolveu "Não existem informações" para um
   CNPJ com 1.000 processos no 1º grau. `aceitaBuscaPorDocumento()` é `false` — declarar cobertura
   que a origem não atende faria o roteador escolher a fonte para uma busca que sempre volta vazia.

Relator entra como candidato de `juiz` e órgão julgador como candidato de `vara`; o resto do parser
é o mesmo.

## 🔴 A varredura NUNCA chamou a fonte gratuita (corrigido em 2026-09-02)

**O defeito mais grave que este trabalho produziu, e ele passou por todas as verificações
anteriores.** A fonte estava ligada, deploiada, com 47 testes verdes e smoke passando — e o
monitoramento real, o que roda sozinho e cobra do cliente, nunca a consultou uma vez.

### O que acontecia

`VarreduraProcessos` e `VigilanciaPartes` recebem `ConsultaProvider` por injeção, e o binding do
`AppServiceProvider` é **fixo**:

```php
$this->app->bind(ConsultaProvider::class, fn () => app(ProviderResolver::class)->resolver('infosimples'));
```

O `TribunalRouter` escolhia corretamente `TjspEsajPrimeiroGrauFonte`, montava o slug dela
(`esaj/tjsp/primeiro-grau`)… e mandava para o provedor **pago**, que respondia:

```
code 602 — O serviço informado na URL não é válido
```

`fatal` → `consultar()` devolve `null` → nada é gravado. O comando terminava com
**`0 movimentações novas | 0 alertas`**, e a varredura seguinte repetia tudo.

🔴 **Falha silenciosa completa.** Nada na tela, no comando ou no acervo dizia que a origem nunca
tinha sido perguntada. O processo do cliente ficava parado enquanto o tribunal andava — que é
exatamente o defeito que este produto inteiro existe para não ter.

⚠️ **Por que o smoke não pegou:** `esaj:smoke` resolve o provider pela FONTE
(`$providers->resolver($fonte->provider())`), que é o caminho certo. A varredura usava o injetado.
As duas nunca foram comparadas porque as duas "funcionavam" — uma de verdade, a outra em silêncio.

### Como apareceu

Medido no processo `1038911-30.2025.8.26.0506` (user 1), a primeira varredura real depois da
migração. O que se procurava era o backfill; o que se achou foi que nada era gravado.

### A correção

`providerDe()` nos dois serviços resolve o provider que a FONTE declara, e não o injetado:

| provider injetado | fonte pede | resultado |
|---|---|---|
| `infosimples` | `infosimples` | usa o injetado |
| `infosimples` | `esaj` | **resolve `esaj`** (era aqui que quebrava) |
| qualquer outro nome | qualquer | usa o injetado |

⚠️ **A terceira linha não é detalhe.** Sem ela, os testes que registram um fake em
`ConsultaProvider::class` passariam a resolver o provider REAL: a suíte de monitoramento saiu para
a internet e foi de 122 s para 596 s, com dois testes consultando o TJSP de verdade. Provider
injetado com nome diferente de `infosimples` é injeção deliberada e tem de ser respeitado.

O `ProviderResolver` já devolve tudo envolvido em `ProviderObservado`, então breaker, custo e
detecção de saúde continuam valendo no caminho novo.

### O resultado, no mesmo processo

| | antes | depois |
|---|---|---|
| movimentações | 5 | **99** |
| mais antiga | 26/05/2026 | **29/07/2025** |
| mais recente | 21/07/2026 | **31/08/2026** |
| partes (`polos`) | `null` | **4** (`invtante`, `herdeiro`, `invtardo`, `interesdo`) |
| alertas gerados | — | **1**, sobre o prazo real |

🔴 **Os 4 rótulos de parte deste processo não existem nas 7 colunas da InfoSimples.** Era por isso
que `polos` era `null`: um inventário inteiro no acervo sem inventariante, sem herdeiro e sem
inventariado.

E o ato mais recente é `Julgamento/Homologação de Partilha ou Adjudicação`, de 28/08 — a sentença.
Ela estava fora do acervo do cliente.

## O muro dos 10 eventos do eproc — o que foi testado e o que se fez (2026-09-02)

### O muro é REAL, e não há brecha

A ficha do eproc traz um link *"Clique aqui para listar todos os eventos"*. Foi testado do jeito
rigoroso: **hash fresco, mesma sessão, Turnstile resolvido** → `200` e **página de login**
(`senha` ×11, `login` ×19, keycloak). E o `hash` daquele link é derivado do PROCESSO, não da
sessão — o hash capturado hoje é idêntico ao de ontem. Não há truque de sessão a explorar, e
procurar um seria a coisa errada a fazer.

**O que a porta pública entrega, medido:** 10 eventos de **71** no `4001147-48.2025.8.26.0347`,
com oito meses invisíveis entre a distribuição (23/10/2025) e o ato mais antigo visível
(02/07/2026).

### 1. Os números de evento — estavam sendo lidos e jogados fora

🔴 `FichaParser::eventos()` já extraía o número do evento, e o usava só como guarda de validação
(`preg_match('/^\d+$/', $numero)`) antes de descartá-lo.

O eproc numera os eventos de 1 em diante, sem buraco — então **o maior número visto É o total do
processo**. Guardá-lo (`extras.eventos_janela`) troca "não sei o que falta" por uma conta
conferível na tela do próprio tribunal:

| | |
|---|---|
| `total` | 71 |
| `visiveis` | 10 |
| `maior` · `menor` | 71 · 62 |

O marco de HORIZONTE deixou de pedir fé: agora diz *"O tribunal registra 71 atos neste processo e
a consulta pública mostra 10. Os 61 atos restantes existem e não são ausência de movimentação"*.

⚠️ Serve também à LACUNA entre varreduras, que passa a ser exata: viu até o 71, voltou e o topo é
83 → faltam os eventos 72 a 82, nomeados. O diff por hash só sabia dizer "todos são novos".

### 2. O teor do ato — está aberto, e ninguém tinha buscado

🔴 A coluna 5 da tabela de eventos traz um `<a href="controlador.php?acao=acessar_documento_publico
&doc=…&evento=…&key=…&hash=…">`. Seguido em 2026-09-02 no evento 65: **dois saltos**
(`acessar_documento_publico` devolve um invólucro; dentro dele mora o
`acessar_documento_implementacao` com o conteúdo) e volta o DESPACHO/DECISÃO íntegro, assinado,
com código verificador — **sem login e sem captcha novo**.

> Vistos. Retifico a decisão do evento 56, para constar "Fixo os honorários periciais em 15
> UFESPS…" · assinado por MARCOS THEREZENO MARTINS, Juiz de Direito · verificador 610016603868v2

**Três travas medidas:**

1. 🔴 **O `hash` do documento é preso à SESSÃO** (o do processo não é). Fora dela: `Sem acesso ao
   documento solicitado. Código de segurança inválido.` — 66 bytes com `200`. Por isso a busca
   acontece dentro da consulta que já pagou o Turnstile, e não num job depois.
2. 🔴 **`Http::get($url, [])` APAGA a query string da URL.** O Guzzle trata a opção `query` como
   substituição da query da URI, e as URLs de documento carregam `doc`, `evento`, `key` e `hash`
   ali. Sem eles o portal responde `200` com outra página, o segundo salto não casa e o teor volta
   `null` **sem erro nenhum**. Custou uma rodada de depuração; tratado em `pegarUrlCompleta()`.
3. ⚠️ **Só o evento que gerou documento tem link** — 1 de 10 na medição. Teto em
   `max_documentos_eproc` (5): cada documento são DUAS requisições a servidor público.

🔴 **O teor NÃO entra no `texto`.** `ProcessoMovimentacao::hashDe($data, $texto)` é a identidade do
ato, e a busca do documento pode falhar. Concatenar faria o mesmo ato nascer com hash diferente
conforme a busca tivesse dado certo — o processo ganharia a linha duplicada, uma com teor e outra
sem, sem erro nenhum. Virou **coluna `teor`**, e teor que chega numa varredura posterior enriquece
a linha existente em vez de criar outra.

### 3. A chave de acesso — construída e DESLIGADA

O caminho legítimo para o processo inteiro é o que o próprio tribunal oferece: quem é PARTE recebe
uma chave que abre o feito na consulta pública. O cliente a fornece e passamos a ler o que ele já
podia ler.

**Contrato da requisição, mapeado em 2026-09-02:**

| | |
|---|---|
| endpoint | `eproc1g.tjsp.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica_chave/consultar` |
| campos | `txtNumProcesso` (CNJ com máscara) · `txtNumChaveDocumento` (numérico) |
| captcha | o MESMO sitekey da unificada — `resolverTurnstile()` já serve |

⚠️ **Postar no `controlador.php`** (o interno) devolve *"Sua sessão foi encerrada. Por favor,
inicie uma nova sessão."* O público é o `externo_controlador.php`, como na unificada.

🔴 **LIGADA EM BETA (2026-09-02), por decisão de produto — e o caminho de sucesso segue sem
medição.** Sem uma chave válida em mãos, o POST devolve o FORMULÁRIO com `200`, indistinguível de
"faltou campo". Não temos chave e ninguém aqui é parte em processo do eproc.

A saída foi **entregar aos usuários que TÊM chave, rotulado como beta na tela**: a primeira
tentativa real de um cliente é que vira o nosso smoke. O que torna isso diferente de vender
cobertura no escuro:

- a chave é **opcional** e não muda nada para quem não a fornecer;
- desfecho desconhecido devolve `null` e o motor cai para as portas públicas — **jamais** um "nada
  consta" falso;
- `salvarChaveEproc()` **testa na hora** e conta a verdade ao usuário, em vez de deixar a
  descoberta para uma varredura silenciosa;
- cada tentativa é registrada (`Log::info('chave eproc testada', …)`), que é a medição que faltava.

⚠️ **O sinal que separa "a chave abriu" de "caiu para a pública" é a AUSÊNCIA de
`janela_movimentacoes`** no registro — a porta pública sempre a declara. Sem esse sinal não haveria
como responder ao usuário com honestidade.

**Na tela:** cartão *Histórico completo* na lateral do processo (só aparece onde a origem declarou
janela rasa — oferecer a chave num processo do e-SAJ seria pedir credencial para comprar nada), com
tarja **Beta** no cartão e no modal, e a frase que importa: *"Ainda não testamos com uma chave real.
Se não funcionar, nada se perde."*

Quando a primeira chave abrir uma ficha: tirar o rótulo de beta, registrar o layout medido aqui, e
o item deixa de ser beta. Se recusar em massa, desligar em `chave_eproc_habilitada`.

**Como provar quando houver uma chave real:**

```
ESAJ_CHAVE_EPROC_HABILITADA=true php artisan esaj:smoke <numero> --chave=<chave>
```

Se vier ficha, ligar o gate. Se vier formulário, o desfecho é `null` e o motor cai para as portas
públicas — **nunca** "nada consta".

**Onde a chave mora:** coluna `processos.eproc_chave`, cast `encrypted`. É credencial, não
metadado: abre o processo inteiro para quem a tiver, inclusive quem lesse um dump do banco. A tela
(`POST /app/processos/{id}/chave-eproc`) diz se existe, jamais qual é — eco de credencial em JSON é
como ela vaza para log de proxy. Campo vazio APAGA, que é como o cliente revoga sozinho.

### O que ainda separa o eproc do e-SAJ

Com 1 e 2, o eproc para de mentir sobre o que não tem e entrega o teor do que tem. Mas **10 de 71
continua sendo 10 de 71**: petições, audiências, apensos e o histórico profundo seguem do lado de
lá. Só a chave (3) iguala, e ela depende de o cliente fornecer.

## 🔴 O custo que a segunda porta não declarava (corrigido em 2026-09-01)

Encontrado ao testar a fonte, não ao construí-la: um smoke de número inexistente levou **8,4 s**
contra 1,4–2,2 s dos caminhos que fecham no e-SAJ, e declarou `price: R$ 0,00`. Os 8,4 s eram a
segunda porta sendo aberta — Turnstile resolvido, ~R$ 0,01 de CapSolver queimado — e o preço saía
zero.

A causa: `price` era **argumento** do construtor da resposta, e só o ramo do sucesso o passava.
Quatro saídas posteriores ao gasto declaravam zero: `vazio()` (não existe em nenhuma das duas
portas), `restrito()` (segredo repassado pela unificada), `falhaDaPorta()` (token recusado ou
instância inválida) e o `return null` do POST que falha.

⚠️ **O desfecho mais comum da segunda porta é justamente o "não achei"** — ela só é consultada
depois de o e-SAJ dizer que não existe. O custo sumia exatamente onde deveria acusar que a porta
cara foi aberta por nada. E, no caso da recusa, o desfecho é `retry`: o gasto se repete.

A correção troca o argumento por um **acumulador da consulta** (`EsajProvider::$custoCaptcha`),
zerado em cada `consultar()` e incrementado no instante em que o token é resolvido. Todas as
respostas o leem. Saída nova nasce declarando o custo — o defeito não pode voltar por esquecimento.

4 testes novos em `EsajCoberturaTjspTest`: os três desfechos pós-captcha declarando R$ 0,01, e o
contrapeso de que uma consulta que fecha no e-SAJ **depois** de outra que abriu o eproc continua
declarando R$ 0,00 (acumulador não vaza entre consultas do mesmo provider).

## Duas armadilhas de transporte que apagam dado sem erro

### O cookie do `search.do`

🔴 O e-SAJ amarra a busca ao cookie de sessão: com o MESMO cookie, a segunda busca por número
devolve **o formulário de volta, com `200`**. Não é erro, não é "não existe" — é uma página que se
parece com uma resposta.

Medido sobre 99 processos: **sessão reusada acertou 3 e devolveu formulário em 96; cookie limpo por
requisição acertou 99 de 99.** O provider usa um `CookieJar` novo por consulta — o jar precisa
existir (o caminho por número é um `302` que depende do cookie da mesma cadeia), o que não pode é
sobreviver à requisição seguinte.

### O charset

🔴 As duas portas não falam o mesmo idioma de bytes, e o cabeçalho mente nas duas direções: o e-SAJ
anuncia `ISO-8859-1` em algumas rotas e entrega UTF-8 válido; o `eproc-consulta` entrega latin-1 de
verdade.

⚠️ **Ler latin-1 como UTF-8 não estoura nada — apaga campo.** Os padrões do parser usam `/u`, e
sobre bytes inválidos o PCRE devolve `null` em silêncio. Medido: a ficha do eproc voltou com juiz e
valor preenchidos (sem acento) e **sem classe, sem órgão julgador e com 1 movimentação em vez de
10**. Dado a menos com cara de dado completo.

A decisão passou a ser do CONTEÚDO (`mb_check_encoding`), não do cabeçalho.

### O `[^>]*` que come atributo

O portal põe HTML dentro de atributo (`onmouseover="…<div>Fone: …</div>…"`). Casar o atributo com
`[^>]*` para no `>` de dentro das aspas: o órgão julgador saía como `Fone: (16) 3221-1907`.

### A entidade `&nbsp` sem ponto-e-vírgula

O `cposg` escreve `Advogado:&nbsp Fulano`. O navegador aceita a entidade aberta; o
`html_entity_decode()` do PHP exige o `;` e devolve o `&nbsp` literal — que ia gravado dentro do
nome da parte no acervo do cliente. Fechada antes de decodificar, em `ProcessoParser::texto()`.

### O resultado ÚNICO que não vem como lista

Medido em 2026-09-01, com CPF: quando o documento da parte tem **exatamente um** processo, o
`search.do` não devolve relação nenhuma — redireciona para a ficha. Como a ficha carrega âncoras
`processo.codigo=` próprias (apenso, incidente), lê-la como relação devolvia **o processo errado**
num CPF e **nenhum** no outro, os dois com `status=sucesso`. Discriminado por
`id="listagemDeProcessos"`, que só a relação tem.

## Busca por CPF/CNPJ — o que a origem indexa

| busca | 1º grau (`cpopg`) | 2º grau (`cposg`) |
|---|---|---|
| número CNJ | ✅ | ✅ |
| CPF | ✅ medido | ✅ medido (2026-09-06) |
| CNPJ | ✅ medido — 1.000 processos numa parte grande | ✅ medido — **493 processos** |

O campo é o mesmo `DOCPARTE`, e o próprio portal declara o que aceita: *"o número completo de
algum documento de qualquer parte do processo, por exemplo 012345678 (RG), 12345678901 (CPF)"*. A
relação pagina de 25 em 25 e o teto de fichas lidas por página é `consultas.providers.esaj.max_fichas`.

### 🔴 O 2º grau era `false` por uma medição certa com conclusão errada (corrigido em 2026-09-06)

Esta seção dizia que o `cposg` **não** indexa por documento, apoiada num teste real: `DOCPARTE`
devolveu "Não existem informações" para o `02558157000162`, que no 1º grau tem 1.000 processos.

O alvo é que estava errado. **Ter mil processos em 1ª instância não implica ter um recurso em 2ª.**
Um único alvo negativo virou uma afirmação sobre o índice, e ela sobreviveu cinco dias mantendo o
TJSP 2º grau na fonte paga.

Refeito com o `29979036000140` — escolhido justamente por ser um alvo que a fonte **paga** já havia
encontrado (lote 585, 24 registros) — o mesmo `cposg` devolveu **493 processos encontrados**.

O índice sempre existiu. Quem não lia era o `ProcessoParser`, por duas divergências de marcação
entre o SAJ5 do 2º grau e o `cpopg`:

| | `cpopg` (1º grau) | `cposg` (TJSP 2º grau) |
|---|---|---|
| âncora da ficha | `processo.codigo` **+ `processo.foro`** | só `processo.codigo` — **2ª instância não tem foro** |
| total da relação | `id="contadorDeProcessos"` | `class="resultadoPaginacao"` |

O regex exigia os dois pedaços do endereço e casava **0 de 25** âncoras; o total caía em `null`.

⚠️ **E o mesmo defeito de total já estava em produção nos SAJ6.** Nenhum 2º grau publica
`contadorDeProcessos`, então `totalDaRelacao()` devolvia `null` para TJAL, TJCE, TJAC, TJAM e TJMS
também — o `abrirRelacao()` caía em `count($itens)` = 25 e anunciava **1 página** sobre acervos de
centenas (a fixture do TJCE declara 431). Corrigido junto.

**Comparação no mesmo documento:**

| | `tjsp_segundo_grau` (InfoSimples) | `tjsp_esaj_segundo_grau` (nosso) |
|---|---|---|
| processos vistos | 125 (5 páginas) | **493** (20 páginas) |
| o que a relação entrega | números soltos | ficha com classe, assunto, relator, órgão julgador |
| custo NOSSO por página | R$ 0,20 | **R$ 0,00** |
| latência | ~3,5 s, e trava em `609` por alvo | ~0,1 s a busca; ~55 s abrindo as 25 fichas |

⚠️ **A lição que fica no lugar da regra antiga:** *um alvo negativo não mede um índice.* Só declara
"a origem não indexa por X" o teste cujo alvo comprovadamente TEM acervo naquele grau.

### Paginação (2026-09-06) — a troca tinha custado o alcance

Ao sair da fonte paga o produto ganhou acervo e **perdeu alcance**: `tjsp_segundo_grau` era
`FontePaginada` e a nossa não era, então das 20 páginas que o `cposg` declara o cliente só
alcançava a primeira. O card dizia a verdade (*"493 localizados na origem; 25 detalhados nesta
consulta"*) e não havia como pedir o resto — `ExpansaoPaginasService::orcamento()` devolvia `null`.

A família e-SAJ passou a implementar `FontePaginada`. **Medido em 2026-09-06** no `29979036000140`:
páginas 1, 2 e 3 devolvem 25 processos cada, com **sobreposição zero** entre elas — `paginaConsulta`
percorre o acervo de verdade. Pelo nosso código, a página 2 volta `pagina_atual: 2`,
`total_paginas: 20`, `total_registros: 493`, `total_detalhados: 25`.

Três decisões do contrato:

- **`total_registros` não é recontado ao mesclar.** Ele é o total que a ORIGEM declara; trocá-lo
  pela contagem do que já se coletou subdeclararia o acervo justamente na tela em que o usuário
  decide se compra mais páginas. Quem cresce é `total_detalhados` — mesma divisão do SIGEF
  (`total_recebidos`), e o oposto do TJSP pago, cuja relação só conta o que veio.
- **A dedup é pelo número do processo**, porque o portal REORDENA entre chamadas: a página 2 pedida
  depois pode repetir item da 1.
- **`paginaMaximaConsultavel()` é `null`** — o e-SAJ não tem teto próprio como a API do SIGEF (que
  para na 5). Quem limita é o acervo e o teto por execução (`advocacia.paginacao.max_paginas`).

⚠️ **Bloco já gravado não ganha a oferta**: `total_paginas` só passa a existir nas consultas feitas
a partir daqui. Resultado antigo devolve `orcamento() === null` e não mostra oferta quebrada.

## Como conferir uma consulta sem gastar nada

```
php artisan esaj:smoke 1053114-06.2015.8.26.0002        # 1º grau, ficha principal
php artisan esaj:smoke 2210819-07.2025.8.26.0000 --grau=2
php artisan esaj:smoke 4001147-48.2025.8.26.0347        # cai na porta do eproc, ~R$ 0,01
php artisan esaj:smoke <numero> --json                  # o registro cru, como a persistência o vê
```

O comando roteia pelo `TribunalRouter` igual à varredura de verdade e **para antes de cobrar**:
não debita saldo, não cria assinatura, não grava processo. Fonte que cobra do provedor é recusada
sem chamar — `--permitir-paga` libera quando a comparação com a paga é justamente o alvo.

Testar pela tela (`/app/processos` → *Monitorar Processo*) também funciona e é o teste
ponta-a-ponta de verdade, mas ele cria a assinatura e a primeira varredura debita
`CobrancaMonitoramento` — é o preço ao CLIENTE, não o custo da origem, que segue R$ 0,00.

## 🔴 O polo sumia entre o parser e a tela (corrigido em 2026-09-10)

Achado na **primeira conferência humana** do protocolo de
[`conferência de tribunais`](../../verticais/advocacia/conferencia-tribunais.md): TJAL, Itaú
`60701190000104`, 364 processos, comparados no portal um a um.

Cobertura, ordem, classe, órgão, assunto e o "nada consta" do alvo vazio: **todos corretos**. O que
faltava era quem é quem. O `ProcessoParser` lia as partes e `EsajProcessosFonteBase::linha()`
descartava — o cliente recebia 364 processos sem saber, em nenhum, se o alvo **processa ou é
processado**.

🔴 **Terceira ocorrência do mesmo defeito nessa linha** (as anteriores: a última movimentação e os
apensos, ambas no docblock dela). O padrão é **lista branca contra campo de nome dinâmico**. Nos 5
primeiros processos do mesmo alvo o TJAL usou **três pares de rótulos**:

```
Recorrente / Requerido      Recorrente / Recorrido      Apelante / Apelado
```

Nenhum dos seis está em `chavesPolo()`, que só conhece rótulos de 1º grau. Uma lista fixa não tem
como cobrir apelação, agravo, embargos, recurso inominado e execução ao mesmo tempo — quem sabe o
rótulo é a origem, e ela já o declara em `partes_rotulos`.

**Correção:** a linha monta as partes a partir de `partes_rotulos`, com `chavesPolo()` de reserva
para payload que não os traz. O magistrado entra junto, na chave certa por grau: `relator` no 2º,
`juiz` no 1º — o presenter tem rótulo para os dois, e chamar desembargador de juiz é errado para
quem lê o card. Vale para as **10 fontes e-SAJ**.

⚠️ **Aberto:** `distribuicao` sai vazia no 2º grau. Não é dado perdido — a 2ª instância não tem
distribuição, tem "Recebido em: 09/09/2026", que não capturamos como campo.

## Próximos passos

Em ordem de custo-benefício **medido**, não de intuição:

- [ ] **O 1 formulário devolvido** do censo (`1004629-36.2017.8.26.0347`) não foi explicado. É 1%
      do corpus, mas é o único desfecho ainda sem nome.
- [ ] **`possivel_lacuna` com janela de 10.** A porta do eproc entrega 10 eventos; numa varredura de
      4 dias em processo agitado, cabe perder ato entre passagens. O registro já declara
      `janela_movimentacoes`, mas `PersistenciaProcessos` ainda não usa esse sinal para acusar
      lacuna. ⚠️ Enquanto não usar, a lacuna do eproc é invisível.
- [ ] **Turnstile sem CapSolver.** Chromium real saindo do proxy BR provavelmente passa sozinho no
      Turnstile em modo gerenciado, o que zeraria os R$ 0,01. Não medido; custa 1 GB de VPS e fila.
- [ ] **Aposentar a busca por documento no 2º grau da fonte paga**, pelo mesmo motivo que ela não
      existe aqui: o acervo não indexa por documento, e a fonte paga já entregava "lista de
      escalares" por isso.
- [ ] **F2 — mais tribunais no MESMO motor.** e-SAJ cobre TJSP, TJAC, TJAL, TJAM, TJCE, TJMS. Cada
      um é uma linha de config + uma classe de 40 linhas, desde que passe no smoke. TJAC e TJCE
      dependem de resolver o DNS.
- [ ] **F4 — motor PJe.** Maior cobertura por motor (TJRJ, TJCE, TJDFT, TJES, TJMA, TJMT, TJPA,
      TJPB, TJPE, TJBA + TRTs + TRFs), mas **exige captcha** — reCAPTCHA no TJMG/TJPE, hCaptcha no
      TJBA/TRF1. Agora há `resolverTurnstile` ao lado dos outros três no `CapSolver`.
- [ ] **F5 — motor eproc de outros estados** (TJRS, TJMG, TJSC, TJMS, TRF4). O `Eproc\FichaParser`
      já existe e lê a capa do eproc; o que muda por tribunal é o endereço e a porta de entrada.
      ⚠️ TJRS devolveu `403` até pelo proxy.
- [ ] **F6 — Projudi** (TJGO, TJPR). Busca pública atrás de login: pior alvo, deixar por último.
- [ ] **DJEN como camada de DETECÇÃO.** Trabalho separado e complementar: grátis, 57 tribunais
      medidos, com teor e partes, mas **só comunicação** — não tem juntada nem despacho interno, e
      não traz CPF/CNPJ. Já provou seu valor aqui: os 99 números deste censo saíram dele.

## Riscos

- **Layout do portal muda sem aviso.** Mitigado por: fixtures de HTML REAL nos testes, `retry` em
  vez de "nada consta", e a fonte paga registrada logo atrás.
- **Origem gratuita não tem SLA nem contrato.** Não arrancar a InfoSimples do registry: ela é a
  rede de segurança, e desligar a chave já faz o roteador reassumir.
- **Educação com a origem.** `pausa_ms` e `max_fichas` existem para isso. Rajada é o que faz um
  portal público ganhar WAF — e aí a economia vira zero para todo mundo.
- **Dependência do proxy nos tribunais que exigem saída BR.** A VM Oracle é Always Free; se cair,
  esses tribunais viram `retry` e pausam, não cobram errado.
