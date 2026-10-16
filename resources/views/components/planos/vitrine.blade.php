@props(['colunas', 'ciclo' => null, 'cta', 'ctaDados' => []])
{{-- Vitrine de planos (2026-10-14): Gratuito em faixa, abas por categoria quando há mais de uma
     e uma trilha por categoria que mostra 4 cards e rola o resto. Spec:
     docs/superpowers/specs/2026-10-14-planos-investigativos-design.md §3. --}}
@once
    @include('components.planos.styles')
    <style>
        .od-vitrine { display: grid; gap: 18px; }
        .od-vitrine__gratuito { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px 24px; padding: 16px 20px; border: 1px solid #d6e1ef; border-radius: 14px; background: #f7fafd; color: #132d50; font-family: var(--font-sans); }
        .od-vitrine__gratuito h3 { margin: 0 0 2px; font-size: 18px; font-weight: 750; color: inherit; }
        .od-vitrine__gratuito p { margin: 0; font-size: 15px; line-height: 1.5; color: #46576e; }
        .od-vitrine__gratuito-cta { display: flex; flex-wrap: wrap; gap: 8px; }
        .od-vitrine__gratuito .od-plan-card__cta { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 10px 22px; border: 1px solid #1e4679; border-radius: 999px; background: #1e4679; color: #fff; font: 750 16px/1.4 var(--font-sans); text-decoration: none; cursor: pointer; }
        .od-vitrine__gratuito .od-plan-card__cta:disabled { background: #edf1f6; border-color: #d6e1ef; color: #526175; cursor: default; }
        .od-vitrine__gratuito .od-plan-card__cta:focus-visible { outline: 3px solid #4787d4; outline-offset: 4px; }
        .od-vitrine__paineis { display: grid; min-width: 0; }
        .od-vitrine__painel { display: grid; grid-area: 1 / 1; grid-template-rows: 1fr 8px; gap: 12px; min-width: 0; }
        /* Os dois painéis dividem a mesma linha: a troca de aba preserva a altura dos cards. */
        .od-vitrine__painel[aria-hidden="true"] { visibility: hidden; pointer-events: none; }
        .od-vitrine__carrossel { display: grid; grid-template-columns: 48px minmax(0, 1fr) 48px; align-items: center; gap: 12px; min-width: 0; container-type: inline-size; }
        .od-vitrine__abas { display: inline-flex; justify-self: start; gap: 4px; padding: 4px; border-radius: 999px; background: #eef4fb; }
        .od-vitrine__aba { min-height: 44px; padding: 8px 20px; border: 0; border-radius: 999px; background: transparent; color: #46576e; font: 600 16px/1.3 var(--font-sans); cursor: pointer; }
        .od-vitrine__aba[aria-selected="true"] { background: #1e4679; color: #fff; }
        .od-vitrine__aba:focus-visible, .od-vitrine__seta:focus-visible, .od-vitrine__trilha:focus-visible { outline: 3px solid #4787d4; outline-offset: 2px; }
        .od-vitrine__seta { display: grid; place-items: center; width: 48px; height: 48px; border: 1px solid #adc5e2; border-radius: 999px; background: #eef4fb; color: #1e4679; box-shadow: 0 3px 10px -6px #132d50; cursor: pointer; transition: background-color .2s ease, border-color .2s ease; }
        .od-vitrine__seta svg { width: 22px; height: 22px; }
        .od-vitrine__seta:hover:not(:disabled) { background: #dceafa; border-color: #4787d4; }
        .od-vitrine__seta:disabled { background: #f4f7fb; border-color: #d6e1ef; color: #8597ae; box-shadow: none; cursor: default; }
        .od-vitrine__pontos { display: inline-flex; justify-content: center; gap: 6px; }
        .od-vitrine__ponto { width: 8px; height: 8px; border-radius: 50%; background: #c3d3e6; }
        .od-vitrine__ponto[aria-current="true"] { background: #1e4679; }
        [data-vitrine-painel][data-sem-rolagem] .od-vitrine__seta, [data-vitrine-painel][data-sem-rolagem] .od-vitrine__pontos { visibility: hidden; }
        /* Categoria com menos de 4 planos: os cards ficam no centro, não encostados à esquerda. */
        [data-vitrine-painel][data-sem-rolagem] .od-vitrine__trilha { justify-content: center; }
        .od-vitrine__trilha { display: grid; align-self: stretch; align-items: start; min-width: 0; grid-auto-flow: column; grid-auto-columns: calc((100% - 3 * 18px) / 4); gap: 18px; overflow-x: auto; overscroll-behavior-x: contain; scroll-snap-type: x mandatory; scrollbar-width: none; padding: 6px 2px 10px; }
        .od-vitrine__trilha { scroll-padding-inline: 2px; }
        .od-vitrine__trilha::-webkit-scrollbar { display: none; }
        .od-vitrine__trilha > .od-plan-card { scroll-snap-align: start; }
        .od-vitrine [data-cota-mensal="ilimitada"] .od-plan-card__quota-num { font-size: 30px; }
        [data-theme="dark"] .od-vitrine__gratuito { background: #17253a; border-color: #344760; color: #eef3fb; }
        [data-theme="dark"] .od-vitrine__gratuito p { color: #bdcce0; }
        [data-theme="dark"] .od-vitrine__gratuito .od-plan-card__cta:disabled { background: #26364b; border-color: #526175; color: #bdcce0; }
        [data-theme="dark"] .od-vitrine__abas { background: #22344b; }
        [data-theme="dark"] .od-vitrine__aba { color: #bdcce0; }
        [data-theme="dark"] .od-vitrine__aba[aria-selected="true"] { background: #93bff5; color: #0f2440; }
        [data-theme="dark"] .od-vitrine__seta { background: #22344b; border-color: #6584ab; color: #c6dfff; }
        [data-theme="dark"] .od-vitrine__seta:hover:not(:disabled) { background: #304d70; border-color: #93bff5; }
        [data-theme="dark"] .od-vitrine__seta:disabled { background: #17253a; border-color: #344760; color: #71859f; }
        [data-theme="dark"] .od-vitrine__ponto { background: #344760; }
        [data-theme="dark"] .od-vitrine__ponto[aria-current="true"] { background: #93bff5; }
        /* Quantos cards cabem depende do ESPAÇO da vitrine, não da tela (2026-10-15): com a sidebar
           aberta num notebook de 1280px, 4 por vez davam 180px de largura e 1.276px de altura por card.
           Mínimo de ~300px por card; a largura da vitrine inclui as duas setas (120px). */
        @container (max-width: 1373px) { .od-vitrine__trilha { grid-auto-columns: calc((100% - 2 * 18px) / 3); } }
        @container (max-width: 1073px) { .od-vitrine__trilha { grid-auto-columns: calc((100% - 18px) / 2); } }
        @container (max-width: 737px) { .od-vitrine__trilha { grid-auto-columns: 86%; } }
        @media(max-width: 640px) { .od-vitrine__trilha { scroll-padding-inline: 14px; } }
        @media(max-width: 640px) { .od-vitrine__carrossel { position: relative; display: grid; grid-template-columns: minmax(0, 1fr); gap: 0; } .od-vitrine__seta { position: absolute; top: 50%; z-index: 2; width: 44px; height: 44px; transform: translateY(-50%); } .od-vitrine__seta[data-vitrine-anterior] { left: -8px; } .od-vitrine__seta[data-vitrine-proximo] { right: -8px; } .od-vitrine__trilha { grid-area: 1 / 1; grid-auto-columns: 86%; padding-inline: 14px; } .od-vitrine__gratuito { padding: 16px; } .od-vitrine__gratuito-cta, .od-vitrine__gratuito .od-plan-card__cta { width: 100%; } }
    </style>
@endonce
@php
    $categorias = \App\Support\Planos\MatrizPlanos::categorias($colunas);
    $pagos = collect($colunas)->reject(fn ($c) => $c['codigo'] === 'free')->all();
    $porCategoria = [];
    foreach (array_keys($categorias) as $cat) {
        $porCategoria[$cat] = \App\Support\Planos\MatrizPlanos::daCategoria($pagos, $cat);
    }
    // O Empresarial (oferta sob consulta) é o último card da trilha jurídica.
    $porCategoria['juridico'] = ($porCategoria['juridico'] ?? []) + ['empresarial' => \App\Support\Planos\MatrizPlanos::colunaEmpresarial()];
    $free = $colunas['free'] ?? null;
    $comAbas = count($categorias) > 1;
@endphp
<div {{ $attributes->class(['od-vitrine']) }} data-vitrine>
    @if($free)
        <div class="od-vitrine__gratuito" data-plano-card="free" data-home-plan="free">
            <div><h3>Gratuito · R$ 0</h3><p>Sem mensalidade: pague só o que consultar, vendo o preço antes de confirmar.</p></div>
            <div class="od-vitrine__gratuito-cta">@include($cta, ['codigo' => 'free', 'coluna' => $free] + $ctaDados)</div>
        </div>
    @endif
    @if($comAbas)
        <div class="od-vitrine__abas" role="tablist" aria-label="Categorias de planos">
            @foreach($categorias as $cat => $rotulo)
                <button type="button" class="od-vitrine__aba" role="tab" id="vitrine-aba-{{ $cat }}" aria-controls="vitrine-painel-{{ $cat }}"
                    aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}" data-vitrine-aba="{{ $cat }}">{{ $rotulo }}</button>
            @endforeach
        </div>
    @endif
    <div class="od-vitrine__paineis">
    @foreach($porCategoria as $cat => $cols)
        <div class="od-vitrine__painel" id="vitrine-painel-{{ $cat }}" data-vitrine-painel="{{ $cat }}" @if($comAbas) role="tabpanel" aria-labelledby="vitrine-aba-{{ $cat }}" @endif aria-hidden="{{ $comAbas && ! $loop->first ? 'true' : 'false' }}" @if($comAbas && ! $loop->first) inert @endif>
            <div class="od-vitrine__carrossel">
            <button type="button" class="od-vitrine__seta" data-vitrine-anterior aria-label="Planos anteriores"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 5-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
            <div class="od-vitrine__trilha" data-vitrine-trilha tabindex="0" aria-label="Planos {{ \App\Support\Planos\MatrizPlanos::CATEGORIAS[$cat] ?? '' }}">
                @foreach($cols as $codigo => $coluna)
                    <x-planos.card :coluna="$coluna" :ciclo="$codigo === 'empresarial' ? null : $ciclo" :vitrine="true">
                        @if($codigo === 'empresarial')
                            <a href="{{ config('support.comercial_whatsapp_url') }}" target="_blank" rel="noopener" class="od-plan-card__cta">Conversar sobre o plano ↗</a>
                        @else
                            @include($cta, ['codigo' => $codigo, 'coluna' => $coluna] + $ctaDados)
                        @endif
                    </x-planos.card>
                @endforeach
            </div>
            <button type="button" class="od-vitrine__seta" data-vitrine-proximo aria-label="Próximos planos"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m10 5 7 7-7 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
            </div>
            <span class="od-vitrine__pontos" data-vitrine-pontos aria-hidden="true"></span>
        </div>
    @endforeach
    </div>
</div>
<script>
(function () {
    document.querySelectorAll('[data-vitrine]:not([data-vitrine-pronta])').forEach(function (raiz) {
        raiz.setAttribute('data-vitrine-pronta', '');
        var observadores = [];
        function atualizar(painel) {
            var t = painel.querySelector('[data-vitrine-trilha]');
            if (!t || painel.hasAttribute('inert')) { return; }
            var sobra = t.scrollWidth - t.clientWidth;
            painel.toggleAttribute('data-sem-rolagem', sobra <= 2);
            painel.querySelector('[data-vitrine-anterior]').disabled = t.scrollLeft <= 2;
            painel.querySelector('[data-vitrine-proximo]').disabled = t.scrollLeft >= sobra - 2;
            var largura = Math.max(1, t.clientWidth);
            var paginas = Math.max(1, Math.ceil(t.scrollWidth / largura - 0.05));
            // No fim da trilha a última bolinha acende, mesmo quando a última página é parcial.
            var atual = t.scrollLeft >= sobra - 2 && sobra > 2 ? paginas - 1 : Math.min(paginas - 1, Math.round(t.scrollLeft / largura));
            var pontos = painel.querySelector('[data-vitrine-pontos]');
            if (pontos.children.length !== paginas) {
                pontos.innerHTML = '';
                for (var i = 0; i < paginas; i++) { var p = document.createElement('span'); p.className = 'od-vitrine__ponto'; pontos.appendChild(p); }
            }
            Array.prototype.forEach.call(pontos.children, function (p, i) { p.setAttribute('aria-current', i === atual ? 'true' : 'false'); });
        }
        raiz.querySelectorAll('[data-vitrine-painel]').forEach(function (painel) {
            var t = painel.querySelector('[data-vitrine-trilha]');
            t.addEventListener('scroll', function () { atualizar(painel); }, { passive: true });
            painel.querySelector('[data-vitrine-anterior]').addEventListener('click', function () { t.scrollBy({ left: -t.clientWidth, behavior: 'smooth' }); });
            painel.querySelector('[data-vitrine-proximo]').addEventListener('click', function () { t.scrollBy({ left: t.clientWidth, behavior: 'smooth' }); });
            if ('ResizeObserver' in window) { var ro = new ResizeObserver(function () { atualizar(painel); }); ro.observe(t); observadores.push(ro); }
            atualizar(painel);
        });
        function abrir(cat) {
            raiz.querySelectorAll('[data-vitrine-aba]').forEach(function (b) {
                var sim = b.getAttribute('data-vitrine-aba') === cat;
                b.setAttribute('aria-selected', sim ? 'true' : 'false');
                b.tabIndex = sim ? 0 : -1;
            });
            raiz.querySelectorAll('[data-vitrine-painel]').forEach(function (p) {
                var inativo = p.getAttribute('data-vitrine-painel') !== cat;
                p.setAttribute('aria-hidden', inativo ? 'true' : 'false');
                p.toggleAttribute('inert', inativo);
                atualizar(p);
            });
        }
        var abas = raiz.querySelectorAll('[data-vitrine-aba]');
        abas.forEach(function (b, i) {
            b.addEventListener('click', function () { abrir(b.getAttribute('data-vitrine-aba')); });
            b.addEventListener('keydown', function (e) {
                if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') { return; }
                var prox = abas[(i + (e.key === 'ArrowRight' ? 1 : abas.length - 1)) % abas.length];
                prox.focus(); abrir(prox.getAttribute('data-vitrine-aba'));
            });
        });
        var alvo = (location.hash || '').replace('#', '');
        if (alvo && raiz.querySelector('[data-vitrine-aba="' + alvo + '"]')) { abrir(alvo); }
        if (Array.isArray(window._cleanupFunctions)) {
            window._cleanupFunctions.push(function () { observadores.forEach(function (o) { o.disconnect(); }); });
        }
    });
})();
</script>
