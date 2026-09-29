{{-- Primeiro toque (UTM/referrer) para `users.origem_utm`. sessionStorage, não cookie nem
     localStorage: morre com a aba, não é lido por terceiro nenhum e só sai do navegador quando a
     própria pessoa envia o cadastro. Grava UMA vez por aba — navegar pelo site não sobrescreve
     a origem com o referrer interno. --}}
<script>
(function () {
    try {
        if (sessionStorage.getItem('od_origem')) return;
        var q = new URLSearchParams(location.search), o = {};
        ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid'].forEach(function (k) {
            var v = q.get(k); if (v) o[k] = v.slice(0, 200);
        });
        var ref = document.referrer || '';
        if (ref && ref.indexOf(location.origin) !== 0) o.referrer = ref.slice(0, 200);
        o.landing = location.pathname.slice(0, 200);
        sessionStorage.setItem('od_origem', JSON.stringify(o));
    } catch (e) { /* storage bloqueado: cadastro segue sem origem */ }
})();
</script>
