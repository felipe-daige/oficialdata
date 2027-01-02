import { partes } from "./estudio-ficha-partes.js";

// As categorias de risco da ficha por dentro: dívidas, processos, certidões, integridade e o que falta.
// O que a fonte não informou (null) fica de fora ou aparece como "Não Informado". Nunca vira "nada consta".
const selo = (estado, texto) => window.seloResultado({ estado, texto });
const mil = valor => Number(valor).toLocaleString("pt-BR", { style: "currency", currency: "BRL", notation: "compact", maximumFractionDigits: 1 });


// A escolha da pessoa sobrevive à atualização automática da ficha e zera ao trocar de ficha.
let memoria = {};
function escolhas(ctx) {
    const id = ctx.pessoa?.id ?? ctx.nome;
    if (memoria.id !== id || !memoria.lado) memoria = { id, lado: "total" };
    return memoria;
}

function ouvir(el, ctx, eventos) {
    const fim = new AbortController();
    el.addEventListener("click", evento => {
        const link = evento.target.closest("a[data-fr-url]");
        if (link && ctx.abrirResultado && !(evento.ctrlKey || evento.metaKey || evento.shiftKey)) {
            evento.preventDefault();
            return ctx.abrirResultado?.(link.getAttribute("href"), link);
        }
        const botao = evento.target.closest("button[data-fr-ir]");
        if (botao) return ctx.irPara?.(botao.dataset.frIr);
        eventos.click?.(evento);
    }, { signal: fim.signal });
    if (eventos.change) el.addEventListener("change", eventos.change, { signal: fim.signal });
    return () => fim.abort();
}

const vazio = texto => `<p class="frVazio">${texto}</p>`;

// O quadro é a entrada única de cada lista. A tela guarda os destinos usados ao gerar o HTML.
function assunto(chave, montar) {
    const mapas = new WeakMap();
    return {
        html(ctx) {
            const abre = Object.create(null);
            const grupo = (g, massa) => {
                abre[g.id] = origem => partes.abrirGrupo(ctx, g, origem, { massa, categoria: chave });
                return g.id;
            };
            const detalhe = item => {
                abre[item.id] = origem => partes.abrirItem(ctx, item, origem, null, chave);
                return item.id;
            };
            const { linhas, lista, corpo = "", ligar } = montar(ctx, { abre, grupo, detalhe });
            mapas.set(ctx, { abre, ligar });
            return partes.quadro(ctx, chave, linhas, lista) + (corpo && `<div class="fr frRisco">${corpo}</div>`);
        },
        ligar(el, ctx) {
            const { abre, ligar } = mapas.get(ctx) ?? {};
            const limpar = partes.ligar(el, ctx, { abre });
            const soltar = ligar?.(el);
            return () => { limpar?.(); soltar?.(); };
        },
    };
}

function botao(ctx, id, titulo, preco = "") {
    const { esc, icon } = ctx.pecas;
    return `<button type="button" class="odBotao frAbrir" data-fq-abre="${esc(id)}" aria-haspopup="dialog">
        ${esc(titulo)}${preco ? `<span class="odBotaoPreco">${esc(typeof preco === "number" ? ctx.pecas.dinheiro(preco) : preco)}</span>` : ""}${icon("arrow")}</button>`;
}

function painel(titulo, html, origem, selo) {
    const corpo = document.createElement("div");
    corpo.className = "fr fqPainel";
    corpo.innerHTML = html;
    window.EstudioGaveta.abrir({ titulo, selo, corpo, origem, tamanho: "menor" });
    return corpo;
}

function consulta(ctx, url, titulo = "Ver Consulta", principal = true) {
    return url && ctx.abrirResultado && { icone: "doc", titulo, principal, fazer: origem => ctx.abrirResultado?.(url, origem) };
}

function tarefa(ctx, titulo, descricao) {
    return ctx.tarefa && { id: "tarefa", icone: "tarefa", titulo: "Criar Tarefa", fazer: origem => ctx.tarefa?.({ titulo, descricao, origem }) };
}

const numero = n => n == null ? "Não Informado" : n.toLocaleString("pt-BR");
const plural = (n, um, varios) => `${numero(n)} ${n === 1 ? um : varios}`;
const registros = n => plural(n, "Registro", "Registros");
// A casca reserva "r:" para abrir o resultado de uma consulta já feita.
const fonteDe = linha => String(linha.id).replace(/^r:/, "");
const linhasDe = (ctx, chave) => ctx.quadros?.[chave] || [];
const juntar = valores => valores.filter(Boolean).join(", ");
const valorDe = (ctx, valor) => valor == null ? "Não Informado" : ctx.pecas.dinheiro(valor);

/* Dívidas e Protestos */
const mesAno = data => data ? data.split("-").reverse().join("/") : "Sem Data";
// Só entra no gráfico o que tem data. Uma dívida só não forma degrau.
function comData(dividas) {
    const somadas = dividas.itens.filter(x => x.soma);
    const fonte = x => x.fonte ?? x.origem;
    if (new Set(somadas.map(fonte)).size !== 1) return [];
    const datadas = dividas.itens.filter(x => x.data && x.valor != null && (x.soma || x.fora && fonte(x) === fonte(somadas[0])))
        .sort((a, b) => a.data.localeCompare(b.data));
    return datadas.filter(x => x.soma).length > 1 && datadas.some(x => x.soma && x.valor > 0) ? datadas : [];
}

