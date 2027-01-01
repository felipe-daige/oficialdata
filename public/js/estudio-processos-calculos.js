"use strict";

const calculosBase = "/app/atualizacao-judicial";
const nomesCalculo = { sentenca: "Cumprimento de Sentença", atualizacao: "Atualizar um Valor", memoria: "Resultado" };
const etapasCalculo = {
    sentenca: { partes: "Partes", condenacao: "Valores", correcao: "Correção", honorarios: "Honorários" },
    atualizacao: { valor: "Valor", indices: "Correção" },
};
const brlCalculo = new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" });
const dinheiroCalculo = cents => brlCalculo.format(Number(cents) / 100);
const textoCalculo = texto => String(texto ?? "").replaceAll("\u2014", "·");
const dataCalculo = data => /^\d{4}-\d{2}-\d{2}/.test(data || "") ? data.slice(0, 10).split("-").reverse().join("/") : "";
function tiposCalculo(ci = null) {
    return '<div class="calcTipos">' + Object.entries({
        sentenca: ["processos", "Correção, juros, multa e honorários"],
        atualizacao: ["report", "À vista ou em parcelas"],
    }).map(([fluxo, [simbolo, texto]]) => btn(
        ico(simbolo) + '<span><strong>' + nomesCalculo[fluxo] + '</strong><small>' + texto + '</small></span>',
        `abrirCalculo('${fluxo}',${ci})`, "calcTipo",
    )).join("") + '</div>';
}
function escolherCalculo(ci = null) {
    origemNovoCalculo = ci ? document.activeElement : null;
    pop("Novo Cálculo", tiposCalculo(ci), "comecar");
}
// As colunas da linha pronta. Dentro do processo não há o menu de três pontos.
function esqueletoCalculos(ci = false) {
    const { caixa, barra, linha, repetir } = esProcessos;
    return '<div class="surface calcLista" data-espera>' + repetir(4, i => '<article class="calcLinha" aria-hidden="true">' +
        linha(caixa(40) + '<span class="es-texto">' + barra([156, 188, 132, 172][i]) + barra([176, 104, 176, 120][i]) + '</span>') +
        '<div class="calcValor"><strong>' + barra(96) + '</strong><small>' + barra(64) + '</small></div>' +
        '<div class="calcAcoes"><span class="odBotao calcAbrir">' + barra(38) + '</span>' + (ci ? "" : '<span class="ib odBotao icone">' + caixa(20, 20, 6) + '</span>') + '</div></article>') + '</div>';
}
// O salvo abre no resultado; o novo, na primeira etapa; o rascunho, na etapa em que parou.
function esqueletoPreenchimento() {
    const { barra, caixa, repetir } = esProcessos;
    const linha = (sectionData.rows || []).find(l => l.id === view.id);
    const salvo = !!view.id && !linha?.rascunho;
    const etapas = Object.values(etapasCalculo[view.fluxo || linha?.fluxo] || etapasCalculo.sentenca);
    const titulo = view.id || view.etapa ? barra(salvo ? 230 : 128) : etapas[0];
    const pergunta = largura => '<div class="calcCampo"><span>' + barra(largura) + '</span>' + caixa("100%", 44, 12) + '</div>';
    return '<div class="calcEditor" data-espera aria-hidden="true"><div class="calcCabecalho"><div><h1>' + titulo + '</h1>' +
        (salvo ? '<small>' + barra(176) + '</small>' : "") + '</div></div>' +
        (salvo ? "" : '<nav class="calcPassos">' + etapas.map(nome => '<button type="button" class="odBotao calcPasso" disabled>' + nome + '</button>').join("") + '</nav>') +
        '<div class="calcGrade' + (salvo ? " calcResultado" : "") + '"><div class="calcConteudo">' +
        (salvo ? '<section class="surface calcCard"><h2>Parcelas e Vencimentos</h2><p class="calcAjuda">' + barra("74%") + '</p>' + repetir(3, i =>
            '<div class="calcParcela"><div><strong>' + barra(72) + '</strong><small>' + barra(132) + '</small><small>' + barra([236, 212, 224][i]) + '</small></div><strong>' + barra(88) + '</strong></div>') + '</section>'
            : '<section class="surface calcCard calcVinculo"><div><h2>Sem Processo</h2></div><div class="calcAcoes"><span class="odBotao">Ligar Processo</span></div></section>' +
                '<section class="surface calcCard"><h2>' + barra(190) + '</h2><p class="calcAjuda">' + barra("56%") + '</p><div class="calcCampos">' +
                repetir(4, i => pergunta([84, 78, 142, 56][i])) + '</div></section>') +
        '</div><aside class="surface calcCard calcResumo"><small>' + barra(112) + '</small><strong class="calcTotal">' + barra(168) + '</strong>' +
        (salvo ? '<div class="calcBarra"></div><dl class="calcComposicao">' + repetir(4, i => '<div><dt>' + barra([72, 96, 56, 84][i]) + '</dt><dd>' + barra(72) + '</dd></div>') + '</dl>' : "") + '</aside>' +
        (salvo ? '<footer class="calcRodape"><div class="calcAcoes calcExportacoes">' + repetir(2, i => '<span class="odBotao">' + barra([92, 104][i]) + '</span>') + '</div></footer>' : "") + '</div></div>';
}
function opcoesCalculo(row) {
    pop("Opções do Cálculo", '<div class="modoLista">' +
        btn("Abrir", `abrirCalculo(${row.id})`, "", "open") +
        (!row.rascunho ? btn("Baixar PDF", `exportarDaLista(${row.id},'pdf',this)`, "", "download") +
            btn("Planilha Excel", `exportarDaLista(${row.id},'excel',this)`, "", "download") : "") +
        (row.processo ? btn("Abrir Processo", `showCase(${row.processo.id},'calculos')`, "", "processos") : "") +
        btn("Excluir", `confirmarExclusaoCalculo(${row.id})`, "danger", "trash") + '</div>');
}
function confirmarExclusaoCalculo(id) {
    pop("Excluir Cálculo", "<p>O cálculo e sua memória serão excluídos.</p>" + confirmarAcao("Excluir", `excluirCalculo(${id},this)`, true));
}
async function excluirCalculo(id, botao) {
    botao.disabled = true;
    try {
        await send(calculosBase + "/" + id, null, "DELETE");
        closePop();
        if (view.key === "case") atualizarCalculosProcesso(view.id);
        else refresh();
    } catch (erro) {
        showError(errorText(erro));
        botao.disabled = false;
    }
}
function listaCalculos(dados, ci = null) {
    if (!dados.rows.length) return empty("Nenhum Cálculo Encontrado", "", {
        icone: "calc", acao: ci ? "" : "escolherCalculo()", rotulo: "Novo Cálculo", cria: true,
    });
    return '<div class="surface calcLista">' + dados.rows.map(row => {
        const id = Number(row.id), abrir = `abrirCalculo(${id},${ci})`;
        const info = ci ? (row.data_calculo ? "Atualizado Até " + dataCalculo(row.data_calculo) : "") :
            (row.processo ? row.numero || row.processo.numero : row.numero || "Sem Processo");
        const data = row.data_calculo || row.atualizado;
        const total = row.total_cents == null ? (row.rascunho ? "Em Preenchimento" : "Total Indisponível") : dinheiroCalculo(row.total_cents);
        return '<article class="calcLinha">' + btn(ico("calc") + '<span><strong>' + esc(textoCalculo(row.titulo || nomesCalculo[row.fluxo])) +
            '</strong>' + (info ? '<small>' + esc(info) + '</small>' : "") + '</span>', abrir, "calcNome") +
            '<div class="calcValor"><strong>' + total + '</strong>' + (row.rascunho ? chip("Rascunho", "amber") :
                (!ci && data ? '<small>' + (data.slice(0, 10) === TODAY ? "Hoje" : dataCalculo(data)) + '</small>' : "")) +
            '</div><div class="calcAcoes">' +
            (ci && !row.rascunho ? btn("PDF", `exportarDaLista(${id},'pdf',this)`, "", "download") +
                btn("Excel", `exportarDaLista(${id},'excel',this)`, "", "download") : "") +
            btn("Abrir", abrir, "calcAbrir") +
            (!ci ? ib("more", "Opções do Cálculo", `opcoesCalculo(${JSON.stringify({
                id, rascunho: !!row.rascunho, processo: row.processo ? { id: Number(row.processo.id) } : null,
            })})`) : "") + '</div></article>';
    }).join("") + '</div>' + (ci ? '<div class="end" data-calc-paginas>' + paginacaoEstudio(dados.page, dados.pages) + '</div>' :
        pager("pageCalculos", dados.pages));
}
function telaCalculos(espera) {
    if (view.id || view.fluxo) return '<div data-calc-editor>' + (espera ? esqueletoPreenchimento() : "") + '</div>';
    const filtro = view.situacao || "todos";
    return '<div class="calcArea"><div class="calcListaTopo"><h1>Cálculos</h1>' + tiposCalculo() + '</div>' +
        '<div class="calcFiltros">' + abas(Object.entries({ todos: "Todos", processo: "Com Processo", rascunho: "Rascunhos" })
            .map(([k, nome]) => [k, nome + (espera ? "" : " " + Number(sectionData.contagens?.[k] || 0))]),
            filtro, k => `view.situacao='${k}';view.pageCalculos=1;refresh(true)`, "Filtrar Cálculos") +
        quickFind("calculos", "Nome, Parte ou Processo", view.q, "view.q=this.value;view.pageCalculos=1;filterSoon()") + '</div>' +
        '<div data-calc-lista>' + (espera ? esqueletoCalculos() : listaCalculos(sectionData)) + '</div></div>';
}
async function atualizarCalculosProcesso(ci, pagina = 1, devolver = null) {
    const host = main.querySelector("[data-calculos-processo]");
    if (!host || view.id !== ci) return;
    try {
        const lista = await esProcessos.aguardar(host, send(calcListar(pagina, "", "todos", ci), null, "GET"), {
            nome: "Cálculos", atual: () => host.isConnected,
            desenhar() { if (!host.querySelector(".calcLista")) host.innerHTML = esqueletoCalculos(); },
            pronto: dados => dados,
        });
        if (!lista || !host.isConnected) return;
        if (lista.pages && pagina > lista.pages) return atualizarCalculosProcesso(ci, lista.pages, devolver);
        const aba = main.querySelector(".detailTabs [aria-pressed=true]");
        if (aba) aba.innerHTML = "Cálculos" + (lista.total ? countLabel(Number(lista.total)) : "");
        const detalhe = details.get(ci);
        if (detalhe) detalhe.calculoTotal = lista.total;
        host.innerHTML = listaCalculos(lista, ci);
        host.querySelector("od-paginacao")?.addEventListener("paginar", ev => atualizarCalculosProcesso(ci, ev.detail));
        if (devolver) {
            const botoes = [...host.querySelectorAll("button[onclick]")];
            const mesmo = botoes.find(b => b.getAttribute("onclick") === devolver && b.classList.contains("calcAbrir") && b.offsetWidth) ||
                botoes.find(b => b.getAttribute("onclick") === devolver && b.classList.contains("calcNome"));
            (mesmo || aba)?.focus({ preventScroll: true });
        }
    } catch (erro) {
        if (host.isConnected) host.innerHTML = retryBlock(erro, `atualizarCalculosProcesso(${ci},${pagina})`);
    }
}

