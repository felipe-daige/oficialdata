const tiposContato = {
    telefone: { titulo: "Telefone", icone: "telefone", respostas: ["Atendeu", "Não Atendeu", "Número Errado"] },
    email: { titulo: "E-mail", icone: "email", respostas: ["Respondeu", "Não Respondeu", "Voltou"] },
    home: { titulo: "Endereço", icone: "pin", respostas: ["Mora Aqui", "Ninguém Atendeu", "Não Mora Mais"] },
};
const marcasContato = {
    confirmado: ["ok", "Você confirmou"],
    sem_resposta: ["nao", "Sem resposta"],
    descartado: ["at", "Descartado"],
};
const semDados = '<p class="fpVazio">Não Informado</p>';
const secao = (titulo, conteudo) => `<section class="fpCaixa"><h3>${titulo}</h3>${conteudo}</section>`;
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
function fatosDaFicha({ leitura, pj, feminino, pecas: { dinheiro } }) {
    const { dividas: d, credito: c, integridade: i, processos: p, certidoes, identidade: id } = leitura ?? {};
    const abertas = (d?.itens ?? []).filter(x => x.fora !== "pago").length;
    const listas = (i?.listas ?? []).filter(l => l.estado === "at").length;
    const pedem = (certidoes ?? []).filter(x => x.estado === "at").length;
    const divergem = (id?.grupos ?? []).flatMap(g => g.campos ?? []).filter(x => x.diverge).length;
    const re = pj ? "Parte Ré" : feminino === true ? "Ré" : feminino === false ? "Réu" : "Parte Ré";
    return [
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
}

const plural = (n, um, varios) => `${n} ${n === 1 ? um : varios}`;

// A capa: o anel de nove partes, um fato só e o contato. O resto fica nas categorias.
const capa = {
    anel(ctx) {
        const respondidas = ctx.categorias.filter(c => c.respostas).length, pedem = ctx.categorias.filter(c => c.atencao).length;
        const arco = (n, tom, d) => `<circle cx="50" cy="50" r="45" style="--n:${n};--d:${d}" data-tom="${tom}"/>`;
        return `<svg viewBox="0 0 100 100" role="img" aria-label="${respondidas} de ${ctx.categorias.length} categorias com resposta, ${pedem} pedem atenção">${ctx.categorias.map((c, n) =>
            arco(n, "falta", 24) + (c.respostas ? arco(n, c.atencao ? "at" : "ok", Math.max(5, 24 * c.respostas / (c.respostas + c.falta)).toFixed(1)) : "")).join("")}</svg>`;
    },
    destaque(ctx) {
        const { esc, icon } = ctx.pecas, { ok, ler, sem, atencao } = ctx.conta, fatos = fatosDaFicha(ctx);
        const respostas = ok + ler + atencao;
        const frase = (tom, titulo, apoio, ir) => `<${ir ? `button type="button" data-pf-ir="${ir}"` : "div"} class="pfFato" data-tom="${tom}">
            <strong>${titulo}</strong><span>${apoio}</span></${ir ? "button" : "div"}>`;
        const mais = (texto, ir) => `<button type="button" class="pfMais" ${ir}>${texto}${icon("arrow")}</button>`;
        if (!respostas) return `<p class="pfPergunta">O que você quer saber sobre ${esc(ctx.nome.split(" ")[0])}?</p>`;
        if (fatos.length || atencao) {
            const [chave, valor, apoio] = fatos[0] ?? ["", atencao, atencao === 1 ? "Resultado Pede Atenção" : "Resultados Pedem Atenção"];
            const resto = fatos.length - 1;
            return frase("at", esc(valor), esc(apoio), chave) + (resto > 0 ? mais(`E mais ${plural(resto, "ponto", "pontos")} de atenção`, "data-pf-atencao") : "");
        }
        if (respostas < 5) return frase("falta", "Ainda Sem Conclusão", `${plural(respostas, "resposta", "respostas")} até agora. Complete a ficha para saber mais.`, "falta");
        const resta = [ler && ler + " para ler", sem && sem + " sem resposta"].filter(Boolean).join(" e ");
        return ok ? frase("ok", icon("check") + "Nada Consta", `Sem registro em ${plural(ok, "consulta", "consultas")}.`) + (resta ? mais(resta, 'data-pf-ir="falta"') : "")
            : frase("falta", "Ainda Sem Conclusão", resta + ".", "falta");
    },
    // Falar com a pessoa a um toque. Sem telefone, o e-mail.
    falar(ctx) {
        const { esc, icon } = ctx.pecas, marcas = ctx.estado?.marcas ?? {};
        const servem = ordenarContatos(contatosDaFicha(ctx), marcas).filter(c => marcas[c.chave] !== "descartado").map(c => [c, linksDoContato(c)]);
        const [contato, links] = servem.find(([c, l]) => c.tipo === "telefone" && l.length) ?? servem.find(([c, l]) => c.tipo === "email" && l.length) ?? [];
        return contato ? links.map(([rotulo, glyph, url]) => `<a class="odBotao" href="${esc(url)}" data-pf-falar="${esc(contato.chave)}" ${externo(url)}>${simboloContato(glyph, icon)}${rotulo}</a>`).join("") : "";
    },
    // Depois da ligação, a linha do contato já está aberta perguntando como foi.
    aoFalar(ctx, chave, el) {
        tentados.add(chaveTentativa(ctx, chave));
        const item = [...el.querySelectorAll("[data-fp-contato]")].find(c => c.dataset.fpContato === chave);
        if (!item || item.dataset.fpMarca in marcasContato) return;
        item.setAttribute("data-fp-tentado", "");
        item.querySelector("[data-fp-abre]").setAttribute("aria-expanded", "true");
        item.querySelector(".fpDetalhe").hidden = false;
        item.scrollIntoView({ block: "center" });
    },
    totais: ctx => ({ localizar: contatosDaFicha(ctx).length, vinculos: elosVinculos(ctx).length }),
};

const resumo = {
    html(ctx) {
        const { compacta } = ctx.pecas;
        const passos = (ctx.leitura?.passos ?? []).slice(0, 3);
        return tela(`<div class="fpResumoColunas" ${ctx.blocos?.cruzamentos ? "" : "data-uma"}><div data-fp-atencao>${secao("Pede Atenção", ctx.blocos?.atencao || semDados)}</div>
                ${ctx.blocos?.cruzamentos ? secao("Cruzamentos", ctx.blocos.cruzamentos) : ""}</div>
            <section class="fpCaixa fpIndice"><h3>Nesta Ficha</h3>${ctx.categorias.map(c => compacta({ titulo: c.titulo, detalhe: c.resposta || "Ainda Não Consultado",
                simbolo: categoria(c.chave), selo: c.atencao ? selo(ctx, "at", "Atenção") : "", atributos: `data-fp-categoria="${c.chave}"${c.respostas ? "" : " data-vazia"}` })).join("")}</section>
            ${passos.length ? secao("Próximos Passos", `<ol class="fpPassos">${passos.map((passo, i) =>
                `<li>${compacta({ titulo: passo.titulo, detalhe: passo.apoio, simbolo: categoria(passo.categoria),
                    atributos: `data-fp-passo="${i}"` })}</li>`).join("")}</ol>`) : ""}`);
    },
    ligar(el, ctx) {
        return ouvir(el, "click", evento => {
            const b = evento.target.closest("[data-fp-categoria], [data-fp-passo]");
            if (!b) return;
            if (b.hasAttribute("data-fp-categoria")) return ctx.irPara(b.dataset.fpCategoria);
            const acao = ctx.leitura?.passos?.[Number(b.dataset.fpPasso)]?.acao;
            if (acao?.tipo === "categoria") ctx.irPara(acao.chave);
            if (acao?.tipo === "perfil") ctx.abrirPerfil(acao.id);
            if (acao?.tipo === "fonte") ctx.consultar({ fonte: acao.chave }, b);
        });
    },
};

function valorCampo(campo, escolhido) {
    return nomeDivergente(campo) && campo.valores?.some(v => v.valor === escolhido)
        ? escolhido : campo.valor;
}

function painelIdentidade(campo, ctx, escolhido) {
    const { esc, icon } = ctx.pecas;
    const variantes = campo.valores ?? [];
    const nomes = nomeDivergente(campo);
    return `<h3>${nomes ? "As Fontes Trazem Nomes Diferentes. Qual Vale?" : esc(campo.rotulo) + ": Quem Disse?"}</h3>
        ${variantes.length ? `<div class="fpVariantes">${variantes.map(({ valor, fontes }, i) => `<div>
            ${nomes && valor != null ? botao(esc(valor), `data-fp-nome="${esc(i)}" aria-pressed="${valor === escolhido}"`)
                : `<b>${esc(valor ?? "Não Informado")}</b>`}
            <ul>${(fontes ?? []).map(fonte => {
                const apoio = [fonte.nome || fonte.chave, fonte.data].filter(Boolean).join(", ");
                return `<li>${urlResultado(fonte.url)
                    ? `<a class="odBotao" href="${esc(fonte.url)}" data-fp-resultado>${esc(apoio)}${icon("arrow")}</a>`
                    : esc(apoio)}</li>`;
            }).join("")}</ul></div>`).join("")}</div>` : semDados}
        ${campo.consultar ? botao(icon("busca") + "Consultar Fonte", `data-fp-fonte="${esc(campo.consultar)}"`) : ""}`;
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

function apoioIdentidade(campo, esc) {
    // O painel diz de onde veio cada valor. Na grade, a divergência fala mais alto.
    if (campo.diverge) return "";
    if (campo.informado) return `<small>${informadoPorVoce}</small>`;
    const nomes = new Map((campo.valores ?? []).flatMap(v => v.fontes ?? []).filter(f => f.chave || f.nome).map(f => [f.chave || f.nome, f.nome || f.chave]));
    const fontes = nomes.size;
    if (!fontes) return "";
    return `<small><span class="fpConta">${esc(fontes)} ${fontes === 1 ? "Fonte" : "Fontes"}</span><span class="fpQuem">${esc(fontes === 1 ? [...nomes.values()][0] : fontes + " Fontes")}</span></small>`;
}

const identidade = {
    html(ctx) {
        const { esc } = ctx.pecas;
        const grupos = gruposIdentidade(ctx);
        const campos = grupos.flatMap(g => g.campos ?? []);
        if (!campos.length) return tela(semDados);
        const inicial = campos.find(c => c.diverge) ?? campos[0];
        const escolhido = ctx.estado?.nome_escolhido;
        return tela(`<div class="fpGradeIdentidade">${grupos.filter(g => g.campos?.length).map(g =>
            `<section><h3>${esc(g.titulo)}</h3><div class="fpCampos">${g.campos.map(campo => {
                return botao(`<small>${esc(campo.rotulo)}</small><b data-fp-valor>${esc(valorCampo(campo, escolhido) ?? "Não Informado")}</b>
                    ${apoioIdentidade(campo, esc)}${campo.diverge ? selo(ctx, "at", "Diverge") : ""}`,
                    `data-fp-campo="${esc(campos.indexOf(campo))}" aria-pressed="${campo === inicial}"`);
            }).join("")}</div></section>`).join("")}</div>
            <div class="fpPainel" data-fp-identidade>${painelIdentidade(inicial, ctx, escolhido)}</div><p role="status" data-fp-estado hidden></p>`);
    },
    ligar(el, ctx) {
        const campos = gruposIdentidade(ctx).flatMap(g => g.campos ?? []);
        const painel = el.querySelector("[data-fp-identidade]");
        if (!painel) return () => {};
        const estado = el.querySelector("[data-fp-estado]");
        const botoes = [...el.querySelectorAll("[data-fp-campo]")];
        let atual = botoes.find(b => b.getAttribute("aria-pressed") === "true");
        let escolhido = ctx.estado?.nome_escolhido;
        let gravando = false;
        let ativo = true;
        const desligar = ouvir(el, "click", async evento => {
            const b = evento.target.closest("[data-fp-campo], [data-fp-nome], [data-fp-fonte], [data-fp-resultado]");
            if (!b || (b.matches("a") && (evento.metaKey || evento.ctrlKey || evento.shiftKey || evento.altKey))) return;
            if (b.hasAttribute("data-fp-resultado")) {
                evento.preventDefault();
                evento.stopPropagation();
                return ctx.abrirResultado(b.getAttribute("href"), b);
            }
            if (b.hasAttribute("data-fp-fonte")) return ctx.consultar({ fonte: b.dataset.fpFonte }, b);
            if (b.hasAttribute("data-fp-campo")) {
                atual.setAttribute("aria-pressed", "false");
                atual = b;
                atual.setAttribute("aria-pressed", "true");
                painel.innerHTML = painelIdentidade(campos[Number(b.dataset.fpCampo)], ctx, escolhido);
                painel.scrollIntoView({ block: "nearest" });
                return;
            }
            const campo = campos[Number(atual.dataset.fpCampo)];
            const valor = campo.valores?.[Number(b.dataset.fpNome)]?.valor;
            if (gravando || valor == null || valor === escolhido) return;
            gravando = true;
            painel.setAttribute("aria-busy", "true");
            estado.hidden = true;
            try {
                if (await ctx.guardar({ nome_escolhido: valor }) === false) throw Error();
                escolhido = valor;
                if (!ativo) return;
                botoes.find(botao => campos[Number(botao.dataset.fpCampo)] === campo)
                    .querySelector("[data-fp-valor]").textContent = texto(valor);
                if (painel.contains(b)) painel.querySelectorAll("[data-fp-nome]").forEach(o =>
                    o.setAttribute("aria-pressed", String(o === b)));
                else if (campos[Number(atual.dataset.fpCampo)] === campo) painel.innerHTML = painelIdentidade(campo, ctx, escolhido);
            } catch {
                if (ativo) {
                    estado.hidden = false;
                    estado.textContent = "Não Foi Possível Guardar o Nome";
                }
            } finally {
                gravando = false;
                if (ativo) painel.removeAttribute("aria-busy");
            }
        });
        return () => { ativo = false; desligar(); };
    },
};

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

// O contato tentado continua perguntando como foi mesmo depois de a ficha se atualizar.
const tentados = new Set();
const chaveTentativa = (ctx, chave) => (ctx.pessoa?.id ?? ctx.nome) + ":" + chave;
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

function apoioContato(c, status, esc) {
    if (Object.hasOwn(marcasContato, status)) return `<small data-tom="${marcasContato[status][0]}">${marcasContato[status][1]}</small>`;
    if (c.comuns.length) return `<small data-tom="at">Também de ${esc(texto(c.comuns[0]))}${c.comuns.length > 1 ? ` e mais ${c.comuns.length - 1}` : ""}</small>`;
    const apoio = [c.fontes.size > 0 && plural(c.fontes.size, "Fonte", "Fontes"), c.data].filter(Boolean).join(", ") || c.apoio;
    return apoio ? `<small>${esc(apoio)}</small>` : "";
}

// O contato tentado abre sozinho a pergunta. Nos outros, um toque no contato mostra as opções.
function detalheContato(c, ctx, status, aberto) {
    const { esc, icon, marca } = ctx.pecas, tipo = tiposContato[c.tipo];
    const selos = [...c.fontes].map(([chave, f]) => f.marca ?? ctx.marcas?.[chave]).filter(Boolean).map(marca).join("");
    return `<div class="fpDetalhe" id="fpContato-${esc(c.indice)}" ${aberto ? "" : "hidden"}>
        <div class="fpFoi" role="group" aria-label="Como Foi o Contato com ${esc(c.valor)}?"><b>Como Foi?</b>${Object.keys(marcasContato).map((opcao, i) =>
            botao(tipo.respostas[i], `data-fp-foi="${opcao}" aria-pressed="${status === opcao}"`)).join("")}</div>
        <div class="fpAcoes">${selos ? `<span class="fpMarcas">${selos}</span>` : ""}${botao(icon("copiar") + "Copiar", "data-fp-copiar")}
            ${status ? botao("Limpar", "data-fp-limpar") : ""}</div></div>`;
}

function linhaContato(c, ctx, marcas) {
    const { esc, icon } = ctx.pecas, status = marcas[c.chave], tentado = tentados.has(chaveTentativa(ctx, c.chave)) && !status;
    return `<li class="fpContato" data-fp-contato="${esc(c.chave)}" data-fp-marca="${esc(status)}" ${tentado ? "data-fp-tentado" : ""}>
        <button type="button" class="fpAbre" data-fp-abre aria-expanded="${tentado}" aria-controls="fpContato-${esc(c.indice)}"><b>${esc(c.valor)}</b>${apoioContato(c, status, esc)}</button>
        ${linksDoContato(c).reverse().map(([rotulo, glyph, url]) => `<a class="fpRedondo" href="${esc(url)}" data-fp-falar="${glyph}" ${externo(url)}
            aria-label="${{ Ligar: "Ligar para", WhatsApp: "WhatsApp para", "E-mail": "Escrever para" }[rotulo]} ${esc(c.valor)}">${simboloContato(glyph, icon)}</a>`).join("")}
        ${detalheContato(c, ctx, status, tentado)}</li>`;
}

// O satélite vem sozinho só nos dois primeiros endereços: cada imagem é paga.
function cartaoEndereco(c, ctx, marcas, posicao) {
    const { esc, icon } = ctx.pecas, status = marcas[c.chave], tentado = tentados.has(chaveTentativa(ctx, c.chave)) && !status;
    const [rua, ...resto] = c.valor.split(/,\s*(?!\d)/);
    return `<li class="fpContato fpEndereco" data-fp-contato="${esc(c.chave)}" data-fp-marca="${esc(status)}" ${tentado ? "data-fp-tentado" : ""}>
        ${c.previa?.token ? `<button type="button" class="fpMapa" data-fp-mapa="${esc(c.previa.token)}" ${posicao < 2 ? "data-fp-ja" : ""} aria-haspopup="dialog"
            aria-label="Ver ${esc(rua)} do Alto e da Rua"><span>${icon("pin")}${posicao < 2 ? "" : "Ver Imagem"}</span></button>` : ""}
        <button type="button" class="fpAbre" data-fp-abre aria-expanded="${tentado}" aria-controls="fpContato-${esc(c.indice)}"><b>${esc(rua)}</b>
            ${resto.length ? `<small>${esc(resto.join(", "))}</small>` : ""}${apoioContato(c, status, esc)}</button>
        ${linksDoContato(c).map(([rotulo, glyph, url]) => `<a class="odBotao" href="${esc(url)}" data-fp-falar ${externo(url)}>${icon(glyph)}${rotulo}</a>`).join("")}
        ${detalheContato(c, ctx, status, tentado)}</li>`;
}

const VISIVEIS = 6;
function listaContatos(contatos, ctx, marcas) {
    const grupo = (tipo, um, varios, linha, max = VISIVEIS) => {
        const itens = ordenarContatos(contatos.filter(c => c.tipo === tipo), marcas).map((c, i) => linha(c, ctx, marcas, i));
        return itens.length ? `<section class="fpGrupo" data-fp-tipo="${tipo}"><h3>${itens.length === 1 ? um : varios}</h3><ul class="fpCaixa">${itens.slice(0, max).join("")}</ul>
            ${itens.length > max ? `<details><summary class="odBotao">Ver Mais ${itens.length - max}</summary><ul class="fpCaixa">${itens.slice(max).join("")}</ul></details>` : ""}</section>` : "";
    };
    const falar = grupo("telefone", "Telefone", "Telefones", linhaContato) + grupo("email", "E-mail", "E-mails", linhaContato);
    const lugares = grupo("home", "Endereço", "Endereços", cartaoEndereco, 2);
    return `${falar ? `<div>${falar}</div>` : ""}${lugares ? `<div>${lugares}</div>` : ""}`;
}

// O endereço de perto: satélite e, pedida só agora, a fachada com a data da foto.
async function abrirEndereco(c, ctx, origem) {
    const { esc } = ctx.pecas, corpo = document.createElement("div");
    corpo.className = "modoEstudio fpLugar";
    corpo.innerHTML = `<p>${esc(c.valor)}</p><p role="status">Buscando a Imagem</p>`;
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
        const contatos = contatosDaFicha(ctx);
        return tela(contatos.length ? `<div class="fpContatos" data-fp-contatos>${listaContatos(contatos, ctx, ctx.estado?.marcas ?? {})}</div>
            <p class="fpRetorno" role="status" data-fp-retorno hidden></p>` : semDados);
    },
    ligar(el, ctx) {
        const lista = el.querySelector("[data-fp-contatos]");
        if (!lista) return () => {};
        const contatos = contatosDaFicha(ctx);
        const marcas = { ...ctx.estado?.marcas };
        const retorno = el.querySelector("[data-fp-retorno]");
        const imagens = new Map();
        let gravando = false;
        let ativo = true;
        const informar = frase => { if (ativo) { retorno.hidden = false; retorno.textContent = frase; } };
        const pintar = () => {
            lista.innerHTML = listaContatos(contatos, ctx, marcas);
            mostrarImagens();
        };
        const mostrarImagens = () => lista.querySelectorAll("[data-fp-mapa]").forEach(async b => {
            const token = b.dataset.fpMapa;
            if (!imagens.has(token)) {
                if (!b.hasAttribute("data-fp-ja")) return;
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
        const abrir = (item, aberto) => {
            item.querySelector("[data-fp-abre]").setAttribute("aria-expanded", String(aberto));
            item.querySelector(".fpDetalhe").hidden = !aberto;
        };
        const tirarClique = ouvir(el, "click", async evento => {
            const b = evento.target.closest("[data-fp-abre], [data-fp-mapa], [data-fp-copiar], [data-fp-limpar], [data-fp-falar], [data-fp-foi]");
            if (!b) return;
            const item = b.closest("[data-fp-contato]"), chave = item.dataset.fpContato, contato = contatos.find(c => String(c.chave) === chave);
            if (b.hasAttribute("data-fp-mapa")) return abrirEndereco(contato, ctx, b);
            if (b.hasAttribute("data-fp-abre")) return abrir(item, b.getAttribute("aria-expanded") !== "true");
            if (b.hasAttribute("data-fp-falar")) {
                tentados.add(chaveTentativa(ctx, chave));
                if (!marcas[chave]) { item.setAttribute("data-fp-tentado", ""); abrir(item, true); }
                return;
            }
            if (b.hasAttribute("data-fp-copiar")) {
                try {
                    await navigator.clipboard.writeText(contato.valor);
                    informar("Copiado");
                } catch { informar("Não Foi Possível Copiar"); }
                return;
            }
            if (gravando) return;
            const status = b.dataset.fpFoi || null;
            const botoes = lista.querySelectorAll("[data-fp-foi], [data-fp-limpar]");
            gravando = true;
            retorno.hidden = true;
            botoes.forEach(controle => { controle.disabled = true; });
            try {
                if (await ctx.marcarContato(chave, status) === false) throw Error();
                if (status) marcas[chave] = status;
                else delete marcas[chave];
                tentados.delete(chaveTentativa(ctx, chave));
                if (!ativo) return;
                pintar();
                [...lista.querySelectorAll("[data-fp-contato]")].find(c => c.dataset.fpContato === chave)?.querySelector("[data-fp-abre]").focus();
                informar(status ? marcasContato[status][1] : "Marcação Removida");
            } catch {
                informar("Não Foi Possível Guardar a Marcação");
            } finally {
                gravando = false;
                botoes.forEach(controle => { controle.disabled = false; });
            }
        });
        mostrarImagens();
        return () => { ativo = false; tirarClique(); };
    },
};

function dadosVinculos(ctx) {
    const vistos = new Set();
    return ["family", "company", "others"].flatMap(grupo => (ctx.grupos?.[grupo] ?? []).flatMap(({ n, e, perfil }) => {
        if (!n || vistos.has(String(n.id))) return [];
        vistos.add(String(n.id));
        const dado = ctx.leitura?.vinculos?.nos?.[n.id];
        const nome = n.rotulo ?? "Não Informado";
        const idPerfil = perfil ?? ctx.perfis?.[n.id] ?? n.pessoa_id;
        const percentual = dado?.percentual;
        const parte = Number.isFinite(percentual) && percentual >= 0 && percentual <= 100 ? percentual : null;
        const atual = !e.hipotese && !e.ate;
        const sociedade = atual && /^(?:socio|acionista)(?:_|$)/.test(e.vinculo ?? "");
        const gestao = atual && (e.vinculo === "administrador" || /\badministrador(?:a)?\b/.test(busca(e.qualificacao)));
        return [{
            id: String(n.id), nome, iniciais: globalThis.identidadeEstudio.iniciais(nome, n.tipo_pessoa),
            familia: grupo === "family", hipotese: e.hipotese, perfil: idPerfil,
            documento: n.documento || (/^(?:pf|pj)_/.test(n.id) ? n.id.split("_")[1] : ""),
            relacao: e.rotulo || n.sub || "",
            motivo: dado?.motivo ?? [e.explicacao, e.fonte_rotulo, e.visto_em].filter(Boolean).join(" "),
            situacao: dado?.situacao, desde: dado?.desde ?? e.desde, parte, sociedade, gestao,
        }];
    }));
}

const percentual = new Intl.NumberFormat("pt-BR", { maximumFractionDigits: 4 });
const rotuloParte = parte => percentual.format(parte) + "%";

const pontes = { telefone: ["telefone", "Mesmo Telefone"], email: ["email", "Mesmo E-mail"], home: ["pin", "Mesmo Endereço"] };

/**
 * Cada motivo é um fio entre a pessoa e o vínculo. Fio cheio: consta em documento. Tracejado: pista
 * para conferir. Quem só divide um contato com a pessoa entra como pista, sem ligação direta.
 */
function elosVinculos(ctx) {
    const elos = new Map(dadosVinculos(ctx).map(no => [no.id, { ...no, motivos: [[no.hipotese ? "rede" : no.familia ? "identidade" : "empresa",
        no.parte != null ? `${no.relacao || "Sociedade"}, ${rotuloParte(no.parte)}` : no.relacao || "Vínculo", !no.hipotese]] }]));
    for (const [tipo, [glyph, rotulo]] of Object.entries(pontes)) for (const { n } of ctx.grupos?.[tipo] ?? []) for (const outro of ctx.compartilhados?.(n) ?? []) {
        const id = String(outro.id), nome = outro.rotulo;
        if (!nome) continue;
        if (!elos.has(id)) elos.set(id, { id, nome, iniciais: globalThis.identidadeEstudio.iniciais(nome, outro.tipo_pessoa), hipotese: true, relacao: "",
            perfil: ctx.perfis?.[id], documento: outro.documento || (/^(?:pf|pj)_/.test(id) ? id.split("_")[1] : ""), motivos: [] });
        const { motivos } = elos.get(id);
        if (!motivos.some(m => m[1] === rotulo)) motivos.push([glyph, rotulo, false]);
    }
    return [...elos.values()].sort((a, b) => b.motivos.length - a.motivos.length);
}

function fiosVinculo(no, ctx) {
    const { esc, icon } = ctx.pecas, n = no.motivos.length, altura = Math.max(76, n * 46);
    const y = k => altura / 2 + (k - (n - 1) / 2) * 44;
    const fio = (k, classe) => `<path class="${classe}" style="--n:${k}" pathLength="1" d="M0 ${altura / 2}C40 ${altura / 2} 36 ${y(k)} 72 ${y(k)}H148C184 ${y(k)} 180 ${altura / 2} 220 ${altura / 2}"/>`;
    return `<div class="fpFios" style="height:${altura}px"><span class="fpAvatar" aria-hidden="true">${esc(ctx.iniciais || "")}</span>
        <div class="fpFeixe"><svg viewBox="0 0 220 ${altura}" preserveAspectRatio="none" aria-hidden="true">${no.motivos.map(([, , registro], k) =>
            fio(k, registro ? "fpFio" : "fpFio fpPista") + fio(k, "fpLuz")).join("")}</svg>
            <ul>${no.motivos.map(([glyph, rotulo], k) => `<li style="top:${y(k)}px">${icon(glyph)}${esc(rotulo)}</li>`).join("")}</ul></div>
        <span class="fpAvatar" aria-hidden="true">${esc(no.iniciais)}</span></div>`;
}

function linhaVinculo(no, nos, ligados, ctx) {
    const { esc } = ctx.pecas, id = `fpVinculo-${ctx.elos.indexOf(no)}`;
    const apoio = [...new Set(no.motivos.map(m => m[1]))].slice(0, 2).join(", ") + (no.motivos.length > 2 ? ` e mais ${no.motivos.length - 2}` : "");
    const relacoes = ligados.filter(l => String(l.de) === no.id || String(l.para) === no.id).map(l => {
        const outro = nos.find(n => n.id === String(String(l.de) === no.id ? l.para : l.de));
        return outro ? `<li>Também se liga a ${esc(outro.nome)}.${l.motivo ? " " + esc(texto(l.motivo)) : ""}</li>` : "";
    }).join("");
    const fatos = [no.motivo, no.desde && "Desde " + no.desde, no.situacao && "Situação " + no.situacao].filter(Boolean).map(f => texto(f).replace(/\.$/, "") + ".").join(" ");
    return `<li class="fpElo" data-fp-no="${esc(no.id)}">
        <button type="button" class="fpAbre" data-fp-elo aria-expanded="false" aria-controls="${id}"><span class="fpAvatar" ${no.motivos.some(m => m[2]) ? "" : "data-pista"} aria-hidden="true">${esc(no.iniciais)}</span>
            <span><b>${esc(no.nome)}</b><small>${esc(texto(apoio))}</small></span><span class="fpMotivos" ${no.motivos.length > 1 ? "data-varios" : ""}>${plural(no.motivos.length, "Motivo", "Motivos")}</span></button>
        <div class="fpDetalhe" id="${id}" hidden>${fiosVinculo(no, ctx)}
            ${fatos ? `<p>${esc(fatos)}</p>` : ""}${relacoes ? `<ul class="fpLigados">${relacoes}</ul>` : ""}
            <div class="fpAcoes">${idPositivo(no.perfil) ? `<a class="odBotao principal" href="#perfil/${esc(no.perfil)}" data-fp-perfil>Abrir Ficha</a>`
                : globalThis.EstudioAlvos?.botaoAchado(no.documento, no.nome, "Vínculo de " + ctx.nome) || ""}
                ${ctx.abrirQuadro ? botao("Ver no Quadro", "data-fp-quadro") : ""}</div></div></li>`;
}

const vinculos = {
    html(ctx) {
        const { esc, icon } = ctx.pecas;
        const nos = ctx.elos = elosVinculos(ctx);
        if (!nos.length) return tela(semDados);
        const ligados = ctx.leitura?.vinculos?.ligados ?? [];
        const socios = ctx.pj ? nos.filter(n => n.sociedade) : [];
        const total = socios.reduce((soma, n) => soma + (n.parte ?? 0), 0);
        const barra = socios.every(n => n.parte != null) && total > 0 && total <= 100
            ? `<div class="fpParticipacao"><h3>Participação dos Sócios</h3><div class="fpBarra" aria-hidden="true">
                ${socios.map(n => `<span style="flex-basis:${esc(n.parte)}%"></span>`).join("")}</div>
                <ul>${socios.map(n => `<li>${esc(n.nome)}, <b>${esc(rotuloParte(n.parte))}</b></li>`).join("")}</ul></div>` : "";
        const registro = n => n.motivos.some(m => m[2]);
        const bloco = (titulo, apoio, lado) => lado.length ? `<section class="fpGrupo"><h3>${titulo}</h3><small>${apoio}</small>
            <ul class="fpCaixa">${lado.map(n => linhaVinculo(n, nos, ligados, ctx)).join("")}</ul></section>` : "";
        const tipos = [["Família", nos.some(n => n.familia)], ["Empresas e Sócios", nos.some(n => registro(n) && !n.familia)], ["Contato em Comum", nos.some(n => n.motivos.some(m => m[1].startsWith("Mesmo")))]].filter(t => t[1]);
        return tela(`${barra}${nos.length > 6 ? `<label class="fpBusca">${icon("busca")}<input type="search" class="odCampo" data-fp-busca aria-label="Buscar nos Vínculos" placeholder="Buscar nome ou relação"></label>` : ""}
            ${tipos.length > 1 ? `<div class="odPilulas" role="group" aria-label="Filtrar os Vínculos">${[["Todos"], ...tipos].map(([t], i) => `<button type="button" class="odPilula" data-fp-filtro="${i ? t : ""}" aria-pressed="${!i}">${t}</button>`).join("")}</div>` : ""}
            <div class="fpListaVinculos">${bloco("Consta em Documento", "Cadastro, quadro societário ou registro", nos.filter(registro))}
                ${bloco("Pistas para Conferir", "Dado em comum não prova ligação", nos.filter(n => !registro(n)))}</div>
            <p class="fpVazio" data-fp-sem-busca hidden>Ninguém com Esse Nome ou Relação</p>`);
    },
    ligar(el, ctx) {
        const linhas = [...el.querySelectorAll("[data-fp-no]")];
        if (!linhas.length) return () => {};
        const porId = new Map(ctx.elos.map(n => [n.id, n]));
        const campo = el.querySelector("[data-fp-busca]");
        let filtro = "";
        const abrir = (linha, aberto) => {
            linha.querySelector("[data-fp-elo]").setAttribute("aria-expanded", String(aberto));
            linha.querySelector(".fpDetalhe").hidden = !aberto;
        };
        const casa = no => !filtro || (filtro === "Família" ? no.familia : filtro === "Contato em Comum" ? no.motivos.some(m => m[1].startsWith("Mesmo")) : !no.familia && no.motivos.some(m => m[2]));
        const filtrar = () => {
            const termo = busca(campo?.value).trim();
            for (const linha of linhas) {
                const no = porId.get(linha.dataset.fpNo);
                linha.hidden = !casa(no) || !busca([no.nome, no.situacao, ...no.motivos.map(m => m[1])].filter(Boolean).join(" ")).includes(termo);
            }
            for (const grupo of el.querySelectorAll(".fpGrupo")) grupo.hidden = !grupo.querySelector("[data-fp-no]:not([hidden])");
            el.querySelector("[data-fp-sem-busca]").hidden = linhas.some(l => !l.hidden);
        };
        abrir(linhas[0], true);
        const tirarClique = ouvir(el, "click", evento => {
            const b = evento.target.closest("[data-fp-elo], [data-fp-filtro], [data-fp-perfil], [data-achado], [data-fp-quadro]");
            if (!b) return;
            const linha = b.closest("[data-fp-no]");
            if (b.hasAttribute("data-fp-quadro")) return ctx.abrirQuadro(b);
            if (b.hasAttribute("data-fp-elo")) {
                const aberto = b.getAttribute("aria-expanded") !== "true";
                linhas.forEach(l => abrir(l, l === linha && aberto));
                return linha.scrollIntoView({ block: "nearest" });
            }
            if (b.hasAttribute("data-fp-filtro")) {
                filtro = b.dataset.fpFiltro;
                el.querySelectorAll("[data-fp-filtro]").forEach(p => p.setAttribute("aria-pressed", String(p === b)));
                return filtrar();
            }
            if (b.hasAttribute("data-achado")) {
                evento.stopPropagation();
                return globalThis.EstudioAlvos.abrirAchado(b);
            }
            if (evento.metaKey || evento.ctrlKey || evento.shiftKey || evento.altKey) return;
            evento.preventDefault();
            evento.stopPropagation();
            ctx.abrirPerfil(porId.get(linha.dataset.fpNo).perfil);
        });
        const tirarBusca = campo ? ouvir(campo, "input", filtrar) : () => {};
        return () => { tirarClique(); tirarBusca(); };
    },
};

const etapas = ["achado", "lida", "dona", "vendeu"];
const tiposImovel = /^imovel_(matriculado|urbano|rural|uniao)$/;

const bens = {
    html(ctx) {
        const { esc, dinheiro, icon } = ctx.pecas;
        const leituras = ctx.leitura?.bens ?? {};
        const imoveis = ctx.imoveis ?? [];
        const outros = (ctx.grupos?.asset ?? []).filter(({ n }) => !imoveis.length || !tiposImovel.test(n.bem?.tipo));
        const cartoes = [...imoveis, ...outros.map(({ n, e }) => ({
            titulo: n.rotulo, endereco: n.sub, apoio: e.rotulo, tipo: n.bem?.tipo, id: n.id, bem_id: n.bem?.id,
        }))];
        if (!cartoes.length) return tela(semDados);
        const conteudo = cartoes.map((bem, i) => {
            const leitura = leituras[bem.bem_id] ?? leituras[bem.id];
            const imovel = i < imoveis.length || tiposImovel.test(bem.tipo);
            const nivel = etapas.indexOf(leitura?.etapa ?? { confirmado: "dona", falta: "achado", foi: "vendeu" }[bem.situacao]);
            const titularidade = ctx.pj ? "É Proprietária" : ctx.feminino === true ? "É Dona" : ctx.feminino === false ? "É Dono" : "Titularidade Confirmada";
            const titulos = ["Achado", leitura?.lida_em ? "Lida em " + leitura.lida_em : nivel > 0 ? "Matrícula Lida" : "Ler Matrícula",
                nivel === 3 ? (leitura?.etapa === "vendeu" ? "Já Vendeu" : "Já Foi Titular") : nivel === 2 ? titularidade : "Confirmar Titularidade"];
            const valor = [leitura?.valor != null && dinheiro(leitura.valor), leitura?.ano].filter(v => v != null && v !== false && v !== "").join(", ");
            const selos = (leitura?.onus ?? []).map(texto => selo(ctx, "at", texto));
            if (leitura?.penhora === true) selos.push(selo(ctx, "at", "Com Penhora"));
            if (leitura?.penhora === false) selos.push(selo(ctx, "ok", "Sem Penhora"));
            return `<article class="fpBem">${imovel && globalThis.maqueteEstudio
                ? `<div class="fpMaquete">${globalThis.maqueteEstudio(bem.desenho || "pista")}</div>` : categoria(/veiculo|placa/.test(bem.tipo) ? "carro" : "bens")}
                <div><h3>${esc(bem.titulo)}</h3>${[bem.endereco, bem.apoio, valor].filter(Boolean).map(v => `<small>${esc(v)}</small>`).join("")}
                ${bem.linhas?.length ? `<dl class="fpFatosBem">${bem.linhas.filter(f => f.valor != null).map(f =>
                    `<div><dt>${esc(f.rotulo)}</dt><dd>${esc(f.valor)}</dd></div>`).join("")}</dl>` : ""}
                ${selos.length ? `<div class="fpMarcas">${selos.join("")}</div>` : ""}
                ${imovel && nivel >= 0 ? `<ol class="fpEtapas" aria-label="Etapas do Imóvel">${titulos.map((titulo, j) =>
                    `<li ${j <= nivel ? "data-fp-feito" : ""} ${j === Math.min(nivel, 2) ? 'aria-current="step"' : ""}>${esc(titulo)}</li>`).join("")}</ol>` : ""}</div>
                ${imovel ? `<div class="fpAcoes">${idPositivo(bem.bem_id) ? `<a class="odBotao fpAbreBem" href="#imovel/${esc(bem.bem_id)}" aria-label="Abrir Imóvel, ${esc(bem.titulo)}"><span>Abrir Imóvel</span>${icon("arrow")}</a>` : ""}
                ${bem.atalho?.chave ? botao(esc(bem.atalho.titulo), `data-fp-bem="${esc(i)}"`) : ""}</div>` : ""}</article>`;
        }).join("");
        return tela(conteudo + (imoveis.length ? `<p class="fpAvisoBem">${icon("atencao")}<span>A matrícula mostra a situação na data da leitura. Leia de novo antes de fechar negócio.</span></p>` : ""));
    },
    ligar(el, ctx) {
        return ouvir(el, "click", evento => {
            const b = evento.target.closest("[data-fp-bem]");
            const atalho = b && ctx.imoveis?.[Number(b.dataset.fpBem)]?.atalho;
            if (atalho) ctx.consultar({ fontes: [atalho.chave], campos: atalho.campos }, b);
        });
    },
};

export const fichaPessoa = { capa, resumo, identidade, localizar, vinculos, bens };
