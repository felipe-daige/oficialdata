{{-- Uma página de processos de um tribunal (`BuscaNacionalResultadoController::processos`).
     Campo por linha, com rótulo (pedido do Felipe, 25/11/2026: a linha única separada por "·" era difícil de ler). --}}
@foreach ($processos as $p)
    <li class="bnr-proc">
        <span class="bnr-proc__topo">
            <span class="bnr-proc__numero">{{ $p['numero'] ?? 'Processo sem número' }}</span>
            @if ($p['distribuicao'])<span class="bnr-proc__data">Distribuído em {{ $p['distribuicao'] }}</span>@endif
        </span>
        @if ($p['classe'])<span class="bnr-proc__classe">{{ $p['classe'] }}</span>@endif
        @if ($p['assunto'] || $p['orgao'])
            <dl class="bnr-proc__campos">
                @if ($p['assunto'])<div><dt>Assunto</dt><dd>{{ $p['assunto'] }}</dd></div>@endif
                @if ($p['orgao'])<div><dt>{{ $p['detalhe_de'] ? 'Órgão no '.$p['detalhe_de'] : 'Órgão' }}</dt><dd>{{ str_replace(' · ', ', ', (string) $p['orgao']) }}</dd></div>@endif
            </dl>
        @endif
        @if (! $p['classe'] && ! $p['assunto'] && ! $p['orgao'] && ! $p['distribuicao'])
            <span class="bnr-proc__det">{{ $p['so_bndt'] ? 'Consta no cadastro de devedores trabalhistas (BNDT)' : 'O tribunal lista só o número' }}</span>
        @endif
    </li>
@endforeach
@if ($proxima)
    <li class="bnr-mais"><button type="button" class="bnr-botao" data-bnr-mais="{{ $proxima }}">Mostrar mais ({{ number_format($restam, 0, ',', '.') }} {{ $restam === 1 ? 'resta' : 'restam' }})</button></li>
@endif