async function pedidoCalculo(url, corpo, method = "POST", signal = undefined) {
    const resp = await fetch(url, {
        method, signal, cache: "no-store", credentials: "same-origin", redirect: "error",
        headers: {
            Accept: "application/json", "Content-Type": "application/json", "X-Requested-With": "XMLHttpRequest",
            "X-CSRF-TOKEN": $('meta[name="csrf-token"]').content,
        },
        body: JSON.stringify(corpo),
    });
    const json = await resp.json().catch(() => ({}));
    if (!resp.ok) {
        const primeira = Object.values(json.errors || {})[0];
        const erro = new Error(resp.status === 409 ? "Este cálculo mudou em outra aba." :
            json.erro || (Array.isArray(primeira) ? primeira[0] : primeira) || "Não Foi Possível Concluir. Tente de Novo.");
        erro.status = resp.status;
        erro.campos = json.errors || {};
        throw erro;
    }
    return json;
}

const numeroCalculo = valor => {
    const texto = String(valor).trim().replace(/^R\$\s*/, "");
    if (!/^\d[\d.]*([,]\d{0,2})?$/.test(texto)) return 0;
    const [reais, cents = ""] = texto.replaceAll(".", "").split(",");
    const resultado = Number(reais) * 100 + Number(cents.padEnd(2, "0"));
    return Number.isSafeInteger(resultado) ? resultado : 0;
};
const decimalCalculo = new Intl.NumberFormat("pt-BR", { minimumFractionDigits: 2 });
const verbaCalculo = (tipo = "principal") => ({
    descricao: "", natureza: tipo === "custas" ? "custas" : "principal",
    situacao: tipo === "pagamento" ? "pago" : "devido", valor_cents: 0, data_correcao: "", data_juros: null,
});
function migrarCalculoAntigo(r) {
    if (Array.isArray(r.verbas) || !r.valor_cents || !r.data_base) return;
    const casos = { dano_moral: "dano moral", dano_material: "dano material", outro: "valor da condenação" };
    const tipos = { iniciais: "Custas iniciais", preparo: "Preparo de recurso", pericia: "Honorários periciais",
        diligencia: "Diligência de oficial de justiça", outra: "Outra despesa" };
    const caso = (r.caso === "outro" && r.caso_outro?.trim()) || casos[r.caso] || casos.outro;
    const detalhe = r.juros_desde === "outra" && r.juros_outra?.trim() ? " · Juros desde: " + r.juros_outra.trim() : "";
    r.verbas = [{ ...verbaCalculo(), descricao: "Condenação: " + caso + detalhe,
        valor_cents: r.valor_cents, data_correcao: r.data_base, data_juros: r.data_juros || r.data_base }];
    for (const c of r.tem_custas === true && Array.isArray(r.custas) ? r.custas : []) {
        const juros = r.custas_juros === "pagamento" ? c.data :
            r.custas_juros === "data" && r.custas_juros_data ? [r.custas_juros_data, c.data].sort().at(-1) : null;
        r.verbas.push({ ...verbaCalculo("custas"), valor_cents: c.valor_cents, data_correcao: c.data, data_juros: juros,
            descricao: ((!c.tipo || c.tipo === "outra") && c.descricao?.trim()) || tipos[c.tipo] || "Custas e despesas processuais" });
    }
    for (const k of ["valor_cents", "caso", "caso_outro", "data_base", "juros_desde", "juros_outra", "data_juros", "tem_custas", "custas", "custas_juros", "custas_juros_data"]) delete r[k];
}
function dataParcela(primeiro, i) {
    if (!primeiro) return "";
    const [ano, mes, dia] = primeiro.split("-").map(Number);
    const data = new Date(Date.UTC(ano, mes + i, 0));
    data.setUTCDate(Math.min(dia, data.getUTCDate()));
    return data.toISOString().slice(0, 10);
}

function camposVencimentos(r) {
    return (r.vencimentos || []).map((v, i) => `<label class="calcCampo"><span>Vencimento da Parcela ${i + 1}</span>
        <input type="date" data-vencimento="${i}" min="${esc(r.data_base)}" value="${esc(v)}"></label>`).join("");
}

