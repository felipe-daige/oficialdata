import { aviso, base, esc, formatar, icone, montar, pedir, reais, tipos, usarNoRelatorio } from "./estudio-alvo-ui.js";

const atalhos = {
  placa: [1, "confirmacao_veicular"],
  telefone: [2, "titular_telefone"],
  nome: [3, "busca_cpf_por_nome"],
  imovel: [0, "registradores_matricula"],
};
const ufs = "AC AL AM AP BA CE DF ES GO MA MG MS MT PA PB PE PI PR RJ RN RO RR RS SC SE SP TO".split(" ");
const justicas = ["", "STF", "CNJ", "STJ", "Federal", "Trabalho", "Eleitoral", "Militar", "Estadual", "Militar Estadual"];
const partes = lista => lista.map(([rotulo, valor, dica]) => `<div><strong>${esc(rotulo)}</strong>
  <b>${esc(valor)}</b>${dica ? `<small>${esc(dica)}</small>` : ""}</div>`).join("");

export function processo(ui, alvo, destino, vigente) {
  const v = alvo.valor;
  destino.innerHTML = `<div class="alvoBloco alvoPartes alvoCNJ">${partes([
    ["Número", v.slice(0, 7)], ["Dígito", "-" + v.slice(7, 9)], ["Ano", "." + v.slice(9, 13)],
    [justicas[v[13]] || "Justiça", "." + v[13]], ["Tribunal", "." + v.slice(14, 16)], ["Origem", "." + v.slice(16)],
  ])}</div>
  <div class="alvoBloco alvoLinha"><span class="alvoIcone">${icone("processo")}</span>
    <div><small>O número já diz onde corre</small><h4>${esc(alvo.tribunal)}</h4>
    <p>Entra na sua carteira de Processos.</p></div></div>
  <div data-preco role="status">Conferindo cobertura e preço…</div>`;
  ui.pe("Conferindo…");
  const preco = ui.$("[data-preco]");
  let pasta = "Processo " + formatar(alvo);
  async function conferir() {
    // Este POST de CNJ só faz a conferência. Não reutilizar para procurar CPF ou CNPJ.
    const r = await pedir("/alvos", { valor: v, tipo: "processo" });
    if (!vigente()) return;
    if (!["buscar", "religar", "monitorado"].includes(r.grupo) || r.preco == null || !Number.isFinite(Number(r.preco))) {
      preco.innerHTML = aviso(r.motivo || "Não há cobertura ou preço disponível para este processo.", "atencao");
      return ui.pe();
    }
    ui.$("h4").textContent = r.tribunal || alvo.tribunal;
    const descricao = {
      buscar: "Acompanhar Andamentos", religar: "Reativar Acompanhamento", monitorado: "Já Monitorado",
    }[r.grupo];
    preco.innerHTML = `<div class="alvoBloco alvoLinha">${icone("bell")}
      <div><strong>${descricao}</strong><p>${r.grupo === "monitorado" ? "O processo entra na pasta." :
        "Frequência automática. Estimativa mensal de " + reais(r.custo_mensal_estimado) + "."}</p></div></div>
      <label>Nome da Pasta<input class="alvoInput" maxlength="120" autocomplete="off" value="${esc(pasta)}" required></label>`;
    const campo = preco.querySelector("input");
    const botao = ui.pe("Adicionar Processo", async () => {
      pasta = campo.value.trim();
      if (!pasta) throw Error("Informe o nome da pasta.");
      let resposta;
      try {
        resposta = await pedir("/app/processos/lote-cnj", {
          texto: v, pasta_nome: pasta, preco_confirmado: Number(r.preco),
        });
      } catch (e) {
        if (vigente() && e.codigo === "preco_mudou") {
          ui.pe("Conferindo…");
          try {
            await conferir();
          } catch (novaFalha) {
            if (vigente()) ui.pe("Conferir Novamente", conferir);
            throw novaFalha;
          }
        }
        throw e;
      }
      if (!vigente()) return;
      window.consumoEstudio?.recarregar();
      const ok = resposta.processo_ids?.length !== 0;
      const fim = montar({ titulo: ok ? "Processo Adicionado" : "Confira o Processo", arte: "processo" });
      fim.corpo.innerHTML = aviso(ok ? "Na pasta " + pasta + "." : "Não foi possível incluir o processo.", ok ? "sucesso" : "atencao")
        + (resposta.pausados_saldo ? aviso("Acompanhamento pausado por falta de saldo.", "atencao") : "")
        + (resposta.falhas || []).map(f => aviso(f.erro, "atencao")).join("");
      const url = resposta.acompanhamento_url || resposta.pasta_url;
      if (url && new URL(url, location.origin).origin === location.origin)
        fim.pe(resposta.acompanhamento_url ? "Ver Acompanhamento" : "Abrir Pasta", () => { location.href = url; });
      else fim.pe("Fechar", fim.g.fechar);
    });
    ui.g.pe(rodapePedidoEstudio({ botao, acao: "Adicionar Processo", custo: Math.round(r.preco * 100) }));
    campo.oninput = () => { botao.disabled = botao.hidden || !campo.value.trim(); };
  }
  return conferir;
}

