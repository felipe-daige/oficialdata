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
        <p class="text-sm text-gray-500 mt-1">A trilha registra páginas abertas, downloads, alterações, consumo de saldo e tentativas barradas.</p>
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
            {{-- Quatro colunas numa linha só a partir de `sm`; no celular vira cabeçalho
                 (quando · o quê · quanto) + o objeto embaixo, com a linha inteira para ele.
                 Enquanto foi uma linha só em toda largura, as três colunas fixas somavam ~297px
                 e num 390px sobravam 27px para o texto — que, com `break-words`, saía com duas
                 letras por linha. Medido: `objeto` 27.1px × 222px de altura. --}}
            <li class="px-4 py-2.5 flex flex-wrap items-start gap-x-3 gap-y-1.5 sm:flex-nowrap sm:gap-3 hover:bg-gray-50">
                <div class="shrink-0 flex items-baseline gap-1.5 sm:block sm:w-[86px] sm:pt-0.5">
                    <p class="text-sm font-semibold text-gray-700 tabular-nums">{{ $evento->created_at?->format('d/m H:i') }}</p>
                    <p class="text-sm text-gray-500">{{ $evento->created_at?->locale('pt_BR')->diffForHumans(['short' => true]) }}</p>
                </div>

                {{-- `whitespace-nowrap` só no desktop: verbo longo ("Emitiu token de API", 154px)
                     no celular tem de poder quebrar, senão come a linha inteira do cabeçalho. --}}
                <span class="shrink-0 sm:mt-0.5 sm:w-48 sm:text-center"><span class="inline-block px-2 py-0.5 rounded text-sm font-semibold text-white sm:whitespace-nowrap"
                      style="background-color:{{ $negado ? '#b91c1c' : $hex }}">{{ $verbo }}</span></span>

                @if($valor !== null)
                    {{-- No celular fecha o cabeçalho pela direita (`ml-auto`); no desktop volta à
                         ponta da linha, depois do objeto (`sm:order-last`) — daí vir antes no DOM. --}}
                    <div class="shrink-0 ml-auto text-right sm:order-last">
                        <p class="text-sm font-bold tabular-nums"
                           style="color:{{ $evento->acao === \App\Support\TrilhaConta::CREDITO ? 'var(--ui-tint-green-text)' : 'var(--ui-tint-amber-text)' }}">
                            {{ $evento->acao === \App\Support\TrilhaConta::CREDITO ? '+' : '−' }} R$ {{ number_format($valor, 2, ',', '.') }}
                        </p>
                    </div>
                @endif

                {{-- `w-full` é o que força a quebra no celular: sem ele o objeto disputa a mesma
                     linha das colunas fixas e volta a ser uma coluna de uma letra. --}}
                <div class="w-full min-w-0 sm:w-auto sm:flex-1">
                    @if($href)
                        {{-- Sem `data-link`: o destino pode ter virado outra coisa desde a visita,
                             e o SPA trocaria o #app por um erro. Abrir em aba nova preserva a
                             trilha que a pessoa está lendo. --}}
                        <a href="{{ $href }}" target="_blank" rel="noopener"
                           class="text-sm text-gray-900 hover:underline break-words">{{ $objeto }}</a>
                    @else
                        <p class="text-sm {{ $negado ? 'text-red-700' : 'text-gray-900' }} break-words">{{ $objeto }}</p>
                    @endif

                    <p class="text-sm text-gray-500 mt-0.5">
                        @if($mostrarPessoa)
                            <span class="font-medium text-gray-500">{{ $evento->ator?->name ?? 'Sistema' }} {{ $evento->ator?->sobrenome }}</span>
                            @if($evento->ip) · @endif
                        @endif
                        @if($evento->ip){{ $evento->ip }}@endif
                        @if(data_get($evento->detalhes, 'status')) · HTTP {{ data_get($evento->detalhes, 'status') }} @endif
                    </p>
                </div>
            </li>
        @endforeach
    </ul>
@endif
