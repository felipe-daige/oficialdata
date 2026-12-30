// Gavetas de OAB e Alertas: a inscrição, a parte vigiada e a contratação de uma vigilância nova.
const valorFonte = new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" });
const porMesFonte = (n, estimado) => n > 0 ? valorFonte.format(n) + " por mês" + (estimado ? ", estimado" : "") : "Sem custo";
const tituloDe = (texto) => texto.replace(/^./, (letra) => letra.toUpperCase());
const textoBusca = (texto) => texto.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();
const situacaoFonte = (nome) => `<span class="odChip ${nome === "Ativa" ? "ok" : "atencao"}">${esc(nome)}</span>`;
const COBERTURA = { completa: "Busca Completa", parcial: "Busca Parcial", intimacoes: "Só Intimações" };

// Troca uma marcação e devolve o novo estado. O leitor de tela lê o mesmo atributo que pinta a opção.
function alternar(botao) {
    const marcado = botao.getAttribute("aria-pressed") !== "true";
    botao.setAttribute("aria-pressed", marcado);
    return marcado;
}
// Uma opção de cada vez, dentro do mesmo grupo.
function escolher(botao) {
    for (const outro of botao.parentElement.children) outro.setAttribute("aria-pressed", outro === botao);
}
async function gravarFonte(botao, caminho, dados, metodo, aviso) {
    botao.disabled = true;
    const resposta = await api(caminho, dados, metodo);
    if (!resposta) return void (botao.disabled = false);
    closePop();
    toast(aviso);
    refresh();
}
function abrirFonte(k) {
    const s = src[k], bar = s.type === "OAB", id = Math.abs(k);
    gavetaComDado("fonte" + k, {
        titulo: bar ? "OAB/" + s.name : partyName(s),
        cls: bar ? "inscricao" : "parte",
        pedido: () => read((bar ? "/app/oab/" : "/app/vigilancia/") + id, null, false),
        mostrar: (dado, abrir) => (bar ? mostrarInscricao : mostrarParte)(dado, abrir),
        refazer: () => abrirFonte(k),
    });
}

