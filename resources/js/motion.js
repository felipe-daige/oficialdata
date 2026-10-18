import './downloads';
/**
 * Runtime de movimento da plataforma.
 *
 * Contrapartida em JS do `resources/css/motion.css`. O CSS descreve os estados; este
 * arquivo só decide QUANDO cada estado vale, e nunca escreve keyframe à mão.
 *
 * Tudo aqui é idempotente e re-executável: o SPA troca o `#app` inteiro a cada
 * navegação, então `Motion.iniciar()` roda de novo sobre um DOM novo, e os elementos
 * já processados carregam a marca em `data-*` para não serem religados.
 *
 * API pública (`window.Motion`):
 *   Motion.iniciar(raiz)             — liga tudo dentro de `raiz` (padrão: document)
 *   Motion.progresso.iniciar()       — barra de topo começa a correr
 *   Motion.progresso.completar()     — fecha em 100% e some
 *   Motion.progresso.cancelar()      — some sem fechar (erro/abandono)
 *   Motion.ocupado(el, bool)         — marca região que está recarregando por XHR
 *   Motion.barra(el, fracao|null)    — progresso determinado (0..1) ou indeterminado
 *   Motion.entrar(el) / Motion.sair(el, aoFim) — abre/fecha sobreposição com motion
 *   Motion.esqueletoHtml(forma, n)   — esqueleto em string, p/ quem preenche por innerHTML
 *   Motion.reduzido()                — a pessoa pediu menos movimento?
 */

const CONSULTA_REDUZIDO = window.matchMedia
    ? window.matchMedia('(prefers-reduced-motion: reduce)')
    : null;

const reduzido = () => Boolean(CONSULTA_REDUZIDO && CONSULTA_REDUZIDO.matches);

/* -----------------------------------------------------------------------------
   Barra de progresso de navegação

   O esqueleto do SPA só entra depois do atraso de espera; abaixo dele a navegação
   ficava sem sinal nenhum. A barra cobre exatamente essa faixa.

   O avanço é assintótico: cada tique anda uma fração do que FALTA para 90%, então
   desacelera sozinha e nunca encosta no fim antes da resposta. Progresso real de
   navegação não existe — fingir uma barra linear até 100% e travar lá é pior que
   assumir a incerteza no formato do movimento.
   -------------------------------------------------------------------------- */
const progresso = (() => {
    let no = null;
    let timer = null;
    let valor = 0;
    let limpeza = null;

    const elemento = () => {
        if (no && no.isConnected) return no;
        no = document.getElementById('motion-progresso');
        return no;
    };

    const pintar = () => {
        const alvo = elemento();
        if (alvo) alvo.style.transform = `scaleX(${valor})`;
    };

    const parar = () => {
        if (timer) { clearInterval(timer); timer = null; }
        if (limpeza) { clearTimeout(limpeza); limpeza = null; }
    };

    return {
        iniciar() {
            const alvo = elemento();
            if (!alvo) return;

            parar();
            valor = 0.08;
            alvo.removeAttribute('data-completo');
            alvo.setAttribute('data-ativo', '1');
            pintar();

            if (reduzido()) return; // barra estática: presença basta, corrida não

            timer = setInterval(() => {
                valor += (0.9 - valor) * 0.12;
                pintar();
            }, 180);
        },

        completar() {
            const alvo = elemento();
            if (!alvo || !alvo.hasAttribute('data-ativo')) return;

            parar();
            valor = 1;
            alvo.setAttribute('data-completo', '1');
            pintar();

            // A remoção do `data-ativo` dispara o fade; o reset de escala só pode vir
            // DEPOIS dele terminar, senão a barra encolhe de volta ainda visível.
            limpeza = setTimeout(() => {
                limpeza = null;
                alvo.removeAttribute('data-ativo');
                alvo.removeAttribute('data-completo');
                valor = 0;
                pintar();
            }, 320);
        },

        cancelar() {
            const alvo = elemento();
            if (!alvo) return;
            parar();
            alvo.removeAttribute('data-ativo');
            alvo.removeAttribute('data-completo');
            valor = 0;
            pintar();
        },
    };
})();

