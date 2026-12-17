@verbatim
<style>
@keyframes surge{from{transform:translateY(12px);opacity:0}to{transform:none;opacity:1}}
@keyframes bate{0%{transform:rotate(-6deg) scale(2.3);opacity:0}60%{transform:rotate(-6deg) scale(.95);opacity:1}100%{transform:rotate(-6deg)}}
.surge{animation:surge .45s ease-out both}.bate{animation:bate .45s .25s cubic-bezier(.2,.9,.3,1) both}
@keyframes assina{from{stroke-dashoffset:260}to{stroke-dashoffset:0}}
.assina{stroke-dasharray:260;animation:assina 1.1s .2s ease-out both}
</style>
<template id="ficha-molde">
<div style="color: var(--t-tinta)">
  <section aria-labelledby="t" style="background: #092518; color: #FAFDFA">
    <div style="max-width: 1240px; margin: 0 auto; padding: 40px clamp(16px, 3vw, 40px) 0; display: flex; flex-wrap: wrap; gap: 34px 64px; align-items: flex-end">
      <div style="flex: 1 1 min(100%, 560px); padding-bottom: 46px">
        <h1 id="t" aria-live="polite" style="margin: 0; font-size: 48px; font-weight: 800; line-height: 1.08; letter-spacing: -0.02em; text-wrap: balance">{{titulo}}</h1>
        <p style="margin: 16px 0 0; font-size: 18px; line-height: 1.55; color: #D6E2DA; min-height: 84px">{{texto}}</p>
        <p style="margin: 22px 0 10px; font-size: 16px; font-weight: 800">Com qual garantia?</p>
        <div role="group" aria-label="Garantia" style="display: flex; flex-wrap: wrap; gap: 8px">
          <sc-for list="{{garantias}}" as="g"><button type="button" aria-pressed="{{g.atual}}" onclick="{{g.escolher}}" style="min-height: 48px; padding: 0 20px; border-radius: 99px; border: 2px solid {{g.borda}}; background: {{g.fundo}}; color: {{g.tinta}}; font-size: 16px; font-weight: 800; cursor: pointer">{{g.nome}}</button></sc-for>
        </div>
        <p style="margin: 14px 0 0; font-size: 15px; color: #B8C9BD">Escolha uma só: a Lei do Inquilinato não aceita duas garantias no mesmo contrato.</p>
      </div>
      <div style="flex: 0 1 min(100%, 470px); min-width: 0; align-self: flex-end">
        <div class="t-claro" style="background: var(--t-folha); border-radius: 6px 6px 0 0; padding: 32px 36px 30px; min-height: 440px; box-shadow: 0 -12px 60px rgba(0,0,0,0.35)">
          <p style="margin: 0; text-align: center; font-family: 'Courier Prime', monospace; font-size: 18px; font-weight: 700">CONTRATO DE LOCAÇÃO</p>
          <p style="margin: 14px 0 0; font-family: 'Courier Prime', monospace; font-size: 15px; line-height: 1.65">Aluguel de {{aluguel}} por mês. Garantia: <strong>{{clausula}}</strong>.</p>
          <h2 style="margin: 22px 0 0; font-size: 17px; font-weight: 800; color: var(--t-titulo)">{{quantos}}</h2>
          <sc-for list="{{assinaturas}}" as="a">
            <div class="surge" style="margin-top: 8px">
              <svg aria-hidden="true" width="230" height="40" viewBox="0 0 230 40" fill="none" stroke="#A9BBD6" stroke-width="2.6" stroke-linecap="round" style="display: block"><path class="assina" d="{{a.traco}}"/></svg>
              <p style="margin: 0; padding-top: 7px; border-top: 2px solid #1C2A22; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 12px; font-size: 15px"><strong>{{a.nome}}</strong><span style="color: {{a.cor}}; font-weight: {{a.peso}}">{{a.papel}}</span></p>
            </div>
          </sc-for>
        </div>
      </div>
    </div>
  </section>
  <sc-fichas></sc-fichas>

  <div style="max-width: 1240px; margin: 0 auto; padding: 40px clamp(16px, 3vw, 40px) 64px; display: flex; flex-direction: column; gap: 36px">
    <sc-if value="{{temRenda}}"><section aria-labelledby="r" style="background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 20px; padding: 28px 30px">
      <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: baseline; gap: 6px 24px"><h2 id="r" style="margin: 0; font-size: 26px; font-weight: 800; letter-spacing: -0.01em">{{rendaTitulo}}</h2><p style="margin: 0; font-size: 16px; color: var(--t-suave)">{{rendaTexto}}</p></div>
      <div role="img" aria-label="{{rendaAlt}}" style="position: relative; margin-top: 46px; display: grid; grid-template-columns: repeat({{nBlocos}}, 1fr); gap: 8px">
        <sc-for list="{{blocos}}" as="b"><div style="height: 66px; border-radius: 10px; background: var(--t-cinza); overflow: hidden"><div style="width: {{b.w}}; height: 66px; background: {{b.cor}}; color: {{b.tinta}}; display: flex; align-items: center; padding: 0 16px; box-sizing: border-box; font-size: 15px; font-weight: 800; white-space: nowrap">{{b.nome}}</div></div></sc-for>
        <span aria-hidden="true" style="position: absolute; left: {{minimo}}; top: -12px; bottom: -8px; border-left: 3px dashed #1C2A22"></span>
        <span style="position: absolute; left: {{minimo}}; top: -38px; transform: translateX(-50%); font-size: 15px; font-weight: 800; white-space: nowrap">mínimo recomendado: 3</span>
      </div>
      <p style="margin: 20px 0 0; font-size: 15px; line-height: 1.55; color: var(--t-suave)">A renda é uma estimativa de mercado. Peça os 3 últimos comprovantes para confirmar.</p>
    </section></sc-if>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(440px, 100%), 1fr)); gap: 24px">
      <sc-for list="{{pessoas}}" as="p">
        <section style="background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 20px; padding: 26px 28px 18px; opacity: {{p.forca}}; transition: opacity .3s">
          <div style="display: flex; align-items: center; gap: 16px; margin-bottom: 14px">
            <span style="flex: none; width: 58px; height: 58px; border-radius: 99px; background: #10422E; color: #E2EC6E; display: grid; place-items: center; font-size: 20px; font-weight: 800">{{p.ini}}</span>
            <div style="flex: 1"><h2 style="margin: 0; font-size: 23px; font-weight: 800">{{p.nome}}</h2><p style="margin: 2px 0 0; font-size: 15px; color: var(--t-suave)">{{p.papel}}</p></div>
            <span style="padding: 8px 14px; border-radius: 10px; background: {{p.fundoNota}}; color: {{p.tintaNota}}; font-size: 16px; font-weight: 800">{{p.nota}}</span>
          </div>
          <sc-for list="{{p.itens}}" as="i"><p style="margin: 0; min-height: 50px; box-sizing: border-box; padding: 8px 0; border-top: 1px solid var(--t-pauta); display: flex; align-items: center; gap: 12px; font-size: 16px"><span style="flex: none; width: 11px; height: 11px; border-radius: 99px; background: {{i.ponto}}"></span><span style="flex: 1">{{i.nome}}</span><strong style="color: {{i.tinta}}; text-align: right">{{i.res}}</strong></p></sc-for>
        </section>
      </sc-for>
    </div>
    <p style="margin: 0; font-size: 15px; line-height: 1.55; color: var(--t-suave)">{{consultado}} A sugestão é nossa leitura das consultas, não promessa de pagamento. A decisão é sua.</p>
  </div>
</div>
</template>
@endverbatim
