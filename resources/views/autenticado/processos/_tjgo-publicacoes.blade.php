<section class="mb-4 rounded-lg p-4" data-tjgo-publicacoes
         data-url="{{ route('app.processos.publicacoes-tjgo', $processo->id) }}"
         data-documentos-url="{{ route('app.processos.documentos-tjgo', $processo->id) }}"
         style="background-color:var(--ui-surface);color:var(--ui-text);border:1px solid var(--ui-border)">
    <h2 class="text-base font-semibold">Publicações do TJGO</h2>
    <p class="text-sm mt-2 leading-relaxed">Consulte atos publicados e arquivos públicos da ficha do Projudi, sem cobrança adicional. A consulta não garante todo o histórico ou acesso a documentos restritos.</p>
    <button type="button" class="mt-3 px-4 py-2 rounded text-sm font-semibold" onclick="carregarPublicacoesTjgo(this, 1)"
            style="background-color:var(--ui-action-solido);color:#fff">Consultar publicações</button>
    <button type="button" class="mt-3 px-4 py-2 rounded text-sm font-semibold" onclick="carregarDocumentosTjgo(this)" style="border:1px solid var(--ui-border);color:var(--ui-text)">Consultar documentos</button>
    <p data-tjgo-mensagem role="status" aria-live="polite" class="text-sm mt-2"></p>
    <div data-tjgo-resultados></div>
</section>
<style>
    [data-tjgo-publicacoes] button { min-height:44px; cursor:pointer; }
    [data-tjgo-publicacoes] button:hover:not(:disabled) { filter:brightness(.9); }
    [data-tjgo-publicacoes] button:focus-visible { outline:3px solid var(--ui-action); outline-offset:3px; }
    [data-tjgo-publicacoes] button:disabled { opacity:.65; cursor:wait; }
    [data-tjgo-publicacoes] summary { cursor:pointer; padding:8px 0; }
    [data-tjgo-publicacoes] summary:focus-visible { outline:3px solid var(--ui-action); outline-offset:3px; }
</style>
<script>
window.carregarDocumentosTjgo = async function(botao, movimento) {
    const bloco = botao.closest('[data-tjgo-publicacoes]');
    if (!bloco || bloco.dataset.carregando === '1') return;
    bloco.dataset.carregando = '1';
    const mensagem = bloco.querySelector('[data-tjgo-mensagem]');
    const botoes = [...bloco.querySelectorAll('button')];
    botoes.forEach(b => b.disabled = true);
    mensagem.textContent = 'Conferindo documentos públicos no TJGO…';
    bloco.querySelector('[data-tjgo-resultados]').setAttribute('aria-busy', 'true');
    try {
        const url = new URL(bloco.dataset.documentosUrl, location.origin);
        if (movimento) url.searchParams.set('movimento', movimento);
        const resposta = await fetch(url, {credentials:'same-origin', headers:{'Accept':'text/html', 'X-Requested-With':'XMLHttpRequest'}});
        if (!resposta.ok || resposta.redirected) throw new Error('consulta');
        bloco.querySelector('[data-tjgo-resultados]').innerHTML = await resposta.text();
        mensagem.textContent = '';
    } catch {
        mensagem.textContent = 'Não foi possível confirmar o acesso agora. Tente novamente; isso não significa ausência de documentos.';
    } finally {
        delete bloco.dataset.carregando;
        botoes.forEach(b => b.disabled = false);
        bloco.querySelector('[data-tjgo-resultados]').removeAttribute('aria-busy');
    }
};
window.carregarPublicacoesTjgo = async function(botao, pagina) {
    const bloco = botao.closest('[data-tjgo-publicacoes]');
    if (!bloco || bloco.dataset.carregando === '1') return;
    bloco.dataset.carregando = '1';
    const mensagem = bloco.querySelector('[data-tjgo-mensagem]');
    const botoes = [...bloco.querySelectorAll('button')];
    botoes.forEach(b => b.disabled = true);
    mensagem.textContent = 'Consultando publicações no TJGO…';
    bloco.querySelector('[data-tjgo-resultados]').setAttribute('aria-busy', 'true');
    try {
        const url = new URL(bloco.dataset.url, location.origin);
        url.searchParams.set('pagina', pagina);
        const resposta = await fetch(url, {credentials:'same-origin', headers:{'Accept':'text/html', 'X-Requested-With':'XMLHttpRequest'}});
        if (!resposta.ok || resposta.redirected) throw new Error('consulta');
        bloco.querySelector('[data-tjgo-resultados]').innerHTML = await resposta.text();
        mensagem.textContent = '';
    } catch {
        mensagem.textContent = 'Não foi possível confirmar a consulta agora. Tente novamente; isso não significa ausência de publicações.';
    } finally {
        delete bloco.dataset.carregando;
        botoes.forEach(b => b.disabled = false);
        bloco.querySelector('[data-tjgo-resultados]').removeAttribute('aria-busy');
    }
};
</script>
