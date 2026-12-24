"use strict";

window.estudioRedeInicio = (() => {
    const namespace = "http://www.w3.org/2000/svg";
    const tipos = {
        endereco: ["Endereço", "pin", "localizar"],
        empresa: ["Empresa", "rede", "vinculos"],
        socio: ["Sócio", "rede", "vinculos"],
        imovel: ["Imóvel", "home", "bens"],
        veiculo: ["Veículo", "home", "bens"],
        processo: ["Processo", "processo", "processos"],
        divida: ["Dívida ou Protesto", "wallet", "dividas"],
        certidao: ["Certidão", "certificate", "certidoes"],
    };
    const desenhos = {
        mais: '<path d="M12 5v14M5 12h14"/>',
        menos: '<path d="M5 12h14"/>',
        centro: '<path d="M8 3H5a2 2 0 0 0-2 2v3m13-5h3a2 2 0 0 1 2 2v3m0 8v3a2 2 0 0 1-2 2h-3m-8 0H5a2 2 0 0 1-2-2v-3"/>',
    };
    const svg = (nome, atributos = {}) => {
        const el = document.createElementNS(namespace, nome);
        for (const [chave, valor] of Object.entries(atributos)) el.setAttribute(chave, valor);
        return el;
    };
    const nome = (valor) => tituloEstudio(valor);
    const limitar = (valor, min, max) => Math.max(min, Math.min(valor, max));
    const reduzir = (texto, limite) => texto.length <= limite ? texto : texto.slice(0, limite - 1).trimEnd() + "…";
    const listaNomes = new Intl.ListFormat("pt-BR");
    const dataBr = new Intl.DateTimeFormat("pt-BR", { timeZone: "America/Sao_Paulo" });

    function montagem() {
        const controle = (acao, rotulo) => `<button type="button" data-zoom="${acao}" aria-label="${rotulo}" title="${rotulo}">
            <svg viewBox="0 0 24 24" aria-hidden="true">${desenhos[acao]}</svg></button>`;
        return `<section class="redeInicio" aria-label="Rede de Descobertas">
            <div class="redeInicioTela">
                <svg class="redeInicioSvg" role="group" aria-label="Alvos e Descobertas">
                    <g data-arestas aria-hidden="true"></g><g data-alvos></g><g data-descobertas></g>
                    <g class="redeNovo" data-rede-novo tabindex="0" role="button" aria-label="Novo Alvo" aria-haspopup="dialog">
                        <circle class="redeNovoHalo" r="24"/><circle class="redeNovoAro" r="17"/>
                        <path d="M0 -6V6M-6 0H6" aria-hidden="true"/>
                        <text y="42">Novo Alvo</text><text class="redeTecla" y="61">ou tecle /</text>
                        <text class="redeConvite" y="78">Adicione seu primeiro alvo</text>
                    </g>
                </svg>
                <div class="redeEspera"></div>
                <div class="redeZoom" hidden>${controle("mais", "Aproximar")}${controle("menos", "Afastar")}${controle("centro", "Centralizar a Rede")}</div>
            </div>
            <div class="redeInicioBarra">
                <a href="#rede-lista" aria-controls="rede-lista" aria-expanded="false" hidden>Ver em Lista</a>
                <span class="redeDica" hidden><span>Arraste os pontos ou use a roda do mouse</span><span>Toque num ponto</span></span>
            </div>
            <div id="rede-lista" hidden></div>
        </section>`;
    }

    function ligar({ area, agora, api, esc, icon, consultarPessoa, observarLotes }) {
        const palco = area.querySelector(".redeInicioTela");
        const cena = palco.querySelector(".redeInicioSvg");
        const centro = cena.querySelector("[data-rede-novo]");
        const arestas = cena.querySelector("[data-arestas]");
        const alvosSvg = cena.querySelector("[data-alvos]");
        const descobertasSvg = cena.querySelector("[data-descobertas]");
        const espera = palco.querySelector(".redeEspera");
        const controles = palco.querySelector(".redeZoom");
        const dica = area.querySelector(".redeDica");
        const lista = area.querySelector("#rede-lista");
        const verLista = area.querySelector("[aria-controls=rede-lista]");
        // A mesma gaveta do resultado: Voltar troca o conteúdo em vez de empilhar diálogos.
        const gaveta = window.EstudioGaveta;
        const reduz = matchMedia("(prefers-reduced-motion: reduce)");
        const celular = matchMedia("(max-width: 760px)");
        const vida = new AbortController();
        const { signal } = vida;
        const alvos = new Map(), descobertas = new Map(), pontos = new Map();
        const emConsulta = new Map();
        let quadro = 0, visivel = false, largura = 0, altura = 0, zoom = 1;
        let mouse, arrasto, suprimirClique = false, assentou = 0, conexoes = [];
        let cursor, recente, abriu = false, pedindo = false, pendente = false, listaSuja = true;

        function abrirNovo(foco = centro) {
            window.EstudioAlvos.abrir({ origem: "alvo", foco });
        }

        function nomeNo(ponto) {
            return ponto.alvo ? nome(ponto.item.nome) : nome(ponto.item.rotulo);
        }

        const consultando = (alvo) => alvo.consultando || emConsulta.has(alvo.id);
        const avatar = (alvo) => alvo?.tipo === "PJ" ? "empresa" : "pessoa";

        function nomeAcessivel(ponto) {
            const { alvo, item } = ponto;
            return [
                nomeNo(ponto),
                alvo ? (consultando(item) ? "Consultando" : "Alvo") : tipos[item.tipo]?.[0],
                item.em_comum ? "Em Comum" : "",
            ].filter(Boolean).join(", ");
        }

        function abrirResultado(item, ligacao, voltar) {
            const fonte = ligacao.fonte;
            consultarPessoa({
                pessoaId: ligacao.alvo_id, fonte, familia: tipos[item.tipo]?.[2], voltar,
                resultado: "/app/consulta/lote/" + ligacao.lote_id + "?fonte=" + encodeURIComponent(fonte),
            });
        }

        function abrirFicha(id) {
            gaveta.dispensar();
            location.hash = "#perfil/" + id;
        }

        function escolher(id) {
            consultarPessoa({ pessoaId: id, nova: true });
        }

        // No celular a gaveta vira folha estreita: sem o selo, o título cabe numa linha.
        function mostrar(ponto, origem) {
            const { item } = ponto;
            if (ponto.alvo && !celular.matches) return abrirFicha(item.id);
            if (!ponto.alvo && !item.em_comum) return abrirResultado(item, item.ligacoes[0]);
            const corpo = document.createElement("div");
            corpo.className = "modoEstudio";
            const dado = (rotulo, valor, largo) => `<div${largo ? ' class="redeDadoLargo"' : ""}><dt>${rotulo}</dt><dd>${esc(valor)}</dd></div>`;
            const selo = (chave) => celular.matches ? null : estudioModos.selo(chave);
            if (ponto.alvo) {
                const achados = [...descobertas.values()].filter(d => d.ligacoes.some(l => l.alvo_id === item.id)).length;
                corpo.innerHTML = `<dl class="modoDados">${dado("Situação", consultando(item) ? "Consultando" : "Na Sua Rede")}
                    ${dado("Descobertas", String(achados))}</dl>`;
                const ficha = estudioModos.botao("Abrir Ficha");
                const opcoes = estudioModos.botao("Escolher Consultas");
                opcoes.className = "grande";
                ficha.onclick = () => abrirFicha(item.id);
                opcoes.onclick = () => escolher(item.id);
                const pe = document.createDocumentFragment();
                pe.append(ficha, opcoes);
                return gaveta.abrir({
                    tamanho: "menor", titulo: reduzir(nomeNo(ponto), 28), apoio: item.tipo === "PJ" ? "Empresa" : "Pessoa",
                    selo: selo(avatar(item)), corpo, pe, origem,
                });
            }
            const ligacoes = item.ligacoes.filter(l => alvos.has(l.alvo_id));
            const nomes = ligacoes.map(l => nome(alvos.get(l.alvo_id).nome));
            const primeiros = nomes.map(n => n.split(" ")[0]);
            const entre = "Em Comum entre " + listaNomes.format(new Set(primeiros).size === primeiros.length ? primeiros : nomes);
            const titulo = primeiros.length > 2 || entre.length > (celular.matches ? 32 : 40) ?
                "Em Comum entre " + primeiros.length + " Alvos" : entre;
            corpo.innerHTML = `<dl class="modoDados">${dado(tipos[item.tipo]?.[0] || "Descoberta", nomeNo(ponto), true)}
                ${dado("Fonte", nome(item.fonte_nome))}${item.data ? dado("Encontrada em", dataBr.format(new Date(item.data))) : ""}</dl>
                <div class="modoLista redeLigacoes">${ligacoes.map((l, i) => `<button type="button" data-ligacao="${i}"
                    aria-label="Ver Resultado de ${esc(nomes[i])}">${icon(avatar(alvos.get(l.alvo_id)))}<span>${esc(nomes[i])}</span>${icon("arrow")}</button>`).join("")}</div>`;
            const abrir = () => gaveta.abrir({
                tamanho: "menor", titulo, selo: selo(tipos[item.tipo]?.[1] || "doc"), corpo, origem,
            });
            corpo.onclick = e => {
                const botao = e.target.closest("[data-ligacao]");
                if (botao) abrirResultado(item, ligacoes[Number(botao.dataset.ligacao)], abrir);
            };
            abrir();
        }

        function desenharPonto(chave, item, alvo, indice, total, inicio) {
            let ponto = pontos.get(chave);
            if (!ponto) {
                const grupo = svg("g", { class: alvo ? "redeAlvo" : "redeAchado", opacity: "0" });
                const botao = svg("g", { role: "button", tabindex: "0", "data-ponto": chave });
                const raio = alvo ? 10 : 5;
                botao.append(svg("circle", { class: "redeClique", r: alvo ? 18 : 13 }),
                    svg("circle", { class: "redeAro", r: raio + 4 }), svg("circle", { class: "redePonto", r: raio }));
                const texto = svg("text", { y: alvo ? 30 : 22 });
                botao.append(texto);
                grupo.append(botao);
                const acao = alvo ? svg("text", { class: "redeEscolher", y: 48, role: "button", tabindex: "0",
                    "data-escolher": item.id, "aria-label": "Escolher Consultas para " + nome(item.nome),
                    "aria-haspopup": "dialog" }) : null;
                if (acao) {
                    acao.textContent = "Escolher Consultas";
                    grupo.append(acao);
                }
                (alvo ? alvosSvg : descobertasSvg).append(grupo);
                const atraso = iniciouAlvo(alvo, indice, total);
                ponto = { chave, grupo, botao, texto, acao, alvo, nasce: inicio + atraso, x: largura / 2, y: altura / 2,
                    dx: 0, dy: 0, opacity: 0 };
                pontos.set(chave, ponto);
                assentou = Math.max(assentou, ponto.nasce + 580);
            }
            ponto.item = item;
            ponto.botao.setAttribute("aria-label", nomeAcessivel(ponto));
            if (!alvo || celular.matches) ponto.botao.setAttribute("aria-haspopup", "dialog");
            else ponto.botao.removeAttribute("aria-haspopup");
            ponto.grupo.classList.toggle("compartilhado", item.em_comum);
            ponto.grupo.classList.toggle("consultando", alvo && consultando(item));
            ponto.grupo.classList.toggle("recente", !alvo && item.id === recente);
            ponto.texto.textContent = reduzir(nomeNo(ponto), alvo ? (celular.matches ? 17 : 23) : 19);
            if (ponto.acao) {
                ponto.acao.style.display = descobertas.size ? "none" : "";
                ponto.acao.setAttribute("aria-label", "Escolher Consultas para " + nomeNo(ponto));
            }
        }

        function iniciouAlvo(alvo, indice, total) {
            if (reduz.matches) return -580;
            if (alvo) return Math.min(indice * 56, 390);
            return (abriu ? 0 : 475) + indice * Math.min(82, 870 / Math.max(1, total));
        }

        // Posições determinísticas e colisões resolvidas apenas quando os dados ou o tamanho mudam.
        function posicionar() {
            if (!largura || !altura) return;
            const cx = largura / 2, cy = altura / 2;
            const nosAlvo = [...pontos.values()].filter(p => p.alvo);
            const desktop = largura >= 600;
            const semAchados = !descobertas.size;
            const rx = Math.min(cx - (desktop ? 107 : 56), largura * .31);
            const ry = altura * (semAchados ? .27 : .29);
            const centro = [cx - 46, cy - 30, cx + 46, cy + (desktop ? 66 : 48)];
            for (const [i, ponto] of nosAlvo.entries()) {
                const angulo = -2.22 + i * 2 * Math.PI / nosAlvo.length;
                ponto.baseX = cx + Math.cos(angulo) * rx * (i % 2 ? .84 : 1);
                ponto.baseY = cy + Math.sin(angulo) * ry * (i % 3 ? 1 : .88);
                ponto.caixa = caixaDoAlvo(ponto, desktop || semAchados, semAchados);
            }
            separar(nosAlvo, centro);
            // O Novo Alvo, os alvos e os nomes deles ficam livres: nenhuma descoberta pousa em cima.
            const usados = [[cx, cy], [cx, cy + 22], [cx - 32, cy + 42], [cx + 32, cy + 42]];
            for (const ponto of nosAlvo) {
                const { meia, base } = ponto.caixa, y = ponto.baseY + Math.min(base, 25);
                usados.push([ponto.baseX, ponto.baseY]);
                for (let x = -meia + 10; x <= meia - 10; x += 22) usados.push([ponto.baseX + x, y]);
            }
            for (const [i, ponto] of [...pontos.values()].filter(p => !p.alvo).entries()) {
                const vizinhos = ponto.item.ligacoes.map(l => pontos.get("a" + l.alvo_id)).filter(Boolean);
                const pai = vizinhos[0];
                ponto.pai = pai;
                const n = vizinhos.length || 1;
                const origemX = vizinhos.reduce((soma, p) => soma + p.baseX, 0) / n || cx;
                const origemY = vizinhos.reduce((soma, p) => soma + p.baseY, 0) / n || cy;
                let melhor = -Infinity;
                for (let tentativa = 0; tentativa < 24; tentativa++) {
                    const angulo = (i + tentativa) * 2.39996;
                    const raio = (ponto.item.em_comum ? 31 : desktop ? 77 : 42) + 5 * tentativa;
                    const x = limitar(origemX + Math.cos(angulo) * raio, 23, largura - 24);
                    const y = limitar(origemY + Math.sin(angulo) * raio, 25, altura - 36);
                    const distancia = Math.min(...usados.map(([ux, uy]) => Math.hypot(x - ux, y - uy)));
                    const nota = Math.min(distancia, desktop ? 56 : 29) - tentativa * .76;
                    if (nota > melhor) {
                        melhor = nota;
                        ponto.baseX = x;
                        ponto.baseY = y;
                    }
                }
                usados.push([ponto.baseX, ponto.baseY]);
            }
        }

        // A caixa cobre o ponto, o nome e, sem descobertas, o "Escolher Consultas".
        function caixaDoAlvo(ponto, comNome, comAcao) {
            const larguraTexto = (el) => el?.getComputedTextLength?.() || 0;
            if (!comNome) return { meia: 16, topo: 16, base: 16 };
            const texto = Math.max(18, larguraTexto(ponto.texto), comAcao ? larguraTexto(ponto.acao) || 132 : 0);
            return { meia: texto / 2 + 6, topo: 16, base: comAcao ? 54 : 36 };
        }

        // Empurra os alvos até nenhum nome cobrir outro nome nem o Novo Alvo.
        function separar(nosAlvo, centro) {
            const caixa = p => [p.baseX - p.caixa.meia, p.baseY - p.caixa.topo, p.baseX + p.caixa.meia, p.baseY + p.caixa.base];
            const prender = p => {
                p.baseX = limitar(p.baseX, p.caixa.meia + 2, largura - p.caixa.meia - 2);
                p.baseY = limitar(p.baseY, p.caixa.topo + 2, altura - p.caixa.base - 2);
            };
            const sobra = (a, b) => [Math.min(a[2], b[2]) - Math.max(a[0], b[0]), Math.min(a[3], b[3]) - Math.max(a[1], b[1])];
            for (let volta = 0; volta < 40; volta++) {
                let mexeu = false;
                for (const p of nosAlvo) {
                    const [dx, dy] = sobra(caixa(p), centro);
                    if (dx <= 0 || dy <= 0) continue;
                    if (dy < dx) p.baseY += (p.baseY < (centro[1] + centro[3]) / 2 ? -1 : 1) * (dy + 2);
                    else p.baseX += (p.baseX < largura / 2 ? -1 : 1) * (dx + 2);
                    prender(p);
                    mexeu = true;
                }
                for (const [i, a] of nosAlvo.entries()) {
                    for (const b of nosAlvo.slice(i + 1)) {
                        const [dx, dy] = sobra(caixa(a), caixa(b));
                        if (dx <= 0 || dy <= 0) continue;
                        const passo = Math.min(dx, dy) / 2 + 1;
                        const vertical = dy < dx;
                        const lado = (vertical ? a.baseY <= b.baseY : a.baseX <= b.baseX) ? -1 : 1;
                        a[vertical ? "baseY" : "baseX"] += lado * passo;
                        b[vertical ? "baseY" : "baseX"] -= lado * passo;
                        prender(a);
                        prender(b);
                        mexeu = true;
                    }
                }
                if (!mexeu) break;
            }
        }

        function montarArestas() {
            conexoes = [];
            for (const ponto of pontos.values()) {
                if (ponto.alvo) continue;
                for (const l of ponto.item.ligacoes) {
                    const alvo = pontos.get("a" + l.alvo_id);
                    if (!alvo) continue;
                    const linha = svg("line", { class: ponto.item.em_comum ? "compartilhado" : "" });
                    conexoes.push({ linha, alvo, ponto });
                }
            }
            arestas.replaceChildren(...conexoes.map(c => c.linha));
        }

        function rodar(tempo) {
            quadro = 0;
            const cx = largura / 2, cy = altura / 2;
            let mexendo = false;
            const magnetismo = !reduz.matches && tempo >= assentou && document.readyState === "complete";
            for (const p of pontos.values()) {
                const t = reduz.matches ? 1 : limitar((tempo - p.nasce) / 580, 0, 1);
                const suave = t * t * (3 - 2 * t);
                const x = p.baseX + p.dx, y = p.baseY + p.dy;
                const mx = cx + (x - cx) * zoom, my = cy + (y - cy) * zoom;
                const distancia = magnetismo && mouse && !arrasto ? Math.hypot(mouse.x - mx, mouse.y - my) : Infinity;
                const puxar = distancia < 175 ? (1 - distancia / 175) * .053 : 0;
                const origemX = p.pai?.x ?? cx, origemY = p.pai?.y ?? cy;
                const destinoX = mx + (puxar ? (mouse.x - mx) * puxar : 0);
                const destinoY = my + (puxar ? (mouse.y - my) * puxar : 0);
                // Depois de nascer, o ponto desliza até o lugar novo (crescer, zoom, mouse) em vez de saltar.
                const lerp = t < 1 || reduz.matches || p === arrasto?.ponto ? 1 : .16;
                const px = origemX + (destinoX - origemX) * suave, py = origemY + (destinoY - origemY) * suave;
                p.x += (px - p.x) * lerp;
                p.y += (py - p.y) * lerp;
                if (Math.abs(px - p.x) < .06) p.x = px;
                if (Math.abs(py - p.y) < .06) p.y = py;
                p.opacity = suave;
                p.grupo.setAttribute("transform", `translate(${p.x} ${p.y}) scale(${.58 + .42 * suave})`);
                p.grupo.setAttribute("opacity", suave);
                p.grupo.toggleAttribute("data-nascendo", t < 1);
                mexendo ||= t < 1 || p.x !== px || p.y !== py;
            }
            for (const { linha, alvo, ponto } of conexoes) {
                linha.setAttribute("x1", alvo.x);
                linha.setAttribute("y1", alvo.y);
                linha.setAttribute("x2", ponto.x);
                linha.setAttribute("y2", ponto.y);
                linha.setAttribute("opacity", Math.min(alvo.opacity, ponto.opacity));
            }
            if (mexendo) agendar();
        }

        function pararQuadro() {
            cancelAnimationFrame(quadro);
            quadro = 0;
            mouse = null;
        }

        function agendar() {
            if (!visivel || document.hidden || quadro || !largura || !altura) return;
            if (reduz.matches) rodar(performance.now());
            else quadro = requestAnimationFrame(rodar);
        }

        function ajustar() {
            largura = palco.clientWidth;
            altura = palco.clientHeight;
            if (!largura || !altura) return;
            cena.setAttribute("viewBox", `0 0 ${largura} ${altura}`);
            centro.setAttribute("transform", `translate(${largura / 2} ${altura / 2})`);
            posicionar();
            agendar();
        }

        function renderizarLista() {
            if (lista.hidden || !listaSuja || lista.contains(document.activeElement)) return;
            const botao = (chave, rotulo, detalhe = "") => `<button type="button" class="redeLinhaLista" data-ponto="${esc(chave)}">
                <b>${esc(rotulo)}</b>${detalhe ? `<span>${esc(detalhe)}</span>` : ""}</button>`;
            const montar = (titulo, itens) => itens.length ? `<h3>${titulo}</h3><ul>${itens.map(item => `<li>${item}</li>`).join("")}</ul>` : "";
            lista.innerHTML = montar("Alvos", [...alvos.values()].map(p => botao("a" + p.id, nome(p.nome),
                consultando(p) ? "Consultando" : p.em_comum ? "Em Comum" : "") +
                (descobertas.size ? "" : `<button type="button" class="redeLinhaEscolher" data-escolher="${p.id}">Escolher Consultas</button>`))) +
                montar("Descobertas", [...descobertas.values()].sort((a, b) => (b.data || "").localeCompare(a.data || "")).map(d => {
                    const ligacoes = d.ligacoes.map(l => nome(alvos.get(l.alvo_id)?.nome)).filter(Boolean);
                    return botao("d" + d.id, nome(d.rotulo), [nome(d.fonte_nome), d.data ? dataBr.format(new Date(d.data)) : "",
                        d.em_comum ? "Em Comum entre " + listaNomes.format(ligacoes) : ligacoes[0]].filter(Boolean).join(", "));
                })) || '<p>Adicione seu primeiro alvo para começar.</p>';
            listaSuja = false;
        }

        function atualizarAgora() {
            const no = descobertas.get(recente);
            const chave = no ? JSON.stringify(no) : "";
            if (agora.dataset.atual === chave) return;
            agora.dataset.atual = chave;
            const haData = no?.data && Date.now() - Date.parse(no.data) < 120000;
            const dia = no?.data ? dataBr.format(new Date(no.data)) : "";
            agora.innerHTML = no ? `<button type="button" class="redeAgoraBotao" data-ponto="d${esc(no.id)}">
                <b>${esc(nome(no.rotulo))}</b><span>${haData ? "Encontrada Agora" : dia ? "Encontrada em " + dia : "Encontrada"}, ${esc(nome(no.fonte_nome))}</span></button>` :
                '<p>Os achados das suas consultas aparecem aqui.</p>';
        }

        function atualizar(dados) {
            const antes = JSON.stringify([...alvos.values()]), quantas = descobertas.size;
            cursor = dados.cursor;
            recente = dados.recente;
            alvos.clear();
            for (const a of dados.alvos ?? []) alvos.set(a.id, a);
            if (Array.isArray(dados.visiveis)) {
                const ids = new Set(dados.visiveis);
                for (const id of descobertas.keys()) if (!ids.has(id)) descobertas.delete(id);
            }
            for (const d of dados.descobertas ?? []) descobertas.set(d.id, d);
            for (const [chave, ponto] of pontos) {
                if (ponto.alvo ? alvos.has(ponto.item.id) : descobertas.has(ponto.item.id)) continue;
                if (ponto.grupo.contains(document.activeElement)) centro.focus();
                ponto.grupo.remove();
                pontos.delete(chave);
            }
            sala();
            listaSuja ||= antes !== JSON.stringify([...alvos.values()]) || descobertas.size !== quantas ||
                dados.descobertas?.length > 0 || Array.isArray(dados.visiveis);
            renderizarLista();
            atualizarAgora();
            abriu = true;
        }

        function sala() {
            const inicio = performance.now();
            const novosAlvos = [...alvos.values()].filter(a => !pontos.has("a" + a.id));
            const novas = [...descobertas.values()].filter(d => !pontos.has("d" + d.id));
            for (const a of alvos.values()) desenharPonto("a" + a.id, a, true, novosAlvos.indexOf(a), novosAlvos.length, inicio);
            for (const d of descobertas.values()) desenharPonto("d" + d.id, d, false, novas.indexOf(d), novas.length, inicio);
            const vazia = alvos.size === 0;
            area.classList.toggle("redeVazia", vazia);
            cena.classList.toggle("redePoucos", descobertas.size === 0);
            verLista.hidden = vazia && lista.hidden;
            controles.hidden = dica.hidden = vazia;
            ajustar();
            montarArestas();
        }

        async function consultar() {
            if (signal.aborted || document.hidden) return;
            if (pedindo) {
                pendente = true;
                return;
            }
            pedindo = true;
            const chamada = api("/rede" + (cursor ? "?desde=" + encodeURIComponent(cursor) : ""));
            try {
                if (abriu) {
                    const dados = await chamada;
                    if (!signal.aborted) atualizar(dados);
                } else {
                    espera.hidden = false;
                    await esqueletoEstudio.aguardar(espera, chamada, {
                        nome: "rede de descobertas",
                        desenhar: () => esqueletoEstudio.repetir(6, () => esqueletoEstudio.caixa(16, 16, 99)),
                        atual: () => !signal.aborted,
                        pronto: dados => {
                            espera.hidden = true;
                            atualizar(dados);
                        },
                        erro: () => {
                            espera.innerHTML = '<button type="button" class="redeTentar">Recarregar Rede</button>';
                            espera.querySelector("button").onclick = consultar;
                        },
                    });
                }
            } catch {
                // A próxima leitura tenta novamente. A última rede válida continua navegável.
            } finally {
                pedindo = false;
                if (pendente) {
                    pendente = false;
                    consultar();
                }
            }
        }

        function eventoLote(lote) {
            const ativos = emConsulta.get(lote.pessoaId) || new Set();
            if (lote.final) ativos.delete(lote.id);
            else ativos.add(lote.id);
            if (ativos.size) emConsulta.set(lote.pessoaId, ativos);
            else emConsulta.delete(lote.pessoaId);
            const ponto = pontos.get("a" + lote.pessoaId);
            if (ponto) {
                ponto.grupo.classList.toggle("consultando", ativos.size > 0 || (ponto.item.consultando && !lote.final));
                ponto.botao.setAttribute("aria-label", nomeAcessivel(ponto));
            }
            listaSuja = true;
            renderizarLista();
            if (lote.final) consultar();
        }

        function acionou(e) {
            if (suprimirClique && e.type === "click") return;
            const alvo = e.target.closest("[data-rede-novo], [data-escolher], [data-ponto]");
            if (!alvo) return;
            if (alvo.matches("[data-rede-novo]")) return abrirNovo();
            if (alvo.dataset.escolher) return escolher(Number(alvo.dataset.escolher));
            const ponto = pontos.get(alvo.dataset.ponto);
            if (ponto) mostrar(ponto, alvo);
        }

        function zoomPara(novo) {
            zoom = limitar(novo, .65, 2.1);
            controles.querySelector('[data-zoom="mais"]').disabled = zoom >= 2.1;
            controles.querySelector('[data-zoom="menos"]').disabled = zoom <= .65;
            agendar();
        }

        function centralizar() {
            for (const p of pontos.values()) p.dx = p.dy = 0;
            zoomPara(1);
        }

        const observarTamanho = new ResizeObserver(ajustar);
        observarTamanho.observe(palco);
        const observarTela = new IntersectionObserver(([e]) => {
            visivel = e.isIntersecting;
            if (visivel) agendar();
            else pararQuadro();
        });
        observarTela.observe(palco);
        reduz.addEventListener("change", () => { pararQuadro(); agendar(); }, { signal });
        celular.addEventListener("change", () => { if (abriu) sala(); }, { signal });
        document.addEventListener("visibilitychange", () => {
            if (document.hidden) pararQuadro();
            else { agendar(); consultar(); }
        }, { signal });
        document.addEventListener("keydown", e => {
            if (e.key !== "/" || e.repeat || e.defaultPrevented || e.ctrlKey || e.metaKey || e.altKey ||
                e.isComposing || document.querySelector("dialog[open], :popover-open")) return;
            const alvo = e.composedPath()[0];
            if (alvo.isContentEditable || alvo.closest("input, textarea, select, [role=textbox]")) return;
            e.preventDefault();
            abrirNovo();
        }, { signal });
        for (const evento of ["estudio:alvo-adicionado", "estudio:alvo-desfeito"]) {
            document.addEventListener(evento, consultar, { signal });
        }
        const pararLotes = observarLotes(eventoLote, { progresso: true });
        const intervalo = setInterval(consultar, 30000);

        area.addEventListener("click", acionou, { signal });
        agora.addEventListener("click", acionou, { signal });
        cena.addEventListener("keydown", e => {
            if (!["Enter", " "].includes(e.key)) return;
            e.preventDefault();
            acionou(e);
        }, { signal });
        cena.addEventListener("focusin", e => {
            const p = pontos.get(e.target.dataset.ponto);
            if (p && (p.x < 15 || p.y < 15 || p.x > largura - 15 || p.y > altura - 15)) centralizar();
        }, { signal });
        verLista.addEventListener("click", e => {
            e.preventDefault();
            lista.hidden = !lista.hidden;
            verLista.textContent = lista.hidden ? "Ver em Lista" : "Fechar Lista";
            verLista.setAttribute("aria-expanded", String(!lista.hidden));
            renderizarLista();
        }, { signal });
        lista.addEventListener("focusout", () => queueMicrotask(renderizarLista), { signal });
        controles.addEventListener("click", e => {
            const lado = e.target.closest("[data-zoom]")?.dataset.zoom;
            if (lado === "centro") centralizar();
            else if (lado) zoomPara(lado === "mais" ? zoom * 1.18 : zoom / 1.18);
        }, { signal });
        cena.addEventListener("wheel", e => {
            if (!alvos.size || e.ctrlKey || celular.matches) return;
            e.preventDefault();
            zoomPara(zoom * Math.exp(-limitar(e.deltaY, -120, 120) * .002));
        }, { passive: false, signal });
        cena.addEventListener("pointerdown", e => {
            if (e.button !== 0 || !e.isPrimary) return;
            suprimirClique = false;
            const ponto = pontos.get(e.target.closest("[data-ponto]")?.dataset.ponto);
            if (ponto) arrasto = { ponto, id: e.pointerId, x: e.clientX, y: e.clientY, dx: ponto.dx, dy: ponto.dy };
        }, { signal });
        cena.addEventListener("pointermove", e => {
            if (arrasto?.id === e.pointerId) {
                const x = e.clientX - arrasto.x, y = e.clientY - arrasto.y;
                if (arrasto.movendo || Math.hypot(x, y) > 5) {
                    if (!arrasto.movendo) cena.setPointerCapture(e.pointerId);
                    arrasto.movendo = true;
                    const { ponto } = arrasto;
                    ponto.dx = limitar(arrasto.dx + x / zoom, 18 - ponto.baseX, largura - 18 - ponto.baseX);
                    ponto.dy = limitar(arrasto.dy + y / zoom, 18 - ponto.baseY, altura - 24 - ponto.baseY);
                    agendar();
                    return;
                }
            }
            if (e.pointerType !== "mouse" || reduz.matches || document.readyState !== "complete" || performance.now() < assentou) return;
            const caixa = cena.getBoundingClientRect();
            mouse = { x: e.clientX - caixa.left, y: e.clientY - caixa.top };
            agendar();
        }, { signal });
        for (const evento of ["pointerup", "pointercancel", "lostpointercapture"]) {
            cena.addEventListener(evento, e => {
                if (arrasto?.id !== e.pointerId) return;
                suprimirClique = !!arrasto.movendo;
                arrasto = null;
                agendar();
            }, { signal });
        }
        cena.addEventListener("pointerleave", () => { mouse = null; agendar(); }, { signal });

        ajustar();
        consultar();
        return () => {
            vida.abort();
            observarTamanho.disconnect();
            observarTela.disconnect();
            pararQuadro();
            clearInterval(intervalo);
            pararLotes();
        };
    }

    return { montagem, ligar };
})();