function veiculo(alvo) {
  const antiga = alvo.formato === "antiga";
  const outra = alvo.equivalente && formatar({ tipo: "placa", valor: alvo.equivalente });
  const mercosul = antiga ? outra : alvo.valor;
  return `<div class="alvoBloco alvoPlaca"><div><span>BRASIL</span>${esc(mercosul)}</div>
      <p>Placa Mercosul. ${outra ? `Na placa antiga, era <strong>${esc(antiga ? formatar(alvo) : outra)}</strong>.` :
        "Esta sequência não tem equivalente no padrão antigo."}</p></div>
      <p>${outra ? "Antiga ou Mercosul, as duas identificam o mesmo veículo." :
        "Use a sequência de letras e números que aparece na placa."}</p>`;
}

function telefone({ valor, subtipo }) {
  const celular = subtipo === "celular";
  const lista = [["DDD", "(" + valor.slice(0, 2) + ")", "Área de origem"]];
  if (celular) lista.push(["Começa com 9", "9", "Celular"]);
  lista.push(["Número", valor.slice(-8, -4) + "-" + valor.slice(-4), celular ? "" : "Fixo"]);
  return `<div class="alvoBloco alvoPartes alvoTel">${partes(lista)}</div>
    <p>O DDD indica a região de origem do telefone. <strong>Titular do Telefone</strong> procura o dono nas bases disponíveis.</p>`;
}

function email(valor) {
  const [quem, onde] = valor.split("@");
  const pessoal = /^(?:gmail|hotmail|outlook|yahoo|icloud|live|uol|bol|terra|protonmail)\.(?:com|com\.br|br)$/i.test(onde);
  return `<div class="alvoBloco alvoPartes alvoEmail">${partes([["Quem", quem]])}
      <span>@</span>${partes([["Onde", onde]])}</div>
    <div class="alvoBloco alvoLinha"><span class="alvoIcone">${icone(pessoal ? "pessoa" : "empresa")}</span>
      <div><small>${pessoal ? "Domínio de uso pessoal" : "Possível domínio de empresa"}</small>
      <h4>${pessoal ? "O endereço identifica a conta" : "Pode levar ao trabalho"}</h4>
      <p>${pessoal ? "O domínio é do provedor de e-mail." : "O domínio pode indicar a empresa. Confira antes de atribuir um vínculo."}</p></div></div>`;
}

function precisao(valor) {
  const palavras = valor.split(" ").filter(p => !/^(d[ao]s?|de|e)$/i.test(p)).length;
  const nivel = Math.min(3, Math.max(1, palavras));
  return `<div class="alvoBloco alvoPrecisao"><strong>Precisão do Nome</strong>
      <b>${["", "Baixa", "Média", "Boa"][nivel]}</b>
      <div aria-hidden="true">${[1, 2, 3, 4].map(i => `<i class="${i <= nivel ? "cheio" : ""}"></i>`).join("")}</div>
      <p>Quanto mais completo o nome, menor a chance de confundir pessoas.</p></div>
    <p>Um nome pode ter vários CPFs possíveis. Confira o ano de nascimento dos candidatos quando disponível.</p>`;
}