/* -----------------------------------------------------------------------------
   Reveal na rolagem

   Uma vez por elemento, por carga de tela: `unobserve` no primeiro cruzamento.

   `rootMargin` negativo embaixo faz o elemento revelar quando entra de verdade no
   campo de visão, e não no instante em que a borda toca o rodapé da janela — sem
   isso a lista inteira acende antes de a pessoa chegar nela.

   O que JÁ está visível no primeiro quadro não anima: animar o topo da página no
   carregamento é atrasar a leitura do conteúdo que a pessoa veio ver.
   -------------------------------------------------------------------------- */
let observadorReveal = null;

/**
 * `data-motion-reveal-grupo` numa seção marca os filhos diretos dela.
 *
 * Um atributo por bloco em vez de um por card: marcar elemento a elemento em 431 views é como
 * o reveal deixa de ser propósito e vira decoração aplicada a esmo. O grupo obriga a decidir
 * uma vez, no lugar onde a decisão faz sentido — "esta grade de cards entra escalonada".
 *
 * Teto de 24 filhos: acima disso é lista longa, e lista longa não deve escalonar — a última
 * linha esperaria mais que a paciência de quem rolou até ela.
 */
function expandirGrupos(raiz) {
    raiz.querySelectorAll('[data-motion-reveal-grupo]:not([data-motion-grupo-ok])').forEach((grupo) => {
        grupo.setAttribute('data-motion-grupo-ok', '1');

        const filhos = Array.from(grupo.children);
        if (filhos.length > 24) return;

        filhos.forEach((filho, indice) => {
            if (filho.hasAttribute('data-motion-reveal')) return;
            filho.setAttribute('data-motion-reveal', '');
            filho.style.setProperty('--motion-indice', String(indice));
        });
    });
}

function ligarReveal(raiz) {
    expandirGrupos(raiz);

    const itens = Array.from(raiz.querySelectorAll('[data-motion-reveal]'))
        .filter((el) => !el.hasAttribute('data-motion-visivel'));

    if (!itens.length) return;

    // Sem IntersectionObserver, ou com movimento reduzido, entrega tudo visível.
    if (reduzido() || typeof IntersectionObserver === 'undefined') {
        itens.forEach((el) => el.setAttribute('data-motion-visivel', '1'));
        return;
    }

    if (!observadorReveal) {
        observadorReveal = new IntersectionObserver((entradas) => {
            entradas.forEach((entrada) => {
                if (!entrada.isIntersecting) return;
                entrada.target.setAttribute('data-motion-visivel', '1');
                observadorReveal.unobserve(entrada.target);
            });
        }, { rootMargin: '0px 0px -12% 0px', threshold: 0.01 });
    }

    const alturaJanela = window.innerHeight || 0;

    itens.forEach((el, indice) => {
        const caixa = el.getBoundingClientRect();
        const jaNaTela = caixa.top < alturaJanela && caixa.bottom > 0;

        // Escada só entre irmãos do mesmo bloco: índice global faria o 40º card esperar quase
        // dois segundos. Quem veio de `data-motion-reveal-grupo` já traz o índice do grupo;
        // aqui só se atende o elemento marcado avulso na view.
        if (!el.style.getPropertyValue('--motion-indice')) {
            el.style.setProperty('--motion-indice', String(indice % 9));
        }

        if (jaNaTela) {
            // Já visível no primeiro quadro: entrega SEM animar, e de forma síncrona.
            //
            // Duas razões, ambas medidas. A primeira é que a entrada da página inteira
            // (`motion-pagina-entrando`) já está animando este mesmo conteúdo — deixar o reveal
            // rodar por cima dá dois movimentos na mesma coisa, que é exatamente o excesso que
            // faz uma interface parecer animada por decoração e não por propósito. A segunda é
            // que animar o topo da tela no carregamento atrasa a leitura do que a pessoa veio
            // ver. Síncrono e não em `requestAnimationFrame` porque o `opacity: 0` deste
            // elemento ainda não foi pintado: sem quadro no meio, nenhuma transição dispara.
            el.setAttribute('data-motion-visivel', '1');
            return;
        }

        observadorReveal.observe(el);
    });
}

