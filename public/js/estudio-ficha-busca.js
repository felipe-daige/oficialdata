import { partes } from "./estudio-ficha-partes.js";

// Uma busca só: o que já está na ficha e o que dá para consultar. A palavra que a pessoa usa nem sempre é a da tela.
const PALAVRAS = {
    identidade: "cpf cnpj rg mae pai nascimento receita casamento nome obito",
    localizar: "contato telefone celular whatsapp email endereco onde mora cep rua",
    vinculos: "familia filho socio empresa parente conjuge mae pai",
    bens: "imovel casa matricula veiculo carro terra fazenda incra marca",
    dividas: "protesto divida ativa pgfn cadin imposto cartorio uniao estado",
    credito: "score renda serasa spc negativacao aluguel",
    processos: "acao justica tribunal trabalhista execucao cobranca",
    certidoes: "certidao cnd fgts trabalhista negativa estadual federal municipal",
    integridade: "ceis cnep tcu cnj lista sancao",
    historico: "historico anotacao nota contato",
};
const LIMITE = 20;
const limpar = valor => String(valor ?? "").normalize("NFD").replace(/\p{M}/gu, "").toLowerCase();
// "123.456" e "123456" são o mesmo número para quem procura.
const procuravel = valores => {
    const t = limpar(valores.filter(Boolean).join(" "));
    return t + " " + t.replace(/(\d)[.\-/() ]+(?=\d)/g, "$1");
};

// Cada item: assunto, título, apoio, selo e, quando há, o endereço do resultado.
function itensDaFicha(ctx, historico) {
    const l = ctx.leitura, itens = [], vistos = new Set();
    function por(chave, titulo, apoio, mais = {}) {
        const id = [chave, limpar(titulo), limpar(apoio)].join("|");
        if (!titulo || vistos.has(id)) return;
        vistos.add(id);
        itens.push({ chave, titulo: String(titulo), apoio: apoio ? String(apoio) : "", ...mais,
            texto: procuravel([titulo, apoio, mais.valor, mais.selo?.[1], mais.extra, ctx.tituloDe(chave), PALAVRAS[chave]]) });
    }
    for (const grupo of l.identidade?.grupos || []) for (const c of grupo.campos || []) {
        por("identidade", c.escolhido ?? c.valor, c.rotulo, { selo: c.conferir ?? c.diverge ? ["at", "Diverge"] : null, extra: c.valores?.map(v => v.valor).join(" ") });
    }
    for (const c of ctx.dados.informados || []) por("identidade", c.valor, c.label);
    for (const [tipo, rotulo] of [["telefone", "Telefone"], ["email", "E-mail"], ["home", "Endereço"]]) {
        for (const { n } of ctx.contatos[tipo]) por("localizar", ctx.nomeDoNo(n), rotulo);
    }
    for (const tipo of ["family", "company", "others"]) for (const { n, e } of ctx.grupos[tipo]) {
        por("vinculos", ctx.nomeDoNo(n), e.rotulo || n.sub, { extra: n.documento, perfil: ctx.perfis[n.id] });
    }
    for (const b of ctx.imoveis) por("bens", b.titulo, b.endereco, { extra: (b.linhas || []).flat().join(" ") });
    for (const { n } of ctx.grupos.asset) por("bens", ctx.nomeDoNo(n), n.sub);
    for (const g of l.outros_bens || []) for (const b of g.itens) por("bens", b.titulo, b.apoio, { url: b.url, extra: g.rotulo });
    for (const d of l.dividas?.itens || []) {
        por("dividas", d.titulo, d.origem, { url: d.url, valor: Number(d.valor) ? ctx.pecas.dinheiro(d.valor) : "", extra: d.situacao });
    }
    if (l.credito?.score != null) por("credito", "Score " + l.credito.score, l.credito.faixa);
    for (const [uf, { tribunais }] of Object.entries(l.processos?.ufs || {})) for (const t of tribunais || []) {
        por("processos", t.nome, uf, { url: t.url, valor: t.total || "" });
    }
    for (const { n } of ctx.grupos.law) por("processos", ctx.nomeDoNo(n), n.meta?.Tribunal, { extra: n.meta?.Assunto });
    for (const c of l.certidoes || []) por("certidoes", c.titulo, c.orgao, { url: c.url, selo: [c.estado, c.rotulo], extra: c.valida_ate });
    for (const x of l.integridade?.listas || []) por("integridade", x.nome, x.orgao, { selo: [x.estado, x.rotulo], url: x.url });
    // A certidão e a lista já entraram com o nome completo. Nos outros assuntos, a consulta feita também é achado.
    for (const [chave, quadro] of Object.entries(ctx.quadros)) {
        if (["certidoes", "integridade"].includes(chave)) continue;
        for (const q of quadro) por(chave, q.titulo, q.orgao, { selo: [q.tom, q.rotulo], url: q.url });
    }
    for (const h of historico) por("historico", h.titulo, [h.apoio, h.em].filter(Boolean).join(", "), { url: h.url });
    return itens;
}

