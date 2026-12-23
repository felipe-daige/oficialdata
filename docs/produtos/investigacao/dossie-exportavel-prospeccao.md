---
status: congelado
atualizado: 2026-12-23
owner: OficialData
tags: [produtos, investigacao, dossie, export, pdf]
---

# Dossiê exportável — prospecção

> 🔴 **Substituído em 23/12/2026.** O dossiê exportável foi refeito como **Dossiê do Caso** ([contrato](../../plataforma/pdf.md#dossiê-do-caso)). `DossieExport`, `DossiePacote`, `DossieDados`, `DossieDocx`, `GrafoImagem`, a apresentação em paisagem, os CSV e o DOCX foram apagados. O que segue é história do plano anterior.

> Hoje a investigação sai da tela como **PNG do quadro** (`#inv-exportar`, `canvas.blade.php:129`).
> O pedido: um **relatório completo** — ficha geral do caso + **uma ficha por CPF/CNPJ**, com todos
> os bens, todas as consultas, todas as movimentações, fotos de endereço e perfil de cada
> envolvido. Leitor final: investigador criminal, advogado em investigação defensiva, perito.
>
> Este documento é a prospecção: o que o mercado entrega, o que já temos pronto, e qual é a tese
> que faz o nosso ser melhor. **Não é plano de implementação.**

## 1. O motor já existe — falta a costura e o papel

Levantamento do que hoje já produz conteúdo de dossiê, sem provedor novo e sem chamada paga:

| Peça | O que já entrega | Onde |
|---|---|---|
| `Investigacao\DossieDoNo` | 8 blocos por documento + **7 correlações**, cada uma com o que ela **não afirma** | §21 do README |
| `Patrimonio\RelacoesDoAlvo` | empresas ligadas, pessoas ligadas, contatos/endereços, com qualificação e período | estado-atual §6.12 |
| `Investigacao\GrafoService::derivarLocal()` | a rede inteira, orçamento ZERO de chamada pública | §4 |
| `Patrimonio\PatrimonioService::buscasPorFonte()` | o que já rodou **por alvo**, varrendo todos os lotes, com UFs da prévia | estado-atual §6.11 |
| `Patrimonio\RecomendacoesBusca` | o que **não** foi procurado, por porta de descoberta e preço | estado-atual §6.11 |
| `Support\Mapas\PreviaLocalizacao` | satélite + fachada + rua arrastável, **sempre com a data da captura** | §18 |
| `bens_encontrados.detalhes` (jsonb) | 20 campos por empresa da RFB, QSA, CNAE, capital, situação | estado-atual §6.13 |
| Processos | polo do alvo, partes, valor da causa, distribuição, grau, foro/vara + **3 últimas movimentações por processo** | §21.1 |
| Certidões | validade com semáforo, código de controle, **o PDF em Meus Arquivos** | §21.1 |
| Consultas | histórico com **gasto rateado no alvo** e o veredito que mudou entre execuções | §14.1.3 / §14.1.4 |
| `Support\PdfReport` | dompdf A4, senha de abertura, **`hashDocumento()`** já implementado | `app/Support/PdfReport.php` |

🔴 **Conclusão do inventário: o dossiê é camada de apresentação.** Mesma decisão que abriu a F1 do
canvas — nenhum motor novo, nenhuma migration de dados, nenhum segundo caminho de cobrança. O
trabalho é escolher o que entra, numerar, paginar e **carimbar**.

## 2. A barra do mercado

### 2.1 Brasil

| Produto | O que o dossiê é | Preço público | Entrega |
|---|---|---|---|
| **eDossiê — Investigativo Pro** | cadastro, parentes, veículos, imóveis, empresas, processos, renda presumida | 500 créditos (~R$ 500) | painel; até 7 dias úteis |
| **eDossiê — Cadastral** | CPF/CNPJ, nascimento, nome da mãe, endereços, telefones, e-mail, parentes, renda presumida | 100 créditos | imediato |
| **eDossiê — Notarial** | procurações, escrituras, doações, divórcios (desde 2006, nacional exceto SP) | 500 créditos | até 7 dias |
| **eDossiê — Rastro Veicular** | trajetória de 6 meses com **fotos reais** de 10 mil câmeras privadas | 100 créditos | imediato |
| **Kronoos / SONAR** | "dossiê de indícios": reúne indícios de existência, origem e movimentação de bens | sob consulta | painel |
| **LEME Inteligência Forense** | investigação patrimonial como serviço, dossiê montado por analista | serviço | relatório |

### 2.2 Referência de topo (fora do Brasil)

**Thomson Reuters CLEAR** e **LexisNexis Accurint** são a barra alta: perfil consolidado do alvo,
parentes e associados em tabela, indicadores de risco (mídia adversa, criminal, sanções, falências,
ônus), **seções do relatório customizáveis com template salvo**, e exportação que inclui **a trilha
de auditoria de todas as buscas rodadas**.

### 2.3 O padrão que ninguém quebra

Todo dossiê do mercado brasileiro é uma **lista de campos**: seções fixas, um dado por linha, sem
dizer de onde veio, quando, quanto custou nem com que confiança. O relatório é o *dump* do painel.

Sete lacunas, todas atacáveis com o que já está em produção aqui:

| # | Lacuna do mercado | O que já temos para preencher |
|---|---|---|
| 1 | **Proveniência por fato** — que consulta trouxe, em que data, por qual órgão, a que custo | `consultas` + rateio (§14.1.4) + comprovante arquivado |
| 2 | **Grau de confiança** — indício e registro oficial impressos como se fossem a mesma coisa | `INDICIO` vs `REGISTRO_OFICIAL` já é coluna |
| 3 | **O que o dado NÃO afirma** | `nao_afirma` já existe por bloco (§21.2) |
| 4 | **Correlação como objeto** — sócio recorrente, endereço compartilhado, janela societária | as 7 correlações (§21.2) |
| 5 | **Cobertura declarada** — "não procuramos" ≠ "não achamos" | `RecomendacoesBusca` (estado-atual §6.11) |
| 6 | **Integridade** — hash, carimbo de tempo, cadeia de custódia | `PdfReport::hashDocumento()` + arquivos salvos |
| 7 | **A rede desenhada dentro do relatório** | o PNG do quadro já sai |

## 3. A tese

> **O mercado vende DADO. Nós vendemos ACERVO.**

Um dossiê nosso não é uma lista maior — é uma lista **auditável**. Cada afirmação carrega origem,
data, confiança, custo e o comprovante anexo; cada correlação carrega o limite dela; e o relatório
inteiro fecha com o que **não** foi procurado.

Isso não é firula acadêmica: é exatamente o vocabulário do **Provimento 188/2018 do CFOAB**, que
define investigação defensiva como a obtenção de elementos destinados à constituição de **acervo
probatório lícito**. Dossiê que não diz de onde veio o dado não constitui acervo — constitui
palpite formatado. É aí que ganhamos do eDossiê e é aí que empatamos com o CLEAR.

⚠️ **Onde perdemos hoje, e é honesto dizer:** *largura de dado de PF*. O mercado entrega parentes,
veículos, telefones/e-mails enriquecidos e renda presumida; nosso catálogo de PF é magro
(`cadastro_pf`, perfil durável de CPF, e o que a rede societária revela). Veículo continua **sem
fonte escrita** (catálogo §11.1) e parentesco não existe em fonte nenhuma nossa. **O dossiê não
conserta isso** — ele expõe o buraco com a etiqueta certa ("não procuramos"), o que é melhor que
esconder, mas não substitui a fonte. Ver §8.

### 3.1 A escala de confiança pode ser a que o investigador já conhece

Hoje a confiança é binária: `INDICIO` ou `REGISTRO_OFICIAL`. Investigador criminal e analista de
inteligência trabalham com o **Admiralty Code** (NATO 6×6): uma letra para a **confiabilidade da
fonte** (A–F) e um número para a **credibilidade da informação** (1–6) — `A1` é fonte confiável com
informação confirmada, `F6` é fonte não testada com informação não verificável.

Encaixe direto no que já existe: a matrícula do ONR é `A1`; a participação societária do dump da
RFB é fonte confiável com dado de 40 dias atrás e sem comprovante — `B2`; o sócio reconhecido por
máscara + nome é `C3`; a correlação `janela_societaria` é inferência nossa, nunca melhor que `C4`.

⚠️ **Só vale se for aplicado por fato, e não por fonte inteira.** Carimbar a fonte toda com uma
nota é o mesmo erro do mercado com outro alfabeto. Decisão em aberto — a alternativa é manter o
binário e deixar a graduação para a folha de proveniência.

## 4. Anatomia proposta

Três cadernos, um único PDF, numeração citável em petição (*"Dossiê OD-2026-0031, ficha 3, item
4.2, anexo A-17"*).

### Caderno A — Ficha geral do caso

1. **Capa** — nº do dossiê, alvo-raiz, solicitante, finalidade declarada, data/hora UTC, hash.
2. **Sumário executivo** — 1 página: quantos documentos investigados, quantos bens, quantos
   processos, valor somado quando existe, e as correlações que dispararam.
3. **Quem foi investigado** — tabela de todos os CPF/CNPJ do quadro, com vínculo ao raiz e link
   para a ficha correspondente.
4. **A rede, em página inteira** (paisagem) — o PNG do quadro, com legenda de arestas.
5. **Achados** — o que se encontrou, ordenado por peso de execução, não por fonte.
6. **Correlações do caso** — as 7, cada uma com o `nao_afirma` impresso embaixo.
7. **Cronologia unificada** — todos os fatos datados do caso numa linha só: entrada/saída de
   sociedade, distribuição de processo, movimentações, aquisição de bem, emissão de certidão.
   🔴 **É a peça que hoje não existe em lugar nenhum do produto** e é a que mais fecha diligência:
   a `janela_societaria` é um caso particular dela.
8. **O que este levantamento NÃO alcança** — cobertura declarada, por classe de bem e por UF.
9. **Folha de proveniência** — toda consulta que sustenta o dossiê: fonte, órgão, data, protocolo,
   custo, e o anexo correspondente.
10. **Índice de anexos**.

### Caderno B — uma ficha por CPF/CNPJ

Uma seção numerada por documento, sempre na mesma ordem (o investigador aprende o mapa uma vez):

| Item | Conteúdo | Origem |
|---|---|---|
| 1 | **Identidade** — PF: nome, nascimento, nome da mãe, UF, óbito/espólio. PJ: razão, fantasia, natureza, porte, capital, CNAE, situação, matriz/filial, Simples/MEI | `DossieDoNo` bloco identidade |
| 2 | **Localização** — endereço da RFB + **satélite, fachada e mapa**, cada imagem com a data da captura e a coordenada | `PreviaLocalizacao` (§18) |
| 3 | **Rede** — empresas, pessoas, contatos; 2º grau **sempre dizendo por onde passa** | `RelacoesDoAlvo` |
| 4 | **Bens** — um card por bem: identificador, fonte, confiança, `detalhes` do jsonb, documento registral quando pago | `bens_encontrados` |
| 5 | **Processos** — polo, partes, valor, distribuição, foro/vara, grau + **todas** as movimentações (a ficha não tem o teto de 3 da tela) | `processos` |
| 6 | **Certidões** — validade com semáforo, código de controle, **PDF anexado** | `certidoes` |
| 7 | **Restrições e risco** — protestos, dívida ativa, PGFN, alertas, score fiscal | fontes de contexto (§11.3) |
| 8 | **Consultas executadas** — todas, com data, veredito, custo rateado e mudança entre execuções | `consultas` |
| 9 | **O que esta ficha não afirma** | `nao_afirma` por bloco |

### Caderno C — Anexos

PDFs originais (certidões, matrículas, fichas JUCESP), comprovantes de consulta, capturas de
imagem. Cada anexo com **SHA-256 no manifesto** e número citável.

## 5. Invariantes — as regras que o export não pode quebrar

Todas herdadas de decisão já tomada em produção; repetidas aqui porque export é onde se esquecem.

1. 🔴 **Orçamento ZERO de chamada paga.** Gerar dossiê é `select` no acervo. Um export que consulta
   origem vira fan-out de emolumento no primeiro clique — mesma regra do §21.
2. 🔴 **Nenhuma máscara é completada.** O CPF de sócio viaja mascarado, no papel também.
3. 🔴 **Foto sem data de captura não entra.** §18.3. Street View de 2019 lido como imóvel de hoje
   sustenta conclusão errada — e no papel não há hover para explicar.
4. 🔴 **"Não procuramos" ≠ "não achamos".** Estado vazio nunca atribui resultado a base que não
   rodou.
5. 🔴 **Toda correlação termina no que ela não afirma**, na mesma página. `janela_societaria` é a
   que mais convida ao erro: desenha a silhueta de fraude à execução sem prova nenhuma de intenção.
6. **Custo é rateio, não soma** (§14.1.4).
7. **Confiança impressa por fato** — `INDICIO` nunca se renderiza como fato.
8. **Integridade:** hash do documento no rodapé de toda página + manifesto SHA-256 dos anexos +
   carimbo de tempo UTC. Opcional: senha de abertura, que `PdfReport::protegerComSenha()` já faz.

### 5.1 LGPD — a linha que não se cruza

⚠️ A exclusão do art. 4º da LGPD (investigação e persecução penal) vale para **procedimento sob
tutela do poder público**. Nós somos empresa privada vendendo a um particular: **estamos sob a LGPD
inteira**, mesmo quando o comprador é investigador criminal. O que o dossiê tem de carregar:

- **finalidade declarada pelo solicitante** na abertura do caso (execução, defesa, due diligence),
  impressa na capa — é ela que sustenta legítimo interesse ou exercício regular de direito;
- **quem pediu e quando**, em log durável (já existe trilha de consulta);
- **marca d'água com o destinatário** na página — encaminhamento indevido fica rastreável;
- foto de residência é o item de maior risco reputacional do produto. Entra porque muda a leitura
  do caso (§18), mas com data, com origem e **sem nunca virar produto avulso de localização**.

## 6. O suporte: dompdf não aguenta este relatório

| | dompdf (`PdfReport`, hoje) | Chromium headless (print-to-PDF) |
|---|---|---|
| CSS | sem flex, sem grid, tabela e float | o mesmo CSS da tela |
| Imagens | pesadas em memória; 20 fachadas + satélites derruba | nativo |
| Quebra de página | `page-break` cru | `break-inside`, cabeçalho/rodapé repetidos |
| Já usado aqui | ✅ 5 relatórios | ⚠️ não, mas **`chromium` está no `oficialdata-rpa-1`** e na VPS |
| Senha / hash | ✅ pronto | precisa de passo extra (qpdf) |

**Recomendação:** o dossiê é **um HTML canônico** — a mesma peça que serve a tela de leitura, o
PDF e o e-mail. Renderização por Chromium, exposta como serviço no RPA, que já é API + fila
(padrão de `project_rpa_arquitetura`). dompdf fica para o que já usa dompdf; não se reescreve nada.

Formatos de saída, em ordem de valor:

1. **PDF** — a peça que anexa à petição.
2. **ZIP** — PDF + anexos originais + `manifesto.json` com os hashes.
3. **JSON/CSV de entidades e vínculos** — investigador sério importa em i2 Analyst's Notebook ou
   Maltego. É export barato (o grafo já é estrutura) e é diferencial que nenhum concorrente
   brasileiro oferece.

## 6.1 Medição histórica em produção (26/08/2026)

A medição usou `App\Services\Investigacao\DossieExport`, `reports/dossie-investigacao/*` e o comando `dossie:spike`, removido em 22/12/2026 na [limpeza dos PDFs](../../plataforma/pdf.md). Usou dados reais, sem chamada paga.

| Caso | Fichas | Bens | Páginas | Montagem | Render dompdf | Pico RAM | Arquivo |
|---|---|---|---|---|---|---|---|
| Investigação 4 (CPF, 23 nós) | 3 | 19 | **7** | 207 ms / 104 queries | 1.188 ms | 52 MB | 128 KB |
| Investigação 8 (CNPJ, 22 nós) | 7 | 6 | **8** | 252 ms / 178 queries | 1.158 ms | 50 MB | 126 KB |
| Carga sintética ×5 | 15 | 95 | 31 | — | — | 102 MB | 257 KB |
| Carga sintética ×10 | 30 | 190 | 62 | — | — | 170 MB | 420 KB |
| Carga sintética ×20 | 60 | 380 | — | — | **OOM** | >256 MB | — |
| Investigação 8 **com imagens** | 7 | 6 | 10 | 4.325 ms | 5.568 ms | 80 MB | **10.364 KB** |

**Veredito: dompdf serve.** Escala linear e previsível — ~190 ms e ~2,5 MB de RAM por página. O
dossiê real de hoje sai em **1,4 s e 128 KB**. Chromium não se justifica agora.

🔴 **A parede fica em ~90 páginas** com `memory_limit=256M`: `Allowed memory size of 268435456
bytes exhausted` em `Cpdf.php`. 62 páginas passam com 170 MB; 124 estouram. Guarda-corpo: contar
páginas estimadas antes de renderizar e cortar, ou subir o limite só no worker do dossiê.

🔴 **A imagem é o custo real, não o texto.** Dez fotos levaram o PDF de **126 KB para 10,4 MB (80×)**
e o tempo de 1,4 s para 9,9 s. A conta é do JPEG do Google embutido em base64, não do dompdf.
Consequências: gerar em fila (não no request), reduzir a resolução do preview para o papel, e
tratar imagem como opção do dossiê — não como default silencioso.

✅ **A chave WEB assinada funcionou sendo baixada pelo SERVIDOR.** O risco levantado em §18.2 (chave
restrita por referrer) não se materializou para Static e Street View — a assinatura basta. Nenhuma
chave nova, nenhum caminho novo. Vale reconferir se o Google apertar a regra.

⚠️ **`FichaCadastralPublica::consultar()` devolve o ENVELOPE** (`status`, `dados`, `do_cache`) e
`paraGrafo()` quer o miolo. Passar o envelope devolve `endereco_partes => null` **em silêncio** —
foi o que fez a primeira medição sair com zero imagens.

## 6.2 O quadro do usuário entra no PDF — desenhado no servidor (2026-08-26)

`App\Support\Investigacao\GrafoImagem` (GD) lê o MESMO `investigacoes.grafo` que a tela e redesenha
o arranjo. `#inv-exportar` roda no cliente, com sessão e canvas; o PDF nasce no servidor, às vezes
em fila — não há tela para fotografar. GD resolve sem browser, sem sessão e sem headless.

🔴 **A posição é a DO USUÁRIO.** Arrastar um card é decisão de leitura (quem fica perto de quem);
recalcular o layout no relatório entregaria um desenho que ninguém reconhece. Nó derivado que o
layout salvo nunca viu cai numa coluna à direita — some do arranjo, não do relatório.

Medido na investigação 9 (HIDRATOP, 15 nós / 18 arestas): **320 ms, 1700×1040, 138 KB**.

Decisões que só apareceram desenhando:

| Achado | Resposta |
|---|---|
| A4 é retrato e o dompdf **não troca orientação no meio do documento** | a IMAGEM gira 90° quando é mais larga que alta; o leitor vira a página |
| Corte de texto por contagem de caracteres vazava para fora do card | quebra pela **largura medida** (`imagettfbbox`), não por `mb_strlen` |
| "AVENIDA MARCELINO PIRES, 7110, JARDIM" lido como endereço inteiro | reticência obrigatória quando sobrou palavra — o bairro que ficou de fora é o que separa dois imóveis na mesma avenida |
| Card de cadastro gastava a linha do título com a palavra "Telefone", que o chip já diz | o **valor** sobe para o título; a categoria fica só no chip |
| GD não antialiasa linha grossa e o traço saía serrilhado no papel | supersampling 2× + `imagescale(IMG_BICUBIC)` |
| Card do canvas tem 138 px de altura para hover e botões | o card **desenhado** tem 104 — a posição não muda, só a caixa encolhe |

⚠️ **A figura sozinha não é auditável.** Ninguém acha "quem liga A a B" olhando um PNG, e a cor da
linha é o único lugar onde a confiança aparece. Por isso entrou a **Legenda da rede**: uma linha por
aresta com de → para, vínculo, **confiança** e **fonte**. É a metade que decide petição.

⚠️ **Limite conhecido:** rede larga cabe na página como figura de referência, não como peça de
leitura fina — a escala efetiva na investigação 9 é ~0,39. Rede grande pede o PNG em resolução
cheia no anexo (Caderno C), não uma página maior.

## 6.3 Movimentações: o corte da tela não serve para o papel (2026-08-26)

O export **não herda** `DossieDoNo::MOVIMENTACOES_POR_PROCESSO = 3` — esse teto existe para um
drawer. `DossieExport::movimentacoesDoDossie()` recarrega por **peso**: `CRITICO` e `RELEVANTE`
inteiros, `RUIDO` fora da ficha. Medido na investigação 6: **9 → 15 movimentações**, e o PDF passou
de 172 KB para 181 KB. O peso é impresso como badge, e o `rotulo` do classificador vira o título da
linha — o texto do tribunal fica abaixo.

## 6.4 🔴 Dois buracos de DADO que o dossiê expôs (2026-08-26)

Nenhum é do relatório; os dois já estavam no acervo e ninguém via.

1. **Processo sem alvo não aparece em dossiê nenhum.** `DossieDoNo` acha processo por
   `cliente_id`/`participante_id` do alvo. Dos 13 processos da base, os 4 do usuário 1 estão em
   `cliente_id = 513` (que TEM documento) e aparecem; os demais não têm cliente nem participante e
   são invisíveis em qualquer ficha. Um processo monitorado que não sabe de quem é não entra em
   petição nenhuma.
2. **`polos` vem vazio** nos processos medidos, então a linha "Partes" não imprime e o **polo do
   alvo sai `null`** — some justamente a informação que separa quem cobra de quem é cobrado, que a
   §21.1 do README chama de primeira pergunta de qualquer execução.

## 7. Preço e empacotamento

Custo marginal do export é **R$ 0** (é `select` + render). Mas é o momento de maior disposição a
pagar do produto inteiro: o dossiê é o que o cliente mostra ao cliente dele.

| Modelo | A favor | Contra |
|---|---|---|
| **Incluso** | export gratuito puxa consumo de fonte, que é onde a margem vive | deixa dinheiro na mesa |
| Por dossiê (R$ 20–50) | receita direta, ancorada nos R$ 500 do eDossiê | atrito no fim do funil, logo depois de já ter pago as fontes |
| Por plano | previsível | inventa mais um eixo de plano |

**Recomendação: incluso.** O produto que se vende é a **fonte**; o dossiê é o que faz a fonte
parecer valer o que custou. Cobrar pelo PDF é cobrar pela nota fiscal.

## 8. O que falta comprar para o dossiê ficar completo

Ordem de retorno para o leitor investigador — todas já mapeadas no catálogo-alvo (estado-atual §11):

| Falta | Fonte candidata | Custo | Estado |
|---|---|---|---|
| **Veículo por CPF/CNPJ** | `HistoricoVeiculosNacional` (Direct Data) | ~R$ 1,80 | ❌ não escrita — é a lacuna nº 1 do dossiê |
| **Processos com polo e valor** | `ProcessosJudiciaisSimplificada` (Direct Data) | R$ 1,50 | ❌ não escrita |
| **Endereço do sócio PF / óbito / PEP** | `vinculos_societarios` (Direct Data) | R$ 3,00 | ⏸ código pronto, provedor sem saldo |
| **Data de saída de sociedade em tempo real** | idem | R$ 3,00 | ⏸ |
| Parentesco, telefone/e-mail, renda presumida | sem fonte contratada | — | ❌ decisão de compra em aberto |

🔴 **Nenhuma delas bloqueia o dossiê.** Elas mudam o quanto ele preenche, não se ele existe — e o
Caderno A §8 é justamente onde a ausência aparece com nome.

## 9. Fases sugeridas

| Fase | Escopo | Depende de |
|---|---|---|
| **F13.1** | Caderno B — ficha por documento, HTML canônico + PDF, reusando `DossieDoNo` inteiro | nada |
| **F13.2** | Caderno A — capa, sumário, rede em página inteira, cobertura declarada | F13.1 + PNG do quadro |
| **F13.3** | Caderno C — anexos, manifesto SHA-256, hash no rodapé, marca d'água | F13.1 |
| **F13.4** | Cronologia unificada + "o que mudou desde o último dossiê" (diff) | F13.2 |
| **F13.5** | Export JSON/CSV de entidades e vínculos (i2 / Maltego) | F13.2 |
| **F13.6** | Chromium print-to-PDF via RPA, se o dompdf estourar antes | F13.1 |

## 10. Decisões em aberto

1. ✅ **DECIDIDO (2026-08-26) — todos os documentos, com DOIS pesos.** 🔴 A premissa da pergunta
   estava errada: **nó não é documento**. Medido — investigação 4 tem 23 nós e **3 documentos**;
   a 7 tem 44 nós e **1**; a 8 tem 22 nós e 7. O resto dos nós é bem, localização e contato, que
   são *conteúdo* de ficha, não ficha. Então o volume nunca foi o problema, e cortar por escolha
   do usuário só criaria dossiê que esconde alvo. Regra: **ficha completa** para documento com
   conteúdo, **ficha resumida** (uma linha na tabela do Caderno A) para o que veio vazio — porque
   "procuramos e não achamos" é resultado. O corte é por CONTEÚDO, nunca por opção de tela.
2. ✅ **DECIDIDO (2026-08-26) — corte por TIER, não por contagem.** `processo_movimentacoes` já
   traz `tier` (`CRITICO` / `RELEVANTE` / `RUIDO`) e `rotulo` — o classificador existe e está
   populado (medido: 26 críticas, 19 relevantes, 1 ruído). Um teto numérico corta a penhora e
   mantém a intimação de pauta; o tier não. Regra: **todas as `CRITICO` e `RELEVANTE` na ficha,
   `RUIDO` só no anexo.** A base hoje é rasa (13 processos, 46 movimentações, máximo 5 por
   processo), então a regra não muda nada agora — ela existe para quando a fonte de processo
   engordar.
3. ✅ **DECIDIDO (2026-08-26) — grátis só no plano máximo; R$ 30,00 nos demais.**
4. ✅ **DECIDIDO (2026-08-26) — rodapé sempre; diagonal só onde o sistema já estampa.** A regra
   já existe e é global: `AppServiceProvider::TIERS_COM_MARCA_DAGUA = ['free', 'essencial']`, com
   trial isento. O dossiê **não cria regra nova** — herda essa, e acrescenta o destinatário no
   rodapé, que já carrega hash e QR de conferência (`Documento\Conferencia::url`).
5. ✅ **DECIDIDO e MEDIDO (2026-08-26) — dompdf.** Ver §6.1. Chromium fica como plano B se o
   dossiê médio passar de ~60 páginas.

## Fontes consultadas

- eDossiê — <https://edossie.com.br/> e <https://edossie.com.br/dossie-investigativo/>
- Kronoos — dossiê de indícios em investigação patrimonial
- LEME Inteligência Forense — investigações patrimoniais com dossiê de indícios
- Thomson Reuters CLEAR — <https://legal.thomsonreuters.com/en/products/clear/features>
- Provimento 188/2018 CFOAB — <https://www.oab.org.br/leisnormas/legislacao/provimentos/188-2018>
- Admiralty Code (NATO 6×6) — graduação de confiabilidade de fonte × credibilidade da informação
- Boas práticas de captura OSINT — hash SHA-256, carimbo UTC, cadeia de custódia
