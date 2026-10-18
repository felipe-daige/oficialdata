---
status: em-andamento
atualizado: 2026-09-14
owner: OficialData
tags: [advocacia, tribunais, validacao, qualidade, esaj, pje]
---

> **Organização judicial (07/10/2026):** retomar pela [memória por tribunal](../../provedores/tribunais/estados.md). Este documento mantém o contexto do produto; disponibilidade e entrega exigem código/config e ledger atuais.

# Conferência das fontes de tribunal

Como provar que o que entregamos ao cliente é o que o tribunal diz — fonte por fonte, com
evidência datada, e sem repetir a conferência duas vezes.

Inventário e contratos de entrada: [`fontes.md`](fontes.md). Arquitetura e gates:
[`README.md`](README.md).

## Por que existe

O TJSP é a única fonte de tribunal que já passou por conferência de perto: um censo de 99
processos reais, um a um no portal público, registrado em `tests/Unit/Advocacia/EsajCoberturaTjspTest.php`.
🔴 **Três dos cinco desfechos possíveis estavam errados** — ficha de incidente virava registro
meio-vazio, segredo de justiça virava "página irreconhecível" e processo nativo do eproc virava
**"nada consta"**. Nenhum dos três levantava erro.

As outras 15 fontes de tribunal com leitura própria herdaram a confiança **por serem o mesmo
motor**. É essa premissa que este documento ataca: cada instalação de e-SAJ e de PJe tem versão,
conjunto de campos, texto de vazio e paginação próprios.

O modo de falha que importa não é ler errado — é o **vazio**. Uma busca que devolve zero numa parte
que tem processo entrega "nada consta" com cara de verdade, e nada no sistema reclama.

## O que já se sabe (medido em 2026-09-10)

**Em produção, 9 fontes nunca devolveram um único processo:** TJAC, TJAM, TJCE, TJMS, TJMG, TJPE,
TRF1, TRF6 e TJRJ, em 7 a 9 consultas cada. Isso **não** é prova de defeito — a base de clientes é
paulista, e o `tjrj_eproc_processos` (InfoSimples, origem de confiança) está igualmente zerado. Mas
significa que **o caminho feliz dessas fontes nunca foi observado em produção**, nem uma vez.

**As sondas diretas desmentem a hipótese pior.** Relação por `DOCPARTE`, do host de produção, **sem
proxy**:

| sonda | hoje | medido em 2026-09-02 |
|---|---|---|
| TJAL 1º grau · Bradesco `02558157000162` | 564 | 570 |
| TJAL 2º grau · Bradesco | **vazio** | 456 |
| TJAL 2º grau · Itaú `60701190000104` | 364 | — |
| TJCE 2º grau · Bradesco | 431 | 431 |
| TJAC 2º grau · Bradesco | 10 | 10 |
| TJMS 2º grau · Bradesco | **vazio** | 783 |
| TJMS 2º grau · Itaú | 459 | — |
| TJAM 2º grau · Bradesco | 318 | 1.857 |

Nenhuma fonte está cega. Mas duas lições saem daí:

🔴 **Alvo único é canário mentiroso.** O Bradesco sumiu do 2º grau do TJAL e do TJMS — os mesmos que
mediram 456 e 783 oito dias antes — enquanto o Itaú devolve 364 e 459 nos mesmos portais. Um canário
de um alvo só teria acusado duas fontes sadias hoje.

⚠️ **Número esperado apodrece.** TJAM caiu de 1.857 para 318 no mesmo CNPJ. Acervo de tribunal muda
por reautuação, sigilo e arquivamento. A asserção é **"devolveu acervo"**, nunca "devolveu N".

## As 4 perguntas da conferência

Em ordem. A primeira que falhar invalida as seguintes.

1. **Cobertura** — o portal declara 456 e entregamos 25: a tela avisa que há mais? `tem_mais_paginas`,
   `total_registros` e `total_paginas` existem no bloco do `EsajProcessosFonteBase`; falta provar
   que chegam ao cliente. Paginação silenciosa é falso "nada consta" com outro disfarce.
2. **Fidelidade da linha** — número, classe, vara/órgão e distribuição batem um a um com a tela?
3. **Desfecho** — os cinco casos do censo do TJSP (ficha principal · incidente · segredo de justiça ·
   processo nativo de outro sistema · formulário devolvido) existem neste portal? Como cada um sai
   para o cliente?
4. **O vazio** — num alvo local sem processo, portal e leitor concordam? É a direção que ninguém
   testa, e a que o cliente compra sem saber.

## O kit — `consulta:conferir-tribunal`

```
php artisan consulta:conferir-tribunal tjal_esaj_segundo_grau --cnpj=60701190000104
```

Roda a fonte de verdade (R$ 0 nos portais públicos), e produz:

- **A receita manual** — URL, caderno, campo e valor exatos, derivados do provider, para o humano
  repetir a **mesma** busca no navegador. Sem isso, divergência é ambígua: não se sabe se o leitor
  errou ou se a busca foi outra.
- **O confronto de cobertura** — total declarado pela origem × registros entregues × o que a tela diz.
- **A tabela de conferência** — as linhas entregues, com coluna vazia para o humano marcar.
- **O HTML cru**, salvo em `assets-privados/conferencias/<fonte>/<data>-<documento>/`. Binário e HTML
  nunca entram em `docs/`.

⚠️ O leitor sai do host de produção; o conferente sai do próprio IP. São dois caminhos independentes
até o mesmo portal — concordância vale mais que auto-conferência, e divergência já aponta para a rota
antes do parser.

## O que sobra depois

Uma conferência humana não se repete. Ela vira, no mesmo commit:

1. **Fixture** — o HTML cru em `tests/Fixtures/Esaj/` ou `tests/Fixtures/Pje/`.
2. **Teste Pest** — travando exatamente o que o humano confirmou, no molde do `EsajCoberturaTjspTest`.
3. **Linha no ledger** — `conferencias/<tribunal>.md`: data, alvo, total do portal, total entregue,
   veredito e quem assinou.

## Vivacidade

Conferência prova o passado. O que a mantém válida é o canário, no molde do `rpa:canario`, que já
tira ONR e CNDT da venda quando a forma do portal quebra:

- **2 a 3 alvos por tribunal**, e o alarme só dispara quando **todos** voltam vazios — pela lição do
  Bradesco.
- Reprovação abre pendência no kanban do admin e chama `FonteSaudeService`, que já sabe tirar fonte
  da venda.
- 🔴 **Nunca assertar contagem.** A asserção é "devolveu acervo" e "a forma da relação continua de pé".

