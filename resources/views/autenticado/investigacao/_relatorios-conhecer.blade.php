@php
    // Os textos fixos também estão no esqueleto (estudio-esqueleto-paineis.js). estudio-relatorios.mjs confere que são iguais.
    $curto = fn (float $valor) => str_replace(',00', '', $reais($valor));
    $arte = fn (string $nome) => '<svg class="conArte" width="112" height="202" data-arte="'.$nome.'" aria-hidden="true"><use href="/images/relatorios/cenas.svg?v='.filemtime(public_path('images/relatorios/cenas.svg')).'#'.$nome.'"/></svg>';
    $seta = '<svg class="conSeta" width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>';
    $produtos = [
        'PJ' => ['Conhecer Empresa', 'Ela é confiável?', 'Por empresa', 'empresa'],
        'PF' => ['Conhecer Pessoa', 'Posso confiar nela?', 'Por pessoa', 'pessoa'],
        'bens' => ['Encontrar Bens', 'O que tem para pagar?', 'Até '.(int) config('relatorios.bens.empresas_inclusas', 5).' empresas', 'bens'],
        'imovel' => ['Conhecer Imóvel', 'Posso comprar?', '+ cartório', 'imovel'],
    ];
    $checagemRestrita = ($conhecer['checagem']['estado'] ?? null) === 'restrita';
    $botao = 'button type="button" aria-haspopup="dialog" ';
    $linhas = array_filter([
        ['Contratar Fornecedor', 'Está tudo em dia?', $botao.'data-relacao="fornecedor"'],
        $conhecer['inquilino'] ? ['Aprovar Inquilino', 'Vai pagar o aluguel?', 'a href="'.e($conhecer['inquilino']['href']).'"'] : null,
        ['Cobrar Devedor', 'Vale a pena cobrar?', $botao.'data-relacao="devedor"'],
        $conhecer['checagem'] && ! $checagemRestrita ? ['Checagem de Empresa', 'Tem uma lista de CNPJs?',
            $botao.'data-checagem data-tribunais="'.count(\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::chaves()).'"'] : null,
    ]);
    $logo = fn (string $arquivo) => '<span class="conLogo"><img src="/images/orgaos/'.$arquivo.'" alt="" width="18" height="18" decoding="async"></span>';
    $dados = [
        'perguntas' => array_map('array_values', \App\Services\Relatorios\Conhecer\ResultadoConhecer::PERGUNTAS),
        'relacoes' => \App\Models\RelatorioPedido::RELACOES,
        'precos' => array_intersect_key($conhecer['cartoes'], ['PJ' => 0, 'PF' => 0]),
        'creditoRestrito' => $conhecer['credito_restrito'] ?? null,
        'cenas' => '/images/relatorios/cenas.svg?v='.filemtime(public_path('images/relatorios/cenas.svg')),
    ];
