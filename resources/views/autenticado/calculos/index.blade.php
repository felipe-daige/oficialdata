@php
    use App\Http\Controllers\Dashboard\CalculosController;
    use App\Support\Dinheiro;

    $tipos = CalculosController::TIPOS;

    // Rótulos de regime só aparecem na segunda linha da atualização; a tabela em
    // si é genérica de propósito (ver o comentário do UNION no controller).
    $regimeLabels = [
        'taxa_legal' => 'Taxa Legal',
        'tema810' => 'Tema 810',
        'selic_pura' => 'SELIC pura',
        'personalizado' => 'Personalizado',
    ];

    $abas = [
        null => ['rotulo' => 'Todos', 'contagem' => $contagens['total']],
        'atualizacao' => ['rotulo' => $tipos['atualizacao']['label'], 'contagem' => $contagens['atualizacao']],
        'custo' => ['rotulo' => $tipos['custo']['label'], 'contagem' => $contagens['custo']],
    ];
@endphp

<div class="min-h-screen bg-gray-100">
{{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
     tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

    {{-- ── HEADER ────────────────────────────────────────────────────────────────────────
         Faixa NAVY (#1e4679) — mesma âncora de `processos/index`, `processos/show` e do acervo.
         Spec: docs/plataforma/design-system/README.md §Faixa NAVY no cabeçalho da tela --}}
    <div class="rounded overflow-hidden mb-4">
        <div class="px-4 py-3 flex flex-wrap items-start justify-between gap-3"
             style="background-color: var(--ui-action)">
            <div>
                <h1 class="text-lg sm:text-xl font-bold text-white uppercase tracking-wide">Cálculos</h1>
                <p class="text-xs mt-0.5" style="color: #bfd4ec">
                    Todos os seus cálculos salvos, de todas as calculadoras. Cada uma tem motor e memória próprios &mdash;
                    nenhum total de uma entra na outra.
                </p>
            </div>
            {{-- Única porta de criação: o modal pergunta qual calculadora abrir.
                 Ver partials/modal-novo-calculo.blade.php.
                 Desenho da faixa navy: `x-botao-faixa` (a principal é a branca sólida). --}}
            <x-botao-faixa variante="principal" data-abrir-novo-calculo class="w-full sm:w-auto mt-3 sm:mt-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14M5 12h14"></path>
                </svg>
                Novo cálculo
            </x-botao-faixa>
        </div>
    </div>

    @if(session('success'))
        <div class="mb-4 rounded border px-4 py-2 text-sm"
             style="background-color: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border); color: var(--ui-tint-green-text);">
            {{ session('success') }}
        </div>
    @endif

    <div class="bg-white rounded border border-gray-300 overflow-hidden">
        {{-- Filtro por tipo. Link real (não JS): funciona com data-link no SPA,
             sobrevive a F5 e pode ser colado em conversa. --}}
        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex flex-wrap items-center gap-1">
            @foreach($abas as $slug => $aba)
                @php($ativa = $tipo === $slug)
                <a href="{{ $slug === null ? '/app/calculos' : '/app/calculos?tipo='.$slug }}" data-link
                   @if($ativa) aria-current="page" @endif
                   class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded text-xs font-semibold transition-colors
                          text-gray-600 hover:bg-gray-200"
                   @if($ativa) style="background-color: var(--ui-tint-action-bg); color: var(--ui-tint-action-text); border: 1px solid var(--ui-tint-action-border)" @endif>
                    {{ $aba['rotulo'] }}
                    <span class="text-[10px] font-semibold text-gray-400" @if($ativa) style="color: #2563eb" @endif>{{ $aba['contagem'] }}</span>
                </a>
            @endforeach
        </div>

        @if($calculos->isEmpty())
            <div class="px-4 py-12 text-center">
                <p class="text-sm text-gray-500">
                    {{ $tipo === null ? 'Nenhum cálculo salvo ainda.' : 'Nenhum cálculo deste tipo.' }}
                </p>
                <p class="text-xs text-gray-400 mt-1">
                    Use <b>Novo cálculo</b> — os valores são recalculados ao vivo, e você só salva quando os números fecharem.
                </p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-300">
                            <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Tipo</th>
                            <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Título</th>
                            <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Processo</th>
                            <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Cliente</th>
                            <th class="px-3 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Atualizado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($calculos as $c)
                            @php($meta = $tipos[$c->tipo])
                            <tr class="hover:bg-gray-50/50 transition-colors">
                                <td class="px-3 py-2.5 align-top">
                                    <span class="inline-block px-2 py-0.5 rounded text-[10px] font-semibold text-white whitespace-nowrap"
                                          style="background-color: {{ $meta['cor'] }};"
                                          title="{{ $meta['titulo'] }}">{{ $meta['label'] }}</span>
                                </td>
                                <td class="px-3 py-2.5">
                                    <a href="{{ $meta['url'] }}/{{ $c->id }}" data-link
                                       class="font-medium text-gray-900 hover:underline">{{ $c->titulo }}</a>
                                    {{-- Segunda linha: o resumo que CADA tipo sabe dar. Não vira
                                         coluna porque as duas calculadoras não têm um "valor"
                                         comparável — ver o UNION no CalculosController. --}}
                                    <div class="text-[11px] text-gray-500">
                                        @if($c->tipo === 'atualizacao')
                                            {{ $regimeLabels[$c->regime] ?? ($c->regime ?: 'Taxa Legal') }}
                                            · {{ $c->itens_count }} {{ $c->itens_count == 1 ? 'lançamento' : 'lançamentos' }}
                                        @else
                                            {{ $c->duracao_meses }} {{ $c->duracao_meses == 1 ? 'mês' : 'meses' }}
                                            · {{ Dinheiro::brl($c->total_cents / 100) }}
                                            · {{ $c->itens_count }} {{ $c->itens_count == 1 ? 'linha' : 'linhas' }}
                                        @endif
                                    </div>
                                </td>
                                <td class="px-3 py-2.5 align-top text-gray-600 font-mono text-xs">{{ $c->numero_processo ?: '—' }}</td>
                                <td class="px-3 py-2.5 align-top text-gray-600">{{ $c->cliente_nome ?: '—' }}</td>
                                <td class="px-3 py-2.5 align-top text-right text-gray-500 text-xs whitespace-nowrap">
                                    {{ \Illuminate\Support\Carbon::parse($c->updated_at)->format('d/m/Y H:i') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($calculos->hasPages())
                <div class="px-4 py-3 border-t border-gray-200">
                    {{ $calculos->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
</div>

@include('autenticado.partials.modal-novo-calculo')
