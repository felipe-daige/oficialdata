{{--
    ApexCharts fora do caminho crítico.

    Substitui o `<script src="/js/apexcharts.min.js">` síncrono que as quatro telas de gráfico
    traziam no corpo (509 KB bloqueando o parser antes do primeiro pixel). A injeção começa o
    download na mesma hora, só que sem segurar a pintura — e os quatro consumidores
    (`dashboard.js`, `bi.js`, `notas/dashboard`, `alertas/central`) já esperavam a biblioteca
    chegar depois, porque na navegação por SPA o script sempre foi assíncrono.

    O esqueleto do gráfico (`data-esqueleto-grafico`, desenhado pelo `motion.js`) cobre a espera.

    Uso: @include('partials.apexcharts-adiado')
    Medições: docs/plataforma/carregamento.md
--}}
<script>
    (function () {
        var src = '{{ asset('js/apexcharts.min.js') }}?v={{ filemtime(public_path('js/apexcharts.min.js')) }}';
        if (typeof window.carregarBiblioteca === 'function') {
            window.carregarBiblioteca(src).catch(function () { /* o retry de cada tela assume */ });
            return;
        }
        // Sem o layout.js (casca que não o carrega): injeta direto, mesmo efeito.
        var tag = document.createElement('script');
        tag.src = src;
        tag.async = true;
        document.head.appendChild(tag);
    })();
</script>
