(() => {
    "use strict";
    const base = "/app/investigacao/estudio/conta";
    const icone = nome => window.iconeEstudio(nome);
    const dinheiro = moedaEstudio.formatarReais;
    async function pedir(url, method = "GET", dados) {
        const resposta = await fetch(url, {
            method, cache: "no-store",
            headers: {
                Accept: "application/json", "X-Requested-With": "XMLHttpRequest",
                "X-CSRF-TOKEN": document.querySelector("meta[name=csrf-token]").content,
                ...(dados instanceof FormData ? {} : { "Content-Type": "application/json" }),
            },
            body: dados instanceof FormData ? dados : JSON.stringify(dados),
        });
        const json = await resposta.json().catch(() => null);
        if (!resposta.ok || !json || json.success === false)
            throw Error(Object.values(json?.errors ?? {}).flat()[0] || json?.message || json?.error || "Não foi possível concluir. Tente novamente.");
        return json;
    }
    // O servidor recusa Planos a quem não é titular, e Equipe e a ficha da empresa a quem não é gestor.
    const pode = (papel) => document.body.dataset[papel] !== "0";
    function abas(ativa) {
        return '<nav class="odAbas" aria-label="Minha Conta">' + [
            ["Perfil", "identidade", "#conta"], ["Saldo", "wallet", "#conta/saldo"],
            ...(pode("titular") ? [["Planos", "star", "/app/planos?estudio=1"]] : []),
            ...(pode("gestor") ? [["Equipe", "users", "/app/perfil/equipe?estudio=1"]] : []),
            ["Suporte", "suporte", "#conta/suporte"],
        ].map(([nome, svg, url]) => `<a class="odAba" href="${url}" ${ativa === nome ? 'aria-current="page"' : ""}>${icone(svg)}${nome}</a>`).join("") + "</nav>";
    }
    const bloco = (svg, titulo, linhas, extra = "") => `<section class="contaBloco"><h2><i>${icone(svg)}</i>${titulo}${extra}</h2>${linhas}</section>`;
    const botao = (nome, acao) => `<button class="odBotao" data-editar="${acao}">${nome}</button>`;
    const link = (nome, href) => `<a class="odBotao" href="${href}">${nome}</a>`;
    // No celular o selo do topo mostra só a primeira palavra; o resto fica para o leitor de tela.
    const selo = (curto, resto) => `<span class="odChip contaSelo">${icone("check")}<span>${curto}<span class="contaResto"> ${resto}</span></span></span>`;
    const chip = (texto, classe = "contaSelo", svg = "check") => `<span class="odChip ${classe}">${icone(svg)}${texto}</span>`;
    // No computador o chip fica antes do botão; no celular, embaixo do dado.
    const linha = (svg, titulo, dado, acao, apoio = "", estado = "") => `<div class="contaLinha"><i>${icone(svg)}</i>
        <div><span>${titulo}</span><strong>${dado}</strong>${apoio ? `<span>${apoio}</span>` : ""}</div>${estado}${acao}</div>`;
    const { letras } = identidadeEstudio;
    // O mesmo nome curto na linha e na gaveta: "Chrome no Windows", "iPhone".
    function aparelho(agente = "") {
        const navegador = [[/Edg\//, "Edge"], [/OPR\//, "Opera"], [/Firefox\//, "Firefox"], [/Chrome/, "Chrome"], [/Safari/, "Safari"]]
            .find(([r]) => r.test(agente))?.[1];
        const sistema = [[/iPhone/, "iPhone"], [/iPad/, "iPad"], [/Android/, "celular Android"], [/Windows/, "Windows"], [/Mac OS/, "Mac"], [/Linux/, "Linux"]]
            .find(([r]) => r.test(agente))?.[1];
        if (/iPhone|iPad|Android/.test(sistema)) return sistema;
        return [navegador || "Navegador", sistema].filter(Boolean).join(" no ");
    }
    function resumoAparelhos(lista) {
        const atual = lista.find(a => a.atual);
        const partes = [...(atual ? ["Este " + aparelho(atual.navegador)] : []),
            ...lista.filter(a => !a.atual).map(a => "um " + aparelho(a.navegador))];
        if (partes.length > 3) partes.splice(2, Infinity, "mais " + (partes.length - 2));
        return partes.length > 1 ? partes.slice(0, -1).join(", ") + " e " + partes.at(-1) : partes[0] || "";
    }
    function perfil(p, esc) {
        const nome = [p.name, p.sobrenome].filter(Boolean).join(" ");
        const confirmado = p.celular_confirmado && p.telefone;
        const cpf = esc(p.cpf).replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/, "$1.$2.$3-$4");
        const qtd = p.aparelhos?.length;
        const c = p.cota;
        const livres = Math.max(0, c.limite - c.usado);
        const titular = p.titular !== false;
        const lm = p.limite_membro;
        return `<div class="contaGrade"><div>
            <section class="contaBloco contaPessoa">${letras(nome, "PF", "grande")}
                <div><h2>${esc(nome)}</h2>${titular ? "Titular" : "Membro"} da conta${p.desde ? " desde " + esc(p.desde) : ""}
                <div class="contaSelos">${p.verificado ? selo("E-mail", "Verificado") : ""}${confirmado ? selo("Celular", "Confirmado") : ""}${
                    cpf && p.cpf_conferido ? selo("CPF", "Conferido na Receita") : ""}</div></div>
            </section>
            ${bloco("identidade", "Dados Pessoais",
                linha("identidade", "Nome", esc(nome), botao("Alterar", "nome")) +
                linha("doc", "CPF", cpf || "Sem cadastro", cpf ? "" : botao("Cadastrar", "cpf"),
                    cpf ? "Para mudar, fale com o Suporte." : "", cpf ? chip("Travado", "", "cadeado") : "") +
                linha("telefone", "Celular e WhatsApp", esc(p.telefone) || "Sem cadastro", botao("Alterar", "celular"), "",
                    confirmado ? chip("Confirmado") : ""))}
            ${p.empresa || p.cnpj ? bloco("empresa", "Sua Empresa", '<div class="contaEmpresa">' + linha("empresa", "Empresa da Conta", esc(p.empresa || p.cnpj),
                p.empresa_ficha ? `<a class="odBotao" href="#perfil/${Number(p.empresa_ficha)}">${icone("list")}<span>Abrir<span class="contaResto"> Ficha</span></span></a>` : "",
                p.cnpj ? `<span class="contaDoc">CNPJ ${esc(p.cnpj)}</span>` : "") +
                (pode("gestor") ? linha("chave", "Certificado Digital", p.certificado?.validade ? "Válido até " + esc(p.certificado.validade) : "Nenhum Certificado",
                    botao(p.certificado?.validade ? "Ver" : "Enviar", "certificado"), "", p.certificado?.validade ? estadoCertificado(p.certificado.dias) : "") : "") + "</div>") : ""}
            ${bloco("cadeado", "Acesso",
                linha("email", "E-mail de Acesso", esc(p.email), botao("Trocar", "email"), "", p.verificado ? chip("Verificado") : "") +
                // "Trocada em" só com data gravada: o cadastro não guarda quando a senha mudou.
                linha("chave", "Senha", "••••••••", botao("Trocar", "senha")) +
                (p.aparelhos ? linha("aparelho", "Aparelhos Conectados", qtd + (qtd === 1 ? " Aparelho" : " Aparelhos"), botao("Ver", "aparelhos"),
                    esc(resumoAparelhos(p.aparelhos))) : ""))}
            ${bloco("bell", "Avisos e Privacidade",
                linha("bell", "Avisos", p.whatsapp ? "E-mail e WhatsApp" : "E-mail", link("Ajustar", "#alertas/avisos")) +
                linha("arquivo", "Seus Dados", "Cópia ou Exclusão", botao("Abrir", "dados")) +
                linha("moon", "Tema", "Claro ou Escuro", '<div class="odPilulas"><button class="odPilula" data-tema="false">Claro</button><button class="odPilula" data-tema="true">Escuro</button></div>'))}
        </div><div>
            ${bloco("wallet", "Sua Conta", `
                <div class="contaPar">Plano<b>${esc(p.plano)}</b></div>
                <div class="contaPar">Saldo<b>${dinheiro(p.saldo)}</b>${titular ? link("+ Depositar", "#conta/saldo/depositar") : ""}</div>
                ${lm ? `<div class="contaPar">Seu Limite de Gasto<b>${dinheiro(lm.disponivel)} livres de ${dinheiro(lm.teto)}</b></div>` : ""}
                ${c.limite == null ? "" : `<div class="contaPar">Consultas ${c.diaria ? "de Hoje" : "no Ciclo"}<b>${livres} de ${c.limite} livres</b>
                    <meter min="0" max="${c.limite || 1}" value="${livres}" aria-label="Consultas livres"></meter></div>`}
                ${titular ? `<div class="contaFim">${link("Ver Cotas e Benefícios", "/app/planos?estudio=1")}</div>` : ""}`)}
            ${bloco("users", "Equipe", `<div class="contaAvatares"><span aria-hidden="true">${p.equipe.map(m => letras(m.nome)).join("")}
                ${p.total > p.equipe.length ? `<b class="odAvatar mais" data-avatar="PF">+${p.total - p.equipe.length}</b>` : ""}</span>
                ${p.total} ${p.total === 1 ? "Pessoa" : "Pessoas"} na Conta</div>` +
                p.equipe.slice(0, 3).map(m => `<div class="contaPar"><span>${esc(m.nome)}</span>${esc(m.papel)}</div>`).join("") +
                (pode("gestor") ? `<div class="contaFim">${link(p.total === 1 ? "Ver Equipe" : `Ver as ${p.total} Pessoas`, "/app/perfil/equipe?estudio=1")}</div>` : ""),
                `<span class="odChip">${p.total}</span>`)}
        </div></div>`;
    }

    const estadoCertificado = dias => dias > 30 ? chip("Válido")
        : `<span class="odChip ${dias < 0 ? "erro" : "atencao"}">${icone("clock")}${dias < 0 ? "Vencido" : dias ? "Vence em " + dias + (dias === 1 ? " Dia" : " Dias") : "Vence Hoje"}</span>`;
    // O certificado A1 da empresa. A senha só sai daqui para o servidor, que devolve apenas a validade.
    function certificado(p, esc, recarregar) {
        const painel = window.EstudioGaveta, c = p.certificado, url = "/app/minha-empresa/certificado";
        const form = document.createElement("form");
        form.className = "odForm";
        form.id = "contaForm";
        form.innerHTML = (c.validade ? `<div class="odItens"><div class="odItem">${categoriasEstudio.icone("chave")}<div class="odItemTexto"><b>${esc(c.titular || p.empresa)}</b>
                <small>CNPJ ${esc(c.cnpj)}, válido até ${esc(c.validade)}</small></div>${estadoCertificado(c.dias)}</div></div><h3>Trocar Certificado</h3>` : "") +
            (c.pode ? `<label>Arquivo do Certificado A1<input class="odCampo" type="file" name="certificado" accept=".pfx,.p12" required></label>
                <label>Senha do Certificado<input class="odCampo" type="password" name="senha" autocomplete="off" required></label>
                <p>Aceita .pfx ou .p12 do CNPJ da sua empresa. Certificado em token ou cartão (A3) não pode ser enviado.</p>`
                : "<p>Cadastre o CNPJ da sua empresa para enviar o certificado.</p>") + '<p role="alert"></p>';
        const pe = document.createElement("div");
        pe.className = "odPeAcoes";
        pe.innerHTML = (c.validade ? '<button type="button" class="odBotao apagar">Remover</button>' : "") +
            (c.pode ? `<button type="submit" form="contaForm" class="odBotao principal">${c.validade ? "Trocar Certificado" : "Enviar Certificado"}</button>` : "");
        painel.abrir({ titulo: "Certificado Digital", apoio: "Sua Empresa", selo: "chave", corpo: form, pe, tamanho: "menor" });
        const erro = form.querySelector("[role=alert]"), botoes = [...pe.children];
        async function gravar(metodo, dados) {
            erro.textContent = "";
            for (const b of botoes) b.disabled = true;
            try {
                const { message } = await pedir(url, metodo, dados);
                if (painel.el.contains(form)) painel.fechar();
                await recarregar(message);
            } catch (e) {
                erro.textContent = e.message;
                for (const b of botoes) b.disabled = false;
            }
        }
        form.onsubmit = e => { e.preventDefault(); gravar("POST", new FormData(form)); };
        const remover = pe.querySelector(".apagar");
        if (remover) remover.onclick = async () => {
            if (await window.confirmarAcao("Remover o certificado digital? As consultas que dependem dele param até você enviar outro.", "Remover")) gravar("DELETE");
        };
    }
    // Termos, novidades por e-mail, cópia e exclusão. Excluir só registra o pedido, depois da confirmação.
    async function seusDados(email, esc) {
        const painel = window.EstudioGaveta;
        const comum = { titulo: "Seus Dados", apoio: "Perfil", selo: "dados", tamanho: "menor" };
        const espera = painel.esperar({ nome: "Seus Dados", ...comum, pe: null });
        let d;
        try { d = await pedir("/app/perfil/privacidade?estudio=1"); } catch (erro) {
            if (painel.vigente(espera)) painel.falhar(espera, erro.message, () => seusDados(email, esc));
            return;
        }
        if (!painel.vigente(espera)) return;
        const item = (desenho, nome, apoio, acao) => `<div class="odItem">${categoriasEstudio.icone(desenho)}
            <div class="odItemTexto"><b>${nome}</b><small>${apoio}</small></div>${acao}</div>`;
        const corpo = document.createElement("div");
        corpo.className = "odForm";
        corpo.innerHTML = `<div class="odItens">${d.documentos.map(t => item("certidoes", t.nome,
                t.aceito_em ? "Aceite em " + dataEstudio.dia(t.aceito_em) : "Ainda sem aceite",
                `<a class="odBotao" href="${esc(t.url)}" target="_blank" rel="noopener" aria-label="Ler ${t.nome}">Ler</a>`)).join("")}
                ${item("convite", "Novidades por E-mail", "Ofertas e lançamentos",
                    `<button type="button" class="odChave" role="switch" aria-label="Novidades por E-mail" aria-checked="${d.novidades}"></button>`)}</div>
            <div class="odItens">${item("baixar", "Baixar Meus Dados", "Cópia em um arquivo",
                '<a class="odBotao" href="/app/privacidade/exportar" download aria-label="Baixar Meus Dados">Baixar</a>')}
                ${d.exclusao_em ? item("falha", "Exclusão da Conta Pedida", "Em " + dataEstudio.dia(d.exclusao_em),
                    '<button type="button" class="odBotao" data-exclusao="cancelar">Cancelar Pedido</button>')
                    : item("falha", "Excluir Minha Conta", "Pedimos confirmação antes",
                        '<button type="button" class="odBotao apagar" data-exclusao="">Pedir</button>')}</div><p role="alert"></p>`;
        painel.abrir({ ...comum, corpo });
        const erro = corpo.querySelector("[role=alert]");
        const chave = corpo.querySelector(".odChave"), exclusao = corpo.querySelector("[data-exclusao]");
        chave.onclick = async () => {
            const ligar = chave.getAttribute("aria-checked") !== "true";
            erro.textContent = "";
            chave.disabled = true;
            try {
                await pedir("/app/privacidade/marketing/" + (ligar ? "conceder" : "revogar"), "POST");
                chave.setAttribute("aria-checked", String(ligar));
            } catch (e) { erro.textContent = e.message; }
            chave.disabled = false;
        };
        exclusao.onclick = async () => {
            const cancelar = exclusao.dataset.exclusao;
            const consequencia = {
                titular: "Ela continua funcionando até a nossa equipe concluir o pedido, e você pode cancelar antes disso.",
                titular_com_equipe: "Sem titular, ninguém da equipe mexe mais em cobrança e assinatura. Você pode cancelar antes de a nossa equipe concluir o pedido.",
                membro: "O seu acesso termina e os seus dados pessoais são apagados. A conta e o saldo continuam com o titular. Você pode cancelar antes de concluirmos.",
            }[d.papel];
            if (!cancelar && !await window.confirmarAcao(`Excluir a conta ${email}? ${consequencia}`, "Excluir Minha Conta")) return;
            erro.textContent = "";
            exclusao.disabled = true;
            try {
                await pedir("/app/privacidade/exclusao" + (cancelar ? "/cancelar" : ""), "POST");
                window.avisoEstudio(cancelar ? "Pedido de exclusão cancelado" : "Pedido de exclusão registrado");
                if (painel.el.contains(corpo)) seusDados(email, esc);
            } catch (e) {
                erro.textContent = e.message;
                exclusao.disabled = false;
            }
        };
    }
    function editar(acao, p, esc, recarregar) {
        if (acao === "dados") return seusDados(p.email, esc);
        if (acao === "certificado") return certificado(p, esc, recarregar);
        const senha = ["current_password", "Senha Atual", "password"];
        const opcoes = {
            nome: ["Alterar Nome", "/app/perfil", "PATCH", [["name", "Nome"], ["sobrenome", "Sobrenome"]]],
            cpf: ["Cadastrar CPF", "/app/perfil", "PATCH", [["cpf", "CPF"]]],
            celular: ["Alterar Celular", "/app/perfil", "PATCH", [["telefone", "Celular", "tel"]]],
            email: ["Trocar E-mail", "/app/perfil/email", "PATCH", [["email", "Novo E-mail", "email"], senha]],
            senha: ["Trocar Senha", "/app/perfil/senha", "PUT", [senha, ["password", "Nova Senha", "password"], ["password_confirmation", "Confirme a Nova Senha", "password"]]],
            aparelhos: ["Aparelhos Conectados", base + "/aparelhos", "DELETE", [senha]],
        };
        const [titulo, url, metodo, campos] = opcoes[acao];
        const selo = { celular: "telefone", email: "convite", senha: "chave", aparelhos: "aparelho" }[acao] || "identidade";
        const form = document.createElement("form");
        form.className = "contaForm";
        form.id = "contaForm";
        const aparelhos = acao === "aparelhos";
        const salvar = !aparelhos || p.aparelhos.some(a => !a.atual);
        form.innerHTML = (aparelhos ? p.aparelhos.map(a => `<div><strong>${esc(aparelho(a.navegador || ""))}</strong>
                <p>${a.atual ? "Este aparelho" : new Date(a.atividade * 1000).toLocaleString("pt-BR")}</p></div>`).join("") : "") + (salvar ? campos.map(([key, label, type = "text"]) =>
            `<label>${label}<input class="odCampo" type="${type}" name="${key}" value="${esc(p[key] && key !== "email" ? p[key] : "")}"
             ${key === "sobrenome" ? "" : "required"} ${type === "password" ? 'autocomplete="' + (key === "current_password" ? "current" : "new") + '-password"' : ""}></label>`).join("") : "") +
            '<div role="status"></div>';
        // O botão fica no rodapé fixo da gaveta, fora do corpo que rola.
        let enviar;
        if (salvar) {
            enviar = document.createElement("button");
            enviar.className = "odBotao " + (aparelhos ? "perigo" : "principal");
            enviar.setAttribute("form", form.id);
            enviar.textContent = aparelhos ? "Sair dos Outros" : "Salvar";
        }
        const painel = window.EstudioGaveta;
        painel.abrir({ titulo, selo, corpo: form, pe: enviar, tamanho: "menor" });
        form.onsubmit = async e => {
            e.preventDefault();
            const dados = Object.fromEntries(new FormData(form));
            if (["cpf", "celular"].includes(acao)) dados.name = p.name;
            enviar.disabled = true;
            try {
                const resposta = await pedir(url, metodo, dados);
                if (!painel.el.contains(form)) return;
                painel.fechar();
                await recarregar(resposta.message || "Alterações salvas.");
            } catch (erro) {
                form.querySelector('[role=status]').textContent = erro.message;
                enviar.disabled = false;
            }
        };
    }

    window.estudioConta = async function (el, esc, atual, aba, acao) {
        const raiz = document.createElement("div");
        raiz.className = "contaStudio";
        el.replaceChildren(raiz);
        if (aba === "suporte") return window.estudioSuporte(raiz, { abas, bloco, icone, acao, atual, link });
        if (aba === "saldo") return window.estudioSaldo(raiz, { esc, atual, abas, acao, pedir, dinheiro, icone, bloco, link });
        const tema = document.querySelector("#theme");
        function sincronizar() {
            for (const botao of raiz.querySelectorAll("[data-tema]"))
                botao.setAttribute("aria-pressed", String(botao.dataset.tema === String(document.body.classList.contains("dark"))));
        }
        async function carregar(aviso = "") {
            raiz.innerHTML = abas("Perfil") + '<div role="status">Carregando perfil…</div>';
            try {
                const dados = await pedir(base);
                if (!atual()) return;
                raiz.innerHTML = abas("Perfil") + '<div role="status">' + esc(aviso) + "</div>" + perfil(dados, esc);
                sincronizar();
                raiz.onclick = e => {
                    const acao = e.target.closest("[data-editar]")?.dataset.editar;
                    if (acao) editar(acao, dados, esc, carregar);
                    if (e.target.closest('[data-tema][aria-pressed=false]')) tema.click();
                };
            } catch (erro) {
                raiz.querySelector('[role=status]').textContent = erro.message;
            }
        }
        tema.addEventListener("click", sincronizar);
        window.addEventListener("hashchange", () => tema.removeEventListener("click", sincronizar), { once:true });
        await carregar();
    };
})();
