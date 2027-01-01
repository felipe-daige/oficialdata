(() => {
    "use strict";

    // A janela aberta trava a rolagem e a barra some. Saber antes que ela existia guarda o lugar dela.
    const raiz = document.documentElement;
    new ResizeObserver(() => {
        if (getComputedStyle(raiz).overflowY !== "hidden")
            raiz.style.setProperty("--com-barra", window.innerWidth > raiz.clientWidth ? "stable" : "auto");
    }).observe(raiz);

    const escaparAcesso = texto => String(texto ?? "").replace(/[&<>"']/g,
        c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
    window.iconeWhatsapp = `<svg class="zapFino" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.5a9.5 9.5 0 0 0-8.2 14.3L2.6 21.4l4.7-1.2A9.5 9.5 0 1 0 12 2.5Z"/><path d="M8.74 6.86h.55c.28 0 .46.1.61.47l1.04 2.43c.1.26.08.45-.1.69l-.84 1.03c-.15.17-.17.3-.06.49a7.3 7.3 0 0 0 3.89 3.31c.2.07.35.05.48-.13l1.1-1.36c.17-.22.36-.25.63-.13l2.23 1.07c.32.16.4.25.39.48-.03 1.51-.8 2.33-2.35 2.74-1.48.37-4.18-.85-5.86-2.28-1.61-1.38-3.55-3.88-3.55-5.81 0-1.17.52-2.08 1.17-2.71.19-.19.42-.29.67-.29Z"/></svg>`;
    window.acessoRestrito = (oferta, nome = oferta?.nome) => {
        if (oferta?.estado !== "restrita" || !oferta.pedir_acesso_url) return "";
        return `<span class="odAcessoRestrito">
          <span class="odChip neutro">${window.iconeEstudio("cadeado")}Restrita</span>
          <a class="odBotao" href="${escaparAcesso(oferta.pedir_acesso_url)}" target="_blank" rel="noopener"
             aria-label="Pedir Acesso a ${escaparAcesso(nome)}">${window.iconeWhatsapp}<span>Pedir<i> Acesso</i></span></a>
        </span>`;
    };

    // O que cada consulta fechada entrega: [título, ícone, frase, o que vem]. Quem ainda não tem acesso lê antes de pedir.
    const ofertas = {
        checagem: ["KYC e KYB", "integridade", "KYC é conhecer o cliente. KYB é conhecer a empresa. Veja se ela é confiável antes de fechar negócio, por um CNPJ ou uma lista.",
            [["cadastro", "Cadastro na Receita Federal"], ["dividas", "Dívida Ativa da União"], ["cobrancas", "Cobranças e Negativações"],
                ["trabalhista", "Débito Trabalhista"], ["processos", "Processos nos Tribunais"]]],
        conhecer_empresa: ["Conhecer Empresa", "PJ", "Um relatório pronto que responde se a empresa é confiável.",
            [["cadastro", "Cadastro na Receita Federal"], ["certidoes", "Certidões"], ["processos", "Processos"], ["integridade", "Restrições"]]],
        conhecer_pessoa: ["Conhecer Pessoa", "PF", "Um relatório pronto que responde se dá para confiar na pessoa.",
            [["identidade", "Cadastro"], ["certidoes", "Certidões"], ["processos", "Processos"], ["integridade", "Restrições"]]],
        matricula: ["Ver Matrícula", "matricula", "A matrícula conta a história do imóvel no cartório. Você recebe a imagem do registro.",
            [["identidade", "Quem É o Dono"], ["dividas", "Hipoteca e Financiamento"], ["processos", "Penhora e Bloqueio"], ["vinculos", "Compras e Vendas Anteriores"]]],
        previa: ["Pesquisa Prévia", "bens", "Ache os imóveis ligados a um CPF ou CNPJ no Estado que você escolher.",
            [["matricula", "Número das Matrículas"], ["localizar", "Cartório de Cada Imóvel"]]],
    };
    // A gaveta da consulta fechada. Restrita pede acesso pelo WhatsApp; a de cartório abre com o primeiro depósito.
    window.conhecerConsulta = (chave, oferta, { gaveta = window.EstudioGaveta, origem } = {}) => {
        const [titulo, selo, frase, itens] = ofertas[chave];
        const deposito = oferta.estado === "deposito";
        const titular = document.body.dataset.titular !== "0";
        const molde = document.createElement("template");
        molde.innerHTML = `<div class="passo ofertaConsulta"><p>${frase}</p>
            <h3>O Que Você Recebe</h3>
            <ul>${itens.map(([icone, texto]) => `<li>${categoriasEstudio.icone(icone)}<span>${texto}</span></li>`).join("")}</ul>
            <div class="ofertaFechada">${window.iconeEstudio("cadeado")}<span><b>${deposito ? "Abre com o Primeiro Depósito" : "Consulta Restrita"}</b>
                <span>${deposito ? "O cartório cobra na hora e não devolve. Por isso, saldo de cortesia não paga este pedido."
                    : "Fale com a nossa equipe para liberar na sua conta."}</span></span></div></div>
            ${!deposito ? `<a class="agir zap" href="${escaparAcesso(oferta.pedir_acesso_url)}" target="_blank" rel="noopener"
                aria-label="Pedir Acesso a ${titulo}">${window.iconeWhatsapp}<span>Pedir Acesso</span></a>`
                : titular ? '<a class="odBotao principal grande" href="/app/investigacao/estudio#conta/saldo/depositar">Fazer um Depósito</a>'
                    : '<p class="ofertaMembro">Peça ao titular da conta para depositar.</p>'}`;
        const [corpo, pe] = molde.content.children;
        gaveta.abrir({ titulo, selo, apoio: deposito ? "Cartório" : "Restrita", tamanho: "menor", corpo, pe, origem });
    };
    // Cartões do servidor: <button data-consulta-fechada="checagem" data-acesso="link do WhatsApp">.
    document.addEventListener("click", e => {
        const gatilho = e.target.closest("[data-consulta-fechada]");
        if (gatilho) window.conhecerConsulta(gatilho.dataset.consultaFechada, { pedir_acesso_url: gatilho.dataset.acesso }, { origem: gatilho });
    });

    const iconesAviso = {
        feito: "m5 12.5 4.5 4.5L19 7.5",
        falhou: "M12 7.5v5.5M12 16.5h.01M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Z",
        andamento: "M12 7v5l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z",
    };
    let timerAviso, avisoAtual;
    window.avisoEstudio = (mensagem, { estado = "feito", desfazer, acao, tentar, origem } = {}) => {
        const aviso = avisoAtual ??= document.getElementById("toast");
        if (!aviso) return;
        clearTimeout(timerAviso);
        aviso.className = "odAviso";
        aviso.dataset.estado = estado;
        aviso.setAttribute("role", estado === "falhou" ? "alert" : "status");
        aviso.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${iconesAviso[estado]}"/></svg><span></span>`;
        const texto = aviso.querySelector("span");
        texto.textContent = mensagem;
        const fechar = () => {
            if (aviso.querySelector("span") !== texto) return;
            clearTimeout(timerAviso);
            if (aviso.matches(":popover-open")) aviso.hidePopover();
            aviso.hidden = true;
        };
        function botao(rotulo, executar) {
            const b = document.createElement("button");
            b.type = "button";
            b.textContent = rotulo;
            b.onclick = () => { fechar(); executar?.(); };
            aviso.append(b);
        }
        if (desfazer) botao("Desfazer", desfazer);
        if (acao) botao(acao.rotulo, acao.executar);
        if (estado === "falhou") {
            if (tentar) {
                botao("Tentar de Novo", tentar);
                botao("Fechar");
                const fecharAviso = aviso.lastElementChild;
                fecharAviso.className = "odAvisoFechar";
                fecharAviso.setAttribute("aria-label", "Fechar");
                fecharAviso.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>';
            } else botao("Fechar");
        }
        const dialogos = document.querySelectorAll("dialog:modal");
        const modal = origem?.closest("dialog:modal") || dialogos[dialogos.length - 1];
        if (aviso.matches(":popover-open")) aviso.hidePopover();
        if (modal && aviso.showPopover) {
            if (aviso.parentElement !== modal) {
                modal.append(aviso);
                aviso.popover = "manual";
                modal.addEventListener("close", () => {
                    if (aviso.parentElement !== modal) return;
                    aviso.removeAttribute("popover");
                    document.body.append(aviso);
                }, { once: true });
            }
        } else {
            aviso.removeAttribute("popover");
            if (aviso.parentElement !== document.body) document.body.append(aviso);
        }
        aviso.hidden = false;
        if (modal && aviso.showPopover) aviso.showPopover();
        if (estado === "feito") timerAviso = setTimeout(fechar, desfazer ? 7000 : 5000);
    };

    // A folha pode ser criada após a navegação para a tela. Só o puxador
    // captura o gesto, preservando a rolagem da lista de ações.
    document.addEventListener("pointerdown", evento => {
        const titulo = evento.target.closest(".odAcoes[open] header");
        if (evento.target.closest("button") || !titulo || !evento.isPrimary || evento.button !== 0) return;
        const folha = titulo.parentElement;
        const inicio = evento.clientY;
        titulo.setPointerCapture(evento.pointerId);
        function mover(e) {
            if (e.pointerId !== evento.pointerId) return;
            folha.style.translate = "0 " + Math.max(0, e.clientY - inicio) + "px";
        }
        function terminar(e) {
            if (e.pointerId !== evento.pointerId) return;
            titulo.removeEventListener("pointermove", mover);
            titulo.removeEventListener("pointerup", terminar);
            titulo.removeEventListener("lostpointercapture", terminar);
            folha.style.removeProperty("translate");
            if (e.type === "pointerup" && e.clientY - inicio >= 48) folha.closest("details").open = false;
        }
        titulo.addEventListener("pointermove", mover);
        titulo.addEventListener("pointerup", terminar);
        titulo.addEventListener("lostpointercapture", terminar);
    });

    const paths = {
        pause: "M8 5h2v14H8zM14 5h2v14h-2z",
        play: "M7 4v16l13-8Z",
        upload: "M12 16V3m-5 5 5-5 5 5M4 16v4h16v-4",
        folder:'M2 6q0-2 2-2h6l2 3h8q2 0 2 2v9q0 2-2 2H4q-2 0-2-2ZM2 10h20',
        users:'M15 21v-2a6 5 0 0 0-12 0v2M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0M17 4q6 3 0 7m1 4q4 1 4 6',
        moon:'M21 13A9 9 0 0 1 11 3a9.1 9.1 0 1 0 10 10Z',
        flag:'M5 22V4q4-2 8 0t7 0v10q-3 2-7 0t-8 0',
        note: "M13 5H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8M9 15l4-1L22 5l-3-3-9 9-1 4Z",
        pin: "M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0ZM15 10a3 3 0 1 1-6 0 3 3 0 1 1 6 0",
        wallet: "M4 7l14-4v4M4 7h16v13H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2ZM20 11h-5a2.5 2.5 0 1 0 0 5h5",
        certificate:
            "M13 21H4V3h14v7M8 8h6M8 12h3M21 15a4 4 0 1 1-8 0 4 4 0 1 1 8 0ZM15 19l-1 3 3-1 3 1-1-3",
        calendar:
            "M5 5h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2M3 10h18M8 3v4m8-4v4M8 14h2m4 0h2m-8 3h2",
        list: "M8 6h13M8 12h13M8 18h13M3 6h1m-1 6h1m-1 6h1",

        check: "m4 12 5 5L20 6",
        conferir: "M12 6.5V13M12 17v.1",
        semResposta: "m4 4 16 16M8.5 5.6A9 9 0 0 1 21 12M5.5 8.5a9 9 0 0 0 10 11.8",
        alerta: "M12 6v8M12 18v.1",
        fechar: "m6 6 12 12M18 6 6 18",
        baixarFicha: "M13 21H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7l5 5v5M14 3v5h5M17.5 15v6M15 18.5l2.5 2.5 2.5-2.5",
        pastaMais: "M3 18V6a2 2 0 0 1 2-2h4l2.5 3H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2ZM12 10.5v6M9 13.5h6",
        identidade: "M3 4h18v16H3zM13 9h5m-5 5h5M10 10a2 2 0 1 1-4 0 2 2 0 1 1 4 0M5 16a3 3 0 0 1 6 0",
        registro: "M5 3h14v18H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2M7 3v18M10 8h6m-6 4h5",
        renovar: "M3 12a9 9 0 1 0 2.6-6.4L3 8m0-5v5h5",
        indisponivel: "M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0M5.64 5.64l12.72 12.72",
        bell: "M18 9a6 6 0 0 0-12 0c0 6-3 7-3 7h18s-3-1-3-7M10 20q2 2 4 0",
        download: "M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4",

        star: "m12 3 2.8 5.8 6.4.9-4.6 4.5 1.1 6.3-5.7-3-5.7 3 1.1-6.3-4.6-4.5 6.4-.9Z",
        brilho: "M10 15.5A2 2 0 0 0 8.5 14l-6.1-1.6a.5.5 0 0 1 0-1L8.5 10A2 2 0 0 0 10 8.5l1.5-6.1a.5.5 0 0 1 1 0L14 8.5a2 2 0 0 0 1.5 1.5l6.1 1.5a.5.5 0 0 1 0 1L15.5 14a2 2 0 0 0-1.5 1.5l-1.5 6.1a.5.5 0 0 1-1 0ZM20 3v4m2-2h-4M4 17v2m1-1H3",
        filter: "M3 7h4m4 0h10M3 17h10m4 0h4M9 5v4M15 15v4",
        clock: "M21 12A9 9 0 1 1 3 12a9 9 0 1 1 18 0M12 7v5l3 2",

        more: "M5 12h.1M12 12h.1M19 12h.1",
        menu: "M3 6h18M3 12h18M3 18h18",
        plus: "M12 5v14M5 12h14",
        minus: "M5 12h14",
        home: "M3 11l9-8 9 8v10h-7v-7h-4v7H3Z",
        arrow: "m9 6 6 6-6 6",
        back: "M20 12H4m7-7-7 7 7 7",
        sun: "M17 12a5 5 0 1 1-10 0 5 5 0 1 1 10 0M12 2v2M12 20v2M2 12h2m16 0h2M5 5l1 1m12 12 1 1M5 19l1-1M18 6l1-1",
        rede: "M3 3h6v6H3zM15 3h6v6h-6zM9 15h6v6H9zM6 9v3h12V9m-6 3v3",
        doc: "M5 3h10l4 4v14H5zM9 11h6M9 15h5",
        // Consultar com a fonte já definida: a lupa sobre a base. Menu e referências a Consultas usam "busca".
        consultar: "M18 7.5V5.5C18 4 14.9 2.7 11 2.7S4 4 4 5.5v12.5c0 1.3 2.2 2.4 5.2 2.7M4 11.8c0 1 1.4 1.9 3.6 2.4M18 5.5c0 1.5-3.1 2.8-7 2.8S4 7 4 5.5M19.9 15.2a4.4 4.4 0 1 1-8.8 0 4.4 4.4 0 1 1 8.8 0M18.7 18.4l3.1 3.1",
        busca: "M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0m-2 5 6 6",
        telefone: "M4 3h4l2 5-3 2q2 5 7 7l2-3 5 2v4q-1 2-5 1Q3 17 3 5Z",
        email: "M3 5h18v14H3zM3 6l9 7 9-7",
        processo:
            "M12 3v17m-6 0h12M3 6h18M6 6l-4 8q4 4 8 0L6 6m12 0-4 8q4 4 8 0Z",
        copiar: "M8 8h12v13H8zM4 16V3h11",
        organizar: "M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z",
        expandir: "M3 9V3h6m6 0h6v6m0 6v6h-6m-6 0H3v-6",
        report: "M9 17v-2m3 2v-4m3 4v-6M7 3h7l5 5v11a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM14 3v5h5",
        link: "M9 14l6-6M9 8l3-3a5 5 0 0 1 7 7l-3 3m-1 1-3 3a5 5 0 0 1-7-7l3-3",
        arquivo: "M3 4h18v4H3zM5 8v11a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8M10 12h4",
        baixo: "m6 9 6 6 6-6",
        cima: "m6 15 6-6 6 6",
        seguir: "M4 12h16m-6-6 6 6-6 6",
        atencao: "M10.3 4a2 2 0 0 1 3.4 0L22 18a2 2 0 0 1-1.7 3H3.7A2 2 0 0 1 2 18ZM12 9v4m0 4h.01",
        info: "M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0M12 8v5m0 3.5h.01",
        feito: "M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0m-12.5 0 2.5 2.5 4.5-5",
        olho: "M2.1 12.3a1 1 0 0 1 0-.7 10.8 10.8 0 0 1 19.8 0 1 1 0 0 1 0 .7 10.8 10.8 0 0 1-19.8 0M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0",
        comprovante: "M8 5H4v16h16V5h-4M9 3h6v4H9zM9 12h6m-6 4h4",
        camadas: "M3 8l9-5 9 5-9 5zM3 12l9 5 9-5M3 16l9 5 9-5",
        carro: "M3 17V9l3-5h12l3 5v8zM3 10h18M6 14h2m8 0h2M5 17v3m14-3v3",
        numero: "M5 9h15M4 15h15M10 3 7 21M17 3l-3 18",
        folha: "M3 21 14 10M5 18C-1 3 16 8 21 3c1 11-1 20-16 15Z",
        score: "M3 18a10 10 0 1 1 18 0M12 14l5-6m-4 6a1 1 0 1 1-2 0 1 1 0 0 1 2 0",
        pulso: "M2 12h5l3-8 4 16 3-8h5",
        proibido: "M21 12A9 9 0 1 1 3 12a9 9 0 1 1 18 0M5.7 5.7l12.6 12.6",
        pausa: "M21 12A9 9 0 1 1 3 12a9 9 0 1 1 18 0M10 9v6M14 9v6",
        acordo: "M4 12l4-4 4 3 4-3 4 4M8 16l3 3 5-5",
        globo: "M21 12A9 9 0 1 1 3 12a9 9 0 1 1 18 0M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18",
        cadeado: "M5 11h14v10H5Z M8 11V7a4 4 0 0 1 8 0v4",
        dinheiro: "M2 6h20v12H2Z M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z M6 12h.01 M18 12h.01",
        porcento: "M19 5L5 19 M7 9a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z M17 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z",
        mapa: "M3 20h18 M4 20c2-4 4-6 8-6s6 2 8 6 M12 14V9 M12 9c0-3 2-5 5-5 0 3-2 5-5 5Z",
        banco: "M3 21h18 M5 21V10 M19 21V10 M9 21V10 M15 21V10 M2 10l10-6 10 6Z",
        chave: "M14 10a5 5 0 1 0-4 4.9V22h3v-2h2v-3h-2v-2.1A5 5 0 0 0 14 10Z M9 9h.01",
        cartao: "M2 5h20v14H2Z M2 10h20 M6 15h4",
        escudo: "M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z",
        alvo: "M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20Z M12 18a6 6 0 1 0 0-12 6 6 0 0 0 0 12Z M12 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z",
        lampada: "M9 18h6 M10 22h4 M12 2a7 7 0 0 0-4 12.7V17h8v-2.3A7 7 0 0 0 12 2Z",
        ampulheta: "M5 22h14 M5 2h14 M17 22v-4.2a2 2 0 0 0-.6-1.4L12 12l-4.4 4.4a2 2 0 0 0-.6 1.4V22 M7 2v4.2a2 2 0 0 0 .6 1.4L12 12l4.4-4.4a2 2 0 0 0 .6-1.4V2",
        livro: "M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H19a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H6.5a1 1 0 0 1 0-5H20M8 11h8M8 7h6",
        rural: "M14.1 5.6a2 2 0 0 0 1.8 0l3.7-1.9A1 1 0 0 1 21 4.6v12.8a1 1 0 0 1-.6.9l-4.5 2.3a2 2 0 0 1-1.8 0l-4.2-2.1a2 2 0 0 0-1.8 0l-3.7 1.8A1 1 0 0 1 3 19.4V6.6a1 1 0 0 1 .6-.9l4.5-2.3a2 2 0 0 1 1.8 0ZM15 5.8v15M9 3.2v15",
        checagem: "M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1zM9 12l2 2 4-4",
        recibo: "M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1ZM16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8M12 17.5v-11",
        maleta: "M16 20V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16M4 6h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2",
        planilha: "M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M8 13h2M14 13h2M8 17h2M14 17h2",
        aparelho: "M2 3h20v14H2zM12 17v4m-5 0h10",
        suporte: "M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0M9 9a3 3 0 1 1 4 3q-1 0-1 2m0 3h.1",
        moeda: "M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0M15 9q-1-1.5-3-1.5-3 0-3 2.2T12 12t3 2.3-3 2.2q-2 0-3-1.5M12 6v12",
        prev: "m15 6-6 6 6 6",
        outward: "M6 18 18 6M7 6h11v11",
        open: "M14 4h6v6m0-6L10 14M9 5H5a1 1 0 0 0-1 1v13a1 1 0 0 0 1 1h13a1 1 0 0 0 1-1v-4",
        inbox: "M3 13l3-9h12l3 9v7H3zM3 13h5l2 3h4l2-3h5",
        map: "M10 6a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm11 6a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM10 18a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM10 7l5 4m-5 6 5-4",
        court: "m3 8 9-5 9 5H3Zm3 3v6m4-6v6m4-6v6m4-6v6M3 20h18",
        book: "M12 6c-3-2-7-2-10-1v14c3-1 7-1 10 1 3-2 7-2 10-1V5c-3-1-7-1-10 1v14",
        martelo: "M14 4l6 6M11 7l6 6M12.5 5.5l6 6M13 10l-8 8M4 21h9",
        queda: "M4 5v15h16M7 9l4 4 3-3 5 6M19 12v4h-4",
        settings: "M5 5h14v14H5zM8 9h8m-8 3h5m-5 3h6",
        trash: "M4 6h16M9 6V3h6v3M6 6l1 15h10l1-15m-8 4v7m4-7v7",
        ended: "M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0ZM8 12h8",
        pinNote: "M9 4h9l-1 2-1 5 3 3H5l3-3 1-5-1-2h1ZM12 14v7",
        agenda: "M3 5h18v16H3ZM7 3v4m10-4v4M3 10h18M7 14h1m3 0h1m3 0h1m-9 3h1m3 0h1",
        rows: "M4 4h16v6H4zM4 14h16v6H4z",
        sort: "M7 20V4m-4 4 4-4 4 4m6-4v16m-4-4 4 4 4-4",
        print: "M6 9V3h12v6M6 17H3V9h18v8h-3M6 14h12v7H6zm10-2h1",
        calc: "M5 2h14v20H5zM8 6h8m-8 5h1m3 0h1m3 0h.1M8 16h1m3 0h1m3 0h.1",
        calendarPlus: "M4 5h16v16H4zM8 3v4m8-4v4M4 10h16m-8 3v5m-2.5-2.5h5",
        undo: "M4 10h11a5 5 0 0 1 0 10h-4m-7-10 5-5m-5 5 5 5",
        mute: "M3 3l18 18M9 4a6 6 0 0 1 9 5l1 5M6 8l-1 6-2 3h13m-6 3h4",
        timeline: "M6 8v8M9 5a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM9 19a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM13 5h8M13 19h8M13 12h5",
        panelView: "M3 4h18v16H3zM14 4v16",
        mailOpen: "M3 9l9-6 9 6v12H3zM3 9l9 6 9-6",
        keyboard: "M2 6h20v13H2zM6 10h.1m4 0h.1m4 0h.1m4 0h.1M8 15h8",
    };
    // Nomes que cada tela e o servidor usam para o mesmo desenho.
    const apelidos = {
        alfinete: "pin", localizar: "pin", casa: "home", bens: "home", documento: "doc",
        file: "doc", balanca: "processo", processos: "processo", pessoas: "users", certificado: "certificate",
        certidoes: "certificate", predio: "empresa", building: "empresa", cadastro: "empresa", user: "pessoa",
        relogio: "clock", carteira: "wallet", previa: "busca", lens: "busca", bandeira: "flag",
        pasta: "folder", novo: "folder", lapis: "note", edit: "note", calendario: "calendar",
        seta: "arrow", right: "arrow", next: "seguir", down: "baixo", up: "cima",
        mais: "plus", x: "fechar", cross: "fechar", lock: "cadeado", clip: "comprovante",
        car: "carro", phone: "telefone", reset: "renovar", done: "feito", limpo: "feito",
        credito: "score", integridade: "escudo", layers: "camadas", eye: "olho", acompanhar: "olho", mudou: "bell", dividas: "dinheiro",
        vinculos: "rede", matricula: "livro", cobrancas: "recibo", trabalhista: "maleta",
        hash: "numero", dotcheck: "feito", certo: "feito", alert: "atencao", copy: "copiar", ticket: "recibo", scales: "processo", tree: "rede", colar: "comprovante", ficha: "doc",
    };
    // A lista única de ícones do Estúdio. Tela nenhuma traz desenho próprio para um nome que já existe aqui.
    window.iconeEstudio = nome => {
        const k = apelidos[nome] || nome;
        return k === "pessoa" || k === "empresa"
            ? identidadeEstudio.icone(k)
            : `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${paths[k] || paths.doc}"/></svg>`;
    };
    // Só o traço, para quem monta o próprio <svg>.
    window.iconeEstudio.traco = nome => paths[apelidos[nome] || nome] || identidadeEstudio.desenho(apelidos[nome] || nome) || paths.doc;
    window.iconeEstudio.aplicar = (root) => {
        for (const el of root.querySelectorAll("[data-relevo]")) el.innerHTML = categoriasEstudio.icone(el.dataset.relevo);
        for (const el of root.querySelectorAll("[data-icon]")) {
            const chave = el.dataset.icon;
            if (el.matches(".ico") && (chave === "pessoa" || chave === "empresa"))
                el.outerHTML = identidadeEstudio.avatar(chave, "ico");
            else el.innerHTML = window.iconeEstudio(chave);
        }
    };

    // Mais Ações: a mesma lista abre como caixa no computador e como folha no celular.
    // Cada item tem titulo, apoio, icone e href (link), id ou acao (botão, lido por data-act). classe é opcional.
    const texto = document.createElement("i");
    const escapar = valor => { texto.textContent = valor; return texto.innerHTML.replace(/"/g, "&quot;"); };
    const miolo = ({ icone, titulo, apoio }) => `<span class="odAcaoIcone">${window.iconeEstudio(icone)}</span>
        <span class="odAcaoTexto"><b>${escapar(titulo)}</b><small>${escapar(apoio)}</small></span>`;
    window.acoesEstudio = {
        miolo,
        montar: (nome, itens) => `<details class="odAcoes"><summary class="odBotao icone" aria-label="Mais Ações">${window.iconeEstudio("more")}</summary>
            <button type="button" class="odAcoesFundo" data-fechar tabindex="-1" aria-label="Fechar Ações"></button>
            <div class="odAcoesLista"><header><div><b>Ações</b><small>${escapar(nome)}</small></div>
                <button type="button" class="odAcoesFechar" data-fechar aria-label="Fechar">${window.iconeEstudio("fechar")}</button></header>
                ${itens.filter(Boolean).map(item => item.href
                    ? `<a class="odAcao ${item.classe || ""}" href="${escapar(item.href)}">${miolo(item)}</a>`
                    : `<button type="button" class="odAcao" ${item.id ? `id="${escapar(item.id)}"` : `data-act="${escapar(item.acao)}"`}>${miolo(item)}</button>`).join("")}
            </div></details>`,
    };
    // Um só ouvinte serve a todas as telas, inclusive às que redesenham o menu.
    // Fecha no X, fora, no Esc e depois da escolha.
    const fechar = lista => {
        lista.open = false;
        lista.querySelector("summary").focus();
    };
    document.addEventListener("click", ({ target }) => {
        for (const lista of document.querySelectorAll(".odAcoes[open]")) {
            if (target.closest("[data-fechar]") && lista.contains(target)) fechar(lista);
            else if (target.closest(".odAcao") || !lista.contains(target)) lista.open = false;
        }
    });
    // O Esc fecha só a lista: a gaveta onde ela está continua aberta.
    document.addEventListener("keydown", e => {
        const lista = e.key === "Escape" && document.querySelector(".odAcoes[open]");
        if (!lista) return;
        e.preventDefault();
        e.stopPropagation();
        fechar(lista);
    }, true);
})();

window.navegacaoEstudio ??= (onThemeChange) => {
    if (window.navegacaoEstudio.ativa) return window.navegacaoEstudio.ativa;
    const icon = window.iconeEstudio;
    const $ = (selector) => document.querySelector(selector);
    const all = (selector) => document.querySelectorAll(selector);
    const base = location.pathname === "/app/investigacao/estudio" ? "" : "/app/investigacao/estudio";
    const heading = $("#studioHeading");
    const home = heading.querySelector(".studioHome");
    home.href = base + "#inicio";
    heading.querySelector("h1")?.setAttribute("aria-current", "page");
    // A largura livre depende do menu, da ação da tela e do texto de cada nível.
    function fitPath() {
        const current = heading.querySelector('[aria-current="page"]');
        if (!current || current === heading.firstElementChild) return;
        const back = heading.querySelector(".studioBack");
        home.hidden = false;
        back?.classList.remove("compact");
        if (current.scrollWidth > current.clientWidth) home.hidden = true;
        if (back && current.scrollWidth > current.clientWidth) back.classList.add("compact");
    }
    new ResizeObserver(fitPath).observe(heading);
    document.fonts.ready.then(fitPath);

    // O caminho permanece fora do conteúdo substituído ao trocar de rota, inclusive no catálogo.
    function setHeader(title, { back, actions = "", pageTitle = true, isHome = false } = {}) {
        heading.replaceChildren();
        if (!isHome) heading.append(home);
        if (back) {
            const link = document.createElement(back.href ? "a" : "button");
            link.className = "studioBack";
            if (back.href) link.href = back.href;
            else {
                link.type = "button";
                link.onclick = back.run;
            }
            if (back.id) link.id = back.id;
            link.title = back.label;
            link.setAttribute("aria-label", "Voltar para " + back.label);
            const label = document.createElement("span");
            label.textContent = back.label;
            link.innerHTML = icon("back");
            link.append(label);
            heading.append(link);
        }
        const current = document.createElement(pageTitle ? "h1" : "span");
        current.className = "studioTitle";
        current.setAttribute("aria-current", "page");
        current.textContent = title;
        current.title = title;
        heading.append(current);
        $("#studioActions").innerHTML = actions;
        fitPath();
    }
    const contadorSuporte = $("#studioSuporte [data-respondemos]");
    if (contadorSuporte) {
        const atualizar = quantidade => {
            const total = Number(quantidade) || 0;
            contadorSuporte.hidden = total < 1;
            contadorSuporte.textContent = total;
            contadorSuporte.parentElement.setAttribute("aria-label", total ? "Suporte, " + total + " aguardando você" : "Suporte");
        };
        atualizar(contadorSuporte.dataset.respondemos);
        window.addEventListener("estudio:suporte", evento => atualizar(evento.detail));
    }
    const theme = $("#theme");
    function applyTheme(dark) {
        document.body.classList.toggle("dark", dark);
        theme.innerHTML = icon(dark ? "sun" : "moon");
        theme.title = dark ? "Tema claro" : "Tema escuro";
        theme.setAttribute("aria-label", theme.title);
    }
    let initialDark = false;
    try { initialDark = localStorage.getItem("od-estudio-tema") === "dark"; } catch {}
    applyTheme(initialDark);
    theme.onclick = () => {
        const dark = !document.body.classList.contains("dark");
        applyTheme(dark);
        try { localStorage.setItem("od-estudio-tema", dark ? "dark" : "light"); } catch {}
        onThemeChange?.(dark);
    };
    const processos = location.pathname === "/app/processos/studio";
    $("#routes").innerHTML = [
        ["home", "Início", base + "#inicio"],
        ["folder", "Casos", base + "#casos"],
        ["users", "Pessoas", base + "#pessoas"],
        ["busca", "Consultas", base + "#consultas"],
        ["processo", "Processos", processos ? "#processos" : "/app/processos/studio"],
        ["report", "Relatórios", "/app/relatorios/historico?estudio=1"],
        ["doc", "Documentos", "/app/arquivos?estudio=1"],
        ["link", "Monitoramento", "/app/monitoramento?estudio=1"],
        ["bell", "Alertas", base + "#alertas"],
    ]
        .map(
            ([k, v, url]) =>
                `<a href="${url}" title="${v}"${k === "bell" ? " data-alertas-link" : ""}>${icon(k)}<span>${v}</span>${k === "bell" ? '<b class="odContador" hidden aria-hidden="true"></b>' : ""}</a>`,
        )
        .join("");

    $("#back").innerHTML = icon("back") + "<span>Versão atual</span>";
    $("#menu").innerHTML = icon("menu");
    const rail = $("#rail"),
        wide = matchMedia("(min-width:821px)");
    const alertasLink = rail.querySelector("[data-alertas-link]");
    const atualizarAlertas = (quantidade) => {
        const total = Math.max(0, Number(quantidade) || 0);
        rail.dataset.alertas = total;
        alertasLink.hidden = false;
        const selo = alertasLink.querySelector("b");
        selo.hidden = !total;
        selo.textContent = total > 99 ? "99+" : total;
        alertasLink.setAttribute("aria-label", total ? `Alertas, ${total} ${total === 1 ? "ativo" : "ativos"}` : "Alertas");
    };
    window.addEventListener("estudio:alertas", ({ detail }) => atualizarAlertas(detail));
    if (rail.hasAttribute("data-alertas")) atualizarAlertas(rail.dataset.alertas);
    else alertasLink.hidden = Boolean(base);
    const consumo = window.iniciarConsumoEstudio(rail, $("#menu"));
    window.consumoEstudio = consumo;
    const pin = $("#railPin");
    const canPin = matchMedia("(min-width:1181px)");
    const desktop = matchMedia("(min-width:1600px)");
    const key = "od-estudio-menu-fixo";
    let preference = null;
    try { preference = localStorage.getItem(key); } catch {}
    let pinned = false;
    let menuOrigin;

    function updateRail() {
        const previous = pinned;
        pinned = canPin.matches && (preference === null ? desktop.matches : preference === "1");
        document.body.classList.toggle("railPinned", pinned);
        pin.setAttribute("aria-pressed", String(pinned));
        pin.title = pinned ? "Desafixar menu" : "Fixar menu";
        railOpen(pinned);
        if (previous !== pinned) window.dispatchEvent(new Event("estudio:rail"));
    }
    function togglePin() {
        preference = pinned ? "0" : "1";
        try { localStorage.setItem(key, preference); } catch {}
        updateRail();
    }
    pin.onclick = togglePin;
    function railOpen(open) {
        open = pinned || open;
        consumo?.visibilidade(open);
        const mobileOpen = open && !wide.matches;
        if (mobileOpen && !document.body.classList.contains("expanded")) {
            menuOrigin = document.activeElement?.shadowRoot?.activeElement || document.activeElement;
        }
        if (!open && menuOrigin) {
            menuOrigin.focus({ preventScroll: true });
            menuOrigin = null;
        }
        $("#brand").setAttribute("aria-label", open ? "Fechar menu" : "Abrir menu");
        document.body.classList.toggle("expanded", open);
        if (mobileOpen) ($("#routes .selected") || $("#brand")).focus();
        for (const b of all("#brand, #menu")) {
            b.setAttribute("aria-expanded", String(open));
            b.setAttribute("aria-controls", "rail");
            b.title = open ? "Recolher menu" : "Expandir menu";
        }
    }
    updateRail();
    for (const query of [wide, canPin, desktop]) query.addEventListener("change", updateRail);
    rail.onpointerenter = (e) => {
        if (wide.matches && e.pointerType === "mouse") railOpen(true);
    };
    rail.onpointerleave = (e) => {
        if (wide.matches && e.pointerType === "mouse" && !consumo?.aberto()) railOpen(false);
    };
    rail.onfocusin = (e) => {
        if (wide.matches && e.target.matches(":focus-visible")) railOpen(true);
    };
    rail.onfocusout = (e) => {
        if (wide.matches && !consumo?.aberto() && !rail.contains(e.relatedTarget)) railOpen(false);
    };
    $("#brand").onclick = $("#menu").onclick = () =>
        pinned ? togglePin() : railOpen(!document.body.classList.contains("expanded"));
    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && consumo?.aberto()) {
            e.stopImmediatePropagation();
            consumo.fechar();
            return;
        }
        if (e.key === "Tab" && !wide.matches && document.body.classList.contains("expanded")) {
            const edge = e.shiftKey ? $("#brand") : $("#studioLogout");
            if (!rail.contains(document.activeElement) || document.activeElement === edge) {
                e.preventDefault();
                (e.shiftKey ? $("#studioLogout") : $("#brand")).focus();
            }
        }
        if (
            !pinned && e.key === "Escape" &&
            document.body.classList.contains("expanded")
        ) {
            e.stopImmediatePropagation();
            railOpen(false);
        }
    });
    document.addEventListener("click", (e) => {
        if (consumo?.aberto() && !e.target.closest("#studioTypes,#studioDetails")) {
            consumo.fechar();
            return;
        }
        if (!e.target.closest("#rail,#menu")) railOpen(false);
    });
    // O navegador direciona o clique no fundo ao próprio dialog, inclusive nos painéis.
    function outsideDialog(e) {
        if (!(e.target instanceof HTMLDialogElement) || e.target.classList.contains("gaveta")) return null;
        const rect = e.target.getBoundingClientRect();
        return e.clientX < rect.left || e.clientX >= rect.right ||
            e.clientY < rect.top || e.clientY >= rect.bottom ? e.target : null;
    }
    let backdrop;
    document.addEventListener("pointerdown", (event) => {
        backdrop = outsideDialog(event);
    }, true);
    document.addEventListener("click", (event) => {
        if (backdrop && backdrop === outsideDialog(event)) backdrop.close();
        backdrop = null;
    }, true);
    window.navegacaoEstudio.ativa = { railOpen, wide, setHeader };
    return window.navegacaoEstudio.ativa;
};

// Os painéis Blade não dependem da inicialização do acervo nem da carteira processual.
if (document.body.dataset.painel && !window.navegacaoEstudio.ativa) {
    window.navegacaoEstudio();
    for (const link of document.querySelectorAll("#rail nav a")) {
        if (link.title === document.body.dataset.painel) {
            link.classList.add("selected");
            link.setAttribute("aria-current", "page");
        }
    }
    // Os cartões de Documentos e Monitoramento saem do template na primeira abertura.
    window.prepararPainelEstudio = (root) => {
        window.iconeEstudio.aplicar(root);
        for (const el of root.querySelectorAll("[data-titulo-estudio]"))
            el.textContent = tituloEstudio(el.textContent);
    };
    window.prepararPainelEstudio(document);
}

// Onde só o miolo da página rola, o iPhone empurra a página inteira para mostrar o campo e, ao fechar o
// teclado, não a devolve: o topo some e sobra um vão embaixo. O teclado é o que falta na área visível.
(() => {
    const area = window.visualViewport;
    if (!area) return;
    const raiz = document.documentElement;
    let espera, antes = 0;
    const aberto = () => area.scale < 1.05 && window.innerHeight - area.height > 120;
    function devolver() {
        if (aberto()) return;
        // Atrás de uma gaveta a página está travada: volta para onde estava antes do teclado.
        const travada = getComputedStyle(raiz).overflowY === "hidden" && !!document.querySelector("dialog[open]");
        // A folga cobre a barra do Safari, que muda a altura da página. Página que rola de verdade fica onde está.
        if (!travada && raiz.scrollHeight > window.innerHeight + 100) return;
        const y = travada ? antes : 0;
        // O passo de 1 px acorda o Safari quando a rolagem já está certa e só a área visível ficou deslocada.
        window.scrollTo(0, y ? y - 1 : 1);
        window.scrollTo(0, y);
    }
    document.addEventListener("focusin", () => { if (!aberto()) antes = window.scrollY; });
    function conferir() {
        const estava = raiz.classList.contains("tecladoAberto");
        raiz.classList.toggle("tecladoAberto", aberto());
        if (!estava || aberto()) return;
        clearTimeout(espera);
        devolver();
        // O teclado ainda está descendo na primeira medida.
        espera = setTimeout(devolver, 300);
    }
    area.addEventListener("resize", conferir);
})();
