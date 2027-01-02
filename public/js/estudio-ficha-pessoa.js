import { partes } from "./estudio-ficha-partes.js";

const tiposContato = {
    telefone: { titulo: "Telefone" },
    email: { titulo: "E-mail" },
    home: { titulo: "Endereço" },
};
const marcasContato = {
    confirmado: ["ok", "Confirmado"],
    sem_resposta: ["nao", "Sem Resposta"],
    descartado: ["at", "Descartado"],
};
const tela = conteudo => `<div class="fpTela">${conteudo}</div>`;
const categoria = chave => globalThis.categoriasEstudio.icone(chave);
const selo = (ctx, tom, rotulo) => ctx.pecas.selo(tom, rotulo);
const ouvir = (el, tipo, evento) => {
    el.addEventListener(tipo, evento);
    return () => el.removeEventListener(tipo, evento);
};
const texto = valor => String(valor ?? "").replace(/\s*[·—]\s*/g, ", ");
const busca = valor => texto(valor).normalize("NFD").replace(/\p{Diacritic}/gu, "").toLocaleLowerCase("pt-BR");
const idPositivo = id => /^\d+$/.test(String(id)) && Number.isSafeInteger(Number(id)) && Number(id) > 0;
const urlResultado = url => typeof url === "string" && /^(?:#[\w/]|\/(?![/\\])|https?:\/\/)/i.test(url)
    && !/[\s\\]/.test(url);
const botao = (conteudo, atributos) => `<button type="button" class="odBotao" ${atributos}>${conteudo}</button>`;

const nomeDivergente = campo => campo.diverge && ["nome", "razao_social"].includes(campo.chave);

// O fato mais grave primeiro. Cada número é o que a categoria já mostra: nada é somado aqui.
function fatosDaFicha(ctx) {
    const { leitura, pj, feminino, pecas: { dinheiro } } = ctx;
    const { dividas: d, credito: c, integridade: i, processos: p, certidoes, obito } = leitura ?? {};
    const abertas = (d?.itens ?? []).filter(x => x.fora !== "pago").length;
    const listas = (i?.listas ?? []).filter(l => l.estado === "at").length;
    const pedem = (certidoes ?? []).filter(x => x.estado === "at").length;
    const divergem = camposIdentidade(ctx).filter(c => pendente(c, ctx)).length;
    const re = pj ? "Parte Ré" : feminino === true ? "Ré" : feminino === false ? "Réu" : "Parte Ré";
    const fatos = [
        (obito?.estado === "at" || ctx.dados?.obito === "Óbito registrado") && (/^Óbito em /.test(obito?.rotulo) ? ["identidade", obito.rotulo.slice(9), "Óbito Registrado"] : ["identidade", "Óbito Registrado", "Nas Fontes Consultadas"]),
        leitura?.situacao_cpf?.estado === "at" && ["identidade", leitura.situacao_cpf.rotulo, "Situação Cadastral"],
        d?.uniao > 0 ? ["dividas", dinheiro(d.uniao), "Dívida com a União"]
            : d?.total > 0 ? ["dividas", dinheiro(d.total), "Em Dívidas Registradas"]
            : abertas && ["dividas", abertas, abertas === 1 ? "Registro de Dívida" : "Registros de Dívida"],
        c?.negativado > 0 ? ["credito", dinheiro(c.negativado), "Em Negativações"]
            : c?.negativacoes > 0 && ["credito", c.negativacoes, c.negativacoes === 1 ? "Negativação" : "Negativações"],
        listas && ["integridade", listas, listas === 1 ? "Lista com Apontamento" : "Listas com Apontamento"],
        p?.re > 0 && ["processos", p.re, (p.re === 1 ? "Processo como " : "Processos como ") + re],
        pedem && ["certidoes", pedem, pedem === 1 ? "Certidão Pede Atenção" : "Certidões Pedem Atenção"],
        c?.atencao && c.score != null && ["credito", c.score, "Score de Crédito"],
        divergem && ["identidade", divergem, divergem === 1 ? "Dado Diverge entre as Fontes" : "Dados Divergem entre as Fontes"],
    ].filter(Boolean);
    for (const c of ctx.categorias ?? []) {
        if (c.atencao && !fatos.some(([chave]) => chave === c.chave) && !(c.chave === "identidade" && divergem === 0 && ctx.estado?.nome_escolhido)) {
            fatos.push([c.chave, c.titulo, "Resultado Pede Atenção"]);
        }
    }
    return fatos;
}

const plural = (n, um, varios) => `${n} ${n === 1 ? um : varios}`;

// A capa: o anel de nove partes, um aviso só e o contato. O resto fica nas categorias.
const capa = {
    anel(ctx) {
        const respondidas = ctx.categorias.filter(c => c.respostas).length, pedem = ctx.categorias.filter(c => c.atencao).length;
        const arco = (n, tom, d) => `<circle cx="50" cy="50" r="45" style="--n:${n};--d:${d}" data-tom="${tom}"/>`;
        return `<svg viewBox="0 0 100 100" role="img" aria-label="${respondidas} de ${ctx.categorias.length} categorias com resposta, ${pedem} pedem atenção">${ctx.categorias.map((c, n) =>
            arco(n, "falta", 24) + (c.respostas ? arco(n, c.atencao ? "at" : "ok", Math.max(5, 24 * c.respostas / (c.respostas + c.falta)).toFixed(1)) : "")).join("")}</svg>`;
    },
    pontos: fatosDaFicha,
    // Um aviso só. O valor, a situação do CPF e o óbito já estão na lista e em Identidade: no topo, só o que é grave tem nome.
    alerta(ctx) {
        const { esc, icon } = ctx.pecas, { leitura, dados, conta = {} } = ctx;
        const n = fatosDaFicha(ctx).length;
        if (!n) {
            if (!(conta.ok + conta.ler + conta.atencao) && !ctx.categorias.some(c => c.respostas)) return "";
            const falta = conta.sem || ctx.faltas?.length || ctx.categorias.some(c => c.falta || !c.respostas);
            return `<span class="pfSelo" data-tom="ok">${icon("check")}<span>${falta ? "Sem Alerta" : "Nada Consta"}</span></span>`;
        }
        const obito = leitura?.obito?.estado === "at" || dados?.obito === "Óbito registrado";
        const grave = obito ? "Óbito" : leitura?.situacao_cpf?.estado === "at"
            && (ctx.pj ? "CNPJ " : "CPF ") + texto(leitura.situacao_cpf.rotulo).replace(/^(cpf|cnpj|empresa) /i, "");
        const resto = grave ? (n > 1 ? ` e Mais ${n - 1}` : obito ? " Registrado" : "") : n === 1 ? " Ponto de Atenção" : " Pontos de Atenção";
        const nome = (grave || n) + resto;
        return `<button type="button" class="pfSelo" data-tom="at" data-pf-atencao aria-haspopup="dialog" aria-label="${esc(nome)}">${icon("atencao")}<span>${esc(grave || n)}<span class="pfLongo">${esc(resto)}</span></span>${icon("arrow")}</button>`;
    },
    falar(ctx) {
        const marcas = ctx.estado?.marcas ?? {};
        const contatos = ordenarContatos(contatosDaFicha(ctx), marcas);
        const c = contatos.find(c => c.tipo !== "home" && marcas[c.chave] !== "descartado" && linksDoContato(c).length);
        return c ? atalhosContato(c, ctx, true) : "";
    },
    aoFalar(ctx, chave, origem) {
        const contato = contatosDaFicha(ctx).find(c => String(c.chave) === String(chave));
        if (!contato) return;
        comoFoi(ctx, contato, origem?.dataset?.fpTipo ?? tipoTentativa[contato.tipo]);
    },
    // O que a lista de assuntos diz de Contatos e de Vínculos.
    totais(ctx) {
        const contatos = contatosDaFicha(ctx), conta = (tipo, um, varios) => {
            const n = contatos.filter(c => c.tipo === tipo).length;
            return n && plural(n, um, varios);
        };
        const { itens } = pessoasDaFicha(ctx), pistas = itens.filter(n => n.pista).length, ligados = itens.length - pistas;
        return {
            localizar: [conta("telefone", "Telefone", "Telefones"), conta("home", "Endereço", "Endereços")].filter(Boolean).join(" e ") || conta("email", "E-mail", "E-mails"),
            vinculos: ligados > 1 ? ligados + " Pessoas e Empresas" : ligados ? "1 Vínculo" : pistas && plural(pistas, "Pista", "Pistas") + " para Conferir",
        };
    },
};

function valorCampo(campo, escolhido) {
    return nomeDivergente(campo) && campo.valores?.some(v => v.valor === escolhido)
        ? escolhido : campo.escolhido ?? campo.valor;
}
const informadoPorVoce = "Informado por Você";
const compararIdentidade = valor => busca(valor).replace(/[^\p{L}\p{N}]/gu, "");

function gruposIdentidade(ctx) {
    const grupos = ctx.leitura?.identidade?.grupos ?? [];
    const informados = ctx.dados?.informados;
    if (ctx.pj || !informados?.length) return grupos;

    // A leitura usa o rótulo como chave (Mãe vira mae). Gênero vem como Sexo na consulta.
    const restantes = new Map(informados.map(item => [busca(item.label).replaceAll(" ", "_"), item]));
    function combinar(item, campo = { chave: item.campo, rotulo: tituloEstudio(item.label) }) {
        const variantes = campo.valores ?? [];
        const digitado = { valor: item.valor, fontes: [{ nome: informadoPorVoce }] };
        const normalizado = compararIdentidade(item.valor);
        return { ...campo, informado: true, valor: item.valor, valores: [digitado, ...variantes],
            diverge: variantes.some(v => compararIdentidade(v.valor) !== normalizado) };
    }
    function preencher(campo) {
        const chave = campo.chave === "sexo" ? "genero" : campo.chave;
        const item = restantes.get(chave);
        if (!item) return campo;
        restantes.delete(chave);
        return combinar(item, campo);
    }
    const resultado = grupos.map(grupo => ({ ...grupo, campos: grupo.campos.map(preencher) }));
    if (restantes.size) resultado.push({ titulo: informadoPorVoce, campos: [...restantes.values()].map(item => combinar(item)) });
    return resultado;
}

function apoioIdentidade(ctx, campo, esc) {
    // O painel diz de onde veio cada valor. Na grade, a divergência fala mais alto.
    if (campo.diverge) return window.seloResultado(pendente(campo, ctx) ? { estado: "at", texto: "Diverge" } : { estado: "ok", texto: "Conferido" });
    if (campo.informado) return `<small>${informadoPorVoce}</small>`;
    const nomes = new Map((campo.valores ?? []).flatMap(v => v.fontes ?? []).filter(f => f.chave || f.nome).map(f => [f.chave || f.nome, f.nome || f.chave]));
    const fontes = nomes.size;
    if (!fontes) return "";
    return `<small><span class="fpConta">${esc(fontes)} ${fontes === 1 ? "Fonte" : "Fontes"}</span><span class="fpQuem">${esc(fontes === 1 ? [...nomes.values()][0] : fontes + " Fontes")}</span></small>`;
}

const camposIdentidade = ctx => gruposIdentidade(ctx).flatMap(g => g.campos ?? []);
const escolhaDoCampo = (campo, ctx) => nomeDivergente(campo) ? ctx.estado?.nome_escolhido ?? campo.escolhido : campo.escolhido;
// O servidor diz o que ainda falta conferir. Sem ele, diverge e ninguém escolheu.
const pendente = (campo, ctx) => !escolhaDoCampo(campo, ctx) && !!(campo.conferir ?? campo.diverge);

function selosDaFicha(ctx) {
    const { situacao_cpf, obito } = ctx.leitura ?? {};
    const doc = ctx.pj ? "CNPJ" : "CPF";
    const situacao = situacao_cpf?.rotulo || (ctx.pj ? ctx.nos?.get(ctx.rede?.raiz)?.meta?.situacao_cadastral : ctx.dados?.situacao);
    const selos = [{ tom: situacao_cpf?.estado || (!situacao ? "nao" : /^(regular|ativa)$/i.test(situacao) ? "ok" : "at"),
        rotulo: situacao ? doc + " " + texto(situacao).replace(/^(cpf|cnpj|empresa) /i, "") : "Conferir " + doc,
        acao: origem => abrirSelo(ctx, situacao_cpf, origem) }];
    if (ctx.pj) return selos;
    const registro = ctx.dados?.obito;
    const consta = obito ? obito.estado === "at" : registro === "Óbito registrado";
    const sem = obito ? obito.estado === "ok" : registro === "Sem registro de óbito";
    selos.push({ tom: consta ? "at" : sem ? "ok" : "nao",
        rotulo: consta ? "Óbito Registrado" : sem ? "Sem Óbito Registrado" : "Conferir Óbito",
        acao: origem => abrirSelo(ctx, obito, origem) });
    return selos;
}

function abrirSelo(ctx, dado, origem) {
    if (urlResultado(dado?.url) && ctx.abrirResultado) return ctx.abrirResultado(dado.url, origem);
    ctx.irPara?.("identidade");
}

function variantes(ctx, campo, origem) {
    const { esc, icon } = ctx.pecas;
    const corpo = document.createElement("div");
    corpo.className = "fpVariantes";
    const escolhido = escolhaDoCampo(campo, ctx);
    corpo.innerHTML = (campo.valores?.length ? campo.valores : [{ valor: campo.valor }]).map(({ valor, fontes }, i) => `<div>
        <b>${esc(valor || "Não Informado")}</b>
        <ul>${(fontes ?? []).map(f => {
            const nome = esc(texto([f.nome || f.chave, f.data || f.em].filter(Boolean).join(", ")));
            return `<li>${urlResultado(f.url) ? `<a href="${esc(f.url)}">${nome}${icon("arrow")}</a>` : nome}</li>`;
        }).join("")}</ul>
        ${campo.diverge && valor ? botao(valor === escolhido ? "Escolhida" : "Esta É a Certa",
            `data-fp-certa="${i}" aria-pressed="${valor === escolhido}"${valor === escolhido ? " disabled" : ""}`) : ""}
        </div>`).join("");
    const gaveta = globalThis.EstudioGaveta.abrir({ tamanho: "menor", titulo: campo.rotulo, corpo, origem });
    corpo.onclick = async evento => {
        const link = evento.target.closest("a");
        if (link && ctx.abrirResultado && !evento.ctrlKey && !evento.metaKey) {
            evento.preventDefault();
            return ctx.abrirResultado(link.getAttribute("href"), link);
        }
        const b = evento.target.closest("[data-fp-certa]");
        if (!b || corpo.hasAttribute("aria-busy")) return;
        const valor = campo.valores[Number(b.dataset.fpCerta)].valor;
        corpo.setAttribute("aria-busy", "true");
        b.disabled = true;
        try {
            // A escolha refaz a ficha: o painel fecha e a tela nova já chega com o valor certo.
            // A razão social escolhida vale no topo da ficha, onde o nome guardado já é lido.
            const gravar = v => campo.chave === "razao_social" ? ctx.guardar({ nome_escolhido: v }) : ctx.escolherCampo(campo.chave, v);
            if (await gravar(valor) === false) throw Error();
            if (corpo.isConnected) gaveta.fechar();
            ctx.avisoCurto?.(campo.rotulo + ", Escolha Guardada", () => gravar(null));
        } catch {
            corpo.removeAttribute("aria-busy");
            b.disabled = false;
            if (!corpo.querySelector("[role=status]")) corpo.insertAdjacentHTML("beforeend", '<p role="status">Não Foi Possível Guardar a Escolha</p>');
        }
    };
}

function quadroIdentidade(ctx) {
    const itens = selosDaFicha(ctx).map(({ tom, rotulo, acao }, i) => ({
        id: "registro-" + i, titulo: i ? "Óbito" : ctx.pj ? "Situação do CNPJ" : "Situação do CPF",
        tom: tom === "nao" ? "falta" : tom, rotulo: tom === "nao" ? "Não Consultado" : rotulo.replace(/^(CPF|CNPJ|Empresa) |^Óbito (?=em)/, "").replace(/^Sem Óbito.*/, "Sem Registro"),
        acao: tom === "nao" ? origem => ctx.conferirRegistro(i ? ["obito", "obito_registro", "obito_parentescos"] : [ctx.pj ? "cadastro" : "cadastro_pf"], origem) : acao,
        url: (i ? ctx.leitura?.obito : ctx.leitura?.situacao_cpf)?.url, ...(!i && { fonte: ctx.pj ? "cadastro" : "cadastro_pf" }),
    }));
    for (const item of ctx.quadros?.identidade ?? []) {
        if (!/^(?:situacao (?:do )?(?:cpf|cnpj)|obito|cpf|cnpj)$/.test(busca(item.titulo))) itens.push(item);
    }
    return itens;
}

function corpoIdentidade(ctx) {
    const { esc } = ctx.pecas;
    const itens = quadroIdentidade(ctx);
    const quadro = partes.quadro(ctx, "identidade", itens.map(({ acao, ...item }) => acao ? { ...item, abre: item.id } : item));
    const grupos = gruposIdentidade(ctx);
    const campos = grupos.flatMap(g => g.campos);
    return quadro + `<div class="fpGradeIdentidade">${grupos.filter(g => g.campos.length).map(g =>
        `<section><h3>${esc(g.titulo)}</h3><div class="fpCampos">${g.campos.toSorted((a, b) => pendente(b, ctx) - pendente(a, ctx)).map(campo => {
            const valor = valorCampo(campo, ctx.estado?.nome_escolhido);
            return botao(`<small>${esc(campo.rotulo)}</small><b>${esc(valor || (campo.diverge ? "Ver Versões" : "Não Informado"))}</b>
                ${apoioIdentidade(ctx, campo, esc)}`, `data-fp-campo="${campos.indexOf(campo)}" aria-haspopup="dialog"`);
        }).join("")}</div></section>`).join("")}</div>`;
}

const identidade = {
    html: ctx => tela(corpoIdentidade(ctx)),
    ligar(el, ctx) {
        const campos = camposIdentidade(ctx);
        const abre = Object.fromEntries(quadroIdentidade(ctx).filter(i => i.acao).map(i => [i.id, i.acao]));
        const limpar = partes.ligar(el, ctx, { abre });
        const desligar = ouvir(el, "click", evento => {
            const b = evento.target.closest("[data-fp-campo]");
            if (b) variantes(ctx, campos[Number(b.dataset.fpCampo)], b);
        });
        return () => { desligar(); limpar?.(); };
    },
};

// A rua e o número abrem o endereço; o resto vem em linhas. Sem as partes, separa só o que está antes da vírgula.
function lugarDoEndereco(n, valor) {
    if (!n?.logradouro?.trim()) {
        const [rua, ...resto] = texto(valor).split(/,(?!\s*(?:\d|s\/?n\b))\s*/i);
        return { rua, resto: resto.join(", "), dados: resto.length ? [["Endereço", texto(valor)]] : [] };
    }
    const cidade = [n.cidade, n.uf].filter(Boolean).join("/"), cep = String(n.cep ?? "").replace(/^(\d{5})(\d{3})$/, "$1-$2");
    return { rua: [n.logradouro, n.numero].filter(Boolean).join(", "), resto: [n.complemento, n.bairro, cidade].filter(Boolean).join(", "),
        dados: [["Complemento", n.complemento], ["Bairro", n.bairro], ["Cidade", cidade], ["CEP", cep]].filter(([, v]) => v) };
}

function contatosDaFicha(ctx) {
    const itens = [];
    for (const tipo of Object.keys(tiposContato)) {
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
            const item = unicos.get(id) ?? { chave, tipo, valor, apoio: contato.apoio, fontes: new Map(), data: "", previa: n?.previa,
                lugar: tipo === "home" ? lugarDoEndereco(n, valor) : null,
                comuns: n ? (ctx.compartilhados?.(n) ?? []).map(o => o.rotulo).filter(Boolean) : [] };
            if (ctx.estado?.marcas?.[chave] && !ctx.estado?.marcas?.[item.chave]) Object.assign(item, { chave, valor });
            for (const fonte of contato.fontes ?? [e?.fonte, ...(e?.fontes ?? [])]) {
                const original = typeof fonte === "string" ? fonte : fonte?.chave;
                const chaveFonte = original === "cadastro_local" ? "cadastro" : original;
                if (chaveFonte && chaveFonte !== "manual") item.fontes.set(chaveFonte, typeof fonte === "string" ? {} : fonte);
            }
            const data = contato.data ?? e?.visto_em ?? "";
            const ordemData = data.replace(/^(\d{2})\/(\d{2})\/(\d{4})$/, "$3-$2-$1");
            if (!item.ordemData || ordemData > item.ordemData) Object.assign(item, { data, ordemData });
            unicos.set(id, item);
        }
        itens.push(...unicos.values());
    }
    itens.forEach((c, i) => { c.indice = i; });
    return itens;
}
const externo = url => /^https/.test(url) ? 'target="_blank" rel="noopener noreferrer"' : "";
const simboloContato = (glyph, icon) => glyph === "whatsapp" ? globalThis.iconeWhatsapp : icon(glyph);

