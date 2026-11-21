{{-- Base de tracking (Meta Pixel + Google gtag = GA4 + Google Ads).
     Fonte única: config/tracking.php. Env-gated (nada renderiza sem ID) e
     consent-gated (nada CARREGA sem od_cookie_consent === 'accepted' — LGPD).
     Define window.odTracking { load, track }. Ver docs/comercial/instrumentacao-tracking.md

     🔴 Invariante de privacidade: NENHUMA chamada a terceiro sai daqui carregando documento
     (CPF, CNPJ, chave DF-e), nem no endereço, nem no título, nem na REFERÊNCIA. As páginas de
     `/consulta/{cnpj}` são públicas e indexadas de propósito — o que não pode vazar é o VÍNCULO
     entre um visitante e quem ele consultou. Os dois provedores exigem remédios diferentes, e a
     diferença está documentada em `loadGoogle` (reescreve) e `metaPodeSubir` (não sobe). --}}
@php
    $trackingEnabled = config('tracking.enabled')
        && (config('tracking.meta_pixel_id') || config('tracking.ga4_id') || config('tracking.google_ads_id'));

    // @json() NÃO aceita array literal aqui: o Blade quebra a expressão nas vírgulas
    // de topo (tenta ler $options/$depth) e trunca o array. Montar em variável.
    $trackingCfg = [
        'metaPixelId' => (string) config('tracking.meta_pixel_id'),
        'ga4Id' => (string) config('tracking.ga4_id'),
        'googleAdsId' => (string) config('tracking.google_ads_id'),
        'adsLabels' => array_filter([
            'trial_start' => config('tracking.ads_labels.trial_start'),
            'purchase' => config('tracking.ads_labels.purchase'),
        ]),
    ];
