"use strict";

// O Início do Estúdio (24/12/2026): a busca, doze atalhos e o que retomar, sem rolar a página.
// No celular ficam só a busca e os atalhos.
// Cada atalho abre o que já existe: as gavetas de consulta, do cartório, da Checagem e do Acompanhar.
// Enquanto se digita, a busca reconhece o tipo e acende os atalhos que servem.
// Os atalhos com órgão mostram os logos oficiais (até três, do servidor); acender é o logo ganhar cor.
window.estudioInicio = (() => {
    const MONITORAMENTO = "/app/monitoramento?estudio=1";
    // [chave, nome, destino, nome no celular]. Os sete primeiros são as famílias de consultasAvulsas.
    const atalhos = [
        ["localizar", "Localizar", "goal:0"], ["bens", "Buscar Bens", "goal:1"], ["dividas", "Ver Dívidas", "goal:2"],
        ["vinculos", "Ver Vínculos", "goal:3"], ["processos", "Processos", "goal:4"], ["certidoes", "Certidões", "goal:5"],
        ["rural", "Ver Imóvel Rural", "goal:6", "Imóvel Rural"], ["previa", "Pesquisa Prévia", "fees:0", "Pesquisa"],
        ["matricula", "Ver Matrícula", "fees:1", "Matrícula"],
        ["checagem", "KYC e KYB", "/app/relatorios/historico?estudio=1#checagem"],
        ["acompanhar", "Acompanhar", MONITORAMENTO + "#acompanhar"], ["novo", "Novo Caso", "new"],
    ];
    // A dica de cada atalho, na ordem da lista acima.
    const PADRAO = ["Endereços e Telefones", "Imóveis e Veículos", "Protestos e PGFN", "Sócios e Parentes", "38 Tribunais",
        "Federal e Estadual", "CAR e SIGEF", "Imóveis no Registro", "Imagem do Registro", "Pronta em 5 Min", "Aviso Quando Mudar",
        "Junte Tudo num Lugar"];
    // Por tipo reconhecido: o chip, para quem servem, o botão e a dica de cada atalho que acende (pelo índice).
    const TIPOS = {
        cpf: { rot: "CPF Válido", alvo: "Pessoa", botao: "Investigar Pessoa", acesos: { 0: "Endereços e Telefones", 1: "Imóveis e Veículos",
            2: "Protestos e PGFN", 3: "Empresas e Parentes", 4: "38 Tribunais", 5: "Federal e Estadual", 6: "Imóveis no SIGEF",
            7: "Imóveis no Registro", 10: "Aviso Quando Mudar", 11: "Guardar Esta Pessoa" } },
        cnpj: { rot: "CNPJ Válido", alvo: "Empresa", botao: "Investigar Empresa", acesos: { 0: "Endereço e Telefone", 1: "Imóveis da Empresa",
            2: "Protestos e PGFN", 3: "Sócios e Empresas", 4: "38 Tribunais", 5: "Federal e Estadual", 7: "Imóveis no Registro",
            9: "Pronta em 5 Min", 10: "Aviso Quando Mudar", 11: "Guardar Esta Empresa" } },
        imovel: { rot: "Matrícula Reconhecida", alvo: "Imóvel", botao: "Investigar Imóvel", acesos: { 6: "CAR e SIGEF", 8: "Imagem do Registro",
            10: "Aviso Quando Mudar", 11: "Guardar Este Imóvel" } },
        placa: { rot: "Placa Reconhecida", alvo: "Veículo", botao: "Investigar Veículo", acesos: { 1: "Veículo e Dono", 2: "Débitos do Veículo",
            11: "Guardar Este Veículo" } },
        telefone: { rot: "Telefone Reconhecido", alvo: "Telefone", botao: "Investigar Telefone", acesos: { 0: "Titular e Endereços",
            11: "Guardar Este Número" } },
        nome: { rot: "Busca por Nome", conta: "Primeiro Achamos o CPF", botao: "Achar Esta Pessoa", acesos: { 0: "Endereços e Telefones",
            3: "Empresas e Parentes", 4: "Processos pelo Nome", 11: "Guardar Esta Pessoa" } },
    };
    // Dígito verificador do CPF e do CNPJ, também o alfanumérico (cada caractere vale o código menos 48).
    const digito = (valores, pesos) => {
        const r = valores.reduce((s, v, i) => s + v * pesos[i], 0) % 11;
        return r < 2 ? 0 : 11 - r;
    };
    const cpfValido = d => !/^(\d)\1{10}$/.test(d) && [9, 10].every(n =>
        digito([...d.slice(0, n)].map(Number), Array.from({ length: n }, (_, i) => n + 1 - i)) === Number(d[n]));
    const PESOS_CNPJ = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    const cnpjValido = c => !/^(\d)\1{13}$/.test(c) && [12, 13].every(n =>
        digito([...c.slice(0, n)].map(ch => ch.charCodeAt(0) - 48), PESOS_CNPJ.slice(13 - n)) === Number(c[n]));
    const compacto = v => String(v || "").replace(/[^0-9a-z]/gi, "").toUpperCase();
    function tipoDe(q) {
        const d = q.replace(/\D/g, ""), c = compacto(q), letras = /[a-z]/i.test(q);
        if (/^[A-Z]{3}\d[A-Z0-9]\d{2}$/.test(c) && c.length === q.replace(/[\s-]/g, "").length) return "placa";
        if (/^[A-Z0-9]{12}\d{2}$/.test(c) && cnpjValido(c) && (!letras || /^[\w./-]+$/.test(q))) return "cnpj";
        if (!letras && d.length === 11 && cpfValido(d)) return "cpf";
        if (!letras && (/^\+|\(/.test(q) || d.length === 10 || (d.length === 11 && d[2] === "9") || (/^55/.test(d) && d.length > 11 && d.length < 14))) return "telefone";
        if (/matr[ií]|\bcnm\b|^(rua|av|avenida|alameda|travessa|estrada|rodovia|pra[cç]a)\b/i.test(q)) return "imovel";
        if (/^[a-zà-öø-ÿ' ]{3,}$/i.test(q)) return "nome";
        return null;
    }
    const CHECK = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';
    const LIVRES = ["acompanhar", "novo"];
    const celular = matchMedia("(max-width: 760px)");
    const placeholder = () => celular.matches ? "Nome, CPF ou CNPJ" : "Nome, CPF, CNPJ, Placa ou Telefone";
    const nomes = (nome, curto = nome) => curto === nome ? nome
        : `<span class="inicioLongo">${nome}</span><span class="inicioCurto">${curto}</span>`;

    function atalho([chave, nome, destino, curto], icon, i) {
        const corpo = `<span class="inicioIcone">${icon(chave)}</span>
            <span class="inicioNome"><b>${nomes(nome, curto)}</b><span class="inicioDica">${PADRAO[i]}</span></span>
            <span class="inicioSelo" data-selo="${chave}">${LIVRES.includes(chave) ? '<span class="inicioLivre">Sem Custo para Abrir</span>' : ""}</span>`;
        if (destino.startsWith("/")) return `<a class="inicioAtalho" href="${destino}" data-atalho="${chave}">${corpo}</a>`;
        const familia = destino.startsWith("goal:") ? ` data-goal="${chave}"` : "";
        return `<button type="button" class="inicioAtalho" data-act="${destino}" data-atalho="${chave}"${familia}>${corpo}</button>`;
    }

    function montagem({ icon, field }) {
        return `<section class="inicioFaixa"><div class="inicioFaixaCorpo">
            <h1>Quem Você Quer Investigar?</h1>
            <form id="quick">${field(placeholder(), "target", '<button class="odBotao principal">Investigar</button>', "Nome, CPF, CNPJ, Placa ou Telefone", "field campoGrande")}</form>
            <div class="inicioSob">
                <nav class="inicioVoltar" data-voltar aria-label="Voltar a um caso" hidden></nav>
                <p class="inicioLeitura" data-leitura aria-live="polite" hidden><span class="inicioChip"></span><span class="inicioConta"></span></p>
            </div>
        </div></section>
        <div class="inicioCorpo">
            <div class="goals inicioAtalhos">${atalhos.map((a, i) => atalho(a, icon, i)).join("")}</div>
            <div class="inicioListas">
                <section class="inicioBloco inicioContinuar"><header><h2>Continuar de Onde Parou</h2><a href="#casos">Ver Todos os Casos</a></header>
                    <div class="inicioLinhas" id="recent" aria-live="polite"></div></section>
                <section class="inicioBloco inicioMudou"><header><h2>O Que Mudou</h2><a href="${MONITORAMENTO}">Ver Acompanhamentos</a></header>
                    <div class="inicioLinhas" data-mudou aria-live="polite"></div></section>
            </div>
        </div>`;
    }

    function ligar({ area, api, esc, icon, avatar, identidade, nome }) {
        const $ = s => area.querySelector(s);
        const casos = $("#recent"), mudou = $("[data-mudou]"), voltar = $("[data-voltar]");
        const linha = (href, inicio, titulo, detalhe, fim, rotulo) => `<a class="inicioLinha" href="${esc(href)}"${rotulo ? ` aria-label="${esc(rotulo)}"` : ""}>${inicio}
            <span class="inicioTexto"><b title="${esc(titulo)}">${esc(titulo)}</b><span title="${esc(detalhe)}">${esc(detalhe)}</span></span>
            <span class="inicioEstado">${esc(fim)}</span></a>`;
        const cinza = chave => `<span class="inicioQ">${icon(chave)}</span>`;
        // Um só ouvinte: cada Início novo troca o anterior.
        celular.onchange = () => {
            $("#target")?.setAttribute("placeholder", placeholder());
            if ($("#target")) ler();
        };
        // Os casos que o Início já leu: um CPF ou CNPJ que está num deles é reconhecido sem nova chamada.
        let conhecidos = [];
        const alvo = $("#target"), botao = $("#quick .odBotao.principal"), leitura = $("[data-leitura]");
        function ler() {
            const q = alvo.value.trim(), tipo = q ? tipoDe(q) : null, t = TIPOS[tipo];
            const caso = ["cpf", "cnpj"].includes(tipo) ? conhecidos.find(c => compacto(c.alvo_documento) === compacto(q)) : null;
            let acesos = 0;
            area.querySelectorAll(".inicioAtalho").forEach((el, i) => {
                const dica = t?.acesos[i];
                el.classList.toggle("inicioAceso", !!dica);
                el.classList.toggle("inicioApagado", !!t && !dica);
                el.querySelector(".inicioDica").textContent = dica || PADRAO[i];
                if (dica && !el.hidden) acesos++;
            });
            // No celular o botão fica curto: o chip já diz o tipo.
            botao.textContent = (!celular.matches && t?.botao) || "Investigar";
            voltar.hidden = !!q || !voltar.childElementCount;
            leitura.hidden = !q;
            leitura.classList.toggle("inicioEspera", !t);
            const [chip, conta] = leitura.children;
            if (caso) {
                chip.innerHTML = CHECK + `<span>${esc(identidade(caso)[0])}</span>`;
                conta.textContent = "Já Está no Seu Caso " + nome(String(caso.nome || "").replace(/^caso\s+/i, "") || String(caso.id));
            } else if (t) {
                chip.innerHTML = CHECK + `<span>${t.rot === "Matrícula Reconhecida" && !/matr|cnm/i.test(q) ? "Endereço Reconhecido" : t.rot}</span>`;
                conta.textContent = t.conta || `${acesos} ${acesos === 1 ? "Atalho Serve" : "Atalhos Servem"} para ${t.alvo}`;
            } else {
                chip.textContent = "Continue Digitando";
                conta.textContent = "Um CPF, CNPJ, Nome ou Matrícula";
            }
        }
        alvo.addEventListener("input", ler);
        alvo.addEventListener("search", ler);
        // Círculos brancos com o logo do órgão. Sem órgão (só bureau, ou nada a consultar), fica o ícone.
        const logos = marcas => `<span class="inicioLogos">${marcas.map(m => `<img src="${esc(m.logo)}" alt="" title="${esc(m.nome)}"
            width="30" height="30" decoding="async"${m.fundo ? ` style="background:${esc(m.fundo)}"` : ""}>`).join("")}</span>`;
        function preencher({ casos: lista, voltar: abertos, mudancas, atalhos: consumo, logos: orgaos = {} }) {
            for (const el of area.querySelectorAll(".inicioAtalho")) {
                const marcas = orgaos[el.dataset.atalho];
                if (marcas?.length) el.querySelector(".inicioIcone, .inicioLogos").outerHTML = logos(marcas);
            }
            for (const selo of area.querySelectorAll("[data-selo]")) {
                const chave = selo.dataset.selo;
                if (LIVRES.includes(chave)) continue;
                const fonte = consumo[chave];
                const item = selo.closest(".inicioAtalho");
                // Categoria nunca fica fechada: ela abre outras consultas além da fonte do selo.
                const fechada = fonte?.estado === "restrita";
                if (fontePausada(fonte?.estado) && !item.dataset.goal) {
                    item.dataset.pausada = "";
                    selo.innerHTML = seloPausada();
                    continue;
                }
                if (fechada && !item.dataset.goal) {
                    // O atalho segue clicável: a gaveta explica a consulta e como abrir.
                    item.dataset.fechada = fonte.estado;
                    item.onclick = e => {
                        e.preventDefault();
                        e.stopPropagation();
                        window.conhecerConsulta(chave, fonte, { origem: item });
                    };
                    selo.innerHTML = `<span class="odChip neutro" role="img" aria-label="Restrita">${window.iconeEstudio("cadeado")}<span>Restrita</span></span>`;
                    continue;
                }
                selo.innerHTML = (fonte && !fechada && !fontePausada(fonte.estado) && window.seloFonteEstudio(fonte, { periodo: false })) || '<span class="inicioLivre">Ver Opções</span>';
            }
            conhecidos = [...lista, ...abertos];
            voltar.innerHTML = abertos.length ? '<span class="inicioRotulo">Voltar a</span>' + abertos.map(c => {
                const [titulo] = identidade(c);
                return `<a class="inicioPilula" href="#resumo/${Number(c.id)}" title="${esc(titulo)}">${avatar(c)}<span>${esc(titulo)}</span></a>`;
            }).join("") + '<a class="inicioPilula inicioVerCasos" href="#casos">Ver Casos</a>' : "";
            ler();
            casos.innerHTML = lista.map(c => {
                const [titulo, detalhe] = identidade(c);
                return linha("#resumo/" + Number(c.id), avatar(c), titulo, detalhe, c.estado, "Abrir caso " + titulo);
            }).join("") || linha("#casos", cinza("novo"), "Nenhum Caso Ainda", "Investigue um nome ou documento para abrir o primeiro.", "");
            mudou.innerHTML = mudancas.map(m => linha(MONITORAMENTO + "#mudanca/" + m.id, cinza("mudou"), nome(m.nome), m.titulo, m.quando)).join("")
                || linha(MONITORAMENTO + "#acompanhar", cinza("acompanhar"), "Nada Novo por Enquanto", "Acompanhe uma pessoa ou empresa.", "");
        }
        const { aguardar, barra, caixa, linha: vazia, repetir } = esqueletoEstudio;
        return aguardar(area.querySelector(".inicioCorpo"), api("/inicio"), {
            nome: "Início",
            desenhar() {
                const linhas = repetir(3, () => vazia(`${caixa(40, 40, 10)}<span class="inicioTexto">${barra("62%")}${barra("44%")}</span>${barra(72)}`, "inicioLinha"));
                casos.innerHTML = mudou.innerHTML = linhas;
                for (const selo of area.querySelectorAll("[data-selo]"))
                    if (!LIVRES.includes(selo.dataset.selo)) selo.innerHTML = caixa(112, 28, 999);
            },
            pronto: preencher,
            erro(e) {
                for (const selo of area.querySelectorAll("[data-selo]")) if (!LIVRES.includes(selo.dataset.selo)) selo.innerHTML = "";
                // O aviso ocupa o lugar das duas listas, também no celular.
                $(".inicioListas").innerHTML = `<div class="inicioErro" role="alert"><span>${esc(e.message)}</span>
                    <button type="button" data-act="retry" class="odLink">Tentar de Novo</button></div>`;
            },
        });
    }

    return { montagem, ligar };
})();
