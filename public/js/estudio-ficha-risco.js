import { partes } from "./estudio-ficha-partes.js";

// As categorias de risco da ficha por dentro: dívidas, crédito, processos, certidões, integridade e o que falta.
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
const dividas = assunto("dividas", (ctx, { grupo }) => {
    const dados = ctx.leitura?.dividas;
    if (!dados) return {};
    const { esc, icon, dinheiro } = ctx.pecas;
    const origens = new Map();
    for (const x of dados.itens) {
        const chave = x.fonte || x.origem || "origem-ausente";
        if (!origens.has(chave)) origens.set(chave, []);
        const situacao = x.situacao || (x.fora === "pago" ? "Pago" : "Não Informada");
        const valor = valorDe(ctx, x.valor);
        origens.get(chave).push({
            id: x.id, titulo: x.titulo, apoio: juntar([x.origem, mesAno(x.data)]), valor,
            selo: x.fora === "repetido" ? ["in", "Pode Ser Repetido"] : [x.fora ? "in" : "at", situacao],
            dados: [["Origem", x.origem], ["Data", mesAno(x.data)], ["Situação", situacao], ["Valor", valor]],
            acoes: [consulta(ctx, x.url), tarefa(ctx, "Conferir " + x.titulo, juntar([x.origem, mesAno(x.data), valor]))].filter(Boolean),
        });
    }
    const titulos = { pgfn_devedores: "Dívida com a União", pge_sp_divida_ativa: "Dívida com o Estado de SP", protestos: "Protestos" };
    const linhas = linhasDe(ctx, "dividas").filter(x => !origens.has(fonteDe(x)));
    for (const [id, itens] of origens) {
        const titulo = titulos[id] || linhasDe(ctx, "dividas").find(x => fonteDe(x) === id)?.titulo
            || itens[0].dados[0][1] || "Origem Não Informada";
        const tom = itens.some(x => x.selo[0] === "at") ? "at" : "in";
        linhas.push({ id, fonte: id, titulo, tom, rotulo: itens.length === 1 && itens[0].valor !== "Não Informado" ? itens[0].valor : registros(itens.length),
            abre: grupo({ id, titulo, tom, itens }) });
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

/* Crédito e Renda */
// O limite usual de 30% é regra de aluguel e parcela de pessoa. Não vale para faturamento de empresa.
const testaRenda = ctx => !ctx.pj && ctx.leitura.credito.renda >= 4;
function faixaTeste(renda) {
    const passo = renda >= 4000 ? 50 : renda >= 100 ? 10 : 1, corta = fracao => Math.max(passo, Math.floor(renda * fracao / passo) * passo);
    return { passo, minimo: corta(.05), maximo: corta(.75), inicial: corta(.3) };
}
const nomeFaixa = faixa => String(faixa || "").replace(/^score\s+/i, "");

function testes(ctx, valor) {
    const { esc, icon, dinheiro } = ctx.pecas, c = ctx.leitura.credito;
    const parte = valor / c.renda, cabe = parte <= .3, sem = c.negativacoes == null;
    const linhas = [
        [cabe ? "ok" : "at", `${Math.ceil(parte * 100 - 1e-9)}% da Renda`, "Limite usual: 30%"],
        c.score == null ? ["nao", "Score", "Não Informado"] : [c.atencao ? "at" : "ok", "Score " + c.score, nomeFaixa(c.faixa)],
        sem ? ["nao", "Negativação", "Não Informada"] : c.negativacoes ? ["at", plural(c.negativacoes, "Negativação", "Negativações"), c.negativado == null ? "" : dinheiro(c.negativado)] : ["ok", "Sem Negativação", "Nada Consta"],
    ];
    const e = itens => new Intl.ListFormat("pt-BR").format(itens);
    const contra = [c.score != null && c.atencao && "o score", c.negativacoes > 0 && "a negativação"].filter(Boolean);
    const falta = [c.score == null && "o score", sem && "a negativação"].filter(Boolean);
    const resposta = !cabe ? ["at", "Acima da Renda", `O valor passa de 30% da renda${contra.length ? `, e ${e(contra)} também ${contra.length > 1 ? "pesam" : "pesa"} contra` : ""}.`]
        : contra.length ? ["at", "Só com Garantia", `O valor cabe na renda, mas ${e(contra)} ${contra.length > 1 ? "pedem" : "pede"} garantia.`]
        : falta.length ? ["nao", "Falta Conferir", `O valor cabe na renda. Ainda falta conferir ${e(falta)}.`]
        : c.divida_uniao > 0 ? ["at", "Com Ressalva", "O valor cabe na renda, mas há dívida com a União."]
        : ["ok", "Cabe na Renda", "O valor cabe na renda, sem alerta no score e sem negativação."];
    return `<ul class="frTestes">${linhas.map(([estado, titulo, apoio]) => `<li data-estado="${estado}">${icon({ ok: "check", at: "atencao", nao: "ended" }[estado])}
        <span><b>${esc(titulo)}</b>${apoio ? `<small>${esc(apoio)}</small>` : ""}</span></li>`).join("")}</ul>
        <div class="frResposta" role="status">${selo(resposta[0], resposta[1])}<span>${esc(resposta[2])}</span></div>`;
}

function painelRenda(ctx, origem) {
    const { esc, dinheiro } = ctx.pecas, renda = ctx.leitura.credito.renda;
    const f = faixaTeste(renda);
    const valor = Math.max(f.minimo, Math.min(f.maximo, escolhas(ctx).parcela ?? f.inicial));
    const el = painel("Testar Aluguel ou Parcela", `<div class="frTeste"><label for="frParcela"><span>Valor Mensal</span><output for="frParcela">${esc(dinheiro(valor))}</output></label>
        <input type="range" id="frParcela" min="${f.minimo}" max="${f.maximo}" step="${f.passo}" value="${valor}" aria-valuetext="${esc(dinheiro(valor))}">
        <div class="frMarca" aria-hidden="true"><span style="left:${(renda * .3 - f.minimo) / (f.maximo - f.minimo) * 100}%">30% da renda</span></div>
        <div data-fr-testes>${testes(ctx, valor)}</div></div>`, origem, "credito");
    el.oninput = evento => {
        const parcela = Number(evento.target.value), texto = dinheiro(parcela);
        escolhas(ctx).parcela = parcela;
        evento.target.setAttribute("aria-valuetext", texto);
        el.querySelector("output").textContent = texto;
        el.querySelector("[data-fr-testes]").innerHTML = testes(ctx, parcela);
    };
}

const credito = assunto("credito", (ctx, { grupo, abre }) => {
    const { esc, dinheiro } = ctx.pecas, c = ctx.leitura?.credito;
    if (!c) return {};
    const reunido = ctx.dados?.credito_reunido;
    const linhas = linhasDe(ctx, "credito").filter(l => {
        if (l.tom === "nao") return true;
        if (/^credito_score_/.test(fonteDe(l))) return c.score == null && c.negativacoes == null;
        return !/^(serasa|quod_restritivo_acoes)$/.test(fonteDe(l)) || c.negativacoes == null;
    });
    const fontes = Object.values(ctx.leitura.fontes?.credito || {});
    const fonteScore = ctx.pj ? "credito_score_pj" : "credito_score_pf";
    const fontesBase = { boavista: fonteScore, serasa: "serasa", quod: "quod_restritivo_acoes" };
    const verBase = base => fontes.find(f => f.chave === fontesBase[base.chave])?.url;
    const base = reunido?.bases?.find(b => b.nome === c.biro);
    if (c.score != null) {
        const url = base ? verBase(base) : fontes.find(f => f.chave === fonteScore)?.url;
        if (url && ctx.abrirResultado) abre.score = origem => ctx.abrirResultado?.(url, origem);
    }
    if (c.negativacoes != null) {
        const id = "negativacoes", titulo = "Negativações";
        const isolada = ctx.dados?.historico?.find(h => h.chave === fonteScore && h.credito)?.credito?.negativacoes;
        const registrosDaBase = isolada?.registros?.map(x => ({ ...x, data: x.debito, bases: ["boavista"] }));
        const itens = (reunido?.dividas ?? registrosDaBase ?? []).map((x, i) => {
            const bases = (reunido?.bases ?? [{ chave: "boavista", nome: "Boa Vista" }]).filter(b => x.bases.includes(b.chave));
            const acoes = bases.map(b => consulta(ctx, verBase(b), "Ver Consulta de " + b.nome)).filter(Boolean);
            return {
                id: "neg-" + i, titulo: x.credor || "Credor Não Informado", apoio: x.data, valor: valorDe(ctx, x.valor),
                dados: [["Data", x.data], ["Valor", valorDe(ctx, x.valor)], ["Fontes", juntar(bases.map(b => b.nome))]], acoes,
            };
        });
        // Algumas bases só publicam o total, sem identificar cada credor.
        if (c.negativacoes > itens.length) {
            const n = c.negativacoes - itens.length;
            itens.push({ id: "sem-detalhe", titulo: plural(n, "Registro sem Detalhes", "Registros sem Detalhes"),
                apoio: c.desde && "Desde " + c.desde, dados: [["Registros no Total", c.negativacoes], ["Valor Total", reunido?.parcial ? "Não Informado" : valorDe(ctx, c.negativado)]],
                acoes: fontes.filter(f => /^(credito_score_|serasa|quod_restritivo)/.test(f.chave)).map(f => consulta(ctx, f.url, "Ver Consulta de " + f.nome)).filter(Boolean) });
        }
        linhas.push({ id, fonte: reunido ? reunido.bases?.length === 1 && fontesBase[reunido.bases[0].chave] : fonteScore, titulo, tom: c.negativacoes ? "at" : "ok", rotulo: c.negativacoes ? registros(c.negativacoes) : "Sem Negativação",
            abre: itens.length ? grupo({ id, titulo, tom: "at", itens }) : undefined });
    }
    let corpo = "", score = "";
    if (c.score != null) {
        const escala = base?.score?.escala;
        const minimo = escala?.minimo ?? 0, maximo = c.maximo ?? escala?.maximo;
        const parte = maximo > minimo ? Math.min(100, Math.max(0, (c.score - minimo) * 100 / (maximo - minimo))) : null;
        // O número, a faixa e a base ficam juntos: é a única vez que o score aparece na tela.
        const marca = ctx.logo?.({ fonte: base ? fontesBase[base.chave] : fonteScore }) || ctx.pecas.iconeCategoria("credito");
        const topo = `${marca}<span><strong>${esc(c.score)}</strong><small>${esc(juntar([parte == null ? "Escala Não Informada" : "de " + numero(maximo), c.biro]))}</small></span>${
            selo(c.atencao ? "at" : "in", nomeFaixa(c.faixa) || "Faixa Não Informada")}`;
        score = `<div class="frScore">${abre.score ? `<button type="button" class="frTopoScore" data-fq-abre="score" aria-haspopup="dialog">${topo}${ctx.pecas.icon("arrow")}</button>` : `<div class="frTopoScore">${topo}</div>`}
            ${parte == null ? "" : `<div class="frEscala" style="--parte:${parte}%" aria-hidden="true"></div><div class="frRiscoScore"><span>Risco Alto</span><span>Risco Baixo</span></div>`}</div>`;
    }
    const campo = (nome, valor, apoio) => `<div><dt>${esc(nome)}</dt><dd>${esc(valor)}${apoio ? `<small>${esc(apoio)}</small>` : ""}</dd></div>`;
    const renda = campo(ctx.pj ? "Faturamento Presumido" : "Renda Presumida", valorDe(ctx, c.renda), c.renda_origem);
    const aluguel = testaRenda(ctx) ? campo("Aluguel que Cabe", "Até " + dinheiro(c.renda * .3), "30% da renda") : "";
    corpo += `<dl class="frDados">${renda}${aluguel}</dl>`;
    if (aluguel) {
        abre.parcela = origem => painelRenda(ctx, origem);
        corpo += botao(ctx, "parcela", "Testar Aluguel ou Parcela");
    }
    return { linhas, lista: score, corpo };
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

const processos = assunto("processos", (ctx, { abre }) => {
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
        const sem = tribunais.some(t => t.estado === "sem") || fontes.some(x => x.tom === "nao");
        const achou = tribunais.some(t => t.estado === "tem");
        const limpo = tribunais.every(t => t.estado === "nada" || fontes.some(x => fonteDe(x) === t.chave && x.tom === "ok"));
        const re = tribunais.reduce((n, t) => n + (t.re ?? 0), 0);
        const tom = re ? "at" : total || achou ? "in" : sem || !limpo ? "nao" : "ok";
        const rotulo = re ? `${nomes.re} em ${numero(re)}` : total ? (total > 9999 ? numero(total) : plural(total, "Processo", "Processos")) : achou ? "Total Não Informado"
            : sem ? "Sem Resposta" : limpo ? "Sem Processos" : "Não Informado";
        if (total) abre[id] = origem => abrirProcessos(ctx, titulo, { fontes: tribunais.map(t => t.chave) }, origem);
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

export const fichaRisco = { dividas, credito, processos, certidoes, integridade, falta };