function grafico(svg, dividas, marcada, esc) {
    const largura = svg.clientWidth;
    if (!largura) return;
    const itens = comData(dividas), altura = svg.clientHeight, base = altura - 24, topo = 26, fim = largura - 8;
    const total = itens.reduce((soma, x) => soma + (x.soma ? x.valor : 0), 0);
    const primeiro = Number(itens[0].data.slice(0, 4));
    const ultimo = Math.max(new Date().getFullYear(), Number(itens.at(-1).data.slice(0, 4))) + 1;
    const x = data => { const [ano, mes] = data.split("-"); return 8 + (Number(ano) + (mes - 1) / 12 - primeiro) / (ultimo - primeiro) * (largura - 16); };
    const y = valor => base - valor / total * (base - topo);
    let soma = 0, linha = "", faixa = "", pontos = "";
    for (const item of itens) {
        const px = x(item.data), antes = soma, on = String(item.id) === marcada;
        if (item.soma) soma += item.valor;
        linha += linha ? `H${px}V${y(soma)}` : `M${px} ${base}V${y(soma)}`;
        if (on && item.soma) faixa = `<rect class="frFaixa" x="${px}" y="${y(soma)}" width="${Math.max(0, fim - px)}" height="${y(antes) - y(soma)}"/>`;
        pontos += `<g data-fr-ponto="${esc(item.id).replaceAll('"', "&quot;")}"><circle class="frAlvo" cx="${px}" cy="${y(soma)}" r="14"/>
            <circle class="frPonto${item.soma ? "" : " fora"}${on ? " on" : ""}" cx="${px}" cy="${y(soma)}" r="${on ? 6.5 : 5}"/></g>`;
    }
    const passo = Math.ceil((ultimo - primeiro) / Math.max(1, Math.floor(largura / 56)));
    let anos = "";
    for (let ano = primeiro; ano < ultimo; ano += passo) anos += `<text x="${x(ano + "-01")}" y="${altura - 4}">${ano}</text>`;
    const inicio = x(itens[0].data), segundo = x(itens[1].data);
    const rotulo = itens[0].soma && segundo - inicio > 90 && fim - inicio > 190
        ? `<text class="frValor" x="${inicio + 2}" y="${y(itens[0].valor) - 11}">${esc(mil(itens[0].valor))}</text>` : "";
    svg.setAttribute("viewBox", `0 0 ${largura} ${altura}`);
    svg.innerHTML = `<path class="frBase" d="M0 ${base}H${largura}"/>${anos}<path class="frArea" d="${linha}H${fim}V${base}Z"/>${faixa}
        <path class="frDegrau" d="${linha}H${fim}"/>${pontos}${rotulo}<text class="frValor" x="${fim}" y="${y(total) - 11}" text-anchor="end">${esc(mil(total))}</text>`;
}

// O que cada fonte reúne e como se chama um registro dela.
const fontesDaDivida = {
    protestos: ["Protestos em Cartório", "Dívidas levadas a cartório.", "Protesto", "Protestos"],
    pgfn_devedores: ["Dívida com a União", "Impostos e contribuições cobrados pela Fazenda Nacional.", "Débito", "Débitos"],
    cadin_nacional: ["Pendências Federais", "Dívidas com a União, o FGTS e a Previdência.", "Pendência", "Pendências"],
    pge_sp_divida_ativa: ["Dívida com o Estado de SP", "Cobradas pelo Estado de São Paulo.", "Débito", "Débitos"],
    sefaz_sp_cadin: ["CADIN do Estado de SP", "Pendências com o Estado de São Paulo.", "Pendência", "Pendências"],
    sefaz_mg_cadin: ["CADIN de Minas Gerais", "Pendências com o Estado de Minas Gerais.", "Pendência", "Pendências"],
    pref_sp_cadin: ["CADIN da Prefeitura de SP", "Pendências com o município.", "Pendência", "Pendências"],
};
const limpar = texto => String(texto ?? "").replace(/^(?:R D Ativa|Receita da Dívida Ativa)\s*-\s*/i, "");

// O total só sai quando todo registro em aberto tem valor. Pago e repetido ficam de fora.
function resumoDaDivida(ctx, id, itens) {
    const [, , um, varios] = fontesDaDivida[id] ?? [null, null, "Registro", "Registros"];
    const abertos = itens.filter(x => !x.fora), pendencias = itens.reduce((n, x) => n + (x.valor == null && x.pendencias || 0), 0);
    const total = abertos.length && abertos.every(x => x.valor != null) ? abertos.reduce((n, x) => n + Math.round(x.valor * 100), 0) / 100 : null;
    const meses = itens.map(x => x.data).filter(Boolean).sort();
    const periodo = meses.length ? meses[0] === meses.at(-1) ? "em " + mesAno(meses[0]) : `de ${mesAno(meses[0])} a ${mesAno(meses.at(-1))}` : "";
    const quantos = pendencias ? plural(pendencias, "Pendência", "Pendências") : plural(itens.length, um, varios);
    return { um, total, quantos, principal: total != null ? ctx.pecas.dinheiro(total) : quantos,
        apoio: total != null ? juntar([quantos, periodo]) : juntar([periodo, "Valor não Informado"]) };
}

function linhaDaDivida(ctx, x, um, repete) {
    const { esc } = ctx.pecas, quando = x.dia || (x.data ? mesAno(x.data) : ""), nome = x.sem_nome ? "" : limpar(x.titulo);
    // Nome igual em todas as linhas não distingue nada: a data vira o título.
    const pelaData = !nome || repete && quando;
    const titulo = pelaData ? um + (quando ? " de " + quando : " sem Data") : nome;
    const situacao = x.fora ? "" : x.situacao;
    const apoio = juntar([pelaData ? nome : quando && "Desde " + quando, x.lugar, situacao]);
    const valor = x.valor == null && x.pendencias ? plural(x.pendencias, "Pendência", "Pendências") : x.valor == null ? "Sem Valor" : valorDe(ctx, x.valor);
    const marca = x.fora === "repetido" ? selo("in", "Pode Ser Repetido") : x.fora ? selo("in", x.situacao || "Pago") : "";
    return `<div class="fqLinha frDebito"><span class="fqTexto"><b>${esc(titulo)}</b>${apoio ? `<small>${esc(apoio)}</small>` : ""}${
        x.regularizar ? `<small><strong>Onde Regularizar</strong> ${esc(x.regularizar)}</small>` : ""}${marca}</span><b class="fqValor">${esc(valor)}</b></div>`;
}

