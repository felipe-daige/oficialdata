@extends('autenticado.investigacao._painel-estudio', ['titulo' => $dados['produto'], 'painel' => 'Relatórios',
    'voltar' => ['href' => '/app/relatorios/historico'.(App\Http\Controllers\Dashboard\EstudioController::liberado() ? '?estudio=1' : ''), 'rotulo' => 'Relatórios']])
{{-- A espera e o resultado do Conhecer. O desenho é todo de estudio-conhecer-resultado.js; os dados, de TelaConhecer. --}}
@push('painel-head')
    <link rel="stylesheet" href="/css/estudio-conhecer.css?v={{ filemtime(public_path('css/estudio-conhecer.css')) }}">
    <script type="module" src="/js/estudio-conhecer-resultado.js?v={{ filemtime(public_path('js/estudio-conhecer-resultado.js')) }}"></script>
@endpush
@section('painel')
    <div id="crTela" class="crTela" aria-busy="true">
        <section class="crPalco"><div class="crDentro"><p class="crNome">{{ $dados['alvo']['nome'] ?: $dados['alvo']['documento'] }}</p></div></section>
    </div>
    <span id="crFala" class="es-leitor" role="status"></span>
    <div role="status" id="toast" hidden></div>
    <template id="crFigura">{!! file_get_contents(public_path('images/relatorios/'.($dados['alvo']['tipo_pessoa'] === 'PJ' ? 'empresa' : 'pessoa').'.svg')) !!}</template>
    <script type="application/json" id="crDados">@json($dados)</script>
@endsection
