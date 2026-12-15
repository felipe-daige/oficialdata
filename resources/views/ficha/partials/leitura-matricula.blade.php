{{-- A matrícula explicada (15/12/2026): o que está em vigor primeiro, depois os donos, o que olhar e o que já foi cancelado.
     Cada item leva o ato, para conferir no PDF. `$l` vem de AreaFicha::leitura(). --}}
@if ($l['estado'] === 'lendo')
    <section class="a-achados a-lendo" data-lendo role="status">
        <x-arquivo-andamento modo="ler" :tamanho="84" />
        <div>
            <p class="a-resumo">Estamos lendo a matrícula para explicar.</p>
            <p class="a-fina">O PDF já está pronto para baixar. A explicação costuma chegar em 1 ou 2 minutos, nesta tela.</p>
        </div>
    </section>
@elseif ($l['estado'] !== 'concluida')
    <section class="a-achados">
        <p class="a-resumo">O documento do cartório está pronto.</p>
        <p class="a-fina">Não conseguimos explicar esta matrícula com segurança. O PDF está completo.</p>
    </section>
@else
    <section class="a-achados" data-tom="{{ $l['tom'] }}">
        @forelse ($l['vigentes'] as $o)
            <div class="a-leitura__onus">
                <p class="a-resumo">{{ $o['titulo'] }}</p>
                <p>{{ $o['texto'] }}@if ($o['ato']) <span class="a-datilo a-leitura__ato">{{ $o['ato'] }}</span>@endif</p>
            </div>
        @empty
            <p class="a-resumo">{{ $l['semOnus'] }}</p>
        @endforelse
        @if ($l['alertas'] !== [])
            <ul class="a-motivos">@foreach ($l['alertas'] as $a)<li><span class="a-tom-{{ $a['tom'] }}" aria-hidden="true"></span>{{ $a['texto'] }}</li>@endforeach</ul>
        @endif
    </section>
    @if ($l['donos'] !== [])
        <section class="a-leitura">
            <h3>Quem é dono hoje</h3>
            <ul>
                @foreach ($l['donos'] as $d)
                    <li><span><strong>{{ $d['nome'] }}</strong>@if ($d['fracao']), {{ $d['fracao'] }}@endif @if ($d['estado'])<span class="a-fina">{{ $d['estado'] }}</span>@endif</span>@if ($d['ato'])<span class="a-datilo a-leitura__ato">{{ $d['ato'] }}</span>@endif</li>
                @endforeach
            </ul>
        </section>
    @endif
    @if ($l['cancelados'] !== [])
        <section class="a-leitura">
            <h3>Já cancelado</h3>
            <ul>
                @foreach ($l['cancelados'] as $o)
                    <li><span>{{ $o['texto'] }}</span>@if ($o['ato'])<span class="a-datilo a-leitura__ato">{{ $o['ato'] }}</span>@endif</li>
                @endforeach
            </ul>
        </section>
    @endif
    @if ($l['consultar'])
        <section class="a-achados a-leitura__donos">
            <p><strong>Os donos têm dívida ou processo?</strong> A matrícula não diz. O Posso comprar? consulta os dois.</p>
            <a class="a-btn a-btn--linha" href="{{ $l['consultar'] }}">Consultar os donos</a>
        </section>
    @endif
    <p class="a-fina">{{ $l['ressalva'] }}</p>
@endif
