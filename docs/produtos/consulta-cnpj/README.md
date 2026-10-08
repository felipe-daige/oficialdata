---
status: concluido
atualizado: 2026-10-01
owner: OficialData
tags: [produtos, consulta-cnpj]
---

# Compliance / Consulta CNPJ

- [x] 2026-10-01 — Consultas reúne Nova consulta / Histórico / Monitoramento em abas; histórico sai da linha da sidebar.

> 🔴 **Corrigido em 2026-08-15 — este README tinha a realidade invertida.** Dizia que as rotas
> canônicas usam o prefixo `/app/compliance/*` e que `/app/consultas/*` era só compatibilidade. O
> `route:list` prova o oposto: **`/app/compliance/*` não existe** (zero rotas), e são
> `/app/consulta/painel` e `/app/consulta/nova` que estão registradas como Closure com o nome
> sufixado `.legado`. Também contava 9 fontes incluindo CGU e CNJ — a escada fiscal tem 6 pagas, e
> `cnj_improbidade` não existe no registry.

Regularidade fiscal de pessoa jurídica. Estado medido em **2026-08-15**.

- Piloto "consulta pelo alvo" (etapa 1, só admin): [fluxo-por-alvo.md](fluxo-por-alvo.md).

- [x] 2026-09-06 — Remover a última consulta selecionada na etapa 2 limpa os documentos selecionados e retorna automaticamente à etapa 1 (catálogo).

- [x] 2026-09-06 — Corrigido corte de “Pessoa física” acima do nome nos cards: altura mínima com crescimento pelo conteúdo e categoria sem compressão ou truncamento.

- [x] 2026-09-06 — Rodapé de ações aparece somente com fonte selecionada; resumo, orientação e botão de continuar maiores. Desmarcar a última fonte oculta a barra.

## Resultado da consulta — interface (2026-09-07)

- [x] Leitura imediata por fonte: resultado em destaque mesmo recolhido, resumo e datas de apoio; comprovante e autenticidade agrupados em ações compactas.

- [x] 2026-09-22 — “Conferir autenticidade” abre o endereço HTTP(S) fornecido pela fonte em nova aba, como botão ao lado dos dados da certidão. Endereço inválido permanece como texto.

- [x] Redesign de `/app/consulta/lote/{id}`: identificação em destaque, leitura rápida e sinalizações ao lado dos dados essenciais; respostas e comprovantes em uma seção própria.
- Exportar acompanha o cabeçalho dos resultados. Nova consulta, reconsulta e monitoramento ficam em “Próximos passos”, depois das fichas. As ações somem com o resultado durante um retry.
- **Todo alvo** abre o resultado completo, com a primeira fonte já expandida (desde 2026-09-28; antes só lote de um alvo — no lote 785, de 2 alvos, as fichas nasciam fechadas). A ficha pode ser recolhida. Lotes mantêm o status por alvo no cabeçalho e a paginação existente. A ficha única dispensa a grade de certidões duplicada antes das respostas completas.
- Com mais de três fontes, “Ir para uma fonte” abre o cartão correspondente dentro da própria ficha e leva o foco para ele. Navegação de Meus Arquivos e estados de falha, pendência e estorno permanecem disponíveis.
- O painel de movimentação fiscal só aparece quando há dados no acervo para o alvo.
- Estilos restritos à tela, usando tokens dos temas claro/escuro; nomes das fontes quebram linha, texto mínimo de 14 px e controles responsivos.
- Partials: `_resultado-card`, `_resultado-estilos`, `_resultado-acoes` e `_resultado-exportar` em `resources/views/autenticado/consulta/partials/`.

Validação: build Vite concluído; 75 testes / 383 assertions nas suítes de detalhe, resultado em foco, exportação, reconsulta, pendências e relacionamento fiscal. Preview Blade com dados sintéticos no Chromium em 1440, 390 e 320 px, incluindo tema escuro: sem overflow horizontal; exportador, abertura/recolhimento da ficha e navegação/foco por fonte verificados, sem erros de JavaScript.

## Rotas

| Papel | URI | Observação |
|---|---|---|
| **Entrada canônica** | `/app/consultas` | `ConsultaController@fontesIndex`, nome `app.consulta.nova`. É o que a sidebar linka |
| Histórico | `/app/consulta/historico` | |
| Lote | `/app/consulta/lote/{id}` | + `/resultados`, `/status`, `/baixar`, `/retry`, `/retry/pendentes` |
| Legado | `/app/consulta/painel`, `/app/consulta/nova` | Closure, nome sufixado `.legado`. Não linkar em doc novo |

Os cards da entrada canônica usam marcas institucionais hospedadas localmente, resolvidas por
`config/orgaos.php`. Fonte multi-origem ou sem ativo confiável mantém o monograma da categoria;
a tela nunca busca favicon de terceiro em runtime. No mobile, o catálogo pagina 6 cards por vez,
mantém os cards em altura natural, transforma categorias em faixa horizontal e usa navegação
`Anterior · página atual · Próxima`; a barra da trilha respeita a safe area e reorganiza ações sem
alterar o estado dos checkboxes fora da página.

Os cards vendáveis têm uma régua superior na cor da categoria e ganham elevação, borda navy e
realce da marca no hover; teclado recebe o mesmo foco e `prefers-reduced-motion` elimina o
movimento. Esfera e categoria vivem em painéis rotulados equivalentes, com controles de 40 px no
desktop e 44 px no celular, contagem encapsulada, seleção pastel navy e rolagem horizontal sem
barra visível.

**Catálogo e trilha vivem em partials** — `consulta/partials/_catalogo-fontes.blade.php` e
`_trilha-etapas.blade.php` —, com comportamento em `public/js/catalogo-fontes.js` e
`public/js/trilha-etapas.js`, os dois carregados pelo **layout** e não pela view: a navegação SPA
anexa `<script src>` como tag async e a ordem entre dois scripts de view não é determinística. Os
ids da trilha derivam de um `prefixo` (`etapa`). Eram compartilhados com a vitrine do monitoramento
até a **F2 (2026-08-17)**, que fundiu as duas telas — histórico:
[`monitoramento-continuo/README.md`](monitoramento-continuo/README.md).

**A etapa 3 é "Revisão e frequência"** (F2, 2026-08-17): além do preço, ela pergunta com que
frequência a seleção repete. `Apenas uma vez` é o default; qualquer outra resposta faz o MESMO POST
cobrar a consulta de hoje e criar a assinatura de monitoramento, com o segundo número
(`depois R$ Y a cada N dias`) ao lado do total. O que não pode ser monitorado roda hoje e fica de
fora da assinatura, **nomeado** — nunca descartado em silêncio. Do resultado do lote sai
**"Monitorar esta seleção"**, que traz fontes, alvos e frequência de volta para cá
(`/app/consultas?fonte=…&alvo=…&frequencia=mensal`).