/* -----------------------------------------------------------------------------
   Mídia adiada

   Duas coisas distintas, sempre juntas:
     1. `loading="lazy"` + `decoding="async"` — o navegador só busca o que chega perto
        da dobra. Aplicado a toda imagem que não esteja marcada como crítica.
     2. a revelação — cinza reservado no lugar, imagem aparece quando decodifica.

   `img.decode()` e não `onload`: `load` dispara antes de a imagem estar pronta para
   pintar, e o primeiro quadro sai serrilhado em imagem grande.
   -------------------------------------------------------------------------- */
function ligarMidia(raiz) {
    raiz.querySelectorAll('img:not([data-motion-midia-ok])').forEach((img) => {
        img.setAttribute('data-motion-midia-ok', '1');

        // `data-motion-critico` marca a imagem acima da dobra (logo, hero): adiar essa
        // é adiar a primeira pintura significativa.
        if (!img.hasAttribute('loading') && !img.hasAttribute('data-motion-critico')) {
            img.loading = 'lazy';
        }
        if (!img.hasAttribute('decoding')) img.decoding = 'async';
        if (img.hasAttribute('data-motion-critico')) img.setAttribute('fetchpriority', 'high');

        const moldura = img.closest('.motion-midia');
        if (!moldura) return;

        // Já no cache: nada de fade — a imagem estaria pronta no primeiro quadro e o
        // fade só atrasaria o que já dava para ver.
        if (img.complete && img.naturalWidth > 0) {
            moldura.setAttribute('data-motion-carregado', 'imediato');
            return;
        }

        const revelar = () => moldura.setAttribute('data-motion-carregado', '1');

        if (typeof img.decode === 'function') {
            img.decode().then(revelar).catch(revelar); // erro também revela: alt visível > caixa cinza eterna
        } else {
            img.addEventListener('load', revelar, { once: true });
            img.addEventListener('error', revelar, { once: true });
        }
    });

    raiz.querySelectorAll('iframe:not([loading])').forEach((frame) => {
        frame.loading = 'lazy';
    });
}

/* -----------------------------------------------------------------------------
   Blocos adiados

   Bloco pesado (gráfico, mapa, tabela grande) declara `data-motion-adiado="URL"` e
   nasce com esqueleto dentro. A busca só acontece quando o bloco chega perto da
   dobra — é lazy loading de CONTEÚDO, não só de imagem.

   O esqueleto sai por crossfade com blur em vez de sumir de uma vez: a altura do
   falso quase nunca bate com a do verdadeiro, e o desfoque cobre o salto.
   -------------------------------------------------------------------------- */
let observadorAdiado = null;