function perguntasCalculo(editor) {
    const { fluxo, etapa, respostas: r, meta, dados, prefixo, sugestao } = editor;
    const ajuda = texto => '<p class="calcAjuda">' + esc(texto) + '</p>';
    const campo = (nome, titulo, { tipo = "text", texto = "", atributos = "", origem = r, moeda = false } = {}) => {
        const valor = moeda ? (origem[nome] ? decimalCalculo.format(origem[nome] / 100) : "") : origem[nome];
        const chave = origem === meta ? "meta" : moeda ? "moeda" : "resposta";
        return `<label class="calcCampo"><span>${esc(titulo)}</span><input type="${tipo}" data-${chave}="${nome}" value="${esc(valor)}"
            ${moeda ? 'inputmode="decimal" placeholder="0,00"' : ""} ${atributos}>${texto ? '<small>' + esc(texto) + '</small>' : ""}</label>`;
    };
    const escolha = (nome, titulo, itens) => `<fieldset class="calcEscolhas"><legend>${esc(titulo)}</legend>` +
        itens.map(([valor, rotulo, nota]) => `<label class="calcOpcao"><input type="radio" class="odMarca" name="${prefixo}${nome}"
            data-resposta="${nome}" value="${esc(valor)}" ${String(r[nome]) === String(valor) ? "checked" : ""}>
            <span><strong>${esc(rotulo)}</strong>${nota ? '<small>' + esc(nota) + '</small>' : ""}</span></label>`).join("") + '</fieldset>';
    const marcar = (nome, titulo, nota = "") => `<label class="calcOpcao"><input type="checkbox" class="odMarca" data-resposta="${nome}"
        ${r[nome] ? "checked" : ""}><span><strong>${esc(titulo)}</strong>${nota ? '<small>' + esc(nota) + '</small>' : ""}</span></label>`;
    const data = (nome, titulo, texto = "") => campo(nome, titulo, { tipo: "date", texto });
    const taxa = (nome, titulo, exemplo) => campo(nome, titulo, { atributos: `inputmode="decimal" placeholder="${exemplo}"` });
    const indice = (titulo, semCorrecao = false) => {
        const indices = (dados.indices || []).filter(item => item.slug !== "taxa_legal");
        const opcoes = grupo => grupo.map(({ slug, rotulo }) => `<option value="${esc(slug)}"${r.indice === slug ? " selected" : ""}>${esc(rotulo)}</option>`).join("");
        return `<label class="calcCampo"><span>${titulo}</span><select data-resposta="indice">
            <option value="" ${r.indice ? "" : "selected"} disabled>Selecione</option>
            ${semCorrecao ? opcoes([{ slug: "nenhum", rotulo: "Sem Correção Monetária" }]) : ""}${opcoes(indices.filter(x => x.comum))}
            <optgroup label="Outros">${opcoes(indices.filter(x => !x.comum))}</optgroup></select></label>`;
    };
    const listaClientes = Array.isArray(dados.clientes) ? dados.clientes : [];
    const cliente = () => {
        const opcoes = listaClientes.map(c => [c.id, c.nome]);
        if (meta.cliente_id && !opcoes.some(([id]) => Number(id) === Number(meta.cliente_id))) {
            opcoes.unshift([meta.cliente_id, "Cliente Vinculado"]);
        }
        return `<label class="calcCampo"><span>Cliente</span><select data-meta="cliente_id">
            ${options([["", "Sem Cliente"], ...opcoes], meta.cliente_id ?? "")}</select></label>`;
    };
    const identificacao = () => '<div class="calcCampos">' + [
        ["parte_autora", fluxo === "sentenca" ? "Exequente" : "Parte Autora"], ["parte_re", fluxo === "sentenca" ? "Executado" : "Parte Ré"], ["numero_processo", "Número do Processo"],
    ].map(([nome, label]) => campo(nome, label, {
        origem: meta, atributos: 'maxlength="255" placeholder="Opcional"' +
            (nome === "numero_processo" && editor.processo ? " readonly" : ""),
    })).join("") +
        cliente() + '</div>';
    if (etapa === "resultado") return (fluxo === "atualizacao" ? '<details class="surface calcCard"><summary>Identificação no PDF (Opcional)</summary>' +
        ajuda("Preencha apenas se quiser identificar as partes e o processo no documento.") + identificacao() + '</details>' : "") +
        '<div class="surface calcCard">' + campo("titulo", "Nome do Cálculo (Opcional)", { origem: meta, atributos: 'maxlength="255"' }) +
        ajuda("Salvo, ele aparece em Cálculos.") + acaoCalculo("Salvar Agora", "salvar") + '</div>';
    if (etapa === "partes") return '<h2>Identificação do Processo</h2>' +
        ajuda(sugestao ? "Os dados sugeridos vieram do processo. Confira e edite se precisar." :
            "Preencha apenas se quiser identificar as partes e o processo no documento.") +
        identificacao() + ajuda("Opcionais. Servem para identificar o demonstrativo no PDF.") + escolha("reu", "O Executado É", [
            ["particular", "Particular", "Pessoa física ou jurídica de direito privado"],
            ["fazenda", "Fazenda Pública", "União, Estados, DF, Municípios, autarquias e fundações públicas"],
        ]) + ajuda("Define o regime legal de correção e juros: Lei 14.905/2024 para particulares, EC 113/2021 para a Fazenda.");
    if (etapa === "condenacao") {
        const botoesVerba = (acao, rotulo, atributo) => `<button type="button" class="odLink" data-calc-acao="${acao}" ${atributo}>${rotulo}</button>`;
        const grupos = [
            ["principal", "Valor a Receber", "Adicionar Valor", "Descreva o que está sendo cobrado", ""],
            ["custas", "Custas Processuais", "Adicionar Custas ou Despesas", "Descreva a despesa do processo", "Despesas pagas pelo credor que o executado deve devolver. Somam ao débito."],
            ["pagamento", "Pagamentos a Descontar", "Adicionar Pagamento Recebido", "Descreva o pagamento do executado", "Valores já pagos pelo executado. São descontados do débito."],
        ];
        const campoVerba = (k, titulo, v, tipo, atributos = "", texto = "") =>
            `<label class="calcCampo"><span>${titulo}</span><input type="${tipo}" data-verba="${k}" value="${esc(v)}" ${atributos}>
                ${texto ? '<small>' + texto + '</small>' : ""}</label>`;
        return '<h2>Valores da Condenação</h2>' +
            ajuda("Informe o valor da condenação e as datas de início da correção e dos juros. Se houver mais de um valor, adicione abaixo.") +
            (sugestao?.valor_cents != null ? ajuda("Valor da causa informado no processo: " + dinheiroCalculo(sugestao.valor_cents) +
                (sugestao.distribuicao ? " (distribuído em " + dataCalculo(sugestao.distribuicao) + ")" : "") +
                ". Serve só de referência: o valor da causa não se confunde com o da condenação.") : "") +
            `<datalist id="${prefixo}verbas">${(dados.sugestoes_verbas || []).map(s => `<option value="${esc(s)}"></option>`).join("")}</datalist>` +
            grupos.map(([tipo, titulo, adicionar, exemplo, nota]) => {
                const itens = r.verbas.map((verba, i) => ({ verba, i })).filter(({ verba }) =>
                    (verba.situacao === "pago" ? "pagamento" : verba.natureza) === tipo);
                return '<div class="calcGrupo">' + (itens.length && tipo !== "principal" ? '<h3>' + titulo + '</h3>' + ajuda(nota) : "") +
                    itens.map(({ verba: v, i }) => `<div class="calcCampos calcVerba" data-item="${i}">` +
                        campoVerba("descricao", "Descrição", v.descricao, "text", `maxlength="150" list="${prefixo}verbas" placeholder="${exemplo}"`) +
                        campoVerba("valor_cents", "Valor (R$)", v.valor_cents ? decimalCalculo.format(v.valor_cents / 100) : "", "text", 'inputmode="decimal" placeholder="0,00"') +
                        campoVerba("data_correcao", "Correção Desde", v.data_correcao, "date") +
                        campoVerba("data_juros", "Juros Desde", v.data_juros, "date", "", "Opcional. Em branco = sem juros.") +
                        (r.verbas.length > 1 ? botoesVerba("remover", "Remover", `data-indice="${i}" aria-label="Remover ${titulo} ${i + 1}"`) : "") +
                        '</div>').join("") + botoesVerba("adicionar", "+ " + adicionar, `data-tipo="${tipo}"`) + '</div>';
            }).join("");
    }
    if (etapa === "correcao") return '<h2>Como Aplicar a Correção e os Juros?</h2>' + escolha("sentenca_fixou", "Regra Aplicada", [
        [false, "Padrão Legal · Recomendado", dados.descricoes?.[r.reu || "particular"]],
        [true, "Os Fixados no Título", "Informe o índice e a taxa definidos na sentença ou no acórdão."],
    ]) + (r.sentenca_fixou === true ? '<div class="calcCampos">' + indice("Índice") + taxa("juros_taxa_mensal", "Juros (% ao Mês)", "1") + '</div>' +
        ajuda(r.reu === "fazenda" ? "Aplicar a EC 113 a partir de 09/12/2021 (SELIC)" :
            "Aplicar a Lei 14.905 a partir de 30/08/2024 (IPCA + Taxa Legal)") +
        escolha("virada_legal", "Mudança de Correção e Juros Durante o Período", [
            [true, "Sim, Aplicar a Mudança", "Usar os índices da sentença até a mudança e a regra indicada acima a partir dessa data."],
            [false, "Não, Manter os da Sentença", "Usar o índice e a taxa informados até o final do cálculo."],
        ]) : "") + data("data_calculo", "Data do Cálculo");
    if (etapa === "honorarios") return '<h2>Honorários e Multa</h2>' + escolha("sucumbencia", "A Sentença Fixou Honorários Sucumbenciais?", [
        ["nao", "Não Fixou"], ["percentual", "Percentual"], ["fixo", "Valor Fixo"],
    ]) + (r.sucumbencia === "percentual" ? taxa("sucumbencia_pct", "Percentual (%)", "10") : "") +
        (r.sucumbencia === "fixo" ? campo("sucumbencia_fixo_cents", "Valor", { moeda: true }) : "") +
        (r.verbas.some(v => v.natureza === "custas" && v.situacao !== "pago") ?
            escolha("custas_base_523", "Base de Cálculo da Multa e dos Honorários do Art. 523, §1º, do CPC", [
                [true, "Condenação + Custas · Recomendado", "Débito acrescido de custas (art. 523, caput, do CPC, STJ, REsp 1.757.033)."],
                [false, "Somente a Condenação", "Custas e despesas somadas ao débito, fora da base da multa e dos honorários."],
            ]) + ajuda("Aparece porque há custas e despesas entre as verbas. Aplica-se apenas se não houver pagamento voluntário no prazo.") : "") +
        marcar("intimado_523", "Executado Intimado, Sem Pagamento Voluntário em 15 Dias",
            "Acresce multa de 10% e honorários advocatícios de 10% (art. 523, §1º, CPC).") +
        (r.intimado_523 ? data("data_intimacao", "Data da Intimação") : "");
    if (etapa === "valor") return '<h2>Qual Valor Você Quer Atualizar?</h2>' +
        campo("valor_cents", "Valor Original (R$)", { moeda: true, texto: "Informe o valor antes da correção e dos juros." }) +
        (sugestao ? ajuda("O valor sugerido veio do processo e é o valor da causa na distribuição. Confira a base e as datas antes de calcular.") : "") +
        '<h3>Período da Atualização</h3><div class="calcCampos">' + data("data_base", "Data do Valor Original") +
        (r.pagamento === "parcelado" ? "" : data("data_calculo", "Atualizar Até", "A data final começa em hoje. Altere se precisar calcular para outra data.")) +
        '</div>' + escolha("pagamento", "Como Será o Pagamento?", [
            ["unico", "Valor Único", "Atualizar até uma única data."],
            ["parcelado", "Em Parcelas", "Dividir o valor e atualizar cada parcela até o vencimento."],
        ]) + (r.pagamento === "parcelado" ? campo("quantidade_parcelas", "Quantidade de Parcelas",
            { tipo: "number", atributos: 'min="2" max="100" step="1" inputmode="numeric" placeholder="Ex.: 5"' }) +
            marcar("personalizar_vencimentos", "Escolher o Vencimento de Cada Parcela") +
            (r.personalizar_vencimentos ? ajuda("Altere as datas abaixo, em ordem de vencimento. Cada parcela terá correção e juros calculados até a sua data.") +
                '<div class="calcCampos" data-calc-vencimentos>' + camposVencimentos(r) + '</div>' :
                data("primeiro_vencimento", "Primeiro Vencimento") +
                ajuda("Vencimentos no mesmo dia dos meses seguintes. Se o mês não tiver esse dia, usamos seu último dia. O valor original é dividido. Correção e juros simples são calculados até cada vencimento, por isso as parcelas podem ter valores diferentes.")) : "");
    return '<h2>Como Atualizar Esse Valor?</h2>' + indice("Índice de Correção", true) +
        ajuda("Sem índice convencionado, aplica-se o IPCA (art. 389, parágrafo único, CC, na redação da Lei 14.905/2024).") +
        escolha("juros", "Juros", [
            ["nao", "Sem Juros", "Aplicar somente a correção monetária."],
            ["mensal", "Com Juros ao Mês", "Adicionar uma taxa mensal a partir da data informada."],
        ]) + (r.juros === "mensal" ? '<div class="calcCampos">' + taxa("juros_taxa_mensal", "Taxa (% ao Mês)", "1") +
            data("data_juros", "Juros a Partir de") + '</div>' +
            campo("juros_outra", "O Que Marca o Início dos Juros? (Opcional)", {
                atributos: 'maxlength="100" placeholder="Ex.: Vencimento da obrigação"',
                texto: "Essa descrição aparecerá no resultado, no PDF e no Excel.",
            }) : "");
}