// A pesquisa de municípios e cartórios usa exatamente a fonte que o atalho
// de matrícula selecionará. Nenhuma cotação ou execução acontece aqui.
function imovel(ui, destino, fonte, entrada, aoValidar, vigente) {
  destino.innerHTML = `<div><h3>Onde o imóvel está registrado?</h3><p>Quatro passos, do estado até o número.</p></div>
    <div class="alvoImovel">
      <label>Estado<select class="alvoInput"><option value="">Escolha a UF</option>${
        ufs.map(uf => `<option>${uf}</option>`).join("")}</select></label>
      <label>Cidade<select class="alvoInput" disabled><option value="">Escolha o estado</option></select></label>
      <label>Cartório<select class="alvoInput" disabled><option value="">Escolha a cidade</option></select></label>
      <label>Matrícula<span class="alvoCampo"><input autocomplete="off" placeholder="Ex. 45.210" maxlength="40" disabled>
        <span class="alvoTag" data-matricula hidden>${icone("certo")}Matrícula</span></span></label>
    </div>
    <p>Cada cartório tem a própria numeração. Por isso o número sozinho não basta.</p>`;
  const [uf, cidade, cartorio, matricula] = destino.querySelectorAll("select, input");
  const campos = [uf, cidade, cartorio, matricula];
  if (entrada.tipo === "imovel") {
    matricula.maxLength = 30;
    matricula.value = entrada.valor;
  }
  let seq = 0;
  function validar() {
    campos.forEach(c => c.closest("label").classList.toggle("completo", !!c.value.trim()));
    const pronto = campos.every(c => c.value.trim());
    ui.$("[data-matricula]").hidden = !pronto;
    aoValidar(pronto);
    Object.assign(entrada, { uf: uf.value, municipio: cidade.value, cartorio: cartorio.value, valor: matricula.value.trim() });
  }
  async function buscar(cidades) {
    const atual = ++seq;
    ui.erro();
    const lista = cidades ? cidade : cartorio;
    if (cidades) {
      cidade.replaceChildren(new Option("Escolha o estado", ""));
      cidade.disabled = true;
    }
    cartorio.replaceChildren(new Option("Escolha a cidade", ""));
    cartorio.disabled = matricula.disabled = true;
    if (entrada.tipo !== "imovel") matricula.value = "";
    validar();
    if (!uf.value || (!cidades && !cidade.value)) return;
    lista.replaceChildren(new Option("Carregando…", ""));
    const params = new URLSearchParams({ uf: uf.value, fonte });
    if (!cidades) params.set("municipio", cidade.value);
    try {
      const parte = cidades ? "municipios" : "cartorios";
      const dados = await pedir("/app/consulta/nova/fontes/" + parte + "-cartorio?" + params);
      if (!vigente() || seq !== atual) return;
      const opcoes = dados[parte];
      if (!opcoes?.length) throw Error("Não há opções disponíveis para esta localidade.");
      lista.replaceChildren(new Option(cidades ? "Escolha a cidade" : "Escolha o cartório", ""),
        ...opcoes.map(x => cidades ? new Option(x, x) : new Option(x.rotulo, x.numero)));
      lista.disabled = false;
    } catch (e) {
      if (!vigente() || seq !== atual) return;
      lista.replaceChildren(new Option("Sem opções", ""));
      ui.erro(e.message);
    }
  }
  uf.onchange = () => buscar(true);
  cidade.onchange = () => buscar(false);
  cartorio.onchange = () => {
    matricula.disabled = !cartorio.value;
    validar();
  };
  matricula.oninput = validar;
  validar();
}

export function imovelParaRelatorio(ui, destino, valor, vigente, aoUsar) {
  const entrada = { tipo: "imovel", valor };
  const botao = usarNoRelatorio(ui, aoUsar, entrada);
  imovel(ui, destino, atalhos.imovel[1], entrada, pronto => { botao.disabled = !pronto; }, vigente);
}

async function historicoEmail(valor, destino, vigente) {
  const url = "/app/consultas/alvos/ja-consultados?" + new URLSearchParams({ termo: valor });
  const { grupos, encontrados } = await pedir(url);
  if (!vigente()) return;
  const itens = new Map();
  for (const item of [...grupos, ...encontrados]) {
    if (item.tipo !== "email" || item.identificador !== valor) continue;
    const id = Number(item.lote_id || item.ver_url?.match(/^\/app\/consulta\/lote\/(\d+)$/)?.[1]);
    if (!id || itens.has(id)) continue;
    const data = item.consultado_em?.split("-").reverse().join("/");
    const texto = item.lote_id ? "Consulta por E-mail" : "E-mail Encontrado em Consulta";
    itens.set(id, `<a href="/app/consulta/lote/${id}" target="_blank" rel="noopener">${texto}${data ? " de " + esc(data) : ""}</a>`);
  }
  destino.innerHTML = [...itens.values()].join("") || "<p>Nenhuma consulta encontrada para este e-mail.</p>";
  destino.scrollIntoView({ block: "nearest" });
}

