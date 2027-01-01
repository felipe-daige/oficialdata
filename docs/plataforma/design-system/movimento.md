# Movimento

Sistema de esqueleto, carregamento adiado, entrada/saída e progresso da plataforma.

Arquivos: `resources/css/motion.css` (os estados) e `resources/js/motion.js` (quando cada estado
vale). Nenhum dos dois inventa keyframe fora do outro — quem descreve o movimento é o CSS.

Referência de julgamento: Emil Kowalski (primário — restrição, velocidade, "a melhor animação é a
que passa despercebida") e Jakub Krehel (secundário — polimento de produção: blur como
materialização, saída mais discreta que a entrada, sombra em camadas no lugar de borda). É um
produto operacional fiscal/jurídico: a pessoa vem resolver uma pendência, não ver a interface.

---

## O portão de frequência

Antes de animar qualquer coisa, a pergunta é quantas vezes por dia a pessoa dispara aquilo.

| Frequência do gesto | Tratamento |
|---------------------|------------|
| Raro (mensal) | Entrada expressiva permitida |
| Ocasional (diário) | Sutil e rápido — 180ms |
| Frequente (centenas/dia) | Instantâneo, sem animação |
| Iniciado por teclado | Nunca anima |

**Por isso NÃO tem animação**, e não é esquecimento: linha de tabela ao ordenar, foco de campo,
paginação e filtro de lista (o swap parcial do `navegarLista`), checkbox, botão de ícone dentro de
célula de tabela, e qualquer coisa disparada por atalho.

Exceção do Estúdio (01/01/2027, pedido do Felipe): o círculo de marcar (`.odMarca`) gira ao ser escolhido, e
o que foi escolhido mostra para onde vai. Os movimentos são os de `movimentoEstudio`, listados no `README.md`.

## Tokens

Duração: `--motion-rapida` 120ms · `--motion-base` 180ms · `--motion-media` 260ms ·
`--motion-lenta` 420ms · `--motion-pagina` 500ms. Saída sempre mais curta:
`--motion-saida-rapida` 90ms · `--motion-saida` 140ms · `--motion-saida-media` 180ms.

A entrada de página tem duração própria porque é o maior elemento que se move na interface, e o
que parece rápido num card parece abrupto numa tela inteira. Pela mesma régua o deslocamento dela
é o MENOR do sistema (5px, contra os 8px de um card): quanto maior o elemento, menor a translação.

Curva: `--motion-ease-padrao` (a que a sidebar e os cards já usavam, mantida para a tela nova não
soar estrangeira), `--motion-ease-entrada` (chegando), `--motion-ease-saida` (partindo),
`--motion-ease-suave` (estado mudando à vista), `--motion-mola` (mola sem overshoot), e o par da
entrada de página: `--motion-ease-materializa` (arranque suave, para opacidade) +
`--motion-ease-assenta` (ease-out longo, para deslocamento).

`ease` e `ease-in-out` nativos não entram em nada — falta força. Elástica também não: é dashboard
fiscal, e bounce em gesto repetido cansa em uma semana.

Anima só `transform`, `opacity`, `filter`, `clip-path` e `box-shadow`. Nunca `width`, `height`,
`top`, `left`, `margin` ou `padding` — reflow.

## Movimento reduzido

`motion.css` tem uma guarda global que zera a duração de tudo sob
`prefers-reduced-motion: reduce`. Ela zera a DURAÇÃO, não a animação: `animation: none` derruba
junto o `animation-fill-mode: both` e o estado final se perde — foi o que já quebrou os cards do
`.od-target-alert` sem JS.

Nada que você escrever precisa repetir essa guarda para transição comum. Precisa de tratamento
próprio o que tem laço contínuo (o brilho do esqueleto some, a barra indeterminada vira estática)
e o que é gatilho vestibular (o reveal perde a translação e fica só no fade).

---

## O que já está ligado em toda tela

Nada abaixo precisa ser chamado por view.

- **Entrada de página** — o SPA anima o `#app` recém-trocado em 500ms, com **duas animações de
  curvas diferentes**: opacidade + blur em `--motion-ease-materializa` (arranque suave) e
  translateY de 5px em `--motion-ease-assenta` (ease-out longo).

  Numa curva só, as duas propriedades correm no mesmo ease-out forte e a tela vai a ~40% de
  opacidade nos primeiros 40ms — é o surgimento duro. Separadas, medido quadro a quadro: 2% aos
  37ms, 13% aos 94ms, 36% aos 150ms, 75% aos 251ms, 98% aos 414ms. O deslocamento termina antes
  da opacidade, então a fase final acontece com o conteúdo já parado, que é o que lê como
  materializar em vez de deslizar.

  O esqueleto de navegação sai em 260ms na MESMA curva de assentar — evaporar em 180ms
  acelerando, enquanto a página ainda está em ~35%, abre um vale de densidade no meio da
  transição: a tela fica mais vazia no meio do caminho do que estava no começo.
