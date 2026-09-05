{{-- Banner de consentimento de cookies (LGPD). Decisão guardada em localStorage;
     não renderiza novamente após aceitar/rejeitar. Sem cookies de análise até o aceite. --}}
<div id="cookie-consent-banner"
     class="cookie-consent-mobile hidden fixed bottom-0 inset-x-0 z-50 px-4 pb-4 sm:px-6 sm:pb-6"
     role="dialog" aria-live="polite" aria-label="Aviso de cookies">
    <div class="max-w-5xl mx-auto rounded-lg shadow-2xl border border-gray-200 p-3 sm:p-5 flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-5"
         style="background-color: #0b1f3a;">
        <p class="text-xs sm:text-sm text-gray-200 leading-relaxed flex-1">
            Usamos cookies essenciais para o site funcionar e, com seu consentimento, cookies de análise para
            melhorar sua experiência. Saiba mais na nossa
            <a href="{{ route('privacidade') }}" class="font-semibold underline" style="color: #facc15;">Política de Privacidade</a>.
        </p>
        <div class="cookie-consent-actions flex items-center gap-2 shrink-0">
            <button type="button" id="cookie-consent-reject"
                    class="px-3 py-1.5 sm:px-4 rounded text-sm font-semibold text-gray-200 border border-gray-500 hover:bg-white/10 transition">
                Rejeitar
            </button>
            <button type="button" id="cookie-consent-accept"
                    class="px-3 py-1.5 sm:px-4 rounded text-sm font-bold transition"
                    style="background-color: #facc15; color: #0b1f3a;">
                Aceitar
            </button>
        </div>
    </div>
</div>

<style>
    .cookie-consent-mobile { padding-bottom: max(1rem, env(safe-area-inset-bottom)); }
    .cookie-consent-mobile button { min-height: 44px; }
    @media (max-width: 380px) {
        .cookie-consent-mobile { padding-inline: .5rem; }
        .cookie-consent-mobile > div { padding: .75rem; }
        .cookie-consent-actions { display: grid; grid-template-columns: 1fr 1fr; width: 100%; }
        .cookie-consent-mobile button { width: 100%; }
    }
</style>

<script>
(function () {
    var KEY = 'od_cookie_consent';
    var KEY_LEGADA = 'fd_cookie_consent';
    var banner = document.getElementById('cookie-consent-banner');
    if (!banner) return;

    var decidido;
    try {
        // Chave migrada na troca de marca (prefixo `fd_` da marca anterior). A decisão que
        // ela já tomou vale na chave nova — reperguntar seria pedir de novo um consentimento
        // que ela já deu (ou já negou) para o mesmo site e as mesmas finalidades.
        decidido = window.localStorage.getItem(KEY);
        if (!decidido) {
            decidido = window.localStorage.getItem(KEY_LEGADA);
            if (decidido) { window.localStorage.setItem(KEY, decidido); }
        }
        window.localStorage.removeItem(KEY_LEGADA);
    } catch (e) { decidido = 'unavailable'; }

    if (!decidido) {
        banner.classList.remove('hidden');
    }

    function registrar(valor) {
        try { window.localStorage.setItem(KEY, valor); } catch (e) { /* modo privado: só esconde */ }
        banner.classList.add('hidden');
    }

    var ok = document.getElementById('cookie-consent-accept');
    var no = document.getElementById('cookie-consent-reject');
    if (ok) ok.addEventListener('click', function () {
        registrar('accepted');
        // Libera o carregamento do tracking na hora (partials/tracking-base escuta este evento).
        try { window.dispatchEvent(new Event('od:cookie-consent-accepted')); } catch (e) {}
    });
    if (no) no.addEventListener('click', function () { registrar('rejected'); });
})();
</script>