### Novo CPF/CNPJ sem redigitar o nome (2026-09-05)

Ao clicar em **Consultar novo CNPJ**, o modal consulta automaticamente a ficha pública gratuita
da Minha Receita e preenche a razão social. Falha ou ausência de dado não bloqueia: o campo
continua editável para preenchimento manual. O endpoint `POST /app/consulta/nova/alvo/prefill`
não cria alvo e não debita saldo.

Para **CPF**, o carregamento automático só relê a identidade privada já conhecida pela própria
conta. Se ainda não houver nome, oferece — sem executar — a busca `investigativa_cpf` com o preço
vigente do catálogo, inclusive R$ 0 quando incluída no plano. A chamada externa só acontece após
clique explícito em **Buscar nome e dados básicos** e exige a finalidade LGPD.

Se a mesma fonte estiver marcada no lote, a resposta já comprada é reaproveitada: um token opaco,
preso à conta + CPF + aba, mantém a ficha completa no servidor, zera essa fonte no preview e no
débito e deixa o job normalizar, persistir e arquivar o resultado sem falar novamente com o
provedor. Token expirado, adulterado, de outra aba ou já ligado a outro lote é recusado antes do
débito. A descoberta continua rotulada como base agregada privada, sem fé pública.

O modal mostra spinner e estado textual no prefill gratuito, na descoberta paga, no cadastro do
alvo e no disparo do lote. Durante a chamada paga, fechar/cancelar fica bloqueado e o resultado é
preservado por CPF na aba, evitando perder uma resposta já cobrada. Uma resposta atrasada nunca
sobrescreve nome que o usuário começou a digitar. No servidor, a trava é por conta + CPF (não pela
chave idempotente da requisição), com releitura do perfil dentro da trava; as duas rotas têm
throttles separados. Se o token curto expirar, a execução não debita: a tela remove o abatimento,
recalcula o total e exige novo clique consciente.

## Fontes da escada fiscal (contador)

Escopo **fixo** — fonte nova vai para o catálogo à la carte do vertical advocacia, não para cá.
Todas conferidas com `pronta() === true` em 2026-08-15:

| Fonte | Chave | Origem |
|---|---|---|
| Cadastral (grátis) | `cadastro` | minhareceita.org |
| CND Federal | `cnd_federal` | `receita-federal/pgfn` — **ou `cnd_federal_direta`, robô próprio, R$ 0** (ver abaixo) |
| CND Estadual | `cnd_estadual` | `sefaz/certidao-debitos` |
| CND Municipal | `cnd_municipal` | `pref/{uf}/{cidade}/cnd` |
| CRF FGTS | `crf_fgts` | `caixa/regularidade` |
| CNDT | `cndt` | `tribunal/tst/cndt` |
| SINTEGRA | `sintegra` | `sintegra/unificada` |

**CGU CNC e CNJ Improbidade saíram desta escada em 2026-07-07.** `cgu_cnc` voltou a existir como
classe, mas pelo vertical **advocacia** — não é deste produto. `cnj_improbidade` não existe em
lugar nenhum.

Persistência em `consulta_lotes` + `consulta_resultados`. O motor é compartilhado e está em
[`../../plataforma/camada-consultas/`](../../plataforma/camada-consultas/README.md).

## Escopo da consulta: esfera e UF

Duas perguntas que a vitrine não respondia, e que vieram da mesma crítica: o catálogo tinha 85
fontes organizadas só por assunto, e **onde** a consulta era feita saía do cadastro do alvo.

### Painel de espera também nas entregas por e-mail (2026-08-31)

O painel de acompanhamento (contador, barra e trilha de marcos) existia para as fontes de **dado**
em fila — matrícula de cartório e prévia do ONR. As **certidões** ficavam com o banner âmbar
*"Pedido em andamento — aguardando emissão"* e nada mais: nenhuma data, nenhuma barra. Isso incluía
a espera mais longa do produto, a certidão florestal do IEF, de **30 dias**.

Duas mudanças:

- **O enganche saiu de `blocoFonteDados()` para o laço de `blocos()`**, que é por onde TODA fonte
  passa. `blocoCertidao()` não recebe o `ConsultaResultado` (só o id), e a próxima etapa vive em
  `certidao_pedidos` — por isso o painel nunca chegava às certidões.
- **Terceira variante do painel: `acompanhamentoEntregaEmail()`**, para `FonteEntregaEmail` (CJF e
  florestal). Espera em dias corridos: não há expediente para pausar o relógio nem conferência paga
  para racionar.

