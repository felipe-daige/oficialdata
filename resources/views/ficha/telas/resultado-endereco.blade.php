{{--
    Resultado de localizar pessoa (17 e 18/12/2026): o endereço em ficha, com a data em que a base viu a pessoa ali, o que
    conferir antes de usar, os outros endereços, telefones e e-mails; no CPF pelo nome, um cartão por pessoa. Nunca diz
    "atual" nem escolhe qual pessoa é, e achar não é verde nem vermelho.
--}}
@verbatim
<style>
@keyframes surge{from{transform:translateY(12px);opacity:0}to{transform:none;opacity:1}}
.surge{animation:surge .45s ease-out both}.surge-2{animation:surge .45s .08s ease-out both}.surge-3{animation:surge .45s .16s ease-out both}
.t-end__campos{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr));gap:20px 28px;margin:0}
.t-end__campos dt{font-size:14px;font-weight:600;color:#B8C9BD}.t-end__campos dd{margin:3px 0 0;font-size:19px;font-weight:700;line-height:1.35;overflow-wrap:anywhere}
.t-end__botao{display:inline-flex;align-items:center;justify-content:center;min-height:50px;box-sizing:border-box;padding:0 22px;border-radius:12px;font:700 16px 'Manrope',system-ui,sans-serif;cursor:pointer}
.t-end__botao--1{border:0;background:var(--t-acao);color:var(--t-acao-t)}.t-end__botao--2{border:2px solid var(--t-acao);background:var(--t-folha);color:var(--t-titulo)}
.t-end__botao:hover{filter:brightness(1.05)}
.t-end__acoes-pessoa{display:grid;gap:10px}.t-end__acoes-pessoa button{width:100%}
.t-end__pessoa{display:grid;grid-template-columns:minmax(0,1fr) minmax(140px, 180px);gap:14px 24px;align-items:end;background:var(--t-folha);border:1px solid var(--t-pauta);border-radius:16px;padding:20px 24px}
.t-end__pessoa h2{grid-column:1/-1;margin:0;font-size:19px;font-weight:800;color:var(--t-titulo);overflow-wrap:anywhere}
.t-end__pessoa dl{display:flex;flex-wrap:wrap;gap:14px 32px;margin:0}.t-end__pessoa dt{font-size:14px;font-weight:600;color:var(--t-suave)}
.t-end__pessoa dd{margin:2px 0 0;font-size:17px;font-weight:700;font-variant-numeric:tabular-nums}
.t-end__linha{display:grid;grid-template-columns:1fr auto;gap:4px 24px;align-items:baseline;margin:0;padding:14px 24px;border-top:1px solid var(--t-pauta);font-size:16px;line-height:1.5}
.t-end__linha span{font-size:15px;color:var(--t-suave);font-variant-numeric:tabular-nums}
@media (max-width:640px){.t-end__titulo{font-size:29px!important}.t-end__cartao{padding:24px 20px!important}.t-end__campos{grid-template-columns:1fr 1fr;gap:18px 16px}.t-end__linha{grid-template-columns:1fr}.t-end__pessoa{grid-template-columns:1fr;padding:18px 20px}.t-end__botao,.t-end__pessoa form{width:100%}}
</style>
<template id="ficha-molde">
<div style="color: var(--t-tinta); width: 100%; max-width: 860px; box-sizing: border-box; margin: 0 auto; padding: 32px clamp(16px, 3vw, 40px) 64px; display: flex; flex-direction: column; gap: 18px">
  <article class="t-end__cartao surge" aria-labelledby="end-t" style="background: #092518; color: #FAFDFA; border-radius: 18px; padding: 32px; display: flex; flex-direction: column; gap: 20px">
    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px 16px">
      <p style="margin: 0; font-family: 'Courier Prime', monospace; font-size: 15px; font-weight: 700; letter-spacing: 0.06em; color: #B8C9BD">{{consulta}}</p>
      <span style="padding: 6px 14px; border-radius: 99px; background: {{selo.fundo}}; color: {{selo.tinta}}; font-size: 15px; font-weight: 800">{{selo.texto}}</span>
    </div>
    <h1 id="end-t" class="t-end__titulo" style="margin: 0; font-size: 36px; font-weight: 800; line-height: 1.15; letter-spacing: -0.02em; text-wrap: balance">{{titulo}}</h1>
    <sc-if value="{{campos}}"><dl class="t-end__campos"><sc-for list="{{campos}}" as="c"><div><dt>{{c.rotulo}}</dt><dd>{{c.valor}}</dd></div></sc-for></dl></sc-if>
    <p style="margin: 0; font-size: 17px; line-height: 1.55; color: #D6E2DA">{{frase}}</p>
    <sc-fichas></sc-fichas>
  </article>

  <sc-for list="{{avisos}}" as="a"><p class="surge-2" role="note" style="margin: 0; padding: 16px 20px; border: 1px solid var(--t-amarelo-b); border-radius: 14px; background: var(--t-amarelo-f); color: var(--t-amarelo); font-size: 16px; line-height: 1.55"><strong style="display: block">{{a.titulo}}</strong>{{a.texto}}</p></sc-for>

  <div class="surge-2" style="display: flex; flex-wrap: wrap; gap: 10px">
    <sc-if value="{{podeCopiar}}"><button type="button" class="t-end__botao t-end__botao--1" onclick="{{copiar}}" aria-live="polite">{{rotuloCopiar}}</button></sc-if>
    <button type="button" class="t-end__botao t-end__botao--2" onclick="{{enviar}}">{{rotuloEnviar}}</button>
    <sc-if value="{{marca.gerar}}"><button type="button" class="t-end__botao t-end__botao--2" onclick="{{comMarca}}">Gerar com a minha marca</button></sc-if>
  </div>

  <sc-for list="{{candidatos}}" as="p"><section class="surge-3 t-end__pessoa">
    <h2>{{p.nome}}</h2>
    <dl><sc-for list="{{p.campos}}" as="c"><div><dt>{{c.rotulo}}</dt><dd>{{c.valor}}</dd></div></sc-for></dl>
    <div class="t-end__acoes-pessoa">
    <sc-if value="{{p.criar}}"><form method="post" action="{{p.criar}}"><input type="hidden" name="_token" value="{{p.csrf}}"><button type="submit" class="t-end__botao t-end__botao--1">Criar ficha</button></form></sc-if>
    <button type="button" class="t-end__botao t-end__botao--2" onclick="{{p.copiar}}" aria-live="polite">{{p.rotulo}}</button>
    </div>
  </section></sc-for>

  <sc-for list="{{listas}}" as="l"><section class="surge-3" style="background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 16px; overflow: hidden">
    <h2 style="margin: 0; padding: 18px 24px 14px; font-size: 19px; font-weight: 800; color: var(--t-titulo)">{{l.titulo}}</h2>
    <sc-for list="{{l.linhas}}" as="x"><p class="t-end__linha"><strong style="font-weight: 700; overflow-wrap: anywhere">{{x.valor}}<b style="font-weight: inherit; white-space: nowrap">{{x.cep}}</b></strong><span>{{x.visto}}</span></p></sc-for>
  </section></sc-for>

  <section class="surge-3" style="background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 16px; padding: 18px 24px">
    <h2 style="margin: 0 0 4px; font-size: 17px; font-weight: 800; color: var(--t-titulo)">De onde vem</h2>
    <p style="margin: 0; font-size: 16px; line-height: 1.6">{{limite}}</p>
  </section>
</div>
</template>
@endverbatim