const DIVIDAS_A_VISTA = 6;
// Uma gaveta para todas as fontes: o total, cada registro em uma linha e o que fazer.
function abrirDivida(ctx, { id, titulo, itens, temUniao }, origem) {
    const { esc, icon, dinheiro } = ctx.pecas, [, explica] = fontesDaDivida[id] ?? [], r = resumoDaDivida(ctx, id, itens);
    const ordem = x => x.dia ? x.dia.split("/").reverse().join("-") : x.data || "";
    const lista = [...itens].sort((a, b) => ordem(b).localeCompare(ordem(a)));
    const repete = lista.length > 1 && new Set(lista.map(x => x.titulo)).size === 1;
    const iguais = lista.length > 2 && lista[0].valor > 0 && lista.every(x => x.valor === lista[0].valor && !x.fora);
    const avisos = [iguais && `Todos de ${dinheiro(lista[0].valor)}. Podem ser parcelas da mesma dívida.`,
        id === "cadin_nacional" && (temUniao ? "Pode repetir o que já está em Dívida com a União. Não some os dois."
            : "Esta fonte não diz qual é o tributo. A Dívida com a União mostra.")].filter(Boolean);
    const url = itens.find(x => x.url)?.url, reabrir = () => abrirDivida(ctx, { id, titulo, itens, temUniao }, origem);
    const acoes = [
        id === "cadin_nacional" && !temUniao && ctx.consultar && ["dividas", "Consultar Dívida com a União", "Mostra o tributo de cada débito",
            b => ctx.consultar({ familia: "dividas", fonte: "pgfn_devedores", voltar: reabrir }, b)],
        ["pgfn_devedores", "cadin_nacional"].includes(id) && ctx.irPara && ["certidoes", "Ver Certidões", "A CND Federal mostra se está parcelada",
            () => { window.EstudioGaveta.fechar(); ctx.irPara("certidoes"); }],
        ctx.tarefa && ["tarefa", "Criar Tarefa", "Já vem com o total e as datas", b => ctx.tarefa({ titulo: "Conferir " + titulo, descricao: juntar([r.principal, r.apoio]), origem: b, voltar: reabrir })],
    ].filter(Boolean);
    const linhas = lista.map(x => linhaDaDivida(ctx, x, r.um, repete));
    const corpo = document.createElement("div");
    corpo.className = "fqPainel frDivida";
    corpo.innerHTML = `<section class="frTotal"><strong>${esc(r.principal)}</strong>${r.apoio ? `<span>${esc(r.apoio)}</span>` : ""}${explica ? `<small>${esc(explica)}</small>` : ""}</section>
        ${avisos.map(a => `<p class="frNota">${icon("atencao")}<span>${esc(a)}</span></p>`).join("")}
        <div class="fqCaixa">${linhas.slice(0, DIVIDAS_A_VISTA).join("")}${linhas.length > DIVIDAS_A_VISTA
            ? `<button type="button" class="fqLink" data-fr-mais>Ver Mais ${linhas.length - DIVIDAS_A_VISTA}<span class="fqIcone" aria-hidden="true">${icon("arrow")}</span></button>` : ""}</div>
        ${acoes.length ? `<div class="fqCaixa">${acoes.map(([categoria, nome, apoio], i) => `<button type="button" class="fqLinha" data-fr-acao="${i}">
            ${window.categoriasEstudio.icone(categoria)}<span class="fqTexto"><b>${esc(nome)}</b><small>${esc(apoio)}</small></span><span class="fqIcone" aria-hidden="true">${icon("arrow")}</span></button>`).join("")}</div>` : ""}`;
    corpo.onclick = evento => {
        const acao = evento.target.closest("[data-fr-acao]"), mais = evento.target.closest("[data-fr-mais]");
        if (acao) return acoes[acao.dataset.frAcao][3](acao);
        if (!mais) return;
        const antes = mais.previousElementSibling;
        mais.insertAdjacentHTML("beforebegin", linhas.slice(DIVIDAS_A_VISTA).join(""));
        mais.remove();
        antes.nextElementSibling.tabIndex = -1;
        antes.nextElementSibling.focus();
    };
    let pe;
    if (url && ctx.abrirResultado) {
        pe = document.createElement("div");
        pe.className = "fqPe";
        pe.innerHTML = `<button type="button" class="fqPrincipal">${icon("doc")}Ver Consulta Completa</button>`;
        pe.firstElementChild.onclick = e => ctx.abrirResultado(url, e.currentTarget, reabrir);
    }
    const logo = ctx.logo?.({ id, fonte: id }), marca = document.createElement("div");
    marca.innerHTML = logo || "";
    const dia = itens.find(x => x.consultado_em)?.consultado_em;
    window.EstudioGaveta.abrir({ tamanho: "menor", selo: marca.firstElementChild || "dividas", titulo, apoio: dia ? "Consultado em " + dia : "", corpo, pe, origem });
}

const dividas = assunto("dividas", (ctx, { abre }) => {
    const dados = ctx.leitura?.dividas;
    if (!dados) return {};
    const { esc, icon, dinheiro } = ctx.pecas;
    const origens = new Map();
    for (const x of dados.itens) {
        const chave = x.fonte || x.origem || "origem-ausente";
        if (!origens.has(chave)) origens.set(chave, []);
        origens.get(chave).push(x);
    }
    const linhas = linhasDe(ctx, "dividas").filter(x => !origens.has(fonteDe(x)));
    for (const [id, itens] of origens) {
        const titulo = fontesDaDivida[id]?.[0] || linhasDe(ctx, "dividas").find(x => fonteDe(x) === id)?.titulo || itens[0].origem || "Origem Não Informada";
        abre[id] = origem => abrirDivida(ctx, { id, titulo, itens, temUniao: origens.has("pgfn_devedores") }, origem);
        linhas.push({ id, fonte: id, titulo, tom: itens.some(x => !x.fora) ? "at" : "in", rotulo: resumoDaDivida(ctx, id, itens).principal, abre: id });
    }
    const efeitos = (dados.efeitos || []).map(x => `<li${x.bom ? ' class="bom"' : ""}>${icon(x.bom ? "check" : "atencao")}<span>${esc(x.texto)}</span>${
        x.categoria && ctx.irPara ? `<button type="button" class="odLink" data-fr-ir="${esc(x.categoria)}">${esc(window.categoriasEstudio.titulo(x.categoria))}</button>` : ""}</li>`).join("");
    const aviso = efeitos ? `<ul class="frMuda">${efeitos}</ul>` : "";
    const datadas = comData(dados);
    if (!datadas.length) return { linhas, corpo: aviso, ligar: el => ouvir(el, ctx, {}) };
    const parcial = dados.itens.some(x => x.soma && !datadas.includes(x));
    const total = datadas.reduce((soma, x) => soma + (x.soma ? x.valor : 0), 0);
    const corpo = aviso + `<details class="frCresceu"><summary>Ver Como Cresceu${icon("arrow")}</summary>
        <div class="frGrafico"><header><b>Como a Dívida Cresceu</b><small>Só em aberto${parcial ? " e com data" : ""}</small></header>
        <svg role="img" aria-label="${esc(`A dívida em aberto com data soma ${dinheiro(total)}, desde ${mesAno(datadas[0].data)}`)}"></svg>
        <output></output></div></details>`;
    return { linhas, corpo, ligar(el) {
        const svg = el.querySelector(".frGrafico svg");
        let atual = datadas[0];
        const pintar = () => {
            grafico(svg, dados, String(atual.id), esc);
            el.querySelector(".frGrafico output").textContent = juntar([mesAno(atual.data), atual.titulo, dinheiro(atual.valor), atual.situacao]);
        };
        const largura = new ResizeObserver(pintar);
        largura.observe(svg);
        const soltar = ouvir(el, ctx, { click(evento) {
            const ponto = evento.target.closest("[data-fr-ponto]");
            if (ponto) {
                atual = datadas.find(x => String(x.id) === ponto.dataset.frPonto);
                pintar();
            }
        } });
        return () => { largura.disconnect(); soltar(); };
    } };
});