function faltaCalculo(e, etapa) {
    const r = e.respostas;
    const erro = (campo, texto) => ({ campo, texto, etapa });
    switch (etapa) {
        case "partes":
            return !r.reu && erro("reu", "Escolha o Tipo de Executado.");
        case "condenacao": {
            for (const [i, v] of r.verbas.entries()) {
                if (!v.descricao?.trim()) return erro(`verba.${i}.descricao`, "Informe a Descrição da Verba.");
                if (!(v.valor_cents > 0)) return erro(`verba.${i}.valor_cents`, "Informe um Valor Positivo.");
                if (!v.data_correcao || v.data_correcao > r.data_calculo) return erro(`verba.${i}.data_correcao`,
                    "A data de correção de cada verba precisa ser até a data do cálculo" +
                    (r.data_calculo ? " (" + dataCalculo(r.data_calculo) + ")." : "."));
            }
            return !r.verbas.some(v => v.natureza === "principal" && v.situacao === "devido") &&
                erro("verba.0.descricao", "Inclua ao menos um valor a receber, além das custas e dos pagamentos.");
        }
        case "correcao":
            if (typeof r.sentenca_fixou !== "boolean") return erro("sentenca_fixou", "Escolha a Regra de Correção.");
            if (r.sentenca_fixou && !r.indice) return erro("indice", "Escolha o Índice.");
            if (r.sentenca_fixou && !(r.juros_taxa_mensal >= 0 && r.juros_taxa_mensal != null)) return erro("juros_taxa_mensal", "Informe a Taxa de Juros.");
            return !r.data_calculo && erro("data_calculo", "Informe a Data do Cálculo.");
        case "honorarios":
            if (!r.sucumbencia) return erro("sucumbencia", "Informe Como a Sentença Fixou os Honorários.");
            if (r.sucumbencia === "percentual" && !(r.sucumbencia_pct > 0)) return erro("sucumbencia_pct", "Informe um Percentual Positivo.");
            if (r.sucumbencia === "fixo" && !(r.sucumbencia_fixo_cents > 0)) return erro("sucumbencia_fixo_cents", "Informe um Valor Positivo.");
            return r.intimado_523 && !r.data_intimacao && erro("data_intimacao", "Informe a Data da Intimação.");
        case "valor": {
            if (!(r.valor_cents > 0)) return erro("valor_cents", "Informe o Valor Original.");
            if (!r.data_base) return erro("data_base", "Informe a Data do Valor Original.");
            if (r.pagamento !== "parcelado") return (!r.data_calculo || r.data_calculo <= r.data_base) &&
                erro("data_calculo", "A data final precisa ser posterior à data-base.");
            const n = Number(r.quantidade_parcelas);
            if (!Number.isInteger(n) || n < 2 || n > 100 || n > r.valor_cents) return erro("quantidade_parcelas",
                "Informe de 2 a 100 parcelas, com pelo menos um centavo por parcela.");
            if (!r.personalizar_vencimentos) return (!r.primeiro_vencimento || r.primeiro_vencimento < r.data_base) &&
                erro("primeiro_vencimento", "O primeiro vencimento precisa ser na data do valor ou depois dela.");
            const i = Array.from({ length: n }).findIndex((_, j) => !r.vencimentos?.[j] ||
                r.vencimentos[j] < r.data_base || (j > 0 && r.vencimentos[j] <= r.vencimentos[j - 1]));
            return i >= 0 && erro("vencimento." + i, "Informe uma data por parcela, a partir da data-base e em ordem crescente.");
        }
        case "indices":
            if (!r.indice) return erro("indice", "Escolha o Índice.");
            if (!r.juros) return erro("juros", "Informe se Há Juros.");
            if (r.juros === "mensal" && !(r.juros_taxa_mensal > 0)) return erro("juros_taxa_mensal", "Informe uma Taxa Positiva.");
            return r.juros === "mensal" && !r.data_juros && erro("data_juros", "Informe a Data de Início dos Juros.");
        default:
            return null;
    }
}
function linhasTotalCalculo(m, respostas) {
    const linhas = (m.linhas || []).filter(l => l.tipo === "debito");
    const soma = chave => linhas.reduce((total, l) => total + (Number(l[chave]) || 0), 0);
    return [
        ["Principal", soma("valor_original_cents"), "--acao"],
        ["Correção e Juros", soma("correcao_cents") + soma("juros_cents"), "--icone-bloco"],
        ["Custas Atualizadas", m.total_custas_cents, "--blue"],
        ["Pagamentos Abatidos", -(m.total_creditos_cents || 0)],
        [respostas.sucumbencia === "percentual" ? "Honorários, " + Number(respostas.sucumbencia_pct).toLocaleString("pt-BR") + "%" :
            "Honorários Sucumbenciais", m.sucumbenciais_cents, "--teal"],
        ["Multa e Honorários do Art. 523", Number(m.multa_cents || 0) + Number(m.cumprimento_cents || 0), "--teal"],
    ].filter(([, valor]) => Number(valor));
}
function quadroTotalCalculo(e, compacto = false) {
    const m = e.memoria;
    const total = m?.erro ? null : (m?.total_devido_cents ?? m?.total_geral_cents);
    if (total == null) {
        const falta = !e.previaErro && e.falta()?.texto;
        return (falta ? '<small>Para Ver o Total</small>' : "") + '<p class="calcAjuda">' + esc(e.previaErro || falta ||
            (e.fluxo === "memoria" ? "Total Indisponível" : "Calculando Total…")) + '</p>';
    }
    const linhas = linhasTotalCalculo(m, e.respostas);
    const data = dataCalculo(m.data_calculo || e.respostas.data_calculo || e.dados.entrada?.data_correcao);
    return '<small>Total' + (data ? " em " + data : "") + '</small><strong class="calcTotal">' + dinheiroCalculo(total) + '</strong>' +
        (compacto ? "" : '<div class="calcBarra" aria-hidden="true">' +
            linhas.filter(([, valor, cor]) => valor > 0 && cor).map(([, valor, cor]) =>
                `<span style="flex:${Number(valor)};background:var(${cor})"></span>`).join("") + '</div><dl class="calcComposicao">' +
            linhas.map(([nome, valor]) => '<div><dt>' + nome + '</dt><dd>' + dinheiroCalculo(valor) + '</dd></div>').join("") + '</dl>');
}
function acaoCalculo(rotulo, acao, classe = "", icone = "", extra = "") {
    return `<button type="button" class="odBotao ${classe}" data-calc-acao="${acao}" ${extra}>${icone ? i(icone) : ""}${rotulo}</button>`;
}
function memoriaCalculo(e) {
    const m = e.memoria;
    if (!m) return "";
    const rotulo = slug => e.dados.indices?.find(i => i.slug === slug)?.rotulo || slug;
    const dinheiro = n => dinheiroCalculo(n || 0);
    const r = e.respostas;
    const parcelas = (m.linhas || []).filter(l => l.vencimento);
    let premissas = [];
    if (e.fluxo === "sentenca") {
        const particular = r.reu !== "fazenda";
        const regra = r.sentenca_fixou ?
            [rotulo(r.indice), r.juros_taxa_mensal + "% ao mês", r.virada_legal ? (particular ? "Lei 14.905 a partir de 30/08/2024" : "EC 113 a partir de 09/12/2021") : "Até o fim"].join(" · ") :
            e.dados.descricoes?.[r.reu] || "Padrão Legal";
        premissas = [
            ["Executado", r.reu === "fazenda" ? "Fazenda Pública" : "Particular", "partes", "processos"],
            ...(r.verbas || []).map(v => [v.descricao,
                [dinheiro(v.valor_cents), v.natureza === "custas" ? "Custas" : "", v.situacao === "pago" ? "Pagamento Abatido" : "",
                    "Correção desde " + dataCalculo(v.data_correcao),
                    v.data_juros ? "Juros desde " + dataCalculo(v.data_juros) : "Sem Juros"].filter(Boolean).join(" · "), "condenacao", "calendar"]),
            [r.sentenca_fixou ? "Correção e Juros do Título" : "Padrão Legal", regra, "correcao", "processos"],
            ["Honorários Sucumbenciais", r.sucumbencia === "fixo" ? dinheiro(r.sucumbencia_fixo_cents) :
                r.sucumbencia === "percentual" ? r.sucumbencia_pct + "% sobre o débito atualizado" : "Não Fixados", "honorarios", "calc"],
            ["Multa e Honorários do Art. 523", r.intimado_523 ?
                "Intimação em " + dataCalculo(r.data_intimacao) + ", multa de 10% e honorários de 10%" : "Não Incide", "honorarios", "bell"],
        ];
        if (r.verbas?.some(v => v.natureza === "custas" && v.situacao !== "pago")) premissas.push(
            ["Custas na Base do Art. 523", r.custas_base_523 === false ? "Somente a Condenação" : "Condenação + Custas", "honorarios", "calc"]);
    } else if (e.fluxo === "atualizacao") {
        premissas = [
            ["Valor Original", dinheiro(r.valor_cents) + " em " + dataCalculo(r.data_base), "valor", "calc"],
            ["Pagamento", r.pagamento === "parcelado" ?
                r.quantidade_parcelas + (r.personalizar_vencimentos ? " parcelas com vencimentos personalizados" :
                    " parcelas mensais a partir de " + dataCalculo(r.primeiro_vencimento)) : "Valor Único", "valor", "calendar"],
            ["Correção e Juros", (rotulo(r.indice) || "") + (r.juros === "mensal" ?
                " · " + r.juros_taxa_mensal + "% ao mês desde " + dataCalculo(r.data_juros) + (r.juros_outra ? " · " + r.juros_outra : "") : " · Sem Juros"), "indices", "calendar"],
        ];
    } else if (m.regime_label) {
        premissas.push(["Regime", m.regime_label, null, "processos"]);
    }
    const linha = (titulo, texto, etapa, icone) => '<div class="calcPremissa">' + ico(icone) +
        '<div><strong>' + esc(titulo) + '</strong><small>' + esc(texto) + '</small></div>' +
        (etapa ? acaoCalculo("Alterar", "etapa", "", "", `data-etapa="${etapa}"`) : "") + '</div>';
    const avisos = [...(m.avisos || []), m.erro, m.defasado && m.corrigido_ate ?
        "Índices oficiais publicados até " + m.corrigido_ate + ". Os meses posteriores entram assim que divulgados." : ""].filter(Boolean);
    return (premissas.length ? '<section class="surface calcPremissas"><h2>Como Foi Calculado</h2>' + premissas.map(p => linha(...p)).join("") + '</section>' : "") +
        avisos.map(aviso => '<p class="surface calcCard calcAjuda">' + esc(aviso) + '</p>').join("") +
        (parcelas.length ? '<section class="surface calcCard"><h2>Parcelas e Vencimentos</h2><p class="calcAjuda">Juros simples, proporcionais aos dias decorridos (mês de 30 dias), sobre cada parte do valor original.</p>' +
            parcelas.map((l, i) => '<div class="calcParcela"><div><strong>Parcela ' + (i + 1) + '</strong><small>Vencimento ' +
                dataCalculo(l.vencimento) + '</small><small>Base ' + dinheiro(l.valor_original_cents) + ' · Correção ' +
                dinheiro(l.correcao_cents) + ' · Juros ' + dinheiro(l.juros_cents) + '</small></div><strong>' + dinheiro(l.subtotal_cents) + '</strong></div>').join("") + '</section>' : "") +
        '<details class="surface calcCard"><summary>Memória de Cálculo</summary><p class="calcAjuda">Mês a mês, com índices e fontes</p>' +
        (m.linhas || []).map(l => '<section class="calcMemoriaLinha"><h3>' + esc(l.descricao) + '</h3><p>' + dinheiro(l.valor_original_cents) +
            ' em ' + dataCalculo(l.data) + ', corrigido para ' + dinheiro(l.valor_corrigido_cents) +
            (l.juros_cents ? ', com juros de mora de ' + dinheiro(l.juros_cents) + ' desde ' + dataCalculo(l.juros_desde) : "") + '.</p>' +
            (l.trechos || []).map(t => '<p><strong>' + esc(rotulo(t.indice)) + '</strong> · ' +
                esc(t.mes_de) + ' a ' + esc(t.mes_ate) + ' · Fator Acumulado ' +
                Number(t.fator || 0).toLocaleString("pt-BR", { minimumFractionDigits: 6, maximumFractionDigits: 6 }) + '</p>').join("") + '</section>').join("") +
        '<p class="calcAjuda">' + (e.fluxo === "sentenca" ?
            "O PDF traz o demonstrativo discriminado, com os números-índice mês a mês e as fontes oficiais, apto a instruir o requerimento de cumprimento (art. 524 CPC)." :
            "O PDF traz o valor original, a correção, os juros e os índices utilizados, com as fontes oficiais.") + '</p></details>';
}

