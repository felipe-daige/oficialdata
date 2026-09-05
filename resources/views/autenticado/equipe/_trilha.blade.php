{{--
    Linha do tempo da conta — usada pela tela de Equipe (fatia recente), pela Atividade da conta
    inteira e pela ficha de uma pessoa. UM markup só: três cópias divergiriam no primeiro ajuste
    de vocabulário, e o vocabulário está todo em `App\Support\TrilhaConta`.

    Variáveis:
      $eventos        Collection|Paginator de AccountActivityLog (com `ator` carregado)
      $mostrarPessoa  bool — falso na ficha individual, onde a pessoa é o título da tela
      $vazio          string — a frase de lista vazia, que muda conforme o filtro da tela
--}}
@php
    $mostrarPessoa = $mostrarPessoa ?? true;
    $vazio = $vazio ?? 'Nenhum registro nesta janela.';
@endphp

@if($eventos->isEmpty())
    <div class="px-4 py-10 text-center">
        <p class="text-sm text-gray-500">{{ $vazio }}</p>
        <p class="text-[11px] text-gray-400 mt-1">A trilha registra páginas abertas, downloads, alterações, consumo de saldo e tentativas barradas.</p>
    </div>
@else
    <ul class="divide-y divide-gray-200">
        @foreach($eventos as $evento)
            @php
                $hex = \App\Support\TrilhaConta::hex($evento->acao);
                $verbo = \App\Support\TrilhaConta::verbo($evento->acao);
                $objeto = \App\Support\TrilhaConta::objeto($evento);
                $valor = \App\Support\TrilhaConta::valor($evento);
                $href = \App\Support\TrilhaConta::href($evento);
                $negado = $evento->acao === \App\Support\TrilhaConta::NEGADO
                    || $evento->acao === \App\Support\TrilhaConta::COTA_ESTOUROU;
            @endphp
            <li class="px-4 py-2.5 flex items-start gap-3 hover:bg-gray-50">
                <div class="w-[86px] shrink-0 pt-0.5">
                    <p class="text-[11px] font-semibold text-gray-700 tabular-nums">{{ $evento->created_at?->format('d/m H:i') }}</p>
                    <p class="text-[10px] text-gray-400">{{ $evento->created_at?->locale('pt_BR')->diffForHumans(['short' => true]) }}</p>
                </div>

                <span class="shrink-0 mt-0.5 px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white whitespace-nowrap"
                      style="background-color:{{ $negado ? '#b91c1c' : $hex }}">{{ $verbo }}</span>

                <div class="min-w-0 flex-1">
                    @if($href)
                        {{-- Sem `data-link`: o destino pode ter virado outra coisa desde a visita,
                             e o SPA trocaria o #app por um erro. Abrir em aba nova preserva a
                             trilha que a pessoa está lendo. --}}
                        <a href="{{ $href }}" target="_blank" rel="noopener"
                           class="text-sm text-gray-900 hover:underline break-words">{{ $objeto }}</a>
                    @else
                        <p class="text-sm {{ $negado ? 'text-red-700' : 'text-gray-900' }} break-words">{{ $objeto }}</p>
                    @endif

                    <p class="text-[11px] text-gray-400 mt-0.5">
                        @if($mostrarPessoa)
                            <span class="font-medium text-gray-500">{{ $evento->ator?->name ?? 'Sistema' }} {{ $evento->ator?->sobrenome }}</span>
                            @if($evento->ip) · @endif
                        @endif
                        @if($evento->ip){{ $evento->ip }}@endif
                        @if(data_get($evento->detalhes, 'status')) · HTTP {{ data_get($evento->detalhes, 'status') }} @endif
                    </p>
                </div>

                @if($valor !== null)
                    <div class="shrink-0 text-right">
                        <p class="text-sm font-bold tabular-nums"
                           style="color:{{ $evento->acao === \App\Support\TrilhaConta::CREDITO ? 'var(--ui-tint-green-text)' : 'var(--ui-tint-amber-text)' }}">
                            {{ $evento->acao === \App\Support\TrilhaConta::CREDITO ? '+' : '−' }} R$ {{ number_format($valor, 2, ',', '.') }}
                        </p>
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
@endif