/* Processos */
const MAPA = { RR: [1, 3], AP: [1, 5], AM: [2, 2], PA: [2, 3], MA: [2, 4], CE: [2, 5], RN: [2, 6], AC: [3, 1], RO: [3, 2], TO: [3, 3], PI: [3, 4], PB: [3, 5], PE: [3, 6],
    MT: [4, 2], GO: [4, 3], BA: [4, 4], SE: [4, 5], AL: [4, 6], MS: [5, 2], DF: [5, 3], MG: [5, 4], ES: [5, 5], SP: [6, 3], RJ: [6, 4], PR: [7, 3], SC: [7, 4], RS: [8, 3] };

function palavrasLado(ctx) {
    const feminino = ctx.pj ? true : ctx.feminino;
    return feminino == null ? { re: "Parte Ré", autora: "Parte Autora" } : feminino ? { re: "Ré", autora: "Autora" } : { re: "Réu", autora: "Autor" };
}

function semLado(t) {
    return t.sem_lado ?? Math.max(0, (t.total ?? 0) - (t.re ?? 0) - (t.autora ?? 0));
}

function apoioLado(t, nomes) {
    return juntar([t.re && `${nomes.re} em ${numero(t.re)}`, t.autora && `${nomes.autora} em ${numero(t.autora)}`,
        semLado(t) && `${numero(semLado(t))} Sem Lado Informado`]);
}

function justica(t) {
    const sigla = juntar([t.chave, t.nome]).toLowerCase().split(/[^a-z0-9]+/);
    if (sigla.some(s => /^tj[a-z]{2,3}$/.test(s))) return "Justiça Estadual";
    if (sigla.some(s => /^trf\d+$/.test(s))) return "Justiça Federal";
    if (sigla.some(s => /^(trt\d+|tst)$/.test(s))) return "Justiça do Trabalho";
    return "Outros Tribunais";
}

// A Justiça que tem uma marca só leva a marca dela, mesmo reunindo vários tribunais.
const LOGO_JUSTICA = { "Justiça Federal": "justica-federal.svg", "Justiça do Trabalho": "justica-trabalho.svg" };

function abrirProcessos(ctx, titulo, recorte, origem, voltar) {
    window.processoGaveta.abrirLista({
        titulo, recorte, origem, voltar, tipo: ctx.pj ? "PJ" : "PF", nomes: palavrasLado(ctx),
        pessoa: { id: ctx.pessoa.id, nome: ctx.nome, documento: ctx.pessoa.documento },
        buscar: ctx.buscarProcessos, logo: item => ctx.logo({ fonte: item.fonte }),
        verConsulta: ctx.abrirResultado, tarefa: ctx.tarefa,
        depois: { html: () => partes.falta(ctx, "processos"), tocar: (botao, voltar) => ctx.completarAssunto("processos", botao, voltar) },
    });
}

function linhaTribunal(ctx, t, lado) {
    const { esc, icon } = ctx.pecas, apoio = apoioLado(t, palavrasLado(ctx));
    const corpo = `<span><b>${esc(t.nome)}</b><small>${esc(apoio)}</small></span><b>${esc(numero(t[lado] ?? 0))}</b>`;
    if (t.total) return `<button type="button" class="frTribunal pgTribunal" data-pg-fonte="${esc(t.chave)}" aria-haspopup="dialog">${corpo}${icon("arrow")}</button>`;
    return t.url ? `<a class="frTribunal" href="${esc(t.url)}" data-fr-url>${corpo}${icon("arrow")}</a>` : `<div class="frTribunal">${corpo}</div>`;
}

function telaProcessos(ctx) {
    const { esc, icon } = ctx.pecas, p = ctx.leitura.processos, estado = escolhas(ctx), { lado } = estado, nomes = palavrasLado(ctx);
    const uf = u => p.ufs?.[u] || { estado: "nao" };
    const siglas = Object.keys(MAPA), peso = { tem: 3, sem: 2, nada: 1, nao: 0 };
    estado.uf ??= [...siglas].sort((a, b) => peso[uf(b).estado] - peso[uf(a).estado] || (uf(b).total || 0) - (uf(a).total || 0))[0];
    const atual = uf(estado.uf), n = atual[lado] || 0;
    const dito = u => { const x = uf(u); return x.estado === "tem" ? plural(x[lado] ?? 0, "processo", "processos") : { nada: "nada consta", sem: "sem resposta", nao: "não consultado" }[x.estado]; };
    const filtros = [["total", "Todos"], ["re", nomes.re], ["autora", nomes.autora], ["ativos", "Ativos"]]
        .map(([k, t]) => `<button type="button" class="odPilula" data-fr-lado="${k}" aria-pressed="${k === lado}">${esc(t)} <span class="num">${esc(numero(p[k] ?? 0))}</span></button>`).join("");
    const quadros = siglas.map(u => {
        const x = uf(u), conta = x[lado] || 0;
        return `<button type="button" class="frUf" data-fr-uf="${u}" data-estado="${esc(x.estado)}" ${x.estado === "tem" ? `data-peso="${conta > 7 ? "muito" : conta ? "algum" : "zero"}"` : ""}
            style="grid-area:${MAPA[u].join("/")}" aria-pressed="${u === estado.uf}" aria-label="${u}, ${esc(dito(u))}">${x.estado === "tem" ? `<b>${conta > 999 ? "999+" : esc(conta)}</b>` : ""}${u}</button>`;
    }).join("");
    const quando = atual.consultado_em ? " em " + esc(atual.consultado_em) : "";
    const consultar = texto => !ctx.consultar ? "" : `<button type="button" class="odBotao principal" data-fr-consultar="${estado.uf}">${icon("busca")}${texto}</button>`;
    const painel = {
        tem: () => (atual.tribunais || []).filter(t => t[lado] || !t.total).map(t => linhaTribunal(ctx, t, lado)).join("") + (quando ? `<p class="apoio">Consultado${quando}.</p>` : ""),
        nada: () => `<p>Tribunal consultado${quando}, sem processo no ${ctx.pj ? "CNPJ" : "CPF"}.</p>`,
        sem: () => `${(atual.tribunais || []).filter(t => t.url).map(t => linhaTribunal(ctx, t, lado)).join("")}<p>Um tribunal não respondeu${quando}.</p><p>${consultar("Tentar de Novo")}</p>`,
        nao: () => `<p>Ninguém consultou este estado ainda.</p><p>${consultar("Consultar " + estado.uf)}</p>`,
    }[atual.estado]();
    const marca = {
        tem: () => selo(n && lado === "re" ? "at" : "achou", atual.total ? plural(n, "Processo", "Processos") : "Total Não Informado"),
        nada: () => selo("ok", "Nada Consta"), sem: () => selo("nao", "Sem Resposta"), nao: () => selo("falta", "Não Consultado") }[atual.estado]();
    const faltam = siglas.filter(u => uf(u).estado === "nao").length;
    const nacionais = p.sem_uf || [];
    return `<div class="frFiltros" role="group" aria-label="Filtrar Processos">${filtros}</div>
        <div class="frProcessos"><div class="frMapa" role="group" aria-label="Processos por estado">${quadros}</div>
        <div class="frLado"><section class="frPainel" aria-live="polite"><header><b>${estado.uf}</b>${marca}</header>${painel}</section>
        ${nacionais.length ? `<section class="frPainel"><header><b>Tribunais sem Estado</b></header>${nacionais.map(t => linhaTribunal(ctx, t, lado)).join("")}</section>` : ""}
        </div>
        <ul class="frLegenda"><li data-estado="tem">Tem Processo</li><li data-estado="nada">Nada Consta</li><li data-estado="sem">Sem Resposta</li><li data-estado="nao">Não Consultado${faltam ? ", " + plural(faltam, "Estado", "Estados") : ""}</li></ul></div>`;
}