let editorCalculoAtual = null;
const gavetaCalculo = EstudioGaveta.criar();
gavetaCalculo.el.classList.add("gavetaCalculo");
let origemNovoCalculo = null, aguardandoGaveta = 0;
function montarCalculosDaTela() {
    const editor = main.querySelector("[data-calc-editor]");
    if (editor) {
        montarEditorCalculo(editor, sectionData);
        updateBar();
    }
    if (main.querySelector("[data-calculos-processo]")) atualizarCalculosProcesso(view.id);
}
async function sairDeCalculos() {
    const atual = editorCalculoAtual;
    if (!atual) {
        if (gavetaCalculo.el.open) gavetaCalculo.dispensar();
        return true;
    }
    return atual.sair(false);
}
async function abrirCalculo(valor, ci = null) {
    const fluxo = typeof valor === "string" ? valor : null;
    const id = fluxo ? null : Number(valor);
    if (!ci) return visit("calculos", id, { fluxo });
    const origem = origemNovoCalculo || document.activeElement;
    origemNovoCalculo = null;
    closePop();
    if (!await sairDeCalculos()) return;
    const vez = ++aguardandoGaveta;
    const abrir = async () => {
        const espera = gavetaCalculo.esperar({ nome: "Cálculo", selo: "calculo", origem });
        try {
            const dados = await send(caminhoCalculos({ id, fluxo, processo: ci }), null, "GET");
            if (!gavetaCalculo.vigente(espera) || vez !== aguardandoGaveta) return;
            const host = document.createElement("div"), pe = document.createElement("div");
            gavetaCalculo.abrir({ titulo: textoCalculo(dados.salvo?.titulo || nomesCalculo[dados.fluxo]), selo: "calculo", corpo: host, pe, origem });
            montarEditorCalculo(host, dados, { ci, origem, pe });
        } catch (erro) {
            gavetaCalculo.falhar(espera, errorText(erro), abrir);
        }
    };
    return abrir();
}

for (const evento of ["click", "cancel"]) {
    gavetaCalculo.el.addEventListener(evento, ev => {
        const e = editorCalculoAtual;
        if (!e?.gaveta) return;
        const dialog = gavetaCalculo.el;
        if (evento !== "cancel" && ev.target !== dialog && !ev.target.closest('[data-a="close"]')) return;
        ev.preventDefault();
        ev.stopImmediatePropagation();
        e.sair(true);
    }, true);
}

