@verbatim
<style>
@keyframes surge{from{transform:translateY(12px);opacity:0}to{transform:none;opacity:1}}
@keyframes bate{0%{transform:rotate(-6deg) scale(2.3);opacity:0}60%{transform:rotate(-6deg) scale(.95);opacity:1}100%{transform:rotate(-6deg)}}
.surge{animation:surge .45s ease-out both}.bate{animation:bate .45s .25s cubic-bezier(.2,.9,.3,1) both}
@keyframes balanca{0%{transform:rotate(-9deg)}40%{transform:rotate(6deg)}70%{transform:rotate(-3deg)}100%{transform:none}}
.balanca{transform-origin:50% 0;animation:balanca 1.3s ease-out both}
</style>
<template id="ficha-molde">
<div style="color: var(--t-tinta)">
  <section aria-labelledby="t" style="background: #092518; color: #FAFDFA">
    <div style="max-width: 1240px; margin: 0 auto; padding: 40px clamp(16px, 3vw, 40px) 0; display: flex; flex-wrap: wrap; gap: 30px 56px; align-items: flex-end">
      <div style="flex: 1 1 min(100%, 520px); padding-bottom: 44px">
        <p style="margin: 0 0 18px; display: inline-flex; align-items: center; gap: 12px; padding: 9px 18px 9px 10px; border-radius: 99px; background: #04160D; font-size: 16px; font-weight: 800; color: #FAFDFA"><span style="width: 26px; height: 26px; border-radius: 99px; background: {{luz}}; box-shadow: 0 0 22px 5px {{brilho}}"></span>{{rotulo}}</p>
        <h1 id="t" style="margin: 0; font-size: 46px; font-weight: 800; line-height: 1.08; letter-spacing: -0.02em; text-wrap: balance">{{titulo}}</h1>
        <p style="margin: 14px 0 0; font-size: 17px; line-height: 1.55; color: #B8C9BD">{{sub}}</p>
      </div>
      <svg role="img" aria-label="{{placaAlt}}" width="460" height="300" viewBox="0 0 460 300" fill="none" stroke="#FAFDFA" stroke-width="4" stroke-linejoin="round" stroke-linecap="round" style="max-width: 100%; display: block; margin: 0 auto">
        <path d="M150 132L290 24l140 108"/><path d="M178 112v186h224V112" fill="#0F3324"/><path d="M262 298v-92h56v92M204 146h38v38h-38zM338 146h38v38h-38z"/><circle cx="306" cy="254" r="3.5" fill="#FAFDFA"/>
        <path d="M52 298V96h96"/><g class="balanca" style="transform-origin: 100px 108px"><path d="M74 98v22M126 98v22" stroke-width="3"/><rect x="38" y="120" width="124" height="82" rx="8" fill="#E2EC6E" stroke="none"/><text x="100" y="156" text-anchor="middle" font-family="Manrope" font-weight="800" font-size="20" fill="#092518" stroke="none">{{placa}}</text><text x="100" y="182" text-anchor="middle" font-family="Manrope" font-weight="700" font-size="15" fill="#092518" stroke="none">{{placaApoio}}</text></g>
        <path d="M4 298h452" stroke="#E2EC6E" stroke-width="5"/>
      </svg>
    </div>
  </section>
  <sc-fichas></sc-fichas>

  <div style="max-width: 1240px; margin: 0 auto; padding: 36px clamp(16px, 3vw, 40px) 64px; display: flex; flex-direction: column; gap: 34px">
    <div style="display: flex; flex-wrap: wrap; gap: 28px; align-items: stretch">
      <section aria-labelledby="d" style="flex: 1 1 min(100%, 480px); background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 18px; padding: 24px 26px">
        <h2 id="d" style="margin: 0 0 8px; font-size: 24px; font-weight: 800">Dados conferidos para o anúncio</h2>
        <dl style="margin: 0">
          <sc-for list="{{fatos}}" as="f">
            <div style="display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 16px; padding: 13px 0; border-top: 1px solid var(--t-pauta)"><dt style="flex: 0 0 130px; font-size: 15px; color: var(--t-suave)">{{f.nome}}</dt><dd style="flex: 1 1 min(100%, 200px); margin: 0; font-size: 17px; font-weight: 800">{{f.valor}}</dd><dd style="margin: 0; font-size: 14px; color: var(--t-suave)">{{f.fonte}}</dd></div>
          </sc-for>
        </dl>
      </section>
      <section aria-labelledby="x" class="t-claro" style="flex: 1 1 min(100%, 420px); background: #FFFEF6; border: 1px solid #E4E2C8; border-radius: 4px 18px 18px 18px; padding: 24px 26px; display: flex; flex-direction: column; gap: 14px; box-shadow: 0 14px 30px rgba(28,42,34,0.08)">
        <h2 id="x" style="margin: 0; font-size: 24px; font-weight: 800">Texto pronto para colar</h2>
        <p style="margin: 0; font-family: 'Courier Prime', monospace; font-size: 17px; line-height: 1.7">{{texto}}</p>
        <button type="button" onclick="{{copiar}}" style="margin-top: auto; align-self: flex-start; min-height: 48px; padding: 0 22px; border: 0; border-radius: 12px; background: var(--t-acao); color: var(--t-acao-t); font-size: 16px; font-weight: 800; cursor: pointer">{{rotuloCopiar}}</button>
        <p style="margin: 0; padding-top: 14px; border-top: 1px dashed #D6D3B4; font-size: 15px; line-height: 1.55"><strong>Evite "livre de qualquer dívida".</strong> A matrícula mostra só o que foi registrado até a data da consulta.</p>
      </section>
    </div>

    <div style="display: flex; flex-wrap: wrap; gap: 32px; align-items: flex-start">
      <section aria-labelledby="p" style="flex: 999 1 min(100%, 620px); min-width: 0; display: flex; flex-direction: column; gap: 16px">
        <h2 id="p" style="margin: 0; font-size: 26px; font-weight: 800">Cada resposta, com a prova</h2>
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
      </section>
      <aside aria-labelledby="a" style="flex: 1 1 min(100%, 320px); background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 18px; padding: 22px 22px 14px">
        <div style="display: flex; justify-content: space-between; align-items: baseline"><h2 id="a" style="margin: 0; font-size: 21px; font-weight: 800">Antes de anunciar</h2><strong style="font-size: 16px; color: var(--t-titulo)">{{quantos}} de {{total}}</strong></div>
        <ul style="list-style: none; margin: 12px 0 0; padding: 0">
          <sc-for list="{{lista}}" as="i">
            <li><label style="display: flex; gap: 13px; align-items: flex-start; min-height: 46px; padding: 11px 0; border-top: 1px solid var(--t-pauta); cursor: pointer"><input type="checkbox" checked="{{i.feito}}" oninput="{{i.trocar}}" style="flex: none; width: 22px; height: 22px; margin: 1px 0 0; accent-color: var(--t-acao)"><span><strong style="display: block; font-size: 16px; line-height: 1.35; text-decoration: {{i.risco}}; color: {{i.tinta}}">{{i.nome}}</strong><span style="font-size: 14px; color: var(--t-suave)">{{i.quem}}</span></span></label></li>
          </sc-for>
        </ul>
      </aside>
    </div>
  </div>
</div>
</template>
@endverbatim
