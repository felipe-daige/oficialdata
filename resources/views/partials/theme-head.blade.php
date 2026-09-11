@php($temaLiberado = \App\Support\Marca::requisicaoNoHostApi() || (bool) (auth()->user()?->is_admin))
{{--
    Tema antes da primeira pintura. O script é intencionalmente inline e vem antes do CSS:
    carregar a preferência depois do bundle produziria um clarão branco no modo escuro.

    No host dedicado da API o tema está liberado para todos. Nos demais hosts, a liberação
    assistida continua restrita a admin: quem não está liberado é travado em claro aqui em cima,
    antes da pintura — não é só o botão que esconde, é o tema que nunca liga.
--}}
<meta name="color-scheme" content="{{ $temaLiberado ? 'light dark' : 'light' }}">
<script>
    (function () {
        var root = document.documentElement;
        var liberado = @json($temaLiberado);

        if (!liberado) {
            root.dataset.theme = 'light';
            root.dataset.themePreference = 'system';
            root.style.colorScheme = 'light';
            return;
        }

        var theme = null;
        var saved = null;
        try {
            saved = window.localStorage.getItem('oficialdata-theme');
            if (saved === 'light' || saved === 'dark') theme = saved;
        } catch (_) {}
        theme = theme || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        root.dataset.theme = theme;
        root.dataset.themePreference = saved || 'system';
        root.style.colorScheme = theme;
    })();
</script>
@if($temaLiberado)
    <script src="{{ asset('js/theme.js') }}?v={{ filemtime(public_path('js/theme.js')) }}" defer></script>
@endif
