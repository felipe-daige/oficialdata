@verbatim
<style>
@keyframes folheia{0%,100%{transform:translateY(0)}50%{transform:translateY(-5px)}}
@keyframes chega{0%{transform:translate(-190px,40px) rotate(-9deg) scale(.5);opacity:0}70%{transform:translate(6px,-3px) rotate(1deg) scale(1.02);opacity:1}100%{transform:none;opacity:1}}
@keyframes surge{from{transform:translateY(10px);opacity:0}to{transform:none;opacity:1}}
.pasta{animation:folheia .5s ease-in-out infinite}
.chega{animation:chega .75s cubic-bezier(.2,.8,.3,1) both}
.surge{animation:surge .5s ease-out both}
</style>
<template id="ficha-molde">
<div style="display: flex; flex-direction: column; color: #FAFDFA">

  <div style="flex: 1; box-sizing: border-box; width: 100%; max-width: 1400px; margin: 0 auto; padding: 34px clamp(16px, 3vw, 40px) 44px; display: flex; flex-direction: column; gap: 28px">
    <div style="display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 20px">
      <div>
        <h1 style="margin: 0; font-size: clamp(28px, 4.4vw, 42px); font-weight: 800; letter-spacing: -0.02em; line-height: 1.1">{{titulo}}</h1>
        <p aria-live="polite" style="margin: 10px 0 0; font-family: 'Courier Prime', monospace; font-size: 18px; color: #E2EC6E; min-height: 24px">{{fala}}</p>
      </div>
      <p style="margin: 0; font-size: 16px; color: #B8C9BD"><strong style="font-size: 42px; line-height: 1; color: #FAFDFA; font-variant-numeric: tabular-nums">{{feitos}}</strong> {{deQuantos}}</p>
    </div>

    <div style="display: flex; flex-wrap: wrap; gap: 28px; align-items: flex-start">
      <div style="flex: 999 1 min(100%, 820px); min-width: 0; overflow-x: auto">
        <div style="min-width: 880px; display: grid; grid-template-columns: 9fr 2.3fr; gap: 16px">
          <sc-for list="{{armarios}}" as="a">
            <section style="min-width: 0; background: #0D2F21; border-radius: 16px; padding: 14px 16px 18px; box-sizing: border-box">
              <h2 style="margin: 0 0 6px; font-size: 16px; font-weight: 700; color: #D6E2DA; white-space: nowrap">{{a.nome}}</h2>
              <div style="display: grid; grid-template-columns: repeat({{a.cols}}, minmax(0, 1fr)); gap: 8px 10px">
                <sc-for list="{{a.gavetas}}" as="g">
                  <div style="position: relative; height: 92px; padding-top: 20px; box-sizing: border-box">
                    <sc-if value="{{g.aberta}}">
                      <span class="pasta" aria-hidden="true" style="position: absolute; left: 10px; right: 10px; top: 2px; height: 40px; border-radius: 5px 5px 0 0; background: #FFFFFF"></span>
                      <span class="pasta" aria-hidden="true" style="position: absolute; left: 16px; right: 22px; top: 9px; height: 34px; border-radius: 5px 5px 0 0; background: #DCE6DF; animation-delay: .16s"></span>
                    </sc-if>
                    <sc-if value="{{g.achou}}">
                      <span class="surge" style="position: absolute; left: 14px; top: 0; height: 34px; padding: 2px 10px 0; box-sizing: border-box; border-radius: 6px 6px 0 0; background: #F87171; color: #3B0A0A; font-size: 14px; font-weight: 800">{{g.achou}}</span>
                    </sc-if>
                    <div style="position: relative; height: 72px; border-radius: 8px; box-sizing: border-box; padding: 11px 4px 0; display: flex; flex-direction: column; align-items: center; gap: 11px; background: {{g.fundo}}; transform: {{g.puxada}}; box-shadow: {{g.sombra}}; transition: transform .35s cubic-bezier(.3,1.3,.5,1), background .4s, box-shadow .35s">
                      <span style="min-width: 50px; padding: 3px 6px; box-sizing: border-box; border-radius: 4px; text-align: center; font-family: 'Courier Prime', monospace; font-weight: 700; font-size: 15px; background: {{g.etiqueta}}; color: {{g.tinta}}; transition: background .4s">{{g.sigla}}</span>
                      <span aria-hidden="true" style="width: 30px; height: 7px; border-radius: 99px; background: {{g.puxador}}"></span>
                    </div>
                  </div>
                </sc-for>
              </div>
            </section>
          </sc-for>
        </div>
        <p style="margin: 14px 0 0; font-size: 14px; color: #B8C9BD">{{legenda}}</p>
      </div>

      <section aria-labelledby="mesa-t" style="flex: 1 1 320px; display: flex; flex-direction: column; gap: 14px">
        <h2 id="mesa-t" style="margin: 0; font-size: 20px; font-weight: 800">{{mesa}}</h2>
        <sc-for list="{{processos}}" as="p">
          <article class="chega" style="background: #FFFFFF; color: #1C2A22; border-radius: 4px 14px 14px 14px; padding: 16px 18px; display: flex; flex-direction: column; gap: 5px; box-shadow: 0 18px 34px rgba(0,0,0,0.3)">
            <p style="margin: 0; display: flex; justify-content: space-between; gap: 10px; font-size: 14px"><strong style="color: {{p.cor}}">{{p.polo}}</strong><span style="color: #5E6963">{{p.onde}}</span></p>
            <p style="margin: 0; font-size: 17px; font-weight: 800; line-height: 1.3">{{p.nome}}</p>
            <p style="margin: 0; font-size: 15px; color: #3C4A42">{{p.valor}}</p>
          </article>
        </sc-for>
        <sc-if value="{{vazia}}">
          <p style="margin: 0; padding: 22px 20px; border: 2px dashed #2F6148; border-radius: 14px; font-size: 15px; line-height: 1.5; color: #B8C9BD">O que aparecer vem para cá na hora.</p>
        </sc-if>
        <sc-if value="{{fim}}">
          <a class="surge" href="#" onclick="{{abrir}}" style="display: flex; justify-content: center; align-items: center; min-height: 50px; border-radius: 12px; background: #E2EC6E; color: #092518; font-weight: 800; text-decoration: none">Abrir a ficha da pessoa</a>
        </sc-if>
        <sc-if value="{{correndo}}">
          <p style="margin: 0; font-size: 15px; line-height: 1.55; color: #B8C9BD">{{prazo}} Pode fechar a página: avisamos por e-mail.</p>
        </sc-if>
      </section>
    </div>
  </div>
</div>
</template>
@endverbatim