🔴 **O gate é o `status_consulta = 'EM_EMISSAO'` do bloco, e ele NÃO vem da base** — cada fonte o
grava no próprio `mapearSucesso()`. A florestal não gravava: o painel nunca aparecia em produção
(bug achado no pedido real #18, 2026-08-31) **e** `ConsultaResultado::temDocumentoEmEmissao()` dava
`false`, então o lote se carimbava "Sucesso" verde sobre um documento a 30 dias dali. Como segunda
porta, o badge **"Em andamento"** também liga o painel — sem isso, quem já estava esperando quando a
tela mudou ficaria com o card mudo até o fim do pedido.

🔴 **A previsão sai do PEDIDO (`proxima_verificacao_em`), não de `hoje + prazo`.** É o mesmo instante
em que o sweep desiste e estorna, e ele **anda** quando o operador protocola. Recalcular na tela
faria o card prometer uma data e o motor devolver o dinheiro em outra.

A trilha fica: `Pedido recebido` → `Protocolado no IEF-MG` (só quando existe protocolo do órgão — o
`AS-…` é da nossa fila e não vai para a tela) → `Prazo do IEF-MG`. **Prazo e devolução são o mesmo
instante** nesta trilha, então são UMA etapa; duas linhas com a mesma data leem como bug.

O painel deixou de falar só cartorês: `expediente_label` vazio esconde "Cartório aberto/fechado" e a
nota do relógio pausado (numa caixa de e-mail não há expediente, e o prazo em dias corridos não
pausa); o selo do próximo marco virou **"próximo"** em vez de "agora" (numa espera de 30 dias ele
carimbava de "agora" uma data a três semanas); e "o cartório passou do prazo" virou
"o prazo {{do IEF-MG}} passou". A mensagem da fonte parou de repetir "em até 30 dias" — o card já dá
a data, que é a informação melhor — e a frase "você não perde o valor" só aparece **sem** painel,
porque com ele a mesma promessa vem com data na trilha.

### Busca digitada: o índice invisível e o erro de digitação (2026-08-31)

O catálogo passou de ~85 para **112 fontes**, e o nome de cada card é o que o **órgão** deu:
"CEAT — Ações Trabalhistas", "SIGEF", "CENPROT", "BCB". Quem procura digita outra coisa —
o **problema** ("processo trabalhista"), o **objeto** ("carro", "fazenda"), o **apelido**
("dinheiro esquecido") — ou digita certo e erra uma letra. Enquanto o índice era
nome + descrição + categoria, a busca só servia a quem já sabia o nome da fonte, e quem já sabe o
nome não precisa de busca.

**O que entra no `data-busca` de cada card** (`_catalogo-fontes.blade.php`), tudo invisível na tela:

| Campo | Por que |
|---|---|
| nome · descrição · categoria · chave · esfera | o que já havia |
| **órgão por extenso** (`orgao_nome`) | o card mostra a sigla; quem procura digita "receita federal", "polícia civil", "meio ambiente" (que só existe no nome da SEMAD) |
| **UF de escopo** (`uf_escopo`) | "MG" e "SP" viram filtro geográfico digitado |
| **sinônimos** (`config('advocacia.busca_sinonimos')`) | as ~90 entradas de vocabulário do cliente: `carro` → veicular, `fazenda` → SIGEF/CAR/ITR, `dinheiro esquecido` → BCB, `lista suja` → CEIS/trabalho escravo |
| cobertura (só CND Municipal) | achar a fonte pelo nome da cidade |

**Sigla de até 2 letras casa por PALAVRA INTEIRA.** Como substring, `sp` batia em 85 dos 112 cards
(SPU, "responsável", "despesa") — um terço do catálogo é o mesmo que resposta nenhuma. Hoje `sp`
devolve 23, `mg` 9, `rj` 4. De 3 letras para cima o substring volta a valer, que é o que faz
`trabalh` achar "trabalhista".

**Erro de digitação cai num segundo passe, e só quando o primeiro devolveu ZERO.** Distância de
edição com corte (1 erro até 6 letras, 2 acima; nenhum abaixo de 4), rodada sobre as palavras do
índice: `jucep` acha JUCESP, `florestral` acha a florestal, `cetesp` acha a CETESB. Aproximar
sempre encheria o resultado de vizinhos de quem digitou certo — medido: `protesto` exato devolve 3
cards e aproximado devolveria 18. Quando o segundo passe salva a busca, a tela **diz**
(`#consulta-filtro-aproximado`): *"Nada exato para 'jucep' — mostrando o que mais se parece."*
Sem esse aviso, trazer JUCESP para quem digitou "jucep" lê como bug.

Guardas: `tests/Feature/Advocacia/BuscaCatalogoTest.php` — o índice carrega órgão/UF/sinônimo, todo
sinônimo aponta para fonte existente, o segundo passe segue condicionado ao zero, e nenhuma fonte
pronta ficou fora de categoria.

### Filtro de esfera (faixa de botões, acima das categorias)

Faixa de chips `#catalogo-esferas` em `_catalogo-fontes.blade.php`, aplicada por
`public/js/catalogo-fontes.js` sobre o `data-esfera` de cada card. Categoria responde
*"que assunto?"*; esfera responde *"quem manda nisso?"* — que é como um dossiê é montado, já que
federal, estadual e municipal são certidões independentes.

Mesmo contrato dos chips de categoria: o valor escolhido vive num `<input type="hidden">`
(`#consulta-filtro-esfera`, o id que o filtro lê) e o clique no chip já ativo volta para "Todas".
Nasceu `<select>` e virou botão porque a lista fechada escondia **quantas fontes cada esfera tem** —
o número é o que faz o usuário escolher. Por isso o chip carrega contagem viva, e a contagem de um
eixo despreza só o próprio filtro: a da esfera respeita a categoria escolhida, e vice-versa (os dois
se **combinam** — `Federais` + `Certidões judiciais` é seleção válida e frequente).

> 🔴 **As duas faixas não podem ler como uma fila só de botões.** Emendadas, "Federais" e
> "Certidões judiciais" parecem alternativas do mesmo conjunto, quando são eixos que se cruzam.
> Três marcas independentes as separam: **rótulo** à esquerda (`ESFERA` / `CATEGORIA`), **painel
> branco** em volta da esfera (a divisória de 1px em `gray-200` sobre o `gray-50` da faixa
> simplesmente sumia) e **forma do botão** — pílula na esfera, retângulo na categoria. O botão de
> limpar da esfera diz "Todas as esferas", não "Todas": dois botões azuis idênticos empilhados não
> dizem qual eixo cada um zera.

Fonte única: [`App\Support\EsferaFonte`](../../../app/Support/EsferaFonte.php) sobre o mapa
`config('advocacia.esferas')`. São 5 valores: as 3 esferas da federação mais `cartorio` (registro
público delegado — protesto, matrícula) e `internacional` (OFAC, ONU, ICIJ), que não são governo
brasileiro e mentiriam em qualquer um dos outros baldes.

> 🔴 **O mapa é explícito, nunca derivado do slug.** A SPU atende em `sefaz/spu/...` e é federal
> (Secretaria de Patrimônio da União): derivar por prefixo a poria como estadual. `EsferaFonteTest`
> trava a cobertura das 85 chaves — fonte nova sem esfera quebra o teste, não a tela.
>
Disponibilidade e compatibilidade com CPF/CNPJ continuam explícitas em cada card, mas não reduzem
mais o catálogo por filtros próprios. A busca textual e os recortes de esfera e categoria são os
controles de descoberta da grade.

### UF e município escolhidos pelo usuário

Antes, a UF vinha só de `participantes.uf` / `clientes.uf`, tratando *"onde a empresa é"* e *"onde eu
quero consultar"* como a mesma coisa. Consequências reais:

- empresa de SP não conseguia pedir a **CND Estadual do RJ**, onde ela opera — cenário normal de
  due diligence, em que a contraparte fatura fora da sede;
- as certidões de **TJ estadual** gateiam por UF em `aplicavelPara()`, então a do TJRJ era
  inalcançável para qualquer alvo não fluminense, inclusive quando é no Rio que corre o processo;
- o **CEAT** muda de TRT pelo MUNICÍPIO (capital paulista é TRT2, interior é TRT15).

Agora o card do alvo (etapa 2) mostra **UF da consulta** e **Município da consulta** quando alguma
fonte marcada honra escopo territorial, pré-preenchidos com o cadastro e editáveis. Em branco vale o
cadastro — quem não mexe tem o comportamento de antes.

| Peça | Onde |
|---|---|
| Quem honra escopo | `config('advocacia.fontes_por_uf')` e `fontes_por_municipio` |
| Resolução e precedência | [`App\Support\EscopoConsulta`](../../../app/Support/EscopoConsulta.php) |
| Chega ao card | `data-escopo-territorial` no checkbox (via `CatalogoFontesAvulsas::grupos()`) |
| Desenho do campo | `CAMPOS_ALVO` em `public/js/consulta-fontes.js` (vale para CPF **e** CNPJ) |
| Select igual ao input | regra `.auth-ui select` em `resources/css/app.css` (não há mais helper em JS) |
| Aplicação no lote | `ConsultaController::executarFontes` → `montarAlvo` |

> 🔴 **A escolha vence o cadastro** (`EscopoConsulta::resolver`). A precedência era a inversa, e
> como todo PJ consultado ganha UF de cadastro na consulta cadastral grátis, um seletor que
> perdesse para o cadastro seria letra morta em produção.
>
> 🔴 **E até 2026-09-17 ela ERA letra morta — no job.** A precedência acima acontecia no
> controller, mas o `ProcessarConsultaJob` roda o cadastral grátis como primeira fonte de todo lote
> de CNPJ e reescrevia `uf` e `municipio` com o endereço da Receita, sem saber de onde tinham vindo.
> O teste do controller não pegava porque captura o alvo no despacho, antes do job. Hoje o alvo
> carrega `_escopo_escolhido` (`EscopoConsulta::CHAVE_ESCOLHIDOS`, gravado pela tela e pela API
> pública) e o job só aplica a Receita no que o usuário **não** escolheu — e não cola o município da
> Receita numa UF escolhida diferente. Guardado por `EscopoEscolhidoSobreviveReceitaTest`, que roda o
> job de verdade.
>
> `data-escopo-territorial` é separado de `data-requisitos-*` de propósito: escopo **desenha campo,
> não cria obrigação** — não leva asterisco e não trava o Executar. A exceção é o MPT, que exige a
> UF por `requisitos_pf` e continua marcando o campo com `*`.
>
> **Exceção desde 2026-09-24 (lote 748): município obrigatório onde a fonte não roda sem ele.**
> `EscopoConsulta::MUNICIPIO_OBRIGATORIO` — CND Municipal em qualquer UF, CEAT (e CEAT digital) só
> em SP (TRT2 × TRT15). Chega ao checkbox como `data-municipio-obrigatorio` e o `requisitosDoAlvo`
> do JS o soma aos requisitos: asterisco, card aberto e Executar travado até escolher. O campo
> "Município da consulta" deixou de ser texto livre: é o mesmo painel de escolha do município do
> cartório (`montarPainelMunicipio`), alimentado pela lista do IBGE
> (`App\Support\MunicipiosIbge`, arquivo estático `resources/data/municipios-ibge.json`, rota
> `GET /app/consulta/nova/fontes/municipios?uf=`). O `executarFontes` devolve 422 para município
> escolhido que não existe na UF e grava a grafia do IBGE; o município que veio do CADASTRO passa
> como está, porque a Receita grava nomes antigos ("MOJI MIRIM"). Quando o cadastro do alvo não
> tinha município, o escolhido é gravado nele (com a UF, se faltava) para a próxima consulta já vir
> preenchida — só preenche lacuna, nunca sobrescreve, e não cola município de outra UF num cadastro
> que já tem UF. Guardado por `MunicipioDaConsultaTest` e `MunicipiosIbgeTest`.
>
> `uf` **saiu da lista de campos só-PF** (era "UF domicílio") e virou campo de alvo; desenhá-la nos
> dois lugares faria o mesmo input aparecer duas vezes no card de um CPF.

> ⚠️ **O `<select>` do card não é dimensionado aqui.** Quem manda é o bloco "Controles
> autenticados" de `resources/css/app.css`: desde 2026-08-20 ele SOLTA o select que declara o
> próprio `py-*` + tamanho de fonte (o caso destes campos, `px-2 py-1.5 text-[12px]`, iguais aos
> inputs vizinhos) e desenha a seta com `appearance: none` em toda a área autenticada. Antes, a
> regra forçava 40px/14px/500 contra os 32px/12px/400 dos inputs ao lado e a "UF da consulta"
> — única linha quando a Pesquisa Prévia de bens é a fonte marcada — destoava sozinha. O helper
> `alinharSelectComInputs()` que remendava isso no JS **foi removido**: campo novo não precisa de
> nada além de nascer com as MESMAS utilities dos inputs da linha. Regra e medições:
> [`docs/plataforma/design-system/README.md`](../../plataforma/design-system/README.md).

O preview de preço (`calcularCustoFontes` → `contextoDePreco`) carrega os mesmos dois campos, com a
mesma validação do executar: sigla inexistente ou município com dígito é 422 antes de qualquer
débito, porque erro de grafia chega ao provedor e volta **faturado**. A aplicabilidade real por UF
continua sendo avaliada no `ProcessarConsultaJob`, com estorno — a matriz do preview não chama
`aplicavelPara()`, e isso não mudou.

Testes: `tests/Feature/Advocacia/EsferaFonteTest.php`,
`EscopoConsultaEscolhidoTest.php`, `FiltroEsferaVitrineTest.php` e
`tests/Feature/Consultas/EscopoEscolhidoSobreviveReceitaTest.php` (o job).

### Ficha dos parâmetros do alvo (etapa 2)

O card do alvo abre com **"Dados enviados nas consultas"**: o documento (parâmetro de toda fonte)
mais os campos que as fontes marcadas **exigem** daquele alvo. Vale para CPF e CNPJ, e aparece
antes da ficha cadastral — inclusive enquanto o GET da ficha ainda está no ar, porque quem decide
se dá para executar é essa lista, não o cadastro.

A lista sai de `requisitosDoAlvo` em `public/js/consulta-fontes.js` — a **mesma** que trava o botão
Executar. Ficha e gate divergindo é o beco sem saída de sempre: a tela cobra um campo que não
mostra, ou mostra um que ninguém pede. Campo em branco não some da ficha; vira **"Falta preencher"**
em âmbar (`#b45309`), porque a ausência é o que segura a execução. Cada linha nomeia as consultas
que pedem o campo, para o usuário saber o que perde se preferir desmarcar a fonte a preencher.

> 🔴 **Só os obrigatórios.** Campo opcional em branco não vira parâmetro de chamada nenhuma —
> listá-lo aqui faria a ficha anunciar um dado que não é enviado. O escopo territorial fica de fora
> pelo mesmo motivo (em branco vale o cadastro, ver seção acima) e só entra quando alguma fonte de
> fato o exige — o MPT pede a UF, e aí ele já chega por `requisitos_pf`.

| Peça | Onde |
|---|---|
| Monta o cartão | `montarParametrosAlvo()` em `public/js/consulta-fontes.js` |
| Rótulo do campo | `rotuloCampo()` lendo `CAMPOS_ALVO` + `CAMPOS_PF` (espelho de `advocacia.rotulos_campos`) |
| Quem exige o campo | `fontesQuePedem()`, a partir de `data-requisitos-alvo` / `data-requisitos-pf` |
| Repintura ao digitar | `blocosParametros` + a varredura no fim de `atualizarResumo()` |

`CAMPOS_PF` subiu para o escopo do módulo nesta entrega: quem desenha os inputs e quem nomeia o
campo na ficha leem a MESMA lista. Digitar um requisito **não** passa por `renderSelecionados` (ele
recria o DOM e o foco pularia no meio da digitação), então a ficha se repinta sozinha pelo registro
`blocosParametros` — medido: o foco fica no input.

### Nome e CPF confirmados na ficha PF

Ao preencher os dados reais de um CPF na etapa 2, o usuário pode sincronizar o **nome confirmado**
com a ficha principal do Cliente ou Participante selecionado. A opção aparece apenas quando o nome
digitado diverge do cadastro, vem marcada e mostra explicitamente o valor anterior e o novo. Data de
nascimento, filiação, UF e título continuam somente no perfil privado por CPF; não são copiados para
campos cadastrais que não têm esse contrato.

O **CPF não entra nesse autosave**. O link “CPF incorreto? Corrigir cadastro” abre uma confirmação
separada, valida os dígitos e só permite alterar um alvo que nasceu no modal avulso
(`origem_ref.fonte=consulta_alvo_avulso`) e ainda não possui consulta, certidão, monitoramento,
documento fiscal ou outro histórico. Havendo histórico, a tela manda adicionar o CPF correto como
novo alvo — resultados antigos nunca são transferidos para outra identidade. A correção também
recusa CPF já existente na conta e nunca reaproveita nascimento/filiação guardados para o documento
anterior.

## Produto

| Doc | Conteúdo |
|---|---|
| [`product-spec.md`](product-spec.md) | Spec consolidada do produto: 9 fontes, slugs, status de integração, faixas comerciais |
| [`dashboard.md`](dashboard.md) | Home dedicada de Compliance com KPIs, últimos lotes, últimos resultados e rollout das fontes |
| [`webhook-canonico.md`](../../_arquivo/specs-concluidas/webhook-canonico.md) | Webhook CNPJ canônico por escopo (participante × cliente) — concluído 2026-05-02 |
| [`aba-clientes-cnpj-proprio.md`](aba-clientes-cnpj-proprio.md) | Aba Clientes seleciona apenas o próprio CNPJ — concluído 2026-05-02 |
| [`parecer-regime-atual.md`](parecer-regime-atual.md) | Parecer fiscal mostra apenas o regime atual (sem `historico_simples`) — concluído 2026-05-02 |
| [`fix-consulta-escopo-cliente-2026-05-17.md`](../../_arquivo/specs-concluidas/fix-consulta-escopo-cliente-2026-05-17.md) | ✅ **Corrigido (2026-05-17)** — escopo cliente resolve via participante espelho (cobra ×cliente, não ×carteira). 11 testes verdes. Roda na camada Laravel (pós-cutover 2026-06-07). |
| [`../../plataforma/camada-consultas/regime-estimado.md`](../../plataforma/camada-consultas/regime-estimado.md) | Regime tributário estimado quando RFB não publica (`RegimeEstimadoResolver`, origem `estimado`, hierarquia RFB > matriz > estimado) — ✅ 2026-07-12, backfill rodado em prod |

## Outputs InfoSimples por fonte

**Contrato de todas elas vive num lugar só:** [`../../provedores/infosimples/`](../../provedores/infosimples/README.md)
§4.1 — params exatos, shape de `data[0]`, semântica de 611/612 e preço real.

| # | Fonte | Slug InfoSimples |
|---|---|---|
| 1 | Receita Federal CNPJ | `receita-federal/cnpj` (na verdade `minhareceita.org`, grátis — não é InfoSimples) |
| 2 | CND Federal | `receita-federal/pgfn` |
| 3 | CND Estadual | `sefaz/certidao-debitos` |
| 4 | CRF FGTS | `caixa/regularidade` |
| 5 | CNDT | `tribunal/tst/cndt` |
| 6 | SINTEGRA | `sintegra/unificada` |
| 7 | CND Municipal | `pref/{uf}/{cidade}/cnd` |

> **CGU CNC e CNJ Improbidade foram REMOVIDAS da escada fiscal (2026-07-07).** As fontes de
> regularidade do contador são as **6** acima — escopo fixo. Isso vale para a escada do contador; no
> vertical advocacia elas são permitidas (o CNC segue na fila de contrato, §8.2 da doc canônica).
>
> Os 8 arquivos que existiam em `compliance/infosimples/` foram **apagados em 2026-07-29**: eram
> planos de 2026-04 com contrato **inferido** ("TBD", "confirmar no catálogo", `201` como sucesso),
> escritos antes das fontes existirem. O que era real neles foi preservado na doc canônica.

## Tasks ativas (linkadas do backlog)

Cada task aqui tem arquivo dedicado com plano de fases + progresso. Ver `docs/backlog.md` pra status raso.

- _(criar arquivos dedicados conforme as tasks abaixo entrarem em andamento)_
- ~~CND Federal — finalizar implementação~~ ✅ **CONCLUÍDA 2026-09-04** — ver abaixo
- CND Estadual / Municipal — UF/cidades
- Cruzamentos BI Compliance × Clearance

## CND Federal pelo robô próprio (2026-09-04)

A `cnd_federal` ganhou um CAMINHO DIRETO — emissão no portal da Receita por robô nosso, **R$ 0 de
provedor**, PJ e PF. **Não é produto novo:** o cliente compra "CND Federal", recebe a mesma certidão
com o mesmo código de autenticidade, e não escolhe (nem sabe) por onde saiu. Quem troca a instância
é o `CaminhoDiretoResolver`, e por isso a fonte fica FORA da vitrine.

| | Valor |
|---|---|
| Chave do caminho direto | `cnd_federal_direta` |
| Preço ao cliente | **R$ 1,00** de tabela (R$ 0,80 no Equipe) — o preço é do PRODUTO, não do caminho |
| Corporativo | **R$ 0,00** — por `capabilities.fontes_inclusas`, pela chave de VENDA `cnd_federal` |
| Custo interno (`custoCreditos`) | R$ 0,40 — número SEPARADO do preço de venda, não confundir |
| Custo de provedor | R$ 0,00 quando o robô entrega (margem de R$ 0,10 → R$ 0,40) |
| Taxa de entrega | **8 de 10** (medido, 4 CNPJs variados, 155–386 s por consulta) |
| As outras 2 | caem na InfoSimples paga — ninguém fica sem certidão, e o cliente paga **uma vez** |

🔴 **Preço e gratuidade se configuram pela chave de VENDA (`cnd_federal`), nunca pela de execução
(`cnd_federal_direta`)** — a precificação acontece antes de o `CaminhoDiretoResolver` trocar a
instância, e usar a chave errada falha em silêncio. Conferir sempre pelo resultado:
`CatalogoFontesAvulsas::precificar(['cnd_federal'], $userId)`.

⚠️ **Depende de Google Chrome em amd64** (o Google não publica Chrome para Linux arm64, e com o
chromium de lá o placar é 0/120). Isso exigiu um nó separado enquanto a VPS era `aarch64`; desde a
migração de 2026-09-06 a produção é `x86_64` e o próprio `oficialdata-rpa-1` traz o binário
(conferido 2026-09-10). Se o robô não estiver de pé, `pronta()` devolve `false` e a fonte
simplesmente não é oferecida — 🔴 **não há fallback para a paga desde 2026-09-04**: o cliente fica
sem a certidão e sem cobrança.

Contrato, medições e as armadilhas: [`../../plataforma/rpa/cnd-federal.md`](../../provedores/receita-federal/cnd-federal.md).

## Histórico

- **2026-09-17 — "Onde consultar" deixou de ser reescrito pela Receita dentro do job.** O cliente
  escolhia UF/município, o controller os levava ao alvo, e o cadastral grátis — primeira fonte de
  todo lote de CNPJ — trocava os dois pelo endereço da sede. Afetava toda fonte de
  `fontes_por_uf`/`fontes_por_municipio` (CND estadual e municipal, CEAT, TJSP, TJMS, TJRJ): numa
  certidão POR COMARCA, o cliente pedia Niterói e recebia — e pagava — a da sede. Correção: marca
  `_escopo_escolhido` no alvo (tela e API) e o job respeita o que foi escolhido. Achado ao pôr as
  certidões do TJRJ no "Onde consultar", que é o único jeito de pedir a de pessoa física.

- **2026-09-05 — Vitrine mostra 20 cards por página, num card mais alto.** `/app/consultas`
  passou de 12 para 20 consultas por página no desktop (6 → 10 no celular, onde cada card ocupa
  a linha inteira), e o card fixo cresceu de 196px para 216px — as 124 fontes do catálogo cabem
  em 7 páginas em vez de 11. A descrição continua em 2 linhas: quem manda no clamp é o
  `atualizarCompatibilidade` (`public/js/consulta-fontes.js`), que reescreve `-webkit-line-clamp`
  inline em todo card para pagar a linha de cobertura — mexer só no blade não muda nada.

- **2026-09-05 — Novo alvo preenche nome sem redigitação nem cobrança duplicada.** CNPJ usa a
  ficha pública gratuita da Minha Receita; CPF relê gratuitamente o perfil privado ou oferece a
  descoberta paga pelo preço do plano, sempre após clique e finalidade LGPD. Quando
  `investigativa_cpf` também integra o lote, a resposta já comprada segue por token opaco e a fonte
  custa R$ 0 no preview e na execução, sem segunda chamada ao provedor. Sete testes cobrem preço,
  idempotência, isolamento entre abas e persistência ponta a ponta.

- **2026-08-31 — Badges mantêm o cursor normal.** Selos de documento, preço, observações,
  certidões e status continuam exibindo seus tooltips, mas não usam mais `cursor-help`; passar o
  mouse não transforma o ponteiro em interrogação.

- **2026-08-31 — O histórico passou a dizer a verdade sobre o desfecho.** Três defeitos com a
  mesma causa: a tela lia a coluna `status`. (1) `consulta_lotes.status` NUNCA vale `erro` — o
  `FecharLoteService` grava `concluido` em todo fechamento, inclusive no lote que estornou tudo
  por não ter entregue nada; (2) `consulta_resultados.status` é *sticky* em `sucesso`
  (`PersistenciaCnpj::statusResolvido()` só deixa o placeholder `pendente` ceder), então a
  primeira fonte que entrega trava a linha em verde e as falhas seguintes somem — no lote **#433**
  a ÚNICA fonte pedida falhou com `606` e o histórico exibia "1 disponível". O veredito agora é
  por FONTE (`App\Services\Consultas\DesfechoLoteResolver`), a partir de `_fontes_meta`,
  `_fontes_erro` e — só onde não há veredito explícito — `consultas_realizadas`, com os
  sub-atributos de `Fonte::fornece()` traduzidos para a chave da fonte. Estados: `finalizado`,
  `parcial` (âmbar, "N de M fontes"), `erro`, `processando`, `pendente`. Badge, coluna Resultado,
  KPIs, filtro de status e o card recente de `/app/consultas` leem a MESMA regra.
  Lote preso em `pendente`/`processando` além de `consultas.lote.stale_minutos` (20 min) vira
  **Erro — Expirou sem resposta** na tela e é fechado de verdade pelo scheduler
  (`consultas:expirar-travados`, a cada 5 min): fecha via `FecharLoteService` **primeiro** (é ele
  que estorna) e só então grava `status = erro` + `error_code = lote_expirado`. O guard
  `$jaFechado` passou a incluir `erro`, senão um `finally` de batch atrasado devolveria o valor
  duas vezes. Por fim, alvo pessoa física deixou de virar "Consulta de 1 alvo": PF guarda o nome
  em `clientes.nome` (com `razao_social` nulo) e a projeção do eager-load nem buscava a coluna —
  a cadeia agora é `razao_social` → `nome_fantasia` → `nome` → `_alvo_contexto.nome` → documento
  formatado, e só então a contagem. Testes: `tests/Feature/Consultas/HistoricoDesfechoLoteTest.php`.

- **2026-08-31 — Ações do resultado reunidas e responsivas.** “Nova consulta”, “Consultar
  novamente”, “Monitorar esta seleção” e “Exportar” deixaram de ficar divididas entre cabeçalho e
  uma faixa de texto de 11 px. Agora formam um único bloco “Próximos passos”, com hierarquia de
  ação, ícones distintos e o contrato autenticado de 40 px no desktop/44 px no celular. No mobile,
  cada ação ocupa a largura disponível; em telas intermediárias vira grade 2 × 2 e, com largura
  suficiente, uma fila horizontal. Retry de fonte com falha e suporte permanecem separados por
  serem ações de recuperação, não próximos passos normais.

- **2026-08-31 — Catálogo com mais presença e filtros tocáveis.** Cards receberam régua de
  categoria, profundidade e hover com elevação/realce da marca; o estado selecionado preserva o
  selo e ganha sombra curta. Os dois eixos de filtro agora têm painel e rótulo próprios, botões
  maiores (40 px desktop, 44 px mobile), estado ativo pastel, contagens encapsuladas e rolagem
  horizontal suave.

- **2026-08-30 — Resultado legível para advocacia e imobiliárias, inclusive no celular.**
  `/app/consulta/lote/{id}` substituiu a tabela desktop de sete colunas e a ficha mobile paralela
  por uma única ficha responsiva. Resultado único abre completo, rótulos técnicos de 9–10 px e
  siglas de estado saíram, respostas das fontes usam nome e estado por extenso, e dados fiscais só
  aparecem quando existem. Ordem de leitura: achado → fonte oficial → data → interpretação → dados
  usados → comprovante. “Ver comprovante oficial” virou ação sólida navy, visível na ficha
  principal, sem cópia dentro da fonte aberta, e com largura de toque no celular; PDF local continua
  em modal no desktop e visualizador nativo no celular. Cards retráteis passaram a usar texto
  explícito, sem chevron. Registros compostos de todas as fontes deixaram de ser parágrafos com
  campos separados por “·”: agora rótulo e valor formam uma ficha de uma coluna no celular e grade
  no desktop. No SIGEF, a contagem usa plural correto e a oferta deixou de herdar “25 processos
  por página” do TJSP: o contrato oficial permite comprar as páginas 2–5, com 10 parcelas por
  página, e a tela explica que páginas acima da quinta estão fora do limite técnico da origem.
  Listas exibem cinco registros por padrão. Badges cadastrais mantêm dimensões ao abrir/fechar e
  fontes de dados concluídas usam acento teal em vez do cinza de estado desconhecido.

- **2026-08-28 — Catálogo mais compacto.** A entrada `/app/consultas` removeu os selects de
  CPF/CNPJ e disponibilidade, reduziu a trilha “Consultas” a uma faixa compacta e deu um ícone
  semântico a cada categoria do filtro, dispensando o rótulo redundante “Categoria”. A faixa
  fluida ocupa também o espaço antes reservado a esse rótulo. Os cards continuam informando
  documento aceito e estado da fonte; busca, esfera e categoria permanecem como filtros da grade.

- **2026-08-28 — Resultado vazio deixou de parecer falha.** A tela do lote agora distingue
  “Nenhum resultado” (a fonte respondeu sem correspondências) de “Não concluída” (a fonte não
  entregou resposta), humaniza `status_consulta` e mostra o motivo terminal no detalhe. O lote
  #425 foi corrigido de `NAO_CONSULTADA` para `NAO_ENCONTRADO`; seu estorno já existente de R$ 1,00
  continua informado pela tela. A persistência também passou a considerar `nao_encontrado` com
  bloco terminal como resposta entregue, evitando novos badges vermelhos.

- **2026-08-28 — Resultado do lote abre no que foi consultado.** A view
  `/app/consulta/lote/{id}` deixou de exibir “Resumo Operacional” e “Análise da Consulta”,
  inclusive o ID visível do lote. O resultado passou a ser o primeiro conteúdo final; em
  2026-08-30 a tabela intermediária também saiu, substituída pela ficha responsiva descrita acima.
  Reconsulta, monitoramento e suporte continuam numa faixa compacta.

- **2026-08-23 — Cap gratuito respeita assinatura e conta administrativa.** O teto promocional de
  3 consultas cadastrais vale somente para conta realmente Gratuita, sem compra. Uma assinatura
  paga ativa atribuída pelo admin não precisa fabricar uma transação `purchase` para liberar a
  fonte sem custo; contas administrativas também ficam fora do cap.

- **2026-08-23 — Ficha PF sincroniza nome e corrige CPF sem reescrever histórico.** O autosave agora
  oferece atualizar o nome do Cliente/Participante quando ele diverge do nome confirmado. Documento
  ganhou fluxo separado: somente alvo criado pelo modal e sem dependências pode trocar CPF; DV,
  ownership, origem e duplicidade são validados no servidor. 48 testes direcionados verdes.

- **2026-08-20 — `<select>` do card do alvo volta ao tamanho dos inputs.** "UF da consulta" saía
  com 40px/14px/500 contra 32px/12px/400 dos campos vizinhos porque `.auth-ui select` (fora de
  `@layer`) vence as utilities do card. O conserto foi no design system, não aqui: a regra passou a
  soltar o select que declara o próprio tamanho e a desenhar a seta com `appearance: none` em toda
  a área autenticada; o helper `alinharSelectComInputs()` do JS foi removido junto. Os 4 selects do
  painel "Ver todos" desta tela também foram alinhados ao campo de busca (`text-[13px] sm:text-sm
  px-3 py-2.5`). Ver `docs/plataforma/design-system/README.md`.
- **2026-08-20 — A etapa 2 diz o que vai ser enviado.** O card do alvo passou a abrir com a ficha
  **"Dados enviados nas consultas"** (documento + os campos exigidos pelas fontes marcadas, com
  "Falta preencher" em âmbar no que ainda falta e o nome de quem pede cada campo). Antes, a etapa 2
  mostrava a ficha cadastral — que é o que o sistema SABE do documento — e nunca o que de fato sai
  daqui como parâmetro; o usuário só descobria o campo obrigatório pelo asterisco de um input solto
  e pelo motivo do botão travado. A lista é a mesma de `requisitosDoAlvo` (o gate do Executar), só
  os obrigatórios, e se repinta a cada tecla sem roubar o foco. Ver "Ficha dos parâmetros do alvo"
  acima.

- **2026-08-18 — Escopo da consulta: filtro de esfera + UF/município escolhidos.** A vitrine ganhou
  a faixa de botões Federais/Estaduais/Municipais (+ Cartórios e Internacionais) acima das
  categorias — em painel próprio, para os dois eixos não lerem como uma fila só de chips —, com
  mapa explícito das 85 fontes em `config('advocacia.esferas')`; e o card do alvo passou a oferecer
  **UF da consulta** e **Município da consulta**, cuja escolha agora **vence o cadastro** do alvo.
  Antes, uma empresa de SP não tinha como pedir a CND Estadual do RJ nem alcançar as certidões de
  TJ estadual, que gateiam por UF. 28 testes. Ver seção "Escopo da consulta" acima.
- **2026-08-16 — Fluxo mobile da vitrine.** `/app/consultas` passou a ter filtros em duas colunas,
  categorias roláveis, 6 cards por página, paginação própria para toque, stepper compacto e barra
  de avanço responsiva; validado em viewports reais de 390 px e 320 px, sem overflow horizontal.
- **2026-08-16 — Identidade institucional na vitrine.** 36 marcas locais identificam 68 das 85
  fontes de `/app/consultas`; as demais preservam o fallback de monograma por serem multi-origem
  ou ainda não terem um ativo confiável. O mapa é validado por teste contra os arquivos de
  `public/images/orgaos/`.
- **2026-07-03 — Regime tributário de FILIAL via matriz.** A RFB só publica os arquivos de
  forma de tributação (Lucro Real/Presumido/Arbitrado) para o CNPJ da **matriz**; filial
  consultada ficava `regime_tributario = "Não informado"` mesmo com consulta ok (casos Raizen/
  Adecoagro). Agora, quando o cadastro vem de filial sem regime, o `ProcessarConsultaJob` faz
  **1 chamada extra grátis** à minhareceita para a matriz (`Cnpj::matriz`) e
  `CadastroFonte::aplicarRegimeDaMatriz` preenche `regime_tributario` +
  `regime_tributario_origem='matriz'` (tooltip já previsto no `ResultadoDetalhePresenter`) +
  `regime_tributario_nota='regime da matriz (RFB)'` + histórico. A nota é persistida na ficha
  (`AtualizarFichaCadastralService`, coluna `regime_tributario_nota` em participantes/clientes —
  agora nas migrations e fillables) e exibida pelo componente `x-regime-tributario`. Paridade
  legada: `CadastroFonte::notaRegime` gera "foi optante do Simples Nacional até <data>" quando o
  regime atual é indefinido mas houve exclusão do Simples (o n8n gravava isso). Testes:
  `tests/Feature/Consultas/RegimeMatrizTest.php` (5). Falha na chamada extra não derruba o
  cadastro — degrada para "Não informado" como antes. **Backfill executado em prod no mesmo
  dia**: `regime:backfill-matriz` (`--dry-run` disponível) varre participantes consultados +
  clientes com regime indefinido e corrige via minhareceita sem tocar `ultima_consulta_em` —
  21 fichas atualizadas (Raizen/Adecoagro → Lucro Real via matriz; 15 ganharam nota "foi
  optante do Simples até <data>"; 4 seguem sem regime publicado nem na matriz).
- Era n8n (workflow de consulta CNPJ) **removida em 2026-06-07** — consultas rodam 100% no Laravel (`app/Services/Consultas/`, skill `consultas-advisor`). Specs/plans `2026-04-07-cnd-federal-infosimples*` arquivados fora do repo.

### Log de progresso — interface

- 2026-10-01 — Abas da família Consultas inseridas nas duas etapas, histórico e painel de monitoramento.

- 2026-09-28 — Resultado do lote: todo alvo abre com o resultado completo e a 1ª fonte expandida (antes só lote de um alvo).

- 2026-09-24 — "Município da consulta" virou escolha da lista do IBGE e passou a ser obrigatório para CND Municipal (qualquer UF) e CEAT em SP; o servidor recusa município que não existe na UF.

- 2026-09-24 — Lote 748 (CPF): o FGTS `620` sem inscrição de empregador passou a ser estornado, com explicação no lugar de "tente mais tarde". O motivo da CEAT sem município agora diz CPF ou CNPJ e domicílio ou sede, conforme o alvo.

- [x] 2026-09-23 — Comprovante PDF refatorado em partials: identificação e resultado em destaque, campos curtos em duas colunas, textos longos com fluxo entre páginas, registros antes das imagens e procedência em largura integral. Tabelas com mais de cinco colunas viram fichas. Preservados data da consulta, ressalvas, SHA-256, QR e aviso de corte; arquivos já arquivados não são reemitidos.

- 2026-09-22 — Resultado de cada fonte por extenso e em destaque, com resumo, emissão/validade e ações sempre visíveis; endereço de autenticidade clicável com botão compacto “Abrir ↗” ao lado do link, junto ao comprovante. Detalhes completos permanecem retráteis.

- 2026-09-22 — Endereço de conferência de autenticidade transformado em botão na ficha da fonte, com indicação acessível de abertura em nova aba.

- 2026-09-09 — A busca de “Quem consultar” passou a ordenar participantes e clientes numa única
  régua de relevância. Correspondência exata em uma base elimina sugestões aproximadas da outra;
  assim, buscar `hidratop` mostra HIDRATOP antes de nomes apenas parecidos como HIDRARA/HIDRAMAT.

- 2026-09-07 — Resultado reorganizado por identidade, síntese, sinalizações e fontes; export junto aos resultados, próximas ações no final, navegação por fonte e ficha responsiva sem duplicação de certidões no alvo único.

- 2026-09-06 — Seleção vazia na etapa 2 limpa os alvos e suas marcações antes de retornar ao catálogo; a lista também sincroniza o checkbox ao remover um documento pelo ×.

- 2026-09-06 — Rodapé condicionado à seleção de fontes, textos de 16 px e botão de continuar com altura mínima de 48 px.

- [x] 2026-09-06 — “Salvar como plano” e “Continuar” compartilham altura mínima de 50 px, tipografia e espaçamento.

- 2026-09-22 — PDF exportável refatorado: capa limpa, cabeçalho próprio e detalhes por documento em nova página, sem os três resumos agregados da abertura.
- 2026-09-22 — PDF: Resultados por fonte com situação em destaque, campos reorganizados, ressalvas e acesso ao comprovante.

- 2026-09-22 — PDF: identificação compacta no topo, CPF sem situação/regime e CNPJ com dados disponíveis, sem duplicação.

- 2026-09-23 — PDF: capa de pesquisa documental com responsável, cliente opcional, datas e alcance por tema; apresentação voltada à entrega profissional ao cliente.

- [x] 2026-09-23 — PDF inclui seção final de comprovantes, com todas as páginas dos PDFs/imagens arquivados e links originais; pendências e falhas de incorporação são explícitas. Conversão exige `poppler-utils` (Dockerfile e container app atualizados); preservar dependência ao substituir a imagem fixada no compose.
