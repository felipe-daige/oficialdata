@php
    // Os textos fixos também estão no esqueleto (estudio-esqueleto-paineis.js). estudio-relatorios.mjs confere que são iguais.
    $curto = fn (float $valor) => str_replace(',00', '', $reais($valor));
    $arte = fn (string $nome) => '<svg class="conArte" data-arte="'.$nome.'" aria-hidden="true"><use href="/images/relatorios/cenas.svg?v='.filemtime(public_path('images/relatorios/cenas.svg')).'#'.$nome.'"/></svg>';
    $certo = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>';
    $seta = '<svg class="conSeta" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>';
    $produtos = [
        'PJ' => ['Conhecer Empresa', 'Ela é confiável?', ['Resposta em uma palavra', 'Processos, dívidas e sócios', 'PDF com comprovantes'], 'empresa', 'empresa'],
        'PF' => ['Conhecer Pessoa', 'Posso confiar nela?', ['Resposta em uma palavra', 'Processos e dívidas', 'PDF com comprovantes'], 'pessoa', 'pessoa'],
        'bens' => ['Encontrar Bens', 'O que ela tem para pagar?', ['Imóveis, terras e marcas', 'Empresas em que é sócia', 'PDF com comprovantes'], 'bens', 'empresa pessoa'],
        'imovel' => ['Conhecer Imóvel', 'Posso comprar?', ['Dono e dívidas na matrícula', 'Situação de quem vende', 'O que fazer antes de assinar'], 'imovel', 'imovel'],
    ];
    $botao = 'button type="button" aria-haspopup="dialog" ';
    $linhas = array_filter([
        ['Contratar Fornecedor', 'Está tudo em dia?', $curto($conhecer['cartoes']['PJ']['preco']), 'fornecedor', 'empresa', $botao.'data-conhecer="PJ" data-relacao="fornecedor"'],
        $conhecer['inquilino'] ? ['Aprovar Inquilino', 'Vai pagar o aluguel?', $curto($conhecer['inquilino']['preco']), 'inquilino', 'pessoa', 'a href="'.e($conhecer['inquilino']['href']).'"'] : null,
        ['Cobrar Devedor', 'Vale a pena cobrar?', $curto($conhecer['cartoes']['PJ']['preco']), 'devedor', 'empresa pessoa', $botao.'data-conhecer="PJ" data-relacao="devedor"'],
        $conhecer['checagem'] ? ['Checagem de Empresa', 'Tem uma lista de CNPJs?', $curto($conhecer['checagem']['preco']).' por empresa', 'empresa', 'empresa',
            $botao.'data-checagem data-tribunais="'.count(\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::chaves()).'"'] : null,
    ]);
    $logo = fn (string $arquivo) => '<span class="conLogo"><img src="/images/orgaos/'.$arquivo.'" alt="" width="18" height="18" decoding="async"></span>';
    $dados = [
        'perguntas' => array_map('array_values', \App\Services\Relatorios\Conhecer\ResultadoConhecer::PERGUNTAS),
        'relacoes' => \App\Models\RelatorioPedido::RELACOES,
        'ufs' => collect(\App\Services\Relatorios\ComposicaoEssencial::UFS)->mapWithKeys(fn ($uf) => [$uf => \App\Support\Uf::nome($uf)])->sort()->all(),
        'precos' => array_intersect_key($conhecer['cartoes'], ['PJ' => 0, 'PF' => 0]),
        'cenas' => '/images/relatorios/cenas.svg?v='.filemtime(public_path('images/relatorios/cenas.svg')),
    ];
@endphp
<script type="application/json" id="conhecerDados">@json($dados)</script>
<div class="odPilulas conFiltro" role="group" aria-label="Quem Você Quer Consultar">
    @foreach(['' => 'Todos', 'empresa' => 'Empresa', 'pessoa' => 'Pessoa', 'imovel' => 'Imóvel'] as $valor => $rotulo)
        <button type="button" class="odPilula" data-filtro="{{ $valor }}" aria-pressed="{{ $valor === '' ? 'true' : 'false' }}">{{ $rotulo }}</button>
    @endforeach
