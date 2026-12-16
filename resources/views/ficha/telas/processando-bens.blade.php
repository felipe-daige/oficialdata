@verbatim
<style>
@keyframes ergue{0%{transform:translateY(70px) scaleY(.2);opacity:0}70%{transform:translateY(-6px) scaleY(1.04);opacity:1}100%{transform:none}}
@keyframes cai{0%{transform:translateY(-50px);opacity:0}65%{transform:translateY(4px);opacity:1}100%{transform:none}}
@keyframes foco{0%,100%{box-shadow:0 0 0 3px #E2EC6E,0 0 0 4px rgba(226,236,110,.6)}50%{box-shadow:0 0 0 3px #E2EC6E,0 0 0 13px rgba(226,236,110,0)}}
@keyframes gira{to{transform:rotate(360deg)}}
.ergue{transform-origin:bottom;animation:ergue .8s cubic-bezier(.2,.8,.3,1) both}
.cai{animation:cai .6s cubic-bezier(.2,.8,.3,1) both}
.foco{animation:foco 1.3s ease-out infinite}
.gira{animation:gira 1.1s linear infinite}
@media (max-width:640px){.encolhe{zoom:.94}}
</style>
<template id="ficha-molde">
<div style="display: flex; flex-direction: column; color: #FAFDFA">

  <div style="box-sizing: border-box; width: 100%; max-width: 1240px; margin: 0 auto; padding: 30px clamp(16px, 3vw, 40px) 26px; display: flex; flex-wrap: wrap; gap: 30px 64px; align-items: center">
    <section aria-labelledby="bens-t" style="flex: 1 1 min(100%, 520px); min-width: 0; display: flex; flex-direction: column; gap: 20px">
      <div>
        <h1 id="bens-t" style="margin: 0; font-size: clamp(28px, 4.4vw, 42px); font-weight: 800; line-height: 1.1; letter-spacing: -0.02em; text-wrap: balance">{{titulo}}</h1>
        <p aria-live="polite" style="margin: 12px 0 0; min-height: 24px; font-family: 'Courier Prime', monospace; font-size: 18px; color: #E2EC6E">{{fala}}</p>
      </div>
      <ul style="list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column">
        <sc-for list="{{fontes}}" as="f">
          <li style="display: flex; align-items: center; gap: 14px; min-height: 60px; border-top: 1px solid #1E4433">
            <span style="flex: none; width: 28px; height: 28px; display: grid; place-items: center">
              <sc-if value="{{f.rodando}}"><svg class="gira" width="26" height="26" viewBox="0 0 26 26" fill="none" aria-hidden="true"><circle cx="13" cy="13" r="10" stroke="#2F6148" stroke-width="3"/><path d="M13 3a10 10 0 0 1 10 10" stroke="#E2EC6E" stroke-width="3" stroke-linecap="round"/></svg></sc-if>
              <sc-if value="{{f.pronto}}"><svg width="26" height="26" viewBox="0 0 26 26" fill="none" aria-hidden="true"><circle cx="13" cy="13" r="12" fill="{{f.cor}}"/><path d="M7.5 13.5l4 4 7.5-8.5" stroke="#092518" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg></sc-if>
              <sc-if value="{{f.espera}}"><span style="width: 22px; height: 22px; border-radius: 99px; border: 2px dashed #5F8A75; box-sizing: border-box"></span></sc-if>
            </span>
            <span style="flex: 1; min-width: 0"><strong style="display: block; font-size: 17px">{{f.nome}}</strong><span style="font-size: 14px; color: #B8C9BD">{{f.onde}}</span></span>
            <strong style="font-size: 16px; color: {{f.cor}}">{{f.estado}}</strong>
          </li>
        </sc-for>
      </ul>
    </section>

    <div class="encolhe" role="img" aria-label="{{mapaAlt}}" style="flex: none; display: grid; grid-template-columns: repeat(6, 50px); grid-template-rows: repeat(9, 50px); gap: 5px">
      <sc-for list="{{ufs}}" as="u">
        <span class="{{u.classe}}" style="grid-column: {{u.c}}; grid-row: {{u.r}}; position: relative; z-index: {{u.z}}; border-radius: 9px; display: grid; place-items: center; font-weight: 800; font-size: 15px; background: {{u.fundo}}; color: {{u.tinta}}; transform: {{u.escala}}; transition: transform .5s cubic-bezier(.3,1.3,.5,1), background .5s">{{u.uf}}<sc-if value="{{u.n}}"><span class="cai" style="position: absolute; top: -15px; left: -14px; min-width: 30px; height: 30px; box-sizing: border-box; border-radius: 99px 99px 4px 99px; background: #FAFDFA; color: #092518; display: grid; place-items: center; font-size: 15px; border: 3px solid #092518">{{u.n}}</span></sc-if></span>
      </sc-for>
    </div>
  </div>

  <section aria-labelledby="rua-t" style="margin-top: auto; background: #0F3324; padding: 22px clamp(16px, 3vw, 40px) 0">
    <div style="max-width: 1160px; margin: 0 auto">
      <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px 24px">
        <h2 id="rua-t" style="margin: 0; font-size: 20px; font-weight: 800">{{rua}}</h2>
        <sc-if value="{{fim}}"><a class="cai" href="#" onclick="{{abrir}}" style="display: inline-flex; align-items: center; min-height: 46px; padding: 0 20px; border-radius: 12px; background: #E2EC6E; color: #092518; font-weight: 800; text-decoration: none">Ver onde fica cada um</a></sc-if>
        <sc-if value="{{correndo}}"><p style="margin: 0; min-height: 46px; display: flex; align-items: center; font-size: 15px; color: #B8C9BD">Casa tracejada é indício: só a matrícula confirma o dono.</p></sc-if>
      </div>
      <div style="overflow-x: auto">
        <div style="min-width: 900px; display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); align-items: end; height: 176px; border-bottom: 5px solid #E2EC6E">
          <sc-for list="{{lotes}}" as="l">
            <div style="display: grid; justify-items: center; align-items: end; height: 170px">
              <sc-if value="{{l.vazio}}"><span style="width: 96px; height: 10px; border: 2px dashed #3B6B53; border-bottom: 0; border-radius: 4px 4px 0 0"></span></sc-if>
              <sc-if value="{{l.casa}}"><svg class="ergue" width="134" height="128" viewBox="0 0 134 128" fill="none" stroke="#FAFDFA" stroke-width="3.5" stroke-linejoin="round" stroke-dasharray="8 6" aria-hidden="true"><path d="M12 60L67 14l55 46"/><path d="M24 52v76M110 52v76"/><path d="M56 128V90h22v38M36 66h13v13H36zM85 66h13v13H85z" stroke-width="2.5" stroke-dasharray="none" stroke="#B8D4C4"/></svg></sc-if>
              <sc-if value="{{l.sitio}}"><svg class="ergue" width="170" height="128" viewBox="0 0 170 128" fill="none" stroke="#86EFAC" stroke-width="3.5" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="M4 126c26-34 54-34 80 0M62 126c30-44 66-44 102 0"/><path d="M118 92V58M118 74c-16 0-20-12-18-22 12-1 18 8 18 22zM118 66c0-16 10-24 22-24 2 14-6 24-22 24z"/><path d="M20 126V96l18-14 18 14v30"/></svg></sc-if>
              <sc-if value="{{l.cofre}}"><svg class="ergue" width="120" height="112" viewBox="0 0 120 112" fill="none" stroke="#E2EC6E" stroke-width="3.5" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><rect x="10" y="12" width="100" height="88" rx="8"/><path d="M22 100v11M98 100v11"/><circle cx="60" cy="56" r="22"/><path d="M60 34v44M38 56h44"/></svg></sc-if>
            </div>
          </sc-for>
        </div>
        <div style="min-width: 900px; display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); padding: 12px 0 22px; text-align: center">
          <sc-for list="{{lotes}}" as="l">
            <div style="min-height: 44px"><strong style="display: block; font-size: 15px">{{l.nome}}</strong><span style="font-size: 14px; color: #B8C9BD">{{l.lugar}}</span></div>
          </sc-for>
        </div>
      </div>
    </div>
  </section>
</div>
</template>
@endverbatim