const processos = assunto("processos", (ctx, { abre, grupo }) => {
    const p = ctx.leitura?.processos;
    if (!p) return {};
    const nomes = palavrasLado(ctx), justicas = new Map();
    const incluir = (t, uf, estado) => {
        const nome = justica(t);
        if (!justicas.has(nome)) justicas.set(nome, []);
        justicas.get(nome).push({ ...t, uf, estado, sem_lado: semLado(t) });
    };
    for (const [uf, x] of Object.entries(p.ufs || {})) {
        for (const t of x.tribunais || []) incluir(t, uf, x.estado);
    }
    for (const t of p.sem_uf || []) incluir(t);
    const linhas = [];
    for (const [titulo, tribunais] of justicas) {
        const id = "justica-" + linhas.length;
        const total = tribunais.reduce((n, t) => n + (t.total ?? 0), 0);
        const fontes = linhasDe(ctx, "processos").filter(x => tribunais.some(t => t.chave === fonteDe(x)));
        const consultas = ctx.abrirFonte ? linhasDe(ctx, "processos").filter(x => x.abre && justica({ chave: fonteDe(x), nome: x.orgao }) === titulo) : [];
        const sem = tribunais.some(t => t.estado === "sem") || fontes.some(x => x.tom === "nao");
        const achou = tribunais.some(t => t.estado === "tem");
        const limpo = tribunais.every(t => t.estado === "nada" || fontes.some(x => fonteDe(x) === t.chave && x.tom === "ok"));
        const re = tribunais.reduce((n, t) => n + (t.re ?? 0), 0);
        const tom = re ? "at" : total || achou ? "in" : sem || !limpo ? "nao" : "ok";
        const rotulo = re ? `${nomes.re} em ${numero(re)}` : total ? (total > 9999 ? numero(total) : plural(total, "Processo", "Processos")) : achou ? "Total Não Informado"
            : sem ? "Sem Resposta" : limpo ? "Sem Processos" : "Não Informado";
        if (total) abre[id] = origem => abrirProcessos(ctx, titulo, { fontes: tribunais.map(t => t.chave) }, origem);
        // Sem processo, a linha mostra cada consulta feita, por tribunal e grau.
        else if (consultas.length > 1) grupo({ id, titulo, itens: consultas.map(x => ({ ...x, apoio: x.orgao, selo: [x.tom, x.rotulo],
            fazer: (origem, voltar) => ctx.abrirFonte(x.id, origem, voltar, "processos") })) });
        else if (consultas.length) abre[id] = origem => ctx.abrirFonte(consultas[0].id, origem, null, "processos");
        else if (tribunais.length === 1 && tribunais[0].url && ctx.abrirResultado) abre[id] = origem => ctx.abrirResultado?.(tribunais[0].url, origem);
        linhas.push({ id, titulo, tom, rotulo, abre: abre[id] && id, ...(re && { sub: numero(total) + " no Total" }),
            ...(LOGO_JUSTICA[titulo] ? { logo: "/images/orgaos/" + LOGO_JUSTICA[titulo] } : tribunais.length === 1 && { fonte: tribunais[0].chave, url: tribunais[0].url }) });
    }
    const { esc, icon, dinheiro } = ctx.pecas;
    const lados = [["re", "Como " + nomes.re], ["autora", "Como " + nomes.autora], ["sem_lado", "Lado Não Informado"]]
        .filter(([lado]) => lado === "sem_lado" ? semLado(p) : p[lado]).map(([lado, titulo]) => {
            const id = "lado-" + lado;
            abre[id] = origem => abrirProcessos(ctx, titulo, { lado }, origem);
            return `<button type="button" class="fqLinha" data-fq-abre="${id}" aria-haspopup="dialog">${ctx.pecas.iconeCategoria({ re: "processos", autora: "pessoa" }[lado] ?? "doc")}
                <span class="fqTexto"><b>${esc(titulo)}</b></span><b class="fqValor">${esc(numero(lado === "sem_lado" ? semLado(p) : p[lado]))}</b><span class="fqIcone">${icon("arrow")}</span></button>`;
        });
    const resumo = lados.length ? `<div class="fqCaixa">${lados.join("")}</div>` : "";
    const valor = p.valor_re_ativos == null ? "" : `<p>Causas em andamento como ${esc(nomes.re.toLowerCase())} somam ${esc(dinheiro(p.valor_re_ativos))}.</p>`;
    abre.mapa = (origem, retorno) => {
        const el = painel("Processos por Estado", telaProcessos(ctx), origem, "processos");
        if (retorno) {
            el.parentElement.scrollTop = retorno.y;
            el.querySelector(retorno.seletor)?.focus({ preventScroll: true });
        }
        el.dataset.frProcessos = "";
        ouvir(el, ctx, { click(evento) {
            const botao = evento.target.closest("button");
            if (!botao) return;
            const { frLado, frUf, frConsultar } = botao.dataset;
            if (botao.dataset.pgFonte) {
                const fonte = botao.dataset.pgFonte, lado = escolhas(ctx).lado;
                const anterior = { y: el.parentElement.scrollTop, seletor: `[data-pg-fonte="${CSS.escape(fonte)}"]` };
                const recorte = { fontes: [fonte] };
                if (lado === "ativos") recorte.filtro = "ativos";
                else if (lado !== "total") recorte.lado = lado;
                return abrirProcessos(ctx, botao.querySelector("b").textContent, recorte, botao, () => abre.mapa(origem, anterior));
            }
            if (frConsultar) return ctx.consultar?.({ familia: "processos", uf: frConsultar }, botao);
            if (frLado) escolhas(ctx).lado = frLado;
            else if (frUf) escolhas(ctx).uf = frUf;
            else return;
            el.innerHTML = telaProcessos(ctx);
            el.querySelector(frLado ? `[data-fr-lado="${frLado}"]` : `[data-fr-uf="${frUf}"]`).focus({ preventScroll: true });
        } });
    };
    return { linhas: linhas.length ? linhas : undefined, lista: resumo, corpo: valor + botao(ctx, "mapa", "Ver no Mapa") };
});

