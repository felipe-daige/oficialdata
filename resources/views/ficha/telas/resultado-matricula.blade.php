@verbatim
<style>
@keyframes surge{from{transform:translateY(12px);opacity:0}to{transform:none;opacity:1}}
@keyframes bate{0%{transform:rotate(-6deg) scale(2.3);opacity:0}60%{transform:rotate(-6deg) scale(.95);opacity:1}100%{transform:rotate(-6deg)}}
.surge{animation:surge .45s ease-out both}.bate{animation:bate .45s .25s cubic-bezier(.2,.9,.3,1) both}
@keyframes placa{0%{transform:rotate(-14deg)}45%{transform:rotate(8deg)}75%{transform:rotate(-4deg)}100%{transform:none}}
@media (max-width:640px){.some{display:none}}
.placa{animation:placa 1.1s ease-out both}
.regua{-webkit-appearance:none;appearance:none;width:100%;height:60px;margin:0;background:transparent;cursor:grab}
.regua::-webkit-slider-thumb{-webkit-appearance:none;width:12px;height:76px;border-radius:99px;background:#FAFDFA;border:3px solid #092518;box-shadow:0 0 0 2px #FAFDFA}
.regua::-moz-range-thumb{width:8px;height:70px;border-radius:99px;background:#FAFDFA;border:3px solid #092518}
</style>
<template id="ficha-molde">
<div style="color: var(--t-tinta)">
  <section aria-labelledby="t" style="background: #092518; color: #FAFDFA">
    <div style="max-width: 1240px; margin: 0 auto; padding: 38px clamp(16px, 3vw, 40px) 34px">
      <h1 id="t" style="margin: 0; font-size: 44px; font-weight: 800; line-height: 1.08; letter-spacing: -0.02em; text-wrap: balance">{{titulo}}</h1>
      <p style="margin: 12px 0 0; font-size: 17px; line-height: 1.5; color: #B8C9BD">{{sub}}</p>

      <div style="display: flex; flex-wrap: wrap; gap: 16px 64px; align-items: flex-end; margin-top: 22px">
        <svg role="img" aria-label="{{cena}}" width="520" height="290" viewBox="0 0 520 290" fill="none" stroke="#FAFDFA" stroke-width="4" stroke-linejoin="round" stroke-linecap="round" style="max-width: 100%; flex: 0 1 min(100%, 520px)">
          <path d="M92 124L236 18l144 106"/><path d="M122 104v184h228V104" fill="{{parede}}" style="transition: fill .5s"/>
          <path d="M206 288v-98h60v98M146 138h42v42h-42zM284 138h42v42h-42z"/><circle cx="254" cy="242" r="3.5" fill="#FAFDFA"/>
          <sc-if value="{{divida}}"><g class="surge"><path d="M122 214l84-40M350 214l-84-40M122 250l84-28M350 250l-84-28" stroke="#FCD34D" stroke-width="5" stroke-dasharray="3 9"/><path d="M220 160v-12a16 16 0 0 1 32 0v12" stroke="#FCD34D" stroke-width="6"/><rect x="210" y="158" width="52" height="42" rx="8" fill="#FCD34D" stroke="none"/><circle cx="236" cy="176" r="5" fill="#092518" stroke="none"/><path d="M236 178v10" stroke="#092518" stroke-width="5"/></g></sc-if>
          <sc-if value="{{leilao}}"><g><path d="M428 288V120"/><g class="placa" style="transform-origin: 428px 120px"><rect x="366" y="112" width="140" height="78" rx="8" fill="#F87171" stroke="none"/><text x="436" y="159" text-anchor="middle" font-family="Manrope" font-weight="800" font-size="26" fill="#3B0A0A" stroke="none">LEILÃO</text></g></g></sc-if>
          <path d="M4 288h512" stroke="#E2EC6E" stroke-width="5"/>
        </svg>
        <div aria-live="polite" style="flex: 1 1 min(100%, 400px); padding-bottom: 10px">
          <p style="margin: 0; font-family: 'Courier Prime', monospace; font-size: 22px; font-weight: 700; color: #E2EC6E">{{quando}}</p>
          <p style="margin: 8px 0 0; font-size: 34px; font-weight: 800; line-height: 1.15; letter-spacing: -0.01em">{{dono}}</p>
          <p style="margin: 4px 0 0; font-size: 17px; color: #B8C9BD">{{como}}</p>
          <p style="margin: 18px 0 0; display: inline-block; padding: 11px 16px; border-radius: 12px; background: {{fundoDivida}}; color: {{tintaDivida}}; font-size: 17px; font-weight: 800">{{textoDivida}}</p>
        </div>
      </div>

      <div style="margin-top: 26px">
        <div style="position: relative; height: 60px">
          <sc-for list="{{faixas}}" as="f"><span style="position: absolute; left: {{f.l}}; width: {{f.w}}; top: 0; height: 60px; box-sizing: border-box; padding: 0 12px; border-radius: 8px; background: {{f.cor}}; color: {{f.tinta}}; display: flex; align-items: center; font-size: 15px; font-weight: 800; overflow: hidden; white-space: nowrap; transition: background .3s">{{f.nome}}</span></sc-for>
          <label style="position: absolute; inset: 0"><span style="position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%)">Andar no tempo</span><input class="regua" type="range" min="0" max="100" step="1" value="{{p}}" oninput="{{andar}}"></label>
        </div>
        <div style="position: relative; height: 24px; margin-top: 12px; font-size: 15px; color: #B8C9BD; font-variant-numeric: tabular-nums"><sc-for list="{{marcas}}" as="m"><span class="{{m.classe}}" style="position: absolute; left: {{m.l}}">{{m.nome}}</span></sc-for><span style="position: absolute; right: 0">hoje</span></div>
        <p style="margin: 8px 0 0; font-size: 15px; color: #B8C9BD">Arraste a barra para ver de quem era o imóvel em cada época.</p>
      </div>
    </div>
  </section>
  <sc-fichas></sc-fichas>

  <div style="max-width: 1240px; margin: 0 auto; padding: 36px clamp(16px, 3vw, 40px) 64px; display: flex; flex-direction: column; gap: 38px">
    <sc-if value="{{muda}}"><section aria-label="O que isso muda" style="display: flex; flex-wrap: wrap; gap: 0; border-radius: 18px; overflow: hidden; border: 1px solid {{muda.borda}}">
      <div style="flex: 1 1 min(100%, 420px); background: {{muda.fundo}}; padding: 24px 28px"><h2 style="margin: 0 0 6px; font-size: 20px; font-weight: 800; color: {{muda.tinta}}">O que isso muda</h2><p style="margin: 0; font-size: 16px; line-height: 1.6; color: {{muda.tinta}}">{{muda.texto}}</p></div>
      <div style="flex: 1 1 min(100%, 420px); background: var(--t-folha); padding: 24px 28px"><h2 style="margin: 0 0 6px; font-size: 20px; font-weight: 800; color: var(--t-titulo)">O que fazer</h2><p style="margin: 0; font-size: 16px; line-height: 1.6">{{muda.fazer}}</p></div>
    </section></sc-if>

    <div style="display: flex; flex-wrap: wrap; gap: 32px; align-items: flex-start">
      <section aria-labelledby="a" style="flex: 1 1 min(100%, 520px); min-width: 0">
        <h2 id="a" style="margin: 0 0 14px; font-size: 26px; font-weight: 800; letter-spacing: -0.01em">Ato por ato, em português</h2>
        <ol style="list-style: none; margin: 0; padding: 0; background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 18px; overflow: hidden">
          <sc-for list="{{atos}}" as="a">
            <li style="border-top: {{a.risco}}"><button type="button" aria-pressed="{{a.atual}}" onclick="{{a.ver}}" style="width: 100%; min-height: 72px; padding: 12px 22px; border: 0; display: flex; align-items: center; gap: 18px; text-align: left; cursor: pointer; background: {{a.fundo}}; color: {{a.tinta}}; transition: background .2s">
              <strong style="flex: none; width: 50px; font-family: 'Courier Prime', monospace; font-size: 18px">{{a.cod}}</strong>
              <span style="flex: 1; min-width: 0"><strong style="display: block; font-size: 17px; line-height: 1.35">{{a.titulo}}</strong><span style="font-size: 15px; opacity: 0.86">{{a.quando}}</span></span>
            </button></li>
          </sc-for>
        </ol>
      </section>
      <section aria-labelledby="e" aria-live="polite" style="flex: 1 1 min(100%, 480px); min-width: 0; display: flex; flex-direction: column; gap: 14px">
        <h2 id="e" style="margin: 0; font-size: 26px; font-weight: 800; letter-spacing: -0.01em">Está escrito assim</h2>
        <div class="t-claro" style="background: #FFFEF6; border: 1px solid #E4E2C8; border-radius: 4px 18px 18px 18px; padding: 30px 32px; box-shadow: 0 18px 40px rgba(28,42,34,0.1)">
          <p style="margin: 0 0 14px; font-family: 'Courier Prime', monospace; font-size: 17px; font-weight: 700; color: var(--t-titulo)">{{atual.inteiro}}</p>
          <p style="margin: 0; font-family: 'Courier Prime', monospace; font-size: 18px; line-height: 1.8">{{atual.a}}<sc-if value="{{atual.b}}"><span style="background: #E2EC6E; padding: 3px 5px; border-radius: 3px; font-weight: 700">{{atual.b}}</span></sc-if>{{atual.c}}</p>
        </div>
        <p style="margin: 0; font-size: 17px; line-height: 1.6">{{atual.texto}}</p>
        <button type="button" onclick="{{verPdf}}" style="align-self: flex-start; min-height: 48px; padding: 0 20px; border-radius: 12px; border: 1px solid var(--t-pauta-f); background: var(--t-folha); color: var(--t-titulo); font-weight: 800; cursor: pointer">Abrir o PDF original</button>
      </section>
    </div>

    <section aria-labelledby="g" style="display: flex; flex-direction: column; gap: 14px">
      <h2 id="g" style="margin: 0; font-size: 26px; font-weight: 800; letter-spacing: -0.01em">Quem aparece na matrícula</h2>
      <ul style="list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 14px">
        <sc-for list="{{pessoas}}" as="p">
          <li style="background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 18px; padding: 20px; display: flex; flex-direction: column; gap: 12px">
            <span style="display: flex; align-items: center; gap: 12px"><span style="flex: none; width: 46px; height: 46px; border-radius: 99px; background: {{p.fundo}}; color: {{p.tinta}}; display: grid; place-items: center; font-weight: 800; font-size: 15px">{{p.ini}}</span><span><strong style="display: block; font-size: 17px; line-height: 1.25">{{p.nome}}</strong><span style="font-size: 14px; color: var(--t-suave)">{{p.papel}}</span></span></span>
            <a href="{{p.pesquisar}}" style="margin-top: auto; display: flex; justify-content: center; align-items: center; min-height: 44px; border-radius: 10px; background: var(--t-faixa); font-size: 15px; font-weight: 800; text-decoration: none">Ver processos</a>
          </li>
        </sc-for>
      </ul>
      <p style="margin: 0; font-size: 15px; line-height: 1.55; color: var(--t-suave)">{{ressalva}}</p>
    </section>
  </div>
</div>
</template>
@endverbatim
