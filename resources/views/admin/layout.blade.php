{{--
    Casca do admin novo (docs/produtos/admin/README.md): página inteira,
    sem SPA e sem o layout antigo. Tokens de cor e tipo do estudio-base.css; o resto no admin.css.

    A tela estende este layout e passa:
      $aba           chave da aba atual (hoje, clientes, consultas, dinheiro, fontes, ofertas, sistema)
      $gavetaAberta  opcional, id da gaveta que abre ao carregar
    A gaveta que abre ao carregar sai, nesta ordem, de: old('_gaveta') (o formulário que voltou com
    erro de validação; só existe nesse retorno, então é o sinal mais novo e vence o da página),
    $gavetaAberta e ?gaveta=<id>.
    Seções: titulo, subtitulo, conteudo. Gavetas entram por push na pilha "gavetas".
    O retorno das ações (status e erros do back()) sai no topo do conteúdo, em partials/avisos.
--}}
@php
    $abasAdmin = \App\Support\Admin\MenuAdmin::itens($aba ?? '');
    $gavetaInicial = old('_gaveta') ?? $gavetaAberta ?? request()->query('gaveta');
    $gavetaInicial = is_string($gavetaInicial) ? trim($gavetaInicial) : '';
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="noindex">
<title>@hasSection('titulo')@yield('titulo'), Admin OficialData @else Admin OficialData @endif</title>
<script>
    // Tema antes da primeira pintura: a classe vai no html aqui e o admin.js a copia para o body.
    try { if (localStorage.getItem('od-admin-tema') === 'escuro') document.documentElement.classList.add('dark'); } catch (e) {}
</script>
<link rel="stylesheet" href="/css/estudio-base.css?v={{ filemtime(public_path('css/estudio-base.css')) }}">
<link rel="stylesheet" href="/css/admin.css?v={{ filemtime(public_path('css/admin.css')) }}">
<link rel="stylesheet" href="/css/confirmar.css?v={{ filemtime(public_path('css/confirmar.css')) }}">
@stack('estilos')
<script defer src="/js/confirmar.js?v={{ filemtime(public_path('js/confirmar.js')) }}"></script>
<script defer src="/js/admin.js?v={{ filemtime(public_path('js/admin.js')) }}"></script>
</head>
<body class="adm" @if ($gavetaInicial !== '') data-gaveta-aberta="{{ $gavetaInicial }}" @endif>
<div class="adm-casca">
    @include('admin.partials.rail', ['abas' => $abasAdmin])
    <div class="adm-principal">
        @include('admin.partials.cabecalho', ['abas' => $abasAdmin])
        <main class="adm-conteudo" id="conteudo">
            @include('admin.partials.avisos')
            @yield('conteudo')
        </main>
    </div>
</div>
@stack('gavetas')
<x-modal-rolagem />
</body>
</html>