async function carregarBloco(bloco) {
    if (bloco.dataset.motionEstado === 'carregando' || bloco.dataset.motionEstado === 'pronto') return;

    const url = bloco.dataset.motionAdiado;
    if (!url) return;

    bloco.dataset.motionEstado = 'carregando';
    bloco.setAttribute('aria-busy', 'true');

    try {
        const resposta = await fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
            credentials: 'same-origin',
        });

        if (!resposta.ok) throw new Error(`HTTP ${resposta.status}`);

        const html = await resposta.text();
        const alvo = bloco.querySelector('[data-motion-conteudo]') || bloco;

        alvo.innerHTML = html;
        alvo.setAttribute('data-motion-conteudo', '');
        alvo.setAttribute('data-motion-estado', 'pronto');
        bloco.dataset.motionEstado = 'pronto';
        bloco.removeAttribute('aria-busy');

        // O HTML que chegou pode trazer imagem, reveal e bloco adiado dentro.
        iniciar(alvo);
        bloco.dispatchEvent(new CustomEvent('motion:carregado', { bubbles: true }));
    } catch (erro) {
        bloco.dataset.motionEstado = 'erro';
        bloco.removeAttribute('aria-busy');
        const alvo = bloco.querySelector('[data-motion-conteudo]') || bloco;
        alvo.innerHTML = '<p class="text-sm text-gray-500 py-4">Não foi possível carregar este bloco. '
            + '<button type="button" data-motion-retentar class="underline">Tentar de novo</button></p>';
        alvo.querySelector('[data-motion-retentar]')?.addEventListener('click', () => {
            delete bloco.dataset.motionEstado;
            carregarBloco(bloco);
        });
        console.error('[Motion] bloco adiado falhou:', url, erro);
    }
}

function ligarAdiados(raiz) {
    const blocos = Array.from(raiz.querySelectorAll('[data-motion-adiado]:not([data-motion-observado])'));
    if (!blocos.length) return;

    blocos.forEach((b) => b.setAttribute('data-motion-observado', '1'));

    if (typeof IntersectionObserver === 'undefined') {
        blocos.forEach(carregarBloco);
        return;
    }

    if (!observadorAdiado) {
        observadorAdiado = new IntersectionObserver((entradas) => {
            entradas.forEach((entrada) => {
                if (!entrada.isIntersecting) return;
                observadorAdiado.unobserve(entrada.target);
                carregarBloco(entrada.target);
            });
        }, { rootMargin: '400px 0px' }); // busca ANTES de aparecer: chega pronto na dobra
    }

    blocos.forEach((b) => observadorAdiado.observe(b));
}

/* -----------------------------------------------------------------------------
   Esqueleto de container que uma biblioteca vai preencher

   Gráfico do ApexCharts e mapa do Leaflet nascem como `<div>` vazio de altura fixa: um retângulo
   branco por 300–800ms enquanto a biblioteca monta, e é o buraco de carregamento mais visível do
   produto — a tela inteira já chegou e o miolo dela ainda não.

   O esqueleto é GERADO aqui, como sobreposição absoluta dentro do próprio container, e não
   escrito na view: escrito na view ele ocuparia altura própria e a tela mediria o dobro
   enquanto carregasse. Gerado e absoluto, ocupa exatamente a caixa que o gráfico vai ocupar.

   Sai quando o container ganha um filho que não seja o próprio esqueleto. `MutationObserver` em
   vez de gancho por tela: serve ApexCharts, Leaflet e qualquer outra sem que elas precisem
   saber que este sistema existe.

        <div id="chart-faturamento" class="h-72" data-esqueleto-grafico></div>
   -------------------------------------------------------------------------- */