// OAB: os estados onde a carteira é procurada, e o que cada um entrega.
function mostrarInscricao(o, abrir) {
    const total = (n, um, varios) => `<b>${n.toLocaleString("pt-BR")}</b> ${n === 1 ? um : varios}`;
    const estados = o.somente_alertas
        ? "<p>No plano Gratuito a inscrição recebe os alertas de intimação. A busca da carteira nos tribunais vem com os planos pagos.</p>"
        : `<p>Marque onde procurar processos desta inscrição.</p>
        ${Object.entries(o.regioes).map(([regiao, ufs]) => `<fieldset><legend>${esc(regiao)}</legend><div class="fonteGrade">
            ${Object.entries(ufs).map(([uf, nome]) => `<button type="button" class="odOpcao" value="${uf}" aria-pressed="${o.estados.includes(uf)}" onclick="alternar(this)">
                <span><b>${esc(nome)}</b><small>${COBERTURA[o.cobertura[uf]] || COBERTURA.intimacoes}</small></span></button>`).join("")}
        </div></fieldset>`).join("")}
        <small>Em Só Intimações o tribunal não oferece busca por OAB, e os processos chegam pelas publicações do DJEN.</small>`;
    const corpo = abrir("OAB/" + o.inscricao.replace(/^OAB\//, ""), `
        <div class="fonteTopo"><div><b>${esc(tituloEstudio(o.titular) || "Titular não informado")}</b>
            <small>${total(o.processos, "processo", "processos")}, ${total(o.publicacoes, "publicação", "publicações")}</small></div>
            ${situacaoFonte(o.ativa ? "Ativa" : "Pausada")}</div>
        ${estados}
        <footer>${btn("Remover OAB", "", "apagar")}${o.somente_alertas ? "" : btn("Salvar Estados", "", "principal")}</footer>`, "inscricao");
    const [remover, salvar] = painelProcessos.querySelectorAll(".pe .odBotao");
    remover.onclick = () => removerInscricao(o);
    if (salvar) salvar.onclick = () => {
        const marcados = [...corpo.querySelectorAll(".odOpcao[aria-pressed=true]")].map((b) => b.value);
        if (!marcados.length) return showError("Marque pelo menos um estado.");
        gravarFonte(salvar, `/app/oab/${o.id}/estados`, { estados: marcados }, "PATCH", "Estados salvos. A busca já começou.");
    };
}
function removerInscricao(o) {
    const corpo = pop("Remover " + o.inscricao + "?", `
        <p>As publicações desta inscrição deixam de chegar. Os processos já encontrados continuam na carteira.</p>
        ${o.acompanhados ? `<label class="checkline"><input type="checkbox" name="parar">Parar também de acompanhar ${count(o.acompanhados, "processo", "processos")} desta OAB</label>` : ""}
        ${confirmarAcao("Remover", "", true)}`, "inscricao");
    const botao = painelProcessos.querySelector(".pe .perigo");
    botao.onclick = () => gravarFonte(botao, "/app/oab/" + o.id, { parar_processos: !!corpo.querySelector("[name=parar]")?.checked }, "DELETE", "OAB removida");
}
// O plano chegou ao limite: a inscrição a mais é paga, então o valor vem antes do clique.
function oferecerInscricaoExtra(inscricao, { preco, hoje }) {
    pop("Adicionar Mais Uma OAB?", `
        <p>Seu plano já usa todas as inscrições incluídas. Uma OAB extra custa <b>${valorFonte.format(preco)} por mês</b> e renova junto com o plano.</p>
        <p>Hoje saem <b>${valorFonte.format(hoje)}</b> do saldo, proporcional ao que falta do ciclo.</p>
        ${confirmarAcao("Contratar OAB", "")}`, "comecar oabEditor");
    const botao = painelProcessos.querySelector(".pe .principal");
    let contratada = false;
    botao.onclick = async () => {
        botao.disabled = true;
        // Contratou e o cadastro falhou: a segunda tentativa só cadastra, não contrata de novo.
        contratada ||= !!(await api("/app/oab/extra", {}));
        if (contratada && (await api("/app/oab", { oab: inscricao }))?.ok) return updatedLocation("alertas");
        botao.disabled = false;
    };
}

// Parte vigiada: situação, ritmo com o preço de cada um, e parar.
function mostrarParte(v, abrir) {
    const ultima = v.ultima ? new Date(v.ultima).toLocaleDateString("pt-BR", { timeZone: "America/Sao_Paulo" }) : "Ainda não feita";
    abrir(tituloEstudio(v.parte) || "Nome não informado", `
        <div class="fonteTopo"><div><b>${esc(v.destino)}</b><small>${v.documento ? (v.pessoa === "PF" ? "CPF " : "CNPJ ") + esc(v.documento) : "Sem CPF ou CNPJ"}</small></div>${situacaoFonte(v.situacao)}</div>
        ${v.aviso ? `<p class="inset">${esc(v.aviso)}</p>` : ""}
        <dl class="fonteDados"><div><dt>Última Verificação</dt><dd>${ultima}</dd></div>
            ${v.acervos.map((a) => `<div><dt>${esc(a.nome)}</dt><dd>${esc(a.texto)}</dd></div>`).join("")}</dl>
        <fieldset><legend>Frequência da Busca</legend><div class="fonteLista">
            ${v.frequencias.map((f) => `<button type="button" class="odOpcao" value="${f.dias}" aria-pressed="${f.dias === v.frequencia_dias}" onclick="escolher(this)">
                <span><b>${esc(tituloDe(f.nome))}</b><small>${v.inclusa && !f.preco ? "Incluída no plano" : porMesFonte(f.preco, v.por_verificacao)}</small></span></button>`).join("")}
        </div></fieldset>
        <small>A nova frequência vale a partir da próxima verificação. A busca é por amostragem, e a falta de aviso não prova que não existe ação.</small>
        <footer>${btn("Parar de Vigiar", "", "apagar")}${btn("Salvar Frequência", "", "principal")}</footer>`, "parte");
    const [parar, salvar] = painelProcessos.querySelectorAll(".pe .odBotao");
    parar.onclick = () => {
        pop("Parar de Vigiar?", `<p>${esc(tituloEstudio(v.parte))} deixa de ser buscada em ${esc(v.destino)}, e nada mais é cobrado por ela. Os processos já encontrados continuam na carteira.</p>
            ${confirmarAcao("Parar de Vigiar", "", true)}`, "parte");
        const botao = painelProcessos.querySelector(".pe .perigo");
        botao.onclick = () => gravarFonte(botao, "/app/vigilancia/" + v.id, null, "DELETE", "Vigilância encerrada");
    };
    salvar.onclick = () => {
        const dias = Number(painelProcessos.querySelector(".fonteLista [aria-pressed=true]")?.value);
        if (!dias || dias === v.frequencia_dias) return closePop();
        gravarFonte(salvar, `/app/vigilancia/${v.id}/cadencia`, { frequencia_dias: dias }, "PATCH", "Frequência salva");
    };
}

// Adicionar parte em dois passos: escolher e conferir. Só o segundo contrata, com o valor do servidor.
function adicionarParte() {
    gavetaComDado("novaParte", {
        titulo: "Adicionar Parte",
        cls: "comecar",
        pedido: () => read("/app/vigilancia/opcoes-acervo", null, false),
        mostrar: (o, abrir) => {
            if (!o.habilitada || !o.destinos.length) {
                return abrir("Adicionar Parte", "<p>A vigilância de partes não está disponível no momento. Tente novamente mais tarde.</p>", "comecar");
            }
            escolherParte({ ...o, alvos: new Set(), marcados: new Set(), dias: o.padrao }, abrir);
        },
        refazer: adicionarParte,
    });
}
function escolherParte(e, abrir = pop) {
    const tribunais = Map.groupBy(e.destinos, (d) => d.rotulo.split(" · ")[0]);
    const corpo = abrir("Adicionar Parte", `
        <fieldset><legend>Quem Vigiar</legend>
            <input type="search" name="parte" autocomplete="off" aria-label="Nome, CPF ou CNPJ" placeholder="Nome, CPF ou CNPJ">
            <div class="fonteLista" data-partes></div></fieldset>
        <fieldset><legend>Onde Buscar</legend>
            <div class="fonteTribunais">${[...tribunais].map(([sigla, graus]) => `<div><b>${esc(sigla)}</b><span>${graus.map((d) =>
                `<button type="button" class="odPilula" value="${esc(d.chave)}" aria-pressed="${e.marcados.has(d.chave)}" aria-label="${esc(d.rotulo)}">${esc(d.rotulo.split(" · ")[1].replace(/ .*/, ""))}</button>`).join("")}</span></div>`).join("")}</div>
            <small>1º e 2º são os graus. Processo fora dos tribunais marcados não é detectado.</small></fieldset>
        <fieldset><legend>Frequência da Busca</legend><div class="odPilulas">${e.cadencias.map((c) =>
            `<button type="button" class="odPilula" value="${c.dias}" aria-pressed="${c.dias === e.dias}">${esc(tituloDe(c.rotulo))}</button>`).join("")}</div></fieldset>
        <footer>${btn("Cancelar", "closePop()")}${btn("Conferir Valores", "", "principal")}</footer>`, "comecar");
    const busca = corpo.querySelector("[name=parte]"), lista = corpo.querySelector("[data-partes]");
    const conferir = painelProcessos.querySelector(".pe .principal");
    const limpo = (texto) => texto.replace(/[.\/\s-]/g, "").toUpperCase();
    function pintar() {
        const termo = textoBusca(busca.value.trim()), doc = limpo(busca.value);
        const achadas = e.partes.filter((p) => !termo ? true : textoBusca(p.nome).includes(termo) || (doc.length > 2 && p.documento.includes(doc)));
        // As escolhidas ficam à vista mesmo quando a busca muda.
        const vistas = [...e.partes.filter((p) => e.alvos.has(p.chave)), ...achadas.filter((p) => !e.alvos.has(p.chave)).slice(0, 5)];
        const novo = /^(\d{11}|[A-Z0-9]{12}\d{2})$/.test(doc) && !e.partes.some((p) => p.documento === doc);
        lista.innerHTML = vistas.map((p) => `<button type="button" class="odOpcao" value="${esc(p.chave)}" aria-pressed="${e.alvos.has(p.chave)}">
            ${avatar(p.documento.length === 11 ? "CPF" : "CNPJ", p.nome)}<span><b>${esc(p.nome === p.documento ? "Nome não informado" : tituloEstudio(p.nome))}</b><small>${esc(p.documento_formatado)}</small></span></button>`).join("") +
            (novo ? `<div class="inset stack">${doc.length === 11 ? label("Motivo da Busca", '<input name="motivo" minlength="10" maxlength="500" placeholder="Ex. defesa em processo judicial">') : ""}
                ${btn("Incluir Este " + (doc.length === 11 ? "CPF" : "CNPJ"), "", "", "plus")}</div>`
                : achadas.length || vistas.length ? (achadas.length > 5 ? "<small>Digite para encontrar outras pessoas e empresas.</small>" : "")
                : "<small>Ninguém encontrado. Digite o CPF ou CNPJ completo para incluir.</small>");
        const incluir = lista.querySelector(".inset .odBotao");
        if (incluir) incluir.onclick = () => incluirDocumento(doc, incluir);
    }
    async function incluirDocumento(documento, botao) {
        botao.disabled = true;
        const r = await api("/app/investigacao/estudio/consultas/alvos", {
            previa: false, pessoas: [{ documento }], finalidade: lista.querySelector("[name=motivo]")?.value.trim(),
        });
        const alvo = r?.encontrados?.[0];
        if (!alvo) return void (botao.disabled = false);
        const chave = alvo.tipo + ":" + alvo.id;
        e.partes.push({ chave, documento, nome: alvo.nome || alvo.razao_social || documento, documento_formatado: alvo.documento_formatado || documento });
        e.alvos.add(chave);
        busca.value = "";
        pintar();
    }
    busca.oninput = pintar;
    lista.onclick = ({ target }) => {
        const b = target.closest(".odOpcao");
        if (b) e.alvos[alternar(b) ? "add" : "delete"](b.value);
    };
    corpo.querySelector(".fonteTribunais").onclick = ({ target }) => {
        const b = target.closest(".odPilula");
        if (b) e.marcados[alternar(b) ? "add" : "delete"](b.value);
    };
    corpo.querySelector(".odPilulas").onclick = ({ target }) => {
        const b = target.closest(".odPilula");
        if (!b) return;
        escolher(b);
        e.dias = Number(b.value);
    };
    conferir.onclick = async () => {
        if (!e.alvos.size) return showError("Escolha pelo menos uma pessoa ou empresa.");
        if (!e.marcados.size) return showError("Marque pelo menos um tribunal.");
        conferir.disabled = true;
        const entrada = { alvos: [...e.alvos], destinos: [...e.marcados], frequencia_dias: e.dias };
        const previa = await api("/app/vigilancia/previa", entrada);
        if (previa) conferirParte(e, entrada, previa);
        else conferir.disabled = false;
    };
    pintar();
}
function conferirParte(e, entrada, p) {
    const nomes = new Map(p.partes.map((x) => [x.chave, /^\d+$/.test(x.nome) ? x.documento : tituloEstudio(x.nome)]));
    const estado = (l) => l.estado === "existente" ? "Já vigiada" : l.estado === "recusada" ? l.motivo : l.inclusa ? "Incluída no plano" : porMesFonte(l.mensal, l.por_verificacao);
    const corpo = pop("Conferir Vigilância", `
        <dl class="fonteDados">
            <div><dt>Frequência</dt><dd>${esc(tituloDe(p.cadencia))}</dd></div>
            <div><dt>Primeira Busca</dt><dd>${valorFonte.format(p.primeiro_ciclo)}</dd></div>
            <div><dt>Total</dt><dd>${porMesFonte(p.mensal_novo, p.por_verificacao)}</dd></div>
            <div><dt>Seu Saldo</dt><dd>${valorFonte.format(p.saldo)}</dd></div></dl>
        <div class="fonteLinhas">${p.linhas.map((l) => `<div><b>${esc(nomes.get(l.alvo) || "Parte não disponível")}</b><small>${esc(l.rotulo.replace(" · ", ", "))}</small><span>${esc(estado(l))}</span></div>`).join("")}</div>
        <small>${p.por_verificacao ? "O valor é cobrado do saldo a cada verificação." : "A mensalidade sai do saldo enquanto a vigilância estiver ativa."} Você pode parar quando quiser. A busca é por amostragem, e a falta de aviso não prova que não existe ação.</small>
        ${p.novas ? '<label class="checkline"><input type="checkbox" name="aceite">Conferi as partes, os tribunais e os valores e autorizo esta cobrança recorrente</label>' : "<p>Nenhuma combinação nova para ativar.</p>"}
        <footer>${btn("Voltar", "")}${p.novas ? btn("Ativar Vigilância", "", "principal") : ""}</footer>`, "comecar");
    const [voltar, ativar] = painelProcessos.querySelectorAll(".pe .odBotao");
    voltar.onclick = () => escolherParte(e);
    if (!ativar) return;
    const aceite = corpo.querySelector("[name=aceite]");
    ativar.disabled = true;
    aceite.onchange = () => { ativar.disabled = !aceite.checked; };
    ativar.onclick = () => gravarFonte(ativar, "/app/vigilancia/lote", { ...entrada, previa_token: p.token, aceite: true }, "POST",
        "Vigilância ativada. A primeira busca já começou.");
}