</div>
<div class="conOferta">
    <section class="conCards" aria-labelledby="relPedirTitulo">
        <h2 id="relPedirTitulo" class="es-leitor">Pedir um Relatório</h2>
        @foreach(array_intersect_key($produtos, $conhecer['cartoes']) as $tipo => [$nome, $pergunta, $itens, $cena, $para])
            @php
                $cartao = $conhecer['cartoes'][$tipo];
                $extra = match ($tipo) {
                    'PJ' => ($cartao['credito'] ?? null) ? '+ '.$curto($cartao['credito']).' com crédito' : null,
                    'PF' => ($cartao['credito'] ?? null) ? '+ '.$curto($cartao['credito']).' com crédito e renda' : null,
                    'imovel' => '+ cartório',
                    default => 'Até '.(int) config('relatorios.bens.empresas_inclusas', 5).' empresas incluídas',
                };
            @endphp
            <article class="conCard" data-tipo="{{ $tipo }}" data-para="{{ $para }}">
                <div class="conCena">{!! $arte($cena) !!}</div>
                <div class="conTexto">
                    <h3>{{ $nome }}</h3>
                    <p class="conPergunta">{{ $pergunta }}</p>
                    <ul>@foreach($itens as $item)<li>{!! $certo !!}{{ $item }}</li>@endforeach</ul>
                    <div class="conPreco">
                        <p class="rot">{{ $tipo === 'bens' ? 'A Partir de' : 'Preço' }}</p>
                        <p class="conValor"><b>{{ $curto($cartao['preco']) }}</b>@if($cartao['original']) <s>{{ $curto($cartao['original']) }}</s>@endif</p>
                        <p class="conExtra">{{ $extra }}</p>
                    </div>
                </div>
                @if(isset($cartao['href']))
                    <a class="odBotao principal conPedir" href="{{ $cartao['href'] }}" aria-label="Pedir {{ $nome }}"><span>Pedir</span></a>
                @else
                    <button type="button" class="odBotao principal conPedir" data-conhecer="{{ $tipo }}" aria-haspopup="dialog" aria-label="Pedir {{ $nome }}"><span>Pedir</span></button>
                @endif
                {!! $seta !!}
            </article>
        @endforeach
    </section>
    <section class="conSituacoes" aria-labelledby="conSituacoesTitulo" data-para="empresa pessoa">
        <h2 id="conSituacoesTitulo">Para Cada Situação</h2>
        <div class="conLinhas">
            @foreach($linhas as [$nome, $pergunta, $preco, $cena, $para, $acao])
                <{!! $acao !!} class="conLinha" data-tipo="{{ $cena }}" data-para="{{ $para }}">
                    <span class="conCena">{!! $arte($cena) !!}</span>
                    <span class="conTexto"><b class="conNome">{{ $nome }}</b><span class="conPergunta">{{ $pergunta }}</span><b class="conValor">{{ $preco }}</b></span>
                    {!! $seta !!}
                </{{ str_starts_with($acao, 'a ') ? 'a' : 'button' }}>
            @endforeach
        </div>
    </section>
</div>
<section class="conBreve" aria-labelledby="conBreveTitulo" data-para="empresa pessoa">
    <h2 id="conBreveTitulo">Em Breve</h2>
    <ul>
        <li data-para="empresa pessoa">Acompanhar Carteira</li>
        <li data-para="empresa">Grupo Econômico</li>
        <li data-para="empresa">Comprar Empresa</li>
    </ul>
</section>
<section class="conRecebe" aria-labelledby="conRecebeTitulo">
    <div class="conRecebeTopo">
        <h2 id="conRecebeTitulo">O Que Você Recebe</h2>
        <button type="button" class="odBotao" data-exemplo aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12c4-8 15-8 19 0-4 8-15 8-19 0ZM12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6"/></svg>Ver Exemplo</button>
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