- **Barra de progresso** — `#motion-progresso`, no topo. Cobre a navegação que resolve ANTES do
  esqueleto aparecer (ele só entra depois de ~180ms), que era a faixa sem sinal nenhum. Avanço
  assintótico até 90%; só o fecho até 100% é honesto.
- **Imagem adiada** — toda `<img>` ganha `loading="lazy"` e `decoding="async"`, exceto a marcada
  `data-motion-critico` (logo acima da dobra). O atributo no HTML é o que vale: escrito por JS
  chega tarde, o preload scanner já buscou.
- **Feedback de pressão** — botão e `[role=button]` fora de célula de tabela ganham a escala de
  `:active`.
- **Região recarregando por XHR** — `<x-status-carregando>` agora escurece por
  `data-motion-ocupado`, com porta de movimento reduzido (antes era `style.opacity` inline).

  Em tela onde recarregar é gesto de ALTA frequência (filtro do BI: dezenas por sessão), criar o
  pill em **modo silencioso**:

  ```js
  StatusCarregando.criar(root, '[data-carregando], .bi-tab-content', { silencioso: true });
  ```

  Sem "Atualizando…" — duplica num canto o que o escurecimento já mostra no meio da tela. Sem
  "Atualizado" — confirma o sucesso de algo que a pessoa acabou de ver acontecer, e ainda pisca
  ao sumir sozinho em 1400ms. Dois piscas por filtro, dezenas de vezes por sessão.

  **O erro continua falando.** Falha não tem sinal ambiente: sem o pill, um filtro que não
  carregou fica indistinguível de um filtro sem resultado.

  Aplicado hoje no BI Fiscal. Dashboard e Notas ainda usam o modo falante — o mesmo argumento
  vale para eles, mas mexer neles não estava no pedido.
- **Toast e modal** — entrada e saída com pesos diferentes. O modal continua abrindo por
  `classList.toggle('hidden')` no `onclick` inline; o movimento entra por `@starting-style` +
  `transition-behavior: allow-discrete`, sem tocar em nenhum ponto de chamada.

## O que a view marca

### Esqueleto de container que uma biblioteca preenche

```html
<div id="chart-faturamento" class="h-72" data-esqueleto-grafico></div>
```

Gráfico do ApexCharts e mapa do Leaflet nascem como `<div>` vazio de altura fixa — retângulo
branco por 300–800ms. O esqueleto é GERADO pelo runtime como sobreposição absoluta DENTRO do
container: escrito na view teria altura própria e a tela mediria o dobro enquanto carregasse.

Sai quando o container ganha o primeiro filho que não seja o esqueleto (`MutationObserver`, serve
qualquer biblioteca). Teto de 12s: biblioteca que falhou não deixa esqueleto eterno, que lê como
travamento.

### Esqueleto de bloco

```blade
<x-esqueleto forma="tabela" :linhas="6" />
```

`forma`: `texto` · `tabela` · `cards` · `grafico` · `detalhe`. A forma tem que parecer o que vai
chegar — esqueleto genérico faz a tela saltar quando o conteúdo real assume, que é exatamente o
que ele deveria evitar.

Quem preenche por `innerHTML` usa a versão em string:

```js
lista.innerHTML = window.Motion.esqueletoHtml('lista', 6);
```

É o substituto de `el.innerHTML = 'Carregando…'` — uma frase cinza no lugar de vinte linhas faz a
caixa saltar quando a resposta chega.

### Bloco que só busca quando chega perto da dobra

```blade
<x-bloco-adiado url="{{ route('app.bi.grafico') }}" forma="grafico" />
```

Lazy loading de CONTEÚDO. O endpoint responde o MIOLO (a requisição vai com
`X-Requested-With: XMLHttpRequest`); devolver o layout completo aninha header dentro do bloco — a
mesma armadilha do contrato do `spa.js`. A busca dispara 400px antes de aparecer, então na rolagem
normal o bloco já chega pronto. Ao terminar dispara `motion:carregado` (borbulha), para a tela
ligar o que depender do DOM novo.

### Ponto focal da entrada

```html
<div data-motion-foco class="...">   {{-- o card que a pessoa abriu a tela para ver --}}
```

A entrada de página move a tela inteira em bloco: tudo chega junto, com o mesmo peso, e o olho não
recebe indicação de onde pousar. Marcar UM elemento com `data-motion-foco` dá a ele a única
trajetória própria da tela durante a entrada — assenta de `scale(0.985)` — e num campo onde todo o
resto se move junto, o que se move sozinho é onde o olho para.

