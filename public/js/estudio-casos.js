"use strict";

// Um clique em qualquer ponto da linha abre o Quadro do caso, e a pessoa abre a Ficha dela.
// Consultar, concluir, reabrir, arquivar e definir o Responsável ficam no Quadro e no Resumo.
// Só o arquivado ganha Desarquivar na própria linha, dentro do filtro Arquivados.
window.estudioCasos = function ({
    api, esc, icon, day, field, caseIdentity, compactDocument, normalizeText, consultas, goals, primeiroCaso, iniciais, toast,
}) {
    const filtros = {
        todos: "Todos", meus: "Meus Casos", novidade: "Com Novidade", consultando: "Consultando",
        parado: "Parados", concluido: "Concluídos", arquivados: "Arquivados",
    };
    // Meus Casos só existe com outro membro na conta; Arquivados, só com caso arquivado.
    const opcionais = { meus: false, arquivados: false };
    const colunas = ["Caso", "O Que Já Sabemos", "Último Achado", "Situação", "Abrir"];
    const texto = valor => String(valor ?? "").replace(/\s*[·—]\s*/g, ", ");
    const rotulo = valor => esc(tituloEstudio(texto(valor)));
    const estados = { novidade: "Resultado Novo", andamento: "Em Andamento", concluido: "Concluído", arquivado: "Arquivado" };
    let tela, timer, versao = 0, pagina = 1, busca = "", filtro = "todos", ordem = "acao";
    const $ = seletor => tela?.querySelector(seletor);
    const { familias } = consultas;
    const cobertura = { achou: "Achou", nada: "Nada Consta", pendente: "Não Consultado" };
    const { aguardar, barra, caixa, linha: linhaEsqueleto, repetir } = esqueletoEstudio;
    let dica, ultimaQuantidade = 20, ultimaPaginacao = false, pararLotes;
    const lotes = new Map();
    const novidades = new Map();
    const previas = new Map();
    // A folha da Ficha só aparece nesta lista. O Quadro usa o ícone de rede do Estúdio.
    const folha = { ficha: "M6 3h9l4 4v14H6zM9 11h7M9 15h5M14 3v4h4" };
    const pontoNovo = '<span class="casoNovo" role="img" aria-label="Com novidade"></span>';

    function tipoAvatar(caso) {
        return caso.placa ? "veiculo" : caso.telefone ? "telefone" :
            identidadeEstudio.tipo(caso.alvo_tipo === "razao_social" ? "PJ" : "PF", caso.alvo_documento);
    }

    function desenhoAvatar(tipo) {
        return tipo === "veiculo" ? icon("car") : tipo === "telefone" ? icon("telefone") : identidadeEstudio.icone(tipo);
    }

    // Casos Recentes, no Início, continua só com o tipo do alvo.
    function avatar(caso) {
        const tipo = tipoAvatar(caso);
        return `<span class="casoAvatar" data-tipo="${tipo}" aria-hidden="true">${desenhoAvatar(tipo)}</span>`;
    }

    // Só o nome da pessoa vira iniciais. O nome do caso é o motivo, não a pessoa.
    function nomePessoa(caso) {
        const doc = compactDocument(caso.alvo_documento || "");
        return [caso.alvo_nome, caso.nome_ficha].map(v => v?.trim()).find(v => v && compactDocument(v) !== doc) || "";
    }

    function avatarLista(caso) {
        const tipo = tipoAvatar(caso);
        const nome = tipo === "PF" ? nomePessoa(caso) : "";
        const letras = nome && iniciais(nome);
        return `<span class="casoAvatar" data-tipo="${tipo}"${letras ? " data-iniciais" : ""}>
            <span aria-hidden="true">${letras ? esc(letras) : desenhoAvatar(tipo)}</span>${caso.situacao === "novidade" ? pontoNovo : ""}</span>`;
    }

    function maisPessoas(caso) {
        const outras = Number(caso.pessoas) - 1;
        if (!(outras > 0)) return "";
        return `<a class="casoMaisPessoas" href="#caso/${Number(caso.id)}" title="Abrir no Quadro">${icon("users")}+${outras} ${outras === 1 ? "Pessoa" : "Pessoas"}</a>`;
    }

    function identidade(caso) {
        const [nome, documento] = caseIdentity(caso);
        const titulo = caso.nome && !caso.placa && !caso.telefone && !normalizeText(nome).startsWith(normalizeText(caso.nome.trim()))
            && compactDocument(caso.nome) !== caso.alvo_documento ? rotulo(caso.nome) : "";
        const valor = esc(texto(nome));
        const conteudo = `${avatarLista(caso)}<span class="grow">
            <span class="casoNome" title="${valor}">${valor}</span>
            <span class="casoMeta">${titulo ? `<span class="casoEtiqueta" title="${titulo}">${titulo}</span>` : ""}
                <span class="casoDocumento">${esc(documento)}</span></span>
        </span>`;
        // Sem ficha (placa, telefone ou pessoa a identificar), o clique cai na linha e abre o Quadro.
        const pessoa = caso.ficha_id
            ? `<a class="casoPessoa" href="#perfil/${Number(caso.ficha_id)}">${conteudo}</a>`
            : `<div class="casoPessoa">${conteudo}</div>`;
        return `<div class="casoIdentidade">${pessoa}${maisPessoas(caso)}</div>`;
    }

    function quando(data) {
        const minutos = Math.floor((Date.now() - Date.parse(data)) / 60000);
        if (!Number.isFinite(minutos)) return "";
        if (minutos < 1) return "agora";
        if (minutos < 60) return `há ${minutos} min`;
        if (minutos < 1440) return `há ${Math.floor(minutos / 60)} h`;
        const dias = Math.floor(minutos / 1440);
        return `há ${dias} ${dias === 1 ? "dia" : "dias"}`;
    }

    // O ícone da família da fonte, o mesmo do quadradinho. Veículo leva o carro.
    function iconeAchado(caso, dado, tipo) {
        if (caso.placa || /veicul/.test(dado.chave || "")) return icon("car");
        const familia = dado.chave && familias.familiaDaFonte({ chave: dado.chave }, tipo, { historico: true });
        return icon(goals.find(g => g.key === familia)?.icon || "doc");
    }

    // O caso que entrou pela busca mostra o que casou no lugar do último achado.
    function achadoNaBusca(dado) {
        const valor = esc(texto(dado.valor));
        return `<div class="casoAchado" data-busca><span class="casoAchadoIcone" aria-hidden="true">${icon("busca")}</span>
            <div class="casoAchadoTexto"><span>Achado na Busca</span><b title="${valor}">${valor}</b></div></div>`;
    }

    function responsavel(caso) {
        const nome = esc(caso.responsavel?.nome);
        return nome ? `<div class="casoResponsavel"><span>Responsável</span><b title="${nome}">${nome}</b></div>` : "";
    }

    function achado(caso, tipo) {
        if (caso.achado_busca) return achadoNaBusca(caso.achado_busca);
        const dado = caso.ultimo_achado;
        if (!dado) {
            return `<div class="casoAchado"><span class="casoAchadoIcone" aria-hidden="true">${icon("minus")}</span>
                <div class="casoAchadoTexto"><span>Último Achado</span><b>Nenhum achado</b></div></div>`;
        }
        const valor = esc(texto(dado.valor)).replace(/R\$ (?=\d)/g, "R$\u00a0");
        return `<div class="casoAchado"><span class="casoAchadoIcone" aria-hidden="true">${iconeAchado(caso, dado, tipo)}</span>
            <div class="casoAchadoTexto"><span>${rotulo(dado.rotulo)}</span><b title="${valor}">${valor}</b>
            <time datetime="${esc(dado.data)}" title="${day(dado.data)}">${quando(dado.data)}</time></div></div>`;
    }

    // falta é a primeira família sem consulta, na ordem dos quadradinhos.
    function situacao(caso, conclusao, falta) {
        const tipo = caso.situacao || "andamento";
        if (tipo === "arquivado") {
            return `<div class="casoEstado" data-estado="arquivado"><b>${icon("arquivo")}${estados.arquivado}</b>
                <button type="button" class="odLink casoDesarquivar" data-desarquivar="${Number(caso.id)}">Desarquivar</button></div>`;
        }
        let nome = estados[tipo] || estados.andamento;
        let detalhe = day(caso.ultima_atividade || caso.updated_at);
        let barra = "";
        if (tipo === "novidade") {
            const nova = caso.fontes?.[0];
            detalhe = nova?.achou ? caso.ultimo_achado?.rotulo : nova?.resumo;
        } else if (tipo === "parado") {
            nome = `Parado Há ${Number(caso.dias_parado)} Dias`;
            if (!caso.ficha_id) detalhe = caso.placa ? "Falta saber o dono" : caso.telefone ?
                "Falta saber o titular" : "Falta escolher a pessoa";
        } else if (tipo === "consultando") {
            const { feitas, total, faltam = [] } = caso.andamento || {};
            nome = total ? `Consultando ${Number(feitas)} de ${Number(total)}` : "Consultando";
            const lista = new Intl.ListFormat("pt-BR").format(faltam.map(texto));
            detalhe = lista ? (faltam.length === 1 ? "Falta " : "Faltam ") + lista : "Aguardando a conclusão";
            barra = `<progress aria-label="Fontes consultadas" ${total ? `value="${Number(feitas)}" max="${Number(total)}"` : ""}></progress>`;
        }
        if (caso.ficha_id && ["andamento", "parado", "concluido"].includes(tipo)) {
            if (!falta) detalhe = "Tudo consultado";
            else if (tipo !== "concluido") detalhe = "Falta consultar " + familias.titulo(falta.key);
        }
        if (conclusao) detalhe = conclusao;
        return `<div class="casoEstado" data-estado="${esc(tipo)}">
            <b>${tipo === "concluido" ? icon("check") : ""}${esc(nome)}</b>${barra}
            <span title="${esc(texto(detalhe))}">${esc(texto(detalhe))}</span></div>`;
    }

    function agrupar(caso, tipo) {
        const grupos = new Map();
        // Fontes da mais nova para a mais antiga. Uma negativa não apaga
        // o dado encontrado em outra fonte da mesma família.
        for (const fonte of caso.fontes || []) {
            const chave = familias.familiaDaFonte(fonte, tipo, { historico: true });
            if (!grupos.has(chave) || (fonte.achou && !grupos.get(chave).achou)) grupos.set(chave, fonte);
        }
        return grupos;
    }

    // Cada quadradinho abre o Quadro no painel da família, inclusive o que falta consultar.
    function quadrado(caso, objetivo, fonte) {
        const { key, title } = objetivo;
        const nome = rotulo(title.replace(/\?$/, ""));
        const estado = !fonte ? "pendente" : fonte.achou ? "achou" : "nada";
        const atributos = `class="casoFonte" data-familia="${key}" data-cobertura="${estado}"
            aria-label="${nome}, ${cobertura[estado]}"`;
        const desenho = icon(objetivo.icon);
        if (!caso.ficha_id) return `<span ${atributos} role="img">${desenho}</span>`;
        const id = `dicaCaso${Number(caso.id)}-${key}`;
        const resumo = fonte?.achou ? texto(fonte.resumo) : cobertura[estado];
        return `<a ${atributos} aria-describedby="${id}" href="#caso/${Number(caso.id)}/${key}">${desenho}</a><div class="casoDica" id="${id}" role="tooltip" popover="manual">
            <b>${nome}</b><span>${esc(resumo)}</span><strong>Abrir no Quadro</strong></div>`;
    }

    function fecharDica() {
        if (dica?.matches(":popover-open")) dica.hidePopover();
        dica = null;
    }

    function abrirDica(e) {
        const alvo = e.target.closest(".casoFonte[aria-describedby]");
        if (!alvo || dica === alvo.nextElementSibling) return;
        fecharDica();
        dica = alvo.nextElementSibling;
        dica.showPopover();
        posicionarDica();
    }

    // Tab pode rolar a página logo depois de focusin. Acompanhe o controle
    // enquanto ele continuar em foco na área visível.
    function posicionarDica(evento) {
        if (!dica) return;
        const alvo = dica.previousElementSibling;
        const { left, top, bottom } = alvo.getBoundingClientRect();
        if (evento && (!alvo.matches(":focus-visible") || bottom <= 0 || top >= innerHeight)) return fecharDica();
        const x = Math.min(left - 10, innerWidth - dica.offsetWidth - 12);
        const y = bottom + 8 + dica.offsetHeight <= innerHeight ? bottom + 8 : top - dica.offsetHeight - 8;
        dica.style.left = Math.max(12, x) + "px";
        dica.style.top = Math.max(8, y) + "px";
    }

    function abrir(caso) {
        const nome = esc(texto(caseIdentity(caso)[0]));
        return `<div class="casoAbrir"><button type="button" class="casoMais odBotao icone" aria-expanded="false" aria-label="Mostrar prévia do caso de ${nome}">${icon("more")}</button></div>`;
    }

    // A prévia usa só o que a lista já trouxe: a Próxima Ação e as três últimas respostas.
    function previa(caso) {
        const id = Number(caso.id);
        const tipo = identidadeEstudio.tipo(null, caso.alvo_documento);
        const nome = esc(texto(caseIdentity(caso)[0]));
        const acao = caso.tarefa
            ? `<div class="casoProxima"><span>Próxima Ação</span><b>${esc(texto(caso.tarefa))}</b></div>` : "";
        const rastro = (caso.fontes || []).slice(0, 3).map(fonte => {
            const familia = familias.familiaDaFonte(fonte, tipo, { historico: true });
            // Fonte fora das famílias (listas de sanções, matrícula) não tem título próprio.
            const assunto = familia === "localizar" ? "Contatos" : familia ? familias.titulo(familia) : "Consulta";
            return `<li><time datetime="${esc(fonte.data)}">${esc(day(fonte.data).slice(0, 5))}</time>
                <span><b>${rotulo(assunto)}:</b> ${esc(texto(fonte.resumo))}</span></li>`;
        }).join("");
        const ficha = caso.ficha_id
            ? `<a class="casoVerFicha odBotao" href="#perfil/${Number(caso.ficha_id)}" aria-label="Ver Ficha de ${nome}">`
            : `<a class="casoVerFicha odBotao" role="link" aria-disabled="true" title="Ainda sem ficha" aria-label="Ver Ficha de ${nome}, ainda sem ficha">`;
        return `<tr class="casoPrevia" id="previaCaso${id}" data-previa="${id}"><td colspan="${colunas.length}"><div>
            ${acao}${rastro ? `<div class="casoRastro"><span>Últimos no Rastro</span><ul>${rastro}</ul></div>` : ""}
            <div class="casoDestinos"><a class="casoVerResumo odBotao principal" href="#resumo/${id}" aria-label="Abrir Resumo de ${nome}">${icon("report")}Abrir Resumo</a>
                ${ficha}${icon("ficha", folha)}Ver Ficha</a>
                <a class="casoQuadro odBotao" href="#caso/${id}" aria-label="Ver Quadro de ${nome}">${icon("rede")}Ver Quadro</a></div>
            </div></td></tr>`;
    }

    function alternarPrevia(botao) {
        const linha = botao.closest("tr");
        const abrir = botao.getAttribute("aria-expanded") !== "true";
        const id = Number(linha.dataset.caso);
        if (abrir) linha.insertAdjacentHTML("afterend", previa(previas.get(id)));
        else linha.nextElementSibling.remove();
        botao.setAttribute("aria-expanded", String(abrir));
        if (abrir) botao.setAttribute("aria-controls", "previaCaso" + id);
        else botao.removeAttribute("aria-controls");
        botao.setAttribute("aria-label", botao.getAttribute("aria-label").replace(abrir ? "Mostrar" : "Fechar", abrir ? "Fechar" : "Mostrar"));
    }

    function linha(caso) {
        const tipo = identidadeEstudio.tipo(null, caso.alvo_documento);
        const grupos = caso.ficha_id ? agrupar(caso, tipo) : new Map();
        return `<tr tabindex="-1" data-caso="${Number(caso.id)}" data-ficha="${Number(caso.ficha_id) || ""}">
            <th scope="row">${identidade(caso)}</th>
            <td><div class="casoFontes">${goals.map(g => quadrado(caso, g, grupos.get(g.key))).join("")}</div>${maisPessoas(caso)}${responsavel(caso)}</td>
            <td>${achado(caso, tipo)}</td>
            <td>${situacao(caso, null, goals.find(g => !grupos.has(g.key)))}</td>
            <td>${abrir(caso)}</td>
        </tr>`;
    }

    function legenda() {
        return `<div class="casosLegenda">${Object.entries(cobertura).map(([estado, nome]) =>
            `<span><i data-cobertura="${estado}" aria-hidden="true"></i>${nome}</span>`).join("")}</div>`;
    }

    function tabela(linhas) {
        return `<table class="casosTabela" aria-label="Casos"><thead><tr>${colunas.map(c => `<th scope="col">${c}</th>`).join("")}</tr></thead>
            <tbody>${linhas}</tbody></table>`;
    }

    function rodape(paginacao = "") {
        return `<div class="casosRodape"><div class="casosTeclas">
            <span><kbd>/</kbd> Buscar</span><span><kbd>↑</kbd> <kbd>↓</kbd> Navegar</span>
            <span><kbd>Enter</kbd> Ver Quadro</span><span><kbd>F</kbd> Ver Ficha</span><span><kbd>R</kbd> Resumo</span><span><kbd>N</kbd> Novo Caso</span>
        </div>${paginacao}</div>`;
    }

    function esqueleto() {
        fecharDica();
        for (const contador of tela.querySelectorAll("[data-filtro]:not([hidden]) span")) contador.innerHTML = barra(12);
        if (!ultimaQuantidade) return vazioEstudio.espera(true, true);
        const texto = (...larguras) => `<div class="es-texto">${larguras.map(l => barra(l)).join("")}</div>`;
        return tabela(repetir(ultimaQuantidade, i => `<tr aria-hidden="true">
            <th>${linhaEsqueleto(caixa(40, 40, 10) + texto(i % 2 ? "76%" : "92%", "66%"), "casoIdentidade")}</th>
            <td><div class="casoFontes">${repetir(goals.length, () => caixa("100%", "var(--lado-fonte)", 7))}</div></td>
            <td><div class="casoAchado">${caixa(28, 28, 8)}${texto("54%", i % 2 ? "96%" : "82%", "38%")}</div></td>
            <td>${texto("86%", "62%")}</td>
            <td><div class="casoAbrir">${caixa("var(--od-altura)", "var(--od-altura)", 12)}</div></td>
        </tr>`)) + rodape(ultimaPaginacao ? caixa(125, 30) : "");
    }

    function mostrarAviso() {
        const aviso = $(".casosAviso");
        const n = novidades.size;
        aviso.hidden = !n;
        if (!n) return;
        const [nome] = novidades.values();
        aviso.querySelector("span").innerHTML = n === 1
            ? `<b>1 Caso com Novidade:</b> ${esc(nome)} terminou de consultar`
            : `<b>${n} Casos com Novidade</b>`;
    }

    // A pílula é a única responsável pelo acompanhamento. Preserve a ordem,
    // os controles e o foco até o usuário pedir a nova leitura.
    function atualizarLinhas(lote) {
        const linhas = tela.querySelectorAll(`tr[data-ficha="${Number(lote.pessoaId)}"]`);
        for (const linha of linhas) {
            const estado = linha.querySelector(".casoEstado");
            // O arquivado não volta a Resultado Novo nem a Consultando.
            if (estado.dataset.estado === "arquivado") continue;
            if (lote.final) {
                novidades.set(linha.dataset.caso, linha.querySelector(".casoNome").textContent);
                if (estado.dataset.estado !== "concluido") {
                    estado.outerHTML = lote.erro
                        ? situacao({ situacao: "andamento" }, lote.situacao)
                        : situacao({ situacao: "novidade" }, "Consulta terminou");
                    const avatar = linha.querySelector(".casoIdentidade .casoAvatar");
                    if (!lote.erro && !avatar.querySelector(".casoNovo")) avatar.insertAdjacentHTML("beforeend", pontoNovo);
                }
                continue;
            }
            if (estado.dataset.estado === "concluido") continue;
            const faltam = lote.fontes.filter(f => !f.tom || f.ativa).map(f => f.nome);
            const total = lote.fontes.length;
            const feitas = total - faltam.length;
            const anterior = estado.querySelector("progress");
            if (anterior && (feitas < anterior.value || (!feitas && total < anterior.max))) continue;
            estado.outerHTML = situacao({ situacao: "consultando", andamento: { feitas, total, faltam } });
        }
        if (lote.final) mostrarAviso();
    }

    function renderizar({ casos, paginas, contagens }) {
        if (pagina > paginas) {
            pagina = paginas;
            return carregar();
        }
        ultimaQuantidade = casos.length;
        ultimaPaginacao = paginas > 1;
        opcionais.meus = contagens?.meus !== undefined;
        opcionais.arquivados = contagens?.arquivados > 0 || filtro === "arquivados";
        for (const botao of tela.querySelectorAll("[data-filtro]")) {
            botao.querySelector("span").textContent = contagens?.[botao.dataset.filtro] ?? "";
            if (botao.dataset.filtro in opcionais) botao.hidden = !opcionais[botao.dataset.filtro];
        }
        fecharDica();
        previas.clear();
        for (const caso of casos) previas.set(Number(caso.id), caso);
        // Com casos só arquivados, a lista continua, para o filtro Arquivados alcançá-los.
        const semCasos = contagens?.todos === 0 && !contagens.arquivados && !busca && filtro === "todos";
        if (semCasos) $("#results").innerHTML = primeiroCaso();
        else if (casos.length) $("#results").innerHTML = tabela(casos.map(linha).join("")) + rodape(paginacaoEstudio(pagina, paginas));
        else $("#results").innerHTML = vazioEstudio({
            icone: "busca", titulo: "Nenhum Caso Neste Filtro", frase: "Escolha outra situação ou veja todos.", cartao: true,
            botao: '<button type="button" class="odBotao" data-limpar>Limpar Filtros</button>',
        });
        novidades.clear();
        mostrarAviso();
        for (const lote of lotes.values()) atualizarLinhas(lote);
    }

    function carregar() {
        clearTimeout(timer);
        const turno = ++versao;
        const bloco = $("#results");
        const params = new URLSearchParams({ modo: "casos", page: pagina, q: busca, situacao: filtro, ordem });
        // Um lote pode terminar com a lista em trânsito. Só a nova resposta
        // pedida depois do evento substitui o respectivo aviso.
        const anteriores = [...lotes.values()].filter(l => l.final);
        return aguardar(bloco, api("/lista?" + params), {
            nome: "casos",
            atual: () => turno === versao,
            desenhar: esqueleto,
            pronto(dados) {
                for (const lote of anteriores) if (lotes.get(lote.id) === lote) lotes.delete(lote.id);
                return renderizar(dados);
            },
            erro(erro) {
                for (const contador of tela.querySelectorAll("[data-filtro] span")) contador.replaceChildren();
                bloco.innerHTML = vazioEstudio({
                    icone: "falha", titulo: "Não Foi Possível Carregar", frase: erro.message, cartao: true,
                    botao: '<button type="button" class="odBotao principal" data-recarregar>Tentar de Novo</button>',
                });
            },
        });
    }

    // Desarquivar pela linha. O Desfazer do aviso arquiva de novo, sem outro aviso.
    async function arquivar(id, arquivado, botao, desfazendo = false) {
        if (botao) botao.disabled = true;
        try {
            await api("/caso/" + id, { arquivado }, "PATCH");
        } catch (erro) {
            if (botao) botao.disabled = false;
            return toast(erro.message, { estado: "falhou" });
        }
        if (!tela) return;
        if (!desfazendo) toast(arquivado ? "Caso arquivado" : "Caso desarquivado", { desfazer: () => arquivar(id, !arquivado, null, true) });
        return carregar();
    }

    function filtrar(valor) {
        filtro = valor;
        pagina = 1;
        for (const b of tela.querySelectorAll("[data-filtro]")) b.ariaPressed = String(b.dataset.filtro === filtro);
        carregar();
    }

    // Um único ouvinte para a tabela. Link, botão e campo seguem o próprio destino. Texto
    // selecionado, tecla modificadora ou outro botão do mouse não navegam pela linha.
    function abrirLinha(e) {
        const linha = e.target.closest("tbody tr[data-caso]");
        if (!linha || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey) return;
        if (e.target.closest("a[href], button, input, select, textarea, label") || !getSelection().isCollapsed) return;
        location.hash = "#caso/" + Number(linha.dataset.caso);
    }

    function mostrar(main) {
        tela = main;
        main.classList.add("listaCasos");
        main.innerHTML = `${field("Nome, CPF, CNPJ, placa ou telefone", "caseSearch", '<kbd aria-hidden="true">/</kbd>', "Buscar nos casos")}
            <div class="casosOpcoes"><div class="casosFiltros odPilulas" role="group" aria-label="Filtrar por Situação"><span class="odPilulasRotulo">Mostrar</span>
                ${Object.entries(filtros).map(([chave, nome]) => `<button type="button" class="odPilula" data-filtro="${chave}" aria-pressed="${chave === filtro}"${opcionais[chave] === false ? " hidden" : ""}>${nome}<span>${opcionais[chave] === false ? "" : barra(12)}</span></button>`).join("")}
            </div>
            <label>Ordem<select class="odCampo" id="ordemCasos"><option value="acao">O Que Pede Ação</option><option value="recentes">Mais Recentes</option></select></label>${legenda()}
            </div>
            <div class="casosAviso" role="status" hidden><span class="grow"></span><button type="button" class="odBotao" data-mostrar>Mostrar</button></div>
            <div id="results" aria-live="polite">${tabela("")}</div>`;
        pararLotes = consultas.observarLotes(lote => {
            // Uma falha de rede na pílula não confirma o fim do lote.
            if (lote.erro && !lote.situacao) return lotes.delete(lote.id);
            lotes.set(lote.id, lote);
            atualizarLinhas(lote);
        }, { progresso: true });
        const campo = $("#caseSearch");
        campo.value = busca;
        campo.oninput = () => {
            busca = campo.value.trim();
            pagina = 1;
            versao++;
            clearTimeout(timer);
            timer = setTimeout(carregar, 200);
        };
        $("#ordemCasos").value = ordem;
        $("#ordemCasos").onchange = e => {
            ordem = e.target.value;
            filtrar(filtro);
        };
        main.addEventListener("paginar", e => {
            e.stopPropagation();
            pagina = e.detail;
            carregar();
            window.scrollTo(0, 0);
        });
        main.addEventListener("focusin", abrirDica);
        main.addEventListener("mouseover", abrirDica);
        main.addEventListener("focusout", fecharDica);
        main.addEventListener("mouseout", e => {
            const alvo = e.target.closest(".casoFonte");
            if (alvo && !alvo.contains(e.relatedTarget) && !alvo.matches(":focus-visible")) fecharDica();
        });
        main.addEventListener("keydown", e => {
            if (e.key === "Escape") fecharDica();
        });
        window.addEventListener("scroll", posicionarDica);
        window.addEventListener("resize", fecharDica);
        main.onclick = e => {
            fecharDica();
            const botao = e.target.closest("button");
            if (!botao) return abrirLinha(e);
            if (botao.hasAttribute("data-limpar")) {
                campo.value = busca = "";
                $(".casosOpcoes").scrollLeft = 0;
                filtrar("todos");
                campo.focus();
            } else if (botao.matches(".casoMais")) alternarPrevia(botao);
            else if (botao.dataset.filtro) filtrar(botao.dataset.filtro);
            else if (botao.dataset.desarquivar) arquivar(Number(botao.dataset.desarquivar), false, botao);
            else if (botao.matches("[data-recarregar], [data-mostrar]")) carregar();
        };
        return carregar();
    }

    function sair() {
        fecharDica();
        window.removeEventListener("scroll", posicionarDica);
        window.removeEventListener("resize", fecharDica);
        pararLotes?.();
        pararLotes = null;
        lotes.clear();
        novidades.clear();
        tela = null;
        clearTimeout(timer);
        versao++;
    }

    return { mostrar, sair, avatar };
};
