import { partes } from "./estudio-ficha-partes.js";
import { acaoFichaLigada, pessoasDaFicha } from "./estudio-ficha-pessoa.js";
import { abrirProcessos, plural, valorDe } from "./estudio-ficha-risco.js";

const zonas = [
    { id: "baixo", nome: "Baixo", faixa: "baixa", inicio: 0, fim: 300, cor: "vermelho" },
    { id: "medio", nome: "Médio", faixa: "média", inicio: 300, fim: 500, cor: "amarelo" },
    { id: "bom", nome: "Bom", faixa: "boa", inicio: 500, fim: 1000, cor: "verde" },
];
const nomeZona = id => zonas.find(z => z.id === id)?.nome;
const limiteRenda = 30;
const media = new Intl.NumberFormat("pt-BR", { maximumFractionDigits: 1 });
const inteiro = new Intl.NumberFormat("pt-BR");
const hojeSP = new Intl.DateTimeFormat("pt-BR", { timeZone: "America/Sao_Paulo", day: "2-digit", month: "2-digit", year: "numeric" });
const negacoes = n => n === 0 ? "Sem Negativações" : plural(n, "Negativação", "Negativações");
const limiteEmReais = renda => Math.floor(renda * limiteRenda + 1e-7) / 100;
const dia = valor => {
    const grupos = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(valor);
    if (!grupos) return null;
    const [, d, m, a] = grupos;
    const data = new Date(a + "-" + m + "-" + d + "T00:00:00Z");
    return data.getUTCDate() === Number(d) ? data : null;
};

function tempoDesde(valor) {
    const inicio = dia(valor), hoje = dia(hojeSP.format(new Date()));
    if (!inicio) return "Data Não Informada";
    if (inicio > hoje) return "Vence em " + valor;
    const meses = (hoje.getUTCFullYear() - inicio.getUTCFullYear()) * 12 + hoje.getUTCMonth() - inicio.getUTCMonth()
        - Number(hoje.getUTCDate() < inicio.getUTCDate());
    if (meses < 1) return "Há menos de 1 mês";
    const anos = Math.floor(meses / 12), resto = meses % 12;
    const partes = [anos && plural(anos, "ano", "anos"), resto && plural(resto, "mês", "meses")].filter(Boolean);
    return "Há " + partes.join(" e ");
}

function consultado(c) {
    return c?.score != null || c?.negativacoes != null || (c?.scores?.length ?? 0) > 0;
}

function scores(c) {
    if (c.scores?.length) return [...c.scores];
    return c.score == null ? [] : [{ valor: c.score, nome: c.biro, faixa: c.faixa }];
}

function tituloCredito(c) {
    const zona = nomeZona(c?.zona);
    const score = c?.score ?? c?.scores?.[0]?.valor;
    const partes = [score != null && ("Score " + (zona ?? inteiro.format(score))),
        c?.negativacoes != null && negacoes(c.negativacoes)].filter(Boolean);
    if (partes.length) return partes.join(", ");
    return c?.bases?.some(b => b.estado === "falha") ? "Crédito Sem Resposta" : "Crédito Não Consultado";
}

function lista(titulo, total, linhas, esc) {
    if (!linhas) return "";
    return `<section class="fqCaixa">${titulo ? `<header class="fcCabeca"><h3>${esc(titulo)}</h3>${total ? `<b>${esc(total)}</b>` : ""}</header>` : ""}${linhas}</section>`;
}

function acoesDaFicha(ctx) {
    const { esc, icon } = ctx.pecas, abre = Object.create(null);
    let proxima = 0;
    function linha(titulo, apoio, fazer, { categoria, marca, valor, selecionado, dialogo = true } = {}) {
        const id = proxima++;
        if (fazer) abre[id] = fazer;
        const conteudo = (marca ?? (categoria ? categoriasEstudio.icone(categoria) : ""))
            + `<span class="fqTexto"><b>${esc(titulo)}</b>${apoio ? `<small>${esc(apoio)}</small>` : ""}</span>`
            + (valor ? `<b class="fqValor">${esc(valor)}</b>` : "");
        if (!fazer) return `<div class="fqLinha">${conteudo}</div>`;
        const escolha = selecionado == null ? "" : ` aria-pressed="${selecionado}"`;
        return `<button type="button" class="fqLinha" data-fq-abre="${id}"${dialogo ? ' aria-haspopup="dialog"' : ""}${escolha}>
            ${conteudo}<span class="fqIcone" aria-hidden="true">${icon(selecionado ? "check" : "arrow")}</span></button>`;
    }
    return { abre, linha };
}