✅ **Entregue em 2026-09-12:** `consulta:canario-tribunal` (`app/Console/Commands/CanarioTribunalCommand.php`),
com os alvos medidos em `consultas.canario_tribunal.alvos`. Detalhe na seção
[Canário de tribunal](#canário-de-tribunal--no-ar-desde-2026-09-12).

## Quem fala com o tribunal, e como

O transporte muda o que pode dar errado — e **nenhum deles é garantia de correção**.

| Família | Transporte | Fontes |
|---|---|---|
| `esaj` | **HTTP direto** que montamos | TJSP, TJAL, TJCE, TJAC, TJAM, TJMS (1º e 2º grau) |
| `eproc` | **HTTP direto** + captcha de imagem (2Captcha) | TRF6 |
| `pje_consulta_api` | **API JSON** do tribunal + captcha por processo | 44 TRTs (22 regiões × 2 graus) |
| `pje` legado | **NAVEGADOR** dirigido por nós no contêiner de RPA | TJMG, TJMA, TJPE, TRF1, TRF6 |
| `rpa_tjmg`, `rpa_mpsp` | **NAVEGADOR** + PDF lido por `pdftotext` | certidões TJMG e MPSP |
| `infosimples` | **REVENDA** — não é leitura nossa | `tjrj_eproc_processos`, `tjsp_primeiro_grau`, `tjmg_processos`, `trt_processos` |

🔴 **HTTP direto não protege de nada.** O TJSP é HTTP direto e errava 3 dos 5 desfechos até
2026-09-01. O que o transporte decide é o CONJUNTO DE FALHAS possíveis, não a existência delas:

- **HTTP direto** — falha em mudança de markup e de nome de campo, calada, com `200`.
- **Navegador (PJe legado)** — soma a isso captcha visível, timeout e sessão. Por isso o
  `PjeProvider` recusa com `CAPTCHA_VISIVEL` em vez de devolver a listagem inteira.
- **Revenda** — o risco sai do nosso parser e vira contrato do provedor. Não é conferível por este
  protocolo: quem responde pela leitura é a InfoSimples.

## Ordem de execução

| Fase | Alvo | Por quê |
|---|---|---|
| Piloto | **TJAL** (1º e 2º grau) | 1º grau com 564 e 2º grau com 364 no Itaú: as duas direções existem hoje, e é o único e-SAJ fora do TJSP que já devolveu processo em produção |
| 2 | TJCE, TJAC, TJAM, TJMS | mesmo motor, alvo já medido, herdam o kit |
| 3 | **PJe legado** — TJMG, TJMA, TJPE, TRF1, TRF6 | 🔴 zero fixtures e zero testes no repositório; 5 fontes vendendo sem nenhuma evidência de leitura |
| 4 | eproc — **TRF6** | HTTP direto + captcha de imagem; 5 fixtures existentes, cobertura por conferir. ⚠️ `tjrj_eproc_processos` NÃO entra aqui: é InfoSimples, revenda, não leitura nossa |
| 5 | Certidões por robô — TJMG (RUPE), MPSP | o PDF do tribunal vai para o cliente e se defende sozinho; o que pode mentir é o **veredito** que lemos dele. Valida-se relendo comprovantes já arquivados, sem nova chamada |
| 6 | 44 TRTs (`pje_consulta_api`) | só por número (`aceitaBuscaPorDocumento() = false`), então não correm risco de cobertura. Confronto por número contra o DataJud, automático |

Nenhuma fonte sai da vitrine enquanto a validação corre (decisão de 2026-09-10).

## Fora de escopo

- **Contagem exata como asserção** — ver "número esperado apodrece".
- **DataJud como oráculo de cobertura** — é só por número, não tem parte nem documento, e atrasa de
  2 a 4 semanas (170 dias medidos no TJSP). Serve para conferir **um** processo, nunca para provar
  que a busca por documento achou todos.
- **Segredo de justiça** — nem a fonte paga entrega. O que se valida é que o desfecho seja rotulado
  como segredo, e não como "nada consta".

## Conferência #1 — TJAL, 2026-09-10 ✅

Primeira conferência humana do protocolo, feita à mão (o kit ainda não existia). Alvo com acervo:
Itaú `60701190000104`. Alvo vazio: Bradesco `02558157000162`.

| pergunta | veredito |
|---|---|
| Cobertura — origem declara 364, 15 páginas | ✅ bate; `tem_mais_paginas` chega ao cliente |
| Fidelidade — número, ordem, classe, órgão | ✅ os 6 primeiros batem, na ordem |
| Assunto (Perdas e Danos, Repetição de indébito…) | ✅ capturado e entregue |
| Vazio do `02558157000162` | 🔴 **ERRADO — era o defeito do zero à esquerda** (ver abaixo). E o CNPJ é da **Telefônica**, não do Bradesco |
| **Polo (apelante/apelado)** | 🔴 **DEFEITO — corrigido no mesmo dia** |

🔴 **O defeito, e por que ele importa mais que os quatro acertos.** O `ProcessoParser` lia as partes
e `EsajProcessosFonteBase::linha()` — a lista branca que monta o que vai à tela — descartava. O
cliente recebia 364 processos sem saber, em nenhum, se o alvo processa ou é processado.

**Era a TERCEIRA vez que essa mesma linha perdeu dado já lido**: antes foram a última movimentação e
os apensos, ambas registradas no docblock dela. O padrão é sempre o mesmo — **lista branca contra
campo de nome dinâmico**. Medido no TJAL, nos 5 primeiros processos do mesmo alvo, três pares de
rótulos diferentes: `Recorrente`/`Requerido`, `Recorrente`/`Recorrido`, `Apelante`/`Apelado`.
**Nenhum dos seis está em `chavesPolo()`**, a lista fixa do trait, que só conhece rótulos de 1º grau.

**Correção:** `linha()` passou a montar as partes a partir de `partes_rotulos` — a lista que a
PRÓPRIA ORIGEM declara —, com `chavesPolo()` de reserva para payload que não a traz (fonte paga). O
magistrado saiu junto, e na chave certa: `relator` no 2º grau, `juiz` no 1º, porque o presenter tem
rótulo para os dois e chamar desembargador de juiz é errado para quem lê. Vale para as 10 fontes
e-SAJ, não só o TJAL. Testes: `tests/Unit/Advocacia/EsajProcessosFonteTest.php`.

⚠️ **Aberto:** a coluna `distribuicao` sai vazia no 2º grau. Não é dado perdido — 2ª instância não
tem distribuição, tem "Recebido em: 09/09/2026", que o parser não captura como campo. Decidir entre
mapear o "Recebido em" ou não exibir a coluna nesse grau.

## Placar da família e-SAJ — 10 responderam, 2 PROVADAS (2026-09-10)

Rodado pelo `consulta:conferir-tribunal`, em série, contra alvo com acervo em cada tribunal
(Itaú `60701190000104` ou Bradesco `02558157000162`). R$ 0,00 — portais públicos.

| fonte | origem declara | entregues | avisa que há mais? |
|---|---|---|---|
| `tjsp_esaj_primeiro_grau` | 1.000 | 25 | sim |
| `tjsp_esaj_segundo_grau` | 474 | 25 | sim |
| `tjal_esaj_primeiro_grau` | 564 | 25 | sim |
| `tjal_esaj_segundo_grau` | 364 | 25 | sim |
| `tjce_esaj_primeiro_grau` | 665 | 25 | sim |
| `tjce_esaj_segundo_grau` | 431 | 25 | sim |
| `tjac_esaj_primeiro_grau` | 104 | 25 | sim |
| `tjac_esaj_segundo_grau` | 10 | **10** | **não** ✅ correto — não há mais |
| `tjam_esaj_segundo_grau` | 169 | 20 | sim |
| `tjms_esaj_segundo_grau` | 460 | 20 | sim |

🔴 **ATENÇÃO AO QUE ESTA TABELA NÃO DIZ.** Ela mostra que as 10 fontes respondem, leem o total que o
tribunal declara e são internamente coerentes. **Não** mostra que estão certas: ninguém comparou 8
delas com a tela do portal.

| | prova externa | quem provou |
|---|---|---|
| TJSP (1º grau) | censo de 99 processos, um a um | `EsajCoberturaTjspTest`, 2026-09-01 |
| TJAL 2º grau | conferência no portal | Felipe, 2026-09-10 |
| **TJSP 2º grau** | **conferência no portal — 3 alvos** | **Felipe, 2026-09-11** |
| TJCE, TJAC, TJAM, TJMS, TJAL 1º | **nenhuma** | — |

⚠️ **O primeiro rascunho deste placar dizia "10/10 conferidas, todas honestas" e estava errado.** O
raciocínio era: mesmo motor, markup byte-idêntico entre os portais, logo o que vale no TJAL vale nos
outros. **É exatamente a premissa que este documento foi escrito para atacar** — e a prova de que ela
não se sustenta é o TJSP, que fala HTTP direto com o tribunal e ainda assim errava 3 dos 5 desfechos.

🔴 **Falar HTTP direto com o tribunal não é critério de correção.** Garante que a resposta é do
tribunal; não garante que a lemos certo. Todo erro do censo do TJSP aconteceu sobre HTTP direto.

O que se pode afirmar sem conferência humana: a fonte **não está muda** e **não subdeclara o total**
(o número vem do HTML do próprio tribunal, não de conta nossa). Tudo além disso — fidelidade da
linha, cobertura real, desfechos — exige a tela.

⚠️ **Achado aberto: TJAM e TJMS paginam de 20, não de 25.** `EsajProcessosFonteBase::paginasPorChamada()`
devolve `25` fixo, e o único consumidor é `itens_por_pagina` no seletor de expansão — texto na tela,
fora do cálculo do preço (`páginas × preço_página`). Ou seja: a tela promete 25 onde chegam 20.
Impreciso, não cobra errado. Corrigir seria derivar do que a origem entregou, ou declarar por
tribunal.

⚠️ **`tjam_esaj_primeiro_grau` devolveu 1 processo** para o alvo testado — número baixo demais para
conferir cobertura. Precisa de alvo local do Amazonas antes de receber veredito.

🔴 **O kit achou um defeito NELE MESMO.** Na primeira replicação o TJSP devolveu `retry` — falha
técnica — e a saída imprimiu "SEM REGISTROS", que se lê como nada consta. Um instrumento de
conferência que confunde falha com vazio produz veredito falso sobre a fonte que audita. Corrigido:
status fora de `sucesso`/`nao_encontrado` agora encerra com "A CONSULTA NÃO COMPLETOU" e código de
saída 1. (A corrida seguinte do TJSP saiu `sucesso` com 1.000 — era transitório.)

## Conferência #2 — TJSP 2º grau, 2026-09-11 ✅ 2 defeitos

Primeira conferência guiada pelo kit. **A fonte foi escolhida por EXPOSIÇÃO, não por ordem de
fila**: contadas as entregas de produção por fonte, `tjsp_esaj_segundo_grau` é a única sem prova
externa que devolve acervo a cliente real (5 de 7 consultas), contra **zero** em todas as outras 13.
Defeito nela é defeito que o cliente vê hoje; nas demais é teórico até aparecer o primeiro cliente
daquele estado.

| | consultas em prod | devolveram processo |
|---|---|---|
| `tjsp_esaj_primeiro_grau` | 11 | 9 (já tinha censo) |
| **`tjsp_esaj_segundo_grau`** | **7** | **5 — sem prova** |
| `tjal_esaj_segundo_grau` | 9 | 1 (conferida) |
| as outras 13 | 7 a 9 cada | **0** |

Alvos: INSS `29979036000140` (489 no portal) · CPF `89795237853` (1 processo, censo completo) ·
Bradesco `02558157000162` (vazio real no 2º grau).

| pergunta | veredito |
|---|---|
| Cobertura — origem declara, avisa que há mais | 🔴 **DEFEITO** — ver "página 1 aleatória" abaixo |
| Fidelidade — número, classe, assunto, seção, órgão, relator, valor | ✅ batem um a um com a ficha |
| Fidelidade — **a parte consultada** | 🔴 **DEFEITO — corrigido** |
| Desfecho — `situacao` do processo | 🔴 **DEFEITO — corrigido** |
| O vazio do `02558157000162` | 🔴 **ERRADO — era o defeito do zero à esquerda** (ver abaixo) |

### 🔴 Defeito 1 — a parte BUSCADA sumia da própria busca (corrigido)

A relação estampa em cada linha **quem é o documento consultado e em que polo**
(`Interessado: Instituto Nacional do Seguro Social - Inss`). Líamos só a âncora — `codigo`, `foro`,
`processo` — e montávamos as partes a partir da FICHA, que trunca a lista atrás de um "Mais".

Medido: o INSS é parte nos 25 por construção (a busca foi pelo CNPJ dele) e aparecia em **14 das 25
linhas**. Em 11 o cliente não achava o próprio alvo entre as partes — exatamente a pergunta que ele
paga para responder. É o mesmo defeito do polo no TJAL, uma camada acima: lá faltava o rótulo, aqui
falta a própria parte.

⚠️ **O dado estava na nossa fixture desde 2026-09-06**: o CNPJ do INSS aparece 28 vezes nela e
`Recebido em` 25 vezes, uma por linha. Nunca foi rede nem origem — era leitura.

**Correção:** `ProcessoParser::linhaDaRelacao()` recorta o bloco `divProcesso{codigo}` e lê
`parte_consultada`, `parte_consultada_polo` e `recebido_em`; `linha()` passa a emitir. Cobre os dois
graus, que **renomeiam o mesmo elemento** (`nomeParticipante`/`nomeParte`,
`dataLocalDistribuicao`/`dataLocalDistribuicaoProcesso`).

⚠️ **Teto honesto é 23, não 25.** O portal não publica a parte em 2 dos 25 — e ali a nossa também
fica vazia. Afirmar 25 obrigaria o parser a inventar o que o tribunal não serviu, que é o pecado do
`total_movimentacoes = 0` sobre trilha não servida.

⚠️ `recebido_em` sai em **campo próprio e só no 2º grau**, como o guard-rail de 2026-09-10 previu
("se um dia o recebimento for exibido, que seja em campo próprio"). No 1º grau a `distribuicao` já
vem da ficha e é o dado certo.

### 🔴 Defeito 2 — o desfecho não chegava ao cliente (corrigido)

O portal estampa **"Remetido a Outro Tribunal"** no alto da ficha: o agravo saiu do TJSP rumo ao
STJ. O parser lia (`situacao`), `linha()` não emitia. O cliente recebia um processo com cara de vivo
no TJSP — com julgamento, embargos e quatro petições — sem saber que ele mudou de casa.

🔴 **Quarta vez que esta mesma lista branca perde dado já lido** (antes: última movimentação,
apensos, polo). O padrão não é distração: é uma lista fixa contra um payload que cresce. Toda
conferência daqui para frente deve olhar `linha()` antes de olhar o parser.

### ⚠️ E o corolário dos dois: consertar o parser não faz o dado aparecer

`situacao` já tinha rótulo no `ResultadoDetalhePresenter`; `parte_consultada` e `recebido_em` não
tinham em NENHUMA das duas superfícies. Chave sem rótulo é descartada **em silêncio** — pelo card da
tela e pelo `colunasComprovante()`, o documento que o cliente guarda. Sem esse passo os dois
consertos acima ficariam invisíveis e a conferência declararia vitória sobre nada.

🔴 **Toda conferência daqui para frente tem 3 paradas, não 1:** parser → `linha()` → rótulo nas duas
superfícies. As três já perderam dado lido, cada uma por conta própria.

⚠️ **Achado de borda:** `partes`, `relator` e `juiz` estão em `linha()` e **não** estão em
`colunasComprovante()` desta família — herança da conferência #1, fora do escopo desta. O comprovante
do e-SAJ sai sem as partes.

### 🔴 Defeito 3 — página 1 é uma AMOSTRA ALEATÓRIA (aberto, decisão pendente)

Sete puxadas independentes da mesma busca devolveram **81 processos distintos** onde deviam ser 25;
só 5 apareceram nas sete, e 49 apareceram uma única vez. O total declarado oscila junto: 497, 495,
489, 484, 482.

**Não é o parser** — três `curl` crus divergem entre si. **E não é o portal ser desordenado:** com
cookie de sessão a mesma página 1 repetida volta **25 de 25 na mesma ordem**, e a página 2 sai
**disjunta** (`Mostrando de 26 até 50`, zero sobreposição). O e-SAJ segura o resultado por
`JSESSIONID`; sem cookie, cada chamada re-executa a busca embaralhada.

🔴 **A consequência é de cobrança.** `ExpansaoPaginasService` pede as páginas 2..N em chamadas
separadas e cobra por página. Cada uma cai numa sessão nova, isto é, num sorteio novo — o cliente
paga por página para receber **amostras sobrepostas que não somam o acervo**. É a pergunta nº 1
desta spec, pior do que ela imaginava: o cabeçalho avisa honestamente que há mais páginas, e são as
páginas que não compõem.

⚠️ **O conserto NÃO é "passar um CookieJar"**, e é preciso dizer isso alto: o jar novo a cada
requisição é decisão MEDIDA, no docblock de `EsajProvider::pegar()` — sessão reusada na busca por
NÚMERO acertou 3 de 99 e devolveu o formulário em 96; cookie limpo acertou 99 de 99. O escopo certo
é **uma sessão por busca, viva pelo tempo da paginação daquela busca, morta antes da próxima** — o
que atravessa fronteira de job, já que cada página é um job. Decisão do Felipe pendente.

**Escopo medido:** é do TJSP. TJAL e TJCE repetem 25/25 na mesma ordem **sem** cookie — a
conferência #1 continua de pé. O 1º grau do TJSP também escorrega, bem menos (20/25 e 25/25, união
30 em 3 corridas).

