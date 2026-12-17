@verbatim
<style>
@keyframes surge{from{transform:translateY(12px);opacity:0}to{transform:none;opacity:1}}
@keyframes bate{0%{transform:rotate(-6deg) scale(2.3);opacity:0}60%{transform:rotate(-6deg) scale(.95);opacity:1}100%{transform:rotate(-6deg)}}
.surge{animation:surge .45s ease-out both}.bate{animation:bate .45s .25s cubic-bezier(.2,.9,.3,1) both}
@media (max-width:760px){.grade{min-width:0!important;grid-template-columns:104px 1fr!important;gap:0 12px!important}.some{display:none}}
.linha{-webkit-appearance:none;appearance:none;position:absolute;inset:0;width:100%;height:100%;margin:0;background:transparent;cursor:ew-resize}
.linha::-webkit-slider-thumb{-webkit-appearance:none;width:26px;height:348px;border:0;background:linear-gradient(90deg,transparent 11px,#FAFDFA 11px 15px,transparent 15px)}
.linha::-moz-range-thumb{width:26px;height:348px;border:0;border-radius:0;background:linear-gradient(90deg,transparent 11px,#FAFDFA 11px 15px,transparent 15px)}
</style>
<template id="ficha-molde">
<div style="color: var(--t-tinta)">
  <section aria-labelledby="t" style="background: #092518; color: #FAFDFA">
    <div style="max-width: 1240px; margin: 0 auto; padding: 38px clamp(16px, 3vw, 40px) 40px">
      <div style="display: flex; flex-wrap: wrap; gap: 22px 48px; align-items: center; justify-content: space-between">
        <div style="flex: 1 1 min(100%, 620px)">
          <h1 id="t" aria-live="polite" style="margin: 0; font-size: 44px; font-weight: 800; line-height: 1.1; letter-spacing: -0.02em; text-wrap: balance">{{titulo}}</h1>
          <p style="margin: 12px 0 0; font-size: 17px; line-height: 1.5; color: #B8C9BD">{{sub}}</p>
        </div>
        <sc-if value="{{venceu}}"><a class="surge" href="{{refazerUrl}}" style="display: inline-flex; align-items: center; min-height: 54px; padding: 0 24px; border-radius: 12px; background: #FCD34D; color: #3D2A0E; font-size: 17px; font-weight: 800; text-decoration: none">{{refazer}}</a></sc-if>
        <sc-if value="{{vale}}"><a class="surge" href="{{pdf}}" style="display: inline-flex; align-items: center; min-height: 54px; padding: 0 24px; border-radius: 12px; background: #E2EC6E; color: #092518; font-size: 17px; font-weight: 800; text-decoration: none">Baixar a pasta completa</a></sc-if>
      </div>

      <div style="margin-top: 28px; border-radius: 20px; background: #0F3324; padding: 24px 28px 22px; overflow-x: auto">
        <p style="margin: 0 0 20px; font-size: 18px; font-weight: 800">Quando vai ser a escritura? <span style="font-weight: 500; color: #B8C9BD">Arraste a linha até o dia.</span></p>
        <div class="grade" style="min-width: 820px; display: grid; grid-template-columns: 290px 1fr; gap: 0 24px">
          <div style="padding-top: 54px"><sc-for list="{{barras}}" as="b"><p style="margin: 0; height: 49px; display: flex; justify-content: space-between; align-items: center; gap: 10px; font-size: 16px"><strong>{{b.nome}}</strong><span class="some" style="font-size: 15px; font-weight: {{b.peso}}; color: {{b.tinta}}; white-space: nowrap">{{b.ate}}</span></p></sc-for></div>
          <div style="position: relative; height: {{altura}}">
            <span style="position: absolute; z-index: 2; pointer-events: none; left: {{x}}; top: 0; transform: translateX(-50%); padding: 8px 16px; border-radius: 10px; background: #FAFDFA; color: #092518; font-size: 17px; font-weight: 800; white-space: nowrap">{{data}}</span>
            <div aria-hidden="true" style="position: absolute; inset: 54px 0 0 0"><sc-for list="{{barras}}" as="b"><div style="height: 49px; display: flex; align-items: center"><span style="position: relative; display: flex; align-items: center; justify-content: flex-end; width: {{b.w}}; height: 34px; box-sizing: border-box; padding: 0 14px; border-radius: {{b.canto}}; background: {{b.cor}}; color: #092518; font-size: 15px; font-weight: 800; white-space: nowrap; transition: background .25s"></span></div></sc-for></div>
            <label><span style="position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%)">Dia da escritura</span><input class="linha" type="range" min="0" max="60" step="1" value="{{dia}}" oninput="{{arrastar}}"></label>
          </div>
          <span></span>
          <div style="position: relative; height: 22px; margin-top: 6px; font-size: 15px; color: #B8C9BD"><sc-for list="{{marcas}}" as="m"><span class="{{m.classe}}" style="position: absolute; left: {{m.l}}; transform: translateX({{m.t}})">{{m.nome}}</span></sc-for></div>
        </div>
      </div>
    </div>
  </section>
  <sc-fichas></sc-fichas>

  <div style="max-width: 1240px; margin: 0 auto; padding: 36px clamp(16px, 3vw, 40px) 64px; display: flex; flex-wrap: wrap; gap: 32px; align-items: flex-start">
    <section aria-labelledby="p" style="flex: 999 1 min(100%, 640px); min-width: 0">
      <h2 id="p" style="margin: 0 0 18px; font-size: 26px; font-weight: 800; letter-spacing: -0.01em">O que está na pasta</h2>
      <ul style="list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(min(250px, 100%), 1fr)); gap: 18px">
        <sc-for list="{{papeis}}" as="p">
          <li style="background: var(--t-folha); border: 1px solid {{p.borda}}; border-radius: 4px; padding: 22px 22px 18px; min-height: 226px; box-sizing: border-box; display: flex; flex-direction: column; box-shadow: 0 12px 26px rgba(28,42,34,0.08)">
            <p style="margin: 0; font-family: 'Courier Prime', monospace; font-size: 14px; color: var(--t-suave)">{{p.orgao}}</p>
            <h3 style="margin: 6px 0 0; font-size: 18px; font-weight: 800; line-height: 1.3">{{p.nome}}</h3>
            <p style="margin: 18px 0 0; align-self: flex-start; padding: 6px 12px; border: 3px solid {{p.carimbo}}; border-radius: 7px; transform: rotate(-4deg); font-family: 'Courier Prime', monospace; font-size: 16px; font-weight: 700; color: {{p.tinta}}">{{p.res}}</p>
            <p style="margin: auto 0 0; padding-top: 16px; display: flex; justify-content: space-between; align-items: center; gap: 10px; font-size: 15px"><span style="color: {{p.corPrazo}}; font-weight: {{p.peso}}">{{p.prazo}}</span><button type="button" onclick="{{p.abrir}}" style="min-height: 40px; padding: 0 4px; border: 0; background: transparent; color: var(--t-titulo); font-weight: 800; text-decoration: underline; cursor: pointer">Abrir</button></p>
          </li>
        </sc-for>
      </ul>
    </section>
    <aside style="flex: 1 1 min(100%, 330px); display: flex; flex-direction: column; gap: 18px">
      <section aria-labelledby="e" style="background: #10422E; color: #FAFDFA; border-radius: 18px; padding: 24px">
        <h2 id="e" style="margin: 0 0 6px; font-size: 21px; font-weight: 800">Mandar ao tabelião</h2>
        <p style="margin: 0 0 14px; font-size: 15px; line-height: 1.5; color: #D6E2DA">O PDF do kit leva todas as certidões, na ordem em que o cartório de notas pede.</p>
        
        <button type="button" onclick="{{enviar}}" style="width: 100%; min-height: 48px; border: 0; border-radius: 12px; background: #E2EC6E; color: #092518; font-size: 16px; font-weight: 800; cursor: pointer">{{rotuloEnviar}}</button>
        <sc-if value="{{marca.pronto}}"><a href="{{marca.pronto}}" target="_blank" rel="noopener" style="display: flex; align-items: center; justify-content: center; width: 100%; box-sizing: border-box; min-height: 48px; margin-top: 10px; border: 1px solid #E2EC6E; border-radius: 12px; color: #FAFDFA; font-weight: 800; text-decoration: none">Abrir com a minha marca</a></sc-if>
        <sc-if value="{{marca.gerar}}"><button type="button" onclick="{{comMarca}}" style="width: 100%; min-height: 48px; margin-top: 10px; border: 1px solid #E2EC6E; border-radius: 12px; background: transparent; color: #FAFDFA; font-size: 16px; font-weight: 800; cursor: pointer">Gerar com a minha marca</button><p style="margin: 8px 0 0; font-size: 14px; color: #B8C9BD; text-align: center">{{marca.sub}}</p></sc-if>
      </section>
      <section aria-labelledby="f" style="background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 18px; padding: 24px 24px 12px">
        <h2 id="f" style="margin: 0 0 8px; font-size: 21px; font-weight: 800">Falta juntar</h2>
        <sc-for list="{{faltam}}" as="x"><p style="margin: 0; padding: 12px 0; border-top: 1px solid var(--t-pauta); font-size: 16px; line-height: 1.4"><strong style="display: block">{{x.a}}</strong><span style="font-size: 15px; color: var(--t-suave)">{{x.b}}</span></p></sc-for>
      </section>
    </aside>
  </div>
</div>
</template>
@endverbatim