function abrirGaveta(ctx, { titulo, apoio, conteudo, abre, origem, voltar, principal }) {
    const corpo = document.createElement("div");
    corpo.className = "fcPainel";
    corpo.innerHTML = conteudo;
    partes.ligar(corpo, ctx, { abre });
    let pe;
    if (principal) {
        pe = document.createElement("div");
        pe.className = "fqPe";
        const botao = document.createElement("button");
        botao.type = "button";
        botao.className = "fqPrincipal";
        botao.textContent = principal.titulo;
        botao.onclick = () => principal.fazer(botao);
        pe.append(botao);
    }
    window.EstudioGaveta.abrir({ titulo, apoio, selo: "credito", corpo, pe, origem, voltar, tamanho: "medio" });
    return corpo;
}

const selo = (estado, texto) => window.seloResultado({ estado, texto });
const marcaBase = (ctx, base) => basesCreditoEstudio.logo(base.base) || ctx.logo?.(base) || categoriasEstudio.icone("credito");
// O contrato só aponta para o resultado de um lote da aplicação.
const resultado = url => typeof url === "string" && /^\/app\/consulta\/lote\/\d+\/?(?:\?[^\s\\]*)?$/.test(url) ? url : null;

function grafico(segmentos, atual, valor, rotulo, esc) {
    const colunas = segmentos.map(s => (s.fim - s.inicio) + "fr").join(" ");
    return `<div class="fcGrafico" style="--fc-colunas:${colunas}" role="img" aria-label="${esc(rotulo)}">
        <div class="fcTrilho" aria-hidden="true">${segmentos.map((s, i) => {
            const posicao = Math.max(0, Math.min(100, (valor - s.inicio) / (s.fim - s.inicio) * 100));
            const ponta = i === 0 && posicao < 30 ? "inicio" : i === segmentos.length - 1 && posicao > 70 ? "fim" : "";
            return `<span class="fcTrecho" data-cor="${s.cor}" data-zona="${s.id ?? ""}">
                ${s === atual ? `<span class="fcPino" data-ponta="${ponta}" style="--fc-posicao:${posicao}%"><b>${esc(s.marca)}</b></span>` : ""}</span>`;
        }).join("")}</div>
        <div class="fcLegendas" aria-hidden="true">${segmentos.map(s => `<span${s === atual ? " data-atual" : ""}>${esc(s.nome)}</span>`).join("")}</div></div>`;
}

function scoreVisual(ctx, score) {
    const { esc } = ctx.pecas, { valor, minimo, maximo, faixa } = score;
    const zona = zonas.find(z => z.id === score.zona);
    const temBarra = minimo === 0 && maximo === 1000 && zona && Number.isFinite(valor) && valor >= 0 && valor <= 1000;
    const escala = Number.isFinite(minimo) && Number.isFinite(maximo) && maximo > minimo
        ? `de ${inteiro.format(minimo)} a ${inteiro.format(maximo)}` : "Escala Não Informada";
    const textoFaixa = faixa ? "Faixa " + faixa : "Faixa Não Informada";
    const nome = score.nome || "Base Não Informada";
    const topo = `<span class="fcBaseScore">${marcaBase(ctx, score)}<span><b>${esc(nome)}</b><small>${esc(textoFaixa + ", " + escala)}</small></span></span>`;
    if (!temBarra) return topo + `<strong class="fcNumero">${esc(inteiro.format(valor))}</strong>`;
    const segmentos = zonas.map(z => ({ ...z, marca: inteiro.format(valor) }));
    return topo + grafico(segmentos, segmentos[zonas.indexOf(zona)], valor, `Score ${valor}, ${zona.nome} na escala de 0 a 1.000`, esc);
}

// O que a faixa quer dizer na prática. Só vale na escala de 0 a 1.000.
const leituras = {
    baixo: ["at", "Risco Alto de Atraso", "Para alugar ou vender a prazo, peça garantia ou fiador."],
    medio: ["at", "Risco Médio de Atraso", "Confira as negativações e a renda antes de fechar."],
    bom: ["ok", "Risco Baixo de Atraso", "O histórico nesta base favorece a aprovação."],
};

function conclusaoDoScore(ctx, score, negativadas) {
    const { esc } = ctx.pecas, leitura = leituras[score.zona];
    if (!leitura) {
        return `<section class="fcConclusao" data-tom="nao"><b>${esc(score.faixa ? "Faixa " + score.faixa : "Faixa Não Informada")}</b>
            <p>${esc(score.motivo || "A base devolveu o número sem dizer se é bom ou ruim.")}</p></section>`;
    }
    const [tom, titulo, texto] = leitura, proxima = zonas[zonas.findIndex(z => z.id === score.zona) + 1];
    const ressalva = tom === "ok" && negativadas > 0;
    return `<section class="fcConclusao" data-tom="${ressalva ? "at" : tom}"><b>${esc(titulo)}</b>
        <p>${esc(ressalva ? "O score é bom, mas há negativação nesta base. Confira antes de fechar." : texto)}</p>
        ${proxima ? `<p>${esc(`Faltam ${plural(proxima.inicio - score.valor, "ponto", "pontos")} para a faixa ${proxima.faixa}.`)}</p>` : ""}
        ${score.motivo ? `<p>${esc("Motivo informado: " + score.motivo)}</p>` : ""}</section>`;
}

