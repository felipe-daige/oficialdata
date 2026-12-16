@verbatim
<style>
@keyframes vira{0%{transform:rotateY(0)}100%{transform:rotateY(-168deg);opacity:0}}
@keyframes voaA{0%{transform:none;opacity:0}15%{opacity:1}100%{transform:translate(330px,-30px) scale(.8);opacity:0}}
@keyframes voaB{0%{transform:none;opacity:0}15%{opacity:1}100%{transform:translate(330px,-30px) scale(.8);opacity:0}}
@keyframes trocaA{from{transform:translateY(14px);opacity:0}to{transform:none;opacity:1}}
@keyframes trocaB{from{transform:translateY(14px);opacity:0}to{transform:none;opacity:1}}
@keyframes cursor{50%{opacity:0}}
.vira{transform-origin:left center;animation:vira .85s ease-in both}
.voa-0{animation:voaA 1s ease-in both}.voa-1{animation:voaB 1s ease-in both}
.troca-0{animation:trocaA .45s ease-out both}.troca-1{animation:trocaB .45s ease-out both}
.surge{animation:trocaA .5s ease-out both}
.cursor{animation:cursor .9s steps(1) infinite}
@media (max-width:640px){.encolhe{zoom:.56}}
</style>
<template id="ficha-molde">
<div style="display: flex; flex-direction: column; color: #FAFDFA">

  <div style="flex: 1; display: flex; flex-wrap: wrap; gap: 32px 72px; align-items: center; justify-content: center; padding: 32px clamp(16px, 3vw, 40px) 44px">

    <div style="flex: none; display: flex; flex-direction: column; align-items: center; gap: 26px">
      <div class="encolhe" aria-hidden="true" style="position: relative; width: 540px; height: 624px; perspective: 1800px">
        <div style="position: absolute; inset: 14px -10px -12px 12px; background: #B9C7BE; border-radius: 6px; transform: rotateY(9deg) rotateX(2deg)"></div>
        <div style="position: absolute; inset: 7px -5px -6px 6px; background: #D9E2DC; border-radius: 6px; transform: rotateY(9deg) rotateX(2deg)"></div>
        <div style="position: absolute; inset: 0; background: #FFFFFF; border-radius: 6px; transform: rotateY(9deg) rotateX(2deg); box-shadow: 0 40px 80px rgba(0,0,0,0.5); color: #1C2A22">
          <div style="position: absolute; left: 0; right: 0; top: {{feixe}}; height: 44px; background: rgba(226,236,110,0.38); border-bottom: 3px solid #A9B52B; box-shadow: 0 10px 34px rgba(226,236,110,0.75); opacity: {{brilho}}; transition: top .38s linear, opacity .5s"></div>
          <div style="position: absolute; left: 38px; right: 30px; top: 60px">
            <sc-for list="{{barras}}" as="b">
              <span style="display: block; width: {{b.w}}; height: 12px; margin: 0 0 38px; border-radius: 99px; background: {{b.cor}}; transition: background .4s"></span>
            </sc-for>
            <sc-for list="{{linhas}}" as="l">
              <p style="margin: 0; height: 50px; line-height: 44px; font-family: 'Courier Prime', monospace; font-size: 15.5px; white-space: pre; overflow: hidden; color: {{l.cor}}; transition: color .4s">{{l.antes}}<span style="padding: 4px 3px; border-radius: 4px; font-weight: 700; background: {{l.fundo}}; transition: background .4s">{{l.chave}}</span>{{l.depois}}</p>
            </sc-for>
          </div>
        </div>
        <sc-if value="{{virando}}">
          <div class="vira" style="position: absolute; inset: 0; background: #F4F7F5; border-radius: 6px; box-shadow: 0 20px 50px rgba(0,0,0,0.35)"></div>
        </sc-if>
        <sc-if value="{{capturou}}">
          <span class="{{classeVoo}}" style="position: absolute; left: 290px; top: {{topoVoo}}; padding: 8px 16px; border-radius: 99px; background: #E2EC6E; color: #071D13; font-weight: 800; font-size: 16px; white-space: nowrap; box-shadow: 0 0 34px rgba(226,236,110,0.7)">{{captura}}</span>
        </sc-if>
      </div>
      <div style="display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: 12px; font-size: 15px; color: #D6E2DA; position: relative">
        <sc-for list="{{folhas}}" as="f">
          <span style="width: 54px; height: 8px; border-radius: 99px; background: #1E4433; overflow: hidden"><span style="display: block; height: 8px; width: {{f.w}}; background: #E2EC6E; transition: width .4s linear"></span></span>
        </sc-for>
        <span style="margin-left: 6px">{{onde}}</span>
      </div>
    </div>

    <section aria-labelledby="ler-t" style="flex: 1 1 min(100%, 480px); min-width: 0; max-width: 600px; display: flex; flex-direction: column; gap: 18px">
      <div>
        <h1 id="ler-t" style="margin: 0; font-size: clamp(28px, 4.2vw, 40px); font-weight: 800; line-height: 1.1; letter-spacing: -0.02em">{{titulo}}</h1>
        <p aria-live="polite" style="margin: 12px 0 0; min-height: 52px; font-family: 'Courier Prime', monospace; font-size: 18px; line-height: 26px; color: #E2EC6E">{{fala}}<span class="cursor" aria-hidden="true">▌</span></p>
      </div>

      <div style="border-radius: 18px; background: #0F3324; padding: 22px 24px">
        <p style="margin: 0; font-size: 14px; color: #B8C9BD">De quem é o imóvel, até este ponto da leitura</p>
        <p class="{{classeDono}}" style="margin: 4px 0 18px; font-size: 32px; font-weight: 800; letter-spacing: -0.01em; color: {{corDono}}">{{dono}}</p>
        <div style="display: flex; gap: 6px">
          <sc-for list="{{donos}}" as="d">
            <div style="flex: {{d.peso}} 1 0; min-width: 0; display: flex; flex-direction: column; gap: 6px">
              <span style="height: 12px; border-radius: 4px; background: {{d.cor}}; transition: background .5s"></span>
              <span style="font-size: 14px; font-weight: 700; color: {{d.tinta}}; white-space: nowrap; overflow: hidden; text-overflow: ellipsis">{{d.nome}}</span>
              <span style="font-size: 14px; color: #B8C9BD">{{d.ano}}</span>
            </div>
          </sc-for>
        </div>
      </div>

      <div style="display: flex; flex-wrap: wrap; gap: 14px">
        <div style="flex: 1 1 250px; border-radius: 18px; background: #0F3324; padding: 18px 20px; min-height: 92px">
          <p style="margin: 0; font-size: 14px; color: #B8C9BD">Dívida no imóvel</p>
          <p class="{{classeDivida}}" style="margin: 6px 0 0; font-size: 18px; font-weight: 800; line-height: 1.3; color: {{corDivida}}">{{divida}}</p>
        </div>
        <div style="flex: 1 1 250px; border-radius: 18px; background: #0F3324; padding: 18px 20px; min-height: 92px">
          <p style="margin: 0; font-size: 14px; color: #B8C9BD">Pessoas encontradas</p>
          <div style="display: flex; gap: 8px; margin-top: 8px; min-height: 42px">
            <sc-for list="{{pessoas}}" as="p">
              <span class="surge" title="{{p.nome}}" style="width: 42px; height: 42px; border-radius: 99px; background: #E2EC6E; color: #071D13; display: grid; place-items: center; font-weight: 800; font-size: 14px">{{p.ini}}</span>
            </sc-for>
          </div>
        </div>
      </div>

      <div style="min-height: 120px">
        <sc-if value="{{alerta}}">
          <div class="surge" style="display: flex; flex-wrap: wrap; align-items: center; gap: 16px; border-radius: 18px; background: {{fim.fundo}}; color: {{fim.tinta}}; padding: 20px 22px">
            <div style="flex: 1 1 280px"><p style="margin: 0; font-size: 20px; font-weight: 800">{{fim.titulo}}</p><p style="margin: 4px 0 0; font-size: 15px; line-height: 1.45">{{fim.texto}}</p></div>
            <a href="#" onclick="{{abrir}}" style="display: inline-flex; align-items: center; min-height: 46px; padding: 0 18px; border-radius: 10px; background: #092518; color: #FAFDFA; font-weight: 700; text-decoration: none">Ver a explicação</a>
          </div>
        </sc-if>
        <sc-if value="{{semAlerta}}">
          <p style="margin: 0; font-size: 15px; line-height: 1.55; color: #B8C9BD">Costuma levar 1 ou 2 minutos. Pode fechar a página: o resultado fica neste mesmo endereço e avisamos por e-mail.</p>
        </sc-if>
      </div>
    </section>
  </div>
</div>
</template>
@endverbatim
