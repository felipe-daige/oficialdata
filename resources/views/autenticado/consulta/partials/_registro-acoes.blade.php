{{-- O passo seguinte DAQUELE registro, dentro da linha dele. Hoje: visualização e inteiro teor de
     cada matrícula da Pesquisa Prévia (`ResultadoDetalhePresenter::atalhosMatriculaPrevia`).
     🔴 Nada aqui cobra — "Cotar" é link para o painel à la carte com o imóvel preenchido, e quem cota
     e debita é ele. O preço é o REAL daquele cartório (mesmo cálculo do checkout) ou nenhum — nunca piso de vitrine. --}}
@if(! empty($acoesRegistro))
    <div class="mt-2.5 flex flex-wrap items-center gap-2" data-previa-atalho>
        @foreach($acoesRegistro as $acao)
            @if($acao['estado'] === 'cotar')
                <a href="{{ $acao['url'] }}" data-link
                   title="{{ $acao['titulo'] }}{{ $acao['preco_label'] ? ' — '.$acao['preco_label'] : '' }}"
                   class="inline-flex min-h-10 items-center gap-1.5 rounded border px-3 py-1.5 text-sm font-semibold hover:underline"
                   style="border-color: var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg); color: var(--ui-action)">
                    {{ $acao['rotulo'] }}
                    @if($acao['preco_label'])
                        <span class="font-normal" style="color: var(--ui-tint-action-text)">· {{ $acao['preco_label'] }}</span>
                    @elseif(! empty($acao['preco_nota']))
                        <span class="font-normal" style="color: var(--ui-tint-action-text)">· {{ $acao['preco_nota'] }}</span>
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