// A gaveta explica uma base por vez. As outras ficam na comparação, e o clique troca de base.
function abrirScore(ctx, dados, score, origem, voltar) {
    const { c, listaScore, fiadores } = dados, { esc, icon, dinheiro } = ctx.pecas, { abre, linha } = acoesDaFicha(ctx);
    const reabrir = () => abrirScore(ctx, dados, score, origem, voltar);
    const base = (c.bases ?? []).find(b => b.base === score.base);
    const nome = score.nome || "Base Não Informada";
    const achadas = (c.itens ?? []).map((item, i) => ({ item, i })).filter(({ item }) => item.bases?.includes(score.base));
    const quantas = Math.max(achadas.length, base?.quantidade ?? 0);
    const comValor = achadas.filter(({ item }) => item.valor != null);
    const total = comValor.length && comValor.length === quantas ? comValor.reduce((n, { item }) => n + item.valor, 0) : null;
    const renderizar = lista => lista.map(({ item, i }) => linha(item.credor || "Credor Não Informado", tempoDesde(item.data),
        b => abrirNegativacao(ctx, c, i, b, reabrir), { valor: valorDe(ctx, item.valor) })).join("");
    const restantes = achadas.slice(3), ocultas = quantas - achadas.length;
    const negativacoes = base?.estado !== "respondeu" ? "" : lista(`${negacoes(quantas)} na ${nome}`, total != null && dinheiro(total),
        quantas ? renderizar(achadas.slice(0, 3))
            + (restantes.length ? `<details class="fcMais"><summary class="fqLink">Ver Mais ${restantes.length}<span class="fqIcone" aria-hidden="true">${icon("arrow")}</span></summary>${renderizar(restantes)}</details>` : "")
            + (ocultas > 0 ? linha(plural(ocultas, "Registro sem Detalhes", "Registros sem Detalhes")) : "")
            : linha("Nenhuma Dívida Informada", "Esta base respondeu e não trouxe negativação."), esc);

    const comparacao = (c.bases ?? []).filter(b => b.base !== score.base && b.base !== "protestos").map(b => {
        const marca = marcaBase(ctx, b), outro = listaScore.find(s => s.base === b.base);
        const n = b.estado === "respondeu" ? Math.max(b.quantidade ?? 0, (c.itens ?? []).filter(item => item.bases?.includes(b.base)).length) : null;
        if (b.estado === "falta") {
            return b.fonte ? linha("Consultar a " + b.nome, "Pode ter dívida que não aparece aqui",
                o => ctx.consultar({ familia: "credito", fonte: b.fonte, voltar: reabrir }, o), { marca }) : "";
        }
        const apoio = n == null ? "Sem Resposta" : negacoes(n);
        return outro ? linha(b.nome, apoio, () => abrirScore(ctx, dados, outro, origem, voltar), { marca, valor: "Score " + inteiro.format(outro.valor) })
            : linha(b.nome, apoio, null, { marca });
    }).join("") + (c.protestos === "falta" ? linha("Consultar Protestos", "Dívidas levadas a cartório",
        o => ctx.consultar({ familia: "dividas", fonte: "protestos", voltar: reabrir }, o), { categoria: "dividas" }) : "");

    const url = resultado(score.url);
    const acoes = (score.zona && score.zona !== "bom" && fiadores.length ? linha("Achar um Fiador", plural(fiadores.length, "pessoa ligada", "pessoas ligadas"),
        b => abrirFiadores(ctx, fiadores, b, { voltar: reabrir }), { categoria: "vinculos" }) : "")
        + (url ? linha("Ver Consulta Completa", [nome, score.data].filter(Boolean).join(", "),
            b => ctx.abrirResultado(url, b, reabrir), { categoria: "certidoes" }) : "");
    const conteudo = conclusaoDoScore(ctx, score, quantas)
        + `<section class="fqCaixa"><div class="fcScore fcScoreGaveta">${scoreVisual(ctx, score)}</div></section>`
        + negativacoes + lista("Outras Bases", "", comparacao, esc) + lista("Próximos Passos", "", acoes, esc);
    const testar = !ctx.pj && Number.isFinite(c.renda) && c.renda > 0;
    abrirGaveta(ctx, { titulo: "Score " + inteiro.format(score.valor), apoio: [nome, score.data && "Consultado em " + score.data].filter(Boolean).join(", "),
        conteudo, abre, origem, voltar,
        principal: testar ? { titulo: "Testar Aluguel ou Parcela", fazer: () => {
            window.EstudioGaveta.fechar();
            requestAnimationFrame(() => document.getElementById("fcParcela")?.focus());
        } } : null });
}

