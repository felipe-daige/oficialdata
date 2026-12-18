@verbatim
<style>
.t-emp { width:100%; max-width:860px; margin:auto; padding:28px clamp(16px,3vw,40px) 60px; display:grid; grid-template-columns:minmax(0,1fr); gap:18px; line-height:1.5; color:var(--t-tinta); overflow-wrap:anywhere }
.t-emp article,.t-emp header { display:grid; gap:12px; padding:clamp(18px,3vw,28px); border-radius:16px; border:1px solid var(--t-pauta); background:var(--t-folha) }
.t-emp header { background:#092518; color:#FAFDFA }
.t-emp img { background:white; padding:8px; border-radius:8px; width:96px }
.t-emp :is(h1,h2,p,dl,dd) { margin:0 }
.t-emp h2 { font-size:20px; color:var(--t-titulo) }
.t-emp dl { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(190px,100%),1fr)); gap:12px }
.t-emp dt { color:var(--t-suave); font-size:14px }
.t-emp dd { font-weight:700 }
.t-emp button { border:0; border-radius:10px; background:var(--t-acao); color:var(--t-acao-t); min-height:48px; padding:12px 18px; font:inherit; font-weight:700; cursor:pointer }
.t-emp button:hover { filter:brightness(1.08) }
.t-emp__acoes { display:flex; gap:12px; flex-wrap:wrap }
</style>
<template id="ficha-molde">
<div class="t-emp">
    <header>
        <img src="/images/orgaos/mini/receita-federal.webp" alt="Receita Federal">
        <p>{{base}}</p>
        <h1>{{sinal.titulo}}</h1>
        <p>{{nome}}</p>
        <p><strong>{{sinal.rotulo}}</strong> · {{sinal.frase}}</p>
        <sc-fichas></sc-fichas>
    </header>
    <div class="t-emp__acoes">
        <button type="button" onclick="{{enviar}}">{{rotuloEnviar}}</button>
        <sc-if value="{{marca.gerar}}"><button type="button" onclick="{{comMarca}}">Gerar com a minha marca</button></sc-if>
    </div>
    <p>{{limite}}</p>
    <sc-for list="{{empresas}}" as="e">
        <article>
            <p>{{e.vinculo}}</p>
            <h2>{{e.nome}}</h2>
            <dl><sc-for list="{{e.campos}}" as="c"><div><dt>{{c.rotulo}}</dt><dd>{{c.valor}}</dd></div></sc-for></dl>
            <sc-if value="{{e.criar}}"><form method="post" action="{{e.criar}}"><input type="hidden" name="_token" value="{{e.csrf}}"><button type="submit">Criar ficha</button></form></sc-if>
        </article>
    </sc-for>
</div>
</template>
@endverbatim
