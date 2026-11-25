{{-- Botão "Completar" de uma lista incompleta por período de autuação (PJe do TJBA, 24/11/2026).

     Busca SÓ os períodos que faltaram e junta neste card, com o preço exato na mão antes do débito
     (confirmação em dois cliques, sem modal). Quem decide o valor é o servidor
     (`ComplementoPeriodosService`); aqui é vitrine.

     Espera: $comp — ['em_andamento', 'fonte', 'janelas', 'nesta_vez', 'desde', 'ate', 'preco_label', 'url'] --}}
{{-- Id único por inclusão: o painel da busca nacional mostra o mesmo tribunal duas vezes. --}}
@php $compId = 'comp-'.$comp['fonte'].'-'.substr(md5($comp['url'].uniqid('', true)), 0, 8); @endphp
<section id="{{ $compId }}" class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm" aria-labelledby="{{ $compId }}-titulo">
    <div class="flex items-start gap-3">
        <span class="mt-0.5 inline-flex h-9 w-9 flex-none items-center justify-center rounded-lg" style="background-color:var(--ui-surface);color:var(--ui-action)" aria-hidden="true">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v13a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z"/></svg>
        </span>
        <div class="min-w-0">
            <h4 id="{{ $compId }}-titulo" class="text-sm font-bold text-gray-900">Completar a lista</h4>
            @if($comp['em_andamento'])
                <p class="mt-1 text-sm leading-relaxed text-gray-600">
                    Buscando os períodos que faltaram. Leva até 12 minutos; recarregue a página depois.
                </p>
            @else
                <p class="mt-1 text-sm leading-relaxed text-gray-600">
                    <strong class="font-semibold text-gray-800">{{ $comp['janelas'] }} {{ $comp['janelas'] === 1 ? 'período' : 'períodos' }} de autuação</strong>
                    ficaram sem pesquisa, entre {{ $comp['desde'] }} e {{ $comp['ate'] }}.
                    Buscamos só esses períodos e juntamos os processos aqui.
                    @if($comp['nesta_vez'] < $comp['janelas'])
                        Nesta vez entram os {{ $comp['nesta_vez'] }} mais recentes.
                    @endif
                </p>
            @endif
        </div>
    </div>

    @unless($comp['em_andamento'])
        <p class="mt-3 rounded-lg px-3 py-2.5 text-sm leading-relaxed" style="background-color:var(--ui-surface-muted);color:var(--ui-text-soft)">
            É uma nova consulta, cobrada à parte. Se o tribunal não responder, o valor volta para o seu saldo.
        </p>
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <button type="button" data-comp-abrir
                    class="auth-control inline-flex min-h-11 items-center justify-center rounded-lg px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:opacity-90"
                    style="background-color:var(--ui-action)"
                    onclick="window.complementoPeriodos && window.complementoPeriodos('{{ $compId }}', 'abrir')">
                Completar por {{ $comp['preco_label'] }}
            </button>
            <span data-comp-confirmar hidden class="inline-flex flex-wrap items-center gap-2">
                <button type="button" data-comp-enviar data-url="{{ $comp['url'] }}"
                        class="auth-control inline-flex min-h-11 items-center justify-center rounded-lg px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:opacity-90"
                        style="background-color:var(--ui-action)"
                        onclick="window.complementoPeriodos && window.complementoPeriodos('{{ $compId }}', 'enviar')">
                    Confirmar {{ $comp['preco_label'] }}
                </button>
                <button type="button"
                        class="auth-control inline-flex min-h-11 items-center justify-center rounded-lg border px-4 py-2.5 text-sm font-semibold transition"
                        style="border-color:var(--ui-border);color:var(--ui-text-soft);background-color:transparent"
                        onclick="window.complementoPeriodos && window.complementoPeriodos('{{ $compId }}', 'cancelar')">
                    Cancelar
                </button>
            </span>
            <span data-comp-msg role="status" class="text-sm" style="color:var(--ui-text-soft)"></span>
        </div>
    @endunless
</section>
<script>
window.complementoPeriodos = window.complementoPeriodos || function (id, acao) {
    var caixa = document.getElementById(id);
    if (!caixa) { return; }
    var abrir = caixa.querySelector('[data-comp-abrir]');
    var confirmar = caixa.querySelector('[data-comp-confirmar]');
    var enviar = caixa.querySelector('[data-comp-enviar]');
    var msg = caixa.querySelector('[data-comp-msg]');
    if (acao === 'abrir' || acao === 'cancelar') {
        abrir.hidden = acao === 'abrir';
        confirmar.hidden = acao !== 'abrir';
        msg.textContent = '';
        return;
    }
    var token = document.querySelector('meta[name="csrf-token"]');
    enviar.disabled = true;
    msg.textContent = 'Iniciando…';
    fetch(enviar.dataset.url, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': token ? token.getAttribute('content') : '', 'Accept': 'application/json' },
        credentials: 'same-origin',
    }).then(function (r) { return r.json(); }).then(function (json) {
        if (!json.success) {
            enviar.disabled = false;
            msg.textContent = json.error || 'Não foi possível iniciar. Nada foi cobrado.';
            return;
        }
        confirmar.hidden = true;
        msg.textContent = 'Buscando os períodos que faltaram. Leva até 12 minutos; recarregue a página depois.';
    }).catch(function () {
        enviar.disabled = false;
        msg.textContent = 'Falha de rede. Confira o saldo antes de tentar de novo.';
    });
};
</script>