function prazoNoCadastro(ctx, item) {
    const { esc } = ctx.pecas, inicio = dia(item.data), fim = dia(item.sai_em);
    const hoje = dia(hojeSP.format(new Date()));
    if (!inicio || !(fim > inicio)) {
        return `<section class="fqCaixa fcMedida"><b>Tempo no Cadastro</b><small>${inicio
            ? esc("Vencimento em " + item.data + ". Prazo de Saída Não Informado.") : "Data de Vencimento Não Informada"}</small></section>`;
    }
    const valor = Math.max(0, Math.min(100, (hoje - inicio) / (fim - inicio) * 100));
    return `<section class="fqCaixa fcMedida"><b>Tempo no Cadastro</b>
        <div class="fcTrilho fcPrazo" style="--fc-posicao:${valor}%" role="img" aria-label="Hoje está em ${Math.round(valor)}% do prazo">
            <span class="fcProgresso"></span><span class="fcPino" data-ponta="${valor < 10 ? "inicio" : valor > 90 ? "fim" : ""}" aria-hidden="true"><b>Hoje</b></span>
        </div><div class="fcDatas"><span><b>${esc(item.data)}</b><small>${inicio > hoje ? "Vence em" : "Venceu"}</small></span>
            <span><b>${esc(item.sai_em.slice(3))}</b><small>Prazo para sair</small></span></div>
        ${hoje >= fim ? "<small>Prazo de Cinco Anos Encerrado</small>" : ""}</section>`;
}

function estadoBase(base, item) {
    if (base.estado === "falha") return selo("nao", "Sem Resposta");
    if (base.estado !== "respondeu" || !Array.isArray(item.bases)) return selo("nao", "Não Informado");
    return item.bases.includes(base.base) ? selo("at", "Consta") : selo("ok", "Não Consta");
}

function painelBases(ctx, c, item, abre, voltar) {
    const { esc } = ctx.pecas;
    const bases = (c.bases ?? []).filter(b => b.base !== "protestos");
    if (!bases.length) return "";
    return `<div class="fqCaixa fcBases">${bases.map((base, i) => {
        const chave = "base-" + i;
        const rotulo = esc(base.nome || basesCreditoEstudio.nomes[base.base] || "Base Não Informada");
        const marca = marcaBase(ctx, base);
        if (base.estado === "falta" && base.fonte) {
            abre[chave] = origem => ctx.consultar({ familia: "credito", fonte: base.fonte, voltar }, origem);
            return `<button type="button" class="odBotao fcBase" data-fq-abre="${chave}" aria-haspopup="dialog">${marca}
                <span><b>${rotulo}</b><small>Consultar</small></span></button>`;
        }
        return `<div class="fcBase">${marca}<span><b>${rotulo}</b>${estadoBase(base, item)}</span></div>`;
    }).join("")}</div>`;
}

function abrirNegativacao(ctx, c, indice, origem, voltar) {
    const { esc, icon } = ctx.pecas, { abre, linha } = acoesDaFicha(ctx);
    const itens = c.itens, item = itens[indice], credor = item.credor || "Credor Não Informado";
    const reabrir = () => abrirNegativacao(ctx, c, indice, origem, voltar);
    const valor = valorDe(ctx, item.valor);
    const criarTarefa = b => ctx.tarefa({ titulo: "Conferir Negativação de " + credor,
        descricao: `Credor: ${credor}\nValor: ${valor}\nVencimento: ${item.data || "Não Informado"}`, origem: b, voltar: reabrir });
    const temProcessos = item.processos > 0 && !!item.credor;
    const abrirDoCredor = b => abrirProcessos(ctx, "Processos de " + credor, { lado: "re", contra: item.credor }, b, reabrir);
    const base = (c.bases ?? []).find(b => item.bases?.includes(b.base) && resultado(b.url));
    const data = (c.scores ?? []).find(s => s.base === base?.base)?.data;
    const acoes = [
        c.protestos === "falta" && linha("Consultar Protestos", "Dívidas levadas a cartório",
            b => ctx.consultar({ familia: "dividas", fonte: "protestos", voltar: reabrir }, b), { categoria: "dividas" }),
        temProcessos && linha("Criar Tarefa", "Já vem com credor, valor e data", criarTarefa, { categoria: "tarefa" }),
        base && linha("Ver Consulta Completa", [base.nome, data].filter(Boolean).join(", "),
            b => ctx.abrirResultado(base.url.split("?")[0], b, reabrir), { categoria: "certidoes" }),
    ].filter(Boolean).join("");
    const total = c.negativacoes ?? itens.length;
    const maior = indice === 0 && total === itens.length && total > 1 && item.valor != null;
    const conteudo = `<div class="fcMontante"><strong>${esc(valor)}</strong>
        ${maior ? `<small>${esc(`Maior das ${inteiro.format(total)} negativações`)}</small>` : ""}</div>
        ${prazoNoCadastro(ctx, item)}${painelBases(ctx, c, item, abre, reabrir)}${lista("", "", acoes, esc)}`;
    abrirGaveta(ctx, { titulo: credor, apoio: `Negativação ${indice + 1} de ${itens.length}`, conteudo, abre, origem, voltar,
        principal: temProcessos ? { titulo: "Ver Processo Deste Credor", fazer: abrirDoCredor } : { titulo: "Criar Tarefa", fazer: criarTarefa } });

    const fechar = window.EstudioGaveta.el.querySelector('[data-a="close"]');
    const setas = document.createElement("div");
    setas.className = "fcSetas";
    for (const [passo, nome] of [[-1, "Anterior"], [1, "Próxima"]]) {
        const botao = document.createElement("button");
        botao.type = "button";
        botao.className = "odBotao icone";
        botao.setAttribute("aria-label", nome);
        botao.innerHTML = icon("arrow");
        botao.disabled = !itens[indice + passo];
        botao.onclick = () => {
            abrirNegativacao(ctx, c, indice + passo, origem, voltar);
            const botoes = [...window.EstudioGaveta.el.querySelectorAll(".fcSetas button:enabled")];
            (botoes.find(b => b.getAttribute("aria-label") === nome) ?? botoes[0])?.focus();
        };
        setas.append(botao);
    }
    fechar.before(setas);
}

