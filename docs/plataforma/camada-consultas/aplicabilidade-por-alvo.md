---
status: em-andamento
atualizado: 2026-11-11
owner: Felipe / Claude
tags: [consultas, aplicabilidade, matriz, preco, pf-pj, requisitos-alternativos]
---

# Aplicabilidade por alvo — a matriz fonte × alvo

> **A unidade da decisão é a CÉLULA `(fonte, alvo)`, não o lote.** Uma fonte que não serve a um
> alvo não roda nele e não é cobrada nele — e isso não impede que ela rode nos outros, nem que os
> outros rodem as fontes que sobraram.
>
> Fonte única da decisão: `app/Services/Consultas/Aplicabilidade/AplicabilidadeMatriz.php`
> (monta) e `Matriz.php` (consulta o resultado).

## O defeito que existia

O carrinho de `/app/consultas` sempre foi uma matriz — N fontes marcadas × M alvos selecionados —
mas o sistema a colapsava num único sim/não global. Pior: colapsava de **três jeitos incompatíveis**,
dependendo da camada.

| Onde | O que fazia |
|---|---|
| `public/js/consulta-fontes.js` (`atualizarCompatibilidade`) | INTERSEÇÃO — `tipos.every(...)`. Fonte que não servia a todos os alvos era **desmarcada em silêncio** (`cb.checked = false`), e o aviso mandava o usuário "separar os alvos" na mão |
| `consulta-fontes.js` (`bloqueioTipoAlvo`) | direção inversa: com fonte marcada, o ALVO do tipo errado travava. Fonte→alvo e alvo→fonte chegavam a conjuntos diferentes — **a ordem dos cliques mudava o que dava para montar** |
| `ConsultaController::executarFontes` | 422 ALL-OR-NOTHING, quatro em fila: tipo de pessoa, `requisitos_alvo`, `requisitos_pf`, preço/venda bloqueada |
| `ConsultaController::reconsultaTudoPorFontes` | interseção outra vez, essa registrando `motivo` em `fontes_removidas` |

Consequência medida no catálogo (~48 fontes aceitam PJ, ~35 aceitam PF): **um CPF no meio de dez
CNPJs derrubava as fontes PJ-only de todo mundo.** O inverso era o que custava caro — fonte PF-only
(antecedentes, título eleitoral) ficava **inalcançável** enquanto houvesse um CNPJ no carrinho, e
sem erro nenhum na tela. O mesmo colapso valia para entrada: matrícula faltando em 1 alvo de 30
impedia os outros 29.

## Como funciona agora

`AplicabilidadeMatriz::montar($fontes, $alvos)` devolve uma `Matriz`. Cada célula é `aplicavel` ou
carrega um motivo, avaliados **nesta ordem** (a primeira que bate vence, e a ordem é o que faz a
mensagem ser útil — fonte fora do ar não é culpa do alvo):

| Motivo | Significado |
|---|---|
| `indisponivel` | fonte saiu do catálogo, está pausada por env ou caiu no breaker |
| `incompativel_tipo` | a fonte não aceita o documento deste alvo (CPF em fonte PJ-only e vice-versa) |
| `falta_dado` | `requisitos_alvo` / `requisitos_pf` que ESTE alvo não informou (o motivo nomeia o campo com o rótulo da tela) |
| `fora_de_cobertura` | a fonte não atende ESTE alvo e nenhuma espera muda isso — é mapa, não estado (lote 517) |
| `sem_preco` | cotação real falhou — vender pelo piso é cobrar um chute (lote 297) |
| `venda_bloqueada` | a origem já tem pedido vigente e recusaria com `620` FATURADO (lotes 298-300) |

`sem_preco` e `venda_bloqueada` **saem para a rede** (portal do ONR, pedido vigente na origem), por
isso só são consultados para as células que passaram nos testes locais.

### `falta_dado`: `requisitos_pf_alternativos`, o OU que a lista E não expressa (2026-09-21)

`camposFaltantes()` lia só `requisitos_alvo`/`requisitos_pf` — duas listas **E**: todo campo
listado é obrigatório. Isso quebra quando a ORIGEM aceita **qualquer um** de dois documentos —
RG × CIN, no `TjspDistribuicaoFonteBase`/`AntecedentesSpFonte`/`TjalDistribuicaoFonteBase`
(`SajDistribuicaoDiretaFonteBase::identidade()`). Como a lista não sabia expressar OU, `rg` e
`cin_expedicao` simplesmente não entravam nela — a matriz aprovava a célula sem os dois, cobrava,
e só o job (`Fonte::aplicavelPara()`, chamado depois de debitar) descobria a falta. Foi o lote 704
(2026-09-21): `certidao_tjsp_criminal` cobrou R$ 1,00 de um CPF sem RG nem CIN, caiu em
`nao_aplicavel` e estornou — sem prejuízo, mas o aviso deveria ter vindo ANTES do débito, na mesma
hora em que `falta_dado` já avisa matrícula/CAR/SQL faltando.

`config('advocacia.requisitos_pf_alternativos')` guarda, por fonte, uma **lista de grupos**
(cada grupo = campos que precisam vir TODOS juntos); `documentoIdentidadeSatisfeito()` aprova
quando PELO MENOS UM grupo está completo. Fonte sem entrada ali não ganha exigência nenhuma.

```
'certidao_tjsp_criminal' => [['rg'], ['cin_expedicao']],       // RG sozinho OU CIN sozinha
'antecedentes_sp'        => [['rg', 'rg_digito', 'rg_expedicao'], ['cin_expedicao']],
```

