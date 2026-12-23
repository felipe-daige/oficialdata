---
status: congelado
atualizado: 2026-12-23
owner: OficialData
tags: [produtos, investigacao, dossie, export, relatorio, ia]
---

# Relatório investigativo — plano de execução

> 🔴 **Substituído em 23/12/2026.** O dossiê exportável foi refeito como **Dossiê do Caso** ([contrato](../../plataforma/pdf.md#dossiê-do-caso)). `DossieExport`, `DossiePacote`, `DossieDados`, `DossieDocx`, `GrafoImagem`, a apresentação em paisagem, os CSV e o DOCX foram apagados. O que segue é história do plano anterior.

> Companheiro de [`dossie-exportavel-prospeccao.md`](./dossie-exportavel-prospeccao.md), que é a
> prospecção e declara não ser plano. **Este é o plano.** O leitor final não mudou: investigador
> criminal, advogado em investigação defensiva, perito. O que mudou é o escopo — o pedido de
> 2026-08-27 é *"tudo que um investigador profissional precisa para levantar dados"*, o mesmo para
> o advogado, **mais o export do que já foi consultado no sistema**, com IA escrevendo a leitura e
> saída em vários formatos, incluindo apresentação.

## 0. Onde parei — retomar por aqui (2026-08-28)

**Os oito blocos (B0–B7) estão no ar e medidos.** O que existe hoje, em uma frase: o botão
`Gerar dossiê` no canvas cobra, manda para a fila e entrega um `.zip` com relatório de 39 páginas,
apresentação, `.docx`, PNG da rede, CSV/JSON de entidades, os anexos originais e o manifesto
SHA-256 — e existe um relatório do acervo por período que não depende de investigação nenhuma.

⚠️ **O Felipe avaliou em 2026-08-28: "está ruim, mas já é um começo".** Este documento existe para
que a próxima rodada não comece do zero. **Não tratar as decisões abaixo como definitivas** — o que
está fechado é o esqueleto, não o acabamento.

### 0.1 Geração pela tela

O comando de medição foi retirado em 22/12/2026 na [limpeza dos PDFs](../../plataforma/pdf.md). A geração de dossiês de investigação segue pela aplicação.

```bash
# pela tela: /app/investigacao/20 → botão "Gerar dossiê" (ao lado do "Exportar PNG")
# o .zip cai em Meus Arquivos (arquivos/{user}/) e pode ser rebaixado sem regerar

# acervo da conta, sem investigação (rotas existem, nenhuma tela aponta para elas ainda)
/app/bens/relatorio.pdf?de=2026-08-01&ate=2026-08-28
/app/bens/relatorio.csv
/app/bens/{cliente|participante}/{id}/relatorio.pdf
```

### 0.2 Arquivos desta obra

**Novos:** `app/Jobs/GerarDossieInvestigacaoJob.php` · `app/Models/DossiePedido.php` ·
`app/Services/Investigacao/{DossieDados,DossieDocx,DossiePacote,DossiePedidoService,LeituraAssistida,RelatorioAcervo}.php` ·
`database/migrations/2026_08_28_000100_create_dossie_pedidos_table.php` ·
`resources/views/reports/acervo/{periodo,alvo}.blade.php` (trocados em 23/12/2026 pela Exportação de `plataforma/pdf.md`) ·
`resources/views/reports/dossie-investigacao/apresentacao.blade.php` ·
`tests/Feature/Investigacao/{DossieFormatos,DossiePacote,DossiePedido,LeituraAssistida,RelatorioAcervo}Test.php`.

**Alterados:** `app/Support/Investigacao/GrafoImagem.php` ·
`app/Services/Investigacao/{DossieExport,DossieDoNo,GrafoService}.php` ·
`app/Http/Controllers/Dashboard/{InvestigacaoController,BuscaBensController}.php` ·
`app/Support/PdfReport.php` · `config/services.php` · `routes/web.php` ·
`resources/views/reports/dossie-investigacao/{relatorio,_ficha}.blade.php` ·
`resources/views/autenticado/investigacao/canvas.blade.php` · `public/js/investigacao.js`.

🔴 **Nada disto está commitado**, e o módulo `app/Services/Investigacao/` inteiro já estava fora do
git antes desta obra. O disco é a única cópia.

### 0.3 O que tem de ser feito ao mexer nisso

⚠️ `bootstrap/cache` **não é bind-mount** — mordeu duas vezes nesta sessão. Depois de tocar em
rota ou config, rodar **em cada container** (`app`, `worker-1..3`, `scheduler`):

```bash
php artisan route:clear && php artisan config:clear
```

Sem isso: rota nova some, e a chave do Gemini não chega ao worker (o bloco de IA simplesmente não
aparece, sem erro visível).

### 0.4 Fila de melhorias, por ordem de valor

1. 🔴 **Sumário executivo próprio** — o §5 da anatomia (achados ordenados por peso de execução)
   nunca foi escrito. Hoje o Caderno A abre com faixa de números e, se pedida, a leitura da IA.
2. 🔴 **Tela de revisão do texto da IA.** O item 6 do contrato (§5) está cumprido pela metade: a IA
   é opt-in por pedido, mas ninguém revisa nem edita o texto depois de gerado.
3. **Link para os relatórios do acervo** em `/app/bens` — as rotas existem e nada aponta para elas.
4. **Opções do pedido na tela**: imagens de fachada estão fixas em `false` (custam ~10 s e 10 MB),
   e não há como escolher só o PDF em vez do pacote.
5. **Destinatário no rodapé** e a marca d'água nominal (§5.1 da prospecção, LGPD).
6. **Acabamento do que o Felipe achou ruim** — a leitura visual do PDF ainda não foi feita com ele
   página a página. É a próxima conversa, não uma tarefa deduzível daqui.

## 1. O que foi medido antes de planejar (2026-08-27)

O spike da prospecção mediu as investigações 4, 6 e 8 — casos de 22 a 29 nós. O caso real grande
nunca tinha sido medido. Foi:

| Medida | Investigação 20 (SAMIRA DEVECCHI DAIGE, 135 nós no grafo salvo) |
|---|---|
| `memory_limit=256M` (o do container) | ❌ `Allowed memory size of 268435456 bytes exhausted in GrafoImagem.php on line 101` |
| `memory_limit=1024M` | 14 fichas · 87 nós · 47 bens · 26 páginas · 6,6 s · **pico 322 MB** · 780 KB |

🔴 **Três defeitos, todos vistos no PDF gerado, não deduzidos:**

1. **O caso grande não gera dossiê.** O teto de área do `GrafoImagem` é 40 MP; truecolor a 4
   bytes/px são 160 MB só na tela de desenho, e o `imagescale` aloca a segunda. Estoura antes do
   dompdf. E é justamente o caso grande que justifica um dossiê.
2. **A rede é ilegível.** 87 nós numa figura só, página 2: um borrão vertical, nenhum rótulo
   legível. A prospecção (§6.2) previu "figura de referência, não peça de leitura fina" — na
   prática não é nem referência.
3. **A legenda virou dump.** 108 arestas em tabela chapada por cinco páginas, com
   `Vínculo não informado · Indício · Fonte Investigativa` repetido linha a linha. É exatamente o
   padrão que a §2.3 da prospecção acusa no mercado: o relatório como despejo do painel.

E metade do Caderno A projetado não existe: sem sumário executivo, sem cronologia unificada, sem
cobertura declarada, sem folha de proveniência, sem anexos, sem manifesto.

## 2. Ordem de execução

Cada bloco entrega valor sozinho e é medido no mesmo caso 20 antes de fechar.

| Bloco | Entrega | Estado |
|---|---|---|
| **B0** | Destravar: o caso grande gera dossiê dentro do limite do container | ✅ 2026-08-27 |
| **B1** | A rede legível: mapa-índice numerado, ramo por ficha, legenda agrupada | ✅ 2026-08-27 |
| **B2** | O que falta do Caderno A: cronologia, cobertura, proveniência | ✅ 2026-08-27 |
| **B3** | Anexos + manifesto SHA-256 + ZIP (cadeia de custódia) | ✅ 2026-08-27 |
| **B4** | A leitura por IA — quatro papéis, contrato do §5 | ✅ 2026-08-27 |
| **B5** | Formatos: JSON/CSV de entidades, PNG cheio, DOCX, apresentação | ✅ 2026-08-28 |
| **B6** | Ligar no produto: rota, botão, fila, tela de download, gate e preço | ✅ 2026-08-28 |
| **B7** | Export do acervo fora da investigação: relatório por conta/período | ✅ 2026-08-28 |

## 3. B0 — destravar ✅

- Teto de área do `GrafoImagem` caiu de **40 MP para 4 MP**, e o supersampling passou a **ceder
  antes do teto**: traço serrilhado é defeito de acabamento, dossiê que não sai é defeito de
  produto.
- A escala passou a olhar os **dois lados** do quadro. Só pela largura, um quadro alto e estreito
  (4.120 × 10.583 no caso 20) gerava 20 MP que a página encolhia para 640 px de altura de qualquer
  jeito. Um teto intermediário de 12 MP só mudou quem estourava: virou o dompdf,
  `tried to allocate 48017761 bytes` em `Cpdf.php`, porque a imagem entra no PDF descomprimida.
- `imagescale` que falha não destrói mais a imagem grande antes de o método continuar desenhando
  nela.

| Caso 20 | Antes | Depois |
|---|---|---|
| `memory_limit=256M` | ❌ não gera | ✅ gera |
| Pico de memória | 322 MB | **112 MB** |
| Tempo total | 6,6 s | 5,5 s |
| Páginas | 26 | 29 (com as 14 figuras de ramo) |

⏳ **Falta do B0:** geração em fila com `memory_limit` próprio. Requisição HTTP não renderiza PDF
de 29 páginas — é o B6.

## 4. B1 — a rede como peça de leitura ✅

🔴 **Uma figura só não escala, e reduzir a escala não é resposta.** O que entrou:

- **Piso de legibilidade** (`GrafoImagem::PISO_PT = 6.0`): a figura do caso inteiro só é impressa
  se o título do card ainda sair com 6 pt no espaço que a página lhe dá. No caso 20 dava **2,1 pt**
  — e por isso ela era um borrão vendido como "a rede do caso".
  ⚠️ O piso mede os **dois lados**: só pela largura, o ramo da raiz passava (é estreito) e saía
  esmagado pela altura de 300 pt reservada na ficha.
- **Mapa-índice** (`GrafoImagem::mapa()`) — a rede inteira em miniatura, **sem rótulo nenhum**, com
  uma bolha numerada por documento. O número é o mesmo da tabela "Quem foi investigado" e da ficha:
  um índice só para o caso todo. A legenda diz, por escrito, que o mapa não se lê — ele localiza.
- **Ramo por ficha** (`GrafoImagem::ramo()`) — o documento e a vizinhança direta, recortados do
  quadro do usuário. Quando o recorte não alcança o piso (vizinhos em cantos opostos), o arranjo é
  recalculado em roda e a ficha **declara** que foi recalculado. A posição continua sendo a do
  usuário sempre que ela cabe (§6.2 da prospecção); o que não se admite é trocar em silêncio.
- **Legenda agrupada por origem × vínculo × confiança × fonte**, não por aresta. E a **pasta de
  folhas é atravessada**: "Telefones 6 números" não é origem de vínculo nenhum — quem afirma o
  telefone é o documento. Sem isso, o mesmo número saía duas vezes.

| Legenda no caso 20 | Antes | Depois |
|---|---|---|
| Linhas | 108, uma por aresta | 13 origens, agrupadas |
| Páginas | 5 | ~2 |
| O que se lê | `Vínculo não informado · Indício · Fonte Investigativa`, repetido | `SAMIRA — 35 vínculos: 17 matrículas (ONR), 5 e-mails, 4 telefones, 4 endereços, 4 sócios, administrador desde 16/12/2025` |

## 4.1 B2 — o Caderno A que faltava ✅

🔴 **Antes das seções novas, um defeito que só apareceu ao conferir número contra número: os tetos
do drawer estavam vazando para o papel.** A ficha da investigação 20 imprimia
`4 · BENS LOCALIZADOS 24` enquanto a capa do mesmo documento anunciava 47 bens — e nada no PDF
dizia que 23 tinham ficado de fora. `DossieDoNo::paraDocumento()` ganhou `comTetos: false`, que o
relatório usa: bens, processos, certidões e consultas saem inteiros. Agora as duas fichas do caso
somam **25 + 22 = 47**, o mesmo número da capa. Os tetos (`LIMITE_BENS = 24`, `LIMITE_PROCESSOS`,
`LIMITE_CERTIDOES`, `LIMITE_CONSULTAS`) continuam valendo para a tela, que é para onde foram
feitos.

| Seção nova | O que entrou |
|---|---|
| **Cronologia do caso** | Todos os fatos datados numa linha só, do mais antigo para o mais novo — 91 eventos no caso 20. Entrada em sociedade, distribuição de processo, movimentação por tier, certidão emitida, bem localizado. |
| **O que este levantamento NÃO alcança** | Por documento: base não consultada, o que ela responderia e o preço; e a lista do que já rodou, com data. |
| **Folha de proveniência** | Toda execução que sustenta o dossiê — data, protocolo `L<lote>-R<resultado>`, fontes do pedido, situação e custo rateado. |

🔴 **Fato e descoberta são colunas diferentes na cronologia.** `fato` é quando a coisa aconteceu no
mundo; `descoberta` é quando esta conta soube. Imprimir as duas como uma só faria data de consulta
parecer data de aquisição — num dossiê patrimonial, é a diferença entre um bem anterior à execução
e um bem adquirido depois dela.

🔴 **Execução que FALHOU é uma terceira categoria**, e a folha a imprime como tal. No caso 20 o INPI
voltou `erro`: não é achado ("não tem marca") nem lacuna de cobertura ("não procuramos"). É origem
procurada que não respondeu, e quem lê decide se manda de novo.

⚠️ **O tipo do alvo não pode ser chutado na cobertura.** `RecomendacoesBusca::paraAlvo()` procura as
execuções pela relação `cliente` OU `participante`, uma por chamada. O mesmo documento pode existir
nas duas, e passar só uma marcaria como "não consultada" uma fonte já paga — mentira cara, e
exatamente do tipo que a seção existe para evitar. O dossiê pergunta as duas vias e une o resultado.

⏳ **Falta do B2:** o sumário executivo próprio, com os achados ordenados por peso de execução. Hoje
o Caderno A abre com a faixa de números e a leitura assistida; o §5 da anatomia (achados ordenados)
ainda não tem seção.

Caso 20 depois do B2: **38 páginas**, 9,0 s, pico de 130 MB, 686 queries.

## 4.2 B3 — a cadeia de custódia ✅

`App\Services\Investigacao\DossiePacote` monta o `.zip`; `DossieExport::anexos()` monta o manifesto.
Caso 20: **6 anexos, 0 ausentes, pacote de 1,58 MB em 71 ms**.

```
dossie-samira-devecchi-daige-20.pdf   ← o relatório, com hash próprio
anexos/A-01…A-06                      ← os comprovantes originais
manifesto.json                        ← origem, tamanho e SHA-256 de cada peça
SHA256SUMS                            ← conferência por linha de comando
LEIA-ME.txt                           ← como conferir, e o que o hash não prova
```

Conferido de verdade, não prometido: `sha256sum -c SHA256SUMS` responde **OK nas 7 linhas**.

🔴 **O que o hash prova, e o que não prova** — está impresso no Caderno C e no LEIA-ME, porque a
confusão aqui é cara: o SHA-256 prova que o anexo é **byte a byte o que esta conta arquivou no dia
da consulta**. Não prova que o cartório o emitiu. Quem prova origem é o código de controle da
certidão, que a ficha já imprime.

🔴 **Anexo ausente continua no manifesto**, na lista `ausentes`, com o motivo. Removê-lo faria a
numeração do Caderno C pular sem explicação — e "o A-02 não está mais no acervo" é informação. A
verificação é do **disco**, não da flag do payload (há teste para o caso em que os dois discordam).

⚠️ O nome do arquivo `.zip` carrega o nome do investigado. É bom para achar o caso e é um vazamento
pequeno quando o pacote viaja por e-mail — decidir no B6, junto com a marca d'água do destinatário.

Três testes em `tests/Feature/Investigacao/DossiePacoteTest.php`.

## 5. B4 — o contrato da IA ✅

**Provedor: Gemini** (decisão do Felipe, 2026-08-27). `App\Services\Investigacao\LeituraAssistida`
chama `generativelanguage.googleapis.com` por `Http` — sem SDK, sem dependência nova, no mesmo
idioma do resto das integrações. Chave em `GEMINI_API_KEY`, config em `services.gemini`.

⚠️ **Modelo se escolhe medindo, não pela lista.** `GET /v1beta/models` devolve 39 modelos com
`generateContent`; o que a conta de fato atende é outra coisa (medido com a chave desta conta):

| Modelo | Ping "responda ok" |
|---|---|
| `gemini-3.6-flash` | **2 s** ✅ escolhido |
| `gemini-3.5-flash` | 6 s |
| `gemini-3.7-flash` | 78 s, depois `503 This model is currently experiencing high demand` |
| `gemini-3.1-pro-preview` | `429` |
| `gemini-flash-latest` | sem resposta em 90 s |
| `gemini-2.5-flash` | `404` (listado, não servido) |

Com `gemini-3.7-flash` o dossiê do caso 20 estourou o timeout de 180 s sem receber um byte. Com
`gemini-3.6-flash` e `thinkingLevel: low`, a leitura inteira sai em **~11 s** — o dossiê completo
passou de 5,5 s para **17,3 s**. `Http::retry(3, 4s)` cobre o 503/429 passageiro.

**A trava está implementada e testada, não prometida.** `conferirNumeros()` derruba o campo que
citar número que não existe no payload, e o bloco declara no papel o que foi recusado. Nove testes
em `tests/Feature/Investigacao/LeituraAssistidaTest.php`, incluindo:

- matrícula inventada num parágrafo correto → o parágrafo inteiro não é impresso;
- CPF mascarado completado → cai na mesma trava, sem precisar de regra própria;
- 🔴 **dinheiro conferido por VALOR, não por sequência.** `R$ 90.000,00` quebrado por não-dígito
  vira `90 · 000 · 00`, três pedaços curtos que passariam por qualquer conferência de sequência —
  e capital social inventado é o número que decide se vale a pena penhorar;
- ordinal de prosa ("3 empresas, 2 imóveis") não é citação e não pode derrubar texto certo;
- sem chave ou com o modelo fora do ar, o dossiê sai **inteiro**, só sem o bloco.

Primeira saída real (caso 20) conferida à mão contra a legenda: placas, matrículas, CNPJs e o
capital social batem, o CPF do sócio permaneceu mascarado (`***387.331**`), e as duas hipóteses
saíram com o "o que não afirma" preenchido. **A qualidade do texto não substitui a trava** — foi
uma amostra, não uma garantia.

### 5.1 O contrato (mantido)

Quatro papéis pedidos, todos aceitos: **sumário executivo**, **leitura da rede**, **próximos passos
de diligência**, **hipóteses e alertas**.

🔴 **A IA nunca é fonte.** O dossiê vende auditabilidade — cada fato com origem, data, confiança,
custo. Um modelo escrevendo conclusão dentro das fichas destrói exatamente isso. Invariantes:

1. **Escreve sobre o payload já montado**, nunca sobre o banco e nunca chamando fonte. Orçamento
   zero de chamada paga vale para a IA também (§5.1 da prospecção).
2. **Bloco próprio, carimbado** — "Leitura assistida por IA · não é fonte · gerada em <data> pelo
   modelo <id>". Fora das fichas, fora da folha de proveniência.
3. **Nenhum número que não esteja na tabela ao lado.** Valor, data, documento e identificador saem
   do payload; o modelo redige, não calcula.
4. **Máscara não se completa**, nem em prosa. CPF de sócio permanece mascarado.
5. **Hipótese é hipótese** — o bloco de alertas termina no que ele não afirma, como toda correlação
   (§5.7 da prospecção).
6. **O texto é revisável e removível** pelo usuário antes de exportar. Dossiê é peça que vai a
   juízo; ninguém assina texto de máquina sem ler.

⏳ **O que falta do B4:** o item 6 do contrato — o texto ainda não é revisável nem removível pelo
usuário antes de exportar. Hoje ele é gerado e impresso na mesma passada. Entra junto com a tela do
B6, que é onde o usuário vê o dossiê antes de baixar.

## 6. B5 — formatos, e o que cada um é ✅

Tudo dentro do mesmo `.zip`, tudo com SHA-256 no manifesto e no `SHA256SUMS`. Pacote do caso 20:
**1,93 MB, 1,06 s**, 13 arquivos conferindo em `sha256sum -c`.

| Formato | Para quem | Onde |
|---|---|---|
| **PDF** | a peça que anexa à petição | 39 páginas |
| **`apresentacao.pdf`** | a reunião | A4 **deitado**, 8 slides — `PdfReport::renderPaisagem()` |
| **`dados/entidades.csv` + `dados/vinculos.csv`** | i2 Analyst's Notebook, Maltego | `DossieDados`, via `CsvExport` |
| **`dados/grafo.json`** | quem consome por API | mesmas duas listas + os limites |
| **`rede-completa.png`** | a rede grande, fora da página | 1.652 × 5.448 px |
| **`.docx`** | advogado que cola na petição | `DossieDocx`, OOXML escrito à mão |
| **`anexos/` + `manifesto.json`** | cadeia de custódia | B3 |

🔴 **O CSV leva confiança e fonte em coluna própria, e o JSON leva os limites junto do dado.**
Exportar vínculo sem isso entrega, do outro lado, um grafo onde apontamento do ONR e registro da
Receita pesam igual — e o analista que importou não tem como saber. O `grafo.json` carrega um bloco
`limites` com as três frases que o produto nunca abre mão: indício não afirma titularidade, máscara
não vira identidade, ausência não é prova de inexistência.

🔴 **DOCX sem biblioteca.** Um `.docx` é um zip com quatro XMLs; o texto do dossiê é parágrafo e
tabela. Trazer PHPWord e as dependências dele custaria manutenção permanente por uma conveniência
de uma tarde. Duas armadilhas que o teste guarda: sem `word/_rels/document.xml.rels` o Word abre
sem estilo ou recusa o arquivo, e **caractere de controle não é escapável em XML 1.0** — ele
invalida o documento inteiro e o Word recusa sem dizer onde.

⚠️ **O `.docx` é editável, e é essa a intenção** — por isso o primeiro parágrafo dele avisa que a
peça de referência é o PDF. Um `.docx` alterado abre normalmente e não denuncia a alteração.

🔴 **O teto de memória do PNG é apertado por um motivo medido.** A imagem nasce depois do PDF, com
o payload inteiro vivo (~130 MB no caso 20). A 24 MP o processo morreu com
`Allowed memory size of 268435456 bytes exhausted` — e memória exaurida é **erro fatal**: o
`try/catch` do empacotador não pega, então não é um formato a menos no zip, é o pacote inteiro
perdido. Ficou em 9 MP.

⚠️ A apresentação é a única peça do sistema em paisagem. `PdfReport::render()` continua forçando
retrato; quem quiser deitar um relatório está resolvendo o problema errado.

Sete testes novos em `DossieFormatosTest` e `DossiePacoteTest`.

## 6.1 B6 — no produto ✅

O dossiê deixou de existir só por `php artisan dossie:spike`.

| Peça | Onde |
|---|---|
| Pedido persistido | `dossie_pedidos` + `App\Models\DossiePedido` |
| Fila | `App\Jobs\GerarDossieInvestigacaoJob` (`tries = 1`, `memory_limit` 768M próprio) |
| Preço e gate | `App\Services\Investigacao\DossiePedidoService` |
| Rotas | `POST /app/investigacao/{id}/dossie`, `GET …/{pedido}`, `GET …/{pedido}/baixar` |
| Botão | `#inv-dossie`, ao lado do "Exportar PNG" |
| Entrega | o `.zip` cai em `arquivos/{user}/` — aparece em Meus Arquivos, conta cota, dá para baixar de novo sem regerar |

Medido no worker real (fila `database`, não inline): pedido despachado → **39 páginas, 1,93 MB**;
com leitura assistida, 40.

🔴 **`tries = 1`, e a cobrança acontece no controller.** Job que cobra e é reexecutado cobra duas
vezes. Um pedido em aberto por investigação, também: dois cliques no botão gerariam dois arquivos
idênticos e duas cobranças, e a segunda seria indefensável.

🔴 **A marca d'água estava sendo removida pela fila, em silêncio.** `AppServiceProvider` decide o
estampa por um `View::composer` que lê `auth()->user()`; no worker não há sessão, o plano resolvia
`null`, o `in_array` dava falso — e o tier de entrada receberia o documento LIMPO, que é
exatamente o que a regra comercial global proíbe um controller de fazer. O payload agora carrega
`marcaDagua`, calculado a partir do dono da investigação. Sem dono identificável, estampa: errar
para o lado da marca custa um documento feio, errar para o outro entrega de graça o que o plano de
topo paga.

⚠️ **A armadilha do nome do plano virou teste.** O `codigo` do plano de topo é `enterprise` e o
rótulo dele é "Corporativo"; existe um `codigo = corporativo` cujo rótulo é "Escritório". Há um
teste para cada lado.

🔴 **A IA é opt-in por pedido**, numa segunda confirmação que diz o que ela é e o que ela não é —
é assim que o item 6 do contrato (§5) está cumprido hoje: o usuário escolhe antes, em vez de
revisar depois. A tela de revisão do texto continua pendente.

⚠️ **Operacional, e já mordeu duas vezes nesta sessão:** `bootstrap/cache` não é bind-mount. As
rotas novas não apareceram até `route:clear`, e a chave do Gemini não chega ao worker sem
`config:clear` **em cada container** (`app`, os três `worker`, `scheduler`). Feito em 2026-08-28.

⏳ Falta do B6: tela de acompanhamento fora do canvas (hoje o estado vive no botão), opções de
pedido (imagens de fachada estão fixas em `false`) e o destinatário no rodapé.

## 6.2 B7 — o acervo fora da investigação ✅

🔴 **Por que separado do dossiê.** O dossiê nasce de um quadro montado à mão no canvas. Um
escritório que nunca abriu o canvas também tem acervo — bens localizados por `/app/bens`, certidões
pedidas, processos monitorados, consultas pagas — e não tinha como levar isso para fora do sistema
em peça nenhuma. Antes disto, prestar contas do que foi gasto e do que foi achado era print de tela.

`App\Services\Investigacao\RelatorioAcervo`, dois recortes com o mesmo motor:

| Rota | O que entrega | Medido (conta 1, agosto/2026) |
|---|---|---|
| `GET app/bens/relatorio.pdf?de=&ate=` | o período: bens por alvo, certidões, processos e a folha de execuções | **11 páginas**, 80 execuções, 96 bens, 13 alvos, R$ 211,28 |
| `GET app/bens/relatorio.csv` | o mesmo período em planilha | 11,7 KB |
| `GET app/bens/{tipo}/{id}/relatorio.pdf` | a ficha completa de UM alvo | 4 páginas |

🔴 **A ficha do alvo reusa o parcial `_ficha` do dossiê e o `DossieDoNo` sem tetos.** Escrever uma
segunda montagem daria duas verdades sobre o mesmo documento — e a que ninguém olha é a que fica
errada.

🔴 **A folha de execuções vem inteira, sem teto.** É ela que sustenta o gasto impresso no topo:
cortada, o número da capa vira afirmação sem lastro. Pelo mesmo motivo o gasto soma só o que está
dentro da janela, e o rateio do lote que cobriu vários alvos entra dividido, com a linha declarando
que foi dividida.

⚠️ Janela padrão de 90 dias: relatório sem recorte traria a conta inteira e a primeira página já
sairia ilegível numa conta com meses de uso.

Cinco testes em `RelatorioAcervoTest`, incluindo o isolamento entre contas.

⏳ Falta: link para estes relatórios nas telas de `/app/bens` (hoje as rotas existem e nada aponta
para elas).

## 7. Invariantes herdadas

Valem todas as oito do §5 da prospecção e a §5.1 de LGPD. Repetidas as duas que o export mais
esquece: **orçamento zero de chamada paga** e **"não procuramos" ≠ "não achamos"**.
