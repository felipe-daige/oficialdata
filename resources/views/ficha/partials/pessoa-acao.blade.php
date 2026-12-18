{{--
    O atalho de um tema na ficha da pessoa. No resumo (`curto`) leva ao detalhe desta página ou direto ao formulário; no
    detalhe, ao resultado do pedido. `$t` vem de FichaDaPessoa::ficha()['temas'].
--}}
@if ($t['agora'])
    <a class="pp-acao" href="{{ $t['agora']['link'] }}" aria-label="Acompanhar {{ mb_strtolower($t['rotulo']) }}">Acompanhar</a>
@elseif ($t['consultado'] && $curto)
    <a class="pp-acao" href="#tema-{{ $t['tema'] }}" aria-label="Ver {{ mb_strtolower($t['rotulo']) }}">Ver</a>
@elseif ($t['consultado'] && count($t['abrir']) === 1)
    <div class="pp-acoes-resultado">
        @include('ficha.partials.pessoa-reconsultar', ['pedido' => $pedidosPorLink[$t['abrir'][0]['link']] ?? null])
        <a class="pp-acao" href="{{ $t['abrir'][0]['link'] }}" aria-label="Abrir o resultado de {{ mb_strtolower($t['rotulo']) }}">@include('ficha.partials.icone', ['nome' => 'olho']) {{ $t['abrir'][0]['rotulo'] }}</a>
    </div>
@elseif ($t['abrir'] !== [] && ! $t['consultado'])
    <a class="pp-acao" href="{{ $t['abrir'][0]['link'] }}">{{ $t['abrir'][0]['rotulo'] }}</a>
@elseif (! $t['consultado'] && count($t['consultar']) === 1)
    @php($oferta = $t['consultar'][0])
    {{-- Abre na gaveta; data-titulo é o título dela (js/ficha-painel.js). --}}
    <a class="pp-acao pp-acao--pedir" href="{{ $oferta['url'] }}" data-relatorio data-titulo="{{ $oferta['nome'] }}" data-apoio="{{ ($oferta['botao'] === 'Ver relatório') ? ($oferta['emissor'] ?? '') : '' }}" aria-label="{{ $oferta['botao'] }} sobre {{ mb_strtolower($t['rotulo']) }}">
        <span hidden data-selo>@include('ficha.partials.icone', ['nome' => $oferta['icone'] ?? 'documento'])</span>
        {{ $oferta['botao'] }}
    </a>
@elseif (! $t['consultado'] && $t['consultar'] !== [])
    <a class="pp-acao pp-acao--pedir" href="#tema-{{ $t['tema'] }}" aria-label="Consultar {{ mb_strtolower($t['rotulo']) }}">Consultar</a>
@endif