Chave sintética `documento_identidade_pf` (rótulo `RG (ou expedição da CIN)`) nomeia o grupo
inteiro na mensagem de exclusão, quando NENHUM ramo bate — nunca lista os campos soltos, que
lidos junto pareceriam um E.

**As duas outras pontas do mesmo requisito**, para não divergir da matriz (regra geral do arquivo):
- `consulta-fontes.js`: `documentoIdentidadeSatisfeito(alvo)` julga CADA fonte marcada pelo
  PRÓPRIO grupo (nunca a união — marcar TJSP + antecedentes_sp e preencher só `rg` satisfaz o
  TJSP mas não dispensa o RG completo do atestado). Sem isso o campo nem aparecia no formulário:
  o usuário preenchia gênero/mãe/nascimento, era cobrado, e só no card do resultado lia um pedido
  de RG que nunca viu na tela.
- Canvas de investigação (`InvestigacaoController`): o gate real é `Fonte::aplicavelPara()`, não
  uma lista — dinheiro nunca esteve em risco ali —, mas o card ficava **permanentemente**
  INDISPONÍVEL, porque RG/CIN nunca entravam em `requisitos_faltantes` e o preenchimento
  hipotético (`IDENTIDADE_PF_CONHECIVEL`) não os cobria. Corrigido junto: o hipotético passou a
  cobrir todo `requisitos_pf`/`requisitos_pf_alternativos` da fonte, com valor que sobrevive à
  validação de FORMA de cada campo (`genero` só aceita M/F/MASCULINO/FEMININO; `cin_expedicao`/
  `rg_expedicao` são parseados como data; `nacionalidade`/`estado_civil` do TJAL viram código por
  tabela — texto genérico "a informar" falhava nos três, medido via `aplicavelPara()` direto).

### `fora_de_cobertura`: a fonte responde sozinha, de graça

Quem implementa `Contracts\FonteCoberturaAlvo` sabe dizer, **sem chamada externa**, que este alvo
está fora do mapa dela. Roda em TODOS os modos, preview incluído, justamente porque não custa nada.

🔴 Veio do lote 517: a cliente comprou a `cnd_municipal` para um CNPJ de Maceió/AL. Nada quebrou e
nada foi cobrado — `aplicavelPara()` recusa dentro do job —, mas ela só descobriu na tela do
resultado, olhando uma célula vazia de um lote pelo qual esperou. O motivo já existia escrito; só
não chegava a tempo de mudar a decisão de compra.

Por que um motivo próprio, e não `indisponivel` ou `falta_dado`: o conselho ao comprador é outro.
`indisponivel` volta sozinho, `falta_dado` o usuário resolve digitando — aqui não há o que aguardar
nem o que preencher, e a mensagem tem de dizer o que sobra (as outras esferas seguem cobrindo).

⚠️ **`null` quando NÃO DÁ para saber** (município ainda desconhecido, alvo sintético do preview).
"Não sei" nunca vira aviso: alarme falso na etapa 3 tira da venda uma consulta que teria rodado,
estrago maior que o silêncio que o contrato veio consertar.

⚠️ E é por isso que `calcularCustoFontes` relê **UF/município do CADASTRO** quando o usuário não
digitou nenhum (`escopoDeCadastroDosAlvos`, o mesmo fallback que o `executarFontes` já fazia):
ninguém digita o município da sede, ele vem da Receita. Sem essa perna a matriz julgava um alvo sem
cidade, a fonte respondia "não sei" e o aviso nunca aparecia.

### 🔴 A porta NÃO pergunta `aplicavelPara()` — e foi o que a API da LM pagou (2026-11-11)

A matriz julga a célula por `requisitos_alvo`, `FonteRecusaDefinitiva` e `FonteCoberturaAlvo`.
**`Fonte::aplicavelPara()` não entra nessa conta** (fora dos dois ramos da CND estadual): ele é a
autoridade FINAL, dentro do `ProcessarConsultaJob`, com o alvo já enriquecido. Fonte que exija um
campo só ali passa a porta, é debitada, e morre inaplicável no lote.