function linksDoContato(c) {
    const nacional = c.valor.replace(/\D/g, "").replace(/^55(?=\d{10,11}$)/, "");
    if (c.tipo === "telefone") {
        if (!/^(?:\+55)?[\d ().-]+$/.test(c.valor) || !/^[1-9]\d{9,10}$/.test(nacional)) return [];
        return [["Ligar", "telefone", "tel:+55" + nacional], /^[1-9]\d9\d{8}$/.test(nacional) && ["WhatsApp", "whatsapp", "https://wa.me/55" + nacional]].filter(Boolean);
    }
    if (c.tipo === "email") return /^[^\s<>@?]+@[^\s<>@?]+$/.test(c.valor) ? [["E-mail", "email", "mailto:" + encodeURIComponent(c.valor).replace("%40", "@")]] : [];
    return [["Rota", "mapa", "https://www.google.com/maps/search/?api=1&query=" + encodeURIComponent(c.valor)]];
}

// Confirmado primeiro, descartado por último. Entre os outros vale o que mais fontes trazem e o mais novo.
function ordenarContatos(contatos, marcas) {
    const peso = { confirmado: 0, descartado: 2 };
    return [...contatos].sort((a, b) => (peso[marcas[a.chave]] ?? 1) - (peso[marcas[b.chave]] ?? 1)
        || b.fontes.size - a.fontes.size || (b.ordemData || "").localeCompare(a.ordemData || ""));
}