function montarEditorCalculo(host, dados, gaveta = null) {
    const fluxo = dados.fluxo;
    const salvo = dados.salvo;
    const rascunho = salvo?.rascunho;
    const gravado = rascunho?.dados?.respostas_assistente || salvo?.respostas_assistente;
    const etapas = Object.keys(etapasCalculo[fluxo] || {});
    const ordem = [...etapas, "resultado"];
    const prefixo = "calc-" + crypto.randomUUID() + "-";
    const chave = !gaveta && /^[a-f0-9-]{36}$/i.test(view.chave || "") ? view.chave : crypto.randomUUID();
    const meta = Object.fromEntries(["titulo", "cliente_id", "parte_autora", "parte_re", "numero_processo"]
        .map(k => [k, rascunho?.dados?.[k] ?? salvo?.[k] ?? null]));
    const respostas = {
        data_calculo: dados.hoje,
        ...(fluxo === "sentenca" ? { virada_legal: true, intimado_523: false, sucumbencia: null, custas_base_523: true } :
            { indice: "ipca", juros: null, pagamento: "unico" }),
        ...structuredClone(gravado?.respostas || {}),
    };
    if (fluxo === "sentenca") {
        migrarCalculoAntigo(respostas);
        respostas.verbas ??= [verbaCalculo()];
    }
    let etapa = rascunho?.etapa || (salvo ? "resultado" : etapas[0]);
    if (!gaveta && ordem.includes(view.etapa)) etapa = view.etapa;
    if (!ordem.includes(etapa)) etapa = ordem[0];
    let id = salvo?.id || null, revisao = Number(salvo?.revisao || 0);
    const e = {
        fluxo, etapa, respostas, meta, dados, gaveta, prefixo, sugestao: dados.sugestoes,
        processo: dados.processo, memoria: dados.memoria, previaErro: "",
        falta() {
            for (const k of etapas) {
                const falta = faltaCalculo(e, k);
                if (falta) return falta;
            }
            return null;
        },
        pendente: () => alterado || !!salvando,
        sair,
    };
    let timerSalvar, timerPrevia, consulta, previa, salvando, conflito = false, alterado = false, fechando = false;
    let status = salvo ? "Salvo Agora" : "", erro = "", camposErro = {}, picker = null, escolhendoPdf = false, promptReabrir = false;
    let chaveCache = cacheKey();
    const pe = gaveta?.pe || document.createElement("footer");
    pe.className = "calcRodape";
    host.classList.add("calcEditor");
    if (gaveta) host.classList.add("naGaveta");
    editorCalculoAtual = e;
    if (!salvo && dados.sugestoes) vincular(dados.sugestoes, true);
    if (fluxo !== "memoria") {
        let recuperado;
        try { recuperado = JSON.parse(sessionStorage.getItem(chaveCache)); } catch {}
        if (recuperado?.rascunho) {
            const local = recuperado.rascunho;
            Object.assign(meta, Object.fromEntries(Object.keys(meta).map(k => [k, local.dados[k]])));
            Object.assign(respostas, local.dados.respostas_assistente.respostas);
            e.processo = recuperado.processo;
            e.etapa = ordem.includes(local.etapa) ? local.etapa : e.etapa;
            alterado = true;
            if (recuperado.revisao !== revisao) {
                conflito = true;
                mensagem("Este cálculo mudou em outra aba.");
            }
        }
    }
    let ultimaGravacao = salvo && !alterado ? snapshot() : null;
    let conclusao = salvo && !rascunho && !alterado ? corpoSerializado() : null;
    if (fluxo !== "memoria" && !gaveta) atualizarEndereco();
    atualizarVencimentos();
    render(true);
    if (fluxo !== "memoria" && (!e.memoria || alterado)) programarPrevia();
    if (alterado && !conflito) timerSalvar = setTimeout(salvar, 600);

    function cacheKey() {
        return "estudio-calculo:" + (id || chave);
    }
    function corpo() {
        return { ...meta, respostas_assistente: { versao: 1, fluxo, etapa: "resultado", respostas } };
    }
    function corpoSerializado() { return JSON.stringify(corpo()); }
    function snapshot() { return JSON.stringify({ editor: fluxo, etapa: e.etapa, dados: corpo() }); }
    function guardarLocal() {
        try {
            if (cacheKey() !== chaveCache) {
                sessionStorage.removeItem(chaveCache);
                chaveCache = cacheKey();
            }
            sessionStorage.setItem(chaveCache, JSON.stringify({ revisao, processo: e.processo, rascunho: JSON.parse(snapshot()) }));
        } catch {}
    }
    function esquecerLocal() {
        try { sessionStorage.removeItem(chaveCache); } catch {}
    }
    function atualizarEndereco() {
        if (gaveta || view.key !== "calculos" || !host.isConnected || editorCalculoAtual !== e) return;
        Object.assign(view, { id, fluxo, etapa: e.etapa, processo: e.processo?.id || null, chave: id ? null : chave });
        if (!navegandoCalculos) history.replaceState(history.state, "", routeHash(view));
    }
    function mensagem(texto = "", novosCampos = {}) {
        erro = texto;
        camposErro = novosCampos;
        const aviso = host.querySelector("[data-calc-erro]");
        if (aviso) {
            aviso.textContent = erro;
            aviso.hidden = !erro;
        }
        marcarErros();
    }
    function marcarErros() {
        const aviso = host.querySelector("[data-calc-erro]");
        if (!aviso) return;
        host.querySelectorAll('[aria-invalid="true"]').forEach(c => {
            c.removeAttribute("aria-invalid");
            c.removeAttribute("aria-describedby");
        });
        const local = faltaCalculo(e, e.etapa);
        const chaveCampo = Object.keys(camposErro)[0]?.replace(/^respostas_assistente\.respostas\./, "").replace(/^verbas\./, "verba.");
        const campo = chaveCampo || (erro ? local?.campo : null);
        if (!campo || !erro) return;
        const [grupo, n, nome] = campo.split(".");
        const seletor = grupo === "verba" ? `[data-item="${CSS.escape(n || "")}"] [data-verba="${CSS.escape(nome || "")}"]` :
            grupo === "vencimento" ? `[data-vencimento="${CSS.escape(n || "")}"]` :
                ["resposta", "moeda", "meta"].map(chave => `[data-${chave}="${CSS.escape(campo)}"]`).join(",");
        host.querySelectorAll(seletor).forEach(c => {
            c.setAttribute("aria-invalid", "true");
            c.setAttribute("aria-describedby", aviso.id);
        });
    }
    function pintarStatus() {
        const selo = host.querySelector("[data-calc-status]");
        selo.textContent = status;
        selo.hidden = !status;
        selo.dataset.estado = status === "Não Salvo" ? "falha" : status === "Salvo Agora" ? "feito" : "pendente";
        host.querySelector('[data-calc-acao="reabrir"]').hidden = !conflito;
    }
    function programarPrevia() {
        clearTimeout(timerPrevia);
        consulta?.abort();
        previa = null;
        e.memoria = null;
        e.previaErro = "";
        pintarPrevia();
        if (!e.falta()) timerPrevia = setTimeout(pedirPrevia, 350);
    }
    function pedirPrevia() {
        clearTimeout(timerPrevia);
        if (e.falta()) return Promise.resolve(null);
        const dadosPrevia = corpoSerializado();
        if (previa?.dados === dadosPrevia) return previa.promessa;
        consulta?.abort();
        const atual = consulta = new AbortController();
        const promessa = pedidoCalculo(calculosBase + "/previa", JSON.parse(dadosPrevia), "POST", atual.signal).then(json => {
            if (atual.signal.aborted || editorCalculoAtual !== e || corpoSerializado() !== dadosPrevia) return null;
            if (!json.memoria || json.memoria.erro || json.memoria.total_devido_cents == null) {
                e.previaErro = json.memoria?.erro || "Total Indisponível";
                pintarPrevia();
                return null;
            }
            e.memoria = json.memoria;
            pintarPrevia();
            if (e.etapa === "resultado" && alterado && !salvando && !fechando) salvar();
            return e.memoria;
        }).catch(falha => {
            if (atual.signal.aborted) return null;
            previa = null;
            e.previaErro = errorText(falha);
            if (e.etapa === "resultado") mensagem(e.previaErro, falha.campos);
            pintarPrevia();
            return null;
        });
        previa = { dados: dadosPrevia, promessa };
        return promessa;
    }
    function mudou(recalcular = true) {
        alterado = true;
        erro = "";
        camposErro = {};
        mensagem();
        status = conflito ? "Não Salvo" : "Salvando";
        if (conflito) mensagem("Este cálculo mudou em outra aba.");
        guardarLocal();
        atualizarEndereco();
        pintarStatus();
        if (recalcular) programarPrevia();
        clearTimeout(timerSalvar);
        if (!conflito) timerSalvar = setTimeout(salvar, 600);
    }
    function reconhecer(json) {
        id = json.id;
        revisao = Number(json.revisao);
        recentPages.clear();
        guardarLocal();
        atualizarEndereco();
    }
    async function salvar() {
        clearTimeout(timerSalvar);
        if (fluxo === "memoria" || !alterado) return true;
        if (conflito) return false;
        if (salvando) return salvando;
        salvando = (async () => {
            status = "Salvando";
            pintarStatus();
            try {
                let atual;
                do {
                    atual = snapshot();
                    const rascunhoAtual = JSON.parse(atual);
                    const corpoAtual = JSON.stringify(rascunhoAtual.dados);
                    const concluir = e.etapa === "resultado" && !e.falta() && conclusao !== corpoAtual;
                    if (atual !== ultimaGravacao && corpoAtual !== conclusao) {
                        reconhecer(await pedidoCalculo("/app/calculos/rascunho",
                            { tipo: "atualizacao", id, chave, revisao, rascunho: rascunhoAtual }));
                        ultimaGravacao = atual;
                    }
                    if (concluir && atual === snapshot() && (e.memoria || await pedirPrevia()) && atual === snapshot()) {
                        const titulo = meta.titulo?.trim() || (nomesCalculo[fluxo] + " - " + dataCalculo(dados.hoje));
                        reconhecer(await pedidoCalculo(calculosBase + "/" + id,
                            { ...rascunhoAtual.dados, titulo: titulo.slice(0, 255), automatico: 1, revisao }, "PUT"));
                        conclusao = corpoAtual;
                    }
                } while (atual !== snapshot());
                if (e.etapa === "resultado" && conclusao !== corpoSerializado() && !e.falta()) {
                    status = "Não Salvo";
                    mensagem(e.previaErro || "Rascunho Salvo. Tente de Novo Para Concluir.");
                    return false;
                }
                status = "Salvo Agora";
                alterado = false;
                esquecerLocal();
                return true;
            } catch (falha) {
                conflito = falha.status === 409;
                status = "Não Salvo";
                guardarLocal();
                mensagem(errorText(falha), falha.campos);
                return false;
            } finally {
                pintarStatus();
            }
        })();
        try { return await salvando; } finally { salvando = null; }
    }
    function vincular(p, inicial = false) {
        e.sugestao = p;
        e.processo = p ? { id: p.id, numero: p.numero } : null;
        respostas.processo_id = p?.id || null;
        meta.numero_processo = p?.numero || "";
        if (!p) return;
        meta.parte_autora = p.autora || "";
        meta.parte_re = p.re || "";
        meta.cliente_id = p.cliente_id ?? null;
        if (fluxo === "atualizacao" && inicial) {
            respostas.valor_cents = p.valor_cents > 0 ? p.valor_cents : null;
            respostas.data_base = p.distribuicao || "";
            respostas.juros = "nao";
        }
    }
    function cabecalhoEtapas() {
        const atual = ordem.indexOf(e.etapa);
        const passos = etapas.map((k, i) => acaoCalculo(etapasCalculo[fluxo][k], "etapa", "calcPasso", "",
            `data-etapa="${k}" ${k === e.etapa ? 'aria-current="step"' : ""} ${i > atual ? "disabled" : ""}`));
        return passos.length ? '<nav class="calcPassos" aria-label="Etapas do Cálculo">' + passos.join("") + '</nav>' : "";
    }
    function cartaoProcesso() {
        if (fluxo === "memoria" || e.etapa === "resultado") return "";
        const partes = [meta.parte_autora, meta.parte_re].filter(Boolean).join(" × ");
        return '<section class="surface calcCard calcVinculo"><div><h2>' + (e.processo ? "Processo Ligado" : "Sem Processo") +
            '</h2>' + (e.processo ? '<div class="calcProcesso">' + ico("processos") + '<span><strong>' + esc(partes || e.processo.numero) +
                '</strong><small>' + esc(e.processo.numero) + '</small></span></div>' : "") + '</div>' +
            (!gaveta ? '<div class="calcAcoes">' + acaoCalculo(e.processo ? "Trocar" : "Ligar Processo", "processos") +
                (e.processo ? acaoCalculo("Tirar Ligação", "desvincular") : "") + '</div>' : "") + '</section>';
    }
    function render(focar = false) {
        const resultado = e.etapa === "resultado";
        const titulo = resultado ? (meta.titulo || salvo?.titulo || nomesCalculo[fluxo]) : etapasCalculo[fluxo][e.etapa];
        host.innerHTML = '<div class="calcCabecalho"><div><h1 tabindex="-1">' + esc(textoCalculo(titulo)) + '</h1>' +
            (resultado && meta.numero_processo ? '<small>' + esc(meta.numero_processo) + '</small>' : "") +
            '</div><div class="calcAcoes"><span class="calcSelo" data-calc-status role="status" hidden></span>' +
            acaoCalculo("Reabrir", "reabrir", "", "", "hidden") +
            (gaveta ? acaoCalculo("Abrir em Tela Cheia", "ampliar", "", "open") : "") + '</div></div>' +
            '<p class="inset errorBox" role="alert" id="' + prefixo + 'erro" data-calc-erro hidden></p><div data-calc-extra></div>' +
            (resultado ? "" : cabecalhoEtapas()) +
            '<div class="calcGrade' + (resultado ? " calcResultado" : "") + '"><div class="calcConteudo">' +
            (resultado ? '<div data-calc-memoria></div>' + (fluxo === "memoria" ? "" : perguntasCalculo(e)) :
                cartaoProcesso() + '<section class="surface calcCard">' + perguntasCalculo(e) + '</section>') +
            '</div><aside class="surface calcCard calcResumo" aria-live="polite" data-calc-total></aside></div>';
        if (!gaveta) (resultado ? host.querySelector(".calcGrade") : host).append(pe);
        if (resultado) {
            pe.innerHTML = '<div class="calcAcoes calcExportacoes">' +
                (fluxo === "memoria" ? "" : acaoCalculo("Editar Preenchimento", "editar", "", "edit", 'data-calc-editar hidden')) +
                acaoCalculo("Baixar PDF", "pdf", "principal", "download") +
                acaoCalculo("Planilha Excel", "excel", "", "download") +
                (e.processo && !gaveta ? acaoCalculo("Abrir Processo", "abrir-processo", "", "timeline") : "") + '</div>';
        } else {
            const i = etapas.indexOf(e.etapa);
            pe.innerHTML = '<div class="calcFaixa" data-calc-faixa aria-live="polite"></div><div class="calcAcoes">' +
                acaoCalculo("Voltar", "voltar") + acaoCalculo(i === etapas.length - 1 ? "Ver Resultado" : "Continuar", "continuar", "principal") + '</div>';
        }
        if (gaveta && focar) gavetaCalculo.el.querySelector(".corpo").scrollTop = 0;
        pintarStatus();
        mensagem(erro, camposErro);
        pintarPrevia();
        if (focar) host.querySelector("h1").focus({ preventScroll: false });
    }
    function pintarPrevia() {
        const total = host.querySelector("[data-calc-total]");
        if (!total) return;
        total.innerHTML = quadroTotalCalculo(e);
        const faixa = pe.querySelector("[data-calc-faixa]");
        if (faixa) faixa.innerHTML = quadroTotalCalculo(e, true);
        const memoria = host.querySelector("[data-calc-memoria]");
        if (memoria) memoria.innerHTML = memoriaCalculo(e) +
            (e.previaErro && fluxo !== "memoria" ? acaoCalculo("Tentar de Novo", "previa") : "");
        const editar = pe.querySelector("[data-calc-editar]");
        if (editar) editar.hidden = !!e.memoria;
        pe.querySelectorAll('[data-calc-acao="pdf"],[data-calc-acao="excel"]').forEach(b => {
            b.disabled = !e.memoria || !!e.memoria.erro || !e.memoria.linhas?.length;
        });
    }
    function avancar(etapa) {
        if (!ordem.includes(etapa)) return;
        e.etapa = etapa;
        erro = "";
        camposErro = {};
        atualizarEndereco();
        render(true);
        if (id || alterado || etapa === "resultado") mudou(false);
        if (etapa === "resultado" && !e.falta()) {
            pedirPrevia();
            salvar();
        }
    }
    function atualizarVencimentos() {
        const n = Number(respostas.quantidade_parcelas);
        if (!respostas.personalizar_vencimentos || !Number.isInteger(n) || n < 2 || n > 100) {
            if (respostas.personalizar_vencimentos) respostas.vencimentos = [];
            return;
        }
        const datas = respostas.vencimentos || [];
        const primeiro = respostas.primeiro_vencimento || datas[0] || respostas.data_base || dados.hoje;
        respostas.vencimentos = Array.from({ length: n }, (_, i) => datas[i] ?? dataParcela(primeiro, i));
    }
    function editar(ev) {
        const c = ev.target;
        const { resposta, meta: chaveMeta, verba, moeda, vencimento } = c.dataset;
        const escolha = ["radio", "checkbox"].includes(c.type) || c.tagName === "SELECT";
        if ((ev.type === "input" && escolha) || (ev.type === "change" && !escolha &&
            !(moeda || verba === "valor_cents"))) return;
        if (ev.type === "change" && (moeda || verba === "valor_cents")) {
            const cents = numeroCalculo(c.value);
            c.value = cents ? decimalCalculo.format(cents / 100) : "";
            return;
        }
        if (chaveMeta) meta[chaveMeta] = chaveMeta === "cliente_id" ? Number(c.value) || null : c.value;
        else if (verba) respostas.verbas[Number(c.closest("[data-item]").dataset.item)][verba] =
            verba === "valor_cents" ? numeroCalculo(c.value) : (c.value || null);
        else if (moeda) respostas[moeda] = numeroCalculo(c.value);
        else if (vencimento != null) respostas.vencimentos[Number(vencimento)] = c.value;
        else if (resposta) {
            if (c.type === "radio" && !c.checked) return;
            if (c.type === "checkbox") respostas[resposta] = c.checked;
            else if (["sentenca_fixou", "virada_legal", "custas_base_523"].includes(resposta)) respostas[resposta] = c.value === "true";
            else if (["juros_taxa_mensal", "sucumbencia_pct"].includes(resposta)) {
                const texto = c.value.trim().replace(",", ".");
                respostas[resposta] = texto && Number.isFinite(Number(texto)) ? Number(texto) : null;
            } else respostas[resposta] = c.value || null;
            if (resposta === "juros" && c.value === "mensal" && !respostas.data_juros) respostas.data_juros = respostas.data_base || null;
            atualizarVencimentos();
            if (escolha) {
                const seletor = `[data-resposta="${resposta}"]` + (c.type === "radio" ? `[value="${c.value}"]` : "");
                render();
                host.querySelector(seletor)?.focus({ preventScroll: true });
            } else if (resposta === "quantidade_parcelas" || resposta === "data_base") {
                const lista = host.querySelector("[data-calc-vencimentos]");
                if (lista) lista.innerHTML = camposVencimentos(respostas);
            }
        } else return;
        mudou();
    }
    host.addEventListener("input", editar);
    host.addEventListener("change", editar);
    host.addEventListener("keydown", ev => {
        if (ev.key !== "Enter" || !ev.target.matches('input:not([data-busca-processo]):not([type=radio]):not([type=checkbox])') ||
            e.etapa === "resultado") return;
        ev.preventDefault();
        pe.querySelector('[data-calc-acao="continuar"]')?.click();
    });

    function desenharBusca() {
        const extra = host.querySelector("[data-calc-extra]");
        extra.innerHTML = '<section class="surface calcCard"><h2>Ligar Processo</h2><label class="calcCampo"><span>Nome, Parte ou Processo</span>' +
            '<input type="search" data-busca-processo autocomplete="off"></label><div data-calc-encontrados></div>' +
            acaoCalculo("Cancelar", "cancelar-extra") + '</section>';
        const campo = extra.querySelector("input"), resultado = extra.querySelector("[data-calc-encontrados]");
        let atraso, numero = 0;
        const buscar = async () => {
            const token = ++numero;
            try {
                const achados = await esProcessos.aguardar(resultado,
                    read("/carteira", cleanFilters({ tipoBusca: /^\d/.test(campo.value) ? "CNJ" : "Parte", q: campo.value, pagina: 1 })),
                    { nome: "Processos", atual: () => campo.isConnected && token === numero,
                        desenhar() { resultado.innerHTML = esqueletoCalculos(); }, pronto: dados => dados });
                if (!achados || !campo.isConnected) return;
                picker = new Map(achados.cases.map(c => [String(c.key), c]));
                resultado.innerHTML = achados.cases.map(c => acaoCalculo(esc(c.name) + "<small>" + esc(c.cnj) + "</small>",
                    "ligar", "", "processos", `data-processo="${Number(c.key)}"`)).join("") ||
                    empty("Nenhum Processo Encontrado", "", { icone: "processos" });
            } catch (falha) {
                if (campo.isConnected && token === numero) resultado.innerHTML = '<p role="alert">' + esc(errorText(falha)) + '</p>' +
                    acaoCalculo("Tentar de Novo", "processos");
            }
        };
        campo.oninput = () => { numero++; clearTimeout(atraso); atraso = setTimeout(buscar, 250); };
        campo.focus();
        buscar();
    }

    async function acao(ev) {
        const b = ev.target.closest("[data-calc-acao]");
        if (!b) return;
        const extra = host.querySelector("[data-calc-extra]");
        switch (b.dataset.calcAcao) {
            case "etapa": avancar(b.dataset.etapa); break;
            case "continuar": {
                const proxima = ordem[ordem.indexOf(e.etapa) + 1];
                const falha = faltaCalculo(e, e.etapa) || (proxima === "resultado" && e.falta());
                if (falha) {
                    if (falha.etapa !== e.etapa) avancar(falha.etapa);
                    mensagem(falha.texto);
                    host.querySelector('[aria-invalid="true"]')?.focus();
                    return;
                }
                avancar(proxima);
                break;
            }
            case "voltar": {
                const anterior = ordem[ordem.indexOf(e.etapa) - 1];
                if (anterior) avancar(anterior);
                else if (gaveta) sair(true);
                else visit("calculos");
                break;
            }
            case "adicionar":
                respostas.verbas.push(verbaCalculo(b.dataset.tipo));
                render();
                host.querySelector(`[data-item="${respostas.verbas.length - 1}"] input`)?.focus();
                mudou();
                break;
            case "remover":
                respostas.verbas.splice(Number(b.dataset.indice), 1);
                render();
                host.querySelector('[data-calc-acao="adicionar"]')?.focus();
                mudou();
                break;
            case "processos": desenharBusca(); break;
            case "ligar": {
                const processoSelecionado = picker?.get(b.dataset.processo);
                if (!processoSelecionado) return;
                b.disabled = true;
                try {
                    const proposta = await send(caminhoCalculos({ fluxo, processo: processoSelecionado.key }), null, "GET");
                    if (editorCalculoAtual !== e) return;
                    vincular(proposta.sugestoes || { id: processoSelecionado.key, numero: processoSelecionado.cnj,
                        autora: processoSelecionado.a, re: processoSelecionado.b }, !respostas.valor_cents && !respostas.data_base);
                    dados.bens_penhora = proposta.bens_penhora;
                    render();
                    mudou();
                } catch (falha) { mensagem(errorText(falha)); b.disabled = false; }
                break;
            }
            case "desvincular":
                vincular(null);
                dados.bens_penhora = false;
                render();
                mudou();
                break;
            case "pdf":
                escolhendoPdf = !escolhendoPdf;
                extra.innerHTML = escolhendoPdf ? modelosPdf(dados.bens_penhora, "baixar-pdf") : "";
                extra.querySelector("button")?.focus();
                break;
            case "baixar-pdf":
            case "excel":
                if (!e.memoria || conflito) return;
                await baixarCalculo(b.dataset.calcAcao === "excel" ? "excel" : "pdf", b, fluxo === "memoria" ? dados.entrada : corpo(), {
                    id, modelo: b.dataset.modelo, bens: extra.querySelector("[data-calc-bens]")?.checked ?? false,
                    aoFalhar: mensagem,
                });
                break;
            case "abrir-processo": showCase(e.processo.id, "calculos"); break;
            case "editar": avancar(e.falta()?.etapa || etapas.at(-1)); break;
            case "previa": previa = null; pedirPrevia(); break;
            case "salvar": salvar(); break;
            case "cancelar-extra":
                extra.replaceChildren();
                escolhendoPdf = promptReabrir = false;
                break;
            case "reabrir":
                promptReabrir = !promptReabrir;
                extra.innerHTML = promptReabrir ? '<section class="surface calcCard"><p>A versão da conta substituirá o preenchimento deste painel.</p>' +
                    '<div class="calcAcoes">' + acaoCalculo("Cancelar", "cancelar-extra") + acaoCalculo("Reabrir Versão da Conta", "reabrir-confirmado", "principal") + '</div></section>' : "";
                break;
            case "reabrir-confirmado":
                b.disabled = true;
                try {
                    const atual = await send(caminhoCalculos({ id, fluxo, processo: e.processo?.id }), null, "GET");
                    esquecerLocal();
                    desmontar();
                    montarEditorCalculo(substituirHost(), atual, gaveta);
                } catch (falha) { mensagem(errorText(falha)); b.disabled = false; }
                break;
            case "ampliar":
                if (fechando) return;
                if (!id && !alterado) mudou(false);
                if (await sair(false)) visit("calculos", id, { fluxo, etapa: e.etapa, processo: e.processo?.id });
                break;
        }
    }
    host.addEventListener("click", acao);
    if (gaveta) pe.onclick = acao;
    function substituirHost() {
        const novo = host.cloneNode(false);
        host.replaceWith(novo);
        return novo;
    }
    function desmontar() {
        clearTimeout(timerSalvar);
        clearTimeout(timerPrevia);
        consulta?.abort();
        if (editorCalculoAtual === e) editorCalculoAtual = null;
    }
    async function sair(atualizar) {
        if (fechando) return false;
        fechando = true;
        if (!await salvar()) {
            fechando = false;
            return false;
        }
        desmontar();
        if (gaveta) {
            const origem = gaveta.origem;
            const seletor = origem?.closest("[data-calculos-processo]") ? origem.getAttribute("onclick") : null;
            if (atualizar) {
                gavetaCalculo.el.addEventListener("gaveta:fechada",
                    () => atualizarCalculosProcesso(gaveta.ci, 1, seletor), { once: true });
                gavetaCalculo.fechar();
            } else gavetaCalculo.dispensar();
        }
        return true;
    }
}

