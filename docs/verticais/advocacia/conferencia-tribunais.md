---
status: em-andamento
atualizado: 2026-09-11
owner: OficialData
tags: [advocacia, tribunais, validacao, qualidade, esaj, pje]
---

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
- **Próximo:** decidir o que fazer com o TJSP à luz do teto (a mensagem e o chip merecem o mesmo
  tratamento do PJe; a expansão paga não deveria ser oferecida acima do teto). No PJe: ordem mais antiga primeiro
  (recente nunca aparece), polos vazios no TRF1 e partes só contadas — e a conferência humana, que a
  receita do kit ainda só descreve pelo menu do portal.