function apoioContato(c, status, ctx) {
    const { esc } = ctx.pecas;
    if (Object.hasOwn(marcasContato, status)) return selo(ctx, ...marcasContato[status]);
    if (c.comuns.length) return `<small data-tom="at">Também de ${esc(texto(c.comuns[0]))}${c.comuns.length > 1 ? ` e mais ${c.comuns.length - 1}` : ""}</small>`;
    const apoio = [c.fontes.size > 0 && plural(c.fontes.size, "Fonte", "Fontes"), c.data].filter(Boolean).join(", ") || c.apoio;
    return apoio ? `<small>${esc(apoio)}</small>` : "";
}

const tipoTentativa = { telefone: "Ligação", email: "E-mail", home: "Visita" };
const tentativa = icone => icone === "whatsapp" ? "WhatsApp" : tipoTentativa[icone] || "Visita";

function comoFoi(ctx, c, tipo) {
    partes.comoFoi(ctx, tipo, async rotulo => {
        if (!rotulo) return ctx.anotarContato(c, null, tipo);
        const marca = ["Atendeu", "Respondeu", "Mora Aqui"].includes(rotulo) ? "confirmado"
            : ["Não Atendeu", "Não Respondeu", "Ninguém Atendeu"].includes(rotulo) ? "sem_resposta" : "descartado";
        if (await ctx.anotarContato(c, marca, tipo + ", " + rotulo) && ctx.estado) (ctx.estado.marcas ??= {})[c.chave] = marca;
    });
}

