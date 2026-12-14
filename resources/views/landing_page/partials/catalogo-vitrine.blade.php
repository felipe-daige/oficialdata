{{-- Vitrine do catálogo público: busca + filtro por documento + grade de cartões.

     Existe separada do `modal-catalogo` desde 2026-08-19, quando a home passou a listar o catálogo
     na própria página em vez de só oferecer um botão. As duas superfícies precisam ser a MESMA
     peça: uma lista curada na home e outra completa no modal divergiriam no primeiro slug novo —
     e o visitante veria preços diferentes para a mesma fonte em dois cliques de distância.

     Modal e página inline usam o mesmo markup, o mesmo CSS e o mesmo filtro. O que muda é o
     invólucro (`<dialog>` lá, `<section>` aqui) e o `$limite`.

     Cada cartão é um link para /cadastro: o visitante anônimo não tem saldo, alvo nem finalidade
     declarada, então oferecer "consultar" aqui só produziria um 401 disfarçado. O `?fonte=` viaja
     junto para que o cadastro saiba por qual fonte a pessoa entrou.

     Parâmetros:
       $id       prefixo único dos ids desta instância (mais de uma por página é suportado)
       $fontes   catálogo completo (`ResumoFontesPublicas::catalogoPublico()` ou a variante
                 `catalogoComDestaques()`, quando a ORDEM importa — caso da home)
       $totalPj / $totalPf   contagens dos filtros
       $limite   (opcional) quantos cartões aparecem antes do botão "ver todas". `null` = todos.
                 O corte é só de EXIBIÇÃO: buscar ou filtrar varre o catálogo inteiro, senão
                 procurar "IBAMA" numa lista cortada em 12 não acharia nada.
       $limiteEstreito  (opcional) o mesmo corte até 640px, onde a grade é de uma coluna: 12
                 cartões que ocupam três linhas no desktop viram 12 telas de rolagem no celular.
                 Padrão: metade de `$limite`. --}}
@php
    $limite = $limite ?? null;
    $limiteEstreito = $limiteEstreito ?? ($limite === null ? null : max(1, (int) ceil($limite / 2)));
    $temCorte = $limite !== null && count($fontes) > $limite;
    // Filtro pelos seis assuntos da home (09/12/2026). Pessoas e Empresas são o antigo CPF/CNPJ.
    $contagensAssunto = \App\Support\Landing\AssuntosCatalogo::contagens($fontes);
@endphp
<div class="od-cat-vitrine" data-cat-vitrine
     @if($temCorte) data-cat-limite="{{ $limite }}" data-cat-limite-estreito="{{ $limiteEstreito }}" @endif>
    <div class="od-cat-tools">
        <label class="sr-only" for="{{ $id }}-busca">Buscar fonte</label>
        <input type="search" id="{{ $id }}-busca" class="od-cat-busca" data-cat-busca
               placeholder="Buscar por fonte ou órgão: certidão, TJSP, matrícula"
               autocomplete="off">

        <div class="od-cat-filtros" role="group" aria-label="Filtrar por assunto">
            <button type="button" data-cat-assunto="" aria-pressed="true">Todas <span>{{ count($fontes) }}</span></button>
            @foreach(\App\Support\Landing\AssuntosCatalogo::ROTULOS as $chaveAssunto => $rotuloAssunto)
                <button type="button" data-cat-assunto="{{ $chaveAssunto }}" aria-pressed="false">{{ $rotuloAssunto }} <span>{{ $contagensAssunto[$chaveAssunto] }}</span></button>
            @endforeach
        </div>
    </div>

    @if($temCorte)
        <div class="od-cat-return" data-cat-recolher-bar hidden>
            <button type="button" class="od-cat-recolher" data-cat-recolher>Recolher catálogo ↑</button>
        </div>
    @endif

    <div class="od-cat-vitrine__lista">
        <p class="od-cat-contador" data-cat-contador aria-live="polite"></p>

        <div class="od-cat-grid" id="{{ $id }}-grade" data-cat-grid>
            @foreach($fontes as $fonte)
                @include('landing_page.partials.catalogo-card', ['fonte' => $fonte, 'semPreco' => $semPreco ?? false])
            @endforeach
        </div>

        <p class="od-cat-vazio" data-cat-vazio hidden>
            Nenhuma fonte com esse termo. Tente o nome do órgão (TJSP, IBAMA, Receita Federal) ou o
            assunto (certidão, protesto, imóvel).
        </p>

        @if($temCorte)
            {{-- Alterna entre a amostra e o catálogo inteiro; recolher também fica no topo. --}}
            <div class="od-cat-mais" data-cat-mais>
                <button type="button" class="od-button od-button--primary od-cat-mais__botao" data-cat-expandir aria-expanded="false" aria-controls="{{ $id }}-grade">
                    <span>{{ ($compacto ?? false) ? 'Ver catálogo completo' : 'Ver as '.count($fontes).' consultas do catálogo' }}</span>
                    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="m6 9 6 6 6-6"/>
                    </svg>
                </button>
                <p>Cada uma com órgão de origem e preço por alvo. Sem cadastro para ver.</p>
            </div>
        @endif
    </div>
