@verbatim
<style>
@keyframes surge{from{transform:translateY(12px);opacity:0}to{transform:none;opacity:1}}
@keyframes bate{0%{transform:rotate(-6deg) scale(2.3);opacity:0}60%{transform:rotate(-6deg) scale(.95);opacity:1}100%{transform:rotate(-6deg)}}
.surge{animation:surge .45s ease-out both}.bate{animation:bate .45s .25s cubic-bezier(.2,.9,.3,1) both}
@keyframes ergue{from{transform:translateY(60px) scaleY(.3);opacity:0}to{transform:none;opacity:1}}
.ergue{transform-origin:bottom;animation:ergue .6s cubic-bezier(.2,.9,.3,1.1) both}
@media (max-width:640px){.mapa{zoom:.92}}
</style>
<template id="ficha-molde">
<div style="color: var(--t-tinta)">
  <section aria-labelledby="t" style="background: #092518; color: #FAFDFA">
    <div style="max-width: 1240px; margin: 0 auto; padding: 38px clamp(16px, 3vw, 40px) 0">
      <h1 id="t" style="margin: 0; font-size: 44px; font-weight: 800; line-height: 1.1; letter-spacing: -0.02em; text-wrap: balance">{{titulo}}</h1>
      <p style="margin: 12px 0 0; font-size: 17px; line-height: 1.5; color: #B8C9BD">{{sub}}</p>
      <div class="t-bens-escuro" style="margin-top:16px"><sc-fichas></sc-fichas></div>
      <div style="overflow-x: auto; margin-top: 14px">
        <div role="group" aria-label="O que apareceu" style="min-width: {{larguraRua}}; display: grid; grid-template-columns: repeat({{casas}}, minmax(0, 1fr))">
          <sc-for list="{{lotes}}" as="l">
            <button type="button" aria-pressed="{{l.atual}}" onclick="{{l.ver}}" style="padding: 0; border: 0; background: transparent; color: #FAFDFA; cursor: pointer; display: flex; flex-direction: column">
              <span style="height: 214px; display: flex; align-items: flex-end; justify-content: center; border-radius: 18px 18px 0 0; background: {{l.ceu}}; transition: background .25s">
                <sc-if value="{{l.pista}}"><svg aria-hidden="true" width="170" height="180" viewBox="0 0 170 180" fill="none" stroke="#FAFDFA" stroke-width="4" stroke-linejoin="round"><path d="M14 92L85 34l71 58" stroke-dasharray="9 8"/><path d="M30 82v98M140 82v98" stroke-dasharray="9 8"/><text x="85" y="142" text-anchor="middle" font-family="Manrope" font-weight="800" font-size="46" fill="#FAFDFA" stroke="none">?</text></svg></sc-if>
                <sc-if value="{{l.dona}}"><svg class="ergue" aria-hidden="true" width="170" height="180" viewBox="0 0 170 180" fill="none" stroke="#FAFDFA" stroke-width="4" stroke-linejoin="round"><path d="M30 82v98h110V82L85 38z" fill="#2F7A58" stroke="none"/><path d="M14 92L85 34l71 58M30 82v98M140 82v98"/><path d="M68 180v-46h34v46" fill="#092518"/><rect x="42" y="96" width="22" height="22" fill="#E2EC6E"/><rect x="106" y="96" width="22" height="22" fill="#E2EC6E"/></svg></sc-if>
                <sc-if value="{{l.vendida}}"><svg class="ergue" aria-hidden="true" width="170" height="180" viewBox="0 0 170 180" fill="none" stroke="#7FA08F" stroke-width="4" stroke-linejoin="round"><path d="M14 92L85 34l71 58M30 82v98M140 82v98M68 180v-46h34v46M42 96h22v22H42zM106 96h22v22h-22z"/><g transform="rotate(-12 85 112)"><rect x="18" y="92" width="134" height="38" rx="7" fill="#FAFDFA" stroke="none"/><text x="85" y="119" text-anchor="middle" font-family="Manrope" font-weight="800" font-size="22" fill="#092518" stroke="none">JÁ VENDEU</text></g></svg></sc-if>
                <sc-if value="{{l.sitio}}"><svg aria-hidden="true" width="190" height="150" viewBox="0 0 190 150" fill="none" stroke="#86EFAC" stroke-width="4" stroke-linejoin="round" stroke-linecap="round"><path d="M4 150c30-42 62-42 92 0M72 150c34-52 76-52 112 0"/><path d="M134 110V66M134 88c-20 0-25-15-22-27 15-1 22 10 22 27zM134 76c0-20 12-29 27-29 2 17-7 29-27 29z"/><path d="M22 148v-36l22-17 22 17v36"/></svg></sc-if>
                <sc-if value="{{l.cofre}}"><svg aria-hidden="true" width="140" height="132" viewBox="0 0 140 132" fill="none" stroke="#E2EC6E" stroke-width="4" stroke-linejoin="round" stroke-linecap="round"><rect x="12" y="12" width="116" height="104" rx="9"/><path d="M26 117v14M114 117v14"/><circle cx="70" cy="64" r="26"/><path d="M70 38v52M44 64h52"/></svg></sc-if>
              </span>
              <span style="display: block; height: 6px; background: {{l.chao}}; transition: background .25s"></span>
              <span style="padding: 14px 8px 22px; text-align: center"><strong style="display: block; font-size: 16px">{{l.nome}}</strong><span style="font-size: 15px; color: {{l.tinta}}">{{l.estado}}</span></span>
            </button>
          </sc-for>
        </div>
      </div>
    </div>
  </section>

  <sc-if value="{{det}}"><section aria-live="polite" style="background: #0F3324; color: #FAFDFA">
    <div style="max-width: 1240px; margin: 0 auto; padding: 28px clamp(16px, 3vw, 40px); display: flex; flex-wrap: wrap; gap: 20px 48px; align-items: center">
      <div style="flex: 1 1 min(100%, 540px)">
        <h2 style="margin: 0; font-size: 25px; font-weight: 800">{{det.titulo}}</h2>
        <p style="margin: 6px 0 0; font-size: 17px; line-height: 1.55; color: #D6E2DA">{{det.texto}}</p>
        <p style="margin: 8px 0 0; font-size: 15px; color: #B8C9BD">{{det.fonte}}</p>
      </div>
      <sc-if value="{{det.pedir}}"><a href="{{det.pedir}}" style="display: inline-flex; align-items: center; min-height: 52px; padding: 0 26px; border-radius: 12px; background: #E2EC6E; color: #092518; font-size: 17px; font-weight: 800; text-decoration: none">Confirmar pela matrícula</a></sc-if>
      
    </div>
  </section></sc-if>

  <div style="max-width: 1240px; margin: 0 auto; padding: 38px clamp(16px, 3vw, 40px) 64px; display: flex; flex-wrap: wrap; gap: 32px 48px; align-items: flex-start">
    <sc-if value="{{nada}}"><div style="flex: 1 1 100%; border-radius: 18px; background: var(--t-cinza); padding: 22px 24px"><p style="margin: 0; font-size: 19px; font-weight: 800">Nada localizado onde procuramos.</p><p style="margin: 6px 0 0; font-size: 16px; line-height: 1.55; color: var(--t-texto)">É ausência nas bases consultadas, não prova de que a pessoa não tem imóvel. Um imóvel em outro estado não aparece aqui.</p></div></sc-if>
    <section aria-labelledby="r" style="flex: 999 1 min(100%, 600px); min-width: 0">
      <sc-if value="{{falta}}"><div style="margin-bottom: 22px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px 24px; border-radius: 18px; background: #E2EC6E; color: #092518; padding: 20px 24px"><p style="margin: 0; flex: 1 1 min(100%, 300px); font-size: 18px; font-weight: 800; line-height: 1.4">{{faltaTexto}}</p><a href="{{primeira}}" style="display: inline-flex; align-items: center; min-height: 48px; padding: 0 22px; border-radius: 12px; background: #092518; color: #FAFDFA; font-size: 16px; font-weight: 800; text-decoration: none">Pedir a primeira</a></div></sc-if>
      <sc-if value="{{temFontes}}"><h2 id="r" style="margin: 0 0 14px; font-size: 26px; font-weight: 800; letter-spacing: -0.01em">O que cada cadastro respondeu</h2>
      <ul style="list-style: none; margin: 0; padding: 0; background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 18px">
        <sc-for list="{{fontes}}" as="f"><li style="display: flex; flex-wrap: wrap; align-items: center; gap: 4px 18px; min-height: 66px; box-sizing: border-box; padding: 10px 24px; border-top: {{f.risco}}"><span class="t-fonte" style="flex-basis: min(100%, 280px)"><sc-if value="{{f.logo}}"><span class="t-orgao" aria-hidden="true" title="{{f.logo.nome}}"><sc-if value="{{f.logo.src}}"><img src="{{f.logo.src}}" alt=""></sc-if>{{f.logo.iniciais}}</span></sc-if><span><strong style="display: block; font-size: 17px">{{f.nome}}</strong><span style="font-size: 15px; color: var(--t-suave)">{{f.onde}}</span></span></span><strong style="font-size: 16px; color: {{f.tinta}}">{{f.res}}</strong></li></sc-for>
      </ul></sc-if>
      
    </section>
    <aside aria-labelledby="m" style="flex: 1 1 min(100%, 340px)">
      <h2 id="m" style="margin: 0 0 14px; font-size: 26px; font-weight: 800; letter-spacing: -0.01em">Onde procuramos</h2>
      <div class="mapa" role="img" aria-label="{{mapaAlt}}" style="display: grid; grid-template-columns: repeat(6, 48px); grid-template-rows: repeat(9, 40px); gap: 5px">
        <sc-for list="{{ufs}}" as="u"><span style="grid-column: {{u.c}}; grid-row: {{u.r}}; border-radius: 8px; display: grid; place-items: center; font-size: 14px; font-weight: 800; background: {{u.fundo}}; color: {{u.tinta}}">{{u.uf}}</span></sc-for>
      </div>
      <a href="{{maisEstados}}" style="margin-top: 18px; display: inline-flex; align-items: center; min-height: 48px; padding: 0 20px; border-radius: 12px; border: 1px solid var(--t-pauta-f); background: var(--t-folha); font-size: 16px; font-weight: 800; text-decoration: none">Procurar em mais estados</a>
    </aside>
  </div>
</div>
</template>
@endverbatim
