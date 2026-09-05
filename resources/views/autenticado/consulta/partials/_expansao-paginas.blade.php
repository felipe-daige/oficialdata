{{-- Motor da compra de páginas adicionais: funções globais + modal de confirmação.

     Vive fora do detalhe da consulta porque a oferta aparece em DOIS lugares que não se conhecem
     — o card da fonte em /app/consulta/lote/{id} e o grupo por cliente em /app/processos. Duas
     cópias divergiriam, e o que divergiria primeiro é justamente a conta que o usuário confere
     antes de aceitar um débito.

     Sem listener em `document` para abrir/fechar: as funções são chamadas pelo `onclick` inline do
     botão (padrão DS cache-robusto — nginx serve js com 1h de cache). --}}
@once
<script>
{{-- Preço ao vivo enquanto o usuário escolhe a quantidade. É só vitrine: o valor cobrado é
     recalculado no servidor a partir do que realmente falta. --}}
window.atualizarPrecoPaginas = window.atualizarPrecoPaginas || function (input) {
    var botao = document.getElementById(input.dataset.alvoBotao);
    if (!botao) { return; }

    var max = parseInt(input.max, 10) || 1;
    var qtd = parseInt(input.value, 10);
    if (isNaN(qtd) || qtd < 1) { qtd = 1; }
    if (qtd > max) { qtd = max; input.value = max; }

    var preco = qtd * parseFloat(input.dataset.precoPagina || '0');
    var label = 'R$ ' + preco.toFixed(2).replace('.', ',');

    botao.dataset.expandirPaginas = qtd;
    botao.dataset.expandirPreco = label;
    botao.textContent = (qtd === 1 ? 'Carregar 1 página' : 'Carregar ' + qtd + ' páginas') + ' — ' + label;
};

{{-- Abre o modal de confirmação com a conta fechada (quantidade, total, saldo depois, tempo).
     Compra sem tela de confirmação decente é como o usuário descobre o débito só no extrato. --}}
