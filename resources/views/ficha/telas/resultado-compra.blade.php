@verbatim
<style>
@keyframes surge{from{transform:translateY(12px);opacity:0}to{transform:none;opacity:1}}
@keyframes bate{0%{transform:rotate(-6deg) scale(2.3);opacity:0}60%{transform:rotate(-6deg) scale(.95);opacity:1}100%{transform:rotate(-6deg)}}
.surge{animation:surge .45s ease-out both}.bate{animation:bate .45s .25s cubic-bezier(.2,.9,.3,1) both}
@keyframes acende{0%{opacity:.12}35%{opacity:1}50%{opacity:.35}70%,100%{opacity:1}}
.acende{animation:acende .9s ease-out both}
@media (max-width:640px){.estrada{zoom:.8}}
</style>
<template id="ficha-molde">
<div style="color: var(--t-tinta)">
  <section aria-labelledby="t" style="background: #092518; color: #FAFDFA">
    <div style="max-width: 1240px; margin: 0 auto; padding: 38px clamp(16px, 3vw, 40px) 0">
      <div style="display: flex; flex-wrap: wrap; gap: 26px 36px; align-items: center">
        <div role="img" aria-label="{{sinalAlt}}" style="flex: none; display: flex; gap: 12px; padding: 14px 18px; border-radius: 99px; background: #04160D; border: 2px solid #1E4433">
          <sc-for list="{{luzes}}" as="z"><span class="{{z.classe}}" style="width: 54px; height: 54px; border-radius: 99px; background: {{z.cor}}; opacity: {{z.forca}}; box-shadow: {{z.brilho}}"></span></sc-for>
        </div>
        <div style="flex: 1 1 min(100%, 560px)">
          <h1 id="t" style="margin: 0; font-size: clamp(27px, 4.2vw, 42px); font-weight: 800; line-height: 1.1; letter-spacing: -0.02em; text-wrap: balance">{{titulo}}</h1>
          <p style="margin: 10px 0 0; font-size: 17px; line-height: 1.5; color: #B8C9BD">{{sub}}</p>
        </div>
      </div>

      <div style="overflow-x: auto; margin-top: 12px">
        <div class="estrada" style="position: relative; min-width: 900px; height: 292px">
          <div aria-hidden="true" style="position: absolute; left: 0; right: 0; top: 176px; height: 30px; border-radius: 99px; background: #143D2C"></div>
          <div aria-hidden="true" style="position: absolute; left: 12px; right: 12px; top: 189px; border-top: 4px dashed #3B6B53"></div>
          <div aria-hidden="true" style="position: absolute; left: 12px; width: {{andado}}; top: 189px; border-top: 4px solid #E2EC6E; transition: width .9s cubic-bezier(.5,0,.3,1)"></div>
          <svg aria-hidden="true" width="176" height="160" viewBox="0 0 176 160" fill="none" stroke="#FAFDFA" stroke-width="3.5" stroke-linejoin="round" stroke-linecap="round" style="position: absolute; right: 0; top: 20px"><path d="M14 70L88 12l74 58"/><path d="M30 60v98h116V60" fill="#0F3324"/><path d="M74 158v-52h28v52M46 82h18v18H46zM112 82h18v18h-18z"/><circle cx="95" cy="132" r="2.5" fill="#FAFDFA"/></svg>
          <div aria-hidden="true" style="position: absolute; top: 138px; left: {{posicao}}; margin-left: -19px; transition: left .9s cubic-bezier(.5,0,.3,1)"><svg width="38" height="52" viewBox="0 0 38 52"><path d="M19 51C19 51 2 31 2 18a17 17 0 0 1 34 0c0 13-17 33-17 33z" fill="#E2EC6E" stroke="#092518" stroke-width="2"/><circle cx="19" cy="18" r="6" fill="#092518"/></svg></div>
          <sc-for list="{{cancelas}}" as="c">
            <button type="button" aria-pressed="{{c.livre}}" onclick="{{c.trocar}}" style="position: absolute; left: {{c.x}}; top: 50px; width: 250px; height: 236px; margin-left: -60px; padding: 0; border: 0; background: transparent; color: #FAFDFA; text-align: left; cursor: pointer; display: flex; flex-direction: column; align-items: flex-start; justify-content: flex-start">
              <svg aria-hidden="true" width="190" height="156" viewBox="0 0 190 156" style="display: block; overflow: visible">
                <g style="transform-origin: 60px 84px; transform: {{c.braco}}; transition: transform .7s cubic-bezier(.3,1.3,.5,1)"><rect x="52" y="76" width="134" height="16" rx="8" fill="{{c.cor}}"/><path d="M84 76l-10 16M112 76l-10 16M140 76l-10 16M168 76l-10 16" stroke="#FAFDFA" stroke-width="7"/></g>
                <rect x="48" y="62" width="24" height="90" rx="6" fill="#D6E2DA"/><circle cx="60" cy="84" r="6" fill="#092518"/>
              </svg>
              <span style="display: block; margin-top: 10px; padding-left: 4px"><strong style="display: block; font-size: 17px; line-height: 1.25">{{c.nome}}</strong><span style="display: block; margin-top: 3px; font-size: 14px; font-weight: 700; color: {{c.tinta}}">{{c.estado}}</span></span>
            </button>
          </sc-for>
          <p style="position: absolute; left: 4px; top: 222px; margin: 0; font-size: 15px; font-weight: 800">Hoje</p>
          <p style="position: absolute; right: 22px; top: 222px; margin: 0; font-size: 15px; font-weight: 800; text-align: center">Assinar a escritura</p>
        </div>
      </div>
    </div>
  </section>
  <sc-fichas></sc-fichas>

  <div style="max-width: 1240px; margin: 0 auto; padding: 36px clamp(16px, 3vw, 40px) 64px; display: flex; flex-wrap: wrap; gap: 32px; align-items: flex-start">
    <section aria-labelledby="p" style="flex: 999 1 min(100%, 640px); min-width: 0; display: flex; flex-direction: column; gap: 16px">
      <h2 id="p" style="margin: 0; font-size: 26px; font-weight: 800; letter-spacing: -0.01em">Cada resposta, com a prova</h2>
        <ul style="list-style: none; margin: 0; padding: 0; background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 18px; overflow: hidden">
          <sc-for list="{{perguntas}}" as="q">
            <li style="border-top: {{q.risco}}">
              <button type="button" aria-expanded="{{q.aberta}}" onclick="{{q.abrir}}" style="width: 100%; min-height: 72px; padding: 12px 24px; border: 0; background: {{q.fundoLinha}}; color: var(--t-tinta); display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; text-align: left; cursor: pointer">
                <span style="flex: 1 1 min(100%, 260px); font-size: 18px; font-weight: 800">{{q.pergunta}}</span>
                <span style="display: inline-flex; align-items: center; gap: 9px; padding: 8px 14px; border-radius: 10px; background: {{q.fundo}}; color: {{q.tinta}}; font-size: 16px; font-weight: 800"><span style="width: 11px; height: 11px; border-radius: 99px; background: {{q.ponto}}"></span>{{q.resposta}}</span>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true" style="transform: {{q.seta}}; transition: transform .25s"><path d="M6 9l6 6 6-6"/></svg>
              </button>
              <sc-if value="{{q.aberta}}">
                <div class="surge" style="display: flex; flex-wrap: wrap; gap: 24px; padding: 8px 24px 28px">
                  <div style="flex: 1 1 min(100%, 280px); display: flex; flex-direction: column; gap: 14px">
                    <p style="margin: 0; font-size: 16px; line-height: 1.6">{{q.significa}}</p>
                    <p style="margin: 0; padding: 14px 16px; border-radius: 12px; background: var(--t-faixa); font-size: 16px; line-height: 1.55"><strong style="color: var(--t-titulo)">O que fazer:</strong> {{q.fazer}}</p>
                  </div>
                  <div class="t-claro" style="flex: 1 1 min(100%, 320px); border-radius: 3px 14px 14px 14px; background: #FFFEF6; border: 1px solid #E4E2C8; padding: 18px 20px; box-shadow: 0 10px 24px rgba(28,42,34,0.08)">
                    <p style="margin: 0 0 10px; font-size: 14px; font-weight: 800; color: var(--t-titulo)">{{q.fonte}}</p>
                    <sc-if value="{{q.trecho}}"><p style="margin: 0; font-family: 'Courier Prime', monospace; font-size: 16px; line-height: 1.75">{{q.trecho.a}}<span style="background: #E2EC6E; padding: 2px 4px; border-radius: 3px; font-weight: 700">{{q.trecho.b}}</span>{{q.trecho.c}}</p></sc-if>
                    <sc-for list="{{q.lista}}" as="i"><p style="margin: 0; padding: 10px 0; border-top: 1px dashed #D6D3B4; display: flex; align-items: center; gap: 10px; font-size: 15px"><span style="flex: none; width: 10px; height: 10px; border-radius: 99px; background: {{i.ponto}}"></span><span class="t-fonte"><sc-if value="{{i.logo}}"><span class="t-orgao" aria-hidden="true" title="{{i.logo.nome}}"><sc-if value="{{i.logo.src}}"><img src="{{i.logo.src}}" alt=""></sc-if>{{i.logo.iniciais}}</span></sc-if><span>{{i.nome}}</span></span><strong style="color: {{i.tinta}}">{{i.res}}</strong></p></sc-for>
                  </div>
                </div>
              </sc-if>
            </li>
          </sc-for>
        </ul>
      <p style="margin: 4px 0 0; font-size: 15px; line-height: 1.55; color: var(--t-suave)">{{consultado}}</p>
    </section>

    <aside style="flex: 1 1 min(100%, 320px); display: flex; flex-direction: column; gap: 18px">
      <section aria-labelledby="a" style="background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 18px; padding: 22px 22px 14px">
        <div style="display: flex; justify-content: space-between; align-items: baseline; gap: 10px"><h2 id="a" style="margin: 0; font-size: 21px; font-weight: 800">Antes de assinar</h2><strong style="font-size: 16px; color: var(--t-titulo)">{{quantos}} de {{total}}</strong></div>
        <ul style="list-style: none; margin: 12px 0 0; padding: 0">
          <sc-for list="{{lista}}" as="i">
            <li><label style="display: flex; gap: 13px; align-items: flex-start; min-height: 46px; padding: 11px 0; border-top: 1px solid var(--t-pauta); cursor: pointer">
              <input type="checkbox" checked="{{i.feito}}" oninput="{{i.trocar}}" style="flex: none; width: 22px; height: 22px; margin: 1px 0 0; accent-color: var(--t-acao)">
              <span><strong style="display: block; font-size: 16px; line-height: 1.35; text-decoration: {{i.risco}}; color: {{i.tinta}}">{{i.nome}}</strong><span style="font-size: 14px; color: var(--t-suave)">{{i.quem}}</span></span>
            </label></li>
          </sc-for>
        </ul>
      </section>
      <section aria-labelledby="c" style="background: #10422E; color: #FAFDFA; border-radius: 18px; padding: 22px">
        <h2 id="c" style="margin: 0 0 6px; font-size: 19px; font-weight: 800">Mostrar ao cliente</h2>
        <p style="margin: 0 0 16px; font-size: 15px; line-height: 1.5; color: #D6E2DA">O PDF traz tudo o que está nesta tela, com os comprovantes. Para mandar com a sua logo, gere com a sua marca.</p>
        <button type="button" onclick="{{enviar}}" style="width: 100%; min-height: 48px; border: 0; border-radius: 12px; background: #FAFDFA; color: #092518; font-weight: 800; cursor: pointer">{{rotuloEnviar}}</button>
        <sc-if value="{{marca.pronto}}"><a href="{{marca.pronto}}" target="_blank" rel="noopener" style="display: flex; align-items: center; justify-content: center; width: 100%; box-sizing: border-box; min-height: 48px; margin-top: 10px; border: 1px solid #E2EC6E; border-radius: 12px; color: #FAFDFA; font-weight: 800; text-decoration: none">Abrir com a minha marca</a></sc-if>
        <sc-if value="{{marca.gerar}}"><button type="button" onclick="{{comMarca}}" style="width: 100%; min-height: 48px; margin-top: 10px; border: 1px solid #E2EC6E; border-radius: 12px; background: transparent; color: #FAFDFA; font-size: 16px; font-weight: 800; cursor: pointer">Gerar com a minha marca</button><p style="margin: 8px 0 0; font-size: 14px; color: #B8C9BD; text-align: center">{{marca.sub}}</p></sc-if>
      </section>
    </aside>
  </div>
</div>
</template>
@endverbatim