function ligarEsqueletosDeContainer(raiz) {
    raiz.querySelectorAll('[data-esqueleto-grafico]:not([data-esqueleto-ok])').forEach((alvo) => {
        alvo.setAttribute('data-esqueleto-ok', '1');

        // Já preenchido (voltar no histórico com o gráfico em cache) — nada a anunciar.
        if (alvo.children.length > 0) return;

        if (getComputedStyle(alvo).position === 'static') alvo.style.position = 'relative';

        const esqueleto = document.createElement('span');
        esqueleto.className = 'esqueleto motion-esqueleto-cobertura';
        esqueleto.setAttribute('aria-hidden', 'true');
        alvo.setAttribute('aria-busy', 'true');
        alvo.appendChild(esqueleto);

        let encerrado = false;
        const encerrar = () => {
            if (encerrado) return;
            encerrado = true;
            alvo.removeAttribute('aria-busy');

            if (reduzido()) { esqueleto.remove(); return; }

            // Crossfade com blur em vez de corte: a biblioteca pinta o primeiro quadro do
            // gráfico já no lugar, e o desfoque cobre a diferença entre o falso e o real.
            esqueleto.style.transition = 'opacity 140ms cubic-bezier(0.4, 0, 1, 1), filter 140ms cubic-bezier(0.4, 0, 1, 1)';
            esqueleto.style.opacity = '0';
            esqueleto.style.filter = 'blur(3px)';
            setTimeout(() => esqueleto.remove(), 180);
        };

        const observador = new MutationObserver(() => {
            // `> 1` e não `> 0`: o próprio esqueleto é filho do container.
            if (alvo.children.length <= 1) return;
            observador.disconnect();
            encerrar();
        });
        observador.observe(alvo, { childList: true });

        // Teto. Biblioteca que falhou em carregar (CDN fora, erro de dados) deixaria o esqueleto
        // brilhando para sempre, e esqueleto eterno lê como travamento — pior que a caixa vazia,
        // que ao menos deixa a mensagem de "sem dados" da própria tela aparecer.
        setTimeout(() => { observador.disconnect(); encerrar(); }, 12000);
    });
}

/* -----------------------------------------------------------------------------
   Esqueleto em string, para quem preenche container por `innerHTML`

   Espalhado pelo produto existe o padrão `el.innerHTML = 'Carregando…'` — uma frase cinza
   ocupando o lugar de uma lista de vinte linhas. Ela some e a lista aparece: a caixa salta de
   uma linha para vinte, e o salto é a coisa que a pessoa vê, não o conteúdo.

   Mesmo vocabulário visual do `<x-esqueleto>` do Blade e do esqueleto de navegação do `spa.js`.
   Três desenhos de carregamento diferentes na mesma sessão leem como três bugs.

        lista.innerHTML = Motion.esqueletoHtml('lista', 6);
   -------------------------------------------------------------------------- */
function esqueletoHtml(forma = 'texto', linhas = 4) {
    const larguras = [72, 58, 66, 51, 63];
    const repetir = (n, fn) => Array.from({ length: n }, (_, i) => fn(i)).join('');

    if (forma === 'lista') {
        return `<div class="space-y-3 p-3" aria-hidden="true">${repetir(linhas, (i) => `
            <div class="flex items-center gap-3" style="--motion-indice: ${i}">
                <span class="esqueleto esqueleto--avatar" data-motion-indice></span>
                <span class="esqueleto esqueleto--texto flex-1" style="max-width: ${larguras[i % 5]}%" data-motion-indice></span>
                <span class="esqueleto esqueleto--pilula" data-motion-indice></span>
            </div>`)}</div>`;
    }

    if (forma === 'linhas') {
        return `<div class="space-y-2 p-3" aria-hidden="true">${repetir(linhas, (i) => `
            <span class="esqueleto esqueleto--linha block" style="--motion-indice: ${i}" data-motion-indice></span>`)}</div>`;
    }

    return `<div class="space-y-2 p-3" aria-hidden="true">${repetir(linhas, (i) => `
        <span class="esqueleto esqueleto--texto block" style="--motion-indice: ${i}; max-width: ${larguras[i % 5]}%" data-motion-indice></span>`)}</div>`;
}

/* -----------------------------------------------------------------------------
   Sobreposições

   `entrar`/`sair` existem porque o CSS sozinho não consegue tirar do fluxo depois
   da saída: `display: none` imediato mataria a transição. A sequência é
   atributo → transição → `hidden` no fim.
   -------------------------------------------------------------------------- */
function entrar(el) {
    if (!el) return;
    el.hidden = false;
    el.classList.remove('hidden');
    // Dois quadros: o primeiro pinta o estado de repouso, o segundo dispara a
    // transição. Num só, o navegador funde as duas escritas e nada anima.
    requestAnimationFrame(() => requestAnimationFrame(() => {
        el.setAttribute('data-motion-aberto', '1');
    }));
}

