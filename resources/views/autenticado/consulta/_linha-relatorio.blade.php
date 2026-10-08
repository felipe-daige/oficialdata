{{-- Linha de um RELATÓRIO no histórico: uma compra, uma linha. As consultas que ele rodou (uma por
     etapa) ficam no retrátil, cada uma levando ao detalhe do lote. Mesmas células da linha comum,
     para o card mobile (`.historico-consultas`) dispor igual. Monta: RelatorioNoHistorico. --}}
@php
    $p = $grupo['pedido'];
    $etapasRel = $grupo['etapas'];
    $corStatus = $p['pronto'] ? ($p['semaforo_hex'] ?? '#374151') : ($p['status'] === 'falhou' ? '#b91c1c' : ($p['aguardando_dados'] ? '#b45309' : '#1e4679'));
    $rotuloResultado = $p['pronto'] ? ($p['semaforo_rotulo'] ?: 'Relatório pronto') : $p['rotulo'];
    $nomeRel = $p['nome'] !== '' ? $p['nome'] : $p['documento'];
@endphp
<tr class="hover:bg-gray-50/50 transition-colors cursor-pointer"
    style="--hc-status: {{ $corStatus }}"
    data-relatorio-pedido="{{ $p['id'] }}"
    onclick="if(event.target.closest('a,button,summary,details,[data-acoes-menu]'))return; var u='/app/relatorios'; window.navigateTo?window.navigateTo(u):window.location.href=u;">
    <td class="hc-alvo px-3 py-3 align-top">
        <div class="flex w-full min-w-0 items-start gap-3">
            <div class="hc-data w-14 shrink-0 whitespace-nowrap border-r border-gray-200 pr-3 text-center" title="{{ $lote->created_at->format('d/m/Y H:i') }}">
                <p class="text-sm font-bold uppercase text-gray-500">{{ $lote->created_at->format('d/m') }}</p>
                <p class="mt-0.5 text-sm font-semibold text-gray-900">{{ $lote->created_at->format('H:i') }}</p>
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex min-w-0 items-center gap-1.5">
                    @if($p['tipo_pessoa'])
                        <span class="shrink-0 rounded border border-gray-300 px-1 text-sm font-bold text-gray-500">{{ $p['tipo_pessoa'] }}</span>
                    @endif
                    <p class="truncate text-sm font-semibold text-gray-900" title="{{ $nomeRel }}">{{ $nomeRel }}</p>
                </div>
                <div class="mt-0.5 flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5 text-sm text-gray-500">
                    @if($p['nome'] !== '')
                        <span class="font-mono">{{ $p['documento'] }}</span>
                        <span class="hc-lote" aria-hidden="true">•</span>
                    @endif
                    <span class="hc-lote text-gray-500">Relatório #{{ $p['id'] }}</span>
                </div>
                <p class="hc-data-inline mt-0.5 text-sm text-gray-500 whitespace-nowrap">{{ $lote->created_at->format('d/m') }} · {{ $lote->created_at->format('H:i') }} · Relatório #{{ $p['id'] }}</p>
                <details class="mt-1 text-sm">
                    <summary class="cursor-pointer select-none font-medium text-gray-600 hover:text-gray-900">
                        {{ count($etapasRel) }} {{ count($etapasRel) === 1 ? 'consulta' : 'consultas' }} deste relatório
                    </summary>
                    <ul class="mt-1 space-y-0.5 border-l-2 border-gray-200 pl-3">
                        @foreach($etapasRel as $etapaRel)
                            <li class="flex min-w-0 items-center gap-1.5">
                                <span class="truncate text-gray-700">{{ $etapaRel['rotulo'] }}</span>
                                <span aria-hidden="true" class="text-gray-400">·</span>
                                <a href="/app/consulta/lote/{{ $etapaRel['lote_id'] }}" data-link class="whitespace-nowrap text-gray-600 hover:text-gray-900 hover:underline">Lote #{{ $etapaRel['lote_id'] }}</a>
                            </li>
                        @endforeach
                    </ul>
                </details>
            </div>
        </div>
    </td>
    <td data-label="Produto" class="hc-produto px-3 py-3 align-top text-sm text-gray-700">
        <div class="min-w-0 text-center">
            <span class="inline-block max-w-full truncate rounded px-2 py-0.5 align-middle text-sm font-semibold text-white" style="background-color: #1e4679">Relatório</span>
            <p class="mt-1 truncate text-sm text-gray-500">{{ $p['tipo_rotulo'] }}</p>
        </div>
    </td>
    <td data-label="Resultado" class="hc-resultado px-3 py-3 align-top text-sm text-gray-700">
        <div class="min-w-0 text-left">
            <p class="flex min-w-0 items-center gap-1.5 text-sm font-semibold text-gray-900">
                <span class="inline-block h-2 w-2 shrink-0 rounded-full" style="background-color: {{ $corStatus }}"></span>
                <span class="truncate">{{ $rotuloResultado }}</span>
            </p>
            @if($p['pronto'] && $p['paginas'])
                <p class="mt-1 truncate text-sm text-gray-500">PDF com {{ $p['paginas'] }} páginas, certidões anexas</p>
            @endif
        </div>
    </td>
    <td data-label="Custo" class="hc-custo px-3 py-3 align-top text-right text-sm font-semibold text-gray-900 font-mono">
        <span class="whitespace-nowrap">{{ \App\Support\Dinheiro::brl($p['estornado'] ? 0 : $p['preco']) }}</span>
    </td>
    <td data-label="Status" class="hc-status px-3 py-3 align-top text-center">
        <span class="inline-block max-w-full truncate rounded px-2 py-0.5 text-sm font-semibold text-white" style="background-color: {{ $p['pronto'] ? '#047857' : $corStatus }}">{{ $p['pronto'] ? 'Pronto' : $p['rotulo'] }}</span>
    </td>
    <td class="hc-acoes px-3 py-3 align-top text-right">
        <x-acoes-menu trigger="kebab">
            <x-acoes-item href="/app/relatorios" data-link>Ver relatórios</x-acoes-item>
            @if($p['download_url'])
                <x-acoes-item href="{{ $p['download_url'] }}">Baixar PDF</x-acoes-item>
            @endif
        </x-acoes-menu>
    </td>
</tr>
