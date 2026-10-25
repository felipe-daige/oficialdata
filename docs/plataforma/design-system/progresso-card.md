---
status: concluido
atualizado: 2026-10-25
owner: Felipe
tags: [plataforma, design-system, progresso, espera, componente-compartilhado]
---

## Processos — Rede Oficial canônica (25/10/2026)

Pedido explícito do usuário após aprovação da prévia: toda espera processual segue o mesmo modelo da colagem de CNJs. Documento/parte, CNJ, colagem, OAB e vigilância usam `resources/views/components/processos/acompanhamento.blade.php`, o molde irmão e `public/js/processos-acompanhamento.js`; estilos em `public/css/processos-acompanhamento.css`, sobre a base `rede-oficial.css`.

- `ProcessosAcompanhamento.ligar(elemento|id)` retorna o handle idempotente; `montar(alvo, {prefixo})` clona o único molde. `atualizar`, `concluir`, `falhar`, `semMedida` e `desligar` preservam a API do cartão; `ProgressoCard.ligar` delega apenas raízes `data-processos-acompanhamento`.
- O retrato recebe `centro`, `fontes`, `contador`, `fracao`, `estado`, `final`, `atencao`, `resumo`, avisos e ações. `mapa(fontes, {pagina, selecionada, logos})` adapta o retrato da colagem, conservando seus filtros, recibos, lista e eventos persistidos. Nenhum transporte ou chamada externa mora no renderer.
- Estados por chave, inclusive fonte/grau: resposta e vazio são sucesso; parcial/falha/indisponível pedem atenção. Unidade sem desfecho explícito permanece neutra mesmo quando a contagem avançou. Na vigilância, o contrato agregado não permite pintar resposta por tribunal: mostrar a seleção da revisão com essa ressalva e o contador real da rodada. Na OAB, `feitos` indica etapa encerrada, sem inferir resposta.
- Contagem/fração/tempo só vêm do servidor; sem total a barra é indeterminada e é ocultada quando não há medida num desfecho de atenção. Seis fontes por página, inspeção por teclado, logos locais e texto via `textContent`. Ações aceitam apenas `/app` da mesma origem; logos apenas caminhos locais de imagens. Renderer e observadores são descartados quando a raiz sai do DOM e religados no histórico.
- Os cinco consumidores foram revistos em claro/escuro, desktop/celular (320–1440 px), inclusive foco, troca de tema, ausência de overflow, seleção durante polling e falhas. Evidências e limitações no [produto](../../produtos/monitoramento-processos/README.md#acompanhamento-canônico--25102026).

Os demais destinos continuam com `<x-progresso-card>`; o inventário de setembro abaixo é histórico e não deve ser usado para reintroduzir o cartão anterior em Processos.


# Cartão de espera único

> **Status:** ENTREGUE nas 5 fases (2026-09-07). A adoção original cobriu 10 destinos. Desde 2026-10-07 o lote de consultas usa a exceção aprovada Rede Oficial; os destinos fora de Processos preservam este cartão (ver padrão processual de 25/10/2026).
> **Pedido:** "quero O MESMO design nas outras telas […] que todas fiquem igual […] gostaria de tudo
> (se não der tudo, tudo que for possível) derivar-se do mesmo código" — Felipe, 2026-09-07.
> **Referência visual:** `resources/views/autenticado/processos/_banner-progresso.blade.php`
> **Spec-mãe da referência:** [`../../produtos/monitoramento-processos/espera-fora-do-modal.md`](../../produtos/monitoramento-processos/espera-fora-do-modal.md)
> **Irmãos normativos:** [`movimento.md`](movimento.md) (tokens, `Motion`, `<x-progresso>`) ·
> [README §Carregamento](README.md) (`<x-status-carregando>`)

## Exceção aprovada — Rede Oficial

`/app/consulta/lote/{id}` usa a opção 3 aprovada, com fontes/dossiê conectados e acompanhamento
recolhido ao finalizar. Contrato e validação em [Consulta CNPJ](../../produtos/consulta-cnpj/README.md).
As tabelas abaixo registram a adoção original de setembro.

## Exceção aprovada — trilha de relatórios

O passo 4 de `/app/relatorios` usa mapa do Brasil + trilha por origem (aprovado em 13/10/2026), com
este cartão **dentro** dela, no modo denso, para estado, contador e barra (indeterminada: o total de
origens cresce quando a etapa de processos abre). A trilha lê o mesmo `RedeOficialPresenter` da
exceção acima. Contrato: [`trilha-processamento.md`](../../produtos/relatorios/trilha-processamento.md).

## Contexto

Toda operação assíncrona do produto — consulta paga, importação de SPED/XML, clearance de documento,
expansão do canvas, linha de base de monitoramento — responde a mesma pergunta do usuário: **"já
chegou?"**. Hoje ela é respondida em **10 destinos, com 3,5 desenhos e 6 implementações de
comportamento**.

O custo não é estético: **defeito corrigido num lugar continua vivo nos outros quatro.** O exemplo
canônico é o spinner que continuava girando depois de a coleta terminar. A causa está documentada no
`_banner-progresso` — no CSS compilado `.hidden` aparece ANTES de `.inline-block`, as duas têm a mesma
especificidade, `inline-block` vence e o `hidden` não faz nada. A correção (esconder por
`style.display`) foi aplicada **só** no `processos.js`; as outras quatro telas nunca a receberam, e o
usuário dá F5 achando que travou.

### Esta é a TERCEIRA tentativa. Por que as duas primeiras falharam

| Tentativa | O que ofereceu | Resultado |
|---|---|---|
| `partials/progresso-tempo.blade.php` | o **cronômetro** (6 linhas), com docblock dizendo "reutilizável por Consulta CNPJ, Clearance DF-e, Importação EFD" | 7 telas adotaram; **todo o resto divergiu** |
| `<x-progresso>` + `Motion.barra()` | a **barra**, documentada como normativa em `movimento.md` para "consulta em fila, emissão de certidão, importação de planilha, varredura de fontes" | **0 consumidores.** As 10 telas fizeram barra à mão |

**O diagnóstico da 2ª falha é o que orienta esta spec:** nenhuma tela precisa de *uma barra*, precisa
do *cartão inteiro*. Recebendo só a barra, cada tela montou o cartão em volta — e ao montar, refez a
barra também. **A unidade de reuso tem de ser a peça que a tela de fato consome.**

Corolário: o cartão **consome `<x-progresso>` por dentro**, e a tentativa 2 finalmente ganha adoção
em vez de ganhar um concorrente. De passagem isso corrige um defeito real da referência — o
`_banner-progresso` anima por `width` + `transition-all`, e o `<x-progresso>` usa `transform: scaleX`
justamente porque "estas barras atualizam por polling de segundo em segundo, e animar largura reflui
a página inteira a cada tique".

> Nota de manutenção: o docblock da `progresso-tempo` aponta para uma memory
> `project_padrao_progresso_automacao` que **não existe** no diretório de memories. Referência morta;
> sai junto com o arquivo.

## A fronteira — 5 peças, 5 objetos diferentes

Sem esta tabela o cartão novo vira o sexto concorrente. **A pergunta que escolhe a peça é "o que
exatamente está medindo o tempo?"**

| Peça | Mede | Duração | Sinal |
|---|---|---|---|
| `Motion` (`movimento.md`) | a mecânica: tokens de duração, curva, portão de frequência | — | infraestrutura das outras |
| `<x-progresso>` | **a barra**, sozinha | — | peça de dentro, não se usa nua numa tela |
| `<x-status-carregando>` | re-render **do que já está na tela** (filtro, aba, pivot) | ~1 s | pill no header + dim da região |
| **`progresso-card`** (esta spec) | **um job com unidades contáveis que o usuário pagou** | 10 s a minutos | o cartão inteiro |
| `_trilha-etapas` | onde **o usuário** está num formulário | — | trilha de passos clicáveis |

Aplicar a peça errada é o defeito mais provável desta spec: usar o cartão para um filtro AJAX
transforma 1 segundo numa cerimônia de espera; usar `status-carregando` para uma varredura paga de 17
tribunais dá um pill que não diz onde está nem quanto falta.

## Estado atual — o inventário

| # | Destino | Desenho hoje | Quem pinta |
|---|---|---|---|
| 1 | `processos/busca` · `index` · `show` | **a referência**: tarja âmbar→verde, contador `6 de 17 · ~40s`, barra 6 px, chips de sigla, achados, ações | `processos.js` (poll) |
| 2 | `consulta/lote` | card cinza `gray-50` + % mono + barra `#1f2937` + pills de etapa + checklist de fontes | `consulta-lote.js` (SSE) |
| 3 | `clearance/buscar-resultado` | card cinza (idem, sem etapas) | `clearance-resultado.js` |
| 4 | `clearance/notas-resultado` | card cinza (idem) | `clearance-resultado.js` |
| 5 | `importacao/efd-detalhes` | card cinza (idem) | `efd-importacao-progresso.js` |
| 6 | `importacao/xml-detalhes` | card cinza (idem) | `xml-importacao-progresso.js` |
| 7 | `importacao/xml` (upload) | **desenho próprio**: caixa de ícone 36 px, barra `h-2`, título/subtítulo | `xml-importacao-progresso.js` |
| 8 | `investigacao/canvas` | **CSS próprio**: ~80 linhas de `.inv-progresso*` na blade | `investigacao.js` |
| 9 | `investigacao` (drawer) | **markup montado em JS** por concatenação (`investigacao.js:10311`) | `investigacao.js` |
| 10 | `/app/vigilancia` | **nada** | — |

**O caso 10 não é "unificar", é dar o que nunca existiu.** `VigilanciaController::assinarLote` grava
as assinaturas de forma síncrona (rápido — e o `window.location.reload()` da linha 1449 da view está
correto para isso), mas a linha seguinte do serviço é `VarrerVigilanciasParteJob::dispatch($criadasIds)`
(`app/Services/Monitoramento/VigilanciaPartes.php:364`): **a varredura paga da linha de base sai num
job e não tem nenhuma representação na tela.** O usuário recarrega numa lista onde toda vigilância
recém-contratada tem acervo vazio, sem uma linha dizendo por quê. É o mesmo "silêncio" que a F6 da
spec de processos consertou para o `Monitorar processo` — mesmo tipo de job, mesmo desenho.

## A decisão — dois arquivos que se completam, nunca dois desenhos

"Fazer uma partial" não resolve, porque **metade dos destinos não pode incluir markup de servidor**: o drawer
da investigação (9) monta o cartão em tempo de execução com JavaScript, e a reconsulta da
`consulta/lote` (2) cria o cartão depois de a página já estar pintada. Blade só serve quem é desenhado
no servidor.

```
resources/views/components/progresso-card.blade.php    ← O DESENHO (única cópia) → <x-progresso-card>
public/js/progresso-card.js                                      ← O COMPORTAMENTO (única cópia)
```

A ponte entre os dois mundos é um **molde**: o componente é renderizado uma vez por página dentro de um
`<template>` inerte. Quem precisa de cartão em runtime **clona o molde** em vez de escrever markup
próprio; quem já sabe que vai esperar usa o componente direto e pinta pronto, sem piscar.

```
                  <x-progresso-card>  (o desenho)
                components/progresso-card.blade.php
                    └── usa <x-progresso> por dentro
                             │
              ┌──────────────┴──────────────┐
              ▼                             ▼
   <x-progresso-card> direto          <template> + clone
   (a tela já sabe que espera)      (o cartão nasce após o clique)
              │                             │
   consulta/lote                     drawer da investigação
   clearance/*-resultado             reconsulta do lote
   importacao/efd-detalhes           lote da vigilância
   importacao/xml-detalhes
   processos/busca
              └──────────────┬──────────────┘
                             ▼
                    progresso-card.js
     cronômetro · spinner que desliga · contador · chips ·
     achados · desfecho · modo denso  (barra delegada a Motion.barra)
```

### Por que o JS único é a parte que importa

O componente faz as 10 telas **parecerem** iguais hoje. O módulo único faz a **próxima correção** valer
para as 10 — que é o que impede a divergência voltar em três meses, como voltou depois da
`progresso-tempo`.

### Onde o `progresso-card.js` é carregado

**No LAYOUT (`autenticado/layouts/app.blade.php`), nunca na view.** Precedente exato e já documentado
no `trilha-etapas.js` e no `status-carregando.js`: é dependência de script de view, e a navegação SPA
anexa `<script src>` como tag `async` — dependência compartilhada declarada na view carrega em ordem
não determinística. Ver memories [[feedback-spa-ordem-de-scripts]] e
[[feedback-spa-descarta-o-cache-bust]] (JS de view editado não chega a quem navega pelo menu, só no
F5 — motivo adicional para o módulo morar no layout).

### A API — espelha `StatusCarregando`, não inventa idioma

O código já tem uma fábrica compartilhada carregada pelo layout, com handle e métodos
(`window.StatusCarregando.criar(root)` → `ui.iniciar()` / `ui.sucesso()` / `ui.erro(msg)`). O cartão
segue a mesma forma, para que quem conhece uma conheça a outra:

```js
// A · a tela já renderizou o cartão pelo componente
const p = window.ProgressoCard.ligar(document.getElementById('meu-cartao'));

// B · o cartão nasce agora (drawer, reconsulta, lote da vigilância)
const p = window.ProgressoCard.montar(alvoDom, { denso: true });

p.atualizar({
    estado:   'Em andamento',            // tarja
    contador: { feitos: 6, total: 17, unidade: 'tribunais', eta: 40 },
    frase:    'Buscando processos no tribunal…',
    detalhe:  'A relação aparece aqui assim que os tribunais responderem.',
    fracao:   0.35,                      // null = indeterminado (delega a Motion.barra)
    unidades: [{ sigla: 'TJSP-1', nome: 'TJSP 1º grau' }, …],
    achados:  '+3 processos encontrados até agora',
});

p.concluir({ estado: 'Concluído', acoes: [{ rotulo: 'Comprovante', href: '…' }] });
p.falhar({ estado: 'Falhou', linhas: ['2 tribunais não responderam'] });
p.desligar();                            // para o cronômetro e solta os timers
```

Qualquer campo omitido **mantém o valor anterior**; campo passado como `null` **apaga o encaixe** (e
com ele a altura que ele ocupava).

## O contrato — 6 encaixes

O cartão **não sabe** o que é tribunal, nota ou bloco de SPED. Expõe 6 encaixes; cada tela preenche
com os substantivos dela.

| Encaixe | Papel | Exemplo | Regra |
|---|---|---|---|
| **estado** | a tarja | `Em andamento` → `Concluído` | âmbar (`--ui-tint-amber-*`) enquanto roda, verde (`--ui-tint-green-*`) no desfecho — já é o comportamento da referência (`processos.js:809`) |
| **contador** | quanto falta, na linha mais alta | `6 de 17 · ~40s` | à direita da tarja; **sem dado, não aparece e não ocupa largura** |
| **frase** | quem está rodando agora | `Buscando processos no tribunal…` | + linha de detalhe abaixo |
| **barra** | a medida | 0→100 % | **6 px**, via `<x-progresso>` / `Motion.barra`. A 4 px lê como filete de borda do card. **Determinada só quando o percentual existe de verdade** |
| **unidades** | o mapa do que foi comprado | chips `TJSP-1 TJMG +12` | sigla no chip, nome por extenso em `title`/`aria-label` |
| **achados** | o sinal de que está produzindo | `+3 processos encontrados` | rodapé, ao lado das ações do desfecho |

**Encaixe sem dado não aparece e não ocupa altura.** É a regra que a referência já aplica ao contador
("desfecho não tem posição") e é o que permite a `clearance/buscar-resultado`, que consulta 1
documento, usar o mesmo cartão sem uma tarja dizendo `1 de 1`.

### O preenchimento, destino por destino

| Destino | contador | unidades | achados |
|---|---|---|---|
| `processos/busca` | `6 de 17 tribunais` | siglas de tribunal | `+3 processos` |
| `consulta/lote` | `4 de 9 fontes` | siglas de fonte (`FonteAutoDescrita::siglaCurta()`) | — |
| `clearance/notas-resultado` | `40 de 120 documentos` | modelo (NF-e / CT-e) | `+12 divergências` |
| `clearance/buscar-resultado` | — (1 documento) | — | — |
| `importacao/efd-detalhes` | `bloco 3 de 8` | siglas de bloco | `+1.204 notas` |
| `importacao/xml-detalhes` | `12 de 300 arquivos` | — | `+88 notas` |
| `importacao/xml` (upload) | `12 de 300 arquivos` | — | `+88 notas` |
| `investigacao` (drawer) | `2 de 3 expansões` | — | `+6 nós` |
| `/app/vigilancia` | `5 de 20 partes` | siglas de tribunal | `+N processos` |

A `/app/vigilancia` é o encaixe mais barato: `VarrerVigilanciasParteJob` varre pelo mesmo
`FonteProcessual` da busca, então os chips são **literalmente as mesmas siglas** e o contador tem a
mesma forma.

### Modo denso — uma variante, não um segundo cartão

O drawer da investigação tem **320 px**. Lá o cartão entra em modo denso: a fileira de chips colapsa
num `+15` e o contador perde o `~40s`. **Mesmo componente, mesmo JS, uma prop.** É o único ponto em
que o desenho cede, e cede em duas linhas — não num desenho paralelo.

## O que fica FORA, e por quê

### `consulta/partials/_trilha-etapas.blade.php` — fica como está

Não é espera: é **trilha de formulário** (`Etapa 1 de 3 · catálogo · alvos · revisão`), com os passos
**clicáveis**.

| | `_trilha-etapas` | cartão de espera |
|---|---|---|
| mede | onde **você** está | onde a **máquina** está |
| quem avança | você, clicando | o job, sozinho |
| passo é | destino navegável | fato consumado |
| você pode | voltar | só esperar |

Juntar as duas ensinaria as duas coisas erradas de uma vez: que os passos do formulário são coisa de
esperar, e que os chips de tribunal são coisa de clicar. **Cartão que parece igual e responde
diferente ao clique é pior que dois cartões diferentes.**

E ela é o **precedente**, não o alvo: a `_trilha-etapas` já É partial + JS compartilhado dirigidos por
um `prefixo`, e o docblock conta que nasceu para matar uma cópia empobrecida que o monitoramento
mantinha ("pintava só a bolinha do número, sem `aria-current`, sem Etapa N de 3, sem cursor
`not-allowed` no passo bloqueado"). É a prova de que esta arquitetura segura neste código.

### O transporte não muda

SSE continua SSE na consulta, poll continua poll em processos, o `EventSource` do EFD fica como está.
Cada tela continua **descobrindo** o progresso do jeito que já descobre — só para de **desenhar** o
próprio cartão. Unificar transporte é outra spec, e não é esta.

### Comprovante e retry continuam LINK

Regra que a spec de `espera-fora-do-modal` já fixou: o que a tela de lote tem de exclusivo vira link
para `/app/consulta/lote/{id}`, não código portado.

## Fluxos

### A · Tela que já sabe que vai esperar (server-rendered)

```
GET da tela → controller já sabe o status → <x-progresso-card> (visível)
            → ProgressoCard.ligar() pelos data-attributes presentes
            → transporte da tela (SSE/poll/EventSource) chama p.atualizar(…)
            → desfecho: tarja verde, spinner desligado por style.display, ações no rodapé
```

### B · Cartão que nasce depois do clique (clone do molde)

```
página carrega → <template> inerte com o <x-progresso-card> dentro (0 custo, não pinta)
clique         → ProgressoCard.montar(alvoDom, { denso? }) clona o molde
               → mesmo handle, mesmo comportamento
```

Os `data-attributes` são o gatilho do poll e **só existem quando há espera de verdade** — cartão
escondido perguntando "já chegou?" a cada 2,5 s é requisição por nada. Regra herdada da referência.

## Fases

Dez destinos numa leva é grande demais para uma revisão. A ordem é por **risco decrescente de o
contrato estar errado**: o encaixe mais exigente primeiro, para o contrato quebrar cedo.

| Fase | Escopo | Por que aqui |
|---|---|---|
| **F1** | o componente + o módulo + o molde, e **`processos/busca` migrada para eles** | a referência é quem tem todos os 6 encaixes preenchidos. Se o contrato não serve a ela, não serve a ninguém — e ela tem `EsperaForaDoModalTest` para provar que nada regrediu |
| **F2** | os 5 cartões cinza (`consulta/lote`, `clearance/*-resultado`, `importacao/*-detalhes`) | são o mesmo desenho entre si; migração mecânica, e é onde o ganho de volume está |
| **F3** | os 2 desenhos próprios (`importacao/xml` upload, `investigacao/canvas`) + o **drawer em modo denso** | aqui o markup morre e nasce do molde; é a fase que valida o clone e o modo denso |
| **F4** | `/app/vigilancia` | é capacidade nova, não migração: precisa expor o progresso do `VarrerVigilanciasParteJob`, que hoje não emite nada para a tela |
| **F5** | apagar `partials/progresso-tempo.blade.php` + `public/js/progresso-automacao.js` e os 7 `@include`; apagar os ~80 linhas de `.inv-progresso*` | só depois que ninguém mais consome |

F4 é a única que toca backend. Se o tempo apertar, **F4 é a que sai** — as outras quatro entregam o
pedido ("todas iguais") e F4 entrega uma tela que não tinha nada.

## Gaps e armadilhas conhecidas

| Armadilha | Regra |
|---|---|
| `.hidden` perde para utilitários de display no CSS compilado | esconder/mostrar por `style.display`, **nunca** pela classe `hidden`. É o defeito do spinner eterno |
| Tailwind v4 compila `bg-*` para `oklch()` e não renderiza em todo browser | fundo de tarja e de chip por `style="background-color: …"` inline / token `--ui-*` |
| classe Tailwind inédita não existe no CSS servido | qualquer utilitário novo exige `npm run build`; conferir na página real. Ver [[feedback-classe-tailwind-inedita-nao-existe]] |
| `border-t-gray-700` não existe no compilado | cores de borda do spinner inline, como já está na referência |
| shorthand `transition` global em `@layer utilities` apaga coreografia | conferir o movimento na página real, não num repro. Ver [[feedback-layer-utilities-vence-components]] |
| animar `width` reflui a página a cada tique do poll | a barra é `transform: scaleX`, via `<x-progresso>` — não refazer barra à mão |
| Blade com componente não fechado não é pego por `compileString()` | validar com `php -l` no compilado. Ver [[feedback-blade-verificar-com-php-l]] |
| tag de componente dentro de comentário JS em `.blade.php` **é compilada** | nunca escrever `<x-progresso>` em comentário de script. Mesma família de [[feedback-diretiva-blade-em-comentario]] |
| view compilada por root faz o PHP-FPM parar de compilar | todo artisan com `-u www-data`. Ver [[feedback-artisan-como-www-data]] |
| entregar UI sem olhar | renderizar em chromium headless e **olhar o PNG** nos três estados (rodando / concluído / erro) e no modo denso, antes de dizer pronto. Ver [[feedback-renderizar-antes-de-entregar-ui]] |

## Testes

- **Unidade do módulo** — contrato dos 6 encaixes: encaixe sem dado não ocupa espaço; campo omitido
  preserva o anterior e `null` apaga; tarja vira verde no desfecho; spinner desliga por `display`;
  contador some quando não há o que contar.
- **Por destino** — um teste de renderização por tela garantindo que o cartão aparece com o estado
  certo (rodando × concluído × erro) e que os ids que o transporte daquela tela escreve existem.
- **Regressão do defeito documentado** — cartão concluído **não** tem spinner girando, nas 10 telas.
- **Modo denso** — a 320 px os chips colapsam e o contador perde o `eta`, sem quebrar linha.
- **`/app/vigilancia`** (F4) — o cartão aparece após `assinarLote` com `criadas > 0`, e **não**
  aparece quando o lote foi 100 % recusado.
- Suítes existentes que não podem regredir: `EsperaForaDoModalTest`, `CoberturaTribunaisTest`.
- ⚠️ Rodar no container de teste (`oficialdata-app-test-1`), não no de prod.

🔴 **O projeto não tem runner de teste JS** — o `package.json` só traz `vite build` / `vite dev`, e não
há vitest/jest/playwright. Então o comportamento do módulo **não** ganha teste automatizado: o
contrato de markup vai em Pest (`Blade::render`), e o comportamento é verificado por **render headless
da página real** nos três estados, olhando o PNG. O harness e as duas armadilhas dele (assets só
resolvem por HTTP de dentro da rede docker; `docker inspect` devolve os dois IPs concatenados quando o
container está em duas redes) estão em [[feedback-render-view-autenticada-headless]]. Adicionar runner
JS é outra decisão, fora desta spec.

## Decisões

| # | Decisão | Motivo |
|---|---|---|
| 1 | Componente **+** módulo JS, não só markup | metade dos destinos monta o cartão em runtime; e o que diverge é o comportamento, não o markup — `progresso-tempo` provou |
| 2 | A unidade de reuso é **o cartão**, não a barra | `<x-progresso>` ofereceu a barra e teve 0 adoções: quem monta o cartão em volta acaba refazendo a barra |
| 3 | O cartão **consome `<x-progresso>`** por dentro | a peça normativa ganha adoção em vez de concorrente, e a barra passa a ser `scaleX` (sem reflow por tique) |
| 4 | `<template>` como ponte | um desenho serve server-render e runtime, sem piscar e sem segunda cópia |
| 5 | Módulo carregado pelo **layout** | SPA anexa `<script src>` como `async`; dependência compartilhada na view carrega fora de ordem |
| 6 | API espelha `StatusCarregando.criar()` | idioma já existente no código, carregado do mesmo jeito |
| 7 | 6 encaixes genéricos, substantivo por tela | o cartão fica igual sem mentir sobre o assunto de cada tela |
| 8 | Modo denso em vez de segundo cartão | o drawer de 320 px é o único que cede, e cede em 2 linhas |
| 9 | `_trilha-etapas` fora | mede o usuário, não a máquina; e é o precedente da arquitetura |
| 10 | Transporte intocado | SSE/poll/EventSource é outra spec; misturar as duas dobra o risco |
| 11 | `/app/vigilancia` dentro, em F4 | job de linha de base invisível é o mesmo defeito que a F6 consertou na tela irmã — e é a única fase que toca backend |
| 12 | **Componente `<x-progresso-card>`, não partial em `partials/`** | os dois irmãos normativos (`<x-progresso>`, `<x-status-carregando>`) são componentes, e `tests/Feature/DesignSystem` testa com `Blade::render('<x-…>')` — partial ficaria fora do idioma e fora do alcance do teste |
| 13 | `progresso-tempo.blade.php` **e** `progresso-automacao.js` absorvidos e apagados | 7 `@include` de 6 linhas é a tentativa anterior deste mesmo padrão |

## Log de progresso

- 2026-10-07 — Exceção aprovada Rede Oficial para lote de consultas; demais consumidores mantêm o componente compartilhado.

- 2026-09-07 — **ENTREGUE, 5 fases, 14 tasks.** `<x-progresso-card>` + `progresso-card.js` +
  `<x-progresso-card-molde>` servem os 10 destinos. 35 testes verdes em
  `tests/Feature/DesignSystem/` (contrato de markup + adoção por destino) e 5 em
  `VigilanciaProgressoTest`. Saldo de código: ~800 linhas a menos do que entrou.
  - **F1** — a peça e a referência (`processos/busca`): `a39e8ee`, `238bd9b`, `508d80c`, `4c1e8f3`,
    `9bc16d5`, `4b65233`.
  - **F2** — os 5 cartões cinza: `consulta/lote` (`918d1e9`), as 2 do clearance (`07119ca`), as 2 de
    detalhe de importação (`118a2f8`).
  - **F3** — os 2 desenhos próprios: upload de XML (`6565f94`), canvas + drawer denso (`62e5dd0`).
  - **F4** — `/app/vigilancia`, a única com backend: o job emite (`dfae239`), a tela mostra
    (`bc644f0`).
  - **F5** — `progresso-tempo.blade.php` e `progresso-automacao.js` apagados (`5d77462`).

  **Três defeitos achados durante a migração, nenhum previsto na spec:**
  1. 🔴 **A barra nunca saía do indeterminado** (`003e597`). `<x-progresso id="x">` põe o id no
     wrapper e a `.motion-barra` é filha dele; `Motion.barra()` removia o
     `data-motion-indeterminado` do elemento que recebe, onde a flag nunca esteve. O percentual
     dizia 43% e a barra varria como se não soubesse — já valendo para as 4 telas migradas até
     então. Corrigido em `progresso-card.js` (`barraDe()`); a raiz em `resources/js/motion.js`
     segue com a dívida (mexer nela exige rebuildar o bundle).
  2. **Payload sem os campos do contador.** O plano lia `total_documentos`/`documentos_prontos`
     (clearance), `total_arquivos`/`arquivos_prontos` (XML) e `total_blocos` (EFD) — nenhum
     existia. Os números viviam interpolados na FRASE ("Documento 3 de 17"), onde o cartão não os
     lê, e dois encaixes nasceriam mortos em silêncio. Backend passou a publicá-los no clearance e
     no XML; no EFD o contador é derivado de `notas_blocos`.
  3. **Tag de componente em comentário CSS derruba a blade** — a armadilha que esta própria spec
     documenta, e que custou um 500 na tela inteira do canvas até o `php -l` no compilado apontar.

- 2026-09-07 — Spec escrita. Inventário dos 10 destinos levantado no código. Confirmado que
  `/app/vigilancia` não tem espera e que `VarrerVigilanciasParteJob` roda invisível; que
  `_trilha-etapas` é trilha de formulário (passos clicáveis) e já é partial + JS compartilhado; e que
  **`<x-progresso>` existe, é normativo em `movimento.md` e tem 0 consumidores** — o que reorientou a
  decisão central (a unidade de reuso é o cartão, e ele consome a barra existente). Implementação não
  iniciada.