**Sem atraso, de propósito.** Fazer o foco chegar depois também criaria o ponto focal, ao custo de
atrasar justamente o conteúdo mais importante. Ele chega junto e termina antes (escala em 1.0 aos
~440ms, com a página ainda em 0.98 de opacidade): o que o distingue é ter trajetória própria, não
ser o último.

**Um por tela.** Dois pontos focais é nenhum.

Só roda dentro de `.motion-pagina-entrando`, ou seja, na entrada da tela. Gesto de alta frequência
da mesma tela (trocar filtro no BI) não passa por aqui — medido.

### Reveal na rolagem

```html
<div class="grid ..." data-motion-reveal-grupo>   {{-- marca os filhos diretos --}}
```

Um atributo por bloco, nunca um por card: marcar elemento a elemento é como o reveal deixa de ser
propósito e vira decoração. Teto de 24 filhos — lista longa não escalona.

Regra que o runtime aplica sozinho: **card já visível no primeiro quadro entra sem animar**. A
entrada da página inteira já está animando aquele conteúdo, e dois movimentos na mesma coisa é o
excesso que faz a interface parecer animada por decoração.

Aplicado hoje só nas grades de card do BI, que são quatro a seis cards de altura cheia com a
maioria abaixo da dobra. Não sair espalhando.

### Progresso de tarefa longa

```blade
<x-progresso :valor="$percentual" rotulo="Consultando 8 de 12 fontes" id="barra-consulta" />
```

```js
window.Motion.barra(el, 0.62);   // determinado
window.Motion.barra(el, null);   // indeterminado
```

Determinado só quando o percentual existe de verdade. Barra que anda sozinha até 90% e trava é
pior que assumir a incerteza: a pessoa aprende em dois usos que o número mente.

### Colapso

```html
<button data-motion-colapso="#detalhes" aria-expanded="false">
    Detalhes <svg class="motion-chevron">…</svg>
</button>
<div id="detalhes" class="motion-colapso"><div>…</div></div>
```

`grid-template-rows: 0fr → 1fr` é a única forma de animar até altura automática sem medir com JS.

---

## API

```
Motion.iniciar(raiz)              liga tudo dentro de `raiz` (idempotente; o SPA já chama)
Motion.progresso.iniciar()        barra de topo começa a correr
Motion.progresso.completar()      fecha em 100% e some
Motion.progresso.cancelar()       some sem fechar (erro/abandono)
Motion.ocupado(el, bool)          região que está recarregando por XHR
Motion.barra(el, fracao|null)     progresso determinado (0..1) ou indeterminado
Motion.entrar(el)                 abre sobreposição com motion
Motion.sair(el, aoFim)            fecha e só então tira do fluxo
Motion.ajustarOrigemPopover(p, g) popover cresce do gatilho, não do próprio centro
Motion.esqueletoHtml(forma, n)    esqueleto em string, p/ quem preenche por innerHTML
Motion.animarEntradaPagina(el)    entrada do conteúdo trocado pelo SPA
Motion.reduzido()                 a pessoa pediu menos movimento?
```

---

## O que NÃO fazer

- Animar porque dá. Toda animação precisa de um propósito nomeável: retorno, orientação ou
  continuidade. Sem propósito, sai.
- Laço que pede atenção: bolinha pulsando, anel de status brilhando, CTA respirando. Envelhecem
  mal e prejudicam acessibilidade. O único laço contínuo do sistema é a barra indeterminada, e ela
  existe porque a alternativa (nada na tela) é pior.
  **Exceção registrada (Felipe, 2026-10-24):** as ondas contínuas do botão "Abrir a pasta no
  acervo", na tela concluída do lote colado (`.colagem-cta--ondas` em
  `public/css/processos-colagem.css`). Vale só ali e some com movimento reduzido. Não estender a
  outro botão sem nova decisão.
- Partir de `scale(0)`. Nenhum objeto físico faz isso. Parte de 0.96–0.98.
- Dar à saída o mesmo peso da entrada. A atenção da pessoa já está no que vem depois.
- Uma duração para tudo. Elemento menor anima mais rápido.
- Ignorar `transform-origin`. Popover cresce do gatilho.
- `will-change` espalhado. É dica pontual, não conserto de travamento.
- Keyframe para o que pode ser interrompido. Keyframe não retarga no meio do voo; transição
  dirigida por estado, sim.

## Como medir

```bash
COOKIE="<valor do cookie de sessão>" node ~/tools/cdp.js \
  --url="https://oficialdata.com.br/app/bi/dashboard" \
  --width=1440 --height=900 --mobile=false --eval=/caminho/do/eval.js
```

O que o eval tem que responder, sempre: **nenhum elemento visível na tela em `opacity: 0`**. É o
único modo de falha grave deste sistema — reveal marcado que nunca recebe `data-motion-visivel`
deixa conteúdo invisível para sempre. Conferir antes de rolar e depois de rolar até o fim.