/* Certidões */
// A situação distingue a positiva da negativa que só está perto de vencer.
function grupoCertidao(c) {
    if (c.situacao === "positiva") return "positivas";
    if (c.situacao === "vencida") return "vencidas";
    if (c.situacao === "sem_resposta") return "sem";
    if (c.situacao === "emissao") return "emissao";
    if (["vence_logo", "em_dia"].includes(c.situacao)) return "dia";
    if (c.estado === "vai") return "emissao";
    if (c.estado === "nao") return "sem";
    if (c.estado === "at" && !/negativ|\bregular\b|sem d[eé]bito/i.test(c.rotulo || "")) return "positivas";
    if (c.dias < 0) return "vencidas";
    return ["at", "ok"].includes(c.estado) ? "dia" : "sem";
}

// Na lista da categoria o nome sai sem o que o título da tela já diz. O tribunal vai para o apoio, com a data.
function nomeCurto(ctx, c) {
    const [titulo, orgao] = ctx.nomeCurto?.(c) ?? [c.titulo, ""];
    const data = c.dias === 0 ? "Vence Hoje" : c.valida_ate ? (c.dias < 0 ? "Venceu " : "Vence ") + c.valida_ate : c.emitida_em && "Emitida " + c.emitida_em;
    const tribunal = /^(TJ|TR[FT]|ST[FJ]|TST)/.test(orgao) && orgao;
    return { titulo, apoio: juntar([tribunal, tribunal ? data?.replace("Emitida ", "") : data]) || c.orgao };
}

function itemCertidao(ctx, c, tipo, tom) {
    const { chave: fonte, uf, municipio } = c;
    const validade = c.dias === 0 ? "Vence Hoje" : c.valida_ate && (c.dias < 0 ? "Venceu em " : "Vence em ") + c.valida_ate;
    const acoes = [];
    if (c.pdf && ctx.abrirResultado) acoes.push({ id: "pdf", icone: "download", titulo: "Abrir Certidão", principal: true, fazer: origem => ctx.abrirResultado?.(c.pdf, origem) });
    if (c.url) acoes.push(consulta(ctx, c.url, "Ver Consulta", !c.pdf));
    if (tipo !== "emissao" && fonte && ctx.consultar) acoes.push({
        id: "renovar", titulo: tipo === "sem" ? "Tentar de Novo" : "Consultar de Novo", icone: "renovar", principal: !c.pdf && (tipo === "vencidas" || tipo === "sem"),
        preco: ctx.precoDe?.([fonte]),
        fazer: origem => ctx.consultar?.({ familia: "certidoes", fonte, ...(uf && { uf }), ...(municipio && { municipio }) }, origem),
    });
    if (tipo === "positivas" && /^cnd_federal/.test(fonte) && ctx.leitura.dividas?.uniao > 0 && ctx.irPara)
        acoes.push({ id: "divida", icone: "busca", titulo: "Ver a Dívida", fazer: () => { window.EstudioGaveta.fechar(); ctx.irPara?.("dividas"); } });
    return { id: c.id, chave: fonte, titulo: c.titulo, apoio: juntar([c.orgao, validade || c.emitida_em]),
        curto: nomeCurto(ctx, c),
        selo: [tom === "in" ? "ok" : tom, c.rotulo], dados: [["Órgão", c.orgao], ["Resultado", c.rotulo], ["Emissão", c.emitida_em], ["Validade", c.valida_ate]], acoes: acoes.filter(Boolean) };
}

// Até esta conta a situação aparece inteira. Acima dela, mostra as primeiras e o resto fica em Ver Todas.
const CABEM = { positivas: 6, outras: 4 };

const certidoes = assunto("certidoes", (ctx, { grupo, detalhe, abre }) => {
    const lista = ctx.leitura?.certidoes;
    if (!lista?.length) return {};
    const secoes = [];
    const grupos = [
        ["positivas", "Positivas", "at"], ["vencidas", "Vencidas", "in"], ["emissao", "Em Emissão", "in"],
        ["sem", "Sem Resposta", "nao"], ["dia", "Em Dia", "ok"],
    ];
    for (const [id, titulo, tom] of grupos) {
        const itens = lista.filter(c => grupoCertidao(c) === id).map(c => itemCertidao(ctx, c, id, tom));
        if (!itens.length) continue;
        let massa, pe = "";
        // A consulta em lote recebe uma entrada por fonte. A região exata pode ser repetida na ação individual.
        if (id === "vencidas" && ctx.consultarVarias && itens.every(i => i.chave)) {
            const chaves = selecao => [...new Set(selecao.map(i => i.chave))];
            massa = { icone: "renovar", titulo: "Consultar de Novo", preco: selecao => ctx.precoDe?.(chaves(selecao)),
                fazer: (selecao, origem) => ctx.consultarVarias?.(chaves(selecao), origem) };
            abre.renovar = origem => massa.fazer(itens, origem);
            pe = `<div class="fr frRisco">${botao(ctx, "renovar", itens.length === 1 ? "Consultar de Novo a Vencida" : "Consultar de Novo as Vencidas", massa.preco(itens))}</div>`;
        }
        const cabem = CABEM[id] ?? CABEM.outras, sobra = itens.length > cabem;
        const vistos = itens.slice(0, sobra ? cabem - 1 : cabem).map((item, i) => ({ ...item, id: `${id}-${i}` }));
        vistos.forEach(detalhe);
        secoes.push({ titulo, total: numero(itens.length), itens: vistos, pe, todas: sobra && grupo({ id, titulo, tom, itens }, massa) });
    }
    return { linhas: [], lista: partes.secoes(ctx, "certidoes", secoes) };
});

