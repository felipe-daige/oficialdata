@verbatim
<style>
@keyframes surge{from{transform:translateY(12px);opacity:0}to{transform:none;opacity:1}}
@keyframes bate{0%{transform:rotate(-6deg) scale(2.3);opacity:0}60%{transform:rotate(-6deg) scale(.95);opacity:1}100%{transform:rotate(-6deg)}}
.surge{animation:surge .45s ease-out both}.bate{animation:bate .45s .25s cubic-bezier(.2,.9,.3,1) both}
@keyframes sai{from{transform:translateY(90px);opacity:0}to{transform:none;opacity:1}}
@media (max-width:1180px){.fundo{background:#092518!important}.sobre{color:#FAFDFA}}
.sai{animation:sai .7s cubic-bezier(.2,.8,.3,1) both}
</style>
<template id="ficha-molde">
<div style="color: var(--t-tinta)">
  <div class="fundo" style="min-height: 932px; box-sizing: border-box; background: linear-gradient(#092518 0 560px, var(--t-papel) 560px)">
    <div style="max-width: 1240px; margin: 0 auto; padding: 44px clamp(16px, 3vw, 40px) 60px; display: flex; flex-wrap: wrap; gap: 36px 72px; align-items: flex-start">
      <article class="sai t-claro" aria-label="A certidão" style="flex: 0 1 min(100%, 500px); min-width: 0; min-height: 790px; box-sizing: border-box; background: var(--t-folha); border-radius: 5px; padding: 46px 44px; box-shadow: 0 30px 70px rgba(4,22,13,0.4); font-family: 'Courier Prime', monospace; display: flex; flex-direction: column">
        <p style="margin: 0; text-align: center; font-size: 16px; font-weight: 700; line-height: 1.5">{{orgaoPapel}}</p>
        <p style="margin: 18px 0 26px; text-align: center; font-size: 22px; font-weight: 700; line-height: 1.3">{{nomePapel}}</p>
        <sc-for list="{{papel}}" as="l"><p style="margin: 0 0 14px; font-size: 16px; line-height: 1.6">{{l}}</p></sc-for>
        <div style="margin: auto 0; padding: 26px 0; display: grid; place-items: center"><p class="bate" style="margin: 0; padding: 14px 26px; border: 6px solid {{cor.ponto}}; border-radius: 12px; color: {{cor.tinta}}; font-size: {{corpoCarimbo}}; font-weight: 700; letter-spacing: 0.04em; line-height: 1.1; text-align: center; transform: rotate(-6deg)">{{carimbo}}</p></div>
        <p style="margin: 0; padding-top: 16px; border-top: 1px dashed #B9C4BD; font-size: 15px; color: var(--t-texto)">{{codigoPapel}}</p>
      </article>

      <div style="flex: 1 1 min(100%, 520px); min-width: 0; display: flex; flex-direction: column; gap: 30px">
        <div style="color: #FAFDFA; min-height: 236px; display: flex; flex-direction: column">
          <h1 style="margin: 0; font-size: 46px; font-weight: 800; line-height: 1.08; letter-spacing: -0.02em; text-wrap: balance">{{titulo}}</h1>
          <p style="margin: 18px 0 0; font-size: 19px; line-height: 1.55; color: #D6E2DA">{{texto}}</p>
          <sc-if value="{{temPrazo}}">
            <div style="margin-top: auto; padding: 28px 0 32px">
              <p style="margin: 0 0 12px; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px 16px; font-size: 17px; font-weight: 800"><span>{{prazo.titulo}}</span><span style="color: #E2EC6E">{{prazo.falta}}</span></p>
              <div role="img" aria-label="{{prazo.alt}}" style="height: 18px; border-radius: 99px; background: #E2EC6E; overflow: hidden"><span style="display: block; width: {{prazo.w}}; height: 18px; background: #3B6B53"></span></div>
              <p style="margin: 10px 0 0; display: flex; justify-content: space-between; font-size: 15px; color: #B8C9BD"><span>{{prazo.de}}</span><span>{{prazo.ate}}</span></p>
            </div>
          </sc-if>
          <sc-if value="{{semPrazo}}">
            <p style="margin: auto 0 32px; padding: 20px 24px; border-radius: 16px; background: #0F3324; font-size: 18px; line-height: 1.5"><strong style="color: #E2EC6E">{{aviso.forte}}</strong> {{aviso.texto}}</p>
          </sc-if>
        </div>

        <section style="background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 18px; overflow: hidden">
          <sc-for list="{{blocos}}" as="b"><div style="padding: 20px 26px; border-top: {{b.risco}}"><h2 style="margin: 0 0 4px; font-size: 18px; font-weight: 800; color: var(--t-titulo)">{{b.titulo}}</h2><p style="margin: 0; font-size: 16px; line-height: 1.6">{{b.texto}}</p></div></sc-for>
        </section>

        <sc-if value="{{fontes}}"><section style="background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 18px; overflow: hidden">
          <sc-for list="{{fontes}}" as="f"><p style="margin: 0; min-height: 54px; box-sizing: border-box; padding: 10px 26px; border-top: {{f.risco}}; display: flex; align-items: center; gap: 12px; font-size: 16px"><span style="flex: none; width: 11px; height: 11px; border-radius: 99px; background: {{f.ponto}}"></span><span style="flex: 1">{{f.nome}}</span><strong style="color: {{f.tinta}}; text-align: right">{{f.res}}</strong></p></sc-for>
        </section></sc-if>
        <div style="display: flex; flex-wrap: wrap; gap: 12px"><button type="button" onclick="{{verPdf}}" style="min-height: 50px; padding: 0 22px; border: 0; border-radius: 12px; background: var(--t-acao); color: var(--t-acao-t); font-size: 16px; font-weight: 800; cursor: pointer">Abrir o documento original</button><button type="button" onclick="{{enviar}}" style="min-height: 50px; padding: 0 20px; border-radius: 12px; border: 1px solid var(--t-pauta-f); background: var(--t-folha); color: var(--t-titulo); font-size: 16px; font-weight: 800; cursor: pointer">{{rotuloEnviar}}</button><sc-if value="{{deNovo}}"><a href="{{deNovo}}" style="display: inline-flex; align-items: center; min-height: 50px; padding: 0 20px; border-radius: 12px; border: 1px solid var(--t-pauta-f); background: var(--t-folha); color: var(--t-titulo); font-size: 16px; font-weight: 800; text-decoration: none">Pedir de novo</a></sc-if></div>
      </div>
    </div>
  </div>
</div>
</template>
@endverbatim