function listaNegativacoes(ctx, c, acoes) {
    const { esc, icon, dinheiro } = ctx.pecas;
    const itens = c.itens ?? [];
    const abrirTodas = b => {
        const painel = acoesDaFicha(ctx);
        const conteudo = lista(negacoes(c.negativacoes), c.negativado != null && dinheiro(c.negativado),
            renderizar(itens, painel, () => abrirTodas(b)) + semDetalhes, esc);
        abrirGaveta(ctx, { titulo: "Negativações", conteudo, abre: painel.abre, origem: b });
    };
    const renderizar = (lista, { linha }, voltar) => lista.map((item, i) => linha(item.credor || "Credor Não Informado",
        tempoDesde(item.data), b => abrirNegativacao(ctx, c, i, b, voltar), { valor: valorDe(ctx, item.valor) })).join("");
    const faltam = c.negativacoes - itens.length;
    const semDetalhes = faltam > 0 ? acoes.linha(plural(faltam, "Registro sem Detalhes", "Registros sem Detalhes")) : "";
    let linhas = renderizar(itens.slice(0, 3), acoes) + (itens.length < 3 ? semDetalhes : "");
    if (itens.length > 3 || itens.length === 3 && faltam > 0) {
        acoes.abre.todas = abrirTodas;
        linhas += `<button type="button" class="fqLink" data-fq-abre="todas" aria-haspopup="dialog">Ver Todas
            <span class="fqIcone" aria-hidden="true">${icon("arrow")}</span></button>`;
    }
    if (!linhas) linhas = acoes.linha("Nenhuma Negativação Informada", "Nas bases que responderam.");
    return lista(negacoes(c.negativacoes), c.negativado != null && dinheiro(c.negativado), linhas, esc);
}

function lerParcela(texto) {
    const valor = texto.trim().replace(/^R\$\s*/i, "");
    if (!/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{1,2})?$/.test(valor)) return null;
    const reais = Number(valor.replaceAll(".", "").replace(",", "."));
    return reais > 0 && Number.isSafeInteger(Math.round(reais * 100)) ? reais : null;
}

function avaliar(c, valor, score) {
    const percentual = valor / c.renda * 100;
    const cabe = valor <= limiteEmReais(c.renda);
    const risco = c.zona ? c.zona !== "bom" : !!c.atencao;
    const negativado = c.negativacoes > 0;
    const contra = [risco && "o score", negativado && "as negativações"].filter(Boolean);
    const falta = score == null || (!c.zona && !score.faixa) || c.negativacoes == null || c.bases?.some(b => b.estado === "falha");
    const motivos = contra.join(" e ");
    const conclusao = falta ? ["nao", "Falta Conferir", cabe
        ? "O valor cabe na renda. Ainda falta uma resposta conclusiva sobre score ou negativações."
        : "O valor passa de 30% da renda e ainda faltam respostas sobre o crédito."]
        : !cabe ? ["at", "Acima da Renda", "O valor passa de 30% da renda presumida."]
        : motivos ? ["at", "Só com Garantia", `Cabe na renda, mas ${motivos} ${contra.length === 2 || negativado ? "pesam" : "pesa"} contra.`]
        : c.divida_uniao > 0 ? ["at", "Com Ressalva", "O valor cabe na renda, mas há dívida com a União."]
        : ["ok", "Cabe na Renda", "O valor cabe na renda, sem alerta no score e sem negativações nas bases que responderam."];
    const arredondado = media.format(percentual) + "%";
    const texto = percentual > 999 ? "Mais de 999%" : !cabe && arredondado === "30%" ? "Mais de 30%" : arredondado;
    return { percentual, texto, cabe, risco, conclusao };
}