window.expandirPaginasConsulta = window.expandirPaginasConsulta || function (botao) {
    var input = botao.dataset.expandirInput ? document.getElementById(botao.dataset.expandirInput) : null;
    if (input) { window.atualizarPrecoPaginas(input); }

    {{-- 🔴 O modal é MOVIDO pro `<body>` e sobrevive ao swap do SPA; ao voltar pra tela o HTML
         novo traz outra cópia com o MESMO id. Sem deduplicar, `getElementById` passava a devolver
         o ÓRFÃO e a conta (páginas, total, saldo) era escrita no modal ERRADO — o visível abria
         com os campos vazios e o botão de confirmar sem `origem`. Fica UMA cópia, e todo campo é
         lido DENTRO dela. --}}
    var copias = document.querySelectorAll('#expandir-paginas-modal');
    if (!copias.length) { return window.expandirPaginasEnviar(botao); }
    var modal = copias[0];
    for (var i = copias.length - 1; i > 0; i--) { copias[i].remove(); }
    if (modal.parentElement !== document.body) { document.body.appendChild(modal); }

    var paginas = parseInt(botao.dataset.expandirPaginas, 10) || 1;
    var precoPagina = parseFloat(botao.dataset.expandirPrecoPagina || '0');
    var total = paginas * precoPagina;
    var saldo = parseFloat(modal.dataset.saldo || '0');
    var brl = function (v) { return 'R$ ' + v.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
    var segundos = Math.max(8, Math.round(paginas * 1.8));

    var txt = function (id, valor) { var el = modal.querySelector('#' + id); if (el) { el.textContent = valor; } };
    txt('expandir-modal-fonte', botao.dataset.expandirFonte || '');
    var disponiveis = parseInt(botao.dataset.expandirDisponiveis, 10) || paginas;
    var itensPorPagina = parseInt(botao.dataset.expandirItensPagina, 10) || 25;
    var totalItens = paginas * itensPorPagina;
    var itemSingular = botao.dataset.expandirItemSingular || 'processo';
    var itemPlural = botao.dataset.expandirItemPlural || 'processos';
    txt('expandir-modal-paginas', paginas >= disponiveis
        ? paginas + (paginas === 1 ? ' página (a restante)' : ' páginas (todas as restantes)')
        : paginas + (paginas === 1 ? ' página' : ' páginas') + ' de ' + disponiveis + ' disponíveis');
    txt('expandir-modal-preco-pagina', brl(precoPagina));
    txt('expandir-modal-total', brl(total));
    txt('expandir-modal-processos', 'até ' + totalItens + ' ' + (totalItens === 1 ? itemSingular : itemPlural));
    txt('expandir-modal-tempo', segundos < 60 ? '~' + segundos + ' segundos' : '~' + Math.ceil(segundos / 60) + ' min');
    txt('expandir-modal-saldo-atual', brl(saldo));
    txt('expandir-modal-saldo-depois', brl(saldo - total));
    txt('expandir-modal-confirmar-label', 'Confirmar e buscar — ' + brl(total));

    var semSaldo = total > saldo;
    var confirmar = modal.querySelector('#expandir-modal-confirmar');
    confirmar.dataset.origem = botao.id;
    confirmar.disabled = semSaldo;
    confirmar.style.opacity = semSaldo ? '0.5' : '1';
    confirmar.style.cursor = semSaldo ? 'not-allowed' : 'pointer';
    modal.querySelector('#expandir-modal-sem-saldo').classList.toggle('hidden', !semSaldo);

    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
};

window.expandirPaginasFechar = window.expandirPaginasFechar || function () {
    var copias = document.querySelectorAll('#expandir-paginas-modal');
    if (!copias.length) { return; }
    copias.forEach(function (m) { m.classList.add('hidden'); });
    document.body.classList.remove('overflow-hidden');
};

window.expandirPaginasConfirmar = window.expandirPaginasConfirmar || function (confirmar) {
    var botao = confirmar.dataset.origem ? document.getElementById(confirmar.dataset.origem) : null;
    window.expandirPaginasFechar();
    if (botao) { window.expandirPaginasEnviar(botao); }
};

window.expandirPaginasEnviar = window.expandirPaginasEnviar || function (botao) {
    var paginas = botao.dataset.expandirPaginas;
    var url = botao.dataset.expandirUrl;
    var token = document.querySelector('meta[name="csrf-token"]');
    botao.disabled = true;
    botao.textContent = 'Buscando páginas…';

    fetch(url, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
            'Accept': 'application/json',
            'Content-Type': 'application/json',
        },
        credentials: 'same-origin',
        body: JSON.stringify({ paginas: parseInt(paginas, 10) }),
    }).then(function (r) { return r.json(); }).then(function (json) {
        if (!json.success) {
            botao.disabled = false;
            botao.textContent = 'Tentar novamente';
            alert(json.error || 'Não foi possível iniciar a busca das páginas.');
            return;
        }

        // Cada página é 1 chamada com throttle de 1 req/s na origem: a espera é previsível.
        var espera = Math.max(8000, (parseInt(paginas, 10) || 1) * 1800);
        botao.textContent = 'Carregando ' + paginas + (parseInt(paginas, 10) === 1 ? ' página…' : ' páginas…');
        setTimeout(function () { window.location.reload(); }, espera);
    }).catch(function () {
        botao.disabled = false;
        botao.textContent = 'Tentar novamente';
        alert('Falha de rede ao iniciar a busca das páginas.');
    });
};
</script>

{{-- Confirmação da compra de páginas. Débito silencioso é o pior defeito possível: mostra a conta
     fechada (quantas, unitário, total, saldo antes/depois, tempo) antes do débito, e trava o
     botão quando o saldo não cobre. 1 modal por página, como o de comprovante. --}}
@php
    $saldoUsuario = auth()->check()
        ? app(\App\Services\SaldoService::class)->getBalance(auth()->user())
        : 0.0;