#### Remedição de 2026-09-12 (tarde) — a rota NÃO é a causa, e o defeito é intermitente

Refeita porque a rodada da manhã tinha mudado uma variável (o TJSP "passou a sair pelo proxy") e a
pergunta "foi o portal ou foi o IP?" ficaria ambígua. ⚠️ **Essa variável nunca mudou:** o `via_proxy`
do TJSP é inerte em produção (ver [a correção](#-correção-2026-09-12-tarde-o-via_proxy-do-e-saj-é-inerte)).
Medi os dois lados assim mesmo, com `curl` cru, INSS `29979036000140`, 2º grau, página 1, braços
intercalados na mesma janela (sábado, 17h58–18h30 UTC):

| braço | rota | puxadas | IPs de saída | conjuntos distintos | total |
|---|---|---|---|---|---|
| A | direto do host | 8 | 1 | **1** | 495 em todas |
| B | residencial, sessão fixa | 8 | 1 | **1** | 495 em todas |
| C | residencial, sessão nova por puxada | 7 (+1 falha do proxy) | **7** | **1** | 495 em todas |

**23 puxadas, 25 processos na união** — o mesmo conjunto byte a byte, por 8 IPs diferentes. A rota
está descartada como causa.

E o defeito **não reproduziu** nessa janela. Só as 3 puxadas de sondagem, às 17h58, dispersaram (48
distintos, totais 493 · 494 · 488) — e eram **as mais lentas da tarde** (40,7 · 23,4 · 11,2 s, contra
10–19 s nas 23 estáveis), com os três totais **abaixo** do estável.

Controles, repetidos e de pé:

- **Mesma sessão (cookie):** página 1 três vezes → 25/25 **na mesma ordem**, e a 1ª busca levou
  **35 s** enquanto as repetições levaram **0,6 s** — o portal guarda o resultado na sessão. Página 2
  sem nenhum processo em comum com a 1.
- **1º grau:** 60+ · 60+ · 51,9 · 30,5 s por `curl`. Contra o `esaj.timeout` de 30 s.

#### Segunda remedição (2026-09-13, madrugada) — a paginação COMPÕE

A pergunta que importa ao dinheiro não é "a página 1 muda?", é "as páginas pagas somam?". Medida
direto: 3 rodadas × 3 páginas, cada página numa **conexão nova e sem cookie** — o caminho exato do
`ExpansaoPaginasService`.

| rodada | p1∩p2 | p1∩p3 | p2∩p3 | união |
|---|---|---|---|---|
| 1 | **4** | 0 | 0 | 71 |
| 2 | 0 | 0 | 0 | **75** |
| 3 | 0 | 0 | 0 | **75** |

**União das 9 puxadas: 75 de 75 possíveis.** As páginas 2 e 3 vieram idênticas nas três rodadas
(25/25); só a página 1 da rodada 1 destoou — e foi a busca FRIA, 34,2 s contra 10–14 s das outras.

🔴 **Logo, a descrição do Defeito 3 está superdimensionada.** "7 puxadas, 81 processos distintos" e
"duas execuções com 3 em comum" não reproduzem: em duas medições independentes (12/09 tarde e 13/09
madrugada, 32 puxadas ao todo) o pior efeito observado foi **4 processos de 25 numa busca fria**. O
que sobra é ruído de borda, não um sorteio — e a decisão pendente sobre "sessão por busca" deve ser
reavaliada com isso. ⚠️ A medição de 11/09 não deixou evidência salva, então não dá para auditá-la;
o que se pode dizer é que o efeito descrito não aparece mais.

#### 🔴 "Não foi possível executar esta operação" NÃO é forma quebrada — e o canário errou

Às 02:40 de 2026-09-13 o 2º grau do TJSP passou a responder `200` com o banner *"Atenção — Não foi
possível executar esta operação. Tente novamente mais tarde."* no lugar da relação. O leitor não
reconhece a página, o provider devolvia "não respondeu num formato reconhecido", e o canário leu isso
como **forma quebrada**: tirou a fonte da venda na PRIMEIRA corrida, com pendência e e-mail.

⚠️ **A causa provável do banner fomos nós:** uma hora de medições (defeito 3, paginação, rotas,
e-2-e) concentradas no mesmo portal. Medir uma origem pública tem custo para ela, e o teto é mais
baixo do que parece.

✅ **CORRIGIDO no mesmo instante:** `EsajProvider::ORIGEM_OCUPADA` é constante e o banner vira mensagem
PRÓPRIA — o cliente lê "indisponibilidade temporária da origem", não "formato não reconhecido" —, e o
canário a classifica como REDE, que insiste 3 corridas antes de derrubar. Os dois casos continuam
`retry`; o que muda é o veredito sobre de quem é o defeito. Testes:
`tests/Unit/Advocacia/EsajOrigemOcupadaTest.php` e o caso `ocupado` do canário.

🔴 **A lição é mais geral que o e-SAJ:** todo canário que classifica "página que não sei ler" como
defeito NOSSO vai, mais cedo ou mais tarde, derrubar uma fonte sadia numa janela ruim da origem. Texto
de indisponibilidade publicado pela origem tem de ser lido ANTES de virar veredito.

#### 🔴 O proxy da Oracle está MORTO — e é por isso que o e-SAJ funciona

Medido em 2026-09-13: a VM de `RPA_PROXY_*` não responde a **nada** — nem ao TJSP, nem ao TJAL, nem
a um host neutro (`api.ipify.org`), 3 de 3 em 25 s de espera.

🔴 **Logo, ligar `RPA_PROXY_ATIVO=true` derrubaria os SEIS e-SAJ de uma vez.** TJAL, TJCE, TJAC, TJAM
e TJMS declaram `via_proxy => true`, e o TJSP também desde 12/09: com o interruptor ligado,
`proxyBr()` devolveria um endereço que não conecta e toda busca viraria `retry`. Hoje eles
funcionam **porque** o interruptor está desligado. A "saída de emergência" que o comentário da config
descrevia está invertida — quem salva é o desligado.

#### O 1º grau do TJSP responde — é só LENTO

Mesma madrugada, `curl` com 90 s: **75,4 s e 52,3 s**, declarando 1.000 (uma corrida estourou os 90 s).
E na medição por rota, direto: **30,1 · 29,9 · 31,5 s, 3 de 3**. Ou seja, a fonte falhava por um
**décimo de segundo** contra o `ESAJ_TIMEOUT` de 30 s — não por bloqueio de IP.

| rota | 1º grau, 3 corridas |
|---|---|
| direto | **30,1 · 29,9 · 31,5 s** — 3 de 3 |
| proxy Oracle (`via_proxy`) | 120 · 120 · 120 s — **0 de 3** (a VM está morta) |
| residencial | 39,5 · erro SSL · 37,3 s — 2 de 3, mais lento |

✅ **CORRIGIDO em 2026-09-13:** teto de tempo **por portal**. `esaj.portais.tjsp.timeout = 60`
(`ESAJ_TJSP_TIMEOUT`), lido por `EsajProvider::timeoutDoPortal()`; os outros cinco seguem nos 30 s
globais, porque respondem em 1–15 s e dar a eles esta paciência só atrasaria o desfecho de quem
trava. Na corrida seguinte o 1º grau devolveu acervo em **44,2 s** e o canário o **reabriu sozinho**
às 02:34. A cauda ruim (52 · 75 · 90+ s) continua estourando e é coberta pelo auto-retry in-job.
Testes: `tests/Unit/Advocacia/EsajTimeoutPorPortalTest.php`.

⚠️ O "não subir o timeout" de 12/09 não estava errado no método — a medição dele foi numa janela em
que a origem respondia em ~21 s. O que mudou é a origem, e por isso o teto virou config por portal,
que o canário vigia.

⚠️ **Hipótese nova, não provada:** a dispersão é **resposta PARCIAL sob carga** — busca que não
termina a tempo em todas as partes do índice e devolve menos processos *e* um total menor — e não
sorteio. Encaixa na execução de 407 de 2026-09-11 (327 de 407 eram de uma classe só, a cara de uma
parte do índice faltando) e no total do 2º grau nunca passar de ~500. Se se confirmar, muda o
conserto: **total menor é resposta incompleta**, e o produto pode parar de tratá-la como acervo, em
vez de (ou além de) manter sessão por busca. Para provar é preciso medir em **dia útil**, que é quando
todas as dispersões registradas aconteceram; o canário registra o total declarado a cada corrida.

### Divergências de doc corrigidas na Fase 1

- São **12** fontes e-SAJ, não 10: o placar não listava `tjms_esaj_primeiro_grau` nem
  `tjam_esaj_primeiro_grau`.
- `--salvar` grava **JSON** (a resposta crua), não "o HTML cru", e em `assets-privados/`, que **não
  é bind-mount** — a evidência morre no próximo `--force-recreate`. O HTML das conferências vive nas
  fixtures.
- `tjal_esaj_primeiro_grau` também está em **zero** em produção (9 consultas). O acervo que o doc
  credita ao TJAL é só do 2º grau.
- `preco_pagina_adicional` é `1.00` no config, não os R$ 0,50 citados no `CLAUDE.md`.
- ⚠️ **`total = 1000` no 1º grau do TJSP é teto, não contagem** — cravado nas 3 corridas para um
  banco nacional. Se confirmado, `total_paginas` também é teto e a conferência de cobertura acima
  dele não significa nada. A conferir.


## PJe legado — primeira medição, 2026-09-11 🔴

Kit rodado com alvos que certamente têm acervo: INSS `29979036000140` no TRF1 e Itaú `60701190000104`
no TJMG. Nenhuma conferência humana ainda — isto é medição, não prova.

| pergunta | veredito |
|---|---|
| Responde e acha processo? | ✅ sim, nos dois |
| Estável entre corridas? | ✅ TRF1 duas vezes, 25/25 na mesma ordem |
| Cobertura | 🔴 **"30" em todo alvo** — é o que a tela exibe, não o acervo. Mensagem **corrigida** |
| Ordem | 🔴 os 30 são os mais antigos (1968–1990 no TRF1): processo recente nunca aparece |
| Partes | 🔴 TRF1 afirma "0 no polo ativo, 0 no passivo" nas 25 linhas; nos demais, só contagem |

**O 30 estava escrito como fato em 5 docblocks.** Cada fonte PJe tinha smoke próprio, e todos
registraram 30: Telefônica no TJMG, TRF1 e TRF6, Bradesco no TJMA, Banco do Brasil e Telefônica no
TJPE. Rodar a sonda cinco vezes não conferiu nada — ninguém estranhou que gigantes diferentes em
tribunais diferentes dessem o mesmo número redondo.

**Corrigido no mesmo dia:** a mensagem dizia "30 processo(s) localizado(s) na origem" e o chip, "30
processos". `PjeProcessosFonteBase::LIMITE_DA_TELA` passa a declarar `relacao_limitada`; a mensagem diz
que o número é o que a tela mostra e que a parte pode ter outros processos, e o chip sai `30+
processos`. Deliberadamente **não** se ligou `tem_mais_paginas`: a tela de busca responderia "o
tribunal indicou mais páginas; continuar é consulta cobrada" — e nem o tribunal indicou nada nem existe
continuação para o PJe.

Nenhum resultado já persistido precisa de reparo: em produção, a única relação PJe com processo é a
do TJMA (3 processos, abaixo do limite).

## 🔴 TJSP — o teto de ~500 por busca (2026-09-11)

A pergunta "as páginas pagas somam o acervo?" foi medida ponta a ponta, R$ 0,00, sem banco e sem
cobrança: o mesmo caminho do `ExpandirPaginasJob` (uma busca nova por página) contra a relação
paginada dentro de UMA sessão.

| | resultado |
|---|---|
| Numa sessão, 20 páginas | 496 processos, páginas disjuntas, soma exata do total declarado |
| Pelo caminho da expansão paga | 445 processos — **100 dos 496 nunca vieram**, 49 outros vieram no lugar, 2 páginas falharam |

E a medição seguinte derrubou a hipótese de que "sessão por busca" resolve: **duas execuções
independentes, 5 segundos de intervalo, declararam 407 e 496 e tiveram 3 processos em comum** —
união de 900. Cada execução devolve um SUBCONJUNTO diferente:

- Todo total de 2º grau medido ficou entre **407 e 499**, nunca acima; o 1º grau dá **1000** cravado.
- O perfil muda com a execução: a de 407 era quase toda recurso originário (327 de 407); a de 496,
  quase toda apelação vinda das comarcas (83 originários).
- **Não é o servidor:** 8 sessões novas em 4 nós (`cposg1/2/4/5`) devolveram as mesmas 496 e a mesma
  página 1; dentro do mesmo nó, repetir dá 25/25.
- **Não é o INSS:** o Município de São Paulo declarou 417 numa sessão e 482 na seguinte.
- A tela que o Felipe abriu (489) tinha 9 processos da execução A, **nenhum** da B e 16 fora das duas.

🔴 **Consequência.** Para parte grande, o "N processos encontrados" do TJSP é **o que a busca
devolveu**, não o acervo — o mesmo defeito do PJe, com número maior. A expansão paga vende páginas
de um subconjunto que muda a cada chamada. Ninguém pagou por isso ainda: **zero lotes de expansão em
produção**, nenhuma transação.

⚠️ O caminho por NÚMERO não tem esse defeito, e alvo pequeno também não (o CPF de 1 processo da
conferência #2 bate exato). O limite aparece quando o acervo passa da casa das centenas.

## PJe — FORA DE VENDA desde 2026-09-11

Decisão do Felipe: *"prefiro não vender do que vender algo incompleto"*. As 5 fontes entraram em
`advocacia.fontes_em_manutencao`, com o motivo no card.

🔴 **A trava precisou de duas peças, não uma.** `fontes_em_manutencao` barrava só a consulta avulsa:
monitoramento e vigilância decidem pelo `TribunalRouter`, que olhava apenas `pronta()` — e o PJe
continua `pronta` de propósito, para o kit de conferência seguir rodando. O roteador ganhou
`vendavel()`, que faz a MESMA pergunta do catálogo (`CatalogoFontesAvulsas::emManutencao`).

- TJMG, TJMA, TJPE e TRF1 só tinham o PJe: saem inteiros da vitrine, do monitoramento e da vigilância.
- ⚠️ **TRF6 passa ao `trf6_eproc_processos`**, que já estava à venda e **não** entrou nesta decisão —
  e nunca rodou em produção. Travado em teste para a troca não passar despercebida.
- A recusa diz a verdade: "fora de venda enquanto validamos a cobertura", não "indisponível na origem".
- Varredura de processo JÁ monitorado continua funcionando (a 2ª passada do `fonteDoDestino`).

**Pegada medida antes de decidir:** 23 processos gravados com fonte PJe, todos do admin e **nenhum
monitorado**; 1 vigilância ativa no TJMG, de admin; 6 consultas de um único cliente não-admin (piloto
Brasil Salomão), nenhuma com relação no limite. Ninguém perde serviço pago.
Testes: `tests/Unit/Advocacia/PjeForaDeVendaTest.php`.

## 🔴 O defeito que invalidou os dois "vazios" — documento começado em ZERO (2026-09-11)

O 2º grau de **TJSP, TJAL e TJMS** não localiza parte quando o documento começa com zero. Devolve
"Não existem informações disponíveis" em ~0,1 s — o mesmo texto de um acervo vazio de verdade.

**Medido em 9 CNPJs iniciados em zero**, de portes muito diferentes: Banco do Brasil, Telefônica,
TIM, Ambev, B3, PagSeguro, Gol, Azul e Banco Pan. Todos vazios, em QUALQUER grafia — só dígitos, com
máscara, sem os zeros, só a raiz, com espaço, com 15 dígitos. **Nove controles sem zero à esquerda
respondem**: Localiza 303, Magalu 220, Via 334, Claro 420, Sabesp 423, Enel 452, Itaú 460, Santander
463, INSS 495. A busca pelo **nome** das mesmas partes devolve centenas de processos, e o **1º grau**
acha o mesmo documento normalmente (Banco do Brasil: 1.000).

| 2º grau | BB por documento | BB por nome | controle Itaú |
|---|---|---|---|
| TJSP · TJAL · TJMS | **nada** (0,1 s) | muitos processos | 452 · 367 · 464 ✅ |
| TJCE · TJAC · TJAM | 485 · 154 · 263 ✅ | 458 · — · 269 | ✅ |

🔴 **É o pior desfecho possível, e atinge 34% dos participantes e 31% dos clientes do nosso
cadastro** — um "nada consta" falso, sem erro, sem log, idêntico a uma resposta honesta. Foi ele que
respondeu "vazio" nas conferências #1 e #2: as duas usaram o `02558157000162`, que começa com zero e
é da **Telefônica** (o rótulo "Bradesco" estava errado na spec inteira).

**Corrigido em 2026-09-11 sem cravar a lista de tribunais:** quando o documento começa com zero e a
relação volta vazia, o provider consulta um **alvo de controle** (o CNPJ do Banco do Brasil, que
litiga em todo tribunal). Se o controle também vier vazio, o portal está cego e a fonte devolve
**INDETERMINADO** — nunca "nada consta". TJCE/TJAC/TJAM seguem afirmando o vazio quando ele é
verdadeiro, e os três quebrados voltam sozinhos quando a origem consertar. Resposta do controle fica
6 h em cache, e o 1º grau não paga esse pedágio.
Testes: `tests/Unit/Advocacia/EsajDocumentoComZeroTest.php`.

⚠️ **Aberto:** vigilância de parte e monitoramento continuam vendendo 2º grau de TJSP/TJAL/TJMS para
documentos começados em zero — que nunca vão achar nada. Mesma pergunta do PJe.


## Auditoria de cobertura — o inventário inteiro, 2026-09-12

As conferências #1 e #2 olharam duas fontes de perto. Esta auditoria faz a pergunta inversa e
barata: **das fontes de tribunal que o registry carrega, quais já entregaram alguma coisa a
alguém?** Nada aqui substitui a conferência humana — mas define em que ordem ela vale a pena, e
qual fonte não deveria estar à venda enquanto ela não acontecer.

Método: inventário pelo `FonteRegistry` (a autoridade de execução), cruzado com
`consulta_resultados._fontes_meta` (o que a produção registrou por fonte) e com uma varredura ao
vivo do kit `consulta:conferir-tribunal` nos portais públicos. **R$ 0,00** — nenhuma chamada paga.

### São 104 fontes de tribunal, e o placar de produção é este

| família | fontes | na vitrine | em manutenção | consultas | sucessos |
|---|---|---|---|---|---|
| `esaj` (HTTP nosso) | 15 | 11 | 0 | 97 | **15** |
| `pje_api_trt` (44 TRTs) | 44 | 0 | 0 | 0 | 0 |
| `pje_legado` (navegador) | 5 | 5 | **5** | 36 | 1 |
| `eproc` | 2 | 2 | 0 | 8 | **0** |
| `revenda_proc` (InfoSimples) | 9 | 7 | 6 | 0 | 0 |
| `cert_tribunal` (certidões) | 18 | 17 | 3 | 66 | 66 |
| `cert_revenda` | 5 | 5 | 0 | 0 | 0 |
| `cert_direta` (SAJ nosso) | 6 | 0 | 0 | 0 | 0 |
| **total** | **104** | **47** | **14** | **207** | **82** |

🔴 **A divisão que importa não é por família, é por PRODUTO:**

| | fontes | consultas | sucessos |
|---|---|---|---|
| **Certidão** (documento com fé pública) | 29 | 66 | **66** |
| **Pesquisa processual** (relação por parte) | 75 | 141 | **16** |

A certidão funciona: 66 de 66. A pesquisa processual, em toda a sua vida, entregou **16 relações
com acervo** — 15 do e-SAJ e 1 do PJe do TJMA. As outras 125 consultas voltaram vazias, e até
2026-09-11 ninguém sabia quantas dessas eram vazio de verdade.

⚠️ **Isto não mede defeito — mede EXPOSIÇÃO.** A base de clientes é paulista, então zero consulta
no Amazonas é geografia, não bug. O que a tabela prova é onde a conferência humana compra
informação e onde ela não compra nada.

### A varredura ao vivo — 12 fontes e-SAJ, R$ 0,00

Kit rodado contra o Itaú `60701190000104` (alvo com acervo largo e **sem** zero à esquerda, que
por isso não paga o pedágio do defeito de 2026-09-11) e repetido no INSS `29979036000140`.

| fonte | declara | entregues | páginas | avisa que há mais? |
|---|---|---|---|---|
| `tjsp_esaj_primeiro_grau` | **1.000** ⚠️ | 25 | — | sim — só pelo proxy (ver abaixo) |
| `tjsp_esaj_segundo_grau` | 441 | 25 | 1 de 18 | sim |
| `tjal_esaj_primeiro_grau` | **2.000** ⚠️ | 25 | 1 de 80 | sim |
| `tjal_esaj_segundo_grau` | 365 | 25 | 1 de 15 | sim |
| `tjce_esaj_primeiro_grau` | **3.000** ⚠️ | 25 | 1 de 120 | sim |
| `tjce_esaj_segundo_grau` | 469 | 25 | 1 de 19 | sim |
| `tjac_esaj_primeiro_grau` | 74 | 25 | 1 de 3 | sim |
| `tjac_esaj_segundo_grau` | 21 | **21** | 1 de 1 | **não** ✅ correto |
| `tjam_esaj_primeiro_grau` | 1 | 1 | 1 de 1 | **não** ✅ correto |
| `tjam_esaj_segundo_grau` | 169 | 20 | 1 de 7 | sim |
| `tjms_esaj_primeiro_grau` | **500** ⚠️ | 25 | 1 de 20 | sim |
| `tjms_esaj_segundo_grau` | 475 | 20 | 1 de 19 | sim |

**As 12 respondem e nenhuma está muda.** Só isso — a fidelidade da linha continua conferida apenas
em TJSP 1º/2º e TJAL 2º.

### 🔴 O TOTAL do 1º grau é TETO, não contagem — provado com dois alvos

O `1000` do TJSP já era suspeito ("cravado nas 3 corridas para um banco nacional"). Agora está
fechado: **dois litigantes sem nenhuma relação entre si devolvem o MESMO número redondo.**

| 1º grau | Itaú `60701190000104` | INSS `29979036000140` |
|---|---|---|
| TJAL | **2.000** | **2.000** |
| TJCE | **3.000** | **3.000** |
| TJMS | **500** | **500** |
| TJSP | 1.000 | 1.000 |

⚠️ **E o TJAC também tem teto, de 500** (medido na tarde de 2026-09-12, 4 alvos no 1º grau: INSS
**500**, Bradesco **500**, Santander 227, Itaú 74). O Itaú é contagem; os dois gigantes batem no
corte. `teto_relacao` do `tjac` segue sem a chave — a expansão paga ainda é oferecida acima de 500
ali. E o INSS **não tem processo** no 1º grau do TJAM (`nao_encontrado`): "repetido no INSS" acima
não vale para as 12.

Quatro tribunais, quatro tetos por tribunal. **Consequência de cobrança**, e é a mesma da pergunta
nº 1 desta spec: `EsajProcessosFonteBase` implementa `FontePaginada`, então a tela oferece as
páginas 2..N a **R$ 1,00 cada** — 79 páginas no TJAL, **119 no TJCE**. São páginas de um conjunto
que a origem já truncou, e que no TJSP ainda se reembaralha a cada chamada. Ninguém pagou: **zero
lote de expansão em produção** (nenhuma tabela de expansão, 256 lotes sem transação). A oferta,
porém, está de pé.

⚠️ Acima do teto, `total_paginas` é ficção — e o `total_registros` que vai ao cliente também.

### 🔴 O TJSP está BLOQUEADO no nosso egresso DIRETO — e nada no sistema sabe

Achado da varredura, não procurado. O `search.do` do TJSP **não responde** do host de produção,
nos dois cadernos, enquanto o `open.do` do mesmo domínio responde `200` em 40 ms:

| do host de produção, 3 corridas | `cpopg/open.do` | `cpopg/search.do` |
|---|---|---|
| direto | `200` em 0,04 s — 3 de 3 | **`000`, timeout — 3 de 3** |
| **pelo proxy BR** | — | **`sucesso`: 1º grau 1.000 · 2º grau 483** |

Não é a origem fora do ar e não é o parser: pelo proxy a MESMA busca, no MESMO minuto, devolve
relação cheia. O portal serve o formulário e cala na consulta — bloqueio seletivo do nosso IP.

🔴 **O TJSP é o ÚNICO e-SAJ sem proxy.** `consultas.providers.esaj.portais`: TJAL, TJCE, TJAC,
TJAM e TJMS têm `via_proxy => true`; o `tjsp` não tem a chave. E o TJSP é justamente quem carrega a
produção inteira — **14 dos 15 sucessos** do e-SAJ e as únicas entregas a cliente real.

⚠️ **Por que ninguém viu:** a última consulta de produção no TJSP é de **2026-09-10**. Desde então
o bloqueio apareceu e não houve cliente para tropeçar nele. É exatamente a lacuna que a seção
"Vivacidade" prevê e que o canário de tribunal — ainda não construído — fecharia.

✅ O desfecho é honesto: a fonte devolve `retry` ("não respondeu num formato reconhecido"), nunca
"nada consta". O cliente vê consulta que não completou, não um falso negativo.

**CORRIGIDO no mesmo dia:** `consultas.providers.esaj.portais.tjsp` ganhou `via_proxy => true` —
era o único dos 6 sem a chave —, com `config:cache` nos 5 contêineres e `queue:restart`.

⚠️ **E o conserto foi MEDIDO, não declarado.** O proxy residencial tem variância de saída: a
primeira aferição deu 1 de 4 no 1º grau, e as três falhas queimaram exatamente os 30 s de
`esaj.timeout`. Isso parecia culpa do timeout — **e não era.** Um A/B intercalado na mesma janela
(30 s e 90 s alternados, 3 corridas cada) deu **6 de 6 em ~21 s**, com os dois valores. O que
falhava eram saídas ruins do proxy, não o limite de tempo: subir o timeout teria sido conserto de
sintoma sobre diagnóstico errado.

| TJSP, medido em 2026-09-12 | 1º grau | 2º grau |
|---|---|---|
| direto | **0 de 3** (timeout; `open.do` sempre `200`) | **0 de 1** |
| pelo proxy | **8 de 11** | **4 de 4** (475 · 475 · 467 · 475) |

A variância que sobra é absorvida pelo auto-retry in-job (`consultas.retry.auto`:
`max_tentativas = 2`, cooldown 15 s) — 3 tentativas a ~80% cada fecham em ~99%. Por isso a decisão
foi só o proxy, e nada de timeout.

#### 🔴 Correção (2026-09-12, tarde): o `via_proxy` do e-SAJ é INERTE

**O "CORRIGIDO no mesmo dia" acima não mudou rota nenhuma.** `EsajProvider::proxyBr()` lê
`rpa.proxy.*` — a VM da Oracle, não o residencial — e devolve `null` quando `rpa.proxy.ativo` é
falso. Em produção `RPA_PROXY_ATIVO=false`, conferido no `bootstrap/cache/config.php` dos contêineres.
Resultado: **os 6 e-SAJ saem DIRETO**, com ou sem `via_proxy => true`. As linhas "pelo proxy" da
tabela acima só valem para quem ligou o proxy em memória na hora de medir.

E o bloqueio não estava de pé à tarde: direto do host, o `search.do` do 2º grau respondeu `200` em
**26 de 26** puxadas. O que existe é TEMPO — no 1º grau, 30,5 a 60+ s por `curl`, e pelo produto
**2 de 5** tentativas passaram (28,4 e 28,9 s) contra os 30 s do `esaj.timeout`. O "0 de 3 direto"
da manhã é compatível com essa lentidão; não prova bloqueio de IP. Nada foi alterado na config nem no
`.env` — ligar o proxy ou mexer no timeout é decisão aberta.

### O veredito — o que fica, o que é gate, o que sai

Critério: uma fonte é **inútil** quando, *do jeito que o produto a vende*, ela não consegue dar
resposta confiável — e não há caminho nosso para consertar. "Nunca rodou em produção" NÃO é
inutilidade: a base é paulista, e prova por protocolo (pedido real + PDF conferido) vale mais que
volume.

**MANTER — 73 fontes**

- **12 e-SAJ:** as 12 responderam hoje. Fidelidade conferida em 3; as outras 9 seguem com o crédito
  do motor comum, que é exatamente o que esta spec ataca — fila de conferência, não venda suspensa.
- **29 certidões:** 66 de 66 em produção. As do TJSP, TJMS, TJMG e MPSP têm pedido REAL protocolado
  e PDF conferido — o critério mais forte do catálogo.
- **44 TRTs (`pje_consulta_api`):** fora da vitrine **de propósito** e corretamente. Só buscam por
  NÚMERO (`aceitaBuscaPorDocumento() === false`, medido: sem login a origem devolve `400 SJT-004`),
  então servem monitoramento de processo já conhecido, não prospecção. `VigilanciaPartes` já não as
  escolhe. Zero consulta é consequência do desenho, não defeito.

**JÁ DESCARTADAS — a trava está de pé (conferido hoje)**

- 5 PJe legado em `fontes_em_manutencao` desde 2026-09-11, os 5 com motivo no card. ✅
- 6 de revenda processual em manutenção (`cade`, `cnj_seeu`, `tjrj`, `trf2`, `trf5`, `tse`). ✅

**SAIR DA VENDA — 1 fonte**

- 🔴 **`tjrj_eproc_processos`** — na vitrine a **R$ 1,00**, `selecionavel`, e **8 consultas de
  produção com 0 sucesso**. O próprio docblock dela diz *"NASCE GATED … falta decidir o preço de
  venda e o que a tela promete sobre o teto de 1000"*: foi liberada sem que nenhuma das duas
  perguntas fosse respondida. Some disso que a relação **não traz movimentação nenhuma** (`assunto`
  e `ultimo_evento` vazios nos 1000, `lista_partes` vazia, drill `null`) e que a origem não devolve
  `total`, `paginas` nem `pagina_atual` — logo não há como ser honesto sobre cobertura, nem
  `tem_mais_paginas` para ligar. É o irmão do `tjrj_processos`, que está gated por só saber dizer
  "nada consta".

**GATEAR POR PAR (fonte, alvo) — não por fonte**

- 🔴 **2º grau de TJSP/TJAL/TJMS × documento começado em ZERO.** O guard de 2026-09-11 acertou o
  veredito (INDETERMINADO, nunca "nada consta"), mas **a venda continua**: a fonte é cobrada a
  R$ 1,00, roda, volta `sucesso` do provider — e `valorEstornavel()` só é chamado nos ramos de
  *pular* a fonte, então **não há estorno**. O cliente paga por uma busca que a origem não sabe
  fazer para 34% dos participantes do cadastro. É a mesma pergunta que tirou o PJe de venda, com a
  diferença de que aqui ela tem endereço: a matriz de aplicabilidade por par (fonte, alvo).
  ⚠️ Nenhum cliente pagante foi atingido ainda — o único alvo com zero à esquerda que passou pelo
  2º grau foi o lote **584**, do próprio admin, em 2026-09-05.

**NÃO OFERECER ACIMA DO TETO**

- A expansão paga de página nas 4 fontes de 1º grau com teto (TJSP 1.000 · TJAL 2.000 · TJCE 3.000 ·
  TJMS 500): vender a página N de um conjunto truncado é vender o que a origem não tem.

**INACABADAS — 1 smoke pago cada decide (não são "inúteis", são não-medidas)**

`trf2_processos`, `trf5_processos`, `tse_processos`, `tjrj_processos`, `certidao_trf3`,
`certidao_tjrj`, `certidao_tjsp_criminal_2grau` — construídas a partir da doc pública, shape nunca
confirmado, gate de lançamento fechado. `cade_processos` e `cnj_seeu_processos` esperam decisão de
produto (paginação e LGPD de execução penal), não medição.
✅ **`trf6_eproc_processos` — MEDIDA em 2026-09-12, e ela ENTREGA.** Era a última fonte de
tribunal sem nenhuma evidência, e a que herdou o TRF6 quando o PJe saiu de venda. Alvo: INSS
`29979036000140`.

| `trf6_eproc_processos` | resultado |
|---|---|
| pelo proxy (o caminho que a config declara) | **2 de 2 `sucesso`**, 43–45 s |
| direto | 1 de 2 (`retry`: "o eproc não respondeu") |
| hosts `eproc1g`/`eproc2g.trf6.jus.br`, direto | `200` em 0,18 s — origem de pé |

Logo **não é fonte morta**: responde e completa. A instabilidade que sobra é a mesma do TJSP —
saída do proxy residencial contra um `eproc.timeout` de 40 s, com a chamada inteira levando 43–45 s.
⚠️ O kit falhou onde a chamada direta ao provider passou, nas mesmas condições: a margem entre o
tempo da chamada e o timeout é estreita demais para chamar isso de aferição estável. **O que está
provado é que ela entrega; a cobertura (quantos processos, total declarado, paginação) segue por
medir.** Custo: ~R$ 0,09 em captcha, 6 tentativas. Saída em
`storage/app/arquivo-assets-20261015/historico-referencia/smokes/2026-09-12-trf6-eproc/`.

### Mais dois achados que a auditoria não procurava

🔴 **`tjms_esaj_primeiro_grau` estava construída, ligada e INVISÍVEL.** Era a única das 12 e-SAJ
fora de `$fontesPesquisaProcessual` — com o próprio 2º grau já dentro. Já estava `pronta()`, já
tinha escada de preço, e respondeu 500 processos nos dois alvos da varredura: ninguém conseguia
comprar. **Corrigido:** entrou na vitrine. Quem a denunciou foi o `BuscaCatalogoTest` ("toda fonte
pronta dentro de alguma categoria"), que é exatamente o que aquele teste existe para pegar — e que
estava vermelho desde antes desta sessão.

🔴 **54 fontes vivem à venda SÓ pela env, fora do ledger de publicação.** `advocacia.fontes_publicas_liberadas`
soma o default do config (120 chaves) com `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` do `.env`; em
produção o total é **174**. As 54 da env não passam pelo `FontesSpPublicacaoTest`, que assere o
DEFAULT — então publicar por lá não exige registrar evidência nenhuma. São 8 fontes de tribunal
assim: `tjsp_primeiro_grau`, `tjsp_segundo_grau`, `tjrj_eproc_processos`, `trt_processos`,
`tjmg_processos`, `siam_processos`, `certidao_trf6_civel` e `certidao_trf6_criminal`.

⚠️ É por essa porta que o `tjrj_eproc_processos` entrou à venda com o docblock dele pedindo gate.
Fechar o buraco é fazer o ledger asserir a lista EFETIVA, não o default — task aberta, porque mudar
o teste hoje abriria 54 linhas de evidência a escrever.

### O que foi aplicado em 2026-09-12

| ação | onde | teste |
|---|---|---|
| TJSP `via_proxy` (0 de 3 direto → 12 de 15 pelo proxy) | `consultas.providers.esaj.portais.tjsp` | medido, ver acima |
| `tjrj_eproc_processos` fora de venda, card com motivo | `advocacia.fontes_em_manutencao` | `TjrjEprocForaDeVendaTest` |
| 2º grau cego × documento com zero sai da VENDA (pula e estorna) | `EsajProcessosFonteBase::aplicavelPara()` | `EsajZeroNaoVendeSegundoGrauTest` |
| expansão paga não é oferecida acima do teto | `FonteTetoDeRelacao` + `ExpansaoPaginasService` | `ExpansaoNaoVendeAcimaDoTetoTest` |
| `tjms_esaj_primeiro_grau` entra na vitrine | `$fontesPesquisaProcessual` | `BuscaCatalogoTest` |
| mensagem e chip não afirmam contagem acima do teto | `EsajProcessosFonteBase` + `relacao_limitada` | `EsajMensagemTetoTest` |

⚠️ **O que NÃO se mexeu, e por quê:** o timeout do e-SAJ (o A/B provou que não era ele), a lista de
tribunais cegos (quem responde é o portal, pelo alvo de controle) e os 44 TRTs (fora da vitrine de
propósito — só buscam por número).

### O acabamento que o cliente vê (2026-09-12)

Desligar a expansão acima do teto abriu uma ponta de LEITURA: o cliente via *"2.000 processo(s)
localizado(s) na origem"*, recebia 25 e **deixava de ter o botão** de pedir o resto. Sem frase, isso
se lê como defeito nosso — e o número, além disso, afirmava uma contagem que é limite.

Mesmo tratamento do PJe em 2026-09-11, com uma parada a mais:

| | antes | agora |
|---|---|---|
| mensagem | "2.000 processo(s) localizado(s) na origem" | "Este tribunal limita a busca a 2.000 processos por consulta… o número não é o total do acervo… **Por isso não há páginas adicionais para pedir — quem corta é o tribunal, não a consulta**" |
| chip da fita | "2000 processos" | **"2000+ processos"** |

🔴 **A terceira parada da spec foi respeitada:** parser → `linha()` → **rótulo nas duas
superfícies**. O chip do `ResultadoDetalhePresenter` já lia `relacao_limitada` (escrito para o PJe) e
por isso serviu as e-SAJ sem uma linha nova — mas o docblock dele dizia "hoje só o PJe", divergência
corrigida no mesmo commit. Consertar só a mensagem deixaria a contagem exata de pé justamente na
superfície mais visível do card.

⚠️ Abaixo do teto **nada muda**: a contagem continua sendo afirmada, porque ali ela é verdade. E
acervo sem teto medido nunca é chamado de limitado — o 2º grau do TJSP oscila (441 · 475 · 483 ·
493 no mesmo alvo) e não tem `teto_relacao` declarado.

## Canário de tribunal — no ar desde 2026-09-12

`consulta:canario-tribunal` faz, de graça, a busca que o cliente faria nas **12 fontes e-SAJ** e tira
da venda o tribunal que parou de devolver acervo. Existe porque o TJSP ficou dois dias sem entregar e
nada no sistema soube. Decisões do Felipe em 2026-09-12:

| | decisão | por quê |
|---|---|---|
| Escopo | só as 12 e-SAJ (`provider() === 'esaj'`) | R$ 0 por corrida. O `trf6_eproc_processos` herda a mesma classe base e ficou FORA: cada busca paga captcha |
| Cadência | TJSP de hora em hora; os outros 11 a cada 6 h | o TJSP carrega 14 dos 15 sucessos de produção; portal público gratuito não aguenta rajada |
| Reprovação | forma quebrada e vazio-em-todos: fora na **1ª**; rede: fora na **3ª seguida** | a lição da CNDT — nó ruim de rede tirava a fonte do catálogo com o portal intacto |

**Como decide.** Roda a fonte de verdade (mesmo provider, parser e timeout do cliente) contra até 3
alvos com acervo medido, na ordem, e **para no primeiro que devolver acervo** — o dia normal custa uma
busca por fonte. O eixo forma × rede já existia no provider: `retry` com `2xx` é página que não
soubemos ler; `retry` com `0` é nada lido (timeout, conexão, `403`/`503`).

| código | reação |
|---|---|
| `FORMA_INESPERADA` | `FonteSaudeService::marcarFormaQuebrada`, pendência no kanban e e-mail + Telegram |
| `RELACAO_VAZIA_EM_TODOS` | idem |
| `ORIGEM_SEM_RESPOSTA` | conta; na 3ª corrida seguida, idem. Corrida verde zera a conta |

Corrida verde reabre só o que o canário derrubou (`reabrirSeDerrubadaPeloCanario`).

🔴 **O canário NÃO vota no breaker.** Fala com o `EsajProvider` direto, sem o `ProviderObservado`. O
`fora` do breaker pede 3 alvos distintos em 10 min, e o canário tenta 3 alvos em ~90 s por
construção: votando, derrubaria na 1ª corrida de rede ruim e a regra das 3 seguidas seria código
morto no TJSP. Achado relendo o código depois do e-2-e, com teste.

🔴 **Detalha UMA ficha por corrida**, não 25 (`max_fichas` e `max_paginas_movimentacao` = 1, só no
processo do comando).

⚠️ **Custo real:** R$ 0, exceto o 1º grau do TJMS (~R$ 0,01 de reCAPTCHA por busca). Esse centavo
**não chega a `provedor_custos`** — nem do canário, nem de consulta de cliente: o `EsajProvider`
responde `billable: false` com `price` preenchido, e o registro só grava o faturado. Lacuna anterior
ao canário, achada no e-2-e.

**Alvos medidos em 2026-09-12**, pelo caminho do produto, 4 candidatos × 12 fontes (Itaú, INSS,
Santander, Bradesco). Tabela e ressalvas no docblock de `consultas.canario_tribunal.alvos`. A mais
frágil é o **TJAM 1º grau** (Bradesco 8, Itaú 1, Santander 1; INSS zero).

**E-2-e em produção (2026-09-12):** 12 de 12 devolveram acervo no primeiro alvo, 77 s, R$ 0,01. O
TJSP 1º grau passou a 28,9 s — 1,1 s abaixo do timeout. ⚠️ É o candidato a sair da venda por rede:
na medição da tarde, 3 de 4 alvos estouraram os 30 s.

Testes: `tests/Feature/Advocacia/CanarioTribunalTest.php` (21).

🔴 **Fonte já em manutenção comercial: o canário MEDE, mas não derruba nem avisa** (2026-09-13).
`advocacia.fontes_em_manutencao` é o quarto jeito de "não vender" e o único que o
`FonteRegistry::indisponivel()` não enxerga — ele lê `fontes_pausadas` + breaker. Sem essa parada o
canário seguia "tirando da venda" o que já não vende e abrindo pendência a cada queda: o TJSP 1º
grau teria aberto **15 em 24 h** (foi assim que nasceram a #24 e a #26). Continua medindo de
propósito — a série `veredito`/`segundos` do `Log::info` é o único instrumento que dirá quando a
origem estabilizou e a fonte pode voltar.

## TJSP 1º grau — VOLTOU à venda em 2026-09-14, com a causa medida e consertada

**Ficou fora de venda em 13/09** (decisão do Felipe): entrava e saía várias vezes por dia, 24 h de
canário dando **10 corridas PASSOU × 15 ORIGEM_SEM_RESPOSTA**. **Voltou em 14/09**, depois que a causa
foi medida — não por desistência nem por tolerância a origem ruim.

⏱️ **A prova da volta:** a corrida do canário caiu de **110–180 s para 0,9 s**.

Testes: `tests/Unit/Advocacia/TjspPrimeiroGrauTest.php` (19), que trava as três peças juntas —
qualquer uma sozinha faz a fonte voltar a cair.

🔴 **Foram precisas DUAS chaves, e a segunda é a que engana.** `tjsp_esaj_primeiro_grau` é o card da
vitrine; `tjsp_primeiro_grau` é a gêmea paga que saiu da prateleira em 2026-09-03 — mas continuava em
`TribunalRouter::fontesVendaveis()`, então **monitoramento e vigilância seguiam vendendo o 1º grau do
TJSP**. E vendê-la não seria nem um fallback: `CaminhoDiretoResolver` troca a instância quando a nossa
está `pronta()`, e manutenção comercial não mexe em `pronta()` — a compra sairia pelo **mesmo portal
intermitente**. Ler o par nas duas direções (memory `project-par-caminho-direto-duas-direcoes`).

### A causa: é LENTIDÃO contra o teto, não queda — e não são os 4 IPs

A hipótese em aberto era "um dos 4 nós do balanceador está ruim". **Ela morreu na medição** de
2026-09-13 (host de produção, `--resolve` por IP):

| experimento | resultado |
|---|---|
| 1 requisição serial, sem `--resolve` | **28,7 s**, 119 KB, 31 processos — página real |
| os 3 alvos do canário, seriais | **28,7 s · 46,6 s · 31,0 s** — todos entregam |
| 2 requisições simultâneas | 28,5 s · 29,4 s |
| **4 simultâneas** | 29,5 · 33,3 · 42,4 · **65,6 s** — a última estouraria o teto |
| 8 simultâneas (4 IPs × 2 cadernos) | 2 servidas em **81 s**, 2 recusadas na hora com uma página de 71 KB |

🔴 **O mesmo IP (`.23`) devolveu 81,9 s numa volta e 0,05 s na volta seguinte** — o nó não é a
variável. Os 4 IPs responderam `cposg` idênticos (33.305 bytes) na mesma volta. **A latência segue a
CONCORRÊNCIA, não o nó.** Hipótese dos 4 IPs: encerrada.

**O que a série do canário já dizia, e ninguém tinha lido:** nas corridas que FALHAM os três alvos
estouram em **60,0 s exatos** (`http: 0`); nas que PASSAM a corrida custa **110 · 119 · 164 · 167 ·
177 s** — ou seja, o alvo que respondeu levou de **44 a 58 s**. Nenhuma corrida verde teve resposta
rápida. O portal vive encostado no teto de 60 s (`ESAJ_TJSP_TIMEOUT`) e o que decide a corrida é de
que lado do muro ele caiu naquele minuto.

⚠️ E os três alvos do canário declaram `total = 1000` — o **teto** do 1º grau, isto é, a busca mais
cara que o portal aceita. O `cposg` (2º grau, 499 processos) custa 25–56 s no mesmo host e passa.

### As TRÊS peças do conserto — aplicadas em 2026-09-14

1. **Teto do portal 60 → 120 s** (`ESAJ_TJSP_TIMEOUT`). O dobro da pior medida serial (50,5 s).
2. 🔴 **O cliente vê a espera EXPLICADA**, via `consultas.fontes_lentas` — âmbar na tela de
   progresso enquanto a fonte roda, some na fonte seguinte. **Teto maior sem aviso é pior que o
   problema:** dois minutos de tela parada e o cliente fecha a página achando que travou. A frase
   entra no meio de uma costura do front (`⏳ {Nome}: {motivo}. Estamos aguardando o órgão oficial —
   não feche a página.`), então nasce em minúscula e sem ponto final, e o teste cobra isso.
3. **Alvos do canário trocados** — ver abaixo, é o achado que mais surpreendeu.

### 🔴 O custo está no ALVO, não no tamanho da relação

A explicação intuitiva ("o acervo é grande, logo demora") está **errada**, e foi medida 3 voltas
espaçadas em 2026-09-14:

| alvo | v1 | v2 | v3 | total declarado |
|---|---|---|---|---|
| **USP** `63025530000104` | 0,28 s | 0,36 s | 0,29 s | 1000 (teto) |
| **Metrô SP** `62070362000106` | 0,28 s | 0,31 s | 0,27 s | 1000 (teto) |
| INSS `29979036000140` | 26,1 s | 26,3 s | — | 1000 (teto) |

Os três batem no MESMO teto de 1000 processos e os dois primeiros respondem ~90× mais rápido. Os
novos devolvem relação de verdade (30 linhas, 40 páginas), então o parser continua sendo exercido.

**Por que estes dois:** entidade PÚBLICA de SP (autarquia estadual e empresa pública, conferidas na
RFB), litigantes permanentes que batem no teto — logo **nunca ficam vazios**, que é o falso positivo
do canário. ⚠️ Havia alvos pequenos e rápidos no nosso acervo, mas eram **CPFs de alvos de clientes**:
dado pessoal não vira sonda de hora em hora. O INSS fica de terceiro, como confirmação pesada.

ℹ️ De quebra: a resposta dos rápidos é **byte-idêntica** entre voltas (114.739 e 119.181) enquanto a
do INSS varia (119.513 · 119.690) — evidência a favor da hipótese de "resposta parcial sob carga" do
Defeito 3. A dispersão está na busca LENTA.

### E o 2º grau ganhou o mesmo tratamento (2026-09-14)

⚠️ **Ali a sonda de `curl` NÃO serve, e é a armadilha do método:** USP, Metrô e INSS devolvem os
mesmos **33.305 bytes em 0,05 s** no `cposg` — página genérica, não a relação. Quem mede é o provider
real com `max_fichas = 1`, exatamente como o canário roda:

| alvo | v1 | v2 | total declarado |
|---|---|---|---|
| **USP** `63025530000104` | 4,4 s | 4,7 s | 188 |
| **Metrô SP** `62070362000106` | 6,4 s | 6,3 s | 357 |
| INSS `29979036000140` | 24,0 s | — | 499 |

~4× mais barato, os três com acervo. ⚠️ Diferença para o 1º grau: lá os dois primeiros batem no TETO
de 1000 e nunca ficam vazios; aqui declaram 188 e 357 — acervo robusto, mas não teto. O INSS fica de
terceiro como confirmação pesada.

**O efeito somado:** a corrida do TJSP inteira (os dois graus) caiu de **~135–235 s para 7,5 s** —
2,3 s no 1º grau e 5,2 s no 2º, medidos no canário real. De hora em hora, é 20–30× menos carga numa
origem pública que a gente depende e não pode substituir.

⚠️ **A medição custa à origem.** As 8 simultâneas produziram a página de recusa de 71 KB — quase
certamente o banner `EsajProvider::ORIGEM_OCUPADA`. Medir portal público em rajada é como tribunal
ganha WAF; sonda serial e espaçada.

## Log de progresso

- **2026-09-10** — Spec escrita. Inventário levantado no `FonteRegistry`, estatística de vazio medida
  em produção e sondas diretas rodadas nos 5 portais de e-SAJ.
- **2026-09-10** — Conferência #1 (TJAL) feita pelo Felipe no portal. **O método decide: 4 acertos e
  1 defeito real na primeira tentativa.** Defeito corrigido com teste.
- **2026-09-10** — `consulta:conferir-tribunal` construído (5 testes) e replicado nas **10 fontes
  e-SAJ**: todas declaram cobertura com honestidade. Decidido esconder a coluna `distribuicao` no 2º
  grau — já era o comportamento (`array_filter` some com campo vazio), agora travado por teste para
  ninguém mapear o "Recebido em" ali, que é dado diferente do rótulo.
- **2026-09-11** — Conferência #2 (TJSP 2º grau) feita pelo Felipe no portal, com o kit. **2 defeitos
  corrigidos com teste** (parte consultada, situação) e **1 aberto com decisão pendente** (sessão da
  paginação). Fixtures novas: `tjsp_cposg_ficha_remetido.html`, `tjsp_cposg_sem_resultado.html`.
  Testes: `tests/Unit/Advocacia/EsajConferenciaTjspSegundoGrauTest.php`. O kit deixa de ser teoria:
  dirigiu a escolha do alvo e achou os dois defeitos antes da tela.
- **2026-09-11** — PJe legado medido pela primeira vez (TRF1 e TJMG). Responde e é estável, mas
  "30" em todo alvo é o limite da tela, não o acervo. **Mensagem e chip corrigidos com teste**
  (`PjeMensagemLimiteTelaTest.php`, fixture real `tests/Fixtures/Pje/trf1_relacao_documento_inss.json`,
  a primeira da família).
- **2026-09-11** — TJSP: expansão paga medida ponta a ponta (100 de 496 faltando) e **teto de ~500
  por busca** provado com duas execuções quase disjuntas e com o Município de SP. PJe **fora de
  venda** nos três canais, com `TribunalRouter::vendavel()`.
- **2026-09-11** — 🔴 Achado o defeito do **zero à esquerda** (TJSP/TJAL/TJMS, 34% do cadastro) e corrigido com alvo de controle: nunca mais "nada consta" falso. Invalidou o "vazio" das conferências #1 e #2.
- **2026-09-12** — **Auditoria de cobertura do inventário inteiro** (104 fontes de tribunal), R$ 0,00.
  Placar de produção por família e varredura ao vivo nas 12 e-SAJ. Três achados: o **total do 1º
  grau é TETO** (mesmo número redondo para Itaú e INSS em 4 tribunais), o **TJSP está bloqueado no
  egresso direto** (0 de 3 direto × 12 de 15 pelo proxy) e era o único e-SAJ sem `via_proxy` —
  **corrigido e medido no mesmo dia**, com o A/B que derrubou a hipótese do timeout —, e a divisão
  certidão × pesquisa processual: **66 de 66** contra **16 de 141**.
- **2026-09-12** — Veredito: manter 73, `tjrj_eproc_processos` **fora da venda** (R$ 1,00, 8
  consultas, 0 sucesso, docblock pedindo gate), gate por PAR no 2º grau × zero à esquerda (cobra e
  não estorna), e não oferecer expansão paga acima do teto. Os 44 TRTs ficam — fora da vitrine de
  propósito, porque só buscam por número.
- **2026-09-12** — `trf6_eproc_processos` medida pela primeira vez (~R$ 0,09 de captcha): **entrega**
  (2 de 2 pelo proxy). Não é fonte morta; a cobertura dela segue por medir, e a margem
  chamada×`timeout` (43–45 s contra 40 s) é estreita demais para aferir com o kit.
- **2026-09-12** — Acabamento do teto na tela: a mensagem passa a dizer que o número é o corte do
  tribunal **e por que não há páginas a pedir**, e o chip sai `2000+ processos`. Molde do PJe, com a
  parada extra do rótulo. `EsajMensagemTetoTest` (4 testes), docblock do presenter corrigido.
- **2026-09-12 (tarde)** — **Defeito 3 remedido:** 23 puxadas por 3 rotas e 8 IPs devolveram o MESMO
  conjunto — a rota não é a causa, e o defeito não reproduziu na janela. Hipótese nova: resposta
  parcial sob carga. 🔴 **Correção de doc:** o `via_proxy` do e-SAJ é inerte (`RPA_PROXY_ATIVO=false`)
  — o conserto da manhã não mudou rota, e o TJSP respondeu direto 26 de 26 à tarde; o que existe é
  lentidão contra o timeout de 30 s. TJAC 1º grau também tem teto (500), e o INSS não tem acervo no
  TJAM 1º.
- **2026-09-12 (tarde)** — **Canário de tribunal no ar:** `consulta:canario-tribunal`, 12 e-SAJ, TJSP
  de hora em hora e demais a cada 6 h, alvos medidos. 16 testes; e-2-e em produção 12 de 12. Dois
  defeitos achados no caminho e travados em teste (o eproc do TRF6 entrava pela classe base; o voto
  no breaker anulava a regra das 3 corridas).
- **2026-09-13** — Paginação medida direto (3 rodadas × 3 páginas, sem cookie): **as páginas compõem**
  — união 75 de 75, páginas 2 e 3 idênticas entre rodadas, único desvio de 4 processos na busca fria.
  O Defeito 3, como descrito em 11/09, **não reproduz**. O 1º grau do TJSP responde em 52–75 s: o
  problema é o `ESAJ_TIMEOUT` de 30 s, não bloqueio — o canário o tirou da venda às 00:02.
- **2026-09-13** — 🔴 **TJSP 1º grau saiu da venda às 00:02 e voltou às 02:34.** A causa era o teto de
  tempo: a origem responde direto em ~30,1 s contra os 30 s do `ESAJ_TIMEOUT`. Teto virou **por
  portal** (`tjsp.timeout = 60`), a fonte devolveu 1.000 em 44,2 s e o canário a reabriu sozinho. E o
  proxy da Oracle está **morto** (0 de 3 até para host neutro): ligar `RPA_PROXY_ATIVO` derrubaria os
  seis e-SAJ. O canário funcionou exatamente como desenhado — acusou, tirou da venda e devolveu.
- **2026-09-13** — 🔴 **O canário derrubou o 2º grau do TJSP por engano** e o defeito era de
  classificação: o banner "Não foi possível executar esta operação" chegava como forma quebrada
  (fora na 1ª) quando é indisponibilidade da origem (rede, 3 corridas). Corrigido com
  `EsajProvider::ORIGEM_OCUPADA` e teste. ⚠️ O banner provavelmente foi provocado pelo nosso próprio
  volume de medição na mesma hora.
- **2026-09-13** — Solve de captcha passa a entrar em `provedor_custos` (gate virou preço > 0, não
  `billable`): valia para consulta de cliente também, e o 1º grau do TJMS aparecia com custo zero.
  O canário registra o dele com `origem = 'canario'`.
- **2026-09-13** — 🔴 **TJSP 1º grau FORA DE VENDA** (decisão do Felipe) e a causa do pisca-pisca
  MEDIDA. A hipótese dos 4 IPs do balanceador **morreu**: o mesmo IP deu 81,9 s numa volta e 0,05 s
  na seguinte, e a latência segue a CONCORRÊNCIA, não o nó. O que há é lentidão encostada no teto —
  serial o `cpopg` custa 28,7 / 46,6 / 31,0 s nos três alvos, e o próprio log do canário já dizia:
  corrida verde custa 110–177 s (o alvo que responde leva 44–58 s) contra um `ESAJ_TJSP_TIMEOUT` de
  60 s. A trava precisou de DUAS chaves — `tjsp_esaj_primeiro_grau` (vitrine) e `tjsp_primeiro_grau`
  (gêmea paga, que seguia vendável no `TribunalRouter` e executaria pelo mesmo portal). E o canário
  passou a MEDIR sem derrubar nem avisar quem já está em manutenção comercial: eram 15 pendências
  por dia para uma fonte que não vende. Seção própria acima.
- **2026-09-13** — 🔴 **O `612` que mente** (pendência #22): falha técnica da origem vestida de "nada
  consta". Medido na CEAT — TRT18/GO deu `612` BILLABLE com "Erro ao pesquisar CPF/CNPJ na Receita
  Federal", e o TRT3/MG deu `615` (já `retry`) com "Falha no serviço de consulta de nomes": **a mesma
  avaria com dois códigos**. Agora `errors[]` que case com `consultas.falha_tecnica_612` vira `retry`
  (auto-retry + estorno). ⚠️ O escopo foi medido antes: **20 fontes** usam `612` como "nada consta"
  legítimo, e **todas trazem `errors[]`** — por isso a regra é allowlist de falha, nunca "tem
  `errors[]` → falha". Contrato em [`../../provedores/infosimples/README.md`](../../provedores/infosimples/README.md) §2.4.
- **2026-09-14** — ✅ **TJSP 1º grau VOLTOU à venda**, com as três peças: teto do portal 60 → 120 s,
  aviso de origem lenta na tela do cliente (`consultas.fontes_lentas`) e alvos do canário trocados
  para USP e Metrô SP. 🔴 O achado que virou a chave: **o custo está no ALVO, não no tamanho da
  relação** — USP e INSS batem no mesmo teto de 1000 processos, e a USP responde em 0,3 s contra 26 s
  do INSS. A corrida do canário caiu de 110–180 s para **0,9 s**. Pendências #22 e #26 fechadas.
- **Próximo:** medir o Defeito 3 em dia útil; `teto_relacao` do TJAC; decidir o que fazer com o TJSP à luz do teto (a mensagem e o chip merecem o mesmo
  tratamento do PJe; a expansão paga não deveria ser oferecida acima do teto). No PJe: ordem mais antiga primeiro
  (recente nunca aparece), polos vazios no TRF1 e partes só contadas — e a conferência humana, que a
  receita do kit ainda só descreve pelo menu do portal.
