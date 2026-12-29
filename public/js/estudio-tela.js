"use strict";

// Moldes locais e confiáveis. Só os valores vêm da resposta, sempre como texto.
(() => {
  const classes = new Map();
  const ler = (escopo, caminho) => caminho.trim().split(".").reduce((v, k) => v?.[k], escopo);
  function resolver(texto, escopo) {
    const so = texto.match(/^\{\{([^}]+)\}\}$/);
    if (so) return ler(escopo, so[1]);
    return texto.replace(/\{\{([^}]+)\}\}/g, (_, p) => ler(escopo, p) ?? "");
  }

  function gerar(no, escopo, pai) {
    if (no.nodeType === Node.TEXT_NODE) {
      pai.append(String(resolver(no.data, escopo) ?? ""));
      return;
    }
    if (no.nodeType !== Node.ELEMENT_NODE) return;
    const filhos = (destino, valores) => no.childNodes.forEach(f => gerar(f, valores, destino));
    if (no.localName === "sc-if") {
      if (resolver(no.getAttribute("value"), escopo)) filhos(pai, escopo);
      return;
    }
    if (no.localName === "sc-for") {
      const lista = resolver(no.getAttribute("list"), escopo) || [];
      lista.forEach((item, $i) => filhos(pai, { ...escopo, [no.getAttribute("as")]: item, $i }));
      return;
    }
    const el = document.createElementNS(no.namespaceURI, no.localName);
    for (const { name, value } of no.attributes) {
      // URLs, estilos e handlers não aceitam interpolação.
      if (name.startsWith("on") || (value.includes("{{") &&
          !/^(?:class|title|alt|value|hidden|disabled|checked|aria-.+|data-.+)$/.test(name))) continue;
      const v = resolver(value, escopo);
      if (name.startsWith("aria-") && typeof v === "boolean") el.setAttribute(name, String(v));
      else if (v != null && v !== false) el.setAttribute(name, v === true ? "" : String(v));
    }
    filhos(el, escopo);
    pai.append(el);
  }

  const chave = no => no.nodeType === Node.ELEMENT_NODE ? no.getAttribute("data-chave") : null;
  // Filhos com data-chave casam pela chave, não pela posição: a linha que sai some,
  // a que entra nasce (e anima), e as outras ficam onde estão, sem repintar o desenho.
  function casarPorChave(antes, novos, chaves) {
    const velhos = new Map();
    for (const no of [...antes.childNodes]) {
      const c = chave(no);
      if (c !== null && chaves.includes(c) && !velhos.has(c)) velhos.set(c, no);
      else no.remove();
    }
    novos.forEach((novo, i) => {
      const velho = velhos.get(chaves[i]), lugar = antes.childNodes[i] || null;
      if (!velho) return antes.insertBefore(novo, lugar);
      if (velho !== lugar) antes.insertBefore(velho, lugar);
      casar(velho, novo);
    });
  }

  // Preserva foco, rolagem e animações nas linhas que não mudaram.
  function casar(antes, depois) {
    if (antes.nodeName !== depois.nodeName) return antes.replaceWith(depois);
    if (antes.nodeType === Node.TEXT_NODE) {
      if (antes.data !== depois.data) antes.data = depois.data;
      return;
    }
    // Desenho já posto fica: o molde chega sempre vazio e não pode apagar nem reiniciar.
    const desenhado = antes.dataset?.arte && antes.dataset.arte === depois.dataset.arte;
    for (const a of depois.attributes)
      if (antes.getAttribute(a.name) !== a.value) antes.setAttribute(a.name, a.value);
    for (const a of [...antes.attributes])
      if (!depois.hasAttribute(a.name)) antes.removeAttribute(a.name);
    // data-manter guarda o lugar de outra tela montada dentro desta.
    if (desenhado || antes.hasAttribute("data-manter")) return;
    const novos = [...depois.childNodes];
    const chaves = novos.map(chave);
    if (novos.length && chaves.every(c => c !== null) && new Set(chaves).size === chaves.length)
      return casarPorChave(antes, novos, chaves);
    novos.forEach((filho, i) => {
      if (antes.childNodes[i]) casar(antes.childNodes[i], filho);
      else antes.append(filho);
    });
    while (antes.childNodes.length > novos.length) antes.lastChild.remove();
  }

  // Família que tem o desenho com outro nome no módulo.
  const ARTES = { localizar: "nome", processos: "processo", bens: "placa", matricula: "imovel" };
  const arte = familia => ARTES[familia] || familia;

  function ilustrar(el) {
    const vazios = () => el.querySelectorAll("[data-arte]:empty");
    if (!vazios().length) return;
    Promise.resolve()
      .then(() => window.carregarModuloEstudio(document.getElementById("consultasAssets").dataset.ilustracoes))
      .then(({ ilustracoes }) => {
        // Somente desenhos do módulo local, nunca marcação recebida do lote.
        for (const lugar of vazios()) lugar.innerHTML = ilustracoes[lugar.dataset.arte] || ilustracoes.cpf;
      })
      .catch(() => {
        for (const lugar of vazios()) lugar.innerHTML = window.iconeEstudio("doc");
      });
  }

  class Tela {
    constructor(dados) { this.dados = dados; this.state = {}; }
    setState(novo) {
      Object.assign(this.state, typeof novo === "function" ? novo(this.state) : novo);
      this.pinta();
    }
    recebe(dados) { this.dados = dados; this.pinta(); }
    aoMontar() {}
    valores() { return this.dados; }
  }

  const linhas = `<ul class="fontes">
    <sc-for list="{{fontes}}" as="f">
      <li><b>{{f.nome}}<sc-if value="{{f.data}}"><small class="apoio">{{f.data}}</small></sc-if></b><span class="{{f.tom}}">
        <sc-if value="{{f.ativa}}"><span class="spin" aria-hidden="true"></span></sc-if>{{f.texto}}
      </span></li>
    </sc-for>
  </ul>`;
  class Processando extends Tela {
    static linhas = linhas;
    static molde = `<h3>Andamento da Consulta</h3>${linhas}
      <p class="apoio" role="status">{{mensagem}}</p>`;
  }
  class Resultado extends Tela {
    static molde = `<div class="resumo {{tom}}">
      <h3>{{situacao}}</h3><sc-if value="{{quantidade}}"><p>{{quantidade}}</p></sc-if></div>
      ${linhas}<sc-if value="{{mensagem}}"><p>{{mensagem}}</p></sc-if>
      <sc-if value="{{orientacao}}"><p class="apoio">{{orientacao}}</p></sc-if>`;
  }

  function montar(nome, dados, Simples = Processando) {
    const el = document.createElement("div");
    el.className = "passo";
    let tela;
    function iniciar(Classe) {
      const molde = document.createElement("template");
      if (!Classe.molde) throw Error("Molde ausente");
      molde.innerHTML = Classe.molde;
      const atual = tela = new Classe(dados);
      el.dataset.tela = Classe === classes.get(nome) ? nome : "simples";
      atual.pinta = () => {
        if (tela !== atual) return;
        try {
          const valores = atual.valores();
          const novo = el.cloneNode(false);
          molde.content.childNodes.forEach(no => gerar(no, valores, novo));
          casar(el, novo);
          ilustrar(el);
        } catch (erro) {
          if (Classe === Simples) throw erro;
          iniciar(Simples);
        }
      };
      atual.pinta();
      if (tela === atual) atual.aoMontar(el);
    }
    try { iniciar(classes.get(nome) || Simples); }
    catch { iniciar(Simples); }
    return {
      el,
      recebe(novos) {
        dados = novos;
        try { tela.recebe(dados); }
        catch { iniciar(Simples); }
      },
    };
  }

  const estadosFonte = {
    Consta: { tom: "restricao", icone: "alerta" },
    Encontrado: { tom: "info", icone: "check" },
    "Nada Consta": { tom: "ok", icone: "check" },
    "Em Andamento": { tom: "andamento", icone: "clock", pendencia: "andando" },
    "Sem Resposta": { tom: "neutro", icone: "alerta", pendencia: "falhou" },
    "Sem Emissão": { tom: "alerta", icone: "alerta", pendencia: "falhou" },
  };
  function estadoFonte(estado) {
    const rotulo = { "Não Encontrado": "Nada Consta", "Fora do Ar": "Sem Resposta" }[estado] || estado;
    return { rotulo, ...(Object.hasOwn(estadosFonte, rotulo) ? estadosFonte[rotulo] : { tom: "neutro", icone: "info" }) };
  }

  const logoValido = /^\/?images\/orgaos\/(?:[\w-]+\/)*[\w.-]+\.(?:png|svg|jpe?g|webp)$/;
  function logoOrgao(lugar, alternativa) {
    const caminho = lugar.dataset.logo;
    if (lugar.firstElementChild && lugar.desenho === caminho) return;
    lugar.desenho = caminho;
    if (!caminho || !logoValido.test(caminho)) {
      lugar.innerHTML = alternativa;
      return;
    }
    const img = new Image();
    img.alt = "";
    img.onerror = () => { if (lugar.contains(img)) lugar.innerHTML = alternativa; };
    img.src = "/" + caminho.replace(/^\//, "");
    lugar.replaceChildren(img);
  }

  window.EstudioTela = {
    definir: (nome, Classe) => classes.set(nome, Classe), tem: nome => classes.has(nome),
    montar, estadoFonte, ilustrar, arte, logoOrgao, Processando, Resultado,
  };
})();
