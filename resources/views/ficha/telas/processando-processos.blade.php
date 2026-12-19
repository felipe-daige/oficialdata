@verbatim
<style>
@keyframes folheia{0%,100%{transform:translateY(0)}50%{transform:translateY(-5px)}}
@keyframes chega{0%{transform:translate(-190px,40px) rotate(-9deg) scale(.5);opacity:0}70%{transform:translate(6px,-3px) rotate(1deg) scale(1.02);opacity:1}100%{transform:none;opacity:1}}
@keyframes surge{from{transform:translateY(10px);opacity:0}to{transform:none;opacity:1}}
.pasta{animation:folheia .5s ease-in-out infinite}
.chega{animation:chega .75s cubic-bezier(.2,.8,.3,1) both}
.surge{animation:surge .5s ease-out both}
/* No celular a tela é outra (18/12/2026): os armários de 880 px não cabem. Uma gaveta grande por vez, as casas pequenas e a bandeja no pé. */
.p-cel{display:none}
@media (max-width:820px){.p-largo{display:none!important}.p-cel{display:flex}}
@keyframes folheia-cel{0%,100%{transform:translateY(0)}50%{transform:translateY(-6px)}}
@keyframes puxa-a{from{transform:translateY(-7px)}to{transform:none}}
@keyframes puxa-b{from{transform:translateY(-7.1px)}to{transform:none}}
@keyframes bate-a{from{transform:scale(1.5)}to{transform:none}}
@keyframes bate-b{from{transform:scale(1.51)}to{transform:none}}
.folheia-cel{animation:folheia-cel .6s ease-in-out infinite}
.puxa-a{animation:puxa-a .32s cubic-bezier(.3,1.3,.5,1) both}.puxa-b{animation:puxa-b .32s cubic-bezier(.3,1.3,.5,1) both}
.bate-a{animation:bate-a .4s ease-out}.bate-b{animation:bate-b .4s ease-out}
</style>
<template id="ficha-molde">
<div style="display: flex; flex-direction: column; color: #FAFDFA">

  <div class="p-largo" style="flex: 1; box-sizing: border-box; width: 100%; max-width: 1400px; margin: 0 auto; padding: 34px clamp(16px, 3vw, 40px) 44px; display: flex; flex-direction: column; gap: 28px">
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

  <div class="p-cel" style="flex: 1; flex-direction: column; gap: 14px; box-sizing: border-box; width: 100%; max-width: 620px; margin: 0 auto; padding: 18px 16px 96px">
    <div>
      <div style="display: flex; align-items: flex-end; justify-content: space-between; gap: 12px">
        <h1 style="margin: 0; font-size: 22px; font-weight: 800; letter-spacing: -0.015em; line-height: 1.15">{{tituloCurto}}</h1>
        <p style="margin: 0; white-space: nowrap; font-size: 15px; color: #B8C9BD"><strong style="font-size: 27px; line-height: 1; color: #FAFDFA; font-variant-numeric: tabular-nums">{{feitos}}</strong> de {{quantos}}</p>
      </div>
      <div aria-hidden="true" style="height: 6px; margin-top: 10px; border-radius: 99px; background: #1A4231; overflow: hidden"><span style="display: block; width: {{andou}}; height: 100%; border-radius: 99px; background: #E2EC6E; transition: width .6s"></span></div>
    </div>

    <div style="position: relative; height: 130px">
      <span class="{{folheia}}" aria-hidden="true" style="position: absolute; left: 34px; right: 34px; top: 2px; height: 50px; border-radius: 8px 8px 0 0; background: #BFD3C6"></span>
      <span class="{{folheia}}" aria-hidden="true" style="position: absolute; left: 24px; right: 24px; top: 12px; height: 50px; border-radius: 8px 8px 0 0; background: #FFFFFF; animation-delay: .18s"></span>
      <div class="{{puxa}}" style="position: absolute; left: 0; right: 0; bottom: 0; height: 100px; box-sizing: border-box; padding: 14px 16px 0; border-radius: 12px; background: {{frente}}; box-shadow: 0 16px 28px rgba(0,0,0,.36); display: flex; flex-direction: column; align-items: center; gap: 12px; transition: background .4s">
        <div style="box-sizing: border-box; width: 100%; min-height: 46px; padding: 4px 14px; border-radius: 7px; background: #FAFDFA; color: #092518; display: flex; align-items: center; gap: 12px">
          <strong style="font-family: 'Courier Prime', monospace; font-size: 23px; padding-top: 3px">{{foco.sigla}}</strong>
          <span style="font-size: 14px; font-weight: 600; line-height: 1.25">{{foco.nome}}</span>
        </div>
        <span aria-hidden="true" style="width: 64px; height: 8px; border-radius: 99px; background: #E2EC6E"></span>
      </div>
    </div>

    <div aria-hidden="true" style="display: flex; flex-wrap: wrap; gap: 10px">
      <sc-for list="{{armarios}}" as="a">
        <section style="flex: {{a.cresce}} 1 {{a.base}}; box-sizing: border-box; min-width: 0; padding: 8px 10px 11px; border-radius: 12px; background: #0D2F21">
          <h2 style="margin: 0 0 7px; font-size: 14px; font-weight: 700; color: #D6E2DA; white-space: nowrap">{{a.curto}}</h2>
          <div style="display: grid; grid-template-columns: repeat({{a.colsCel}}, minmax(0, 1fr)); gap: 5px">
            <sc-for list="{{a.gavetas}}" as="g">
              <span style="position: relative; display: grid; place-items: center; height: 37px; border-radius: 6px; background: {{g.casaFundo}}; color: {{g.casaTinta}}; font-family: 'Courier Prime', monospace; font-size: 15px; font-weight: 700; line-height: 1; padding-top: 2px; box-sizing: border-box; transform: {{g.salta}}; z-index: {{g.z}}; transition: transform .3s cubic-bezier(.3,1.5,.5,1), background .35s, color .35s">{{g.casa}}</span>
            </sc-for>
          </div>
        </section>
      </sc-for>
    </div>

    <ul aria-label="Cores" style="list-style: none; margin: 0; padding: 0 2px; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 6px 10px; font-size: 14px; color: #B8C9BD">
      <li style="display: flex; align-items: center; gap: 6px"><span style="width: 11px; height: 11px; border-radius: 3px; background: #A7E3BF"></span>Nada</li>
      <li style="display: flex; align-items: center; gap: 6px"><span style="width: 11px; height: 11px; border-radius: 3px; background: #F87171"></span>Achou</li>
      <li style="display: flex; align-items: center; gap: 6px"><span style="width: 11px; height: 11px; border-radius: 3px; background: #F3D489"></span>Não respondeu</li>
      <li style="display: flex; align-items: center; gap: 6px"><span style="width: 11px; height: 11px; border-radius: 3px; background: #2A5E48"></span>Na fila</li>
    </ul>
    <sc-if value="{{correndo}}"><p style="margin: 0; font-size: 15px; line-height: 1.5; color: #B8C9BD">{{prazo}} Pode fechar a página: avisamos por e-mail.</p></sc-if>

    <sc-if value="{{aberta}}"><button type="button" aria-label="Fechar a lista" onclick="{{alternar}}" style="position: fixed; inset: 0; z-index: 4; border: 0; background: rgba(4,22,13,.62); cursor: pointer"></button></sc-if>
    <section aria-label="Processos encontrados" style="position: fixed; left: 0; right: 0; bottom: 0; z-index: 5; box-sizing: border-box; height: {{bandeja}}; max-height: 82dvh; padding: 0 16px; border-radius: 18px 18px 0 0; background: #FFFFFF; color: #1C2A22; box-shadow: 0 -14px 34px rgba(0,0,0,.35); display: flex; flex-direction: column; overflow: hidden; transition: height .45s cubic-bezier(.3,1.05,.4,1)">
      <button type="button" aria-expanded="{{expandida}}" onclick="{{alternar}}" style="flex: none; min-height: 72px; padding: 0; border: 0; background: transparent; color: inherit; font: inherit; text-align: left; display: flex; align-items: center; gap: 12px; cursor: pointer">
        <span class="{{bate}}" style="flex: none; display: grid; place-items: center; min-width: 42px; height: 42px; padding: 0 4px; box-sizing: border-box; border-radius: 12px; background: {{selo}}; color: {{seloTinta}}; font-size: 20px; font-weight: 800">{{total}}</span>
        <span aria-live="polite" style="flex: 1; min-width: 0; font-size: 17px; font-weight: 800; line-height: 1.25">{{mesaCurta}}</span>
        <span style="font-size: 15px; font-weight: 800; color: #10422E; text-decoration: underline; text-underline-offset: 4px">{{verbo}}</span>
      </button>
      <div style="flex: 1; min-height: 0; overflow: auto; border-top: 1px solid #DADFDB">
        <sc-for list="{{achados}}" as="p">
          <article style="padding: 14px 0; border-bottom: 1px solid #DADFDB; display: grid; grid-template-columns: 76px minmax(0, 1fr); gap: 4px 12px; align-items: start">
            <strong style="justify-self: start; padding: 5px 8px 2px; border-radius: 6px; background: #FDE8E8; color: #7F1D1D; font-family: 'Courier Prime', monospace; font-size: 16px">{{p.sigla}}</strong>
            <div><strong style="display: block; font-size: 16px; line-height: 1.3">{{p.nome}}</strong><span style="display: block; margin-top: 2px; font-size: 15px; color: #56625B">{{p.apoio}}</span></div>
          </article>
        </sc-for>
      </div>
      <sc-if value="{{fim}}"><div style="flex: none; padding: 12px 0 18px"><a href="#" onclick="{{abrir}}" style="display: flex; align-items: center; justify-content: center; min-height: 52px; border-radius: 12px; background: #10422E; color: #FFFFFF; font-size: 16px; font-weight: 800; text-decoration: none">Abrir a ficha da pessoa</a></div></sc-if>
    </section>
  </div>
</div>
</template>
@endverbatim
