{{--
    O atalho de um tema na ficha da pessoa. No resumo (`curto`) leva ao detalhe desta página ou direto ao formulário; no
    detalhe, ao resultado do pedido. `$t` vem de FichaDaPessoa::ficha()['temas'].
--}}
@if ($t['agora'])
    <a class="pp-acao" href="{{ $t['agora']['link'] }}" aria-label="Acompanhar {{ mb_strtolower($t['rotulo']) }}">Acompanhar</a>
@elseif ($t['consultado'] && $curto)
    <a class="pp-acao" href="#tema-{{ $t['tema'] }}" aria-label="Ver {{ mb_strtolower($t['rotulo']) }}">Ver</a>
@elseif ($t['consultado'] && count($t['abrir']) === 1)
    <a class="pp-acao" href="{{ $t['abrir'][0]['link'] }}" aria-label="Abrir o resultado de {{ mb_strtolower($t['rotulo']) }}">{{ $t['abrir'][0]['rotulo'] }} @include('ficha.partials.icone', ['nome' => 'seta'])</a>
@elseif ($t['abrir'] !== [] && ! $t['consultado'])
    <a class="pp-acao" href="{{ $t['abrir'][0]['link'] }}">{{ $t['abrir'][0]['rotulo'] }}</a>
@elseif (! $t['consultado'] && count($t['consultar']) === 1)
    {{-- Abre na gaveta; data-titulo é o título dela (js/ficha-painel.js). --}}
    <a class="pp-acao pp-acao--pedir" href="{{ $t['consultar'][0]['url'] }}" data-relatorio data-titulo="{{ $t['consultar'][0]['nome'] }}" data-apoio="{{ $t['consultar'][0]['emissor'] ?? '' }}" aria-label="Consultar {{ mb_strtolower($t['rotulo']) }}">Consultar</a>
@elseif (! $t['consultado'] && $t['consultar'] !== [])
    <a class="pp-acao pp-acao--pedir" href="#tema-{{ $t['tema'] }}" aria-label="Consultar {{ mb_strtolower($t['rotulo']) }}">Consultar</a>
@endif