export function buscaDaFicha(ctx, { origem, historico }) {
    const { esc, icon } = ctx.pecas, { icone } = window.categoriasEstudio, gaveta = window.EstudioGaveta;
    const itens = itensDaFicha(ctx, historico);
    const corpo = document.createElement("div");
    corpo.className = "fqPainel pfAchar";
    corpo.innerHTML = `<input class="fqFiltro" type="search" placeholder="Nome, Número, Certidão, Rua" aria-label="Buscar na Ficha" autocomplete="off" enterkeyhint="search">
        <div class="fqLista"></div><span class="fqLeitor" role="status"></span>`;
    const [campo, lista, aviso] = corpo.children;
    const pe = document.createElement("button");
    pe.type = "button";
    pe.className = "odBotao principal grande";
    pe.dataset.pfAzul = "";
    pe.onclick = () => ctx.consultarVarias([...ctx.marcadas], pe);
    let achados = [];

    function rodape() {
        const n = ctx.marcadas.size, preco = n ? ctx.precoDe([...ctx.marcadas]) : "";
        pe.innerHTML = `${icon("busca")}<span>Consultar ${n}</span>${preco ? `<span class="odBotaoPreco">${esc(preco)}</span>` : ""}`;
        gaveta.pe(n ? pe : null);
    }
    const bloco = (titulo, n, linhas) => n ? `<h3>${titulo}<span>${n}</span></h3><div class="fqCaixa">${linhas.join("")}</div>` : "";
    const linhaAchado = (a, i) => `<button type="button" class="fqLinha" data-pf-achado="${i}">${icone(a.chave === "historico" ? "clock" : a.chave)}
        <span class="fqTexto"><b>${esc(a.titulo)}</b><small>${esc(a.apoio || ctx.tituloDe(a.chave))}</small></span>
        ${a.selo ? ctx.pecas.selo(a.selo[0] === "in" ? "achou" : a.selo[0], a.selo[1]) : ""}${icon("arrow")}</button>`;
    const linhaFalta = f => `<button type="button" class="fqLinha" data-fq-marca="${esc(f.chave)}" aria-pressed="${ctx.marcadas.has(f.chave)}">
        <span class="fqCirculo" aria-hidden="true"><span class="fqIcone">${icon("check")}</span></span>
        <span class="fqTexto"><b>${esc(f.nome)}</b><small>${esc(ctx.tituloDe(f.categoria))}</small></span><span class="fqPreco">${esc(ctx.textoCusto(f.custo))}</span></button>`;
    function mostrar() {
        const termos = limpar(campo.value).split(/\s+/).filter(Boolean), bate = t => termos.every(termo => t.includes(termo));
        achados = termos.length ? itens.filter(i => bate(i.texto)) : [];
        const novas = ctx.faltas.filter(f => bate(procuravel([f.nome, f.pergunta, f.fonte, ctx.tituloDe(f.categoria), PALAVRAS[f.categoria]])));
        lista.innerHTML = bloco("Na Ficha", achados.length, achados.slice(0, LIMITE).map(linhaAchado))
            + (achados.length > LIMITE ? "<p>Escreva mais para achar mais rápido.</p>" : "")
            + bloco(termos.length ? "Dá para Consultar" : "Falta Consultar", novas.length, novas.map(linhaFalta))
            + (achados.length + novas.length ? "" : termos.length ? '<p>Nada com esse nome. Tente "processo", "imóvel" ou parte do nome.</p>' : "<p>Escreva o que você procura.</p>");
        aviso.textContent = `${achados.length} na ficha, ${novas.length} para consultar`;
    }
    function abrir() {
        gaveta.abrir({ tamanho: "menor", titulo: "Buscar na Ficha", apoio: ctx.nome, corpo, origem });
        rodape();
        campo.focus({ preventScroll: true });
    }
    function abrirAchado(a, linha) {
        const y = corpo.parentElement.scrollTop;
        const sair = depois => () => { gaveta.fechar(); depois(); };
        partes.abrirItem(ctx, {
            titulo: a.titulo, apoio: ctx.tituloDe(a.chave), selo: a.selo,
            dados: [a.apoio && ["Detalhe", a.apoio], a.valor && ["Valor", a.valor]].filter(Boolean),
            acoes: [{ titulo: "Ver em " + ctx.tituloDe(a.chave), icone: a.chave === "historico" ? "clock" : "list", principal: true, fazer: sair(() => ctx.irPara(a.chave)) },
                a.url && { titulo: "Ver Resultado", icone: "doc", fazer: b => ctx.abrirResultado(a.url, b) },
                a.perfil && { titulo: "Abrir Ficha", icone: "pessoa", fazer: sair(() => ctx.abrirPerfil(a.perfil)) }].filter(Boolean),
        }, linha, () => {
            abrir();
            corpo.parentElement.scrollTop = y;
            linha.focus({ preventScroll: true });
        });
    }
    campo.oninput = mostrar;
    corpo.onclick = ({ target }) => {
        const marca = target.closest("[data-fq-marca]"), linha = target.closest("[data-pf-achado]");
        if (linha) return abrirAchado(achados[linha.dataset.pfAchado], linha);
        if (!marca) return;
        // O botão entra antes da marca: é nele que a bolinha cai.
        gaveta.pe(pe);
        ctx.marcar(marca.dataset.fqMarca, marca);
        marca.setAttribute("aria-pressed", String(ctx.marcadas.has(marca.dataset.fqMarca)));
        rodape();
    };
    mostrar();
    abrir();
}