</div>

<style>
    /* ── Vitrine do catálogo (compartilhada entre o modal e a seção da home) ── */
    .od-cat-tools {
        display: flex; flex-wrap: wrap; align-items: center; gap: .75rem;
    }
    .od-cat-busca {
        flex: 1 1 18rem; min-height: 42px; padding: .5rem .9rem;
        font-size: .875rem; color: #111827;
        border: 1px solid #cbd5e1; border-radius: 9px; background: #fff;
    }
    .od-cat-busca:focus { outline: none; border-color: #1e4fa0; box-shadow: 0 0 0 3px rgba(30, 79, 160, .14); }
    .od-cat-filtros { display: flex; flex-wrap: wrap; gap: .35rem; }
    .od-cat-filtros button {
        display: inline-flex; align-items: center; gap: .35rem;
        min-height: 42px; padding: .4rem .85rem; cursor: pointer;
        border: 1px solid #cbd5e1; border-radius: 9px; background: #fff;
        font-size: 0.875rem; font-weight: 700; color: #374151;
    }
    .od-cat-filtros button span {
        border-radius: 999px; background: #f3f4f6; padding: .05rem .4rem;
        font-size: 0.875rem; font-weight: 800; color: #6b7280;
    }
    .od-cat-filtros button[aria-pressed="true"] { border-color: #1e4fa0; background: #eaf1fb; color: #133a73; }
    .od-cat-filtros button[aria-pressed="true"] span { background: #1e4fa0; color: #fff; }
    .od-cat-contador { margin-bottom: .9rem; font-size: 0.875rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: #6b7280; }
    .od-cat-vazio { padding: 2rem 0; text-align: center; font-size: .875rem; color: #6b7280; }
    @media (max-width: 620px) {
        .od-cat-filtros { width: 100%; flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; }
        .od-cat-filtros button { flex: none; }
    }

    .od-cat-grid { display: grid; gap: .9rem; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); }
    /* `display: flex` de origem de autor vence `[hidden] { display: none }` da folha do agente de
       usuário, independente de especificidade — sem esta regra o `item.hidden = true` do filtro não
       esconde nada e a busca só mexia no contador. Mesmo motivo do `:not([open])` do modal. */
    .od-cat-card[hidden] { display: none; }
    .od-cat-card {
        display: flex; flex-direction: column; min-height: 232px;
        border: 1px solid #e5e7eb; border-radius: 14px; padding: 16px;
        background: #fff; color: #111827; text-decoration: none;
        transition: border-color .15s ease, box-shadow .15s ease, transform .15s ease;
    }
    .od-cat-card:hover, .od-cat-card:focus-visible {
        border-color: #1e4fa0; box-shadow: 0 14px 30px -22px rgba(19, 58, 115, .8); transform: translateY(-1px);
    }
    .od-cat-card__top { display: flex; align-items: flex-start; justify-content: space-between; gap: .5rem; }
    .od-cat-card__marca { position: relative; flex: none; display: grid; place-items: center; width: 48px; height: 48px; overflow: hidden; border: 1px solid #e5e7eb; border-radius: 12px; }
    .od-cat-card__marca img { width: 100%; height: 100%; object-fit: contain; padding: 5px; }
    .od-cat-card__marca > * { border-radius: 0; }
    .od-cat-card__selos { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: .3rem; }
    .od-cat-card__categoria { margin-top: 12px; font-size: 12px; font-weight: 700; letter-spacing: .05em; line-height: 1.4; text-transform: uppercase; color: #6b7280; }
    .od-cat-card__nome {
        margin-top: 4px; font-size: 15px; font-weight: 700; line-height: 1.3; color: #111827;
        display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; min-height: 2.6em;
    }
    .od-cat-card__desc {
        margin: 6px 0 14px; font-size: 14px; line-height: 1.45; color: #6b7280;
        display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden;
    }
    .od-cat-card__rodape { display: flex; align-items: center; justify-content: space-between; gap: .5rem; margin-top: auto; padding-top: 12px; border-top: 1px solid #eef2f7; }
    .od-cat-card__docs { font-size: 13px; font-weight: 600; color: #374151; }
    .od-cat-card__preco { font-size: 14px; font-weight: 800; color: #133a73; white-space: nowrap; }
    .od-cat-card__tag {
        border-radius: 999px; background: #f3f4f6; padding: .15rem .5rem;
        font-size: 12px; font-weight: 700; color: #374151;
    }
    .od-cat-card__tag--alerta { background: #fef3c7; color: #92400e; }
    .od-cat-card__breve {
        display: inline-block; border-radius: 999px; padding: .1rem .5rem;
        background-color: #fef3c7; color: #92400e; font-size: 12px; font-weight: 700;
    }
    [data-theme="dark"] .od-home-catalog .od-cat-card__breve,
    [data-theme="dark"] .od-imoveis .od-cat-card__breve { background-color: #3a2e1a; color: #f1d18b; }
    @media (prefers-reduced-motion: reduce) { .od-cat-card { transition: none; } }

    /* ── Revelar o resto ── */
    /* A faixa que dissolve os últimos cartões é o que diz "tem mais embaixo" sem escrever nada.
       `pointer-events: none` porque ela cobre a última linha de cartões, que continua clicável. */
    .od-cat-mais {
        position: relative;
        display: flex; flex-wrap: wrap; align-items: center; gap: .6rem 1.1rem;
        margin-top: 1.1rem;
    }
    .od-cat-mais::before {
        content: ''; position: absolute; left: 0; right: 0; bottom: 100%; height: 56px;
        background: linear-gradient(to bottom, rgba(255, 255, 255, 0), #ffffff 88%);
        pointer-events: none;
    }
    .od-cat-mais__botao { gap: .5rem; }
    .od-cat-mais p { flex: 1 1 15rem; margin: 0; font-size: 0.875rem; color: #6b7280; line-height: 1.5; }

    /* O corte é do JS (`hidden` nos cartões além do limite), não do CSS: assim busca e filtro
       enxergam o catálogo inteiro e o botão some quando não há mais nada a revelar. */
    .od-cat-vitrine { scroll-margin-top: 100px; }
    .od-cat-mais[hidden], .od-cat-return[hidden] { display: none; }
    .od-cat-return { position: sticky; top: var(--od-cat-header-height, 0px); z-index: 20; display: flex; justify-content: flex-end; padding: 8px 0; background: rgba(255, 255, 255, .96); border-bottom: 1px solid #e5e7eb; }
    .od-cat-recolher { min-height: 44px; padding: .5rem .85rem; border: 1px solid #cbd5e1; border-radius: 9px; background: #fff; color: #1d4f91; font-size: 14px; font-weight: 600; cursor: pointer; }
    .od-cat-recolher:focus-visible { outline: 2px solid #4787d4; outline-offset: 3px; }
    .od-cat-mais__botao[aria-expanded="true"] svg { transform: rotate(180deg); }
</style>

<script>
    // Filtro + corte da vitrine. Escopado por CONTAINER, não por id de página: a mesma peça roda
    // inline na home e dentro do `<dialog>` nas outras páginas, e nada impede que um dia as duas
    // apareçam juntas.
    //
    // Este arquivo é um `<script>` inline dentro do `#app` e o `executarScripts()` do spa.js
    // reexecuta esses blocos a cada render — inclusive no Back, que troca o `#app` pelo snapshot
    // guardado. Por isso o registro é idempotente por elemento (`__odCatLigada`): sem isso, cada
    // volta somava mais um listener de `input` no mesmo campo.
    (function () {
        document.querySelectorAll('[data-cat-vitrine]').forEach(function (raiz) {
            if (raiz.__odCatLigada) { return; }
            raiz.__odCatLigada = true;

            // Mede o header real, incluindo fontes, breakpoint e safe area.
            // No dialog, a barra pertence à rolagem do modal.
            var header = raiz.closest('dialog') ? null : document.querySelector('.lp-header');
            if (header) {
                function alinharBarra() {
                    raiz.style.setProperty('--od-cat-header-height', header.getBoundingClientRect().height + 'px');
                }
                alinharBarra();
                if ('ResizeObserver' in window) {
                    var headerObserver = new ResizeObserver(alinharBarra);
                    headerObserver.observe(header);
                } else {
                    window.addEventListener('resize', alinharBarra);
                }
            }

            var busca = raiz.querySelector('[data-cat-busca]');
            var contador = raiz.querySelector('[data-cat-contador]');
            var vazio = raiz.querySelector('[data-cat-vazio]');
            var expandir = raiz.querySelector('[data-cat-expandir]');
            var recolher = raiz.querySelector('[data-cat-recolher]');
            var textoExpandir = expandir ? expandir.querySelector('span').textContent : '';
            var aberto = false;
            var itens = Array.prototype.slice.call(raiz.querySelectorAll('[data-cat-item]'));
            var botoes = Array.prototype.slice.call(raiz.querySelectorAll('[data-cat-assunto]'));
            var limiteLargo = parseInt(raiz.dataset.catLimite || '0', 10);
            var limiteEstreito = parseInt(raiz.dataset.catLimiteEstreito || raiz.dataset.catLimite || '0', 10);
            // Uma coluna no celular: os 12 cartões que ocupam três linhas no desktop viram uma
            // parede de rolagem. O corte muda com a largura, não com o conteúdo.
            var estreito = window.matchMedia('(max-width: 640px)');
            var assunto = '';
            var rotulos = {};
            botoes.forEach(function (b) { rotulos[b.dataset.catAssunto] = b.childNodes[0].textContent.trim(); });

            function limiteAtual() { return estreito.matches ? limiteEstreito : limiteLargo; }

            function semAcento(texto) {
                return (texto || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            }

            function aplicar() {
                // Normaliza acento: quem digita "certidao" precisa achar "certidão".
                var termo = semAcento((busca.value || '').toLowerCase()).trim();
                // O corte só vale na lista em repouso. Com busca ou filtro ativo, quem casa
                // aparece — cortar aí esconderia justamente o que a pessoa pediu.
                var limite = limiteAtual();
                var cortando = limite > 0 && !raiz.hasAttribute('data-cat-expandido')
                    && termo === '' && assunto === '';
                var casaram = 0;
                var visiveis = 0;

                itens.forEach(function (item) {
                    var casaAssunto = assunto === '' || (' ' + item.dataset.assunto + ' ').indexOf(' ' + assunto + ' ') !== -1;
                    var casaTermo = termo === '' || semAcento(item.dataset.busca).indexOf(termo) !== -1;
                    var casa = casaAssunto && casaTermo;

                    if (casa) { casaram++; }

                    var mostra = casa && (!cortando || casaram <= limite);
                    item.hidden = !mostra;
                    if (mostra) { visiveis++; }
                });

                contador.textContent = (cortando ? visiveis + ' de ' + casaram : casaram)
                    + (casaram === 1 ? ' fonte' : ' fontes')
                    + (assunto === '' ? ' no catálogo' : ' em ' + rotulos[assunto]);
                vazio.hidden = casaram > 0;

                if (expandir) {
                    aberto = raiz.hasAttribute('data-cat-expandido') || (!cortando && casaram > limite);
                    expandir.closest('[data-cat-mais]').hidden = !cortando && !aberto;
                    expandir.querySelector('span').textContent = aberto ? 'Recolher catálogo' : textoExpandir;
                    expandir.setAttribute('aria-expanded', aberto ? 'true' : 'false');
                    if (recolher) { recolher.closest('[data-cat-recolher-bar]').hidden = !aberto; }
                }
            }

            botoes.forEach(function (botao) {
                botao.addEventListener('click', function () {
                    assunto = botao.dataset.catAssunto;
                    botoes.forEach(function (outro) {
                        outro.setAttribute('aria-pressed', outro === botao ? 'true' : 'false');
                    });
                    aplicar();
                });
            });

            busca.addEventListener('input', aplicar);

            // Girar o telefone (ou arrastar a janela) cruza o breakpoint: sem isto, a lista fica
            // com o corte da largura anterior e o contador passa a mentir.
            if (typeof estreito.addEventListener === 'function') {
                estreito.addEventListener('change', aplicar);
            }

            if (expandir) {
                function recolherCatalogo() {
                    raiz.removeAttribute('data-cat-expandido');
                    busca.value = '';
                    assunto = '';
                    botoes.forEach(function (botao) {
                        botao.setAttribute('aria-pressed', botao.dataset.catAssunto === '' ? 'true' : 'false');
                    });
                    aplicar();
                    raiz.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
                    expandir.focus({ preventScroll: true });
                }
                if (recolher) { recolher.addEventListener('click', recolherCatalogo); }
                expandir.addEventListener('click', function () {
                    if (aberto) { recolherCatalogo(); return; }
                    raiz.setAttribute('data-cat-expandido', '');
                    aplicar();
                    // O foco segue para a primeira fonte revelada, inclusive ao usar teclado.
                    var revelado = itens[limiteAtual()];
                    if (revelado) { revelado.setAttribute('tabindex', '-1'); revelado.focus({ preventScroll: true }); }
                });
            }

            // Publica a instância para quem precisa comandá-la de fora (o modal manda filtrar
            // antes de abrir). Sem estado duplicado: quem manda continua sendo o `aplicar()`.
            raiz.__odCat = {
                filtrar: function (desejado) {
                    // Compatível com quem ainda pede por documento: PF = Pessoas, PJ = Empresas.
                    desejado = {PF: 'pessoas', PJ: 'empresas'}[desejado] || desejado || '';
                    var alvo = botoes.filter(function (b) { return b.dataset.catAssunto === desejado; })[0];
                    if (alvo) {
                        alvo.click();
                        // No celular a linha de filtros rola de lado: o assunto pedido precisa aparecer.
                        // Depois do quadro: o modal abre logo após o filtro, e fechado não tem largura.
                        var faixa = alvo.parentElement;
                        requestAnimationFrame(function () {
                            if (faixa && faixa.scrollWidth > faixa.clientWidth) {
                                faixa.scrollLeft = alvo.offsetLeft - faixa.offsetLeft - (faixa.clientWidth - alvo.offsetWidth) / 2;
                            }
                        });
                    }
                    busca.value = '';
                    aplicar();
                },
            };

            aplicar();
        });
    })();
</script>