function sair(el, aoFim) {
    if (!el) return;
    el.removeAttribute('data-motion-aberto');

    const fechar = () => {
        el.classList.add('hidden');
        if (typeof aoFim === 'function') aoFim();
    };

    if (reduzido()) { fechar(); return; }

    let encerrado = false;
    const uma = (evento) => {
        if (encerrado || evento.target !== el) return;
        encerrado = true;
        el.removeEventListener('transitionend', uma);
        fechar();
    };

    el.addEventListener('transitionend', uma);
    // Rede de segurança: `transitionend` não dispara se o elemento for escondido por
    // outro caminho no meio (navegação do SPA, por exemplo).
    setTimeout(() => { if (!encerrado) { encerrado = true; fechar(); } }, 400);
}

/* Menu suspenso: escolhe a origem da escala pelo lado em que o menu coube, para ele
   crescer a partir do gatilho e não do próprio centro. */
function ajustarOrigemPopover(popover, gatilho) {
    if (!popover || !gatilho) return;
    const caixaGatilho = gatilho.getBoundingClientRect();
    const abaixo = caixaGatilho.bottom + popover.offsetHeight < window.innerHeight;
    const meio = caixaGatilho.left + caixaGatilho.width / 2;
    const horizontal = meio > window.innerWidth * 0.6 ? 'right' : (meio < window.innerWidth * 0.4 ? 'left' : 'center');
    popover.style.setProperty('--motion-origem', `${abaixo ? 'top' : 'bottom'} ${horizontal}`);
}

/* -----------------------------------------------------------------------------
   Colapso declarativo

   `<button data-motion-colapso="#alvo">` alterna o alvo e o próprio `aria-expanded`.
   Sem JS de tela: acordeão é o padrão mais repetido do produto.
   -------------------------------------------------------------------------- */
function ligarColapsos(raiz) {
    raiz.querySelectorAll('[data-motion-colapso]:not([data-motion-colapso-ok])').forEach((gatilho) => {
        gatilho.setAttribute('data-motion-colapso-ok', '1');

        gatilho.addEventListener('click', () => {
            const alvo = document.querySelector(gatilho.dataset.motionColapso);
            if (!alvo) return;

            const aberto = alvo.getAttribute('data-motion-aberto') === '1';
            if (aberto) alvo.removeAttribute('data-motion-aberto');
            else alvo.setAttribute('data-motion-aberto', '1');

            gatilho.setAttribute('aria-expanded', String(!aberto));
        });
    });
}

/* -----------------------------------------------------------------------------
   Feedback tátil automático

   Botão e link de ação ganham a escala de `:active` sem a view precisar pedir.
   Fica de fora o que é acionado por teclado o tempo todo (campo de formulário) e o
   que já tem tratamento próprio.
   -------------------------------------------------------------------------- */
function ligarPressao(raiz) {
    const seletor = 'button:not(.motion-pressiona):not([data-motion-sem-pressao]),'
        + ' [role="button"]:not(.motion-pressiona):not([data-motion-sem-pressao]),'
        + ' a[data-acao]:not(.motion-pressiona)';

    raiz.querySelectorAll(seletor).forEach((el) => {
        // Botão que é só um ícone dentro de célula de tabela dispara dezenas de vezes
        // por sessão; o portão de frequência manda deixar instantâneo.
        if (el.closest('td, th')) return;
        // 🔴 A SIDEBAR TEM COREOGRAFIA PRÓPRIA E ELA PERDE PARA ESTA CLASSE.
        // `.motion-pressiona` declara a SHORTHAND `transition: transform …`, que zera
        // `transition-property` para `transform` — e ela mora em `@layer utilities`, enquanto as
        // regras do rail moram em `@layer components`: utilities vence sempre, por CAMADA, não
        // por especificidade. Medido em 2026-09-05 no chip de visão: os atrasos de
        // `font-size`/`order` morriam e o rótulo ("Advogado", "Contador", "Imóvel") aparecia no
        // INSTANTE do hover, recortado dentro de um chip de 18px. O mesmo apagaria a coreografia
        // de qualquer botão do menu. Escala de `:active` num menu que já responde ao hover não
        // paga esse preço.
        if (el.closest('.sidebar')) return;
        el.classList.add('motion-pressiona');
    });
}

