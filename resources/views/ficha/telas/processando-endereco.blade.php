@verbatim
<style>
@keyframes surge{from{transform:translateY(10px);opacity:0}to{transform:none;opacity:1}}
@keyframes cai-a{from{transform:translateY(-16px)}60%{transform:translateY(2px)}to{transform:none}}
@keyframes cai-b{from{transform:translateY(-4px)}50%{transform:translateY(-15px)}to{transform:translateY(-16px)}}
@keyframes placa{0%{transform:translateY(26px) scale(.86);opacity:0}65%{transform:translateY(-5px) scale(1.02);opacity:1}100%{transform:none;opacity:1}}
.surge{animation:surge .5s ease-out both}
.cai-a{animation:cai-a .42s ease-in both}.cai-b{animation:cai-b .6s ease-out both}
.placa{animation:placa .55s cubic-bezier(.3,.9,.4,1) both}
</style>
<template id="ficha-molde">
<div style="display: flex; flex-direction: column; color: #FAFDFA">
  <div style="flex: 1; display: flex; flex-wrap: wrap">
    <div aria-hidden="true" style="position: relative; flex: 999 1 520px; min-width: min(100%, 288px); min-height: clamp(380px, 50vw, 640px); overflow: hidden; background: #0D2F21">
      <div style="position: absolute; left: 50%; top: 50%; width: 0; height: 0; transform-origin: 0 0; transform: rotate(-13deg) scale({{zoom}}) translate({{cx}}, {{cy}}); transition: transform {{tempo}} cubic-bezier(.5,0,.2,1)">
        <img src="/images/ficha/cidade.svg?v=1" width="3000" height="2400" alt="" style="position: absolute; left: -500px; top: -400px; display: block; max-width: none">
        <span style="position: absolute; left: 1216px; top: 810px; width: 128px; height: 88px; box-sizing: border-box; border: 2.5px solid #E2EC6E; border-radius: 7px; opacity: {{acesa}}; transition: opacity .5s .7s"></span>
        <span style="position: absolute; left: 1251px; top: 817px; width: 28px; height: 36px; border-radius: 3px; background: #E2EC6E; opacity: {{acesa}}; transition: opacity .5s .7s"></span>
        <sc-for list="{{paradas}}" as="p">
          <span style="position: absolute; left: {{p.x}}; top: {{p.y}}; width: 26px; height: 26px; margin: -13px 0 0 -13px; box-sizing: border-box; border-radius: 99px; border: 3px solid #8FB7A2; opacity: {{p.ver}}; transition: opacity .5s"></span>
        </sc-for>
      </div>
      <div style="position: absolute; left: 50%; top: 50%; width: 0; height: 0">
        <sc-if value="{{vagando}}">
          <svg class="{{anda}}" width="58" height="74" viewBox="0 0 58 74" style="position: absolute; left: -29px; top: -74px"><ellipse cx="29" cy="70" rx="11" ry="3.5" fill="#04160D" opacity=".5"/><path d="M29 2C14 2 4 13 4 27c0 18 25 43 25 43s25-25 25-43C54 13 44 2 29 2z" fill="#E2EC6E"/><circle cx="29" cy="27" r="10" fill="#092518"/></svg>
        </sc-if>
        <sc-if value="{{placa}}">
          <div class="placa" style="position: absolute; left: -150px; width: 300px; bottom: 34px; display: flex; flex-direction: column; align-items: center">
            <div style="box-sizing: border-box; width: 100%; padding: 14px 18px 15px; border-radius: 10px; background: #1B3F94; box-shadow: inset 0 0 0 3px #1B3F94, inset 0 0 0 5px #FFFFFF, 0 18px 36px rgba(0,0,0,.42); color: #FFFFFF; text-align: center; overflow-wrap: anywhere">
              <strong style="display: block; font-size: {{corpoPlaca}}; font-weight: 800; line-height: 1.2">{{placa.titulo}}</strong>
              <sc-if value="{{placa.apoio}}"><span style="display: block; margin-top: 3px; font-size: 16px; font-weight: 600; line-height: 1.3">{{placa.apoio}}</span></sc-if>
            </div>
            <span style="width: 8px; height: 40px; background: #D6E2DA; border-radius: 0 0 4px 4px"></span>
          </div>
        </sc-if>
      </div>
    </div>

    <section aria-labelledby="end-t" style="flex: 1 1 390px; min-width: min(100%, 288px); box-sizing: border-box; display: flex; flex-direction: column; justify-content: center; gap: 22px; padding: 28px clamp(16px, 3.4vw, 48px) 36px">
      <h1 id="end-t" aria-live="polite" style="margin: 0; min-height: 2.2em; font-size: clamp(27px, 3.2vw, 40px); font-weight: 800; line-height: 1.1; letter-spacing: -0.02em; text-wrap: balance">{{titulo}}</h1>
      <dl style="margin: 0; display: grid; gap: 14px">
        <sc-for list="{{dados}}" as="d">
          <div><dt style="font-size: 14px; color: #B8C9BD">{{d.rotulo}}</dt><dd style="margin: 2px 0 0; font-size: 18px; font-weight: 700; line-height: 1.35; overflow-wrap: anywhere">{{d.valor}}</dd></div>
        </sc-for>
      </dl>
      <div style="min-height: 74px">
        <sc-if value="{{pronta}}"><a class="surge" href="#" onclick="{{abrir}}" style="display: inline-flex; align-items: center; min-height: 50px; padding: 0 24px; border-radius: 12px; background: #E2EC6E; color: #092518; font-weight: 800; text-decoration: none">Ver o resultado</a></sc-if>
        <sc-if value="{{andando}}"><p style="margin: 0; font-size: 15px; line-height: 1.55; color: #B8C9BD">{{prazo}} Pode fechar a página: avisamos por e-mail.</p></sc-if>
      </div>
    </section>
  </div>
</div>
</template>
@endverbatim