/* Integridade */
const integridade = assunto("integridade", (ctx, { detalhe }) => {
    const { esc, icon } = ctx.pecas, dados = ctx.leitura?.integridade;
    if (!dados) return {};
    const linhas = (dados.listas || []).map((x, i) => {
        const id = "lista-" + i, tom = x.estado === "at" ? "at" : x.estado === "ok" ? "ok" : "nao";
        const item = { id, titulo: x.nome, apoio: x.orgao, selo: [tom, x.rotulo], dados: [["Órgão", x.orgao], ["Consultado em", x.data], ["Resultado", x.rotulo]],
            acoes: [consulta(ctx, x.url)].filter(Boolean) };
        return { id, url: x.url, titulo: x.nome, tom, rotulo: x.rotulo, abre: detalhe(item) };
    });
    const faltam = (dados.empresas || []).filter(x => !x.verificada), mostra = faltam.slice(0, 3);
    const empresas = !faltam.length ? "" : `<section class="frEmpresas"><header>${window.categoriasEstudio.icone("vinculos")}<span><b>${faltam.length === 1 ? "1 Empresa Ligada Ainda Não Foi Verificada" : faltam.length + " Empresas Ligadas Ainda Não Foram Verificadas"}</b>
        <small>Uma punição pode estar no CNPJ.</small></span></header><ul>${mostra.map(x => `<li><span><b>${esc(x.nome)}</b>${x.documento ? `<small>${esc(FichaMascaras.formatar("documento", x.documento))}</small>` : ""}</span>
        ${x.perfil ? `<button type="button" class="odBotao" data-fr-empresa="${esc(x.perfil)}" aria-label="Verificar ${esc(x.nome)}">${icon("busca")}Verificar</button>` : `<button type="button" class="odBotao" data-fr-ir="vinculos">Ver Vínculos</button>`}</li>`).join("")}</ul>
        ${faltam.length > 3 ? `<button type="button" class="odLink" data-fr-ir="vinculos">Mais ${faltam.length - 3} em Vínculos</button>` : ""}</section>`;
    return { linhas, corpo: empresas, ligar: el => ouvir(el, ctx, { click(evento) {
        const botao = evento.target.closest("[data-fr-empresa]");
        if (botao) ctx.abrirPerfil?.(botao.dataset.frEmpresa);
    } }) };
});

/* Falta Consultar */
const usoCota = f => f.custo.tipo === "cota" ? f.custo.valor || 1 : 0;
const ATALHOS = { gratis: ["Só Grátis", ["gratis"]], cota: ["Na Cota", ["gratis", "cota"]], tudo: ["Tudo", ["gratis", "cota", "preco"]], nenhuma: ["Nenhuma", []] };
// "Na Cota" para onde a cota do dia acaba: o resto sairia pago.
function doAtalho({ faltas, cota }, nome) {
    let livre = cota && nome === "cota" ? cota.total - cota.usadas : Infinity;
    return faltas.filter(f => ATALHOS[nome][1].includes(f.custo.tipo) && (!usoCota(f) || (livre -= usoCota(f)) >= 0)).map(f => f.chave);
}
// A tela de completar e os quadros compartilham as mesmas fontes escolhidas.
function marcadas(ctx) {
    return ctx.marcadas ??= new Set(doAtalho(ctx, "cota"));
}

function contaFaltas(ctx) {
    const { esc, icon, dinheiro } = ctx.pecas, marca = marcadas(ctx), escolhidas = ctx.faltas.filter(f => marca.has(f.chave));
    const pagas = escolhidas.filter(f => f.custo.tipo === "preco"), semPreco = pagas.some(f => f.custo.valor == null);
    const total = pagas.reduce((soma, f) => soma + (f.custo.valor || 0), 0), usa = escolhidas.reduce((soma, f) => soma + usoCota(f), 0);
    const preco = ctx.precoDe ? ctx.precoDe([...marca]) : total ? dinheiro(total) + (semPreco ? " ou mais" : "") : semPreco ? "Preço na Próxima Etapa" : "";
    const { cota } = ctx, sobra = cota && cota.total - cota.usadas - usa;
    const barra = cota?.total > 0 ? `<span class="frBarra" aria-hidden="true"><i style="width:${Math.min(100, cota.usadas / cota.total * 100)}%"></i><i style="width:${Math.min(100, usa / cota.total * 100)}%"></i></span>
        <span>${!usa ? `Não usa a cota, sobram ${Math.max(0, sobra)} hoje` : sobra < 0 ? `Usa ${usa} da cota, passa em ${-sobra}. O preço aparece antes de consultar` : `Usa ${usa} da cota, sobram ${sobra} hoje`}</span>` : "";
    return `<div class="frCota">${barra}</div><button type="button" class="odBotao principal" data-fr-consultar ${marca.size ? "" : "disabled"}>${icon("busca")}<span>${marca.size ? "Consultar " + marca.size : "Escolha as Consultas"}</span>${preco ? `<span class="odBotaoPreco">${esc(preco)}</span>` : ""}</button>`;
}

function seloCusto(ctx, { tipo, valor }) {
    if (tipo === "gratis") return selo("ok", "Grátis");
    if (tipo === "cota") return window.seloConsumo(ctx.cota ? { tipo, usado: ctx.cota.usadas, limite: ctx.cota.total, peso: valor || 1 } : { tipo }, { curto: true, periodo: false });
    return valor == null ? selo("nao", "Ver Preço") : window.seloConsumo({ tipo: "pago", valor });
}

