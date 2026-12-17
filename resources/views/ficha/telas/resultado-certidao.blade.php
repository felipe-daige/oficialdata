{{--
    Resultado de uma certidão ou documento avulso (16/12/2026): o veredito num cartão escuro, os dois caminhos (o relatório da
    Ficha e o relatório com a marca da empresa), o que ela garante e as fontes. O documento original fica ao lado, no visor da
    página (ficha/pedido.blade.php); no celular, embaixo, em miniaturas.
--}}
@verbatim
<style>
@keyframes surge{from{transform:translateY(12px);opacity:0}to{transform:none;opacity:1}}
.surge{animation:surge .45s ease-out both}.surge-2{animation:surge .45s .08s ease-out both}.surge-3{animation:surge .45s .16s ease-out both}
.a .t-cert__pessoa{display:flex;align-items:center;gap:12px;padding:14px;border:1px solid #517460;border-radius:14px;background:#123829;color:#FAFDFA;text-decoration:none;min-height:48px}
.a .t-cert__pessoa:hover,.a .t-cert__pessoa:focus-visible{background:#1B4936;border-color:#E2EC6E}
.a .t-cert__pessoa:focus-visible{outline:3px solid #E2EC6E;outline-offset:3px}
.a .t-cert__pessoa strong{display:block;color:#FAFDFA;font-size:18px;line-height:1.3;overflow-wrap:anywhere}
.t-cert__doc{display:block;margin-top:4px;color:#D6E2DA;font-size:15px;font-variant-numeric:tabular-nums}
.t-cert__atalho{display:flex;align-items:center;gap:6px;color:#E2EC6E;font-size:15px;font-weight:700}
.t-cert__pessoa:hover .t-cert__atalho{text-decoration:underline;text-underline-offset:3px}
@media(max-width:640px){.a .t-cert__pessoa{flex-wrap:wrap;gap:10px}.t-cert__atalho{width:100%;justify-content:space-between}}
.t-cert__acao{display:flex;align-items:center;gap:14px;width:100%;min-height:76px;box-sizing:border-box;padding:12px 18px;border-radius:14px;font:inherit;text-align:left;text-decoration:none;cursor:pointer}
.t-cert__acao:hover{filter:brightness(1.05)}.t-cert__acao:focus-visible{outline:3px solid #7FA8F0;outline-offset:2px}
.t-cert__acao--1{border:0;background:var(--t-acao);color:var(--t-acao-t)}
.t-cert__acao--2{border:2px solid var(--t-acao);background:var(--t-folha);color:var(--t-titulo)}
.t-cert__selo{flex:none;display:grid;place-items:center;width:44px;height:44px;border-radius:10px}
.t-cert__acao--1 .t-cert__selo{background:rgba(255,255,255,.16)}.t-cert__acao--2 .t-cert__selo{background:var(--t-faixa)}
.t-cert__sub{display:block;font-size:14px;font-weight:600;opacity:.85}
.t-cert__links{display:flex;flex-wrap:wrap;gap:6px 20px;padding:0 4px}
.t-cert__links :is(a,button){min-height:44px;padding:0;border:0;background:none;color:var(--t-titulo);font:700 15px 'Manrope',system-ui,sans-serif;text-decoration:underline;text-underline-offset:3px;cursor:pointer}
@media (max-width:640px){.t-cert__titulo{font-size:30px!important}.t-cert__veredito{padding:22px!important}}
</style>
<template id="ficha-molde">
<div class="t-cert" style="color: var(--t-tinta); display: flex; flex-direction: column; gap: 18px">
  <article class="t-cert__veredito surge" aria-label="O resultado" style="background: #092518; color: #FAFDFA; border-radius: 18px; padding: 28px; display: flex; flex-direction: column; gap: 14px">
    <p style="margin: 0; font-family: 'Courier Prime', monospace; font-size: 15px; font-weight: 700; letter-spacing: 0.06em; color: #B8C9BD">{{eyebrow}}</p>
    <div style="display: flex; align-items: center; gap: 14px">
      <span aria-hidden="true" style="flex: none; display: grid; place-items: center; width: 52px; height: 52px; border-radius: 99px; background: {{cor.fundoSelo}}; color: {{cor.tintaSelo}}; font-size: 26px; font-weight: 800">{{simbolo}}</span>
      <h1 class="t-cert__titulo" style="margin: 0; font-size: 36px; font-weight: 800; line-height: 1.1; letter-spacing: -0.02em; text-wrap: balance">{{titulo}}</h1>
    </div>
    <sc-if value="{{fichaPessoa}}">
      <a class="t-cert__pessoa" href="{{fichaPessoa.url}}">
        <span style="flex:1;min-width:0"><strong>{{fichaPessoa.nome}}</strong><span class="t-cert__doc">{{fichaPessoa.documento}}</span></span>
        <span class="t-cert__atalho">Ver ficha<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h16m-7-7 7 7-7 7"/></svg></span>
      </a>
    </sc-if>
    <p style="margin: 0; font-size: 18px; line-height: 1.55; color: #D6E2DA">{{texto}}</p>
    <sc-if value="{{chips}}"><div style="display: flex; flex-wrap: wrap; gap: 8px"><sc-for list="{{chips}}" as="ch"><span style="padding: 6px 12px; border-radius: 99px; background: #0F3324; font-size: 14px; font-weight: 700">{{ch}}</span></sc-for></div></sc-if>
  </article>

  <sc-if value="{{semPrazo}}"><p style="margin: 0; padding: 16px 20px; border-radius: 14px; background: var(--t-verde-f); color: var(--t-verde); font-size: 16px; line-height: 1.5"><strong>{{aviso.forte}}</strong> {{aviso.texto}}</p></sc-if>

  <div class="surge-2" style="display: flex; flex-direction: column; gap: 10px">
    <button type="button" class="t-cert__acao t-cert__acao--1" onclick="{{abrirRelatorio}}">
      <span class="t-cert__selo" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8l6 6v12a2 2 0 0 1-2 2z"></path><path d="M14 2v6h6M8 13h8M8 17h5"></path></svg></span>
      <span style="flex: 1"><strong style="font-size: 17px">
@endverbatim
@include('ficha.partials.rotulo-relatorio', ['antes' => 'Abrir o relatório'])
@verbatim
</strong><span class="t-cert__sub">{{subRelatorio}}</span></span>
      <span aria-hidden="true" style="font-size: 20px">→</span>
    </button>
    <sc-if value="{{marca.pronto}}">
      <a class="t-cert__acao t-cert__acao--2" href="{{marca.pronto}}" target="_blank" rel="noopener">
        <span class="t-cert__selo" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="3"></rect><circle cx="9" cy="9" r="2"></circle><path d="m21 15-4-4-9 9"></path></svg></span>
        <span style="flex: 1"><strong style="font-size: 17px">Abrir com a minha marca</strong><span class="t-cert__sub">Pronto, com a sua logo no topo</span></span>
        <span aria-hidden="true" style="font-size: 20px">→</span>
      </a>
    </sc-if>
    <sc-if value="{{marca.gerar}}">
      <button type="button" class="t-cert__acao t-cert__acao--2" onclick="{{comMarca}}">
        <span class="t-cert__selo" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="3"></rect><circle cx="9" cy="9" r="2"></circle><path d="m21 15-4-4-9 9"></path></svg></span>
        <span style="flex: 1"><strong style="font-size: 17px">Gerar com a minha marca</strong><span class="t-cert__sub">{{marca.sub}}</span></span>
        <span aria-hidden="true" style="font-size: 20px">→</span>
      </button>
    </sc-if>
    <div class="t-cert__links"><button type="button" onclick="{{enviar}}">{{rotuloEnviar}}</button><sc-if value="{{deNovo}}"><a href="{{deNovo}}">Pedir de novo</a></sc-if></div>
  </div>

  <section class="surge-3" style="background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 16px; overflow: hidden">
    <sc-for list="{{blocos}}" as="b"><div style="padding: 18px 22px; border-top: {{b.risco}}"><h2 style="margin: 0 0 4px; font-size: 17px; font-weight: 800; color: var(--t-titulo)">{{b.titulo}}</h2><p style="margin: 0; font-size: 16px; line-height: 1.6">{{b.texto}}</p></div></sc-for>
  </section>

  <sc-if value="{{fontes}}"><section aria-label="As fontes consultadas" style="background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 16px; overflow: hidden">
    <sc-for list="{{fontes}}" as="f"><p style="margin: 0; min-height: 54px; box-sizing: border-box; padding: 10px 22px; border-top: {{f.risco}}; display: flex; align-items: center; gap: 12px; font-size: 16px"><span style="flex: none; width: 11px; height: 11px; border-radius: 99px; background: {{f.ponto}}"></span><span style="flex: 1">{{f.nome}}</span><strong style="color: {{f.tinta}}; text-align: right">{{f.res}}</strong></p></sc-for>
  </section></sc-if>
</div>
</template>
@endverbatim
