<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Cálculo no assistente</title>
    @vite(['resources/css/app.css'])
    <style>
        html, body { margin:0; min-height:100%; background:var(--ui-surface); color:var(--ui-text); font-family:var(--font-sans,Archivo,sans-serif); }
        #calc-assistente.ca-container { padding:12px; }
        #custo-processo { padding:12px; }
        .min-h-screen { min-height:0; }
        [data-calculo-retorno], .rt-back { display:none!important; }
        .ca-cabecalho, .cp-cabecalho, .rt-header, [data-autosave-status], [data-autosave-repetir], [data-autosave-reabrir] { display:none!important; }
        #editor-estado { position:sticky; top:0; z-index:50; padding:8px 12px; background:var(--ui-surface); border-bottom:1px solid var(--ui-border); font-size:14px; }
        #editor-estado:empty { display:none; }
    </style>
    <script type="application/json" id="editor-config">{!! json_encode($configuracao, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    <link rel="stylesheet" href="/css/confirmar.css?v={{ filemtime(public_path('css/confirmar.css')) }}">
    <script src="/js/confirmar.js?v={{ filemtime(public_path('js/confirmar.js')) }}"></script>
    <script src="/js/assistente-calculo-editor.js?v={{ filemtime(public_path('js/assistente-calculo-editor.js')) }}"></script>
<script>{!! file_get_contents(resource_path('js/downloads.js')) !!}</script>
</head>
<body>
    <p id="editor-estado" role="status"></p>
    @include($editorView, $editorDados)
</body>
</html>
