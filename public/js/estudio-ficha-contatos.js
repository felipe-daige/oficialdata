import { texto, busca, plural } from "./estudio-ficha-partes.js";

const TIPOS = { telefone: ["Telefone", "Telefones"], home: ["Endereço", "Endereços"], email: ["E-mail", "E-mails"] };
const MARCAS = { confirmado: ["ok", "Confirmado"], sem_resposta: ["nao", "Sem Resposta"], descartado: ["at", "Descartado"] };
const PESO = { confirmado: 0, sem_resposta: 2, descartado: 3 };
const TENTATIVA = { telefone: "Ligação", email: "E-mail", home: "Visita" };
const FOI = {
    "Ligação": ["Como Foi a Ligação?", "Atendeu", "Não Atendeu", "Número Errado"],
    WhatsApp: ["Respondeu no WhatsApp?", "Respondeu", "Não Respondeu", "Número Errado"],
    "E-mail": ["Respondeu o E-mail?", "Respondeu", "Não Respondeu", "E-mail Voltou"],
    Visita: ["Como Foi a Visita?", "Mora Aqui", "Ninguém Atendeu", "Não Mora Mais"],
};
const RESULTADO = ["confirmado", "sem_resposta", "descartado"];
const noCelular = () => matchMedia("(max-width: 760px), (pointer: coarse) and (hover: none)").matches;
const figura = nome => nome === "whatsapp" ? globalThis.iconeWhatsapp : globalThis.iconeEstudio(nome);
const nacional = c => c.valor.replace(/\D/g, "").replace(/^55(?=\d{10,11}$)/, "");
const eCelular = c => c.tipo === "telefone" && /^[1-9]\d9\d{8}$/.test(nacional(c));
const marcaDe = (ctx, c) => {
    const marca = ctx.estado?.marcas?.[c.chave];
    return Object.hasOwn(MARCAS, marca) ? marca : null;
};
const ordenavel = data => String(data ?? "").replace(/^(\d{2})\/(\d{2})\/(\d{4}).*$/, "$3-$2-$1");

// A rua e o número abrem o endereço. Sem as partes, separa só o que está antes da vírgula.
function lugarDoEndereco(n, valor) {
    const cep = String(n?.cep ?? "").replace(/^(\d{5})(\d{3})$/, "$1-$2");
    if (!n?.logradouro?.trim()) {
        const [rua, ...resto] = texto(valor).split(/,(?!\s*(?:\d|s\/?n\b))\s*/i);
        const cidade = resto.map(parte => parte.trim()).find(parte => /^[^\d/]+\/[A-Z]{2}$/i.test(parte)) ?? "";
        return { rua, bairro: resto.filter(parte => parte.trim() !== cidade && !/^\d{5}-?\d{3}$/.test(parte.trim())).join(", "), cidade, resto: resto.join(", "), inteiro: resto.join(", ") };
    }
    const cidade = [n.cidade, n.uf].filter(Boolean).join("/"), bairro = [n.complemento, n.bairro].filter(Boolean).join(", ");
    const resto = [bairro, cidade].filter(Boolean).join(", ");
    return { rua: [n.logradouro, n.numero].filter(Boolean).join(", "), bairro, cidade, resto, inteiro: [resto, cep].filter(Boolean).join(", ") };
}

function contatosDaFicha(ctx) {
    const itens = [], eu = ctx.pessoa ?? {}, digitos = v => String(v ?? "").replace(/\D/g, "");
    for (const tipo of Object.keys(TIPOS)) {
        const origens = Array.isArray(ctx.contatos)
            ? ctx.contatos.filter(c => c.tipo === tipo)
            : ctx.contatos?.[tipo] ?? ctx.grupos?.[tipo] ?? [];
        const unicos = new Map();
        for (const contato of origens) {
            const { n, e } = contato;
            const chave = contato.chave ?? n?.id;
            const valor = String(contato.valor ?? n?.sub ?? n?.rotulo ?? "");
            if (chave == null || !valor.trim()) continue;
            const normal = tipo === "telefone" ? valor.replace(/\D/g, "").replace(/^55(?=\d{10,11}$)/, "") : busca(valor.trim());
            const id = normal && !/[*•]/.test(valor) ? normal : String(chave);
            const item = unicos.get(id) ?? { chave, tipo, valor, fontes: new Map(), comuns: new Map(), data: "", ordemData: "",
                previa: n?.previa, lugar: tipo === "home" ? lugarDoEndereco(n, valor) : null };
            if (ctx.estado?.marcas?.[chave] && !ctx.estado?.marcas?.[item.chave]) Object.assign(item, { chave, valor });
            item.previa ??= n?.previa;
            for (const outro of n ? ctx.compartilhados?.(n) ?? [] : []) {
                const perfil = Number(ctx.perfis?.[outro.id]) || null;
                const mesma = (perfil && perfil === Number(eu.id)) || (outro.documento && digitos(outro.documento) === digitos(eu.documento));
                if (outro.rotulo && !mesma) {
                    const documento = outro.documento || String(outro.id ?? "").match(/^p[fj]_(\w+)$/)?.[1] || "";
                    item.comuns.set(outro.id ?? outro.rotulo, { nome: texto(outro.rotulo), perfil, documento, pj: outro.tipo_pessoa === "PJ" });
                }
            }
            const data = contato.data ?? e?.visto_em ?? "";
            for (const fonte of contato.fontes ?? [e?.fonte, ...(e?.fontes ?? [])]) {
                const original = typeof fonte === "string" ? fonte : fonte?.chave;
                const chaveFonte = original === "cadastro_local" ? "cadastro" : original;
                if (!chaveFonte || chaveFonte === "manual") continue;
                const anterior = item.fontes.get(chaveFonte);
                // A data é da fonte que trouxe o contato, não das que só o repetem.
                const sua = fonte?.data ?? (original === e?.fonte ? data : "");
                item.fontes.set(chaveFonte, { nome: fonte?.nome ?? anterior?.nome,
                    data: ordenavel(sua) > ordenavel(anterior?.data) ? sua : anterior?.data ?? "",
                    base: (original === e?.fonte && e?.base_em) || anterior?.base, consultado: (original === e?.fonte && e?.consultado_em) || anterior?.consultado });
            }
            if (ordenavel(data) > item.ordemData) Object.assign(item, { data, ordemData: ordenavel(data) });
            unicos.set(id, item);
        }
        itens.push(...unicos.values());
    }
    return itens.map((c, indice) => ({ ...c, comuns: [...c.comuns.values()], indice }));
}