function abrirTeste(ctx, dados, valor, origem) {
    const { c, score, fiadores, bens } = dados, { esc, dinheiro, icon } = ctx.pecas;
    const teste = avaliar(c, valor, score);
    const [estado, titulo, motivo] = teste.conclusao, { abre, linha } = acoesDaFicha(ctx);
    const paraBens = () => { window.EstudioGaveta.fechar(); ctx.irPara("bens"); };
    const voltar = () => abrirTeste(ctx, dados, valor, origem);
    const checar = (tom, nome, apoio) => `<div class="fqLinha fcChecagem" data-tom="${tom}"><span class="fqIcone" aria-hidden="true">
        ${icon({ at: "atencao", nao: "ended", ok: "check" }[tom])}</span><span class="fqTexto"><b>${esc(nome)}</b><small>${esc(apoio)}</small></span></div>`;
    const zona = zonas.find(z => z.id === c.zona);
    const checks = [
        score ? checar(!zona && !score.faixa ? "nao" : teste.risco ? "at" : "ok", "Score " + inteiro.format(score.valor),
            [zona ? "Faixa " + zona.faixa : score.faixa, score.nome].filter(Boolean).join(" na ") || "Faixa Não Informada")
            : checar("nao", "Score", "Sem Informação"),
        c.negativacoes == null ? checar("nao", "Negativações", "Sem Informação")
            : checar(c.negativacoes > 0 ? "at" : "ok", negacoes(c.negativacoes),
                c.negativado != null ? dinheiro(c.negativado) + " no total" : "Nas bases que responderam."),
        c.divida_uniao > 0 && checar("at", "Dívida com a União", dinheiro(c.divida_uniao)),
        ...(c.bases ?? []).filter(b => b.estado === "falha").map(b => checar("nao", b.nome, "Sem Resposta")),
    ].filter(Boolean).join("");
    const segmentos = [
        { inicio: 0, fim: limiteRenda, nome: "Cabe", cor: "verde", marca: teste.texto },
        { inicio: limiteRenda, fim: 75, nome: `Acima de 30%, ${dinheiro(limiteEmReais(c.renda))}`, cor: "vermelho", marca: teste.texto },
    ];
    const acoes = (bens ? linha("Ver Bens em Garantia", bens, paraBens, { categoria: "bens", dialogo: false }) : "")
        + linha("Criar Tarefa", "Já vem com o resultado do teste", b => ctx.tarefa({
            titulo: "Conferir Aluguel ou Parcela", descricao: `${dinheiro(valor)} por mês. ${titulo}. ${motivo}`, origem: b, voltar,
        }), { categoria: "tarefa" });
    const conteudo = `<section class="fcConclusao" data-tom="${estado}"><b>${esc(titulo)}</b><p>${esc(motivo)}</p></section>
        <section class="fqCaixa fcMedida"><b>Quanto da Renda</b>${grafico(segmentos, segmentos[teste.cabe ? 0 : 1],
            teste.percentual, `${teste.texto} da renda presumida, limite de 30%`, esc)}</section>
        ${lista("", "", checks, esc)}${lista("", "", acoes, esc)}`;
    abrirGaveta(ctx, { titulo: "Aluguel de " + dinheiro(valor), apoio: teste.texto + " da renda presumida", conteudo, abre, origem,
        principal: fiadores.length ? { titulo: "Achar um Fiador", fazer: b => abrirFiadores(ctx, fiadores, b, { valor, voltar }) } : null });
}