function atalhosContato(c, ctx, capa = false) {
    const { esc, icon } = ctx.pecas;
    return linksDoContato(c).map(([rotulo, glyph, url]) => {
        const nome = rotulo + " para " + c.valor;
        const atributo = capa ? "data-pf-falar" : "data-fp-falar";
        return `<a class="${capa ? "odBotao" : "fpRedondo"}" href="${esc(url)}" ${atributo}="${esc(c.chave)}" data-fp-tipo="${tentativa(glyph)}"
            aria-label="${esc(nome)}" ${externo(url)}>${simboloContato(glyph, icon)}${capa ? `<span>${rotulo}</span>` : ""}</a>`;
    }).join("");
}

function itemContato(c, ctx) {
    const tipo = tipoTentativa[c.tipo];
    const acoes = linksDoContato(c).map(([titulo, icone, url]) => ({
        titulo, icone, fazer() {
            if (externo(url)) window.open(url, "_blank", "noopener,noreferrer");
            else location.href = url;
            comoFoi(ctx, c, tentativa(icone));
        },
    }));
    if (c.previa?.token && ctx.previaLocal) acoes.push({ titulo: "Ver Imagens", icone: "mapa", fazer: b => abrirEndereco(c, ctx, b) });
    if (globalThis.navigator?.clipboard?.writeText) acoes.push({ titulo: "Copiar", icone: "copiar", async fazer() {
        try {
            await navigator.clipboard.writeText(c.valor);
            ctx.avisoCurto?.("Copiado");
        } catch { ctx.avisoCurto?.("Não Foi Possível Copiar"); }
    } });
    acoes.push({ titulo: "Como Foi?", icone: "note", fazer: () => comoFoi(ctx, c, tipo) });
    if (ctx.tarefa) acoes.push({ titulo: "Criar Tarefa", icone: "tarefa",
        fazer: origem => ctx.tarefa({ titulo: tiposContato[c.tipo].titulo + " de " + ctx.nome, descricao: c.valor, origem }) });
    const marca = ctx.estado?.marcas?.[c.chave];
    if (marca && ctx.marcarContato) acoes.push({ titulo: "Limpar Marcação", icone: "cross", fazer: () => ctx.marcarContato(c.chave, null) });
    const fontes = [...c.fontes].map(([chave, f]) => f.nome || ctx.marcas?.[chave]?.nome || chave);
    const dados = [...(c.lugar?.dados ?? []), ["Fontes", fontes.join(", ") || "Não Informado"]];
    if (c.data) dados.push(["Visto em", c.data]);
    if (c.comuns.length) dados.push(["Também de", c.comuns.join(", ")]);
    return { id: c.indice, tipo: tiposContato[c.tipo].titulo, titulo: c.lugar?.rua || c.valor, apoio: c.lugar?.resto || tiposContato[c.tipo].titulo, dados, acoes, selo: Object.hasOwn(marcasContato, marca) ? marcasContato[marca] : undefined };
}

function gruposContato(ctx) {
    const marcas = ctx.estado?.marcas ?? {};
    const contatos = ordenarContatos(contatosDaFicha(ctx), marcas);
    const grupos = Object.entries({ telefone: "Telefones", email: "E-mails", home: "Endereços" }).map(([id, titulo]) => ({
        id, titulo, tom: "in", contatos: contatos.filter(c => c.tipo === id),
    })).filter(g => g.contatos.length);
    // Reserva uma linha para cada tipo disponível.
    let vagas = 5;
    grupos.forEach((g, i) => {
        g.n = Math.min(g.contatos.length, vagas - (grupos.length - i - 1));
        vagas -= g.n;
    });
    return grupos;
}