@endphp
@if($trackingEnabled)
<script>
window.odTracking = (function () {
    var cfg = @json($trackingCfg);

    var CONSENT_KEY = 'od_cookie_consent';
    // A chave mudou na troca de marca (prefixo `fd_` da anterior). Quem já tinha consentido só é
    // migrado quando o banner roda (fim do body); sem ler a legada aqui, o primeiro
    // pageview depois do deploy ficaria sem tracking mesmo com consentimento dado.
    var CONSENT_KEY_LEGADA = 'fd_cookie_consent';
    var META_MAP = { trial_start: 'StartTrial', purchase: 'Purchase', lead: 'Lead' };
    var loaded = false;
    var queue = [];

    function consented() {
        try {
            var v = window.localStorage.getItem(CONSENT_KEY) || window.localStorage.getItem(CONSENT_KEY_LEGADA);

            return v === 'accepted';
        } catch (e) { return false; }
    }

    function loadMeta() {
        if (!cfg.metaPixelId || !metaPodeSubir()) return;
        !function (f, b, e, v, n, t, s) {
            if (f.fbq) return; n = f.fbq = function () {
                n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments);
            };
            if (!f._fbq) f._fbq = n; n.push = n; n.loaded = !0; n.version = '2.0'; n.queue = [];
            t = b.createElement(e); t.async = !0; t.src = v;
            s = b.getElementsByTagName(e)[0]; s.parentNode.insertBefore(t, s);
        }(window, document, 'script', 'https://connect.facebook.net/en_US/fbevents.js');
        window.fbq('init', cfg.metaPixelId);
        window.fbq('track', 'PageView');
    }

    function loadGoogle() {
        var firstId = cfg.ga4Id || cfg.googleAdsId;
        if (!firstId) return;
        var s = document.createElement('script');
        s.async = true;
        s.src = 'https://www.googletagmanager.com/gtag/js?id=' + firstId;
        document.head.appendChild(s);
        window.dataLayer = window.dataLayer || [];
        window.gtag = function () { window.dataLayer.push(arguments); };
        window.gtag('js', new Date());
        // 🔴 Endereço E TÍTULO vão MASCARADOS. O que se protege não é o documento — as páginas de
        // `/consulta/{cnpj}` são públicas e estão no sitemap — é o VÍNCULO entre um visitante e a
        // pessoa que ele consultou, que é o que o GA4 passaria a guardar num perfil. Mascarar só a
        // URL seria teatro: medido em 2026-10-28, o `dt` levava
        // `BANCO DO BRASIL SA — CNPJ 00.000.000/0001-91` e refazia o vínculo inteiro sozinho.
        // O molde preserva a contagem por TIPO de página, que é tudo o que se mede aqui.
        var pagina = { page_location: enderecoAnonimo(), page_title: tituloAnonimo() };
        // A REFERÊNCIA também: sem `page_referrer` explícito o gtag lê `document.referrer` cru, e
        // um clique de `/consulta/{cnpj}` para qualquer outra página entregava o CNPJ ali,
        // desfazendo sozinha a máscara das duas linhas de cima. Vazio segue vazio (tráfego direto).
        if (document.referrer) pagina.page_referrer = semDocumento(document.referrer);
        if (cfg.ga4Id) window.gtag('config', cfg.ga4Id, pagina);
        configAds();
    }

    /**
     * 🔴 A tag do Google Ads IGNORA o endereço e o título que passamos no `config` — medido em
     * 20/11/2026 na página `/consulta/00000000000191`: o `ccm/collect` com `tid=AW-…` levou
     * `dt=BANCO DO BRASIL SA — CNPJ 00.000.000/0001-91`, e os hits de remarketing o endereço cru.
     * Então o Ads segue a regra do Meta, não a do GA4: com documento à vista (endereço ou
     * referência) ele não é configurado, e `send_page_view: false` deixa só a CONVERSÃO sair —
     * nada de page view nem lista de remarketing por página. A conversão reconfere no disparo.
     */
    var adsPronto = false;
    function configAds() {
        if (adsPronto) return true;
        if (!window.gtag || !cfg.googleAdsId || !metaPodeSubir()) return false;
        var pagina = { page_location: enderecoAnonimo(), page_title: tituloAnonimo(), send_page_view: false };
        if (document.referrer) pagina.page_referrer = semDocumento(document.referrer);
        window.gtag('config', cfg.googleAdsId, pagina);
        adsPronto = true;

        return true;
    }

    /**
     * Tira documento de um texto qualquer: corrida de 11+ dígitos (CPF, CNPJ, chave DF-e) e também
     * as formas PONTUADAS, que a primeira regra não pega porque os pontos quebram a corrida.
     */
    function semDocumento(texto) {
        return String(texto)
            .replace(/\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}/g, '{documento}')
            .replace(/\d{3}\.\d{3}\.\d{3}-\d{2}/g, '{documento}')
            .replace(/\d{11,}/g, '{documento}');
    }

    function enderecoAnonimo() {
        var loc = window.location;

        return loc.origin + semDocumento(loc.pathname) + semDocumento(loc.search);
    }

    /**
     * Na página de um documento, o título vira o molde do caminho e PERDE O NOME DA ENTIDADE —
     * numa empresa individual a razão social é o nome da pessoa, então mandar
     * `JOSE DA SILVA 123... — CNPJ {documento}` refaria o vínculo visitante↔consultado que a
     * máscara da URL acabou de desfazer. Não se perde medição: o `page_location` já separa os
     * tipos de página, e o nome nunca foi dimensão de relatório. Nas demais páginas, título normal.
     */
    function tituloAnonimo() {
        var caminho = window.location.pathname;
        var molde = semDocumento(caminho);

        return molde === caminho ? document.title : molde;
    }

    /** Documento presente é o molde ter mudado alguma coisa: o inverso de `semDocumento` ser no-op. */
    function temDocumento(texto) {
        var t = String(texto || '');

        return t !== '' && semDocumento(t) !== t;
    }

    /**
     * 🔴 O Meta Pixel não aceita endereço nosso. Ele lê `location.href` e `document.referrer`
     * sozinho ao montar o `tr/` (parâmetros `dl` e `rl`) e NÃO existe parâmetro para substituir
     * nenhum dos dois — é toda a diferença para o gtag, onde `page_location`, `page_title` e
     * `page_referrer` são escritos por nós. Sem poder reescrever, resta não chamar: em página de
     * documento, ou vindo de uma, o pixel não sobe e nenhum evento vai para o Meta.
     *
     * O que isso custa é o PageView de tráfego orgânico, que nunca foi público de anúncio:
     * clique pago chega com `fbclid` no endereço e referência do próprio Facebook — limpo nos dois
     * campos — e segue contado normalmente, junto das conversões.
     *
     * A referência entra na conta porque sem ela o vazamento só anda um passo: o pixel ficaria
     * fora da página do CNPJ e mandaria o mesmo CNPJ como `rl` na página seguinte.
     */
    function metaPodeSubir() {
        return !temDocumento(window.location.href) && !temDocumento(document.referrer);
    }

    function fire(name, params) {
        params = params || {};
        var money = (params.value != null);

        // Reconferido no disparo, não só na carga: entre uma coisa e outra o SPA pode ter trocado
        // o endereço, e o pixel já carregado mandaria o documento junto da conversão.
        if (window.fbq && META_MAP[name] && metaPodeSubir()) {
            window.fbq('track', META_MAP[name], money ? { value: params.value, currency: params.currency || 'BRL' } : {});
        }
        if (window.gtag && cfg.ga4Id) {
            window.gtag('event', name, money ? { value: params.value, currency: params.currency || 'BRL' } : {});
        }
        if (window.gtag && cfg.googleAdsId && cfg.adsLabels[name] && metaPodeSubir() && configAds()) {
            var conv = { send_to: cfg.googleAdsId + '/' + cfg.adsLabels[name] };
            if (money) { conv.value = params.value; conv.currency = params.currency || 'BRL'; }
            window.gtag('event', 'conversion', conv);
        }
    }

    function load() {
        if (loaded || !consented()) return;
        loaded = true;
        loadMeta();
        loadGoogle();
        queue.splice(0).forEach(function (ev) { fire(ev.name, ev.params); });
    }

    function track(name, params) {
        if (!consented()) return; // LGPD: sem consentimento, não rastreia nem enfileira
        if (!loaded) { queue.push({ name: name, params: params }); load(); return; }
        // Segunda chance ao pixel: ele pode ter ficado de fora na carga (página de documento) e o
        // SPA já ter saído dela. `loadMeta` reconfere `metaPodeSubir`, então isto recupera a
        // conversão sem reabrir a porta — se ainda houver documento à vista, segue sem subir.
        if (!window.fbq) loadMeta();
        fire(name, params);
    }

    if (document.readyState !== 'loading') load();
    else document.addEventListener('DOMContentLoaded', load);
    window.addEventListener('od:cookie-consent-accepted', load);

    return { load: load, track: track };
})();
</script>
@endif
