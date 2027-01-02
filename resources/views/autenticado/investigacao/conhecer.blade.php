@extends('autenticado.investigacao._painel-estudio', ['titulo' => $dados['produto'], 'painel' => 'Relatórios',
    'voltar' => ['href' => '/app/relatorios/historico'.(App\Http\Controllers\Dashboard\EstudioController::liberado() ? '?estudio=1' : ''), 'rotulo' => 'Relatórios']])
{{-- A espera e o resultado do Conhecer. O desenho é todo de estudio-conhecer-resultado.js; os dados, de TelaConhecer. --}}
@push('painel-head')
    <link rel="stylesheet" href="/css/estudio-conhecer.css?v={{ filemtime(public_path('css/estudio-conhecer.css')) }}">
    <script type="module" src="/js/estudio-conhecer-resultado.js?v={{ filemtime(public_path('js/estudio-conhecer-resultado.js')) }}"></script>
    @isset($dados['gaveta_processo'])
        <link rel="stylesheet" href="/css/estudio-ficha-partes.css?v={{ filemtime(public_path('css/estudio-ficha-partes.css')) }}">
        <link rel="stylesheet" href="/css/estudio-processo-gaveta.css?v={{ filemtime(public_path('css/estudio-processo-gaveta.css')) }}">
        <script defer src="/js/estudio-processo-gaveta.js?v={{ filemtime(public_path('js/estudio-processo-gaveta.js')) }}"></script>
    @endisset
@endpush
@section('painel')
    {{-- Quem chega pelo e-mail vê a forma da tela antes do script. As medidas são as de `resultadoConhecer`, em
         estudio-esqueleto-paineis.js, que cobre a chegada por Meus Pedidos. --}}
    @php
        $pessoa = $dados['alvo']['tipo_pessoa'];
        $nome = $dados['alvo']['nome'];
        $barra = fn (string $largura, string $altura = '.74em') => '<span class="es-barra" style="width:'.$largura.';height:'.$altura.'"></span>';
        $caixa = fn (string $largura, string $altura, string $raio) => '<span class="es-caixa" style="width:'.$largura.';height:'.$altura.';border-radius:'.$raio.'"></span>';
        $quem = '<div class="crQuem"><span class="crIniciais" data-pessoa="'.$pessoa.'"></span><div><p class="crNome">'.e($nome ?: $dados['alvo']['documento']).'</p><p class="crDoc">'.e($nome ? $dados['alvo']['documento'] : $dados['produto']).'</p></div></div>';
        $quadro = '<div class="crQuadro" data-pessoa="'.$pessoa.'"><div class="crDesenho">'.$caixa('100%', '100%', '16px').'</div><div class="crLinhas">'
            .str_repeat('<div class="crLinha"><span class="crTexto">'.$barra('130px').$barra('170px', '18px').'</span>'.$caixa('30px', '30px', '50%').'</div>', 6).'</div></div>';
    @endphp
    <div id="crTela" class="crTela" data-estado="{{ $dados['estado'] }}" aria-busy="true">
        <span class="es-leitor">Carregando o relatório</span>
        <div aria-hidden="true">
            @if($dados['estado'] === 'pronto')
                <nav class="odAbas colunas crAbas">@foreach(['Resposta', 'Achados', 'Fontes', $pessoa === 'PJ' ? 'Sócios' : 'Empresas', 'Mudanças'] as $aba)<span class="odAba"><svg viewBox="0 0 24 24"></svg>{{ $aba }}</span>@endforeach</nav>
                <section class="crPalco"><div class="crDentro"><div class="crResposta">{!! $quem !!}<p class="crPergunta">{{ $dados['pergunta'] }}</p>
                    <div class="crVeredito">{!! $caixa('var(--cr-bola)', 'var(--cr-bola)', '50%').$barra('210px', '34px') !!}</div><p class="crFrase">{!! $barra('88%') !!}<br>{!! $barra('46%') !!}</p>
                    <div class="crVidros">{!! $caixa('146px', '46px', '12px').$caixa('148px', '46px', '12px') !!}</div></div>{!! $quadro !!}</div></section>
                <div class="crDentro crCorpo"><section class="crCard crPassos"><header><h2>Próximos Passos</h2></header><div>
                    {!! str_repeat('<div class="crPasso">'.$caixa('40px', '38px', '12px').'<span class="crTexto">'.$barra('190px', '16px').$barra('240px').'</span></div>', 3) !!}</div></section></div>
            @elseif($dados['estado'] === 'espera')
                <section class="crEspera">{!! $quem !!}<div class="crPalco"><div class="crPassoAPasso">{!! $quadro !!}</div>
                    <div class="crLado"><div class="crAnel">{!! $caixa('100%', '100%', '50%') !!}</div><div class="crAgora"><h2>Consultando</h2>{!! $barra('200px') !!}</div></div></div></section>
            @else
                <section class="crEspera">{!! $quem !!}<div class="crPalco crRecado">{!! $caixa('72px', '72px', '50%').$barra('260px', '28px').$barra('220px') !!}</div></section>
            @endif
        </div>
    </div>
    <span id="crFala" class="es-leitor" role="status"></span>
    <div role="status" id="toast" hidden></div>
    <template id="crFigura">{!! file_get_contents(public_path('images/relatorios/'.($dados['alvo']['tipo_pessoa'] === 'PJ' ? 'empresa' : 'pessoa').'.svg')) !!}</template>
    <script type="application/json" id="crDados">@json($dados)</script>
@endsection
