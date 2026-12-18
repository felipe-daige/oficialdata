@verbatim
<style>
@keyframes bate{0%{transform:rotate(-7deg) scale(2.6);opacity:0}60%{transform:rotate(-7deg) scale(.94);opacity:1}100%{transform:rotate(-7deg)}}
@keyframes treme{0%,100%{transform:translateX(0)}25%{transform:translateX(-1.5px)}75%{transform:translateX(1.5px)}}
@keyframes pisca{50%{opacity:.25}}
@keyframes surge{from{transform:translateY(10px);opacity:0}to{transform:none;opacity:1}}
.bate{animation:bate .45s cubic-bezier(.2,.9,.3,1) both}
.treme{animation:treme .16s linear infinite}
.pisca{animation:pisca 1s ease-in-out infinite}
.surge{animation:surge .5s ease-out both}
@media (max-width:640px){.encolhe{zoom:.6}}
</style>
<template id="ficha-molde">
<div style="display: flex; flex-direction: column; color: #FAFDFA">

  <div style="flex: 1; display: flex; flex-wrap: wrap; gap: 48px 88px; align-items: center; justify-content: center; padding: 32px clamp(16px, 3vw, 40px) 44px">
    <div class="encolhe" aria-hidden="true" style="position: relative; flex: none; width: 500px; height: 720px">
      <div style="position: absolute; left: 44px; right: 44px; top: 0; height: 590px; overflow: hidden">
        <div style="position: absolute; left: 0; right: 0; top: 0; height: 620px; box-sizing: border-box; padding: 34px 32px; background: #FFFFFF; color: #1C2A22; border-radius: 6px 6px 0 0; font-family: 'Courier Prime', monospace; transform: {{saida}}; transition: transform .7s cubic-bezier(.4,0,.3,1)">
          <sc-for list="{{texto}}" as="l">
            <p style="margin: 0; height: 42px; font-size: {{l.corpo}}; font-weight: {{l.peso}}; text-align: {{l.lado}}; white-space: nowrap">{{l.t}}</p>
          </sc-for>
          <sc-if value="{{pronta}}"><p class="bate" style="position: absolute; left: 44px; top: 428px; margin: 0; padding: 12px 24px; border: 5px solid {{carimbo.borda}}; border-radius: 10px; color: {{carimbo.tinta}}; background: #FFFFFF; font-weight: 700; font-size: 35px; letter-spacing: 0.05em; transform: rotate(-7deg)">{{carimbo.texto}}</p></sc-if>
        </div>
      </div>
      <div class="{{classeMaquina}}" style="position: absolute; left: 0; right: 0; bottom: 0; height: 144px; border-radius: 22px; background: #2F7A58; box-shadow: 0 30px 60px rgba(0,0,0,0.4)">
        <div style="position: absolute; left: 30px; right: 30px; top: 11px; height: 12px; border-radius: 99px; background: #04160D"></div>
        <div style="position: absolute; left: 34px; right: 34px; top: 46px; height: 68px; border-radius: 10px; background: #04160D; display: flex; align-items: center; gap: 14px; padding: 0 20px; box-sizing: border-box">
          <span class="{{classeLed}}" style="flex: none; width: 13px; height: 13px; border-radius: 99px; background: {{led}}"></span>
          <span style="font-family: 'Courier Prime', monospace; font-size: 17px; color: #E2EC6E">{{visor}}</span>
        </div>
      </div>
    </div>

    <section aria-labelledby="cert-t" style="flex: 0 1 480px; display: flex; flex-direction: column; gap: 26px">
      <div>
        <sc-if value="{{logo}}"><img src="{{logo}}" width="88" alt="Receita Federal" style="background:white;border-radius:8px;padding:6px"></sc-if>
        <h1 id="cert-t" style="margin: 0; font-size: clamp(28px, 4.4vw, 42px); font-weight: 800; line-height: 1.1; letter-spacing: -0.02em; text-wrap: balance">{{titulo}}</h1>
        <p style="margin: 12px 0 0; font-size: 17px; line-height: 1.5; color: #B8C9BD">{{sub}}</p>
      </div>
      <ol style="list-style: none; margin: 0; padding: 0">
        <sc-for list="{{etapas}}" as="e">
          <li style="display: flex; align-items: center; gap: 16px; min-height: 58px; border-top: 1px solid #1E4433; font-size: 18px; font-weight: 700; color: {{e.tinta}}; transition: color .4s">
            <span style="flex: none; width: 14px; height: 14px; border-radius: 99px; background: {{e.bola}}; transition: background .4s"></span>{{e.nome}}
          </li>
        </sc-for>
      </ol>
      <div style="min-height: 72px">
        <sc-if value="{{pronta}}"><a class="surge" href="#" onclick="{{abrir}}" style="display: inline-flex; align-items: center; min-height: 50px; padding: 0 24px; border-radius: 12px; background: #E2EC6E; color: #092518; font-weight: 800; text-decoration: none">{{botao}}</a></sc-if>
        <sc-if value="{{andando}}"><p style="margin: 0; font-size: 15px; line-height: 1.55; color: #B8C9BD">{{prazo}} Pode fechar a página: avisamos por e-mail e {{guardada}}.</p></sc-if>
      </div>
    </section>
  </div>
</div>
</template>
@endverbatim