@endphp
<script type="application/json" id="conhecerDados">@json($dados)</script>
<div class="conPagina">
    <div class="conOferta">
        <section aria-labelledby="relPedirTitulo">
            <h2 id="relPedirTitulo">O Que Você Quer Saber?</h2>
            <div class="conCards">
                @foreach(array_intersect_key($produtos, $conhecer['cartoes']) as $tipo => [$nome, $pergunta, $extra, $cena])
                    @php($cartao = $conhecer['cartoes'][$tipo])
                    <{!! isset($cartao['href']) ? 'a href="'.e($cartao['href']).'"' : 'button type="button" aria-pressed="true" data-conhecer="'.$tipo.'"' !!} class="conCard" data-tipo="{{ $tipo }}">
                        <span class="conCena">{!! $arte($cena) !!}</span>
                        <span class="conTexto"><b class="conNome">{{ $nome }}</b><span class="conPergunta">{{ $pergunta }}</span>
                            <span class="conPreco"><b>{{ $curto($cartao['preco']) }}</b>@if($cartao['original']) <s>{{ $curto($cartao['original']) }}</s>@endif <span>{{ $extra }}</span></span></span>
                        @if(isset($cartao['href'])){!! $seta !!}@else<span class="conCheck" data-icon="check"></span>@endif
                    </{{ isset($cartao['href']) ? 'a' : 'button' }}>
                @endforeach
            </div>
        </section>
        <section class="conSituacoes" aria-labelledby="conSituacoesTitulo">
            <h2 id="conSituacoesTitulo">Para Cada Situação</h2>
            <div class="conLinhas">
                @foreach($linhas as [$nome, $pergunta, $acao])
                    <{!! $acao !!} class="conLinha">
                        <span class="conTexto"><b class="conNome">{{ $nome }}</b><span class="conPergunta">{{ $pergunta }}</span></span>
                        {!! $seta !!}
                    </{{ str_starts_with($acao, 'a ') ? 'a' : 'button' }}>
                @endforeach
                @if($checagemRestrita)
                    <button type="button" class="conLinha" aria-haspopup="dialog" data-consulta-fechada="checagem" data-acesso="{{ $conhecer['checagem']['pedir_acesso_url'] }}">
                        <span class="conTexto"><b class="conNome">Checagem de Empresa</b><span class="conPergunta">Tem uma lista de CNPJs?</span></span>
                        {!! $seta !!}
                    </button>
                @endif
            </div>
        </section>
    </div>
    <div id="conFichas" class="conFichas"></div>
</div>
<template id="conFichasTemplate">
    @foreach(['estudio-base', 'estudio-catalogo', 'estudio-identidade', 'estudio-esqueleto', 'estudio-gaveta'] as $css)
        <link rel="stylesheet" href="/css/{{ $css }}.css?v={{ filemtime(public_path("css/$css.css")) }}">
    @endforeach
    <div class="surface soFichas">
        <div id="target"></div><div id="falta" class="mobile"></div>
        <x-estudio.fichas />
        <div id="cart" class="mobile cart between"></div>
        <dialog id="drawer" aria-labelledby="drawerTitle"></dialog>
    </div>
</template>
<section class="conBreve" aria-labelledby="conBreveTitulo">
    <h2 id="conBreveTitulo">Em Breve</h2>
    <ul>
        <li>Acompanhar Carteira</li>
        <li>Grupo Econômico</li>
        <li>Comprar Empresa</li>
    </ul>
</section>
<section class="conRecebe" aria-labelledby="conRecebeTitulo">
    <div class="conRecebeTopo">
        <h2 id="conRecebeTitulo">O Que Você Recebe</h2>
        <button type="button" class="odBotao" data-exemplo aria-haspopup="dialog"><span class="conIcone" data-icon="olho"></span>Ver Exemplo</button>
    </div>
    <div class="conProvas">
        <article>
            <div class="conMostra conResposta" aria-hidden="true"><span>Posso Aceitar?</span><b><i>!</i>Pontos de Atenção</b></div>
            <div><h3>Uma Resposta Direta</h3><p>Se pode seguir, conferir ou parar.</p></div>
        </article>
        <article>
            <div class="conMostra conAchados" aria-hidden="true"><b>{!! $logo('tjsp.png') !!}2 Processos</b><b>{!! $logo('mini/justica-trabalho.webp') !!}Nada Consta</b></div>
            <div><h3>Cada Achado por Dentro</h3><p>Abra o processo e veja quem cobra e quanto.</p></div>
        </article>
        <article>
            <div class="conMostra conFolhas" aria-hidden="true"><i>{!! $logo('mini/pgfn.webp') !!}</i><i>{!! $logo('mini/receita-federal.webp') !!}</i></div>
            <div><h3>PDF com Comprovantes</h3><p>Pronto para guardar ou enviar.</p></div>
        </article>
    </div>
</section>
<div role="status" id="toast" hidden></div>
