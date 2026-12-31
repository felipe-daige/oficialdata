const tiposContato = {
    telefone: { titulo: "Telefone", icone: "telefone", respostas: ["Atendeu", "Não Atendeu", "Número Errado"] },
    email: { titulo: "E-mail", icone: "email", respostas: ["Respondeu", "Não Respondeu", "Voltou"] },
    home: { titulo: "Endereço", icone: "localizar", respostas: ["Mora Aqui", "Ninguém Atendeu", "Não Mora Mais"] },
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

const resumo = {
    html(ctx) {
        const { esc, compacta } = ctx.pecas;
        const gestores = ctx.pj ? dadosVinculos(ctx).filter(n => n.gestao) : [];
        const gestor = gestores[0];
        const perguntas = [
            ["quem", "identidade", "Quem É?"],
            ["onde", ctx.pj ? "vinculos" : "localizar", ctx.pj ? "Quem Manda?" : "Onde Achar?"],
            ["tem", "bens", "O Que Tem?"],
            ["deve", "dividas", "O Que Deve?"],
        ];
        const passos = (ctx.leitura?.passos ?? []).slice(0, 3);
        return tela(`<div class="fpCaixa fpAbertura"><p class="fpConclusao">${esc(ctx.leitura?.respostas?.resumo ?? "Não Informado")}</p>
            <div class="fpPerguntas">${perguntas.map(([chave, destino, rotulo]) => {
                const resposta = ctx.pj && chave === "onde"
                    ? gestor && {
                        valor: gestor.nome,
                        apoio: [gestor.relacao, gestores.length > 1 && "Mais " + (gestores.length - 1)].filter(Boolean).join(", "),
                    }
                    : ctx.leitura?.perguntas?.[chave];
                return botao(`<small>${rotulo}</small><b>${esc(resposta?.valor ?? "Não Informado")}</b>
                    ${resposta?.apoio ? `<small>${esc(resposta.apoio)}</small>` : ""}`, `data-fp-categoria="${destino}"`);
            }).join("")}</div></div>
            <div class="fpResumoColunas">${secao("Pede Atenção", ctx.blocos?.atencao || semDados)}
                ${secao("Cruzamentos", ctx.blocos?.cruzamentos || '<p class="fpVazio">Nenhum dado em comum até agora.</p>')}</div>
            ${passos.length ? secao("Próximos Passos", `<ol class="fpPassos">${passos.map((passo, i) =>
                `<li>${compacta({ titulo: passo.titulo, detalhe: passo.apoio, simbolo: categoria(passo.categoria),
                    atributos: `data-fp-passo="${esc(i)}"` })}</li>`).join("")}</ol>`) : ""}`);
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

const identidade = {
    html(ctx) {
        const { esc } = ctx.pecas;
        const grupos = ctx.leitura?.identidade?.grupos ?? [];
        const campos = grupos.flatMap(g => g.campos ?? []);
        if (!campos.length) return tela(semDados);
        const inicial = campos.find(c => c.diverge) ?? campos[0];
        const escolhido = ctx.estado?.nome_escolhido;
        return tela(`<div class="fpGradeIdentidade">${grupos.filter(g => g.campos?.length).map(g =>
            `<section><h3>${esc(g.titulo)}</h3><div class="fpCampos">${g.campos.map(campo => {
                const nomes = new Map((campo.valores ?? []).flatMap(v => v.fontes ?? []).filter(f => f.chave || f.nome).map(f => [f.chave || f.nome, f.nome || f.chave]));
                const fontes = nomes.size;
                return botao(`<small>${esc(campo.rotulo)}</small><b data-fp-valor>${esc(valorCampo(campo, escolhido) ?? "Não Informado")}</b>
                    ${campo.diverge ? selo(ctx, "at", "Diverge") : fontes ? `<small><span class="fpConta">${esc(fontes)} ${fontes === 1 ? "Fonte" : "Fontes"}</span><span class="fpQuem">${esc(fontes === 1 ? [...nomes.values()][0] : fontes + " Fontes")}</span></small>` : ""}`,
                    `data-fp-campo="${esc(campos.indexOf(campo))}" aria-pressed="${campo === inicial}"`);
            }).join("")}</div></section>`).join("")}</div>
            <div class="fpPainel" data-fp-identidade>${painelIdentidade(inicial, ctx, escolhido)}</div><p role="status" data-fp-estado hidden></p>`);
    },
    ligar(el, ctx) {
        const campos = (ctx.leitura?.identidade?.grupos ?? []).flatMap(g => g.campos ?? []);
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
            const item = unicos.get(id) ?? { chave, tipo, valor, apoio: contato.apoio, fontes: new Map(), data: "" };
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
    return itens;
}

// O contato tentado continua perguntando como foi mesmo depois de a ficha se atualizar.
const tentados = new Set();
const chaveTentativa = (ctx, chave) => (ctx.pessoa?.id ?? ctx.nome) + ":" + chave;
function cartaoContato(c, ctx, marcas, destaque) {
    const { esc, icon, marca } = ctx.pecas;
    const tipo = tiposContato[c.tipo];
    const status = marcas[c.chave];
    const opcoes = Object.keys(marcasContato);
    const nacional = c.valor.replace(/\D/g, "").replace(/^55(?=\d{11}$)/, "");
    const celular = c.tipo === "telefone" && /^(?:\+55)?[\d ().-]+$/.test(c.valor) && /^[1-9]\d9\d{8}$/.test(nacional);
    // No celular o contato abre num toque, e só depois a ficha pergunta como foi.
    const falar = [
        c.tipo === "telefone" && /^[1-9]\d{9,10}$/.test(nacional.replace(/^55(?=\d{10}$)/, "")) && ["Ligar", "telefone", "tel:+55" + nacional.replace(/^55(?=\d{10}$)/, "")],
        celular && ["WhatsApp", "telefone", "https://wa.me/55" + nacional],
        c.tipo === "email" && /^[^\s<>@?]+@[^\s<>@?]+$/.test(c.valor) && ["Escrever", "email", "mailto:" + encodeURIComponent(c.valor).replace("%40", "@")],
        c.tipo === "home" && ["Ver no Mapa", "pin", "https://www.google.com/maps/search/?api=1&query=" + encodeURIComponent(c.valor)],
    ].filter(Boolean);
    const link = c.tipo === "home" ? ["Ver no Mapa", "mapa", "https://www.google.com/maps/search/?api=1&query=" + encodeURIComponent(c.valor)]
        : celular ? ["Abrir no WhatsApp", "telefone", "https://wa.me/55" + nacional]
        : c.tipo === "email" && /^[^\s<>@?]+@[^\s<>@?]+$/.test(c.valor) ? ["Escrever E-mail", "email", "mailto:" + encodeURIComponent(c.valor).replace("%40", "@")] : null;
    return `<article class="fpContato" data-fp-contato="${esc(c.chave)}" data-fp-marca="${esc(status)}" ${tentados.has(chaveTentativa(ctx, c.chave)) && !status ? "data-fp-tentado" : ""}>
        ${categoria(tipo.icone)}<div><small>${tipo.titulo}</small><b>${esc(c.valor)}</b>
        ${c.apoio ? `<small>${esc(c.apoio)}</small>` : ""}
        ${c.fontes.size || c.data ? `<small>${esc([c.fontes.size ? c.fontes.size + (c.fontes.size === 1 ? " Fonte" : " Fontes") : "", c.data].filter(Boolean).join(", "))}</small>` : ""}
        <div class="fpMarcas">${[...c.fontes].map(([chave, f]) => {
            const branding = f.marca ?? ctx.marcas?.[chave];
            return branding ? marca(branding) : "";
        }).join("")}${Object.hasOwn(marcasContato, status) ? selo(ctx, ...marcasContato[status]) : ""}</div></div>
        <div class="fpAcoes">${status === "descartado" ? botao("Limpar", 'data-fp-limpar') :
            `${falar.map(([rotulo, glyph, url]) => `<a class="odBotao fpFalar${destaque && c.tipo === "telefone" && rotulo === "Ligar" ? " principal" : ""}" href="${esc(url)}" data-fp-falar ${/^https/.test(url) ? 'target="_blank" rel="noopener noreferrer"' : ""}>${rotulo === "WhatsApp" ? globalThis.iconeWhatsapp : icon(glyph)}${rotulo}</a>`).join("")}
            <div class="fpFoi" role="group" aria-label="Como Foi o Contato com ${esc(c.valor)}?"><b>Como Foi?</b>${opcoes.map((opcao, i) => botao(tipo.respostas[i], `data-fp-foi="${opcao}"`)).join("")}</div>
            <select class="odCampo" data-fp-como aria-label="Como Foi o Contato com ${esc(c.valor)}?">
                <option value="" ${status ? "" : "selected"}>Como Foi?</option>
                ${opcoes.map((opcao, i) => `<option value="${opcao}" ${status === opcao ? "selected" : ""}>${tipo.respostas[i]}</option>`).join("")}
            </select>
            ${botao(icon("copiar"), 'data-fp-copiar title="Copiar" aria-label="Copiar"')}
            ${destaque && link ? `<a class="odBotao fpAtalho" href="${esc(link[2])}" title="${link[0]}" aria-label="${link[0]}" ${celular ? "data-fp-whatsapp" : ""} ${c.tipo === "email" ? "" : 'target="_blank" rel="noopener noreferrer"'}>${icon(link[1])}</a>` : ""}
            ${status ? botao("Limpar", "data-fp-limpar") : ""}`}</div></article>`;
}

function listaContatos(contatos, ctx, marcas) {
    const melhores = Object.keys(tiposContato).map(tipo => contatos.filter(c => c.tipo === tipo && marcas[c.chave] !== "descartado")
        .sort((a, b) => Number(marcas[b.chave] === "confirmado") - Number(marcas[a.chave] === "confirmado")
            || b.fontes.size - a.fontes.size || (b.ordemData || "").localeCompare(a.ordemData || ""))[0]);
    const outros = contatos.filter(c => !melhores.includes(c));
    return `<div class="fpMelhores">${Object.entries(tiposContato).map(([tipo, info], i) => melhores[i]
        ? cartaoContato(melhores[i], ctx, marcas, true)
        : `<article class="fpContato">${categoria(info.icone)}<div><small>${info.titulo}</small>
            <b>${contatos.some(c => c.tipo === tipo) ? "Todos Descartados" : "Não Informado"}</b></div></article>`).join("")}</div>
        ${outros.length ? secao("Outros Contatos", outros.map(c => cartaoContato(c, ctx, marcas, false)).join("")) : ""}`;
}

const localizar = {
    html(ctx) {
        return tela(`<div class="fpContatos" data-fp-contatos>${listaContatos(contatosDaFicha(ctx), ctx, ctx.estado?.marcas ?? {})}</div>
            <p class="fpRetorno" role="status" data-fp-retorno hidden></p>`);
    },
    ligar(el, ctx) {
        const contatos = contatosDaFicha(ctx);
        const marcas = { ...ctx.estado?.marcas };
        const lista = el.querySelector("[data-fp-contatos]");
        const retorno = el.querySelector("[data-fp-retorno]");
        let gravando = false;
        let ativo = true;
        const informar = frase => { if (ativo) { retorno.hidden = false; retorno.textContent = frase; } };
        const botoes = "[data-fp-como], [data-fp-foi], [data-fp-limpar]";
        const agir = async evento => {
            const b = evento.target.closest(evento.type === "change" ? "[data-fp-como]" : "[data-fp-copiar], [data-fp-limpar], [data-fp-falar], [data-fp-foi]");
            if (!b) return;
            const cartao = b.closest("[data-fp-contato]"), chave = cartao.dataset.fpContato;
            if (b.hasAttribute("data-fp-falar")) {
                tentados.add(chaveTentativa(ctx, chave));
                if (!marcas[chave]) cartao.setAttribute("data-fp-tentado", "");
                return;
            }
            if (b.hasAttribute("data-fp-copiar")) {
                try {
                    await navigator.clipboard.writeText(contatos.find(c => String(c.chave) === chave).valor);
                    informar("Copiado");
                } catch { informar("Não Foi Possível Copiar"); }
                return;
            }
            if (gravando) return;
            const status = b.dataset.fpFoi || b.value || null;
            if (evento.type === "change" && !status) {
                b.value = marcas[chave] ?? "";
                return;
            }
            gravando = true;
            retorno.hidden = true;
            lista.querySelectorAll(botoes).forEach(controle => { controle.disabled = true; });
            try {
                if (await ctx.marcarContato(chave, status) === false) throw Error();
                if (status) marcas[chave] = status;
                else delete marcas[chave];
                tentados.delete(chaveTentativa(ctx, chave));
                if (!ativo) return;
                lista.innerHTML = listaContatos(contatos, ctx, marcas);
                const contato = [...lista.querySelectorAll("[data-fp-contato]")].find(c => c.dataset.fpContato === chave);
                contato?.querySelector(botoes)?.focus();
                informar(status ? marcasContato[status][1] : "Marcação Removida");
            } catch {
                if (!ativo) return;
                if (evento.type === "change") b.value = marcas[chave] ?? "";
                informar("Não Foi Possível Guardar a Marcação");
            } finally {
                gravando = false;
                if (ativo) lista.querySelectorAll(botoes).forEach(controle => { controle.disabled = false; });
            }
        };
        const tirarClique = ouvir(el, "click", agir);
        const tirarMudanca = ouvir(el, "change", agir);
        return () => { ativo = false; tirarClique(); tirarMudanca(); };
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

function noVinculo(no, ctx) {
    const { esc } = ctx.pecas;
    const apoio = [no.relacao, no.desde && "Desde " + no.desde, no.situacao, no.parte != null && rotuloParte(no.parte)].filter(Boolean);
    return botao(`<span class="fpAvatar" aria-hidden="true">${esc(no.iniciais)}</span><span><b>${esc(no.nome)}</b>
        ${apoio.length ? `<small>${esc(apoio.join(", "))}</small>` : ""}</span>`,
        `${no.hipotese ? "data-fp-indicio " : ""}data-fp-no="${esc(no.id)}" aria-pressed="false"`);
}

function painelVinculo(no, nos, ligados, ctx) {
    const { esc } = ctx.pecas;
    const relacoes = ligados.filter(l => String(l.de) === no.id || String(l.para) === no.id).map(l => {
        const outro = nos.find(n => n.id === String(String(l.de) === no.id ? l.para : l.de));
        if (!outro) return "";
        return `<li>${esc(outro.nome)}${l.motivo ? ", " + esc(l.motivo) : ""}</li>`;
    }).filter(Boolean);
    return `<div><h3>${esc([no.nome, no.relacao].filter(Boolean).join(", "))}</h3>
        <p>${esc(no.motivo || "Motivo Não Informado")}</p>
        ${relacoes.length ? `<ul class="fpLigados" aria-label="Ligados entre Si">${relacoes.join("")}</ul>` : ""}</div>
        ${idPositivo(no.perfil) ? `<a class="odBotao" href="#perfil/${esc(no.perfil)}" data-fp-perfil>Abrir Ficha</a>`
            : globalThis.EstudioAlvos?.botaoAchado(no.documento, no.nome, "Vínculo de " + ctx.nome) || ""}`;
}

const vinculos = {
    html(ctx) {
        const { esc, icon } = ctx.pecas;
        // No celular a lista se lê melhor. O desenho fica a um toque.
        const emLista = matchMedia("(max-width: 860px)").matches;
        const nos = dadosVinculos(ctx);
        if (!nos.length) return tela(semDados);
        const socios = ctx.pj ? nos.filter(n => n.sociedade) : [];
        const total = socios.reduce((soma, n) => soma + (n.parte ?? 0), 0);
        const barra = socios.every(n => n.parte != null) && total > 0 && total <= 100
            ? `<div class="fpParticipacao"><h3>Participação dos Sócios</h3><div class="fpBarra" aria-hidden="true">
                ${socios.map(n => `<span style="flex-basis:${esc(n.parte)}%"></span>`).join("")}</div>
                <ul>${socios.map(n => `<li>${esc(n.nome)}, <b>${esc(rotuloParte(n.parte))}</b></li>`).join("")}</ul></div>` : "";
        const lados = [
            ["Família", nos.filter(n => n.familia)],
            [ctx.pj ? "Sócios e Outros" : "Empresas e Outros", nos.filter(n => !n.familia)],
        ].filter(([, lado]) => lado.length);
        return tela(`${barra}<div class="odAbas fpAbas" aria-label="Formato dos Vínculos">
            <button type="button" class="odAba" data-fp-vista="rede" aria-pressed="${!emLista}">Ver Desenho</button>
            <button type="button" class="odAba" data-fp-vista="lista" aria-pressed="${emLista}">Ver Lista</button></div>
            <div data-fp-vista-rede ${emLista ? "hidden" : ""}><div class="fpRede" data-fp-lados="${esc(lados.length)}"><svg aria-hidden="true"></svg>
                <div class="fpRaiz"><span class="fpAvatar">${ctx.iniciais ? esc(ctx.iniciais) : categoria(ctx.pj ? "empresa" : "identidade")}</span><b>${esc(ctx.nome)}</b></div>
                ${lados.map(([titulo, lado], i) => `<section class="fpLado" data-fp-lado="${esc(i)}"><h3>${titulo}</h3>
                    ${lado.slice(0, 3).map(n => noVinculo(n, ctx)).join("")}
                    ${lado.length > 3 ? botao("Mais " + esc(lado.length - 3), 'data-fp-vista="lista"') : ""}</section>`).join("")}</div>
                <ul class="fpLegenda"><li>Registro</li><li>Indício</li><li>Ligados entre Si</li></ul>
                ${ctx.abrirQuadro ? botao("Abrir no Quadro", "data-fp-quadro") : ""}</div>
            <div data-fp-vista-lista ${emLista ? "" : "hidden"}>
                <label class="fpBusca">${icon("busca")}<input type="search" class="odCampo" data-fp-busca aria-label="Buscar nas Ligações" placeholder="Buscar nome ou relação"></label>
                <div class="fpListaVinculos">${lados.map(([titulo, lado]) => `<section><h3>${titulo}</h3>${lado.map(n => noVinculo(n, ctx)).join("")}</section>`).join("")}</div>
                <p class="fpVazio" data-fp-sem-busca hidden>Ninguém com Esse Nome ou Relação</p></div>
            <div class="fpPainel fpMotivo" data-fp-motivo></div>`);
    },
    ligar(el, ctx) {
        const rede = el.querySelector(".fpRede");
        if (!rede) return () => {};
        const { esc } = ctx.pecas;
        const nos = dadosVinculos(ctx);
        const porId = new Map(nos.map(n => [n.id, n]));
        const ligados = ctx.leitura?.vinculos?.ligados ?? [];
        const desenho = el.querySelector("[data-fp-vista-rede]");
        const lista = el.querySelector("[data-fp-vista-lista]");
        const buscaEl = lista.querySelector("[data-fp-busca]");
        const painel = el.querySelector("[data-fp-motivo]");
        const svg = rede.querySelector("svg");
        const lados = Number(rede.dataset.fpLados);
        const nosRede = new Map([...rede.querySelectorAll("[data-fp-no]")].map(n => [n.dataset.fpNo, n]));
        const botoes = el.querySelectorAll("[data-fp-no]");
        let selecionado;

        function desenharLinhas() {
            if (desenho.hidden || !rede.clientWidth) return;
            const caixa = rede.getBoundingClientRect();
            const ponto = no => {
                const { left, top, width, height } = no.getBoundingClientRect();
                return [left - caixa.left + width / 2, top - caixa.top + height / 2];
            };
            const raiz = ponto(rede.querySelector(".fpRaiz .fpAvatar"));
            const linha = ([x1, y1], [x2, y2], classe = "") =>
                `<line x1="${esc(x1)}" y1="${esc(y1)}" x2="${esc(x2)}" y2="${esc(y2)}" class="${classe}"/>`;
            const ligacao = ligados.map(({ de, para }) => {
                const a = nosRede.get(String(de)), b = nosRede.get(String(para));
                if (!a || !b) return "";
                const lado = a.closest(".fpLado");
                if (lado !== b.closest(".fpLado")) return linha(ponto(a), ponto(b), "fpLinhaLigada");
                // Do mesmo lado, a ligação contorna os cartões por fora em vez de passar atrás deles.
                const fora = lados > 1 && lado.dataset.fpLado === "0" ? -1 : 1;
                const { left, right } = lado.getBoundingClientRect();
                const x = (fora < 0 ? left : right) - caixa.left, [, y1] = ponto(a), [, y2] = ponto(b);
                return `<path d="M${esc(x)} ${esc(y1)}h${7 * fora}V${esc(y2)}h${-7 * fora}" class="fpLinhaLigada"/>`;
            }).join("");
            // Com a pessoa em cima, um tronco desce entre as colunas e entra em cada cartão. Numa coluna só, chega ao primeiro.
            const empilhada = rede.querySelector(".fpLado").getBoundingClientRect().top - caixa.top > raiz[1];
            const tracos = [...nosRede].map(([id, no], i) => {
                const classe = porId.get(id).hipotese ? "fpLinhaIndicio" : "", [x, y] = ponto(no), { width, height } = no.getBoundingClientRect();
                const borda = x + (x < raiz[0] ? width : -width) / 2;
                if (!empilhada) return linha(raiz, [borda, y], classe);
                if (lados === 1) return i ? "" : linha(raiz, [raiz[0], y - height / 2], classe);
                return `<path d="M${esc(raiz[0])} ${esc(raiz[1])}V${esc(y)}H${esc(borda)}" class="${classe}"/>`;
            }).join("");
            svg.innerHTML = tracos + ligacao;
        }

        function selecionar(no) {
            selecionado = no;
            const vizinhos = new Set(ligados.flatMap(l => String(l.de) === no.id ? [String(l.para)] : String(l.para) === no.id ? [String(l.de)] : []));
            for (const b of botoes) {
                b.setAttribute("aria-pressed", String(b.dataset.fpNo === no.id));
                b.toggleAttribute("data-fp-ligado", vizinhos.has(b.dataset.fpNo));
            }
            painel.innerHTML = painelVinculo(no, nos, ligados, ctx);
            painel.hidden = false;
        }

        selecionar(nos[0]);
        const observador = new ResizeObserver(desenharLinhas);
        observador.observe(rede);
        desenharLinhas();
        const tirarClique = ouvir(el, "click", evento => {
            const b = evento.target.closest("[data-fp-vista], [data-fp-no], [data-fp-perfil], [data-achado], [data-fp-quadro]");
            if (!b) return;
            if (b.hasAttribute("data-fp-quadro")) return ctx.abrirQuadro(b);
            if (b.hasAttribute("data-fp-no")) {
                selecionar(porId.get(b.dataset.fpNo));
                return painel.scrollIntoView({ block: "nearest" });
            }
            if (b.hasAttribute("data-achado")) {
                evento.stopPropagation();
                return globalThis.EstudioAlvos.abrirAchado(b);
            }
            if (b.hasAttribute("data-fp-perfil")) {
                if (evento.metaKey || evento.ctrlKey || evento.shiftKey || evento.altKey) return;
                evento.preventDefault();
                evento.stopPropagation();
                return ctx.abrirPerfil(selecionado.perfil);
            }
            desenho.hidden = b.dataset.fpVista !== "rede";
            lista.hidden = !desenho.hidden;
            el.querySelectorAll(".odAba[data-fp-vista]").forEach(aba =>
                aba.setAttribute("aria-pressed", String(aba.dataset.fpVista === b.dataset.fpVista)));
            if (lista.hidden) {
                painel.hidden = false;
                desenharLinhas();
            } else {
                if (matchMedia("(hover: hover)").matches) buscaEl.focus();
                painel.hidden = ![...lista.querySelectorAll("[data-fp-no]:not([hidden])")].some(o => o.dataset.fpNo === selecionado.id);
            }
        });
        const tirarBusca = ouvir(buscaEl, "input", () => {
            const termo = busca(buscaEl.value).trim();
            let total = 0;
            for (const grupo of lista.querySelectorAll(".fpListaVinculos section")) {
                let visiveis = 0;
                grupo.querySelectorAll("[data-fp-no]").forEach(b => {
                    const no = porId.get(b.dataset.fpNo);
                    b.hidden = !busca([no.nome, no.relacao, no.situacao].filter(Boolean).join(" ")).includes(termo);
                    if (!b.hidden) visiveis++;
                });
                grupo.hidden = !visiveis;
                total += visiveis;
            }
            lista.querySelector("[data-fp-sem-busca]").hidden = total > 0;
            painel.hidden = ![...lista.querySelectorAll("[data-fp-no]:not([hidden])")].some(b => b.dataset.fpNo === selecionado.id);
        });
        return () => { observador.disconnect(); tirarClique(); tirarBusca(); };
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

export const fichaPessoa = { resumo, identidade, localizar, vinculos, bens };