const falta = {
    // O cabeçalho da categoria usa esta frase, porque ela depende do catálogo e não de `leitura`.
    resposta(ctx) {
        const n = ctx.faltas?.filter(f => f.prioridade).length;
        return n ? (n === 1 ? "Uma resposta ainda pode mudar a conclusão." : `${n} respostas ainda podem mudar a conclusão.`)
            : ctx.faltas?.length ? "O principal já foi consultado." : ctx.restritas?.length ? "Só restam consultas que pedem acesso." : "Tudo consultado.";
    },
    html(ctx) {
        const restritas = ctx.restritas || [];
        if (!ctx.faltas?.length && !restritas.length) return `<div class="fr">${vazio("Não há consulta pendente nesta ficha.")}</div>`;
        const { esc } = ctx.pecas, marca = marcadas(ctx);
        // Dentro da categoria vem primeiro o que pode mudar a conclusão (a lista já chega nessa ordem).
        const cabeca = (chave, itens) => {
            const titulo = `${window.categoriasEstudio.icone(chave)}<span><h3>${window.categoriasEstudio.titulo(chave)}</h3><small data-fr-quantas>${itens.length ? "" : "Só com Acesso"}</small></span>`;
            return itens.length ? `<label class="frFalta frCabeca"><input type="checkbox" class="odMarca" data-fr-grupo="${chave}">
            ${titulo}</label>` : `<div class="frFalta frCabeca"><span></span>${titulo}</div>`;
        };
        // A restrita fica no mesmo desenho: o cadeado no lugar do círculo e Pedir no lugar do preço.
        const logoDe = f => ctx.logo?.(f) || ctx.pecas.iconeCategoria(f.categoria);
        const fechada = f => `<div class="frFalta odLinhaRestrita odLinhaPedir"><span class="odCadeado" role="img" aria-label="Restrita">${ctx.pecas.icon("cadeado")}</span>${logoDe(f)}
            <span><b>${esc(f.pergunta)}</b><small>${esc(f.fonte)}</small></span>${window.acessoRestrito(f.oferta)}</div>`;
        const grupo = (chave, itens, fechadas) => itens.length || fechadas.length ? `<section class="frGrupo">${cabeca(chave, itens)}${itens.map(f => `<label class="frFalta"><input type="checkbox" class="odMarca" data-fr-falta="${esc(f.chave)}" ${marca.has(f.chave) ? "checked" : ""}>${logoDe(f)}
            <span><b>${esc(f.pergunta)}</b><small>${esc(f.fonte)}</small></span>${seloCusto(ctx, f.custo)}</label>`).join("")}${fechadas.map(fechada).join("")}</section>` : "";
        const escolher = ctx.faltas?.length ? `<div class="frEscolher"><div class="frFiltros" role="group" aria-label="Seleção rápida">${Object.entries(ATALHOS).map(([k, [t]]) => `<button type="button" class="odPilula" data-fr-atalho="${k}">${t}</button>`).join("")}</div>
            <div class="frConta" aria-live="polite">${contaFaltas(ctx)}</div></div>` : "";
        return `<div class="fr">${escolher}
            ${window.categoriasEstudio.ordem.map(chave => grupo(chave, (ctx.faltas || []).filter(f => f.categoria === chave), restritas.filter(f => f.categoria === chave))).join("")}</div>`;
    },
    ligar(el, ctx) {
        if (!ctx.faltas?.length) return () => {};
        const doGrupo = chave => ctx.faltas.filter(f => f.categoria === chave).map(f => f.chave);
        // O pingo sai do que foi tocado e cai no Consultar que está à vista: o da tela ou o da barra do celular.
        const mudar = (origem, escolha) => {
            const antes = marcadas(ctx).size;
            ctx.marcadas = new Set(escolha);
            for (const botao of el.closest("#pfV4")?.querySelectorAll("[data-fq-marca]") ?? []) {
                botao.setAttribute("aria-pressed", String(ctx.marcadas.has(botao.dataset.fqMarca)));
            }
            conta();
            movimentoEstudio.voar(origem, [el.querySelector("[data-fr-consultar]"), ctx.botaoPrincipal?.()].find(b => b?.checkVisibility()), marcadas(ctx).size - antes);
        };
        const conta = () => {
            const marca = marcadas(ctx);
            el.querySelector(".frConta").innerHTML = contaFaltas(ctx);
            const mudaram = [...el.querySelectorAll("[data-fr-falta]")].filter(c => c.checked !== marca.has(c.dataset.frFalta));
            for (const caixa of mudaram) caixa.checked = !caixa.checked;
            movimentoEstudio.onda(mudaram);
            movimentoEstudio.correr(el.querySelector(".frConta"));
            for (const todas of el.querySelectorAll("[data-fr-grupo]")) {
                const itens = doGrupo(todas.dataset.frGrupo), n = itens.filter(k => marca.has(k)).length;
                todas.checked = n === itens.length;
                todas.indeterminate = n > 0 && !todas.checked;
                todas.parentElement.querySelector("[data-fr-quantas]").textContent = `${n} de ${itens.length} ${itens.length === 1 ? "Marcada" : "Marcadas"}`;
            }
            // Sem consulta de um tipo, dois atalhos dão a mesma escolha: só o primeiro acende.
            const igual = k => { const alvo = doAtalho(ctx, k); return alvo.length === marca.size && alvo.every(c => marca.has(c)); };
            ctx.aoEscolher?.();
            const ativo = marca.size ? Object.keys(ATALHOS).find(igual) : "nenhuma";
            for (const botao of el.querySelectorAll("[data-fr-atalho]")) botao.setAttribute("aria-pressed", botao.dataset.frAtalho === ativo);
        };
        conta();
        // A casca só liga esta tela uma vez. Na volta, traz as escolhas que mudaram nos assuntos e na busca.
        const painel = el.closest("#pfFaltaPainel");
        const visibilidade = painel && new MutationObserver(() => { if (!painel.hidden) conta(); });
        visibilidade?.observe(painel, { attributes: true, attributeFilter: ["hidden"] });
        const soltar = ouvir(el, ctx, {
            click(evento) {
                const atalho = evento.target.closest("[data-fr-atalho]"), consultar = evento.target.closest("[data-fr-consultar]");
                if (atalho) mudar(atalho, doAtalho(ctx, atalho.dataset.frAtalho));
                else if (consultar) ctx.consultarVarias?.([...marcadas(ctx)], consultar.checkVisibility() ? consultar : ctx.botaoPrincipal?.());
            },
            change({ target }) {
                const chaves = target.dataset.frGrupo ? doGrupo(target.dataset.frGrupo) : target.dataset.frFalta ? [target.dataset.frFalta] : [];
                if (!chaves.length) return;
                const resto = [...marcadas(ctx)].filter(k => !chaves.includes(k));
                mudar(target, target.checked ? [...resto, ...chaves] : resto);
            },
        });
        return () => { visibilidade?.disconnect(); soltar(); };
    },
};

export { abrirProcessos, plural, valorDe };
export const fichaRisco = { dividas, processos, certidoes, integridade, falta };