@endphp
<div id="expandir-paginas-modal" data-spa-portal class="hidden fixed inset-0 z-50" role="dialog" aria-modal="true"
     aria-labelledby="expandir-modal-titulo" data-saldo="{{ $saldoUsuario }}">
    <div class="absolute inset-0" style="background-color: rgba(15, 23, 42, 0.55)"
         onclick="window.expandirPaginasFechar && window.expandirPaginasFechar()"></div>
    {{-- Centralização vertical: wrapper com altura da viewport + items-center. `hidden` fica no
         elemento de fora (display:none vs flex brigariam na mesma classe) e o wrapper rola
         sozinho se a tela for baixa demais para o card. --}}
    <div class="relative flex min-h-full items-center justify-center p-4 overflow-y-auto">
    <div class="w-full max-w-md bg-white border border-gray-300 rounded shadow-xl overflow-hidden">
        <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-gray-200 bg-gray-50">
            <span id="expandir-modal-titulo" class="text-base font-bold text-gray-900">Carregar páginas adicionais</span>
            <button type="button" class="auth-control inline-flex h-10 w-10 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-200" aria-label="Fechar"
                    onclick="window.expandirPaginasFechar && window.expandirPaginasFechar()">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 6l12 12M6 18L18 6"></path></svg>
            </button>
        </div>

        <div class="px-5 py-4 space-y-4">
            <p id="expandir-modal-fonte" class="text-xs font-semibold uppercase tracking-wide text-gray-500"></p>

            <dl class="rounded border border-gray-200 divide-y divide-gray-100">
                <div class="flex items-baseline justify-between gap-3 px-3 py-2.5">
                    <dt class="text-xs text-gray-500">Páginas</dt>
                    <dd id="expandir-modal-paginas" class="text-sm font-semibold text-gray-800"></dd>
                </div>
                <div class="flex items-baseline justify-between gap-3 px-3 py-2.5">
                    <dt class="text-xs text-gray-500">Preço por página</dt>
                    <dd id="expandir-modal-preco-pagina" class="text-sm font-semibold text-gray-800 font-mono tabular-nums"></dd>
                </div>
                <div class="flex items-baseline justify-between gap-3 px-3 py-2.5">
                    <dt class="text-xs text-gray-500">Resultados estimados</dt>
                    <dd id="expandir-modal-processos" class="text-sm font-semibold text-gray-800"></dd>
                </div>
                <div class="flex items-baseline justify-between gap-3 px-3 py-2.5">
                    <dt class="text-xs text-gray-500">Tempo estimado</dt>
                    <dd id="expandir-modal-tempo" class="text-sm font-semibold text-gray-800"></dd>
                </div>
                <div class="flex items-baseline justify-between gap-3 px-3 py-2" style="background-color:var(--ui-surface-muted)">
                    <dt class="text-[11px] font-semibold text-gray-700">Total</dt>
                    <dd id="expandir-modal-total" class="text-[14px] font-bold text-gray-900 font-mono tabular-nums"></dd>
                </div>
            </dl>

            <div class="flex items-baseline justify-between gap-3 text-xs text-gray-500">
                <span>Saldo: <span id="expandir-modal-saldo-atual" class="font-mono tabular-nums"></span></span>
                <span>Depois: <span id="expandir-modal-saldo-depois" class="font-mono tabular-nums font-semibold text-gray-700"></span></span>
            </div>

            <div class="rounded border px-2.5 py-2" style="border-color:var(--ui-tint-amber-border);background-color:var(--ui-tint-amber-bg)">
                <p class="text-sm leading-relaxed" style="color:var(--ui-tint-amber-text)">
                    Página que a origem não entregar é <strong>estornada automaticamente</strong>.
                    Processos já trazidos não são cobrados de novo.
                </p>
            </div>

            <div id="expandir-modal-sem-saldo" class="hidden rounded border px-2.5 py-2" style="border-color:var(--ui-tint-red-border);background-color:var(--ui-tint-red-bg)">
                <p class="text-sm leading-relaxed" style="color:var(--ui-tint-red-text)">
                    Saldo insuficiente para esta quantidade. Reduza o número de páginas ou adicione saldo.
                </p>
            </div>
        </div>

        <div class="flex flex-col-reverse gap-2 px-5 py-4 border-t border-gray-200 bg-gray-50 sm:flex-row sm:items-center sm:justify-end">
            <button type="button"
                    class="auth-control min-h-11 w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-100 sm:w-auto"
                    onclick="window.expandirPaginasFechar && window.expandirPaginasFechar()">
                Cancelar
            </button>
            <button type="button" id="expandir-modal-confirmar"
                    class="auth-control min-h-11 w-full rounded-lg px-4 py-2.5 text-sm font-bold text-white hover:opacity-90 sm:w-auto"
                    style="background-color:var(--ui-action)"
                    onclick="window.expandirPaginasConfirmar && window.expandirPaginasConfirmar(this)">
                <span id="expandir-modal-confirmar-label">Confirmar e buscar</span>
            </button>
        </div>
    </div>
    </div>
</div>

{{-- ESC fecha. Progressivo: sem este script, overlay/× e Cancelar seguem fechando. --}}
<script>
    if (! window.__expandirPaginasEsc) {
        window.__expandirPaginasEsc = true;
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') { return; }
            var m = document.getElementById('expandir-paginas-modal');
            if (m && ! m.classList.contains('hidden') && window.expandirPaginasFechar) {
                window.expandirPaginasFechar();
            }
        });
    }
</script>
@endonce
