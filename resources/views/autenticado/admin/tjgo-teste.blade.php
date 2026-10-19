<div id="tjgo-teste" class="px-4 py-4" style="color:var(--ui-text)" data-admin-intro>
    @include('autenticado.admin.partials.nav', ['tab' => 'tjgo-teste'])
    <h1 class="sr-only" data-admin-title>Teste de processos TJGO</h1>
<x-admin.ajuda>
Compare a busca padrão com o recorte de arquivados, por OAB ou CPF/CNPJ. Consulte uma página ou percorra o recorte inteiro com um clique, até 40 páginas.
</x-admin.ajuda>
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
            <div class="tjgo-actions">
                <button data-admin-button="primary" type="submit" class="tjgo-submit">Consultar página</button>
                <button data-admin-button="primary" type="button" class="tjgo-submit" data-todas onclick="testarTjgoAdmin(event,this.form,true)">Consultar todas as páginas</button>
                <button data-admin-button="secondary" type="button" class="tjgo-stop" data-parar hidden onclick="this.form._tjgoParar=true;this.disabled=true;this.textContent='Parando após a página atual…'">Parar</button>
            </div>
            <p>A consulta completa começa na página 1. Mantenha esta tela aberta; os resultados se acumulam aqui. Parar preserva as páginas já recebidas e permite continuar. Pode haver novas despesas de captcha durante o percurso.</p>
        </form>
        <p data-mensagem role="status" aria-live="polite"></p>
        <div data-resultados aria-live="polite"></div>
    </section>