function listaContatos(ctx, grupos) {
    const { esc, icon } = ctx.pecas;
    return grupos.map(({ id, titulo, contatos, n }) => {
        const linhas = contatos.slice(0, n).map((c, posicao) => {
            const status = ctx.estado?.marcas?.[c.chave];
            const { rua, resto } = c.lugar ?? { rua: c.valor };
            const mapa = c.previa?.token && ctx.previaLocal ? `<button type="button" class="fpMapa" data-fp-mapa="${esc(c.previa.token)}"
                ${posicao < 2 ? "data-fp-ja" : ""} aria-haspopup="dialog" aria-label="Ver ${esc(rua)} do Alto e da Rua">
                <span>${icon("pin")}${posicao < 2 ? "" : "Ver Imagem"}</span></button>` : "";
            return `<li class="fpContato ${c.tipo === "home" ? "fpEndereco" : ""}" data-fp-marca="${esc(status || "")}">
                ${mapa}<button type="button" class="fpAbre" data-fq-item="${c.indice}" aria-haspopup="dialog"><b>${esc(rua)}</b>
                ${resto ? `<small>${esc(resto)}</small>` : ""}${apoioContato(c, status, ctx)}</button>${atalhosContato(c, ctx)}</li>`;
        });
        return `<section class="fpGrupo"><h3>${contatos.length === 1 ? tiposContato[id].titulo : titulo}</h3>
            <ul class="fpCaixa">${linhas.join("")}</ul>${n < contatos.length ? botao("Ver Mais " + (contatos.length - n), `data-fq-grupo="${id}"`) : ""}</section>`;
    }).join("");
}

// O endereço de perto: satélite e, pedida só agora, a fachada com a data da foto.
async function abrirEndereco(c, ctx, origem) {
    const { esc } = ctx.pecas, corpo = document.createElement("div");
    corpo.className = "modoEstudio fpLugar";
    corpo.innerHTML = `<p><b>${esc(c.lugar.rua)}</b>${c.lugar.resto ? `<br>${esc(c.lugar.resto)}` : ""}</p><p role="status">Buscando a Imagem</p>`;
    globalThis.EstudioGaveta.abrir({ titulo: "Endereço", corpo, origem });
    const previa = await ctx.previaLocal(c.previa.token, true).catch(() => null);
    const figura = (imagem, legenda) => `<figure><img src="${esc(imagem)}" alt="" width="640" height="320"><figcaption>${esc(legenda)}</figcaption></figure>`;
    const ausente = { sem_cobertura: "O Google não tem foto desta rua.", endereco_impreciso: "Falta o número exato para mostrar a fachada." };
    corpo.lastElementChild.outerHTML = !previa ? '<p role="status">Imagem Indisponível</p>'
        : (previa.fachada ? figura(previa.fachada.preview, previa.fachada.capturada_em_rotulo ? "Vista da Rua, foto de " + previa.fachada.capturada_em_rotulo : "Vista da Rua, data da foto não informada")
            : ausente[previa.fachada_ausente] ? `<p>${ausente[previa.fachada_ausente]}</p>` : "")
        + figura(previa.satelite.preview, previa.ponto?.precisao === "aproximada" ? "Vista do Alto, centro da região" : "Vista do Alto");
}

const localizar = {
    html(ctx) {
        const grupos = gruposContato(ctx);
        return tela(partes.quadro(ctx, "localizar") + (grupos.length ? `<div class="fpContatos">${listaContatos(ctx, grupos)}</div>` : ""));
    },
    ligar(el, ctx) {
        const grupos = gruposContato(ctx);
        const itens = grupos.flatMap(g => g.contatos.slice(0, g.n).map(c => itemContato(c, ctx)));
        const outros = grupos.filter(g => g.n < g.contatos.length).map(g => ({
            id: g.id, titulo: g.titulo, itens: g.contatos.slice(g.n).map(c => itemContato(c, ctx)),
        }));
        const limpar = partes.ligar(el, ctx, { grupos: outros, itens });
        const contatos = grupos.flatMap(g => g.contatos);
        const imagens = new Map();
        let ativo = true;
        el.querySelectorAll("[data-fp-ja]").forEach(async b => {
            const token = b.dataset.fpMapa;
            if (!imagens.has(token)) {
                imagens.set(token, ctx.previaLocal(token).catch(() => null));
            }
            const satelite = (await imagens.get(token))?.satelite;
            if (!ativo || !b.isConnected) return;
            // Sem imagem, o cartão fica só com o endereço.
            if (!satelite) return b.remove();
            const imagem = new Image(640, 320);
            imagem.alt = "";
            imagem.src = satelite.preview;
            imagem.onload = () => b.replaceChildren(imagem);
            imagem.onerror = () => b.remove();
        });
        const desligar = ouvir(el, "click", evento => {
            const b = evento.target.closest("[data-fp-falar], [data-fp-mapa]");
            if (!b) return;
            if (b.dataset.fpMapa) {
                const c = contatos.find(c => c.previa?.token === b.dataset.fpMapa);
                if (c) abrirEndereco(c, ctx, b);
            } else capa.aoFalar(ctx, b.dataset.fpFalar, b);
        });
        return () => { ativo = false; desligar(); limpar?.(); };
    },
};

const percentual = new Intl.NumberFormat("pt-BR", { maximumFractionDigits: 4 });

const rotuloParte = parte => percentual.format(parte) + "%";

