<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-6" id="proad-tjgo-page" style="color:var(--ui-text)">
    <header class="rounded p-4 mb-4" style="background-color:var(--ui-action-solido);color:#fff">
        <h1 class="text-xl font-bold">Consulta administrativa TJGO</h1>
        <p class="text-base mt-2">Andamentos públicos de processos administrativos do PROAD, por número.</p>
        <a href="{{ route('app.processos.acervo') }}" data-link class="inline-block mt-2 text-sm underline" style="color:#e8f0f9">Voltar ao acervo judicial</a>
    </header>
    <section class="rounded p-4" style="background-color:var(--ui-surface);border:1px solid var(--ui-border)">
        <p class="text-base leading-relaxed">Consulte os andamentos e as datas de documentos publicados pelo TJGO, sem cobrança adicional. Esta consulta não fornece documentos originais, inteiro teor ou acesso a processos sigilosos.</p>
        <form method="get" action="{{ route('app.processos.proad-tjgo') }}" onsubmit="return consultarProadTjgo(event,this)" class="mt-4">
            <label for="numero-proad" class="block text-sm font-semibold">Número administrativo PROAD</label>
            <p id="numero-proad-ajuda" class="text-sm mt-1">Informe os 15 dígitos. O número é diferente do CNJ usado nos processos judiciais.</p>
            <div class="flex flex-wrap gap-3 mt-2">
                <input type="text" id="numero-proad" name="numero_proad" value="{{ $numero }}" required
                       inputmode="numeric" pattern="[0-9]{15}" maxlength="15" aria-describedby="numero-proad-ajuda"
                       class="rounded px-3 py-2 text-base" style="background-color:var(--ui-surface);color:var(--ui-text);border:1px solid var(--ui-border);max-width:100%;min-height:44px">
                <button type="submit" class="rounded px-4 py-2 text-sm font-semibold" style="background-color:var(--ui-action-solido);color:#fff;min-height:44px">Consultar gratuitamente</button>
            </div>
        </form>
        <p data-proad-mensagem role="status" aria-live="polite" class="text-sm mt-3"></p>
        <div data-proad-resultado>
            @include('autenticado.processos._proad-tjgo-resultado')
        </div>
    </section>
</div>
<style>
    #proad-tjgo-page button:hover:not(:disabled) { filter:brightness(.9); }
    #proad-tjgo-page button:disabled { opacity:.65;cursor:wait; }
    #proad-tjgo-page button, #proad-tjgo-page a { cursor:pointer; }
    #proad-tjgo-page :is(button,input,a,summary):focus-visible { outline:3px solid var(--ui-focus);outline-offset:3px; }
    #proad-tjgo-page summary { padding:8px 0;cursor:pointer; }
</style>
<script>
window.consultarProadTjgo = function(event,form) {
    event.preventDefault();
    if (form.dataset.carregando === '1' || !form.reportValidity()) return false;
    const bloco = form.closest('#proad-tjgo-page');
    const mensagem = bloco.querySelector('[data-proad-mensagem]');
    const resultado = bloco.querySelector('[data-proad-resultado]');
    const botao = form.querySelector('button');
    const url = new URL(form.action,location.origin);
    url.searchParams.set('numero_proad',form.elements.numero_proad.value);
    url.searchParams.set('resultado','1');
    form.dataset.carregando = '1';
    botao.disabled = true;
    resultado.replaceChildren();
    resultado.setAttribute('aria-busy','true');
    mensagem.textContent = 'Consultando andamentos públicos no TJGO…';
    fetch(url,{credentials:'same-origin',headers:{'Accept':'text/html','X-Requested-With':'XMLHttpRequest'}})
        .then(async resposta => {
            if (!resposta.ok || resposta.redirected) throw new Error('consulta');
            resultado.innerHTML = await resposta.text();
            mensagem.textContent = '';
        })
        .catch(() => { mensagem.textContent = 'Não foi possível confirmar a consulta agora. Isso não significa ausência do processo; confira o número e tente novamente.'; })
        .finally(() => { delete form.dataset.carregando;botao.disabled=false;resultado.removeAttribute('aria-busy'); });
    return false;
};
</script>