</div>
<style>
#tjgo-teste{font-family:var(--font-sans);font-size:16px;max-width:1400px;margin:auto}#tjgo-teste h1{font-size:24px;font-weight:700}#tjgo-teste p{margin:12px 0;line-height:1.5}.tjgo-box{margin-top:16px;padding:20px;border:1px solid var(--ui-border);border-radius:8px;background:var(--ui-surface)}.tjgo-fields{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px}.tjgo-fields label{display:block;font-size:14px;font-weight:600}.tjgo-fields input,.tjgo-fields select{display:block;width:100%;min-height:44px;margin-top:8px;padding:8px;border:1px solid var(--ui-border);border-radius:4px;background:var(--ui-surface);color:var(--ui-text);font-size:16px}.tjgo-actions{display:flex;flex-wrap:wrap;gap:12px;margin-top:12px}.tjgo-stop{min-height:44px;padding:10px 18px;border:1px solid var(--ui-border);border-radius:4px;color:var(--ui-text);cursor:pointer}.tjgo-stop[hidden]{display:none}.tjgo-submit{padding:10px 18px;min-height:44px;border-radius:4px;background:var(--ui-action-solido);color:#fff;font-weight:600;cursor:pointer}#tjgo-teste button:hover:not(:disabled){filter:brightness(.9)}#tjgo-teste button:disabled{opacity:.65;cursor:wait}#tjgo-teste :is(input,select,button,a):focus-visible{outline:3px solid var(--ui-focus);outline-offset:3px}.tjgo-processo{border-top:1px solid var(--ui-border);padding:16px 0;overflow-wrap:anywhere}.tjgo-processo h2{font-size:16px;font-weight:700}.tjgo-processo p{font-size:14px!important}.tjgo-summary{padding:12px;border:1px solid var(--ui-border);border-radius:4px}@media(max-width:700px){.tjgo-fields{grid-template-columns:1fr}.tjgo-box{padding:16px}}
</style>
<script>
window.testarTjgoAdmin = async function(event,form,todas=false) {
    event.preventDefault();
    if(form.dataset.carregando || !form.reportValidity()) return false;
    const bloco=form.closest('#tjgo-teste'),msg=bloco.querySelector('[data-mensagem]'),out=bloco.querySelector('[data-resultados]');
    const body=new FormData(form),chave=JSON.stringify([body.get('tipo'),body.get('alvo'),body.get('recorte')]);
    const anterior=form._tjgoEstado;
    const retomar=todas&&anterior?.chave===chave&&anterior.automatica&&!anterior.reiniciar&&!anterior.concluida;
    const estado=retomar?anterior:{chave,automatica:todas,proxima:todas?1:Number(body.get('pagina')),paginas:null,recebidas:[],processos:new Map(),restritos:0,custo:0,concluida:false};
    form._tjgoEstado=estado;form._tjgoParar=false;form.dataset.carregando='1';
    const parar=form.querySelector('[data-parar]'),botaoTodas=form.querySelector('[data-todas]');
    const controls=[...form.querySelectorAll('input,select,button')].filter(c=>c!==parar);
    controls.forEach(c=>c.disabled=true);parar.hidden=!todas;parar.disabled=false;parar.textContent='Parar';
    out.setAttribute('aria-busy','true');
    const texto=(tag,value,classe)=>{const el=document.createElement(tag);el.textContent=value;if(classe)el.className=classe;return el;};
    const render=()=>{
        out.replaceChildren();
        if(!estado.recebidas.length)return;
        out.append(texto('p',`${estado.recebidas.length} página(s) recebida(s) de ${estado.paginas} · ${estado.processos.size} processos públicos únicos · ${estado.restritos} linhas restritas · Solver estimado acumulado: R$ ${estado.custo.toFixed(2).replace('.',',')}`,'tjgo-summary'));
        if(!estado.processos.size)out.append(texto('p','Nenhum processo público retornou nas páginas recebidas. Isso não comprova ausência histórica.'));
        for(const p of estado.processos.values()){const card=document.createElement('article');card.className='tjgo-processo';card.append(texto('h2',p.processo??'Número não confirmado'));for(const [key,label]of [['situacao','Situação atual'],['grau','Grau'],['classe','Classe'],['serventia','Órgão'],['polo_ativo','Polo ativo'],['polo_passivo','Polo passivo']])if(p[key])card.append(texto('p',`${label}: ${p[key]}`));out.append(card);}
    };
    render();
    try{
        while(!form._tjgoParar&&bloco.isConnected){
            const pagina=estado.proxima,inicio=Date.now();body.set('pagina',String(pagina));form.elements.pagina.value=pagina;
            msg.textContent=`Consultando página ${pagina}${estado.paginas?' de '+estado.paginas:''} no TJGO…`;
            const resposta=await fetch(form.action,{method:'POST',body,credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});
            if(resposta.redirected)throw Error('Sessão expirada. Recarregue a página.');
            const dados=await resposta.json();
            if(!resposta.ok)throw Error(dados.errors?Object.values(dados.errors).flat().join(' '):(dados.mensagem||'Não foi possível confirmar a consulta.'));
            const custo=Number(dados.custo_solver_estimado);if(Number.isFinite(custo)&&custo>0)estado.custo+=custo;
            if(dados.status!=='sucesso')throw Error(dados.mensagem||'A origem não confirmou a página.');
            if(dados.pagina!==pagina||!Number.isInteger(dados.paginas)||dados.paginas<pagina||!Array.isArray(dados.processos)||dados.truncadas!==0||!Number.isInteger(dados.restritos))throw Error('A origem não confirmou a página completa.');
            if(estado.paginas!==null&&estado.paginas!==dados.paginas){estado.reiniciar=true;throw Error('O total de páginas mudou na origem. Os resultados já recebidos foram preservados; inicie outra consulta para conferir o novo recorte.');}
            estado.paginas=dados.paginas;estado.recebidas.push(pagina);estado.restritos+=dados.restritos;
            for(const p of dados.processos)if(p.processo)estado.processos.set(p.processo,p);
            estado.proxima=pagina+1;render();
            if(pagina>=dados.paginas){estado.concluida=true;msg.textContent=todas?'Consulta concluída: todas as páginas anunciadas deste recorte foram recebidas. Isso não garante todo o acervo histórico.':dados.mensagem;break;}
            if(!todas){msg.textContent=dados.mensagem;break;}
            if(pagina>=40){msg.textContent=`Limite de 40 páginas atingido; a origem anunciou ${dados.paginas}. Consulta parcial, resultados preservados.`;break;}
            msg.textContent=`Página ${pagina} recebida. Próxima: ${estado.proxima} de ${estado.paginas}…`;
            // Respeita o throttle administrativo de seis pedidos por minuto, sem rajada.
            while(!form._tjgoParar&&bloco.isConnected&&Date.now()-inicio<11000)await new Promise(resolve=>setTimeout(resolve,200));
        }
        if(form._tjgoParar&&!estado.concluida)msg.textContent=`Consulta parada. ${estado.recebidas.length} página(s) preservada(s); continue a partir da página ${estado.proxima}.`;
    }catch(e){render();msg.textContent=`${e.message} Resultados já recebidos preservados. Isso não comprova ausência de processos.`;}
    finally{delete form.dataset.carregando;controls.forEach(c=>c.disabled=false);parar.hidden=true;out.removeAttribute('aria-busy');const podeRetomar=todas&&!estado.reiniciar&&estado.recebidas.length&&!estado.concluida&&estado.proxima<=40;botaoTodas.textContent=podeRetomar?'Continuar consulta':'Consultar todas as páginas';if(todas&&estado.proxima>40&&!estado.concluida)estado.concluida=true;}
    return false;
};
</script>