function pessoasDaFicha(ctx) {
    const leitura = ctx.leitura?.vinculos ?? {};
    const nos = leitura.nos ?? {};
    const mapa = new Map();
    const ausentes = new Set();
    const nomes = new Set();
    function incluir(n, e, grupo, perfil) {
        const id = String(n.id);
        if (!n.id || id === ctx.rede?.raiz) return;
        const dado = nos[id] ?? {};
        const nome = String(dado.nome || n.rotulo || "").trim();
        if (!nome || /^(?:sem nome|nao informado|masc_\w+|[\d ./*-]+)$/i.test(busca(nome))) {
            if (!e.hipotese) ausentes.add(id);
            return;
        }
        const pista = !!e.hipotese || !!dado.hipotese || !!dado.pista || (!nos[id] && grupo === "others");
        const familia = grupo === "family" && !ctx.pj && !id.startsWith("pj_");
        const documento = n.documento || (/^(?:pf|pj)_/.test(id) ? id.slice(3) : "");
        const no = mapa.get(id) ?? { id, nome, pista, familia, motivos: new Set(), fontes: new Set(), documento,
            tipo: identidadeEstudio.tipo(n.tipo_pessoa || dado.tipo_pessoa, documento),
            perfil: perfil ?? ctx.perfis?.[id] ?? n.pessoa_id,
            desde: dado.desde || e.desde, situacao: dado.situacao, parte: dado.percentual };
        if (!pista) {
            no.pista = false;
            no.familia ||= familia;
        }
        for (const motivo of [dado.motivo, e.rotulo, e.explicacao].filter(Boolean)) no.motivos.add(texto(motivo));
        for (const fonte of [e.fonte_rotulo || e.fonte, ...(e.fontes ?? []), ...(dado.fontes ?? [])]) {
            const chave = typeof fonte === "string" ? fonte : fonte?.nome || fonte?.chave;
            if (chave) no.fontes.add(ctx.marcas?.[chave]?.nome || chave);
        }
        if (!pista) nomes.add(busca(nome));
        ausentes.delete(id);
        mapa.set(id, no);
    }
    for (const grupo of ["family", "company", "others"]) {
        for (const { n, e, perfil } of ctx.grupos?.[grupo] ?? []) if (n) incluir(n, e ?? {}, grupo, perfil);
    }
    for (const [id, dado] of Object.entries(nos)) {
        if (mapa.has(id)) continue;
        // Ao identificar um sócio, o grafo pode substituir o id mascarado pelo do CPF.
        if (id.startsWith("masc_") && dado.nome && nomes.has(busca(dado.nome))) continue;
        const no = ctx.nos?.get(id) ?? { id, rotulo: dado.nome };
        incluir(no, { fonte: ctx.pj ? "Cadastro" : id.startsWith("pj_") ? "Participação Societária" : "Pesquisa de Parentes" }, no.tipo_pessoa === "PJ" || ctx.pj || id.startsWith("pj_") ? "company" : "family");
    }
    for (const [tipo, motivo] of Object.entries({ telefone: "Mesmo Telefone", email: "Mesmo E-mail", home: "Mesmo Endereço" })) {
        for (const { n, e } of ctx.grupos?.[tipo] ?? []) {
            for (const outro of ctx.compartilhados?.(n) ?? []) incluir(outro, { hipotese: true, rotulo: motivo, fonte_rotulo: e?.fonte_rotulo }, "others");
        }
    }
    return { itens: [...mapa.values()], semNome: Math.max(ausentes.size, Number(leitura.sem_nome) || 0) };
}

function acaoFichaLigada(ctx, no) {
    if (idPositivo(no.perfil) && ctx.abrirPerfil) {
        return { titulo: "Abrir Ficha", icone: "doc", fazer() {
            globalThis.EstudioGaveta.fechar();
            ctx.abrirPerfil(no.perfil);
        } };
    }
    if (globalThis.EstudioAlvos?.botaoAchado(no.documento, no.nome, ctx.nome)) {
        return { titulo: "Adicionar Como Alvo", icone: "plus", fazer: foco =>
            globalThis.EstudioAlvos.abrir({ valor: no.documento, nome: no.nome, achado: (no.pista ? "Pista" : "Vínculo") + " de " + ctx.nome, foco }) };
    }
}

function itemVinculo(ctx, no, pessoas) {
    const motivo = [...no.motivos].join(", ") || "Não Informado";
    const dados = [["Motivo", motivo], ["Fontes", [...no.fontes].join(", ") || "Não Informado"]];
    if (no.desde) dados.push(["Desde", no.desde]);
    if (no.situacao) dados.push(["Situação", no.situacao]);
    if (!no.pista && Number.isFinite(no.parte) && no.parte >= 0 && no.parte <= 100) dados.push(["Participação", rotuloParte(no.parte)]);
    for (const l of ctx.leitura?.vinculos?.ligados ?? []) {
        const outro = l.de === no.id ? l.para : l.para === no.id ? l.de : null;
        if (!no.pista && outro && pessoas.has(outro)) dados.push([l.motivo || "Também em", pessoas.get(outro)]);
    }
    const abrir = acaoFichaLigada(ctx, no);
    const acoes = abrir ? [abrir] : [];
    if (idPositivo(no.perfil) && ctx.consultar) {
        acoes.push({ titulo: "Consultar", icone: "busca", fazer: origem => ctx.consultar({ pessoaId: Number(no.perfil), nova: true }, origem) });
    }
    return { id: no.id, titulo: no.nome, apoio: [...no.motivos][0], dados, acoes, selo: no.pista ? ["in", "Pista"] : undefined };
}

function gruposVinculos(ctx) {
    const { itens, semNome } = pessoasDaFicha(ctx);
    const pessoas = new Map(itens.filter(n => !n.pista).map(n => [n.id, n.nome]));
    const grupos = ["Família", "Empresas", "Pistas"].map((titulo, id) => ({
        id, titulo, categoria: ["pessoa", "empresa", "rede"][id],
        itens: itens.filter(n => (n.pista ? 2 : n.familia ? 0 : 1) === id).map(n => itemVinculo(ctx, n, pessoas)),
    }));
    return { grupos, semNome };
}

const vinculos = {
    html(ctx) {
        const { grupos, semNome } = gruposVinculos(ctx);
        const aviso = semNome ? `<p class="fpVazio">${plural(semNome, "registro veio", "registros vieram")} sem nome.</p>` : "";
        return tela(partes.quadro(ctx, "vinculos") + partes.grupos(ctx, grupos) + aviso);
    },
    ligar(el, ctx) {
        return partes.ligar(el, ctx, gruposVinculos(ctx));
    },
};

const etapas = ["achado", "lida", "dona", "vendeu"];
const tiposImovel = /^imovel_(matriculado|urbano|rural|uniao|iptu)$/;

function cartoesBens(ctx) {
    const imoveis = ctx.imoveis ?? [];
    const outros = (ctx.grupos?.asset ?? []).filter(({ n }) => !imoveis.length || !tiposImovel.test(n.bem?.tipo));
    return [...imoveis, ...outros.map(({ n, e }) => ({
        titulo: n.rotulo, endereco: n.sub, apoio: e.rotulo, tipo: n.bem?.tipo, id: n.id, bem_id: n.bem?.id,
    }))];
}

function outrosBens(ctx) {
    const lista = [...(ctx.leitura?.outros_bens ?? [])];
    for (const [tipo, titulo] of [["marca", "Marcas"], ["credito", "Valores a Receber"]]) {
        if (ctx.leitura?.outros_bens?.some(g => g.tipo === tipo)) continue;
        const itens = cartoesBens(ctx).filter(b => b.tipo === tipo);
        if (itens.length) lista.push({ tipo, rotulo: titulo, itens });
    }
    return lista.map(({ tipo, rotulo, itens }) => ({
        id: tipo, titulo: rotulo, tom: "in",
        itens: itens.map(i => ({
            id: i.id, titulo: texto(i.titulo), apoio: i.apoio, dados: [["Consulta", i.em]],
            acoes: urlResultado(i.url) && ctx.abrirResultado ? [{ titulo: "Ver Consulta", icone: "doc", fazer: b => ctx.abrirResultado(i.url, b) }] : [],
        })),
    }));
}

function quadroBens(ctx) {
    const itens = [...(ctx.quadros?.bens ?? [])];
    for (const grupo of outrosBens(ctx)) {
        const { id, titulo, itens: registros } = grupo;
        const buscaTipo = { marca: /marca|inpi/, credito: /receber|bcb/, veiculo: /veiculo|placa/ }[id];
        const indice = itens.findIndex(i => buscaTipo?.test(busca(i.titulo)));
        const item = { ...itens[indice], id, titulo: id === "credito" ? "Valores a Receber" : id === "marca" ? "Marcas" : "Veículos", ...(id === "marca" && { logo: "/images/orgaos/inpi.svg" }),
            tom: "in", rotulo: registros.length ? plural(registros.length, "Registro", "Registros") : titulo, abre: "outro-" + id };
        if (indice >= 0) itens[indice] = item;
        else itens.push(item);
    }
    return itens;
}

function precoAtalho(ctx, chave) {
    const preco = ctx.precoDe?.([chave]);
    if (preco) return preco;
    const custo = ctx.faltas?.find(f => f.chave === chave)?.custo;
    if (custo?.tipo === "gratis") return "Grátis";
    if (custo?.tipo === "cota") return "Na Cota";
    if (custo?.tipo === "preco" && custo.valor != null) return ctx.pecas.dinheiro(custo.valor);
}

const IMOVEIS_A_VISTA = 6;

// A frase que abre a gaveta: de quem é e se há algum problema. Só afirma o que a matrícula disse.
function conclusaoDoBem(ctx, etapa, { penhora, onus = [] } = {}, { uniao, achar } = {}) {
    const dele = ctx.pj ? "da empresa" : ctx.feminino === true ? "dela" : ctx.feminino === false ? "dele" : "desta pessoa";
    if (uniao) return ["in", `Imóvel da União, em uso no nome ${ctx.pj ? "da empresa" : dele}.`];
    if (etapa === "vendeu") return ["in", `Já foi ${dele}. Não é mais.`];
    if (etapa === "lida") return ["in", `A matrícula foi lida e não confirma que é ${dele}.`];
    if (etapa !== "dona" && achar) return ["in", `A prefeitura cobra o IPTU ${dele}. Quem confirma o dono é a matrícula.`];
    if (etapa !== "dona") return ["in", `Pode ser ${dele}. A matrícula confirma.`];
    if (penhora) return ["at", `É ${dele}, mas está com penhora.`];
    if (onus.length) return ["at", `É ${dele}, mas tem ${onus.length > 1 ? onus.length + " ônus" : onus[0].toLowerCase()}.`];
    return penhora === false ? ["ok", `É ${dele} e não tem penhora.`] : ["in", `É ${dele}. A leitura não diz se há penhora.`];
}

// Leitura de mais de 30 dias pode não valer mais. A recente não precisa de aviso.
function avisoDaLeitura(data) {
    const [dia, mes, ano] = String(data ?? "").split("/").map(Number);
    const dias = ano ? Math.floor((Date.now() - new Date(ano, mes - 1, dia)) / 864e5) : 0;
    if (dias <= 30) return "";
    const meses = Math.floor(dias / 30), tempo = meses < 12 ? plural(meses, "mês", "meses") : plural(Math.floor(dias / 365) || 1, "ano", "anos");
    return `<p class="fpAvisoBem">Matrícula de ${tempo} atrás. Consulte de novo antes de fechar negócio.</p>`;
}

// As consultas que servem a este imóvel, com preço. O servidor diz quais já foram feitas e o dado que falta.
const CONSULTAS_A_VISTA = 4;
async function consultasDoBem(ctx, bem, el, gaveta) {
    const { esc, icon, iconeCategoria } = ctx.pecas, { principal } = gaveta;
    const { barra, caixa, repetir } = esqueletoEstudio;
    const titulo = "<h3>Consultas deste Imóvel</h3>";
    const aguarda = principal?.hasAttribute("disabled");
    el.innerHTML = titulo + `<div class="fqCaixa" aria-hidden="true">${repetir(3, () => `<div class="fqLinha">${caixa(38, 38, 12)}<span class="fqTexto"><b>${barra(140)}</b><small>${barra(170)}</small></span>${barra(56)}</div>`)}</div>`;
    const lidos = ctx.imoveisLidos ??= new Map();
    let dados;
    try {
        if (!lidos.has(bem.bem_id)) lidos.set(bem.bem_id, ctx.imovel(bem.bem_id));
        dados = await lidos.get(bem.bem_id);
    } catch {
        lidos.delete(bem.bem_id);
        if (!gaveta.vigente()) return;
        el.innerHTML = titulo + '<p class="fpMotivo">As consultas não carregaram. Abra o imóvel para tentar de novo.</p>';
        return;
    }
    if (!gaveta.vigente()) return;
    const consultas = (dados.consultas ?? []).filter(c => ["consultar", "falta"].includes(c.estado) && c.fontes?.length);
    const pedir = (c, origem) => c.falta && imovelEstudio.editavel(c.falta.campo)
        ? imovelEstudio.informar({ consulta: c, titulo: texto(bem.titulo), origem, gravar: valor => ctx.imovel(bem.bem_id, valor),
            pronto(novo) { lidos.set(bem.bem_id, Promise.resolve(novo)); gaveta.reabrir(); } })
        : ctx.consultar({ fontes: c.fontes, campos: c.campos }, origem);
    const matricula = consultas.find(c => c.chave === "matricula");
    const busca = aguarda && bem.achar && (dados.consultas ?? []).find(c => c.chave === "matricula" && c.abrir);
    if (busca) {
        // A busca no cartório já foi feita: o botão abre o resultado, sem cobrar de novo.
        principal.disabled = false;
        principal.querySelector("b").textContent = "Ver Busca no Cartório";
        principal.onclick = e => { e.stopPropagation(); globalThis.EstudioGaveta.fechar(); location.hash = busca.abrir; };
    } else if (aguarda) {
        principal.disabled = !matricula;
        if (matricula) {
            if (matricula.estado === "consultar") principal.insertAdjacentHTML("beforeend", partes.preco(ctx, matricula.selo));
            principal.onclick = e => { e.stopPropagation(); pedir(matricula, principal); };
        }
    }
    // Ler a matrícula já é o botão azul, menos no imóvel que já foi lido.
    const outras = consultas.filter(c => c !== matricula || !(aguarda || bem.atalho))
        .map(c => c === matricula ? { ...c, titulo: "Ler Matrícula de Novo", apoio: "Dono e Ônus Atualizados" } : c)
        .sort((a, b) => !!a.falta - !!b.falta);
    const aviso = busca ? "" : aguarda && !matricula ? "A consulta da matrícula está indisponível agora."
        : aguarda && matricula.falta ? `Para ler a matrícula, informe: ${matricula.falta.rotulo}.` : "";
    const vistas = outras.slice(0, CONSULTAS_A_VISTA);
    el.innerHTML = (aviso ? `<p class="fpMotivo">${esc(aviso)}</p>` : "") + (outras.length ? titulo + `<div class="fqCaixa">${vistas.map((c, i) =>
        `<button type="button" class="fqLinha" data-fp-consulta="${i}" aria-haspopup="dialog">${iconeCategoria(c.icone)}<span class="fqTexto"><b>${esc(c.titulo)}</b><small>${esc(c.falta ? "Informar " + c.falta.rotulo : c.apoio)}</small></span>
            ${c.falta ? "" : partes.preco(ctx, c.selo)}<span class="fqIcone" aria-hidden="true">${icon("arrow")}</span></button>`).join("")}</div>` : "");
    el.onclick = e => {
        const b = e.target.closest("[data-fp-consulta]");
        if (b) { e.stopPropagation(); pedir(vistas[b.dataset.fpConsulta], b); }
    };
}

// Cada bem é uma linha com um selo. As etapas, o valor e as ações ficam na gaveta.
function itensBens(ctx) {
    const leituras = ctx.leitura?.bens ?? {}, imoveis = ctx.imoveis ?? [];
    const cartoes = cartoesBens(ctx).filter(b => !["marca", "credito"].includes(b.tipo) && !ctx.leitura?.outros_bens?.some(g => g.tipo === b.tipo));
    return cartoes.map((bem, posicao) => {
        const leitura = leituras[bem.bem_id] ?? leituras[bem.id];
        const imovel = imoveis.includes(bem) || tiposImovel.test(bem.tipo);
        const nivel = etapas.indexOf(leitura?.etapa ?? { confirmado: "dona", falta: "achado", foi: "vendeu" }[bem.situacao]);
        const titularidade = ctx.pj ? "É Proprietária" : ctx.feminino === true ? "É Dona" : ctx.feminino === false ? "É Dono" : "Titular";
        const lerOuAchar = bem.achar ? "Achar Matrícula" : "Ler Matrícula";
        const vendeu = leitura?.etapa === "vendeu" ? "Já Vendeu" : "Já Foi Titular";
        const passos = ["Achado", leitura?.lida_em ? "Lida em " + leitura.lida_em : nivel > 0 ? "Matrícula Lida" : lerOuAchar,
            nivel === 3 ? vendeu : nivel === 2 ? (titularidade === "Titular" ? "Titularidade Confirmada" : titularidade) : "Confirmar Titularidade"];
        const onus = leitura?.onus ?? [], penhora = leitura?.penhora;
        const estado = !imovel ? undefined : bem.uniao ? ["in", "Da União"] : nivel === 3 ? ["in", vendeu] : penhora ? ["at", "Com Penhora"] : onus.length ? ["at", "Com Ônus"]
            : nivel < 1 ? ["falta", lerOuAchar] : penhora === false ? ["ok", "Sem Penhora"] : nivel === 2 ? ["ok", titularidade] : ["in", "Matrícula Lida"];
        const linhasDoBem = (bem.linhas ?? []).map(f => [f.rotulo, f.valor]);
        const dados = [["Endereço", imovel && !linhasDoBem.some(([, v]) => v === bem.endereco) && bem.endereco], ["Detalhe", !imovel && bem.endereco && bem.apoio],
            ["Dívida Garantida", leitura?.divida], ...linhasDoBem].filter(([, v]) => v != null && v !== false && v !== "");
        const valor = [leitura?.valor != null && ctx.pecas.dinheiro(leitura.valor), leitura?.ano].filter(Boolean).join(", ");
        // Cada ônus aparece uma vez, a penhora primeiro. Sem ônus, a ausência de penhora também informa.
        const nomesOnus = [...new Set([...(penhora ? ["Penhora"] : []), ...onus.map(t => tituloEstudio(t))])];
        const marcas = nomesOnus.length ? nomesOnus.map(t => ["at", t]) : penhora === false ? [["ok", "Sem Penhora"]] : [];
        const [tomFrase, frase] = imovel ? conclusaoDoBem(ctx, etapas[nivel], leitura, bem) : [];
        // O cartão do imóvel, com o desenho, mora na gaveta.
        const fatos = [bem.endereco && bem.apoio, valor].filter(Boolean).map(v => `<small>${ctx.pecas.esc(texto(v))}</small>`).join("")
            + (marcas.length ? `<div class="fpMarcas">${marcas.map(([tom, t]) => selo(ctx, tom, t)).join("")}</div>` : "");
        const cartao = () => `<p class="fpConclusao" data-tom="${tomFrase}">${ctx.pecas.esc(frase)}</p><article class="fpBem">${globalThis.maqueteEstudio ? `<div class="fpMaquete">${globalThis.maqueteEstudio(bem.desenho || "pista")}</div>` : ""}
            ${fatos && `<div class="fpFatosBem">${fatos}</div>`}${bem.uniao ? "" : partes.passos(passos, Math.min(3, nivel + 1))}</article>`;
        const preco = imoveis.includes(bem) && bem.atalho?.chave && precoAtalho(ctx, bem.atalho.chave);
        return {
            id: "bem-" + posicao, titulo: texto(bem.titulo), apoio: texto(bem.endereco || bem.apoio), selo: estado, dados,
            ...(!imovel && { categoria: /veiculo|placa/.test(bem.tipo) ? "carro" : "bens" }),
            topo: imovel ? cartao()
                + avisoDaLeitura(leitura?.lida_em) : "",
            ...(imovel && idPositivo(bem.bem_id) && ctx.imovel && ctx.consultar && { extra: (el, gaveta) => consultasDoBem(ctx, bem, el, gaveta) }),
            ...(imovel && { lista: () => itensBens(ctx).filter(x => x.lista) }),
            acoes: [
                preco && ctx.consultar && { titulo: "Ler Matrícula", icone: "busca", preco, fazer: b => ctx.consultar({ fontes: [bem.atalho.chave], campos: bem.atalho.campos }, b) },
                !preco && imoveis.includes(bem) && nivel < 1 && !bem.uniao && ctx.imovel && ctx.consultar && idPositivo(bem.bem_id)
                    && { titulo: lerOuAchar, icone: "busca", espera: true, fazer() {} },
                imovel && idPositivo(bem.bem_id) && { titulo: "Abrir Imóvel", icone: "casa", fazer() {
                    globalThis.EstudioGaveta.fechar();
                    location.hash = "#imovel/" + bem.bem_id;
                } },
            ].filter(Boolean),
        };
    });
}

const bens = {
    html(ctx) {
        const itens = itensBens(ctx), outros = quadroBens(ctx);
        const lista = itens.length ? partes.secoes(ctx, "bens", [{ total: itens.length,
            itens: itens.slice(0, IMOVEIS_A_VISTA), todas: itens.length > IMOVEIS_A_VISTA && "bens-todos", verTodas: "Ver Todos os" }]) : "";
        return tela(partes.quadro(ctx, "bens", outros, lista));
    },
    ligar(el, ctx) {
        const itens = itensBens(ctx);
        const abre = Object.fromEntries([
            ...outrosBens(ctx).map(g => ["outro-" + g.id, b => partes.abrirGrupo(ctx, g, b)]),
            // O preço chega depois da tela: o item é montado de novo no toque.
            ...itens.map((item, i) => [item.id, b => partes.abrirItem(ctx, itensBens(ctx)[i], b)]),
            ["bens-todos", b => partes.abrirGrupo(ctx, { id: "bens", titulo: "Bens", itens: itensBens(ctx) }, b)],
        ]);
        return partes.ligar(el, ctx, { abre });
    },
};

export { acaoFichaLigada, pessoasDaFicha };
export const fichaPessoa = { capa, identidade, localizar, vinculos, bens };
