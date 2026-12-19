@verbatim
<style>
@keyframes surge{from{transform:translateY(10px);opacity:0}to{transform:none;opacity:1}}
.surge{animation:surge .5s ease-out both}
</style>
<template id="ficha-molde">
<div style="display: flex; flex-direction: column; color: #FAFDFA">

  <div style="flex: 1; display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 28px 88px; padding: 28px clamp(16px, 4vw, 56px) 36px">

    <div aria-hidden="true" style="position: relative; flex: 0 1 540px; min-width: min(100%, 288px); height: clamp(360px, 46vw, 580px)">
      <div style="position: absolute; top: 0; bottom: 0; left: 0; right: 40px; overflow: hidden; background: #FFFFFF; border-radius: 10px 0 0 10px">
        <div style="position: absolute; left: 0; right: 0; top: 50%; transform: translateY({{subir}}); transition: transform {{tempo}} cubic-bezier(.45,.05,.25,1)">
          <sc-for list="{{linhas}}" as="l">
            <div style="box-sizing: border-box; height: 44px; display: flex; align-items: center; gap: 14px; padding: 0 24px; border-bottom: 1px solid #E3EAE5; transform: translateY({{l.abre}}); transition: transform .6s cubic-bezier(.3,1.2,.4,1)">
              <span style="width: 16px; font-family: 'Courier Prime', monospace; font-weight: 700; font-size: 19px; color: {{l.tinta}}">{{l.letra}}</span>
              <span style="width: {{l.a}}; height: 13px; border-radius: 3px; background: {{l.barra}}"></span>
              <span style="width: {{l.b}}; height: 13px; border-radius: 3px; background: #E3EAE5"></span>
            </div>
          </sc-for>
        </div>
      </div>
      <div style="position: absolute; top: 0; bottom: 0; right: 0; width: 40px; display: flex; flex-direction: column; gap: 2px">
        <sc-for list="{{abas}}" as="a">
          <span style="flex: 1; display: grid; place-items: center; width: {{a.larga}}; border-radius: 0 8px 8px 0; background: {{a.fundo}}; color: {{a.tinta}}; font-size: 14px; font-weight: 800; transition: width .3s, background .3s">{{a.nome}}</span>
        </sc-for>
      </div>
      <div style="position: absolute; left: -10px; right: 46px; top: 50%; box-sizing: border-box; height: {{alta}}; margin-top: {{meio}}; padding: 0 clamp(18px, 4vw, 34px); border-radius: 12px; background: {{regua}}; color: #092518; box-shadow: 0 14px 30px rgba(4,22,13,.28); display: flex; flex-direction: column; justify-content: center; gap: 2px; overflow: hidden; transition: height .6s cubic-bezier(.3,1.2,.4,1), margin-top .6s cubic-bezier(.3,1.2,.4,1), background .35s">
        <sc-if value="{{pronta}}"><strong class="surge" style="font-size: clamp(30px, 4.4vw, 46px); line-height: 1.08; font-weight: 800; letter-spacing: -0.02em; white-space: nowrap; color: {{escrita}}">{{veredito}}</strong></sc-if>
        <span style="font-size: {{corpo}}; line-height: 1.25; font-weight: 800; color: {{escrita}}; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden">{{naRegua}}</span>
      </div>
    </div>

    <section aria-labelledby="cert-t" style="flex: 0 1 420px; min-width: min(100%, 288px); display: flex; flex-direction: column; gap: 22px">
      <sc-if value="{{logo}}"><img src="{{logo}}" alt="Receita Federal" style="width:56px;padding:8px;background:white;border-radius:12px"></sc-if>
      <h1 id="cert-t" aria-live="polite" style="margin: 0; min-height: 2.2em; font-size: clamp(27px, 3.6vw, 42px); font-weight: 800; line-height: 1.1; letter-spacing: -0.02em; text-wrap: balance">{{titulo}}</h1>
      <dl style="margin: 0; display: grid; gap: 14px">
        <sc-for list="{{dados}}" as="d">
          <div><dt style="font-size: 14px; color: #B8C9BD">{{d.rotulo}}</dt><dd style="margin: 2px 0 0; font-size: 18px; font-weight: 700; line-height: 1.35; overflow-wrap: anywhere">{{d.valor}}</dd></div>
        </sc-for>
      </dl>
      <div style="min-height: 74px">
        <sc-if value="{{pronta}}"><a class="surge" href="#" onclick="{{abrir}}" style="display: inline-flex; align-items: center; min-height: 50px; padding: 0 24px; border-radius: 12px; background: #E2EC6E; color: #092518; font-weight: 800; text-decoration: none">{{botao}}</a></sc-if>
        <sc-if value="{{andando}}"><p style="margin: 0; font-size: 15px; line-height: 1.55; color: #B8C9BD">{{prazo}} Pode fechar a página: avisamos por e-mail.</p></sc-if>
      </div>
    </section>
  </div>
</div>
</template>
@endverbatim