let navegandoCalculos = false;
function modelosPdf(bens, acao) {
    return '<section class="surface calcCard calcModelos"><h2>Baixar PDF</h2>' +
        (bens ? '<label class="calcOpcao"><input type="checkbox" class="odMarca" data-calc-bens checked><span>Incluir Bens à Penhora</span></label>' : "") +
        '<div class="calcAcoes">' + acaoCalculo("Simples", acao, "", "download",
            'data-modelo="simples" title="Identificação, resumo dos valores e total devido"') +
        acaoCalculo("Completo", acao, "principal", "download",
            'data-modelo="completo" title="Inclui lançamentos, índices e fatores de correção"') + '</div></section>';
}
const exportacoesCalculo = new Set();
async function baixarCalculo(formato, botao, entrada, { id, modelo, bens, aoFalhar = showError }) {
    const chave = id || botao.closest(".calcEditor, .gavetaCalculo") || botao;
    if (!entrada || exportacoesCalculo.has(chave)) return;
    const original = [...botao.childNodes];
    exportacoesCalculo.add(chave);
    botao.disabled = true;
    botao.setAttribute("aria-busy", "true");
    botao.textContent = "Preparando…";
    try {
        const corpo = formato === "pdf" ? { ...entrada, modelo_pdf: modelo, calculo_id: id, incluir_bens: bens } : entrada;
        const resp = await fetch(calculosBase + "/exportar/" + formato, {
            method: "POST", cache: "no-store", credentials: "same-origin", redirect: "error",
            headers: { Accept: formato === "pdf" ? "application/pdf" : "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
                "Content-Type": "application/json", "X-Requested-With": "XMLHttpRequest", "X-CSRF-TOKEN": $('meta[name="csrf-token"]').content },
            body: JSON.stringify(corpo),
        });
        if (!resp.ok) {
            const json = await resp.json().catch(() => ({}));
            throw Error(json.erro || Object.values(json.errors || {})[0]?.[0] || "Não Foi Possível Gerar o Arquivo.");
        }
        const href = URL.createObjectURL(await resp.blob()), link = document.createElement("a");
        link.href = href;
        link.download = "calculo." + (formato === "pdf" ? "pdf" : "xlsx");
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(href), 1000);
    } catch (erro) {
        aoFalhar(errorText(erro));
    } finally {
        botao.replaceChildren(...original);
        botao.disabled = false;
        botao.removeAttribute("aria-busy");
        exportacoesCalculo.delete(chave);
    }
}
async function exportarDaLista(id, formato, botao) {
    if (botao.disabled) return;
    botao.disabled = true;
    const original = [...botao.childNodes];
    botao.textContent = "Preparando…";
    try {
        const d = await send("/calculos/" + id, null, "GET");
        const s = d.salvo;
        const entrada = d.entrada || (s?.respostas_assistente ? {
            respostas_assistente: s.respostas_assistente, titulo: s.titulo, cliente_id: s.cliente_id,
            parte_autora: s.parte_autora, parte_re: s.parte_re, numero_processo: s.numero_processo,
        } : null);
        if (!entrada) throw Error("Cálculo Ainda Em Preenchimento.");
        if (formato === "excel") {
            botao.replaceChildren(...original);
            await baixarCalculo(formato, botao, entrada, { id, aoFalhar: texto => {
                if (painelProcessos.open) showError(texto);
                else toast(texto, { estado: "falhou" });
            } });
        } else {
            const painel = pop("Baixar PDF", modelosPdf(d.bens_penhora, "pdf-lista"));
            painel.querySelector("section h2")?.remove();
            painel.onclick = ev => {
                const alvo = ev.target.closest('[data-calc-acao="pdf-lista"]');
                if (alvo) baixarCalculo("pdf", alvo, entrada, {
                    id, modelo: alvo.dataset.modelo, bens: painel.querySelector("[data-calc-bens]")?.checked ?? false,
                });
            };
        }
    } catch (erro) {
        if (painelProcessos.open) showError(errorText(erro));
        else toast(errorText(erro), { estado: "falhou" });
    } finally {
        botao.replaceChildren(...original);
        botao.disabled = false;
    }
}

window.addEventListener("beforeunload", ev => {
    if (!editorCalculoAtual?.pendente()) return;
    ev.preventDefault();
    ev.returnValue = true;
});
document.addEventListener("click", async ev => {
    const link = ev.target.closest("a[href]");
    if (!editorCalculoAtual?.pendente() || !link || link.target || link.hasAttribute("download") ||
        ev.defaultPrevented || ev.button !== 0 || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) return;
    const destino = new URL(link.href);
    if (destino.origin !== location.origin || destino.pathname === location.pathname) return;
    ev.preventDefault();
    ev.stopImmediatePropagation();
    if (await sairDeCalculos()) location.assign(destino.href);
}, true);