function abrirFiadores(ctx, fiadores, origem, { valor, voltar } = {}) {
    const { esc, dinheiro } = ctx.pecas, { abre, linha } = acoesDaFicha(ctx);
    let escolha;
    const linhas = fiadores.map(no => linha(no.nome, [...no.motivos][0] || "Vínculo Não Informado", b => selecionar(no, b),
        { marca: identidadeEstudio.letras(no.nome, "PF"), selecionado: false, dialogo: false })).join("");
    const corpo = abrirGaveta(ctx, { titulo: "Achar um Fiador", apoio: valor ? "Para aluguel de " + dinheiro(valor) : "",
        conteudo: lista("Pessoas Ligadas", inteiro.format(fiadores.length), linhas, esc) + '<div data-credito-passo hidden></div>',
        abre, origem, voltar });
    const detalhe = corpo.querySelector("[data-credito-passo]");
    const botoes = [...corpo.querySelectorAll("[aria-pressed]")];
    async function selecionar(no, botao) {
        const atual = escolha = Symbol();
        botoes.forEach(b => {
            b.setAttribute("aria-pressed", String(botao === b));
            b.querySelector(".fqIcone").innerHTML = ctx.pecas.icon(b === botao ? "check" : "arrow");
        });
        detalhe.hidden = false;
        detalhe.textContent = "";
        const status = document.createElement("p");
        status.setAttribute("role", "status");
        status.className = "fcEstado";
        detalhe.append(status);
        const abrir = acaoFichaLigada(ctx, no);
        function acao() {
            if (!abrir) return;
            const b = document.createElement("button");
            b.type = "button";
            b.className = "odBotao";
            b.textContent = abrir.titulo;
            b.onclick = () => abrir.fazer(b);
            detalhe.append(b);
        }
        if (!abrir || abrir.titulo !== "Abrir Ficha") {
            status.textContent = "Ficha Ainda Não Disponível";
            acao();
            return;
        }
        status.textContent = "Lendo a Ficha";
        const vigente = () => escolha === atual && window.EstudioGaveta.vigente(detalhe);
        try {
            const ficha = await ctx.lerFichaLigada(Number(no.perfil));
            if (!vigente()) return;
            if (!ficha?.dados) throw new Error();
            const c = ficha.dados.leitura?.credito;
            if (consultado(c) || c?.bases?.some(b => b.estado === "falha")) {
                status.textContent = tituloCredito(c);
                if (c.renda != null) {
                    const renda = document.createElement("small");
                    renda.className = "fcEstado";
                    renda.textContent = "Renda Presumida de " + dinheiro(c.renda);
                    detalhe.append(renda);
                }
                acao();
                return;
            }
            const card = await ctx.ofertaCredito(ficha, {
                fiador: no.nome,
                voltar: () => abrirFiadores(ctx, fiadores, origem, { valor, voltar }),
            });
            if (!vigente()) return;
            if (card) detalhe.replaceChildren(card);
            else { status.textContent = "Crédito Não Consultado"; acao(); }
        } catch {
            if (vigente()) { status.textContent = "Não Foi Possível Ler a Ficha"; acao(); }
        }
    }
}

function atalhos(ctx, c, fiadores, bens, acoes) {
    const { esc, dinheiro } = ctx.pecas, { linha } = acoes;
    const { dividas, processos } = ctx.leitura;
    const para = (categoria, titulo, apoio) => linha(titulo, apoio, () => ctx.irPara(categoria), { categoria, dialogo: false });
    if (!consultado(c)) {
        const valor = dividas?.uniao ?? dividas?.total;
        const n = dividas?.itens?.length ?? 0;
        return lista("O Que a Ficha Já Mostra", "", [
            (valor > 0 || n > 0) && para("dividas", dividas.uniao > 0 ? "Ver Dívidas com a União" : "Ver Dívidas e Protestos",
                valor > 0 ? dinheiro(valor) : plural(n, "registro", "registros")),
            processos?.total > 0 && para("processos", "Ver Processos", processos.re
                ? "Parte ré em " + plural(processos.re, "processo", "processos") : plural(processos.total, "processo", "processos")),
            bens && para("bens", "Ver Bens", bens),
        ].filter(Boolean).join(""), esc);
    }
    const achado = c.itens?.find(item => item.processos > 0 && item.credor);
    const re = processos?.re ?? achado?.processos;
    return lista("Próximos Passos", "", [
        fiadores.length && linha("Achar um Fiador", plural(fiadores.length, "pessoa ligada", "pessoas ligadas"),
            b => abrirFiadores(ctx, fiadores, b), { categoria: "vinculos" }),
        re > 0 && linha("Ver Quem Já Cobra na Justiça", re === 1 && achado ? "1 processo de " + achado.credor : plural(re, "processo como ré", "processos como ré"),
            b => abrirProcessos(ctx, "Quem Já Cobra na Justiça", { lado: "re" }, b), { categoria: "processos" }),
        bens && para("bens", "Ver Bens em Garantia", bens),
    ].filter(Boolean).join(""), esc);
}

function informacoesDaFicha(ctx, c) {
    const listaScore = scores(c);
    const score = listaScore.find(s => s.valor === c.score && s.nome === c.biro) ?? listaScore.find(s => s.valor === c.score) ?? listaScore[0];
    if (score && score !== listaScore[0]) {
        listaScore.splice(listaScore.indexOf(score), 1);
        listaScore.unshift(score);
    }
    const documento = v => String(v ?? "").replace(/\D/g, "");
    const fiadores = pessoasDaFicha(ctx).itens.filter(no => no.tipo === "PF"
        && Number(no.perfil) !== Number(ctx.pessoa.id) && (!no.documento || documento(no.documento) !== documento(ctx.pessoa.documento)));
    const imoveis = ctx.imoveis?.length ?? 0;
    const outros = ctx.grupos?.asset?.length ?? 0;
    const bens = imoveis ? plural(imoveis, "imóvel", "imóveis") : outros ? plural(outros, "bem", "bens") : "";
    return { c, score, listaScore, fiadores, bens };
}

