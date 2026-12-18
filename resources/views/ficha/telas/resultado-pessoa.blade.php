{{--
    Resultado dos processos de uma pessoa (17/12/2026, aprovado pelo Felipe sobre o artifact da tela clara): quem é, o título
    que responde (quantos tribunais responderam e o que acharam), etiquetas, os tribunais que não responderam com o valor
    devolvido, os processos em "Cobranças" e "Outros", "Onde procuramos" por justiça e, ao lado, "E agora?" e "Complete a
    ficha". Os textos saem de js/ficha-telas/resultado-pessoa.js; as cores, das variáveis --t-* (claro e escuro).
--}}
@verbatim
<style>
    .pp-repetir { display:inline-flex; align-items:center; margin:12px 8px 0 0; min-height:44px; padding:10px 14px; font:inherit; font-weight:700; background:var(--t-acao); color:var(--t-acao-t); border:1px solid transparent; border-radius:12px; cursor:pointer; }
    .pp-repetir:hover { text-decoration:underline; }
    .pp-repetir:focus-visible { outline:2px solid var(--t-tinta); outline-offset:3px; }
    .pp-repetir[aria-disabled=true] { cursor:wait; opacity:.8; }
    .pp-cancelar { color:var(--t-tinta); background:transparent; border-color:currentColor; }
