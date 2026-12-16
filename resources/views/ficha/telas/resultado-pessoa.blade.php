@verbatim
<style>
@keyframes surge{from{transform:translateY(12px);opacity:0}to{transform:none;opacity:1}}
@keyframes bate{0%{transform:rotate(-6deg) scale(2.3);opacity:0}60%{transform:rotate(-6deg) scale(.95);opacity:1}100%{transform:rotate(-6deg)}}
.surge{animation:surge .45s ease-out both}.bate{animation:bate .45s .25s cubic-bezier(.2,.9,.3,1) both}
@keyframes puxa{from{transform:none}to{transform:translateY(7px) scale(1.28)}}
@media (max-width:640px){.encolhe{zoom:.5}}
.puxa{animation:puxa .6s .3s cubic-bezier(.3,1.4,.5,1) both}
</style>
<template id="ficha-molde">
<div style="color: var(--t-tinta)">
  <section aria-labelledby="t" style="background: #092518; color: #FAFDFA">
    <div style="max-width: 1240px; margin: 0 auto; padding: 40px clamp(16px, 3vw, 40px) 40px; display: flex; flex-wrap: wrap; gap: 34px 64px; align-items: center">
      <div style="flex: 1 1 min(100%, 420px)">
        <h1 id="t" style="margin: 0; font-size: 46px; font-weight: 800; line-height: 1.08; letter-spacing: -0.02em; text-wrap: balance">{{titulo}}</h1>
        <p style="margin: 14px 0 0; font-size: 18px; line-height: 1.55; color: #B8C9BD">{{apoio}}</p>
      </div>
      <div style="flex: 0 1 min(100%, 620px); min-width: 0">
        <div role="img" aria-label="{{ondeAlt}}" class="encolhe" style="display: grid; grid-template-columns: auto auto; justify-content: center; gap: 16px 24px; padding: 18px 22px 22px; border-radius: 18px; background: #0F3324">
          <sc-for list="{{armarios}}" as="a">
            <div><p style="margin: 0 0 7px; font-size: 14px; font-weight: 700; color: #B8C9BD; white-space: nowrap">{{a.nome}}</p><div style="display: grid; grid-template-columns: repeat({{a.cols}}, 39px); gap: 6px 7px">
              <sc-for list="{{a.gavetas}}" as="g"><span class="{{g.classe}}" style="position: relative; z-index: {{g.z}}; height: 34px; border-radius: 6px; display: grid; place-items: center; font-family: 'Courier Prime', monospace; font-size: 14px; font-weight: 700; background: {{g.fundo}}; color: {{g.tinta}}">{{g.uf}}</span></sc-for>
            </div></div>
          </sc-for>
        </div>
        <p style="margin: 12px 0 0; font-size: 15px; color: #B8C9BD">{{onde}}</p>
      </div>
    </div>
  </section>

  <section aria-labelledby="o" style="background: #0F3324; color: #FAFDFA">
    <div style="max-width: 1240px; margin: 0 auto; padding: 26px clamp(16px, 3vw, 40px) 30px">
      <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 14px 24px">
        <h2 id="o" style="margin: 0; font-size: 21px; font-weight: 800">O que você vai fazer com esta pessoa?</h2>
        <div role="group" aria-labelledby="o" style="display: flex; flex-wrap: wrap; gap: 8px">
          <sc-for list="{{papeis}}" as="p"><button type="button" aria-pressed="{{p.atual}}" onclick="{{p.escolher}}" style="min-height: 46px; padding: 0 20px; border-radius: 99px; border: 2px solid {{p.borda}}; background: {{p.fundo}}; color: {{p.tinta}}; font-size: 16px; font-weight: 800; cursor: pointer">{{p.nome}}</button></sc-for>
        </div>
      </div>
      <p aria-live="polite" style="margin: 18px 0 0; max-width: 60ch; font-size: 21px; font-weight: 700; line-height: 1.45; min-height: 62px">{{leitura}}</p>
    </div>
  </section>

  <div style="max-width: 1240px; margin: 0 auto; padding: 36px clamp(16px, 3vw, 40px) 64px; display: flex; flex-wrap: wrap; gap: 32px; align-items: flex-start">
    <section aria-labelledby="p" style="flex: 999 1 min(100%, 640px); min-width: 0; display: flex; flex-direction: column; gap: 18px">
      <h2 id="p" style="margin: 0; font-size: 26px; font-weight: 800; letter-spacing: -0.01em">{{tituloLista}}</h2>
      <sc-for list="{{processos}}" as="p">
        <article style="position: relative; margin-top: 18px; background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 0 18px 18px 18px">
          <span style="position: absolute; left: -1px; top: -31px; height: 31px; box-sizing: border-box; padding: 6px 16px 0; border-radius: 10px 10px 0 0; background: {{p.aba}}; color: #FFFFFF; font-size: 15px; font-weight: 800">{{p.polo}}</span>
          <button type="button" aria-expanded="{{p.aberto}}" onclick="{{p.abrir}}" style="width: 100%; padding: 20px 24px 18px; border: 0; border-radius: inherit; background: transparent; color: inherit; text-align: left; cursor: pointer; display: flex; flex-direction: column; gap: 12px">
            <span style="width: 100%; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: baseline; gap: 4px 18px"><strong style="font-size: 20px">{{p.titulo}}</strong><strong style="font-size: 20px; font-variant-numeric: tabular-nums">{{p.valor}}</strong></span>
            <span aria-hidden="true" style="width: 100%; height: 12px; border-radius: 99px; background: var(--t-cinza)"><span style="display: block; width: {{p.tamanho}}; height: 12px; border-radius: 99px; background: {{p.aba}}"></span></span>
            <span style="font-size: 15px; color: var(--t-suave)">{{p.resumo}}</span>
          </button>
          <sc-if value="{{p.aberto}}">
            <div class="surge" style="padding: 4px 24px 24px; display: flex; flex-wrap: wrap; gap: 20px">
              <dl style="flex: 1 1 min(100%, 260px); margin: 0; font-size: 15px"><sc-for list="{{p.dados}}" as="d"><div style="display: flex; gap: 14px; padding: 9px 0; border-top: 1px solid var(--t-pauta)"><dt style="flex: 0 0 92px; color: var(--t-suave)">{{d.a}}</dt><dd style="margin: 0; font-weight: 700; overflow-wrap: anywhere">{{d.b}}</dd></div></sc-for></dl>
              <div style="flex: 1 1 min(100%, 260px); border-radius: 14px; background: var(--t-faixa); padding: 16px 18px"><p style="margin: 0 0 6px; font-size: 14px; font-weight: 800; color: var(--t-titulo)">O que falta saber</p><p style="margin: 0; font-size: 15px; line-height: 1.55">{{p.falta}}</p></div>
            </div>
          </sc-if>
        </article>
      </sc-for>
      <sc-if value="{{nenhum}}"><div style="border-radius: 18px; background: var(--t-verde-f); color: var(--t-verde); padding: 22px 24px"><p style="margin: 0; font-size: 19px; font-weight: 800">Nenhum processo encontrado nos tribunais consultados.</p><p style="margin: 6px 0 0; font-size: 16px; line-height: 1.55">Não é certidão: processo em segredo de justiça ou cadastrado só pelo nome não aparece na busca por documento.</p></div></sc-if>
      <sc-if value="{{mais}}"><button type="button" onclick="{{verMais}}" style="align-self: flex-start; min-height: 48px; padding: 0 20px; border-radius: 12px; border: 1px solid var(--t-pauta-f); background: var(--t-folha); color: var(--t-titulo); font-size: 16px; font-weight: 800; cursor: pointer">{{mais}}</button></sc-if>
    </section>

    <aside style="flex: 1 1 min(100%, 330px); display: flex; flex-direction: column; gap: 18px">
      <section aria-labelledby="q" style="background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 18px; padding: 22px">
        <h2 id="q" style="margin: 0 0 10px; font-size: 21px; font-weight: 800">Peça a {{primeiro}}</h2>
        <ul style="list-style: none; margin: 0; padding: 0"><sc-for list="{{pedir}}" as="i"><li class="surge" style="display: flex; gap: 13px; padding: 12px 0; border-top: 1px solid var(--t-pauta); font-size: 16px; line-height: 1.45"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true" style="color: var(--t-titulo); flex: none; margin-top: 2px"><path d="M5 12h14M13 6l6 6-6 6"/></svg><span>{{i}}</span></li></sc-for></ul>
        <button type="button" onclick="{{copiar}}" style="margin-top: 8px; width: 100%; min-height: 48px; border: 0; border-radius: 12px; background: var(--t-acao); color: var(--t-acao-t); font-size: 16px; font-weight: 800; cursor: pointer">{{rotuloCopiar}}</button>
      </section>
      <section aria-labelledby="f" style="background: var(--t-faixa); border-radius: 18px; padding: 22px">
        <h2 id="f" style="margin: 0 0 4px; font-size: 21px; font-weight: 800">O que ainda não vimos</h2>
        <p style="margin: 0 0 12px; font-size: 15px; line-height: 1.5; color: var(--t-texto)">Estas consultas não fazem parte deste pedido.</p>
        <sc-for list="{{faltam}}" as="x"><a href="{{x.url}}" style="display: flex; justify-content: space-between; align-items: center; min-height: 48px; border-top: 1px solid var(--t-pauta); font-size: 16px; color: var(--t-tinta); text-decoration: none"><span>{{x.nome}}</span><strong style="color: var(--t-titulo)">Pedir</strong></a></sc-for>
      </section>
    </aside>
  </div>
</div>
</template>
@endverbatim