function quadroRenda(ctx, c, parcela) {
    if (!Number.isFinite(c.renda) || c.renda <= 0) return "";
    const { esc, dinheiro, icon } = ctx.pecas;
    return `<section class="fqCaixa fcRenda">
        <div><small>${ctx.pj ? "Faturamento Presumido" : "Renda Presumida"}</small><strong>${esc(dinheiro(c.renda))}</strong>
        ${ctx.pj ? "" : `<small>Cabe até <b>${esc(dinheiro(limiteEmReais(c.renda)))}</b> por mês</small>`}</div>
        ${ctx.pj ? "" : `<form class="fcTeste"><label for="fcParcela">Testar Aluguel ou Parcela</label>
            <div class="fcEntrada campoGrande"><span aria-hidden="true">R$</span><input id="fcParcela" type="text" inputmode="decimal" autocomplete="off"
                placeholder="0,00" value="${esc(parcela)}"></div>
            <button type="submit" class="odBotao" aria-haspopup="dialog" disabled><span>Ver Teste</span>${icon("arrow")}</button>
            <span class="fqLeitor" role="status"></span></form>`}</section>`;
}

const memoria = new WeakMap();
const credito = {
    titulo: tituloCredito,
    zona: nomeZona,
    html(ctx) {
        const c = ctx.leitura?.credito ?? {};
        const dados = informacoesDaFicha(ctx, c);
        const acoes = acoesDaFicha(ctx), { abre } = acoes, { esc, icon } = ctx.pecas;
        const { score, fiadores, bens } = dados;
        const anterior = memoria.get(ctx);
        memoria.set(ctx, { dados, abre, parcela: anterior?.parcela ?? "" });
        const passos = atalhos(ctx, c, fiadores, bens, acoes);
        const renda = quadroRenda(ctx, c, anterior?.parcela ?? "");
        const falhas = (c.bases ?? []).filter(base => base.estado === "falha");
        const semResposta = falhas.length ? lista("", "", falhas.map(base =>
            `<div class="fqLinha">${marcaBase(ctx, base)}<span class="fqTexto"><b>${esc(base.nome)}</b></span>${selo("nao", "Sem Resposta")}</div>`).join(""), esc) : "";
        if (!consultado(c)) {
            return `<div class="fqQuadro fcTela">${semResposta || '<div data-credito-passo></div>'}${renda}${passos}</div>`;
        }
        abre.score = b => abrirScore(ctx, dados, score, b);
        const rotuloScore = score && ["Score " + inteiro.format(score.valor), score.nome,
            nomeZona(score.zona), score.faixa && "Faixa " + score.faixa, "Entender Este Score"].filter(Boolean).join(", ");
        const quadroScore = score ? `<button type="button" class="fqLinha fqCaixa fcScore" data-fq-abre="score" aria-haspopup="dialog"
            aria-label="${esc(rotuloScore)}">${scoreVisual(ctx, score)}
            <span class="fqIcone" aria-hidden="true">${icon("arrow")}</span></button>` : "";
        const neg = c.negativacoes != null ? listaNegativacoes(ctx, c, acoes) : "";
        return `<div class="fqQuadro fcTela">${quadroScore}${renda}
            ${neg || passos ? `<div class="fcDupla">${neg}${passos}</div>` : ""}${semResposta}</div>`;
    },
    ligar(el, ctx) {
        const estado = memoria.get(ctx), soltar = partes.ligar(el, ctx, { abre: estado.abre });
        const fim = new AbortController(), { signal } = fim;
        const form = el.querySelector(".fcTeste");
        if (form) {
            const input = form.querySelector("input"), botao = form.querySelector("button");
            const atualizar = () => {
                if (/^\s*R\$/i.test(input.value)) input.value = input.value.replace(/^\s*R\$\s*/i, "");
                estado.parcela = input.value;
                const valor = lerParcela(input.value);
                const { c, score } = estado.dados;
                const rotulo = valor == null ? "Ver Teste" : avaliar(c, valor, score).conclusao[1];
                botao.disabled = valor == null;
                botao.querySelector("span").textContent = rotulo;
                form.querySelector("[role=status]").textContent = valor == null ? "" : rotulo;
            };
            atualizar();
            form.addEventListener("input", atualizar, { signal });
            form.addEventListener("submit", e => {
                e.preventDefault();
                const valor = lerParcela(input.value);
                if (valor != null) abrirTeste(ctx, estado.dados, valor, botao);
            }, { signal });
        }
        const oferta = el.querySelector("[data-credito-passo]");
        if (oferta) Promise.resolve(ctx.ofertaCredito?.(null, { voltar: () => window.EstudioGaveta.fechar() })).then(card => {
            if (card && !signal.aborted && oferta.isConnected) oferta.replaceChildren(card);
        }).catch(() => {});
        return () => { soltar(); fim.abort(); };
    },
};
export const fichaCredito = { credito };
