{{-- O passo seguinte DAQUELE registro, dentro da linha dele. Hoje: visualização e inteiro teor de
     cada matrícula da Pesquisa Prévia (`ResultadoDetalhePresenter::atalhosMatriculaPrevia`).
     🔴 Nada aqui cobra — "Cotar" é link para o painel à la carte com o imóvel preenchido, e quem cota
     e debita é ele. O preço é o REAL daquele cartório (mesmo cálculo do checkout) ou o piso nacional MEDIDO, com
     "a partir de" — os dois vêm do `OfertasPatrimonio`. --}}
@php $processoRegistro = $processoRegistro ?? null; @endphp
@if(! empty($acoesRegistro) || ! empty($processoRegistro['numero']))
    <div class="mt-2.5 flex flex-wrap items-center gap-2" data-previa-atalho>
        @if(! empty($processoRegistro['numero']))
            {{-- "Monitorar" do processo listado (spec: docs/produtos/monitoramento-processos/monitorar-a-partir-do-card.md).
                 O número vem ESTRUTURADO do presenter (`comProcessosMonitoraveis`), nunca de regex aqui.
                 O clique só abre a prévia, que não cobra; o que é possível (processo, vigilância da
                 parte, "ainda não cobrimos") é perguntado às fontes na hora. `onclick` inline porque
                 este partial também chega por AJAX (perfil, clearance, EFD), onde não há listener. --}}
            <button type="button"
                    data-monitorar-card
                    data-foco="processo"
                    data-numero="{{ $processoRegistro['numero'] }}"
                    data-numero-formatado="{{ $processoRegistro['numero_formatado'] ?? $processoRegistro['numero'] }}"
                    data-campos="{{ json_encode($processoRegistro['campos'] ?? [], JSON_UNESCAPED_UNICODE) }}"
                    @if(! empty($processoRegistro['resultado_id'])) data-resultado-id="{{ $processoRegistro['resultado_id'] }}" @endif
                    onclick="window.monitorarDoCard ? window.monitorarDoCard(this) : (window.location.href = '/app/processos')"
                    class="inline-flex min-h-10 items-center gap-1.5 rounded border px-3 py-1.5 text-sm font-semibold hover:underline"
                    style="border-color: var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg); color: var(--ui-action)">
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>
                </svg>
                Cotar monitoramento processual
            </button>
        @endif
        @foreach(($acoesRegistro ?? []) as $acao)
            @if($acao['estado'] === 'cotar')
                <a href="{{ $acao['url'] }}" data-link
                   title="{{ $acao['titulo'] }}{{ $acao['preco_label'] ? ' — '.$acao['preco_label'] : '' }}"
                   class="inline-flex min-h-10 items-center gap-1.5 rounded border px-3 py-1.5 text-sm font-semibold hover:underline"
                   style="border-color: var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg); color: var(--ui-action)">
                    {{ $acao['rotulo'] }}
                    @if($acao['preco_label'])
                        <span class="font-normal" style="color: var(--ui-tint-action-text)">· {{ $acao['preco_label'] }}</span>
                    @endif
                </a>
                @if(! empty($acao['alerta']))
                    <span class="text-sm" style="color: var(--ui-tint-amber-text)">{{ $acao['alerta'] }}</span>
                @endif
            @elseif($acao['estado'] === 'comprado')
                {{-- PDF abre fora do SPA: o interceptor não navega arquivo. --}}
                <a href="{{ $acao['url'] }}" target="_blank" rel="noopener"
                   title="{{ $acao['titulo'] }} já comprada"
                   class="inline-flex min-h-10 items-center gap-1.5 rounded border border-gray-200 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700 hover:underline">
                    {{ $acao['rotulo'] }}
                </a>
            @else
                <span class="inline-flex min-h-10 items-center rounded border border-gray-200 bg-white px-3 py-1.5 text-sm text-gray-600">
                    {{ $acao['rotulo'] }}
                </span>
            @endif
        @endforeach
    </div>
@endif
