{{-- Banner de consentimento de cookies (LGPD). Decisão guardada em localStorage;
     não renderiza novamente após aceitar/rejeitar. Sem cookies de análise até o aceite. --}}
<div id="cookie-consent-banner"
     class="cookie-consent-mobile hidden"
     role="dialog" aria-live="polite" aria-label="Preferências de cookies" aria-describedby="cookie-consent-description">
    <div class="cookie-consent-panel">
        <div class="cookie-consent-copy">
            <p id="cookie-consent-description">
                <strong>Sua privacidade importa.</strong> Usamos cookies essenciais e, com sua permissão, cookies de análise e publicidade.
                <a href="{{ route('privacidade') }}">Política de Privacidade <span aria-hidden="true">↗</span></a>
            </p>
        </div>
        <div class="cookie-consent-actions">
            <button type="button" id="cookie-consent-reject"
                    class="cookie-consent-button cookie-consent-button--secondary">
                Recusar opcionais
            </button>
            <button type="button" id="cookie-consent-accept"
                    class="cookie-consent-button cookie-consent-button--primary">
                Aceitar opcionais
            </button>
        </div>
    </div>
</div>

<style>
    .cookie-consent-mobile { position: fixed; inset: auto 0 0; z-index: 50; padding: 1rem 1rem max(1rem, env(safe-area-inset-bottom)); font-family: var(--font-sans, Archivo, sans-serif); }
    .cookie-consent-mobile.hidden { display: none; }
    .cookie-consent-panel { display: flex; align-items: center; gap: 1.25rem; max-width: 1050px; margin: auto; padding: .875rem 1.25rem; background: #fff; color: #0b1f3a; border: 1px solid #dce4ed; border-top: 3px solid #facc15; border-radius: 12px; box-shadow: 0 18px 60px rgba(7, 17, 31, .22), 0 3px 12px rgba(7, 17, 31, .08); }
    .cookie-consent-copy { flex: 1; min-width: 0; }
    .cookie-consent-copy p { margin: 0; color: #475569; font-size: .875rem; line-height: 1.45; }
    .cookie-consent-copy strong { color: #0b1f3a; font-weight: 700; }
    .cookie-consent-copy a { color: #154772; font-weight: 600; text-decoration: underline; text-underline-offset: 3px; white-space: nowrap; }
    .cookie-consent-copy a:hover { color: #0b1f3a; }
    .cookie-consent-actions { display: flex; gap: .625rem; flex: 0 0 auto; }
    .cookie-consent-button { min-height: 44px; padding: .7rem 1rem; border: 1px solid transparent; border-radius: 8px; font-size: .875rem; line-height: 1.2; font-weight: 600; cursor: pointer; transition: background-color .18s ease, border-color .18s ease, box-shadow .18s ease; }
    .cookie-consent-button--secondary { background: #fff; color: #173a61; border-color: #b7c9d9; }
    .cookie-consent-button--secondary:hover { background: #eef4f8; border-color: #7899b3; }
    .cookie-consent-button--primary { background: #0b1f3a; color: #fff; }
    .cookie-consent-button--primary:hover { background: #173a61; }
    .cookie-consent-button:focus-visible, .cookie-consent-copy a:focus-visible { outline: 3px solid #d4a900; outline-offset: 3px; }
    @media (max-width: 850px) {
        .cookie-consent-panel { flex-wrap: wrap; gap: .625rem; }
        .cookie-consent-actions { width: 100%; }
    }
    @media (max-width: 699px) {
        .cookie-consent-mobile { padding: 0 4px env(safe-area-inset-bottom); }
        .cookie-consent-panel { padding: 4px 8px; gap: 4px; }
        .cookie-consent-copy { flex-basis: 100%; }
        .cookie-consent-copy p { font-size: 14px; line-height: 16px; }
        .cookie-consent-copy a { white-space: normal; }
        .cookie-consent-actions { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px; }
        .cookie-consent-button { min-height: 44px; padding: 4px; font-family: inherit; letter-spacing: normal; }
    }
    @media (prefers-reduced-motion: reduce) {
        .cookie-consent-button { transition: none; }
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

    // Identificador anônimo de visita, só com o aceite dos opcionais. Não é httpOnly porque nasce
    // aqui no JS (o servidor não lê localStorage); o AuthController o lê no cadastro (ColarVisitante).
    function garantirVisitante() {
        try {
            if (/(?:^|;\s*)od_visitante=/.test(document.cookie)) return;
            var id = (window.crypto && crypto.randomUUID) ? crypto.randomUUID()
                : 'v' + Date.now().toString(36) + Math.random().toString(36).slice(2, 12);
            document.cookie = 'od_visitante=' + id + '; Max-Age=31536000; Path=/; SameSite=Lax'
                + (location.protocol === 'https:' ? '; Secure' : '');
        } catch (e) { /* sem cookie, jornada parcial */ }
    }
    if (decidido === 'accepted') garantirVisitante();

    function registrar(valor) {
        try { window.localStorage.setItem(KEY, valor); } catch (e) { /* modo privado: só esconde */ }
        banner.classList.add('hidden');
    }

    var ok = document.getElementById('cookie-consent-accept');
    var no = document.getElementById('cookie-consent-reject');
    if (ok) ok.addEventListener('click', function () {
        registrar('accepted');
        garantirVisitante();
        // Libera o carregamento do tracking na hora (partials/tracking-base escuta este evento).
        try { window.dispatchEvent(new Event('od:cookie-consent-accepted')); } catch (e) {}
    });
    if (no) no.addEventListener('click', function () { registrar('rejected'); });
})();
</script>
