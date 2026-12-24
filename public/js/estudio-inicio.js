"use strict";

// O Início do Estúdio (24/12/2026): a busca, doze atalhos e o que retomar, sem rolar a página.
// Cada atalho abre o que já existe: as gavetas de consulta, do cartório, da Checagem e do Acompanhar.
// Enquanto se digita, a busca reconhece o tipo, acende os atalhos que servem e as partículas da faixa seguem junto.
// Os atalhos com órgão mostram os logos oficiais (até três, do servidor); acender é o logo ganhar cor.
window.estudioInicio = (() => {
    // Lucide, em um traço só por ícone.
    const desenhos = {
        localizar: "M20 10c0 5-5.5 10.2-7.4 11.8a1 1 0 0 1-1.2 0C9.5 20.2 4 15 4 10a8 8 0 0 1 16 0M15 10a3 3 0 1 1-6 0 3 3 0 0 1 6 0",
        bens: "M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8M3 10a2 2 0 0 1 .7-1.5l7-6a2 2 0 0 1 2.6 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z",
        dividas: "M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4",
        vinculos: "M16 16h6v6h-6zM2 16h6v6H2zM9 2h6v6H9zM5 16v-3a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v3M12 12V8",
        processos: "m16 16 3-8 3 8c-.9.7-1.9 1-3 1s-2.1-.3-3-1ZM2 16l3-8 3 8c-.9.7-1.9 1-3 1s-2.1-.3-3-1ZM7 21h10M12 3v18M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2",
        certidoes: "M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M9 15l2 2 4-4",
        rural: "M14.1 5.6a2 2 0 0 0 1.8 0l3.7-1.9A1 1 0 0 1 21 4.6v12.8a1 1 0 0 1-.6.9l-4.5 2.3a2 2 0 0 1-1.8 0l-4.2-2.1a2 2 0 0 0-1.8 0l-3.7 1.8A1 1 0 0 1 3 19.4V6.6a1 1 0 0 1 .6-.9l4.5-2.3a2 2 0 0 1 1.8 0ZM15 5.8v15M9 3.2v15",
        previa: "M19 11a8 8 0 1 1-16 0 8 8 0 0 1 16 0m2 10-4.3-4.3",
        matricula: "M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H19a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H6.5a1 1 0 0 1 0-5H20M8 11h8M8 7h6",
        checagem: "M20 13c0 5-3.5 7.5-7.7 9a1 1 0 0 1-.6 0C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.2-2.7a1.2 1.2 0 0 1 1.6 0C14.5 3.8 17 5 19 5a1 1 0 0 1 1 1ZM9 12l2 2 4-4",
        acompanhar: "M2.1 12.3a1 1 0 0 1 0-.7 10.8 10.8 0 0 1 19.8 0 1 1 0 0 1 0 .7 10.8 10.8 0 0 1-19.8 0M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0",
        novo: "M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.7-.9l-.8-1.2A2 2 0 0 0 7.9 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z",
        mudou: "M10.3 21a2 2 0 0 0 3.4 0M3.3 15.3A1 1 0 0 0 4 17h16a1 1 0 0 0 .7-1.7C19.4 14 18 12.5 18 8A6 6 0 0 0 6 8c0 4.5-1.4 6-2.7 7.3",
    };
    const MONITORAMENTO = "/app/monitoramento?estudio=1";
    // [chave, nome, destino, nome no celular]. Os sete primeiros são as famílias de consultasAvulsas.
    const atalhos = [
        ["localizar", "Localizar", "goal:0"], ["bens", "Buscar Bens", "goal:1"], ["dividas", "Ver Dívidas", "goal:2"],
        ["vinculos", "Ver Vínculos", "goal:3"], ["processos", "Processos", "goal:4"], ["certidoes", "Certidões", "goal:5"],
        ["rural", "Ver Imóvel Rural", "goal:6", "Imóvel Rural"], ["previa", "Pesquisa Prévia", "fees:0", "Pesquisa"],
        ["matricula", "Ver Matrícula", "fees:1", "Matrícula"],
        ["checagem", "Checar Empresa", "/app/relatorios/historico?estudio=1#checagem", "Checagem"],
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
    let particulas = null;
    const NO_CELULAR = 8;
    const LIVRES = ["acompanhar", "novo"];
    const celular = matchMedia("(max-width: 760px)");
    const placeholder = () => celular.matches ? "Nome, CPF ou CNPJ" : "Nome, CPF, CNPJ, Placa ou Telefone";
    const nomes = (nome, curto = nome) => curto === nome ? nome
        : `<span class="inicioLongo">${nome}</span><span class="inicioCurto">${curto}</span>`;

    function atalho([chave, nome, destino, curto], icon, i) {
        const corpo = `<span class="inicioIcone">${icon(chave, desenhos)}</span>
            <span class="inicioNome"><b>${nomes(nome, curto)}</b><span class="inicioDica">${PADRAO[i]}</span></span>
            <span class="inicioSelo" data-selo="${chave}">${LIVRES.includes(chave) ? '<span class="inicioLivre">Sem Custo para Abrir</span>' : ""}</span>`;
        if (destino.startsWith("/")) return `<a class="inicioAtalho" href="${destino}" data-atalho="${chave}">${corpo}</a>`;
        const familia = destino.startsWith("goal:") ? ` data-goal="${chave}"` : "";
        return `<button type="button" class="inicioAtalho" data-act="${destino}" data-atalho="${chave}"${familia}>${corpo}</button>`;
    }

    function montagem({ icon, field }) {
        return `<section class="inicioFaixa"><div class="inicioFaixaCorpo">
            <h1>Quem Você Quer Investigar?</h1>
            <div class="inicioPalco" data-tema="escuro"><canvas role="img" aria-label="As partículas mostram o que você digita, o tipo reconhecido e o que dá para descobrir"></canvas></div>
            <form id="quick">${field(placeholder(), "target", '<button class="primary">Investigar</button>', "Nome, CPF, CNPJ, Placa ou Telefone")}</form>
            <div class="inicioSob">
                <nav class="inicioVoltar" data-voltar aria-label="Voltar a um caso" hidden></nav>
                <p class="inicioLeitura" data-leitura aria-live="polite" hidden><span class="inicioChip"></span><span class="inicioConta"></span></p>
            </div>
        </div></section>
        <div class="inicioCorpo">
            <div class="goals inicioAtalhos">${atalhos.map((a, i) => atalho(a, icon, i)).join("")}</div>
            <button type="button" class="inicioMais" data-mais aria-expanded="false">Ver Mais ${atalhos.length - NO_CELULAR} Atalhos</button>
            <div class="inicioListas">
                <section class="inicioBloco inicioContinuar"><header><h2>Continuar de Onde Parou</h2><a href="#casos">Ver Todos os Casos</a></header>
                    <div class="inicioLinhas" id="recent" aria-live="polite"></div></section>
                <section class="inicioBloco inicioMudou"><header><h2>O Que Mudou</h2><a href="${MONITORAMENTO}">${nomes("Ver Acompanhamentos", "Ver Tudo")}</a></header>
                    <div class="inicioLinhas" data-mudou aria-live="polite"></div></section>
            </div>
        </div>`;
    }

    function ligar({ area, api, esc, icon, avatar, identidade, nome }) {
        const $ = s => area.querySelector(s);
        const casos = $("#recent"), mudou = $("[data-mudou]"), voltar = $("[data-voltar]"), mais = $("[data-mais]");
        const linha = (href, inicio, titulo, detalhe, fim, rotulo) => `<a class="inicioLinha" href="${esc(href)}"${rotulo ? ` aria-label="${esc(rotulo)}"` : ""}>${inicio}
            <span class="inicioTexto"><b title="${esc(titulo)}">${esc(titulo)}</b><span title="${esc(detalhe)}">${esc(detalhe)}</span></span>
            <span class="inicioEstado">${esc(fim)}</span></a>`;
        const cinza = chave => `<span class="inicioQ">${icon(chave, desenhos)}</span>`;
        // Um só ouvinte: cada Início novo troca o anterior.
        celular.onchange = () => {
            $("#target")?.setAttribute("placeholder", placeholder());
            if ($("#target")) ler();
        };
        mais.onclick = () => {
            $(".inicioAtalhos").classList.add("inicioTodos");
            mais.setAttribute("aria-expanded", "true");
            mais.hidden = true;
            $(".inicioAtalhos > :nth-child(" + (NO_CELULAR + 1) + ")")?.focus();
        };
        // Os casos que o Início já leu: um CPF ou CNPJ que está num deles é reconhecido sem nova chamada.
        let conhecidos = [];
        const alvo = $("#target"), botao = $("#quick .primary"), leitura = $("[data-leitura]");
        particulas?.parar();
        particulas = window.EstudioParticulas?.montar($(".inicioPalco canvas")) || null;
        const meu = particulas;
        // Saiu do Início: o canvas some da página e o motor para.
        const vigia = new MutationObserver(() => {
            if (area.querySelector(".inicioPalco canvas")) return;
            vigia.disconnect();
            meu?.parar();
            if (particulas === meu) particulas = null;
        });
        vigia.observe(area, { childList: true });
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
            particulas?.sinal(!q ? { modo: "idle" } : caso ? { modo: "achou", tipo, nome: identidade(caso)[0] }
                : t ? { modo: "tipo", tipo } : { modo: "digitando", texto: q });
        }
        alvo.addEventListener("input", ler);
        alvo.addEventListener("search", ler);
        function contarMais() {
            const ocultos = [...area.querySelectorAll(".inicioAtalho")].slice(NO_CELULAR).filter(a => !a.hidden).length;
            mais.textContent = "Ver Mais " + ocultos + (ocultos === 1 ? " Atalho" : " Atalhos");
            mais.hidden = ocultos === 0 || mais.getAttribute("aria-expanded") === "true";
        }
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
                if (chave === "checagem" && !fonte) selo.closest(".inicioAtalho").hidden = true;
                selo.innerHTML = (fonte && window.seloFonteEstudio(fonte, { periodo: false })) || '<span class="inicioLivre">Ver Opções</span>';
            }
            contarMais();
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
                const linhas = repetir(3, () => vazia(`${caixa(32, 32, 10)}<span class="inicioTexto">${barra("62%")}${barra("44%")}</span>${barra(72)}`, "inicioLinha"));
                casos.innerHTML = mudou.innerHTML = linhas;
                for (const selo of area.querySelectorAll("[data-selo]"))
                    if (!LIVRES.includes(selo.dataset.selo)) selo.innerHTML = caixa(112, 28, 999);
            },
            pronto: preencher,
            erro(e) {
                for (const selo of area.querySelectorAll("[data-selo]")) if (!LIVRES.includes(selo.dataset.selo)) selo.innerHTML = "";
                // O aviso ocupa o lugar das duas listas, também no celular.
                $(".inicioListas").innerHTML = `<div class="inicioErro" role="alert"><span>${esc(e.message)}</span>
                    <button type="button" data-act="retry" class="link">Tentar Novamente</button></div>`;
            },
        });
    }

    return { montagem, ligar };
})();