const atributo = (esc, valor) => esc(String(valor)).replace(/"/g, "&quot;");
const externo = url => /^https/.test(url) ? 'target="_blank" rel="noopener noreferrer"' : "";

function linksDoContato(c) {
    if (c.tipo === "telefone") {
        const numero = nacional(c);
        if (!/^(?:\+55)?[\d ().-]+$/.test(c.valor) || !/^[1-9]\d{9,10}$/.test(numero)) return [];
        return [["Ligar", "telefone", "tel:+55" + numero], eCelular(c) && ["WhatsApp", "whatsapp", "https://wa.me/55" + numero]].filter(Boolean);
    }
    if (c.tipo === "email") return /^[^\s<>@?]+@[^\s<>@?]+$/.test(c.valor) ? [["Escrever", "email", "mailto:" + encodeURIComponent(c.valor).replace("%40", "@")]] : [];
    return [["Abrir Rota", "pin", "https://www.google.com/maps/search/?api=1&query=" + encodeURIComponent(c.valor)]];
}

// Confirmado, não tentado, sem resposta, descartado. Depois, o que dá para usar, só desta pessoa e mais bem informado.
function ordenarContatos(contatos, marcas = {}) {
    const peso = c => PESO[marcas[c.chave]] ?? 1, inutil = c => !linksDoContato(c).length;
    const data = (a, b) => b.ordemData.localeCompare(a.ordemData);
    return [...contatos].sort((a, b) => peso(a) - peso(b) || inutil(a) - inutil(b) || !!a.comuns.length - !!b.comuns.length
        || (a.tipo === "email") - (b.tipo === "email")
        || (a.tipo === "home" && b.tipo === "home" ? data(a, b) || b.fontes.size - a.fontes.size
            : b.fontes.size - a.fontes.size || data(a, b) || eCelular(b) - eCelular(a)));
}

// Tempo

function meses(c) {
    const [a, m, d] = c.ordemData.slice(0, 10).split("-").map(Number);
    if (!a || !m || !d) return null;
    const hoje = new Date();
    return Math.max(0, (hoje.getFullYear() - a) * 12 + hoje.getMonth() + 1 - m - (d > hoje.getDate() ? 1 : 0));
}
function decorrido(c) {
    const n = meses(c);
    if (n == null) return "";
    if (n < 1) return "há menos de 1 mês";
    return "há " + (n < 12 ? plural(n, "mês", "meses") : plural(Math.floor(n / 12), "ano", "anos"));
}
const dataCurta = data => ordenavel(data).slice(0, 10).split("-").reverse().join("/");
function diaDa(em, comHora) {
    const data = new Date(em);
    if (Number.isNaN(data.getTime())) return "";
    const dia = data.toDateString() === new Date().toDateString() ? "hoje" : "em " + data.toLocaleDateString("pt-BR");
    return dia + (comHora ? ", às " + data.toLocaleTimeString("pt-BR", { hour: "2-digit", minute: "2-digit" }) : "");
}
const maiuscula = s => s.charAt(0).toUpperCase() + s.slice(1);

// O que a tela diz de cada contato

const nomeDoContato = c => c.lugar?.rua || c.valor;
// Nestas buscas não há órgão para nomear. O nome é o mesmo do resto da ficha. A chave técnica nunca aparece na tela.
const BUSCAS = { investigativa_cpf: "Contatos e Parentes", titular_telefone: "Titular do Telefone", titular_email: "Titular do E-mail", enderecos: "Busca de Endereços" };
const nomeDaFonte = (ctx, chave, f) => [f?.nome, BUSCAS[chave], ctx.marcas?.[chave]?.nome, ctx.nomeFonte?.(chave)].find(nome => nome && nome !== chave && !/^[a-z0-9]+(_[a-z0-9]+)+$/.test(nome)) || "Outra Fonte";
const tentativasDe = (ctx, c) => (ctx.tentativas ?? ctx.estado?.tentativas ?? []).filter(t => String(t.contato) === String(c.chave) && Object.hasOwn(MARCAS, t.estado));
function quando(c) {
    return decorrido(c) && "Visto " + decorrido(c);
}
// A data da base ou da consulta diz até quando o cadastro valia. Não diz que alguém viu o contato naquele dia.
const dataDaFonte = f => f.data ? "Visto em " + dataCurta(f.data) : f.base ? "Base de " + f.base.split("-").reverse().join("/") : f.consultado ? "Consultado em " + dataCurta(f.consultado) : "";
function origem(ctx, c) {
    const [primeira] = c.fontes;
    if (c.fontes.size > 1) return maiuscula([quando(c), "em " + c.fontes.size + " fontes"].filter(Boolean).join(", "));
    return [quando(c), primeira && nomeDaFonte(ctx, ...primeira), primeira && !primeira[1].data && dataDaFonte(primeira[1])].filter(Boolean).join(". ");
}

// Contato de mais alguém: o aviso diz quem é e leva à outra ficha.
const MESMO = { telefone: "Mesmo Telefone", email: "Mesmo E-mail", home: "Mesmo Endereço" };
const CUIDADO = { telefone: "Confirme com quem fala ao ligar.", email: "Confirme quem lê antes de escrever.", home: "Pode ser sede, sala ou contador em comum." };
function avisoDono(ctx, c) {
    const pjs = c.comuns.filter(o => o.pj).length, n = c.comuns.length, tipo = MESMO[c.tipo];
    if (n > 1) return tipo + " de " + n + (pjs === n ? " Empresas" : pjs ? " Cadastros" : " Pessoas");
    return tipo + (pjs ? (ctx.pj ? " de Outra Empresa" : " da Empresa") : ctx.pj ? " da Pessoa" : " de Outra Pessoa");
}
function caminhoDono(ctx, c, o) {
    if (o.perfil && ctx.abrirPerfil) return { rotulo: "Abrir Ficha", icone: "arrow", ir: () => { globalThis.EstudioGaveta.fechar(); ctx.abrirPerfil(o.perfil); } };
    if (globalThis.EstudioAlvos?.botaoAchado(o.documento, o.nome, ctx.nome)) return { rotulo: "Adicionar Como Alvo", icone: "plus",
        ir: foco => globalThis.EstudioAlvos.abrir({ valor: o.documento, nome: o.nome, achado: MESMO[c.tipo] + " de " + ctx.nome, foco }) };
}
// Um só dono com ficha abre a ficha. Os outros casos abrem os detalhes, que listam todos.
const donoDireto = (ctx, c) => c.comuns.length === 1 && c.comuns[0].perfil && ctx.abrirPerfil ? c.comuns[0] : null;
function faixaDono(ctx, c) {
    if (!c.comuns.length) return "";
    const { esc } = ctx.pecas, [o] = c.comuns, direto = donoDireto(ctx, c), aviso = avisoDono(ctx, c), nomes = o.nome + (c.comuns.length > 1 ? " e mais " + (c.comuns.length - 1) : "");
    return `<button type="button" class="ctDono" data-ct-dono="${c.indice}"${direto ? "" : ' aria-haspopup="dialog"'} aria-label="${atributo(esc, `${aviso}, ${nomes}. ${direto ? "Abrir Ficha" : "Ver Detalhes"}`)}">
        ${figura(o.pj ? "empresa" : "pessoa")}<span><small>${aviso}</small><b>${esc(nomes)}</b></span>${figura("arrow")}</button>`;
}

// Por que vale tentar: só o que as fontes disseram. O que elas não disseram não vira aviso.
function veredito(ctx, c) {
    const marca = marcaDe(ctx, c), sim = [], nao = [], n = meses(c), usavel = linksDoContato(c).length > 0;
    if (!usavel) nao.push(c.tipo === "telefone" ? "O número está incompleto" : "O e-mail está incompleto");
    if (n != null) (n < 12 ? sim : nao).push(`Visto ${decorrido(c)}, em ${dataCurta(c.data)}`);
    if (c.fontes.size > 1) sim.push(`Aparece em ${c.fontes.size} fontes`);
    if (eCelular(c)) sim.push("É celular, pode ter WhatsApp");
    const bom = usavel && n != null && n < 12 && c.fontes.size > 1 && !c.comuns.length, ruim = !usavel;
    return {
        titulo: marca ? { confirmado: "Confirmado por Você", sem_resposta: "Já Tentado, Sem Resposta", descartado: "Descartado por Você" }[marca]
            : bom ? "Vale Tentar Primeiro" : ruim ? "Deixe por Último" : "",
        tom: marca === "confirmado" || (!marca && bom) ? "ok" : marca === "sem_resposta" || (!marca && ruim) ? "at" : "",
        motivos: [...sim.map(t => ["ok", t]), ...nao.map(t => ["at", t])],
    };
}
const listaMotivos = (ctx, motivos) => `<ul class="ctMotivos">${motivos.map(([tom, t]) =>
    `<li data-tom="${tom}">${figura(tom === "ok" ? "check" : "minus")}<span>${ctx.pecas.esc(t)}</span></li>`).join("")}</ul>`;

// No celular a ação é ligar. No computador, escrever no WhatsApp ou copiar o número.
function acoesDoContato(c) {
    const links = linksDoContato(c).map(([rotulo, icone, url]) => ({ rotulo, icone, url, tipo: icone === "whatsapp" ? "WhatsApp" : TENTATIVA[c.tipo] }));
    const copiar = !/[*•]/.test(c.valor) && globalThis.navigator?.clipboard?.writeText ? [{ rotulo: "Copiar", icone: "copiar", tipo: links.length ? TENTATIVA[c.tipo] : "" }] : [];
    if (c.tipo !== "telefone" || noCelular()) return [...links, ...copiar];
    return [...links.filter(a => a.icone === "whatsapp"), ...copiar, ...links.filter(a => a.icone !== "whatsapp")];
}
function acaoHtml(ctx, c, a, classe, rotulo = true) {
    const { esc } = ctx.pecas, nome = `${a.rotulo}, ${nomeDoContato(c)}`;
    const miolo = figura(a.icone) + (rotulo ? `<span>${a.rotulo}</span>` : "");
    return a.url ? `<a class="${classe}" href="${atributo(esc, a.url)}" data-fp-falar="${c.indice}" data-fp-tipo="${a.tipo}" aria-label="${atributo(esc, nome)}" ${externo(a.url)}>${miolo}</a>`
        : `<button type="button" class="${classe}" data-ct-copiar="${c.indice}" aria-label="${atributo(esc, nome)}">${miolo}</button>`;
}

// Como Foi?

let pergunta;
function fecharPergunta() {
    pergunta?.fim.abort();
    pergunta?.el.remove();
    pergunta = null;
}
// A barra espera a pessoa voltar à tela e só então pergunta. Nada cobre a ficha enquanto isso.
function perguntar(ctx, c, tipo, { esperar = true, depois } = {}) {
    if (!Object.hasOwn(FOI, tipo)) return;
    fecharPergunta();
    const [titulo, ...opcoes] = FOI[tipo], { esc } = ctx.pecas;
    const el = document.createElement("section"), fim = new AbortController(), { signal } = fim;
    el.className = "ctPergunta";
    el.setAttribute("aria-label", "Como Foi?");
    el.innerHTML = `<i class="ctGira" aria-hidden="true"></i><div role="status"><b>Esperando Você Voltar</b><small>${esc(nomeDoContato(c))}</small></div>
        <div class="ctRespostas" hidden>${opcoes.map((r, i) => `<button type="button" data-ct-resposta="${i}">${esc(r)}</button>`).join("")}</div>
        <button type="button" class="ctIcone" data-ct-escrever aria-label="Escrever Como Foi" hidden>${figura("note")}</button>
        <button type="button" class="ctIcone" data-ct-depois aria-label="Responder Depois">${figura("cross")}</button>`;
    const pronta = () => {
        el.querySelector(".ctGira")?.remove();
        el.querySelector("b").textContent = titulo;
        for (const b of el.querySelectorAll("[hidden]")) b.hidden = false;
    };
    const naTela = () => document.visibilityState === "visible" && document.hasFocus();
    const voltou = () => { if (naTela()) pronta(); };
    if (esperar) {
        document.addEventListener("visibilitychange", voltou, { signal });
        window.addEventListener("focus", voltou, { signal });
        // Quem não saiu da página, como no telefone ao lado do computador, responde em seguida.
        const timer = setTimeout(voltou, 1500);
        signal.addEventListener("abort", () => clearTimeout(timer));
    } else pronta();
    el.addEventListener("click", async e => {
        const b = e.target.closest("button");
        if (!b) return;
        if ("ctDepois" in b.dataset) { fecharPergunta(); return depois?.(); }
        if ("ctEscrever" in b.dataset) { fecharPergunta(); return ctx.anotarContato(c, null, tipo); }
        const i = Number(b.dataset.ctResposta);
        for (const x of el.querySelectorAll("button")) x.disabled = true;
        const salvou = await ctx.anotarContato(c, RESULTADO[i], tipo + ", " + opcoes[i]);
        if (pergunta?.el !== el) return;
        // Sem salvar, a pergunta continua aberta para tentar de novo.
        if (!salvou) { for (const x of el.querySelectorAll("button")) x.disabled = false; return; }
        fecharPergunta();
        if (depois) depois();
        else document.querySelector(".ctTela [data-ct-objetivo] .ctBotao")?.focus({ preventScroll: true });
    }, { signal });
    ctx.sinal?.addEventListener("abort", () => { if (pergunta?.el === el) fecharPergunta(); }, { signal });
    document.body.append(el);
    pergunta = { el, fim };
}

async function copiar(ctx, c, tipo, depois) {
    try {
        await navigator.clipboard.writeText(c.valor);
    } catch { return ctx.avisoCurto?.("Não Foi Possível Copiar"); }
    ctx.avisoCurto?.("Copiado");
    if (c.tipo === "telefone" && tipo) perguntar(ctx, c, tipo, { depois });
}

// Tela

const memorias = new WeakMap();
const memoria = ctx => {
    if (!memorias.has(ctx)) memorias.set(ctx, { abertos: new Set(), imagens: new Map(), filtro: "", termo: "", visto: {} });
    return memorias.get(ctx);
};

const SINAL = { telefone: "telefone", email: "email", home: "pin" };
function linha(ctx, c, i, comSinal) {
    const { esc } = ctx.pecas, marca = marcaDe(ctx, c), [acao] = acoesDoContato(c);
    const apoio = [c.lugar?.bairro || (!c.lugar?.cidade && c.lugar?.resto), quando(c)].filter(Boolean).join(". ");
    return `<li class="ctLinha" data-ct-tipo="${c.tipo}" data-ct-marca="${marca ?? ""}" style="--i:${Math.min(i, 8)}">${comSinal ? `<span class="ctSinal" aria-hidden="true">${figura(SINAL[c.tipo])}</span>` : ""}
        <button type="button" class="ctAbre" data-ct-abre="${c.indice}" aria-haspopup="dialog"><b>${esc(nomeDoContato(c))}</b>${apoio ? `<small>${esc(apoio)}</small>` : ""}
        ${marca ? ctx.pecas.selo(...MARCAS[marca]) : ""}</button>${acao ? acaoHtml(ctx, c, acao, "ctRedondo", false) : ""}${faixaDono(ctx, c)}</li>`;
}

function grupo(ctx, { titulo, chave, itens, limite, todos }) {
    const { esc } = ctx.pecas, aberto = memoria(ctx).abertos.has(chave);
    // Um só escondido aparece: o botão ocuparia o lugar dele.
    const corta = itens.length > limite + 1, vistos = corta && !aberto ? itens.slice(0, limite) : itens;
    const mais = !corta ? "" : todos ? `<button type="button" class="ctMais" data-ct-todos aria-haspopup="dialog">Ver Todos os ${todos}</button>`
        : `<button type="button" class="ctMais" data-ct-alterna="${atributo(esc, chave)}" aria-expanded="${aberto}">${aberto ? "Mostrar Menos" : "Ver Mais " + (itens.length - limite)}</button>`;
    // Grupo de um tipo só leva o ícone no título. No misto, cada linha diz o que é.
    const misto = itens.some(c => c.tipo !== itens[0].tipo);
    return `<section class="ctGrupo"><header>${misto ? "" : `<span class="ctSinal" aria-hidden="true">${figura(SINAL[itens[0].tipo])}</span>`}<h3>${esc(titulo)} <span>${itens.length}</span></h3>${mais}</header>
        <ul class="ctLista">${vistos.map((c, i) => linha(ctx, c, i, misto)).join("")}</ul></section>`;
}

function objetivo(ctx, nome, itens, poucos) {
    const { esc } = ctx.pecas, { abertos, visto } = memoria(ctx), casa = itens[0].tipo === "home";
    const marca = c => marcaDe(ctx, c), vivos = itens.filter(c => marca(c) !== "descartado"), fora = itens.filter(c => marca(c) === "descartado");
    const c = vivos[0] ?? itens[0], estado = marca(c), ok = estado === "confirmado", resto = vivos.filter(x => x !== c);
    const feitos = itens.filter(marca).length, grupos = [], fim = [];
    const titulo = ok ? (casa ? "Endereço Confirmado" : "Contato Confirmado") : estado === "sem_resposta" ? "Tentar de Novo" : estado ? "Nenhum Serviu" : nome;
    const mostra = !ok || abertos.has(nome);
    if (mostra && casa) {
        const cidades = new Map();
        for (const x of resto) {
            const chave = busca(x.lugar.cidade);
            cidades.set(chave, [...(cidades.get(chave) ?? []), x]);
        }
        for (const [chave, lista] of cidades) grupos.push({ titulo: lista[0].lugar.cidade || (lista.length > 1 ? "Outros Endereços" : "Outro Endereço"), chave: "cidade:" + chave, itens: lista, limite: noCelular() ? 1 : 3 });
    } else if (mostra && resto.length && resto.length < 4) {
        grupos.push({ titulo: resto.length > 1 ? "Outros Contatos" : "Outro Contato", chave: "resto", itens: resto, limite: 3 });
    } else if (mostra) {
        const fones = resto.filter(x => x.tipo === "telefone"), mails = resto.filter(x => x.tipo === "email");
        if (fones.length) grupos.push({ titulo: c.tipo !== "telefone" ? TIPOS.telefone[fones.length > 1 ? 1 : 0] : fones.length > 1 ? "Outros Telefones" : "Outro Telefone",
            chave: "telefone", itens: fones, limite: 3, todos: itens.filter(x => x.tipo === "telefone").length });
        if (mails.length) grupos.push({ titulo: c.tipo !== "email" ? TIPOS.email[mails.length > 1 ? 1 : 0] : mails.length > 1 ? "Outros E-mails" : "Outro E-mail", chave: "email", itens: mails, limite: 3 });
    }
    const descartados = fora.filter(x => x !== c);
    if (mostra && descartados.length && abertos.has("fora:" + nome)) grupos.push({ titulo: "Descartados", chave: "fora", itens: descartados, limite: 99 });
    const recolhe = (chave, rotulo) => fim.push(`<button type="button" class="ctMais ctFim" data-ct-alterna="${chave}" aria-expanded="${abertos.has(chave)}">${rotulo}</button>`);
    if (ok && itens.length > 1) recolhe(nome, mostra ? "Recolher Outros" : (itens.length > 2 ? "Ver Outros " : "Ver Outro ") + (itens.length - 1));
    if (mostra && descartados.length) recolhe("fora:" + nome, (abertos.has("fora:" + nome) ? "Recolher" : "Ver") + " Descartados " + descartados.length);
    const quandoConfirmou = ok && tentativasDe(ctx, c).find(t => t.estado === "confirmado");
    const apoio = ok ? (quandoConfirmou ? "Confirmado " + diaDa(quandoConfirmou.em) : "Confirmado por Você") : poucos && c.ordemData ? "" : origem(ctx, c);
    const motivos = poucos && !ok ? veredito(ctx, c).motivos : [];
    const mudou = visto[nome] !== undefined && visto[nome] !== c.chave + "|" + estado;
    visto[nome] = c.chave + "|" + estado;
    const acoes = acoesDoContato(c).filter(a => !(casa && !a.url)).slice(0, 2);
    const imagem = casa && c.previa?.token && ctx.previaLocal ? `<button type="button" class="ctMapa" data-ct-mapa="${c.indice}" aria-haspopup="dialog" aria-label="Ver Imagens de ${atributo(esc, nomeDoContato(c))}"><span>${figura("pin")}</span></button>` : "";
    const cartao = `<section class="ctCartao" data-ct-objetivo="${casa ? "encontrar" : "falar"}"${ok ? " data-ct-ok" : ""}${mudou ? " data-ct-mudou" : ""}>
        <div class="ctTopo">${ok ? `<span class="ctFeito" aria-hidden="true">${figura("check")}</span>` : ""}
            <div class="ctQuem"><h3>${titulo}</h3><strong>${esc(nomeDoContato(c))}</strong>${c.lugar?.inteiro ? `<small>${esc(c.lugar.inteiro)}</small>` : ""}${apoio ? `<small>${esc(apoio)}</small>` : ""}</div>${imagem}</div>
        ${faixaDono(ctx, c)}${motivos.length ? listaMotivos(ctx, motivos) : ""}
        <div class="ctAcoes">${acoes.map((a, i) => acaoHtml(ctx, c, a, "ctBotao" + (i ? "" : " ctAzul"))).join("")}
            <button type="button" class="ctBotao" data-ct-abre="${c.indice}" aria-haspopup="dialog">${figura("olho")}<span>Detalhes</span></button></div>
        ${feitos && itens.length > 1 && !ok ? `<div class="ctProgresso"><small>${feitos} de ${itens.length} ${(casa ? "visitado" : "tentado") + (feitos > 1 ? "s" : "")}</small>
            <div aria-hidden="true">${[...itens].sort((a, b) => (PESO[marca(a)] ?? 9) - (PESO[marca(b)] ?? 9)).map(x => `<i data-ct-marca="${marca(x) ?? ""}"></i>`).join("")}</div></div>` : ""}</section>`;
    return { cartao, grupos, fim };
}

function lados(ctx) {
    const itens = ordenarContatos(contatosDaFicha(ctx), ctx.estado?.marcas);
    return { itens, falar: itens.filter(c => c.tipo !== "home"), achar: itens.filter(c => c.tipo === "home") };
}

// A vista do alto vem uma vez por endereço. A da rua, só quando a pessoa pede.
function imagemDo(ctx, c, fachada = false) {
    const { imagens } = memoria(ctx), chave = c.previa.token + (fachada ? "|rua" : "");
    if (!imagens.has(chave)) imagens.set(chave, ctx.previaLocal(c.previa.token, fachada).catch(() => { imagens.delete(chave); return null; }));
    return imagens.get(chave);
}

const localizar = {
    titulo(ctx) {
        const contatos = contatosDaFicha(ctx);
        if (contatos.length) return Object.entries(TIPOS).map(([tipo, [um, varios]]) => [contatos.filter(c => c.tipo === tipo).length, um, varios])
            .filter(([n]) => n).map(([n, um, varios]) => plural(n, um, varios).replace(" ", "\u00a0")).join(", ");
        const consultas = ctx.quadros?.localizar ?? [];
        return !consultas.length ? "Contatos Não Consultados" : consultas.every(q => q.tom === "nao") ? "Contatos Sem Resposta" : "Nenhum Contato Encontrado";
    },
    html(ctx) {
        const { itens, falar, achar } = lados(ctx);
        if (!itens.length) return "";
        const poucos = itens.length <= 4;
        const objetivos = [falar.length && objetivo(ctx, "Para Falar", falar, poucos), achar.length && objetivo(ctx, "Para Encontrar", achar, poucos)].filter(Boolean);
        const fim = objetivos.flatMap(o => o.fim);
        return `<div class="ctTela"><div class="ctPar"${objetivos.length < 2 ? " data-ct-so" : ""}>${objetivos.map(o => o.cartao).join("")}</div>
            ${objetivos.flatMap(o => o.grupos).map(g => grupo(ctx, g)).join("")}${fim.length ? `<div class="ctFins">${fim.join("")}</div>` : ""}</div>`;
    },
    ligar(el, ctx) {
        const { itens } = lados(ctx), de = i => itens.find(c => c.indice === Number(i)), { abertos } = memoria(ctx);
        let ativo = true;
        const mapa = el.querySelector(".ctMapa");
        if (mapa) imagemDo(ctx, de(mapa.dataset.ctMapa)).then(previa => {
            if (!ativo || !mapa.isConnected) return;
            // Sem imagem, o cartão fecha só com o endereço.
            if (!previa?.satelite) return mapa.remove();
            const imagem = new Image(640, 320);
            imagem.alt = "";
            imagem.onload = () => mapa.querySelector("span").before(imagem);
            imagem.onerror = () => mapa.remove();
            imagem.src = previa.satelite.preview;
        });
        const clicar = e => {
            const b = e.target.closest("button, a");
            if (!b || !el.contains(b)) return;
            const d = b.dataset;
            if ("ctAlterna" in d) {
                if (!abertos.delete(d.ctAlterna)) abertos.add(d.ctAlterna);
                ctx.redesenharContatos?.();
                [...document.querySelectorAll(".ctTela [data-ct-alterna]")].find(x => x.dataset.ctAlterna === d.ctAlterna)?.focus({ preventScroll: true });
            } else if ("ctTodos" in d) abrirTodos(ctx, b);
            else if ("ctAbre" in d || "ctMapa" in d) abrirContato(ctx, de(d.ctAbre ?? d.ctMapa), b);
            else if ("ctDono" in d) {
                const c = de(d.ctDono), o = donoDireto(ctx, c);
                if (o) ctx.abrirPerfil(o.perfil);
                else abrirContato(ctx, c, b);
            } else if ("ctCopiar" in d) copiar(ctx, de(d.ctCopiar), TENTATIVA[de(d.ctCopiar).tipo]);
            else if ("fpFalar" in d) perguntar(ctx, de(d.fpFalar), d.fpTipo);
        };
        el.addEventListener("click", clicar);
        return () => { ativo = false; el.removeEventListener("click", clicar); };
    },
};

// Gavetas

const bloco = html => {
    const el = document.createElement("div");
    el.className = "ctPainel";
    el.innerHTML = html;
    return el;
};

function abrirContato(ctx, c, origemFoco, { volta, passo = 0 } = {}) {
    const gaveta = globalThis.EstudioGaveta, { esc } = ctx.pecas, { falar, achar } = lados(ctx), casa = c.tipo === "home";
    const lista = casa ? achar : falar.filter(x => x.tipo === c.tipo), posicao = lista.findIndex(x => x.chave === c.chave);
    const marca = marcaDe(ctx, c), v = veredito(ctx, c), [principal, ...outras] = acoesDoContato(c), tentativas = tentativasDe(ctx, c);
    const ir = (x, direcao = 1) => abrirContato(ctx, x, origemFoco, { volta, passo: direcao });
    const fechar = () => gaveta.fechar();
    const extras = [
        casa && ctx.irPara && ["Ver se o Imóvel É Próprio", "home", () => { fechar(); ctx.irPara("bens"); }],
        ["Registrar Como Foi", "note", () => { fechar(); perguntar(ctx, c, TENTATIVA[c.tipo], { esperar: false, depois: volta }); }],
        ctx.tarefa && ["Criar Tarefa", "tarefa", b => ctx.tarefa({ titulo: TIPOS[c.tipo][0] + " de " + ctx.nome, descricao: c.valor, origem: b, voltar: () => ir(c, 0) })],
        marca && ctx.marcarContato && ["Limpar Marcação", "renovar", async b => {
            b.disabled = true;
            if (await ctx.marcarContato(c.chave, null)) { fechar(); volta?.(); } else b.disabled = false;
        }],
    ].filter(Boolean);
    const perto = casa ? lista.filter(x => x !== lista[posicao] && busca(x.lugar.cidade) === busca(c.lugar.cidade)).slice(0, 3) : [];
    const secao = (titulo, linhas) => linhas.length ? `<section><h3>${esc(titulo)}</h3><ul class="ctCaixa">${linhas.join("")}</ul></section>` : "";
    const fato = (titulo, apoio) => `<li class="ctFato"><b>${esc(titulo)}</b><small>${esc(apoio)}</small></li>`;
    const abre = (titulo, apoio, atributo) => `<li><button type="button" class="ctItem" ${atributo}><span><b>${esc(titulo)}</b>${apoio ? `<small>${esc(apoio)}</small>` : ""}</span>${figura("arrow")}</button></li>`;
    const dono = (o, i) => {
        const caminho = caminhoDono(ctx, c, o);
        return `<li><span class="ctSinal" aria-hidden="true">${figura(o.pj ? "empresa" : "pessoa")}</span><b>${esc(o.nome)}</b>${caminho ? `<button type="button" class="ctBotao" data-ct-dono="${i}" aria-label="${atributo(esc, caminho.rotulo + ", " + o.nome)}"><span>${caminho.rotulo}</span>${figura(caminho.icone)}</button>` : ""}</li>`;
    };
    const donos = c.comuns.map(dono), escondidos = donos.length > 4 ? donos.splice(3) : [];
    const avisos = donos.length ? `<section class="ctDonos"><h3>${avisoDono(ctx, c)}</h3><p>${CUIDADO[c.tipo]}</p><ul>${donos.join("")}</ul>${escondidos.length ? `<details><summary>Ver Mais ${escondidos.length}</summary><ul>${escondidos.join("")}</ul></details>` : ""}</section>` : "";
    const fonte = ([chave, f]) => {
        const nome = nomeDaFonte(ctx, chave, f), data = dataDaFonte(f), marcaFonte = ctx.marcas?.[chave];
        return `<li class="ctFonte">${marcaFonte?.logo && ctx.pecas.marca ? ctx.pecas.marca(marcaFonte) : `<span class="ctSinal" aria-hidden="true">${figura("doc")}</span>`}<span><b>${esc(nome)}</b>${data ? `<small>${esc(data)}</small>` : ""}</span></li>`;
    };
    const tipo = c.tipo === "telefone" && linksDoContato(c).length ? (eCelular(c) ? "Celular" : "Telefone Fixo") : TIPOS[c.tipo][0];
    const comImagem = casa && c.previa?.token && ctx.previaLocal;
    const corpo = bloco(`${c.lugar?.inteiro ? `<p>${esc(c.lugar.inteiro)}</p>` : ""}
        ${comImagem ? `<div class="ctLugar"><figure aria-live="polite"><p>Buscando a Imagem</p></figure><div class="ctFiltros" role="group" aria-label="Vista"><button type="button" data-ct-vista="alto" aria-pressed="true">Do Alto</button><button type="button" data-ct-vista="rua" aria-pressed="false">Da Rua</button></div></div>` : ""}
        ${avisos}
        ${v.titulo || v.motivos.length ? `<div class="ctVeredito" data-tom="${v.tom}">${v.titulo ? `<b>${v.titulo}</b>` : ""}${v.motivos.length ? listaMotivos(ctx, v.motivos) : ""}</div>` : ""}
        ${secao("Tentativas", tentativas.map(t => fato(MARCAS[t.estado][1], maiuscula(diaDa(t.em, true)))))}
        ${secao("De Onde Veio", [...c.fontes].map(fonte))}
        ${secao("Outros em " + (c.lugar?.cidade || "Endereços"), perto.map((x, i) => abre(nomeDoContato(x), [x.lugar?.bairro, quando(x)].filter(Boolean).join(". "), `data-ct-perto="${i}"`)))}
        <ul class="ctCaixa">${outras.map(a => `<li>${acaoHtml(ctx, c, a, "ctItem")}</li>`).join("")}${extras.map(([rotulo, icone], i) =>
            `<li><button type="button" class="ctItem" data-ct-extra="${i}">${figura(icone)}<span>${rotulo}</span></button></li>`).join("")}</ul>`);
    if (passo) corpo.style.setProperty("--dx", passo * 40 + "px"), corpo.toggleAttribute("data-ct-passo", true);
    const pe = principal && bloco(acaoHtml(ctx, c, principal, "ctBotao ctAzul"));
    pe?.classList.replace("ctPainel", "ctPe");
    const ver = async vista => {
        const figure = corpo.querySelector("figure"), rua = vista === "rua";
        for (const b of corpo.querySelectorAll("[data-ct-vista]")) b.setAttribute("aria-pressed", String(b.dataset.ctVista === vista));
        figure.innerHTML = "<p>Buscando a Imagem</p>";
        const previa = await imagemDo(ctx, c, rua);
        if (!corpo.isConnected || corpo.querySelector('[aria-pressed="true"]')?.dataset.ctVista !== vista) return;
        const foto = rua ? previa?.fachada : previa?.satelite;
        const ausente = { sem_cobertura: "O Google não tem foto desta rua.", endereco_impreciso: "Falta o número exato para mostrar a fachada." }[rua && previa?.fachada_ausente] || "Imagem Indisponível";
        const legenda = rua ? (foto?.capturada_em_rotulo ? "Foto de " + foto.capturada_em_rotulo : "Data da foto não informada") : previa?.ponto?.precisao === "aproximada" ? "Centro da região" : "";
        figure.innerHTML = foto ? `<img src="${atributo(esc, foto.preview)}" alt="${rua ? "Vista da rua" : "Vista do alto"}" width="640" height="320">${legenda ? `<figcaption>${esc(legenda)}</figcaption>` : ""}` : `<p>${ausente}</p>`;
    };
    const clicar = e => {
        const b = e.target.closest("button, a");
        if (!b) return;
        const d = b.dataset;
        if ("ctVista" in d) ver(d.ctVista);
        else if ("ctPerto" in d) ir(perto[d.ctPerto]);
        else if ("ctDono" in d) caminhoDono(ctx, c, c.comuns[d.ctDono])?.ir(b);
        else if ("ctExtra" in d) extras[d.ctExtra][2](b);
        else if ("ctCopiar" in d) { if (c.tipo === "telefone") fechar(); copiar(ctx, c, TENTATIVA[c.tipo], volta); }
        else if ("fpFalar" in d) { fechar(); perguntar(ctx, c, d.fpTipo, { depois: volta }); }
    };
    corpo.onclick = clicar;
    if (pe) pe.onclick = clicar;
    gaveta.abrir({ tamanho: "menor", selo: "localizar", titulo: nomeDoContato(c), apoio: tipo + (lista.length > 1 ? ` ${posicao + 1} de ${lista.length}` : ""), corpo, pe, origem: origemFoco, voltar: volta });
    if (lista.length > 1) {
        const setas = document.createElement("div");
        setas.className = "fqSetas ctSetas";
        setas.innerHTML = [[-1, "Anterior"], [1, "Próximo"]].map(([p, rotulo]) => `<button type="button" class="fqIr" data-ct-ir="${p}" aria-label="${rotulo}"${lista[posicao + p] ? "" : " disabled"}><span class="fqIcone">${figura("arrow")}</span></button>`).join("");
        setas.onclick = e => {
            const p = Number(e.target.closest("[data-ct-ir]")?.dataset.ctIr);
            if (!p) return;
            ir(lista[posicao + p], p);
            const botoes = [...gaveta.el.querySelectorAll("[data-ct-ir]:enabled")];
            (botoes.find(x => Number(x.dataset.ctIr) === p) ?? botoes[0])?.focus({ preventScroll: true });
        };
        gaveta.el.querySelector('[data-a="close"]').before(setas);
    }
    if (comImagem) ver("alto");
}

const FILTROS = [["", "Todos"], ["novo", "Não Tentados"], ["confirmado", "Confirmados"], ["sem_resposta", "Sem Resposta"], ["descartado", "Descartados"]];
function abrirTodos(ctx, origemFoco, { rolagem = 0, manter = false } = {}) {
    const m = memoria(ctx), fones = lados(ctx).falar.filter(c => c.tipo === "telefone"), gaveta = globalThis.EstudioGaveta;
    if (!manter) Object.assign(m, { filtro: "", termo: "" });
    const passa = f => fones.filter(c => !f || (f === "novo" ? !marcaDe(ctx, c) : marcaDe(ctx, c) === f));
    if (!passa(m.filtro).length) m.filtro = "";
    const corpo = bloco(`${fones.length > 8 ? '<input class="fqFiltro" type="search" placeholder="Buscar Número" aria-label="Buscar Número" inputmode="tel">' : ""}
        <div class="ctFiltros" role="group" aria-label="Situação"></div><ul class="ctCaixa ctTodos"></ul><p role="status"></p>`);
    const campo = corpo.querySelector("input"), filtros = corpo.querySelector(".ctFiltros"), status = corpo.querySelector("[role=status]");
    const listar = () => {
        const termo = m.termo.replace(/\D/g, ""), vistos = passa(m.filtro).filter(c => !m.termo.trim() || (termo && c.valor.replace(/\D/g, "").includes(termo)));
        filtros.innerHTML = FILTROS.filter(([f]) => passa(f).length).map(([f, rotulo]) => `<button type="button" data-ct-filtro="${f}" aria-pressed="${m.filtro === f}">${rotulo} ${passa(f).length}</button>`).join("");
        const ul = corpo.querySelector("ul");
        ul.hidden = !vistos.length;
        ul.innerHTML = vistos.map((c, i) => linha(ctx, c, i)).join("");
        status.textContent = vistos.length ? "" : "Nenhum telefone com essa busca.";
        gaveta.apoio(vistos.length + " de " + fones.length);
    };
    const volta = () => {
        const topo = corpo.parentElement?.scrollTop ?? m.rolagem ?? 0;
        m.rolagem = topo;
        return () => abrirTodos(ctx, origemFoco?.isConnected ? origemFoco : document.querySelector("[data-ct-todos]"), { rolagem: topo, manter: true });
    };
    if (campo) {
        campo.value = m.termo;
        campo.oninput = () => { m.termo = campo.value; listar(); };
    }
    corpo.onclick = e => {
        const b = e.target.closest("button, a"), d = b?.dataset;
        if (!d) return;
        const c = fones.find(x => x.indice === Number(d.ctAbre ?? d.ctDono ?? d.ctCopiar ?? d.fpFalar));
        if ("ctFiltro" in d) {
            m.filtro = d.ctFiltro;
            listar();
            filtros.querySelector('[aria-pressed="true"]')?.focus({ preventScroll: true });
        } else if (!c) return;
        else if ("ctDono" in d && donoDireto(ctx, c)) { gaveta.fechar(); ctx.abrirPerfil(donoDireto(ctx, c).perfil); }
        else if ("ctAbre" in d || "ctDono" in d) abrirContato(ctx, c, origemFoco, { volta: volta() });
        else {
            const depois = volta();
            gaveta.fechar();
            if ("ctCopiar" in d) copiar(ctx, c, TENTATIVA.telefone, depois);
            else perguntar(ctx, c, d.fpTipo, { depois });
        }
    };
    gaveta.abrir({ tamanho: "menor", selo: "localizar", titulo: "Telefones", corpo, origem: origemFoco });
    listar();
    corpo.parentElement.scrollTop = rolagem;
}

// Capa: o mesmo contato que a tela indica, a um toque.
const capaContatos = {
    falar(ctx) {
        const c = lados(ctx).falar.find(c => marcaDe(ctx, c) !== "descartado" && linksDoContato(c).length), { esc } = ctx.pecas;
        return c ? linksDoContato(c).map(([rotulo, icone, url]) => `<a class="odBotao" href="${atributo(esc, url)}" data-pf-falar="${atributo(esc, c.chave)}" data-fp-tipo="${icone === "whatsapp" ? "WhatsApp" : TENTATIVA[c.tipo]}"
            aria-label="${atributo(esc, rotulo + " para " + c.valor)}" ${externo(url)}>${figura(icone)}<span>${rotulo === "Escrever" ? "E-mail" : rotulo}</span></a>`).join("") : "";
    },
    aoFalar(ctx, chave, origemFoco) {
        const c = contatosDaFicha(ctx).find(c => String(c.chave) === String(chave));
        if (c) perguntar(ctx, c, origemFoco?.dataset?.fpTipo ?? TENTATIVA[c.tipo]);
    },
};

export { contatosDaFicha, capaContatos };
export const fichaContatos = { localizar };