function abrirConsulta(indice, destino, entrada) {
  const acoes = window.estudioAcervo?.alvos;
  if (acoes) return acoes.direta(indice, destino, entrada);
  // Processos e os painéis não carregam o catálogo. A entrada é consumida
  // na próxima página, sem colocar o dado na URL nem criar um pedido.
  history.pushState({ atalhoEstudio: { indice, entrada } }, "", base + "#inicio");
  location.reload();
}

// A indisponibilidade de uma consulta nunca impede guardar o dado.
export function consultar(ui, alvo, destino, vigente, cadastro) {
  const { tipo, valor } = alvo;
  const entrada = tipo === "imovel" ? (cadastro ? { valor: "" } : valor) : { valor };
  if (cadastro) {
    destino.innerHTML = tipo === "email" ? email(valor) : tipo === "placa" ? veiculo(alvo) :
      tipo === "telefone" ? telefone(alvo) : tipo === "nome" ? precisao(valor) : '<div data-registro></div>';
  }
  const oferta = document.createElement("div");
  oferta.dataset.oferta = "";
  destino.append(oferta);
  const { adicionar, validar } = cadastro?.(entrada) || {};
  if (tipo === "email") {
    oferta.innerHTML = `<p class="alvoCusto">A busca por e-mail usa apenas as consultas que você já fez.</p>
      <div class="alvoHistorico" role="status"></div>`;
    const lista = oferta.querySelector(".alvoHistorico");
    ui.pe("Consultar E-mail", () => historicoEmail(valor, lista, vigente), adicionar);
    return;
  }
  if (!adicionar) ui.pe("Conferindo disponibilidade…");
  return async () => {
    const [indice, chave] = atalhos[tipo];
    let dados;
    try {
      dados = await pedir("/consultas?modo=atalhos");
    } catch {
      if (!vigente()) return;
      oferta.innerHTML = aviso("Não foi possível conferir a disponibilidade da consulta.", "atencao");
    }
    if (!vigente()) return;
    const encontrar = k => dados?.itens.find(item => item.chave === k && item.disponivel && item.estado !== "manutencao");
    const fonte = encontrar(chave) || (tipo === "imovel" && encontrar("registradores_certidao"));
    let btn;
    if (!fonte) {
      if (dados) {
        const manutencao = dados.itens.some(f => f.chave === chave && f.estado === "manutencao");
        const mensagem = tipo === "placa" && manutencao ? "Dono do Veículo está em manutenção. Tente novamente mais tarde." :
          "Esta consulta está indisponível para a conta no momento.";
        oferta.innerHTML = aviso(mensagem, "atencao");
      }
      if (!adicionar) ui.pe("Fechar", ui.g.fechar);
    } else {
      btn = ui.pe("Consultar " + tipos[tipo][0], () => abrirConsulta(indice, destino, entrada), adicionar);
      const valor = tipo === "nome" ? dados.precoNome : fonte.valor;
      const cota = tipo === "nome" ? dados.cotaNome : fonte.cota;
      const uso = cota && !cota.cheia ? cota.peso || 1 : 0;
      const custo = tipo === "imovel" || fonte.minimo || valor == null ? null : uso ? 0 : Math.round(valor * 100);
      ui.g.pe(rodapePedidoEstudio({
        botao: btn, acao: btn.textContent, previa: true, custo, cota, uso, secundaria: adicionar,
      }));
      oferta.innerHTML = '<p class="alvoDica">Confira o preço e o motivo antes de confirmar a consulta.</p>';
    }
    if (tipo === "imovel" && cadastro) {
      imovel(ui, destino.querySelector("[data-registro]"), fonte?.chave || chave, entrada, pronto => {
        if (btn) btn.disabled = !pronto;
        validar(pronto);
      }, vigente);
    }
  };
}
