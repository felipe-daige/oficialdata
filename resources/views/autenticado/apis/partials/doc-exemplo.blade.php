{{-- Card de exemplo da documentação canônica (21/11/2026): pedido em cima, resposta embaixo.
     O MESMO componente em Requisição, Resposta e Preço; os dados vêm de PaginaEndpointApi::cards().
     As abas de linguagem são sincronizadas entre todos os cards pelo script da página. --}}
<div class="epd-exemplo" data-epd-card="{{ $card['passo'] }}">
    <div class="epd-ex-cab">
        <div class="epd-ex-nome"><b>{{ $card['metodo'] }}</b>{{ $card['caminho'] }}</div>
        @if (count($card['codigos']) > 1)
            <div class="epd-abas" role="group" aria-label="Linguagem do exemplo">
                @foreach ($card['codigos'] as $lang => $ex)
                    <button type="button" data-aba-codigo="{{ $lang }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $ex['rotulo'] }}</button>
                @endforeach
            </div>
        @endif
        <button type="button" class="epd-btn" data-epd-copiar="req">Copiar</button>
    </div>
    @foreach ($card['codigos'] as $lang => $ex)
        <pre data-pane-codigo="{{ $lang }}" @unless ($loop->first) hidden @endunless><code>{!! $ex['html'] !!}</code></pre>
    @endforeach

    <div class="epd-ex-meio">
        <span>Resposta</span>
        <div class="epd-abas" role="group" aria-label="Código da resposta">
            @foreach ($card['respostas'] as $r)
                <button type="button" data-epd-resp="{{ $r['id'] }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $r['id'] }}</button>
            @endforeach
        </div>
        <button type="button" class="epd-btn" data-epd-copiar="resp">Copiar</button>
    </div>
    @foreach ($card['respostas'] as $r)
        @php $longo = $r['linhas'] > 20; @endphp
        <div data-epd-resp-pane="{{ $r['id'] }}" @unless ($loop->first) hidden @endunless>
            <div class="epd-recorte {{ $longo ? 'is-fechado' : '' }}"><pre><code>{!! $r['html'] !!}</code></pre></div>
            <div class="epd-ex-pe">
                <p>{!! $r['legenda'] !!}</p>
                @if ($longo)
                    <button type="button" class="epd-btn" data-epd-expandir aria-expanded="false"
                            data-rotulo-fechado="Ver tudo, {{ $r['linhas'] }} linhas" data-rotulo-aberto="Recolher">Ver tudo, {{ $r['linhas'] }} linhas</button>
                @endif
            </div>
        </div>
    @endforeach
</div>