@keyframes surge{from{transform:translateY(12px);opacity:0}to{transform:none;opacity:1}}
.surge{animation:surge .45s ease-out both}.surge-2{animation:surge .45s .08s ease-out both}.surge-3{animation:surge .45s .16s ease-out both}
.pp-i{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;flex:none}
.pp-grupo{display:flex;flex-wrap:wrap;gap:5px}
.pp-grupo h3{width:100%;display:flex;align-items:center;gap:7px;margin:14px 0 3px;font-size:14px;color:var(--t-suave)}
.pp-papel{display:flex;justify-content:center;align-items:center;flex:1 0 auto;min-height:44px;padding:6px 9px;border:1px solid var(--t-pauta-f);border-radius:11px;background:var(--t-folha);color:var(--t-titulo);font:inherit;font-size:14px;font-weight:700;cursor:pointer}
.pp-papel:hover{border-color:currentColor}
.pp-papel[aria-pressed="true"]{background:var(--t-acao);color:var(--t-acao-t);border-color:transparent}
.pp-papel:focus-visible{outline:2px solid var(--t-tinta);outline-offset:2px}
.pp-oferta:hover strong,.pp-ver:hover{text-decoration:underline}
@media (max-width:640px){.pp-h1{font-size:30px!important}.pp-cx{padding-left:18px!important;padding-right:18px!important}}
</style>
<template id="ficha-molde">
<div style="color: var(--t-tinta)">
 <div style="width: 100%; max-width: 1240px; margin: 0 auto; box-sizing: border-box; padding: 36px clamp(16px, 3vw, 40px) 40px">

  <section aria-labelledby="pp-t" class="surge" style="display: flex; flex-direction: column; gap: 14px">
    <sc-fichas>
      <div style="display: flex; align-items: center; gap: 12px; min-width: 0">
        <span aria-hidden="true" style="flex: none; width: 44px; height: 44px; border-radius: 12px; background: var(--t-acao); color: var(--t-acao-t); display: grid; place-items: center; font-weight: 800; font-size: 15px">{{pessoa.iniciais}}</span>
        <div style="min-width: 0"><p style="margin: 0; font-size: 17px; font-weight: 800; overflow-wrap: anywhere">{{pessoa.nome}}</p><p style="margin: 2px 0 0; font-family: 'Courier Prime', monospace; font-size: 14px; color: var(--t-suave)">{{pessoa.linha}}</p></div>
      </div>
    </sc-fichas>
    <h1 id="pp-t" class="pp-h1" style="margin: 6px 0 0; font-size: 42px; font-weight: 800; line-height: 1.1; letter-spacing: -0.02em; color: var(--t-titulo); text-wrap: balance">{{titulo}}</h1>
    <sc-if value="{{apoio}}"><p style="margin: 0; max-width: 62ch; font-size: 18px; line-height: 1.5; color: var(--t-texto)">{{apoio}}</p></sc-if>
    <ul style="list-style: none; margin: 6px 0 0; padding: 0; display: flex; flex-wrap: wrap; gap: 10px">
      <sc-for list="{{etiquetas}}" as="e"><li style="display: flex; align-items: center; gap: 8px; min-height: 40px; box-sizing: border-box; padding: 0 14px; border-radius: 99px; background: {{e.fundo}}; border: 1px solid {{e.borda}}; color: {{e.tinta}}; font-size: 15px; font-weight: 700">
        <sc-if value="{{e.i.balanca}}"><svg class="pp-i" viewBox="0 0 24 24" aria-hidden="true" style="color: var(--t-titulo)"><path d="M12 3v18M7 21h10M3 7l9-2 9 2M5 7l-3 7h6l-3-7zm14 0-3 7h6l-3-7z"/></svg></sc-if>
        <sc-if value="{{e.i.triangulo}}"><svg class="pp-i" viewBox="0 0 24 24" aria-hidden="true"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg></sc-if>
        <sc-if value="{{e.i.certo}}"><svg class="pp-i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg></sc-if>
        <sc-if value="{{e.i.alerta}}"><svg class="pp-i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg></sc-if>
        <sc-if value="{{e.i.dinheiro}}"><svg class="pp-i" viewBox="0 0 24 24" aria-hidden="true" style="color: var(--t-titulo)"><circle cx="12" cy="12" r="10"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 18V6"/></svg></sc-if>
        {{e.t}}</li></sc-for>
    </ul>
  </section>

  <div style="margin-top: 32px; display: flex; flex-wrap: wrap; gap: 28px; align-items: flex-start">
    <div style="flex: 999 1 min(100%, 600px); min-width: 0; display: flex; flex-direction: column; gap: 14px">

      <sc-if value="{{aviso}}">
        <section aria-labelledby="pp-aviso" class="surge-2 pp-cx" style="margin-bottom: 6px; background: var(--t-amarelo-f); border: 1px solid var(--t-amarelo-b); border-radius: 18px; padding: 22px 24px; display: flex; flex-wrap: wrap; gap: 16px 18px; align-items: flex-start">
          <span aria-hidden="true" style="flex: none; width: 46px; height: 46px; border-radius: 12px; background: var(--t-amarelo-b); color: var(--t-amarelo); display: grid; place-items: center"><svg class="pp-i" viewBox="0 0 24 24" style="width: 24px; height: 24px"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg></span>
          <div style="flex: 1 1 240px; min-width: 0">
            <h2 id="pp-aviso" style="margin: 0; font-size: 20px; font-weight: 800; color: var(--t-amarelo)">{{aviso.titulo}}</h2>
            <sc-for list="{{aviso.frases}}" as="f"><p style="margin: 6px 0 0; font-size: 16px; line-height: 1.55; color: var(--t-tinta)">{{f}}</p></sc-for>
            <sc-if value="{{aviso.devolvido}}"><p style="margin: 10px 0 0; display: flex; align-items: center; gap: 8px; font-size: 15px; font-weight: 700; color: var(--t-tinta)"><svg class="pp-i" viewBox="0 0 24 24" aria-hidden="true" style="color: var(--t-amarelo)"><circle cx="12" cy="12" r="10"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 18V6"/></svg>{{aviso.devolvido}}</p></sc-if>
            <sc-if value="{{novoPedido}}"><a href="{{novoPedido}}" class="pp-repetir">Abrir novo pedido</a></sc-if>
            <sc-if value="{{repetir}}">
              <div aria-live="polite">
                <sc-if value="{{custo}}"><p style="margin: 12px 0 0">{{custo}}</p></sc-if>
                <sc-if value="{{erro}}"><p role="alert">{{erro}}</p></sc-if>
              </div>
              <form onsubmit="{{consultar}}">
                <sc-if value="{{custo}}">
                  <label style="display:flex; gap:8px; align-items:baseline; margin-top:12px">
                    <input type="checkbox" name="aceite_termos" required>
                    <span>Li e aceito os <a href="{{termos}}" target="_blank" rel="noopener">termos de uso</a> e a <a href="{{privacidade}}" target="_blank" rel="noopener">política de privacidade</a>.</span>
                  </label>
                </sc-if>
                <button type="submit" class="pp-repetir" aria-disabled="{{ocupado}}" disabled="{{bloquear}}">{{acao}}</button>
                <sc-if value="{{cancelar}}"><button type="button" class="pp-repetir pp-cancelar" onclick="{{desistir}}">Cancelar</button></sc-if>
              </form>
            </sc-if>
          </div>
        </section>
      </sc-if>

      <sc-for list="{{grupos}}" as="g">
        <h2 style="margin: 8px 0 0; font-size: 20px; font-weight: 800; display: flex; align-items: center; gap: 10px">{{g.nome}}<span style="padding: 3px 10px; border-radius: 99px; background: {{g.fundo}}; color: {{g.tinta}}; font-size: 14px; font-weight: 800">{{g.n}}</span></h2>
        <sc-for list="{{g.itens}}" as="p">
          <article class="surge pp-cx" style="background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 18px; padding: 20px 24px; display: flex; flex-direction: column; gap: 14px">
            <div style="display: flex; gap: 14px; align-items: flex-start">
              <span aria-hidden="true" style="flex: none; width: 44px; height: 44px; border-radius: 12px; background: {{p.iconeFundo}}; color: {{p.iconeTinta}}; display: grid; place-items: center"><svg class="pp-i" viewBox="0 0 24 24" style="width: 22px; height: 22px"><path d="M12 3v18M7 21h10M3 7l9-2 9 2M5 7l-3 7h6l-3-7zm14 0-3 7h6l-3-7z"/></svg></span>
              <div style="flex: 1; min-width: 0">
                <div style="display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px 16px; align-items: baseline"><h3 style="margin: 0; font-size: 19px; font-weight: 800; line-height: 1.3">{{p.titulo}}</h3><strong style="font-size: {{p.valorTam}}; font-weight: {{p.valorPeso}}; color: {{p.valorCor}}; font-variant-numeric: tabular-nums">{{p.valor}}</strong></div>
                <sc-if value="{{p.classe}}"><p style="margin: 3px 0 0; font-size: 14px; color: var(--t-suave)">{{p.classe}}</p></sc-if>
              </div>
            </div>
            <ul style="list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 8px">
              <li style="display: flex; align-items: center; padding: 6px 12px; border-radius: 99px; background: {{p.ladoFundo}}; color: {{p.ladoTinta}}; font-size: 14px; font-weight: 800">{{p.lado}}</li>
              <sc-if value="{{p.onde}}"><li style="display: flex; align-items: center; gap: 6px; min-width: 0; padding: 6px 12px; border-radius: 99px; background: var(--t-cinza); color: var(--t-texto); font-size: 14px; font-weight: 600; overflow-wrap: anywhere"><svg class="pp-i" viewBox="0 0 24 24" aria-hidden="true" style="width: 16px; height: 16px"><path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18z"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"/><path d="M10 6h4"/><path d="M10 10h4"/><path d="M10 14h4"/><path d="M10 18h4"/></svg>{{p.onde}}</li></sc-if>
              <sc-if value="{{p.aberto}}"><li style="display: flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 99px; background: var(--t-cinza); color: var(--t-texto); font-size: 14px; font-weight: 600"><svg class="pp-i" viewBox="0 0 24 24" aria-hidden="true" style="width: 16px; height: 16px"><circle cx="12" cy="12" r="10"/><path d="M12 6v6h4"/></svg>{{p.aberto}}</li></sc-if>
            </ul>
            <sc-if value="{{p.numero}}"><p style="margin: 0; padding-top: 12px; border-top: 1px solid var(--t-pauta); font-family: 'Courier Prime', monospace; font-size: 14px; color: var(--t-suave); overflow-wrap: anywhere"><span class="a-sr">Número do processo: </span>{{p.numero}}</p></sc-if>
          </article>
        </sc-for>
      </sc-for>
      <sc-if value="{{mais}}"><button type="button" onclick="{{verMais}}" style="align-self: flex-start; min-height: 48px; padding: 0 20px; border-radius: 12px; border: 1px solid var(--t-pauta-f); background: var(--t-folha); color: var(--t-titulo); font-size: 16px; font-weight: 800; cursor: pointer">{{mais}}</button></sc-if>

      <section aria-labelledby="pp-onde" class="surge-3" style="margin-top: {{ondeMargem}}; background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 18px; overflow: hidden">
        <div class="pp-cx" style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 6px 16px; padding: 14px 24px 12px; border-bottom: 3px solid var(--t-titulo)">
          <h2 id="pp-onde" style="margin: 0; padding: 4px 0; font-size: 20px; font-weight: 800; color: var(--t-titulo)">Onde procuramos</h2>
          <sc-if value="{{busca}}"><span style="font-family: 'Courier Prime', monospace; font-size: 14px; color: var(--t-suave)">{{busca}}</span></sc-if>
          <sc-if value="{{verTribunais}}"><button type="button" class="pp-ver" aria-expanded="{{tribunaisAbertos}}" onclick="{{alternarTribunais}}" style="display: flex; align-items: center; gap: 6px; min-height: 44px; padding: 0; border: 0; background: none; color: var(--t-titulo); font-size: 15px; font-weight: 800; cursor: pointer">{{rotuloTribunais}}<svg class="pp-i" viewBox="0 0 24 24" aria-hidden="true" style="width: 18px; height: 18px; transform: {{giroTribunais}}; transition: transform .25s"><path d="m6 9 6 6 6-6"/></svg></button></sc-if>
        </div>
        <sc-for list="{{justicas}}" as="j">
          <div class="pp-cx" style="padding: 16px 24px 18px; border-bottom: 1px solid var(--t-pauta)">
            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px">
              <span aria-hidden="true" style="flex: none; width: 36px; height: 36px; border-radius: 10px; background: var(--t-faixa); color: var(--t-titulo); display: grid; place-items: center"><svg class="pp-i" viewBox="0 0 24 24" style="width: 19px; height: 19px"><path d="M12 3v18M7 21h10M3 7l9-2 9 2M5 7l-3 7h6l-3-7zm14 0-3 7h6l-3-7z"/></svg></span>
              <h3 style="margin: 0; font-size: 17px; font-weight: 800">{{j.nome}}</h3>
              <span style="font-size: 15px; color: var(--t-suave)">{{j.total}}</span>
              <span style="margin-left: auto; display: flex; flex-wrap: wrap; gap: 6px">
                <sc-for list="{{j.pilulas}}" as="x"><span style="padding: 5px 12px; border-radius: 99px; background: {{x.fundo}}; color: {{x.tinta}}; font-size: 14px; font-weight: 800; white-space: nowrap">{{x.t}}</span></sc-for>
              </span>
            </div>
            <sc-if value="{{chips}}">
              <ul style="list-style: none; margin: 14px 0 0; padding: 0; display: flex; flex-wrap: wrap; gap: 8px">
                <sc-for list="{{j.chips}}" as="c"><li title="{{c.dica}}" style="min-width: 46px; height: 38px; box-sizing: border-box; padding: 0 8px; border-radius: 9px; display: flex; align-items: center; gap: 6px; justify-content: center; font-family: 'Courier Prime', monospace; font-size: 15px; font-weight: 700; white-space: nowrap; background: {{c.fundo}}; color: {{c.tinta}}; border: {{c.borda}}"><sc-if value="{{c.logo}}"><span class="t-orgao" aria-hidden="true" title="{{c.logo.nome}}"><sc-if value="{{c.logo.src}}"><img src="{{c.logo.src}}" alt=""></sc-if>{{c.logo.iniciais}}</span></sc-if>{{c.s}}<span class="a-sr">{{c.leitor}}</span></li></sc-for>
              </ul>
            </sc-if>
          </div>
        </sc-for>
        <div class="pp-cx" style="padding: 16px 24px 20px; display: flex; flex-wrap: wrap; gap: 10px 22px; align-items: center; font-size: 14px; color: var(--t-texto)">
          <sc-if value="{{chips}}"><sc-for list="{{legenda}}" as="l"><span style="display: flex; align-items: center; gap: 8px"><span aria-hidden="true" style="width: 18px; height: 18px; box-sizing: border-box; border-radius: 5px; background: {{l.fundo}}; border: {{l.borda}}"></span>{{l.t}}</span></sc-for></sc-if>
          <span style="flex: 1 1 300px; display: flex; gap: 8px; align-items: flex-start; color: var(--t-suave); line-height: 1.5"><svg class="pp-i" viewBox="0 0 24 24" aria-hidden="true" style="width: 18px; height: 18px; margin-top: 1px"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>Não é certidão: processo em segredo de justiça ou cadastrado só pelo nome não aparece na busca.</span>
        </div>
      </section>
    </div>

    <aside style="flex: 1 1 min(100%, 340px); min-width: 0; display: flex; flex-direction: column; gap: 20px">
      <section aria-labelledby="pp-agora" class="surge-2" style="background: var(--t-folha); border: 1px solid var(--t-pauta); border-radius: 18px; padding: 22px">
        <h2 id="pp-agora" style="margin:0;font-size:20px;font-weight:800">Qual é o papel {{alvo}}?</h2>
        <div class="pp-grupo" role="group" aria-labelledby="pp-venda">
          <h3 id="pp-venda"><svg class="pp-i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10 12 3l9 7v11H3zM9 21v-8h6v8"/></svg>Compra e venda</h3>
          <sc-for list="{{venda}}" as="p"><button type="button" class="pp-papel" aria-pressed="{{p.atual}}" onclick="{{p.escolher}}">{{p.nome}}</button></sc-for>
        </div>
        <div class="pp-grupo" role="group" aria-labelledby="pp-aluguel">
          <h3 id="pp-aluguel"><svg class="pp-i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="16" cy="8" r="6"/><path d="m11 11-9 9v2h5v-3h3v-3l3-3M17 7h.1"/></svg>Aluguel</h3>
          <sc-for list="{{aluguel}}" as="p"><button type="button" class="pp-papel" aria-pressed="{{p.atual}}" onclick="{{p.escolher}}">{{p.nome}}</button></sc-for>
        </div>
        <p aria-live="polite" style="margin: 16px 0; font-size: 16px; font-weight: 500; line-height: 1.4">{{leitura}}</p>
        <p style="margin: 0 0 6px; font-size: 15px; color: var(--t-suave)">{{pecaA}}</p>
        <ul style="list-style: none; margin: 0; padding: 0">
          <sc-for list="{{pedir}}" as="i"><li style="display: flex; gap: 12px; align-items: center; padding: 10px 0; border-top: 1px solid var(--t-pauta); font-size: 15px; line-height: 1.4"><span aria-hidden="true" style="flex: none; width: 32px; height: 32px; border-radius: 9px; background: var(--t-faixa); color: var(--t-titulo); display: grid; place-items: center"><svg class="pp-i" viewBox="0 0 24 24" style="width: 18px; height: 18px"><path d="M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2.4 2.4 0 0 1 1.704.706l3.588 3.588A2.4 2.4 0 0 1 20 8v12a2 2 0 0 1-2 2z"/><path d="M14 2v5a1 1 0 0 0 1 1h5"/><path d="M16 13H8"/><path d="M16 17H8"/></svg></span><span>{{i}}</span></li></sc-for>
        </ul>
        <button type="button" onclick="{{copiar}}" style="margin-top: 12px; width: 100%; min-height: 48px; border: 0; border-radius: 12px; background: var(--t-acao); color: var(--t-acao-t); font-size: 16px; font-weight: 800; cursor: pointer">{{rotuloCopiar}}</button>
      </section>

      <section aria-labelledby="pp-completa" class="surge-3" style="background: var(--t-faixa); border-radius: 18px; padding: 22px">
        <h2 id="pp-completa" style="margin: 0 0 4px; font-size: 20px; font-weight: 800">Complete a ficha</h2>
        <p style="margin: 0 0 8px; font-size: 15px; color: var(--t-texto)">Não fazem parte deste pedido.</p>
        <sc-for list="{{ofertas}}" as="x"><a class="pp-oferta" href="{{x.url}}" style="display: flex; align-items: center; gap: 12px; min-height: 60px; padding: 8px 0; box-sizing: border-box; border-top: 1px solid var(--t-pauta-f); color: var(--t-tinta); text-decoration: none">
          <span aria-hidden="true" style="flex: none; width: 36px; height: 36px; border-radius: 10px; background: var(--t-folha); color: var(--t-titulo); display: grid; place-items: center">
            <sc-if value="{{x.i.recibo}}"><svg class="pp-i" viewBox="0 0 24 24"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 17.5v-11"/></svg></sc-if>
            <sc-if value="{{x.i.certificado}}"><svg class="pp-i" viewBox="0 0 24 24"><path d="M13 21H5V3h10l4 4v4M14 3v5h5M8 11h5M8 15h3"/><circle cx="17" cy="15" r="3"/><path d="m15 17-1 5 3-2 3 2-1-5"/></svg></sc-if>
            <sc-if value="{{x.i.dinheiro}}"><svg class="pp-i" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 18V6"/></svg></sc-if>
            <sc-if value="{{x.i.casa}}"><svg class="pp-i" viewBox="0 0 24 24"><path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .709-1.528l7-6a2 2 0 0 1 2.582 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg></sc-if>
          </span>
          <span style="flex: 1; min-width: 0"><strong style="display: block; font-size: 15px">{{x.nome}}</strong><span style="display: block; font-size: 13px; line-height: 1.4; color: var(--t-suave)">{{x.dica}}</span></span>
          <span style="flex: none; display: flex; align-items: center; gap: 4px; font-weight: 800; color: var(--t-titulo)">Pedir<svg class="pp-i" viewBox="0 0 24 24" aria-hidden="true" style="width: 16px; height: 16px"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg></span>
        </a></sc-for>
      </section>
    </aside>
  </div>
 </div>
</div>
</template>
@endverbatim
