@verbatim
<style>
@keyframes responde{0%{transform:perspective(600px) rotateX(-88deg);opacity:0}100%{transform:none;opacity:1}}
@keyframes pontos{0%{opacity:.25}50%{opacity:1}100%{opacity:.25}}
@keyframes espia{0%,60%,100%{opacity:.16}20%{opacity:.5}}
@keyframes surge{from{transform:translateY(12px);opacity:0}to{transform:none;opacity:1}}
.responde{transform-origin:top;animation:responde .5s cubic-bezier(.2,.8,.3,1.1) both}
.pontos{animation:pontos 1.3s ease-in-out infinite}
.espia{animation:espia 2.7s linear infinite}
.surge{animation:surge .5s ease-out both}
@media (max-width:640px){.encolhe{zoom:.84}}
</style>
<template id="ficha-molde">
<div style="display: flex; flex-direction: column; color: #FAFDFA">

  <div style="flex: 1; box-sizing: border-box; width: 100%; max-width: 1240px; margin: 0 auto; padding: 32px clamp(16px, 3vw, 40px) 44px; display: flex; flex-wrap: wrap; gap: 40px 72px; align-items: center; justify-content: center">
    <div style="flex: none; width: 260px; display: flex; flex-direction: column; align-items: center; gap: 12px">
      <sc-for list="{{dupla}}" as="d">
        <div style="display: flex; flex-direction: column; align-items: center; gap: 8px">
          <svg width="196" height="196" viewBox="0 0 196 196" role="img" aria-label="{{d.alt}}">
            <circle cx="98" cy="98" r="84" fill="#0F3324" stroke="#1E4433" stroke-width="14"/>
            <circle cx="98" cy="98" r="84" fill="none" stroke="{{d.cor}}" stroke-width="14" stroke-linecap="round" stroke-dasharray="{{d.arco}}" transform="rotate(-90 98 98)" style="transition: stroke-dasharray .8s ease-out"/>
            <text x="98" y="115" text-anchor="middle" font-family="Manrope" font-weight="800" font-size="48" fill="#FAFDFA">{{d.ini}}</text>
          </svg>
          <p style="margin: 0; text-align: center"><strong style="display: block; font-size: 18px">{{d.nome}}</strong><span style="font-size: 15px; color: #B8C9BD">{{d.papel}}</span></p>
        </div>
      </sc-for>
      <svg width="30" height="4" aria-hidden="true"></svg>
    </div>

    <section aria-labelledby="mont-t" style="flex: 1 1 min(100%, 560px); min-width: 0; display: flex; flex-direction: column; gap: 22px">
      <div>
        <h1 id="mont-t" style="margin: 0; font-size: clamp(28px, 4.4vw, 42px); font-weight: 800; line-height: 1.1; letter-spacing: -0.02em; text-wrap: balance">{{titulo}}</h1>
        <p style="margin: 10px 0 0; font-size: 17px; color: #B8C9BD">{{sub}}</p>
      </div>

      <div style="position: relative; margin-top: 26px; background: #FFFFFF; color: #1C2A22; border-radius: 0 18px 18px 18px; padding: 10px clamp(16px, 2.4vw, 28px); box-shadow: 0 30px 60px rgba(0,0,0,0.35)">
        <span style="position: absolute; top: -31px; left: 0; padding: 7px 18px; border-radius: 10px 10px 0 0; background: #FFFFFF; font-family: 'Courier Prime', monospace; font-weight: 700; font-size: 15px; color: #10422E">{{aba}}</span>
        <ul style="list-style: none; margin: 0; padding: 0">
          <sc-for list="{{linhas}}" as="l">
            <li style="display: flex; flex-wrap: wrap; align-items: center; gap: 4px 16px; min-height: 60px; padding: 6px 0; box-sizing: border-box; border-bottom: {{l.risco}}">
              <span style="flex: 1 1 240px; min-width: 0; font-size: 17px; font-weight: 700; color: {{l.tintaPergunta}}; transition: color .4s">{{l.pergunta}}</span>
              <sc-if value="{{l.respondida}}"><span class="responde" style="display: inline-flex; align-items: center; gap: 9px; padding: 8px 14px; border-radius: 10px; background: {{l.fundo}}; color: {{l.tinta}}; font-size: 16px; font-weight: 800"><span style="width: 11px; height: 11px; border-radius: 99px; background: {{l.ponto}}"></span>{{l.resposta}}</span></sc-if>
              <sc-if value="{{l.correndo}}"><span class="pontos" style="font-family: 'Courier Prime', monospace; font-size: 15px; color: #4F5A54; text-align: right">{{l.onde}}</span></sc-if>
            </li>
          </sc-for>
        </ul>
      </div>

      <div style="position: relative; min-height: 92px">
        <sc-if value="{{andando}}">
          <div>
            <div aria-hidden="true" style="display: flex; gap: 4px">
              <sc-for list="{{fita}}" as="f"><span style="flex: 1; height: 16px; border-radius: 3px; background: {{f.cor}}; transition: background .4s"></span></sc-for>
            </div>
            <p style="margin: 12px 0 0; font-size: 15px; line-height: 1.55; color: #B8C9BD"><strong style="color: #FAFDFA">{{responderam}}</strong> {{espera}} Pode fechar a página: avisamos por e-mail.</p>
          </div>
        </sc-if>
        <sc-if value="{{fim}}">
          <div class="surge" style="display: flex; flex-wrap: wrap; align-items: center; gap: 14px 20px; border-radius: 18px; background: {{final.fundo}}; color: {{final.tinta}}; padding: 20px 24px">
            <p style="margin: 0; flex: 1 1 300px; font-size: 21px; font-weight: 800; line-height: 1.3">{{final.frase}}</p>
            <a href="#" onclick="{{abrir}}" style="display: inline-flex; align-items: center; min-height: 48px; padding: 0 20px; border-radius: 12px; background: #092518; color: #FAFDFA; font-weight: 800; text-decoration: none">{{final.botao}}</a>
          </div>
        </sc-if>
      </div>
    </section>
  </div>
</div>
</template>
@endverbatim
