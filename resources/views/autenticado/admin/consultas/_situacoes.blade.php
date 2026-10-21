{{--
    Seletor de situação das abas de monitoramento: Todos · Em monitoramento · Pausados · Encerrados.
    Os encerrados ficam na mesma lista, atrás de um clique, em vez de virar outra lista (20/10/2026).

    `$situacoes`: lista de [valor, rótulo, quantidade, href]; valor nulo = todos. Cor inline com
    tokens de tema (regra do design system), para ler no claro e no escuro.
--}}
@php($_atual = $filtros['monitoramento_situacao'] ?? null)
<nav class="mt-2 flex flex-wrap gap-1.5" aria-label="Situação do monitoramento" data-situacoes-monitoramento>
    @foreach($situacoes as [$_valor, $_nome, $_qtd, $_href])
        @php($_ativa = $_valor === $_atual)
        <a href="{{ $_href }}" data-link data-no-active @if($_ativa) aria-current="true" @endif
           class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-semibold whitespace-nowrap"
           style="min-height:32px;border:1px solid {{ $_ativa ? 'var(--ui-tint-action-text)' : 'var(--ui-border)' }};{{ $_ativa
               ? 'background-color:var(--ui-tint-action-bg);color:var(--ui-tint-action-text)'
               : 'background-color:var(--ui-surface);color:var(--ui-text-muted)' }}">
            {{ $_nome }}
            <span class="tabular-nums" style="color:{{ $_ativa ? 'var(--ui-tint-action-text)' : 'var(--ui-text)' }}">{{ number_format($_qtd, 0, ',', '.') }}</span>
        </a>
    @endforeach
</nav>