/* -----------------------------------------------------------------------------
   Regiões e barras
   -------------------------------------------------------------------------- */
function ocupado(el, estado = true) {
    if (!el) return;
    el.setAttribute('data-motion-ocupado', estado ? '1' : '0');
    if (estado) el.setAttribute('aria-busy', 'true');
    else el.removeAttribute('aria-busy');
}

/** `fracao` em 0..1; `null` liga o modo indeterminado. */
function barra(el, fracao) {
    if (!el) return;
    const preenchimento = el.querySelector('.motion-barra__preenchimento') || el;

    if (fracao === null || fracao === undefined) {
        el.setAttribute('data-motion-indeterminado', '1');
        el.removeAttribute('aria-valuenow');
        return;
    }

    const valor = Math.min(1, Math.max(0, Number(fracao) || 0));
    el.removeAttribute('data-motion-indeterminado');
    preenchimento.style.setProperty('--motion-progresso', String(valor));
    el.setAttribute('role', 'progressbar');
    el.setAttribute('aria-valuemin', '0');
    el.setAttribute('aria-valuemax', '100');
    el.setAttribute('aria-valuenow', String(Math.round(valor * 100)));
}

/* -----------------------------------------------------------------------------
   Entrada
   -------------------------------------------------------------------------- */
function iniciar(raiz = document) {
    const alvo = raiz && raiz.querySelectorAll ? raiz : document;
    ligarMidia(alvo);
    ligarReveal(alvo);
    ligarAdiados(alvo);
    ligarEsqueletosDeContainer(alvo);
    ligarColapsos(alvo);
    ligarPressao(alvo);
}

/**
 * Anima a entrada do conteúdo recém-trocado pelo SPA.
 *
 * Classe temporária em vez de keyframe fixo: navegação encadeada precisa poder
 * reiniciar a animação, e `animation` só reinicia se sair e voltar. O `void
 * offsetWidth` força o reflow que separa a remoção da reinserção.
 */
function animarEntradaPagina(el) {
    if (!el || reduzido()) return;
    el.classList.remove('motion-pagina-entrando');
    void el.offsetWidth;
    el.classList.add('motion-pagina-entrando');

    // São DUAS animações (opacidade e deslocamento, curvas diferentes) e portanto dois
    // `animationend`. Espera pela do deslocamento — tirar a classe no primeiro evento cortaria a
    // outra no meio, que é justamente o corte que esta separação existe para evitar.
    const fim = (evento) => {
        if (evento.animationName !== 'motion-pagina-desloca' && evento.animationName !== 'motion-pagina-suave') return;
        el.removeEventListener('animationend', fim);
        el.classList.remove('motion-pagina-entrando');
    };
    el.addEventListener('animationend', fim);
}

const Motion = {
    iniciar,
    esqueletoHtml,
    animarEntradaPagina,
    progresso,
    entrar,
    sair,
    ajustarOrigemPopover,
    ocupado,
    barra,
    reduzido,
};

window.Motion = Motion;

// A classe é o portão de todo estado de repouso do CSS (`opacity: 0` do reveal, por
// exemplo). O `<head>` do layout já a escreve inline para não haver piscada; aqui é
// só a rede para páginas que não passam por aquele layout.
document.documentElement.classList.add('motion-js');

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => iniciar(document));
} else {
    iniciar(document);
}

export default Motion;
