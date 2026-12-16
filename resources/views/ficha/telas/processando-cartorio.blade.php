@verbatim
<style>
@keyframes bate{0%{transform:rotate(-5deg) scale(2.4);opacity:0}60%{transform:rotate(-5deg) scale(.94);opacity:1}100%{transform:rotate(-5deg) scale(1)}}
@keyframes boia{0%,100%{transform:translateY(0) rotate(-4deg)}50%{transform:translateY(-9px) rotate(3deg)}}
@keyframes janela{0%,100%{opacity:1}50%{opacity:.35}}
@keyframes surge{from{transform:translateY(10px);opacity:0}to{transform:none;opacity:1}}
.bate{animation:bate .42s cubic-bezier(.2,.9,.3,1) both}
.boia{animation:boia 1.5s ease-in-out infinite}
.janela{animation:janela 1.4s ease-in-out infinite}
.surge{animation:surge .5s ease-out both}
</style>
<template id="ficha-molde">
<div style="display: flex; flex-direction: column; color: #FAFDFA">

  <div style="flex: 1; max-width: 1200px; width: 100%; box-sizing: border-box; margin: 0 auto; min-width: 0; padding: 36px clamp(16px, 3vw, 40px) 48px; display: flex; flex-direction: column; gap: 30px">
    <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 20px">
      <div>
        <h1 class="{{classeTitulo}}" style="margin: 0; font-size: clamp(28px, 4.4vw, 42px); font-weight: 800; letter-spacing: -0.02em; line-height: 1.1">{{titulo}}</h1>
        <p style="margin: 10px 0 0; font-size: 18px; color: #B8C9BD">{{sub}}</p>
      </div>
      <p style="margin: 0; text-align: right; font-size: 15px; color: #B8C9BD">Agora são<strong style="display: block; font-size: 34px; line-height: 1.1; color: #FAFDFA; font-variant-numeric: tabular-nums">{{hora}}</strong></p>
    </div>

    <div style="overflow-x: auto; border-radius: 24px; background: #0F3324">
      <div style="position: relative; min-width: 940px; height: 404px">
        <div aria-hidden="true" style="position: absolute; left: 0; right: 0; top: 214px; bottom: 0; background: #143D2C"></div>
        <div aria-hidden="true" style="position: absolute; left: 12.5%; width: 75%; top: 211px; border-top: 5px dashed #2F6148"></div>
        <div aria-hidden="true" style="position: absolute; left: 12.5%; width: {{andado}}; top: 211px; border-top: 5px solid #E2EC6E; transition: width 1.5s cubic-bezier(.5,0,.3,1)"></div>

        <div aria-hidden="true" style="position: absolute; inset: 44px 0 auto 0; display: grid; grid-template-columns: repeat(4, 25%); height: 168px; align-items: end; justify-items: center">
          <svg width="130" height="120" viewBox="0 0 130 120" fill="none" stroke="#B8D4C4" stroke-width="3" stroke-linejoin="round"><path d="M18 56L65 18l47 38" /><path d="M28 50v68h74V50" fill="#0F3324"/><path d="M56 118V82h20v36"/><rect x="38" y="62" width="14" height="14"/><rect x="80" y="62" width="14" height="14"/></svg>
          <svg width="130" height="150" viewBox="0 0 130 150" fill="none" stroke="#B8D4C4" stroke-width="3" stroke-linejoin="round"><rect x="32" y="40" width="66" height="108" fill="#0F3324"/><path d="M65 40V14M52 22c8-8 18-8 26 0M44 12c13-13 29-13 42 0" stroke-linecap="round"/><path d="M46 58h38M46 76h38M46 94h38M46 112h38" stroke-linecap="round"/></svg>
          <svg width="190" height="166" viewBox="0 0 190 166" fill="none" stroke="#B8D4C4" stroke-width="3" stroke-linejoin="round"><path d="M12 62L95 14l83 48z" fill="#0F3324"/><rect x="22" y="62" width="146" height="92" fill="#0F3324"/><path d="M10 154h170v10H10z" fill="#0F3324"/><path d="M40 72v74M66 72v74M124 72v74M150 72v74" stroke-width="7" stroke-linecap="round"/><g class="{{classeJanela}}"><path d="M82 154v-46a13 13 0 0 1 26 0v46z" fill="{{luz}}" stroke="none"/><circle cx="95" cy="44" r="8" fill="{{luz}}" stroke="none"/></g></svg>
          <svg width="130" height="130" viewBox="0 0 130 130" fill="none" stroke="#B8D4C4" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"><path d="M14 128V50h30l8-12h64v90z" fill="#0F3324"/><path d="M32 74h66M32 90h50M32 106h58"/></svg>
        </div>

        <div aria-hidden="true" style="position: absolute; top: 176px; left: {{posicao}}; margin-left: -27px; transition: left 1.5s cubic-bezier(.5,0,.3,1); z-index: 2">
          <svg class="boia" width="54" height="66" viewBox="0 0 54 66"><path d="M4 3h34l12 12v48H4z" fill="#FFFFFF" stroke="#092518" stroke-width="2"/><path d="M38 3v12h12" fill="#DAE4DD" stroke="#092518" stroke-width="2"/><path d="M13 26h28M13 35h28M13 44h18" stroke="#8FA398" stroke-width="3" stroke-linecap="round"/><circle cx="39" cy="52" r="7" fill="{{lacre}}"/></svg>
        </div>

        <ol style="position: absolute; inset: 262px 0 auto 0; margin: 0; padding: 0; list-style: none; display: grid; grid-template-columns: repeat(4, 25%)">
          <sc-for list="{{paradas}}" as="p">
            <li style="display: flex; flex-direction: column; align-items: center; gap: 4px; text-align: center; padding: 0 12px">
              <strong style="font-size: 17px; color: {{p.tinta}}">{{p.nome}}</strong>
              <span style="font-size: 14px; color: #B8C9BD">{{p.texto}}</span>
              <span style="height: 50px; display: grid; place-items: center; margin-top: 6px">
                <sc-if value="{{p.carimbado}}"><span class="bate" style="display: inline-block; padding: 6px 12px; border: 3px solid #E2EC6E; border-radius: 7px; color: #E2EC6E; font-family: 'Courier Prime', monospace; font-weight: 700; font-size: 16px; letter-spacing: 0.06em; transform: rotate(-5deg)">{{p.carimbo}}</span></sc-if>
              </span>
            </li>
          </sc-for>
        </ol>
      </div>
    </div>

    <sc-if value="{{dia}}"><section aria-labelledby="dia-t" style="border-radius: 24px; background: #0F3324; padding: 24px 30px 22px">
      <div style="display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px 24px; margin-bottom: 18px">
        <h2 id="dia-t" style="margin: 0; font-size: 20px; font-weight: 800">O dia do cartório</h2>
        <p style="margin: 0; font-size: 16px"><strong style="color: #E2EC6E">{{previsao}}</strong></p>
      </div>
      <div style="position: relative; height: 44px; border-radius: 10px; background: #092518; overflow: hidden">
        <span style="position: absolute; left: 10%; width: 80%; top: 0; bottom: 0; background: #1F5A40"></span>
        <span style="position: absolute; left: {{comecou}}; width: {{decorrido}}; top: 0; bottom: 0; background: #E2EC6E; transition: width 1.2s linear"></span>
        <span style="position: absolute; left: {{limite}}; top: 0; bottom: 0; border-left: 3px dashed #FAFDFA"></span>
        <span style="position: absolute; left: {{limiteTexto}}; top: 11px; font-size: 14px; font-weight: 700; white-space: nowrap">{{rotuloLimite}}</span>
      </div>
      <div style="position: relative; height: 22px; margin-top: 8px; font-size: 14px; color: #B8C9BD; font-variant-numeric: tabular-nums">
        <span style="position: absolute; left: 10%; transform: translateX(-50%)">9h abre</span><span style="position: absolute; left: 40%; transform: translateX(-50%)">12h</span><span style="position: absolute; left: 60%; transform: translateX(-50%)">14h</span><span style="position: absolute; left: 90%; transform: translateX(-50%)">17h fecha</span>
      </div>
    </section></sc-if>

    <div style="display: flex; flex-wrap: wrap; gap: 14px 40px; align-items: center; justify-content: space-between">
      <p style="margin: 0; flex: 1 1 420px; font-size: 15px; line-height: 1.55; color: #B8C9BD">{{conferencia}}</p>
      <sc-if value="{{pronta}}"><a class="surge" href="#" onclick="{{abrir}}" style="display: inline-flex; align-items: center; min-height: 48px; padding: 0 22px; border-radius: 12px; background: #E2EC6E; color: #092518; font-weight: 800; text-decoration: none">Abrir o documento</a></sc-if>
      <sc-if value="{{esperando}}"><a href="{{adiantar}}" style="display: inline-flex; align-items: center; min-height: 48px; padding: 0 22px; border-radius: 12px; border: 1px solid #3B6B53; color: #FAFDFA; font-weight: 700; text-decoration: none">Adiantar a pesquisa de quem vende</a></sc-if>
    </div>
  </div>
</div>
</template>
@endverbatim
