<div id="tjgo-teste" class="px-4 py-4" style="color:var(--ui-text)">
    @include('autenticado.admin.partials.nav', ['tab' => 'tjgo-teste'])
    <h1>Teste de processos TJGO</h1>
    <p>Compare a busca padrão com o recorte de arquivados, por OAB ou CPF/CNPJ. Cada envio consulta uma página.</p>
    <section class="tjgo-box">
        <p>Teste interno do admin. Não importa processos nem altera a carteira ou o saldo do cliente. Pode consumir captcha e tráfego do provedor: solver estimado em R$ {{ number_format($custoSolver, 2, ',', '.') }} quando uma nova sessão é necessária. Páginas seguintes podem reutilizar a sessão; falhas também podem ter custo.</p>
        <form action="{{ route('app.admin.tjgo.consultar') }}" method="post" onsubmit="return testarTjgoAdmin(event,this)">
            @csrf
            <div class="tjgo-fields">
                <label>Buscar por<select name="tipo"><option value="oab">OAB</option><option value="documento">CPF/CNPJ</option></select></label>
                <label>OAB ou documento<input name="alvo" required maxlength="40" autocomplete="off" placeholder="Ex.: GO12345N" aria-describedby="tjgo-ajuda"></label>
                <label>Recorte<select name="recorte"><option value="arquivado">Arquivados</option><option value="padrao">Busca padrão</option></select></label>
                <label>Página<input name="pagina" type="number" min="1" max="40" value="1" required></label>
            </div>
            <p id="tjgo-ajuda">OAB: UF + número + complemento cadastrado (N, A, B ou S). Ao mudar o alvo ou recorte, volte à página 1. O status mostrado é o da ficha atual; a origem pode incluir ativos no recorte de arquivados.</p>
            <button type="submit" class="tjgo-submit">Consultar página</button>
        </form>
        <p data-mensagem role="status" aria-live="polite"></p>
        <div data-resultados aria-live="polite"></div>
    </section>
</div>
<style>
#tjgo-teste{font-family:var(--font-sans);font-size:16px;max-width:1400px;margin:auto}#tjgo-teste h1{font-size:24px;font-weight:700}#tjgo-teste p{margin:12px 0;line-height:1.5}.tjgo-box{margin-top:16px;padding:20px;border:1px solid var(--ui-border);border-radius:8px;background:var(--ui-surface)}.tjgo-fields{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px}.tjgo-fields label{display:block;font-size:14px;font-weight:600}.tjgo-fields input,.tjgo-fields select{display:block;width:100%;min-height:44px;margin-top:8px;padding:8px;border:1px solid var(--ui-border);border-radius:4px;background:var(--ui-surface);color:var(--ui-text);font-size:16px}.tjgo-submit{padding:10px 18px;min-height:44px;border-radius:4px;background:var(--ui-action-solido);color:#fff;font-weight:600;cursor:pointer}#tjgo-teste button:hover:not(:disabled){filter:brightness(.9)}#tjgo-teste button:disabled{opacity:.65;cursor:wait}#tjgo-teste :is(input,select,button,a):focus-visible{outline:3px solid var(--ui-focus);outline-offset:3px}.tjgo-processo{border-top:1px solid var(--ui-border);padding:16px 0;overflow-wrap:anywhere}.tjgo-processo h2{font-size:16px;font-weight:700}.tjgo-processo p{font-size:14px!important}.tjgo-summary{padding:12px;border:1px solid var(--ui-border);border-radius:4px}@media(max-width:700px){.tjgo-fields{grid-template-columns:1fr}.tjgo-box{padding:16px}}
</style>
<script>
window.testarTjgoAdmin = async function(event,form) {
    event.preventDefault();
    if(form.dataset.carregando || !form.reportValidity()) return false;
    const bloco=form.closest('#tjgo-teste'),msg=bloco.querySelector('[data-mensagem]'),out=bloco.querySelector('[data-resultados]');
    form.dataset.carregando='1';const controls=[...form.querySelectorAll('input,select,button')];
    const body=new FormData(form);controls.forEach(c=>c.disabled=true);out.replaceChildren();out.setAttribute('aria-busy','true');msg.textContent='Consultando página no TJGO…';
    try{
        const resposta=await fetch(form.action,{method:'POST',body,credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});
        if(resposta.redirected) throw Error('Sessão expirada. Recarregue a página.');
        const dados=await resposta.json();
        if(!resposta.ok) throw Error(dados.errors?Object.values(dados.errors).flat().join(' '):(dados.mensagem || 'Não foi possível confirmar a consulta.'));
        msg.textContent=dados.mensagem;
        const texto=(tag,value,classe)=>{const el=document.createElement(tag);el.textContent=value;if(classe)el.className=classe;return el;};
        out.append(texto('p',`Página ${dados.pagina} de ${dados.paginas??'total não confirmado'} · ${dados.processos.length} processos públicos · ${dados.restritos??'não confirmado'} restritos · ${dados.truncadas??'não confirmado'} fichas truncadas · Solver estimado nesta tentativa: R$ ${Number(dados.custo_solver_estimado).toFixed(2).replace('.',',')}`,'tjgo-summary'));
        if(dados.status==='sucesso'&&!dados.processos.length)out.append(texto('p','Nenhum processo público retornou nesta consulta. Isso não comprova ausência histórica.'));
        for(const p of dados.processos){const card=document.createElement('article');card.className='tjgo-processo';card.append(texto('h2',p.processo??'Número não confirmado'));for(const [key,label]of [['situacao','Situação atual'],['grau','Grau'],['classe','Classe'],['serventia','Órgão'],['polo_ativo','Polo ativo'],['polo_passivo','Polo passivo']])if(p[key])card.append(texto('p',`${label}: ${p[key]}`));out.append(card);}
    }catch(e){msg.textContent=`${e.message} Isso não comprova ausência de processos.`;}finally{delete form.dataset.carregando;controls.forEach(c=>c.disabled=false);out.removeAttribute('aria-busy');}
    return false;
};
</script>