Medido na integração da LM Corretora: `certidao_tjmg_civel`/`criminal` exigem comarca em
`aplicavelPara()` e não declaravam nenhum dos três gates. Seis chamadas (#1105, #1106, #1111–#1114)
entraram com `202`, R$ 0,33 debitados em cada, zero protocolo no tribunal — e o `/v1/orcamento`
tinha dito `disponivel: true` no segundo anterior, porque orçamento e execução leem a MESMA matriz.
O fechamento estornou tudo; o que não se estorna é o integrador lendo "Não se aplica" seis vezes sem
saber que faltava `comarca_id`.

Conserto: `CertidaoTjmgFonte` passou a implementar `FonteCoberturaAlvo`, e a recusa saiu de graça na
porta (`602`, `billable: false`, sem lote). **Só no canal API**, de propósito: na tela a comarca se
escolhe em "Onde consultar", e aquele bloco só é desenhado para fonte MARCADA
(`EscopoConsulta::campos`) — recusar antes da escolha esconderia o card de quem ainda ia preencher o
campo, que é o alarme falso que o contrato manda evitar. Na API não existe segundo momento: o
payload é tudo o que haverá, e nenhuma fonte grátis roda antes para preencher o município
(`fontesExecutaveisPara(modoApi: true)`), então ali "não sei" é "nunca vou saber".

⚠️ **O `foraDeCobertura` do TJMG julga a COMARCA e só ela.** O alvo do `OrcamentoController` não
carrega `nome` por construção (`CamposDeAlvo::PROPRIOS`, porque lá o nome alimenta o cadastro do
alvo — que o orçamento não cria): devolver `aplicavelPara()` inteiro faria TODO orçamento do TJMG
sair `disponivel: false`, inclusive o do pedido que a execução aceitaria. O `nome` tem porta
própria, `obrigatorio_pf` no parâmetro da spec.

🔴 **Auditoria das 29 APIs abertas (11/11): o TJMG era o único caso.** Toda outra fonte com
`aplicavelPara()` próprio já declara `requisitos_alvo` (`uf`, `car`, `imovel_*`), um contrato de
recusa, ou cai no ramo dedicado da `cnd_estadual`. A exceção que sobra é a `cnd_municipal_direta`,
cuja cobertura (Piumhi/MG) é decidida por município: ela não foi mexida porque nenhuma chamada
chegou a passar por lá, e o conserto é o mesmo quando passar.

### Três chamadores, três `Modo`

A mesma pergunta é feita em momentos com informação e orçamento diferentes. `Modo` nomeia isso, em
vez de deixar cada chamador reinventar a regra — que é o defeito original.

| `Modo` | Quem | Julga entrada faltando | Sai para a rede |
|---|---|---|---|
| `EXECUCAO` | `executarFontes` — o dinheiro sai agora | ✅ | ✅ |
| `PREVIEW` | `calcularCustoFontes` — a cada clique de checkbox | ❌ | ❌ |
| `OFERTA` | `LoteRelatorio`. Até 2026-10-14 também `reconsultaTudoPorFontes` (render da página do lote); o "Consultar novamente" passou a abrir a tela de consulta — ver [reconsulta-manual-por-fonte.md](reconsulta-manual-por-fonte.md) | ✅ | ❌ |

`PREVIEW` não julga entrada porque a pergunta ainda não tem resposta (e o contexto de preço não
carrega identidade PF de propósito — minimização, LGPD art. 6º III); reprovar ali faria o preview
mostrar MENOS do que o débito cobra. `OFERTA` julga entrada — reofertar uma fonte que voltaria
INDISPONÍVEL é prometer o que não se entrega — mas **não** consulta a rede: abrir um lote não pode
disparar cotação em terceiro. A rede é paga depois, no `EXECUCAO`, quando o usuário confirma.

O comportamento parcial **não inventa conceito**: é o mesmo que o motor já dá a uma fonte
INDISPONÍVEL — não roda e não cobra. Mudou só o escopo da decisão.

### Chave AUSENTE ≠ chave vazia

`camposFaltantes()` só reprova um campo que **existe na chave do alvo e está em branco**. Chave
ausente é "ninguém perguntou" e não julga nada. É o que permite a mesma matriz servir execução e
preview sem um modo especial: o alvo de `montarAlvo()` declara todas as chaves (mesmo vazias),
enquanto o contexto do preview traz só o que precifica — identidade PF não trafega num preview que
dispara a cada clique de checkbox (minimização, LGPD art. 6º III).

### O preview não recusa entrada pela metade

`calcularCustoFontes` chama `montar(..., exigirEntradaCompleta: false)`: ali recorta-se por TIPO,
não por entrada. Matrícula pela metade ainda é pergunta em aberto, e a resposta certa é o piso
declarado (`preco_estimado: true`, "a partir de") — não a fonte sumir da conta enquanto o usuário
digita. Quem recusa a venda é o `executarFontes`, com a entrada já final e o dinheiro saindo.

## Efeitos no fluxo de execução

- **`somenteFontes` por alvo.** O canal já existia no `ProcessarConsultaJob` (nasceu para o retry
  escopado), então executar por célula não pediu estrutura nova.
  🔴 **E reusar o canal custou um furo (corrigido em 2026-09-16).** O job usava `somenteFontes !== null`
  como procuração para "isto é um reteste de pendência" e, por isso, deixava de carimbar INDISPONÍVEL
  nas fontes fora do ar. Quando o recorte por alvo passou a preencher o mesmo campo, o lote AVULSO —
  pago adiantado — herdou o silêncio: a fonte sumia sem bloco, sem `_fontes_meta` e sem estorno
  (lotes #653/#658). Quem responde isso agora é `ProcessarConsultaJob::$retesteDePendencia`, passada
  só pelo `ConsultaCnpjPendenciaHandler`. **Campo reusado precisa de pergunta própria** — o canal é o
  mesmo, a intenção não é.
- ⚠️ **`cadastro` sobrevive ao recorte.** O cadastral grátis é auto-injetado em PJ por
  `atributosDe()` e **nunca está na seleção do usuário**; `CatalogoFontesAvulsas::fontesExecutaveisPara()`
  o recoloca. Sem isso o recorte matava a consulta que traz razão social, UF e data de início para
  as fontes seguintes do mesmo alvo.
  ⚠️ **E sobrevive ao BREAKER desde 2026-09-16**, pelo mesmo motivo: ele é insumo, não produto.
  Derrubá-lo derruba com ele as ~41 fontes PJ que decidem `aplicavelPara()` por UF, município ou data
  de início — medido nos lotes #653/#658, onde `bcb_valores_receber`, `ceat_trt` e `cnd_municipal`
  saíram `nao_aplicavel` por falta de dado que a minhareceita entrega de graça. Regra e limites em
  [`saude-fontes.md`](saude-fontes.md).
  🔴 **A DISPENSA do cadastral é da seleção inteira, não da presença de uma chave (2026-11-04).**
  A regra lia "tem CND estadual na lista?" e, com isso, uma fonte dispensável derrubava o cadastral
  das OUTRAS do mesmo pedido: `cnd_estadual` + `ceat_trt` rodava sem o município da sede, e era o
  desfecho dos lotes #653/#658 entrando pela porta de trás — com a agravante de a `cnd_federal`
  perder o indicador matriz/filial da RFB e cair no palpite pela ordem do CNPJ (`620` faturado).
  Na TELA isso quase não aparecia, porque `CndEstadualMultiUf::grupos()` fatia o lote por UF antes
  e manda as "outras" num grupo próprio; quem chamava com a seleção inteira era `LoteRelatorio` e a
  reconsulta. Hoje a pergunta mora em `CatalogoFontesAvulsas::dispensaCadastral()` — **um lugar
  só**, consumido pelas três respostas que precisam concordar (`atributosDe`, `etapasDe`,
  `fontesExecutaveisPara`), senão o strip do SSE promete um passo que ninguém roda. Dispensável é a
  CND Estadual (a UF vem do seletor multi-UF, obrigatório) e, na API, o que `api.dispensa_cadastro`
  declara; e **quem está declarado em `config/dados_receita.php` nunca dispensa**, mesmo constando
  nessas listas — a lista medida é a fonte única, não uma segunda lista à mão.
  🔴 **E desde 2026-11-06 a pergunta é MEDIDA, não uma lista de dispensáveis (regra nova).** Das 306
  fontes PJ do catálogo, **130 não leem nada** do cadastro; em 90 dias, **185 dos 266 lotes** que o
  rodaram não precisavam de campo nenhum dele. `dispensaCadastral()` passou a perguntar *alguém
  nesta seleção lê o cadastro?*, com duas listas medidas e guardadas por teste
  (`DispensaCadastralTest`): `dados_receita.fontes` (município/endereço/abertura, as do selo) e
  `dados_receita.tambem_leem` (as 45 que dependem só de razão social ou UF — insumo real, sem selo
  por decisão de produto). Três desfechos, e são diferentes de propósito:
  **(a)** alguém lê → o cadastral entra, como sempre;
  **(b)** ninguém lê e o canal é a **API** → dispensa, porque lá não existe card de situação para
  justificar a chamada: é só latência numa fonte que o integrador não pediu (e, no modo API,
  dependência só de UF também não conta, porque a spec exige o parâmetro na requisição);
  **(c)** ninguém lê, é a **TELA** e o **alvo não é o assunto** da consulta
  (`dados_receita.alvo_nao_e_assunto`: telefone, e-mail, placa, nome e, desde 2026-11-06,
  **matrícula**) → dispensa, porque ali o card descreveria outra pessoa ou outra coisa — foi o lote
  #1081, com situação cadastral, QSA e regime do CNPJ do escritório na linha do CPF da titular de um
  telefone, e foram os lotes #971/#1060, em que o card falava do escritório do usuário ao lado da
  matrícula de um imóvel de terceiro. Nas duas de registro de imóveis o alvo é **veículo**: a
  consulta é endereçada por `imovel_matricula`+`imovel_cartorio`+`imovel_municipio`+`imovel_uf` e o
  assunto é o imóvel; a API já as dispensava desde 2026-10-16 (`api.dispensa_cadastro`, lote #976) e
  a tela passou a ler igual.
  Na tela, para as demais fontes, o cadastral **continua**: ele é grátis e rende o card de situação,
  que é produto. E quem **marcou** `cadastro` na seleção nunca dispensa — ali ele é o que se compra.
  Efeito medido sobre os 266 lotes de 90 dias: 44 dispensariam (19 já eram cobertos pela regra
  antiga e rodaram só por serem anteriores a ela), 222 seguem rodando.
  🔴 **Os 222 foram auditados um a um em 2026-11-06, e nenhum era bug:** 60 usam o dado como insumo,
  119 mostram o card do terceiro investigado (produto grátis coerente), 10 são o usuário consultando
  a própria empresa de propósito, 31 são alvo avulso digitado na hora — sem `cliente_id`, com o
  documento no `_alvo_contexto`, e o cadastral descrevendo exatamente esse CNPJ (conferido nos lotes
  #724 e #946). Sobravam **2** incoerentes, os da matrícula, fechados pela ampliação de (c). A
  garantia de fundo: `ConcluirTelefoneDireto` é o único ponto do sistema que reescreve a identidade
  de uma linha de `consulta_resultados` — os outros escritores de `alvo_documento` são outras
  tabelas (`CertidaoPedido`, `Certidao`, `ConsultaPendencia`) —, então não existe um segundo #1081
  trocando o assunto do card por baixo.
- **Preço = soma das células.** `precificar($matriz->fontesDe($alvo), …)` por alvo. Efeito aceito:
  `kitPara()` exige match EXATO do conjunto, então alvo que perdeu uma fonte **perde o desconto do
  kit** e paga a soma cheia do que sobrou — mesma regra já aplicada aos kits do monitoramento.
- **Alvo com zero células sai do lote:** não vira job, não conta em `total_participantes`, não é
  cobrado. Volta nomeado em `alvos_ignorados`.
- **`consulta_lotes.fontes_selecionadas` guarda o que EXECUTA**, não o que foi marcado. Quem lê
  depois (relatório, `esperadasDoPlano`, reconsulta) a usa como "as fontes deste lote"; guardar ali
  uma fonte que não rodou em alvo nenhum faria a tela cobrá-la eternamente como pendente.
- **Trilha por alvo:** `consulta_resultados.resultado_dados._fontes_excluidas`, gravada por
  `PersistenciaCnpj::gravarFontesExcluidas()`. É a diferença entre "não se aplica a este CPF" e
  "falhou". Sem migration — convive com `_alvo_contexto` sob o prefixo `_`, e chave de fonte nunca
  começa com underscore.

## Contrato de resposta

`POST /app/consulta/nova/fontes/executar` e `/calcular-custo` devolvem, além do que já devolviam:

| Campo | O quê |
|---|---|
| `fontes_resumo` | por fonte marcada: `aplicaveis`, `total`, `motivos`, `detalhes` — é o `Certidão X · 8 de 11 alvos` da tela |
| `exclusoes_por_alvo` | `chave do alvo → chave da fonte → {motivo, detalhe, campos}` (só no `executar`) |
| `alvos_ignorados` | alvos que não executam nada, nomeados (só no `executar`) |
| `fontes_sem_preco` / `fontes_bloqueadas` | preservados do contrato anterior, agora derivados de `Matriz::chavesPorMotivo()` |

Matriz inteiramente vazia continua sendo **422** — aí não há o que vender —, com o motivo por fonte
no corpo.

## Fases

- [x] **F0.1** `AplicabilidadeMatriz` + `Matriz`, e `requisitosPfDe`/`requisitosAlvoDe` por fonte
- [x] **F0.2** `executarFontes` por célula (`somenteFontes`, alvo sem célula fora do lote)
- [x] **F0.3** preço = soma das células, nos dois endpoints
- [x] **F0.4** trilha `_fontes_excluidas` por alvo
- [x] **F0.5** UI: fim do desmarcar em silêncio, contagem por card, aviso reescrito e
      `bloqueioTipoAlvo` → `avisoTipoAlvo`
- [x] **F0.6** `reconsultaTudoPorFontes` lendo a mesma matriz — a última regra paralela morreu

## O que a tela faz agora (F0.5)

`public/js/consulta-fontes.js`:

- **`fonteAceitaAlvos` usa `some`, não `every`.** Era o `every` que fazia uma fonte sumir da vitrine
  por causa de um alvo de outro tipo.
- **Só desmarca quem não roda em NENHUM alvo.** Cobertura parcial permanece marcada; cobertura zero
  trava e sai, porque aí não há o que vender (é o mesmo veredito do servidor).
- **`.fonte-opt-cobertura`** no card: `Roda em 8 de 11 alvos`, âmbar `#b45309`, com o motivo no
  `title`. Só aparece quando a cobertura é parcial.
  ⚠️ **A linha paga a própria altura encurtando a descrição de 2 para 1 linha.** O card é coluna
  flex com `min-height` e `overflow:hidden`; sem a troca, quem era esmagado era o **rótulo do grupo**
  no topo (`CERTIDÕES JUDICIAIS`), que não tem `flex-shrink:0`. Foi visto no primeiro render desta
  feature e corrigido antes de entregar. O clamp é inline no blade, então só outro inline o vence.
- **`bloqueioTipoAlvo` → `avisoTipoAlvo`:** informa, não trava. Enquanto travava, o resultado
  dependia da ORDEM dos cliques — marcar a fonte antes do alvo bloqueava o alvo; marcar o alvo antes
  da fonte desmarcava a fonte. Dois caminhos, dois conjuntos, nenhum aviso de que havia diferença.
- **Kit some só quando NENHUMA das suas consultas alcança os alvos** (era `every`).
- **Aviso do topo reescrito:** de "N consultas foram desmarcadas" / "separe os alvos" para
  "N das consultas marcadas não atendem todos os alvos: cada uma roda só onde couber, e você paga
  apenas o que rodar".
- **Revisão (etapa 3):** conta `8 de 11 consultas` por alvo em vez do tamanho do carrinho, e nomeia
  o alvo que não roda nada ("não será consultado nem cobrado") — que é justamente o que o servidor
  tira do lote.
- **`montarAlvosPayload` manda `tipo_pessoa` por alvo**, sem o qual o preview não sabe recortar.

## Trava por tipo de documento na etapa 1 (2026-09-06)

Até aqui a regra tinha **uma direção só**. Marcar uma consulta só-CPF filtrava a lista de alvos da
etapa 2 (`sincronizarFiltroTipoPorFontes` põe o filtro em `PF`), mas nada impedia de montar na
etapa 1 uma seleção com metade das consultas sem alvo possível — o usuário só descobria depois, com
o card dizendo `Falta um alvo CNPJ`.

**Agora a seleção que alcança um único documento apaga e tira o clique dos cards do outro.** Vale
para o card de consulta e para o card de KIT; o kit **misto** nunca trava, porque tem trabalho a
fazer nos dois. O rótulo `Só CNPJ` no rodapé do card diz o motivo, e o `title` diz como sair.

```
tipoUnicoBrutoDaSelecao()  = PF | PJ | null   (o que as consultas marcadas alcançam)
tipoUnicoDaSelecao()       = null se o escape estiver ligado, senão o bruto
travadaPorTipo             = tipoUnico !== null && !cb.checked
                             && operacionais.indexOf(tipoUnico) === -1
```

🔴 **Uma conta só para as duas direções.** O filtro da lista de alvos e a trava dos cards leem
`tipoUnicoDaSelecao()`. Antes o filtro tinha a conta própria (`aceitaPf && !aceitaPj ? ...`), e duas
cópias é como a tela chega a discordar de si mesma sobre a mesma seleção.

🔴 **`!cb.checked` no critério, sempre.** Card marcado do outro tipo faria `tipoUnico` virar `null`
por construção — mas se algum dia deixar de fazer, o usuário fica com uma consulta marcada que ele
não consegue desmarcar. É o mesmo beco que fez `semTrabalho` parar de desabilitar na F0.5.

### O escape, e por que ele não é acabamento

O lote **misto** (CPF do sócio + CNPJ da empresa, cada consulta rodando no seu alvo) é caso real do
vertical advocacia, e foi para ele que esta matriz nasceu em 2026-08-17. Travar sem saída devolveria
exatamente o `every` que ela veio matar, numa superfície nova.

A faixa `#catalogo-trava-tipo`, acima do catálogo, tem **três** estados:

| Estado | Faixa | Botão |
|---|---|---|
| Seleção alcança os dois documentos | some | — |
| Um tipo só, trava ligada | `Consultas de CNPJ travadas pela sua seleção` + quantas | `também vou consultar CNPJ` |
| Escape ligado | `Consultando CPF e CNPJ no mesmo lote` | `voltar a travar em CPF` |

O terceiro estado existe porque sem ele o escape era irreversível dentro da mesma seleção: quem
clicasse por engano só destravaria esvaziando o carrinho. E o escape **é declaração deste lote** —
`travaTipoLiberada` volta a `false` quando a seleção esvazia, senão a próxima nasceria destravada
por causa de um clique já esquecido.

⚠️ **A trava é da TELA.** Quem impede a cobrança do par impossível continua sendo a matriz no
servidor (`Matriz::INCOMPATIVEL_TIPO` — a célula não roda e não é cobrada). Trocar uma coisa pela
outra ao mexer aqui é o risco que `tests/Feature/Advocacia/TravaTipoDocumentoVitrineTest.php`
vigia no último caso.

## O selo "Receita" no card (2026-09-17)

A consulta que depende do cadastro do CNPJ **não pergunta nada na tela**. Se o cadastro do alvo
estiver vazio, o motor busca de graça na minhareceita antes de rodar; se nem lá houver o dado, a
fonte sai INDISPONÍVEL e o usuário só descobre depois de esperar o lote — foi o desfecho dos lotes
#653 e #658. O selo antecipa isso no cabeçalho do card, ao lado da tarja de documentos aceitos:

```
┌──────────────────────────────────────────┐
│ ┌──────┐                  ( Disponível ) │
│ │ CEAT │      [🏛 Receita] [CPF e CNPJ]  │
│ └──────┘                                 │
```

- 🔴 **A UF ficou FORA do selo (2026-11-04, decisão do dono do produto).** Ela tem campo na tela:
  "Onde consultar" oferece a UF em todo alvo, e a CND Estadual exige a seleção de estados no
  seletor multi-UF antes de deixar comprar. Enquanto a UF viajava dentro do grupo `municipio`
  (`['uf', 'municipio', 'codigo_municipal']` na sonda), **toda fonte que dependia só dela** era
  medida como dependente do MUNICÍPIO e ganhava um selo que nomeava o campo errado — e nas duas
  CNDs estaduais o selo ainda prometia uma busca que o motor não faz: com `cnd_estadual` ou
  `cnd_estadual_propria` na seleção, `CatalogoFontesAvulsas::fontesExecutaveisPara()` **dispensa o
  cadastral**. Saíram 7 chaves (`cnd_estadual`, `cnd_estadual_direta_mg`, `certidao_mpt`,
  `jucesp_completa`, `jucesp_simplificada`, `pesquisa_previa_bens`, `sintegra`) e a frase do grupo
  virou "do município da sede". Quem depende de MUNICÍPIO continua marcado — ali o campo é
  opcional na tela e a busca grátis acontece de verdade.
- 🔴 **A sonda do teste precisa de credencial de solicitante FALSA.** O `app-test` não tem
  credencial de serviço (camada 1 da guarda de emolumento), então TJSP, TJSC e as de 2º grau
  respondiam `aplicavelPara() = false` no teste e `true` em produção: a medição declarava obsoleto
  o selo de quatro cards que dependem de município de verdade. O `beforeEach` injeta
  `consultas.govbr.login_*` e `advocacia.email_solicitante` de teste — só config, nada chega à
  origem. Sem isso o teste fica vermelho sem regressão por trás.
- ✅ **Conferido na tela em 2026-11-04**, pela receita headless (render interno como admin +
  Chrome da imagem do RPA), nos **dois temas e dois viewports** (1440 e 390): 28 selos na vitrine,
  todos com a frase nova, e nenhum em card de UF — a `certidao_mpt`, que perdeu o selo, fica ao
  lado da CEAT, que mantém, sem buraco no cabeçalho nem quebra de altura. Contraste do selo medido
  no `getComputedStyle`: **8,3:1** no claro (`#374151` sobre `#E5E7EB`) e **7,7:1** no escuro
  (`#C7D2D9` sobre `#2C3943`), rótulo em 14px nos dois.
- **A lista é MEDIDA, não opinada.** `config/dados_receita.php` mapeia `chave => grupos`
  (`municipio` · `endereco` · `abertura`), e o `DadosDaReceitaCoberturaTest` remove cada grupo do
  alvo e pergunta `aplicavelPara()`. Fonte nova que passe a depender e não seja declarada **quebra
  o teste** — mesmo contrato de `config/orgaos.php` com o `MarcaOrgaoCoberturaTest`. São **33**
  hoje (2026-11-04: entraram os 5 do TJBA, os 2 CEAT diretos e os 3 TJSP diretos, que dependiam
  sem declarar; saíram `certidao_tjrs_folha_corrida` e `certidao_tjrs_criminal`, hoje só PF, e as
  7 de UF acima),
  e a guarda já se provou: as duas do caminho direto do TJRJ (`certidao_tjrj_civel` e `_falencia`) nasceram horas depois da lista e o teste as apanhou
  antes de irem à vitrine sem selo.
- **Razão social fica de fora de propósito.** Outras ~19 fontes dependem só dela (certidões do
  TJSP, TJAL, MPSP, TRF3, IBAMA, OFAC, ONU), mas o alvo quase sempre já a tem — digitada ou
  importada do XML/EFD. Ali a busca raramente acontece, e um selo em metade da vitrine deixa de ser
  lido. Por isso o `nome` está presente em todas as sondas do teste: quem só depende dele não entra.
- ⚠️ **A sonda usa `comarca` VAZIA**, que é como ela chega na prática. Com comarca preenchida as
  certidões do TJMG se satisfazem com ela e a dependência do município sumiria da medição — ficaria
  sem selo justamente o card de quem não preencheu.
- **No cabeçalho, não no rodapé.** O rodapé mostra UM chip por peso (2026-09-17), e um aviso informativo
  cairia no `+N` justamente nas fontes mais carregadas (certificado, LGPD, preço de repasse). O
  cabeçalho já é a zona do que ENTRA na consulta.
- **Cor em TOKEN, nunca em hex** — é o que faz o selo seguir o tema sem uma segunda regra em
  `dark-theme.css`. A primeira versão usava `surface-muted`/`border-soft` e media **1,05:1**
  (claro) e **1,09:1** (escuro) contra o fundo do card: o texto era legível, mas o chip não tinha
  FORMA e lia como texto solto ao lado da tarja sólida de documentos. Um degrau acima
  (`--ui-surface-strong` + `--ui-border`) leva a 1,24:1 e 1,35:1, com o texto em 8,3:1 e 8,7:1.
- **O card subiu para 256px de altura mínima** (2026-09-17) — e o número precisa ficar acima do
  CONTEÚDO, não só do piso antigo. 🔴 A primeira tentativa foi 216px → 232px e **ninguém viu
  diferença**: medido em 158 cards, o conteúdo já deixava 146 deles com 227–229px, então o piso
  quase não mandava e 232 somou 3 a 5px. Com 256 o card fica ~30px mais alto de verdade e a grade
  sai **uniforme nos quatro viewports** (256-256 em 1440/1280/1024/390, contra 216-229 e 216-248
  antes). O espaço extra cai entre a descrição e o rodapé, que é `mt-auto`, e é ele que paga os 2px
  da borda do selo.
- Medido em chromium headless nos quatro viewports (1440/1280/1024/390) e nos DOIS temas: **zero
  truncamento** do rótulo de documentos, com card de até 194px.
- 🔴 **Arquivo de config NOVO exige `php artisan config:cache`** em produção. O `bootstrap/cache/`
  não é montado, então enquanto o cache não for refeito `config('dados_receita.fontes')` volta
  VAZIO e o selo não aparece em card nenhum — sem erro, sem log.

## "Consultar novamente" (F0.6)

`reconsultaTudoPorFontes` era o quarto lugar a responder a pergunta por conta própria, e respondia
por **interseção**: bastava um alvo do lote não aceitar a fonte para ela sair da oferta de TODOS. Num
lote misto isso zerava a oferta inteira e o botão "Consultar novamente" simplesmente não aparecia.

Agora monta a matriz em `Modo::OFERTA` sobre o `_alvo_contexto` persistido de cada alvo:

- fonte de cobertura **parcial continua oferecida** (roda onde couber; o `executarFontes` cobra só isso);
- só a que não roda em alvo NENHUM sai, nomeada em `fontes_removidas`;
- **alvo** que não roda nada também sai da oferta — refazer com ele dentro inflaria a contagem sem consultar ninguém;
- preço somado por alvo usando a linha daquele alvo, como o débito;
- ⚠️ **o motivo agora usa o vocabulário da matriz** (`falta_dado`, `incompativel_tipo`). O mapa de
  `lote.blade.php` aceita os nomes antigos (`sem_entrada`, `incompativel`) como apelido; motivo não
  mapeado imprime a chave crua para o usuário, e há teste cobrindo isso.
- 🔴 **Ganho de correção:** a oferta passou a julgar também `requisitos_pf`. A regra antiga só olhava
  `requisitos_alvo`, então reofertava fonte PF (antecedentes, quitação) sem a identidade que ela
  exige — o usuário pagava e recebia INDISPONÍVEL.

## Pendências conhecidas

- O rótulo de cobertura no card conta apenas o recorte por TIPO — é o mesmo que o preview precifica.
  Entrada faltando continua sendo cobrada pela UI de pendências da etapa 2, não por este rótulo.
- `RetryConsultaService` tem o próprio `sem_entrada` para a lista de retentativas. É outro produtor,
  não foi unificado: se um dia ele também passar a ler a matriz, o vocabulário fecha.

## Log

- **2026-11-11** — 🔴 **A porta da API não perguntava `aplicavelPara()`, e seis certidões do TJMG
  foram debitadas sem protocolo** (seção acima). `CertidaoTjmgFonte` virou `FonteCoberturaAlvo` (só
  no canal API), o `nome` ganhou `obrigatorio_pf` na spec e o bloco de `nao_aplicavel` passou a
  repetir o `_motivo` em vez de "Não foi possível consultar o TJMG agora" — que descrevia uma
  tentativa inexistente e escondia a única informação acionável. Auditadas as 29 APIs abertas: era o
  único caso, com a `cnd_municipal_direta` como próximo da fila.
- **2026-11-06** — 🔴 **A consulta cadastral grátis passou a ser MEDIDA, e a auditoria provou que o
  resto é coerente** (seção "a pergunta é MEDIDA" acima). Partiu do lote #1081, em que a linha do
  CPF da titular de um telefone exibia situação cadastral, QSA de 212 sócios e regime do CNPJ do
  escritório: `ConcluirTelefoneDireto` troca a identidade da linha depois de a cadastral do
  solicitante já estar gravada nela. Três frentes no mesmo dia: a quarentena do payload
  (`PayloadSolicitanteTelefone`, 4 linhas de produção corrigidas); a troca da lista à mão de
  dispensáveis por duas listas medidas e guardadas por teste (`dados_receita.tambem_leem`, 45
  entradas; `alvo_nao_e_assunto`), que tira 44 dos 266 lotes de 90 dias; e a auditoria um a um dos
  222 que seguem rodando — 60 insumo, 119 card do terceiro investigado, 10 da própria empresa de
  propósito, 31 de alvo avulso digitado na hora, **nenhum bug**. Os 2 incoerentes que restaram eram
  as duas de registro de imóveis, e a decisão do Felipe foi dispensá-las também na tela: ali o alvo
  é veículo, o assunto é o imóvel. Provado que não há um segundo #1081: `ConcluirTelefoneDireto` é o
  único escritor que reescreve a identidade de uma linha de `consulta_resultados`.

- **2026-09-21** — **`requisitos_pf_alternativos`: o OU exclusivo (RG × CIN) que `falta_dado` não
  sabia expressar** (seção acima). Achado no lote 704 (`certidao_tjsp_criminal` cobrou e estornou
  um CPF sem RG nem CIN). Cobre as 3 famílias com o mesmo padrão — TJSP (revenda + direta), TJAL,
  `antecedentes_sp` — e as duas outras pontas que liam a mesma pergunta sem o grupo:
  `consulta-fontes.js` (o campo agora aparece no modal, com nota "RG OU CIN — não precisa dos
  dois") e o canvas de investigação, onde o card saiu de INDISPONÍVEL permanente (o preenchimento
  hipotético do painel ganhou valor por campo, não só presença — `genero`, datas e os códigos de
  nacionalidade/estado civil do TJAL exigem forma, não só não-vazio). `ParametrosConsulta` também
  passou a listar os campos do grupo, para a tela "Consultado com" não ficar muda. 9 testes novos
  (`DocumentoIdentidadePfAlternativoTest`, mais casos em `CamposAlvoNoFormularioTest`,
  `TjalDistribuicaoFonteTest` e `CanvasInvestigacaoTest`).

- **2026-09-17** — **Selo revisto para os dois temas, e card ~30px mais alto.** O selo media 1,05:1
  contra o card — legível, mas sem forma de chip. Subiu para `surface-strong`+`border` (1,24:1
  claro, 1,35:1 escuro) e recuperou o contorno. A altura mínima foi a **256px** depois que 232px
  se mostrou invisível: o conteúdo já dava 227–229px, e piso abaixo dele não muda a tela.

- **2026-09-17** — **Selo "Receita" no cabeçalho do card** (seção acima): as 24 consultas que
  dependem de município/UF, endereço ou data de abertura passam a dizê-lo ANTES da compra. Lista
  medida e guardada por teste; 13 asserções novas mais a conferência em chromium headless
  (truncamento e altura A/B). Continuação direta dos lotes #653/#658.

- **2026-09-16** — **O recorte por alvo deixou de calar a fonte fora do ar.** `somenteFontes` servia de
  procuração para "reteste de pendência" no `ProcessarConsultaJob`; desde a F0.2 ele também é a linha
  da matriz, e o lote avulso perdeu carimbo e estorno junto. Pergunta agora explícita
  (`$retesteDePendencia`). No mesmo passo, o `cadastro` passou a atravessar o breaker por ser insumo
  gratuito. Ver as duas notas em "Efeitos no fluxo de execução".

- **2026-09-06** — **Trava por tipo de documento na etapa 1** (seção acima). A regra ganhou a
  segunda direção: seleção de um tipo só apaga e desabilita os cards (consulta e kit) do outro, com
  escape de um clique para o lote misto e rótulo `Só CNPJ` no card. O filtro da lista de alvos passou
  a ler a mesma `tipoUnicoDaSelecao()` em vez da conta própria. 8 testes novos.

- **2026-08-18** — 🔴 **Correção de regressão da F0: a etapa 2 não desenhava mais nada.** O corpo do
  chip do alvo em `renderSelecionados` continuava lendo duas variáveis soltas (`requisitos`,
  `requisitosAlvo`) que a F0 aposentou ao trocar a união global pelo `requisitosDoAlvo(alvo)` —
  nenhuma das duas existia no arquivo. A primeira volta do `CAMPOS_ALVO.forEach` estourava
  `ReferenceError`, então o formulário de dados do alvo sumia E `atualizarResumo`/`renderRevisao`
  (que rodam depois dela no `sincronizar`) nunca eram alcançados: o botão Continuar ficava travado
  sem motivo na tela e a etapa 3 era inalcançável. As duas listas agora nascem POR ALVO dentro do
  loop, separadas por `CHAVES_CAMPO_ALVO`. Regressão coberta por `eslint no-undef` sobre
  `public/js/consulta-fontes.js` (4 erros antes, 0 depois) e por render em chromium headless.
- **2026-08-18** — Expandir o alvo mostra **só o campo obrigatório**. A ficha PF tem 13 campos e
  nenhuma seleção pede os 13; o resto recolheu atrás de "Preencher outros dados da pessoa (N,
  opcional)", com o estado no alvo (`opcionaisAbertos`) porque o chip é recriado a cada
  `sincronizar`. O aviso "complete os campos com *" passou a nascer colado nos obrigatórios.
- **2026-08-17** — F0.1 a F0.6. A decisão de aplicabilidade deixou de existir em quatro lugares e
  passou a ter um dono. 728 testes verdes em `tests/Feature/{Advocacia,Consultas}`; suíte completa
  4472 verdes (2 vermelhos pré-existentes, em landing e `/app/planos`). Vitrine renderizada em
  chromium headless antes da entrega — foi assim que o rótulo do grupo esmagado apareceu.
