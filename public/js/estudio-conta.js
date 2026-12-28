(() => {
    "use strict";
    const base = "/app/investigacao/estudio/conta";
    const icone = (nome) => window.iconeEstudio(nome, {
        telefone: "M6 2h12v20H6zM11 19h2",
        star: "M12 2l3 7h7l-6 5 2 8-6-5-6 5 2-8-6-5h7Z",
        chave: "M11 13a5 5 0 1 1-2-2L19 1l4 4-3 3-2-2-2 2 2 2-2 2-2-2Z",
        aparelho: "M2 3h20v14H2zM12 17v4m-5 0h10",
        cartao: "M3 5h18v14H3zM3 10h18M7 15h4",
        cadeado: "M4 10h16v11H4zM7 10V7a5 5 0 1 1 10 0v3",
        suporte: "M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0M9 9a3 3 0 1 1 4 3q-1 0-1 2m0 3h.1",
    });
    const dinheiro = valor => Number(valor).toLocaleString("pt-BR", { style:"currency", currency:"BRL" });
    async function pedir(url, method = "GET", dados) {
        const resposta = await fetch(url, {
            method, cache: "no-store",
            headers: {
                Accept: "application/json", "X-Requested-With": "XMLHttpRequest",
                "X-CSRF-TOKEN": document.querySelector("meta[name=csrf-token]").content,
                "Content-Type": "application/json",
            },
            body: JSON.stringify(dados),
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
    const iniciais = nome => nome.trim().split(/\s+/).slice(0,2).map(p => p[0]).join("").toUpperCase();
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
            <section class="contaBloco contaPessoa"><b>${esc(iniciais(nome))}</b>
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
                pode("gestor") ? `<a class="odBotao" href="/app/minha-empresa">${icone("list")}<span>Abrir<span class="contaResto"> Ficha</span></span></a>` : "",
                p.cnpj ? `<span class="contaDoc">CNPJ ${esc(p.cnpj)}</span>` : "") + "</div>") : ""}
            ${bloco("cadeado", "Acesso",
                linha("email", "E-mail de Acesso", esc(p.email), botao("Trocar", "email"), "", p.verificado ? chip("Verificado") : "") +
                // "Trocada em" só com data gravada: o cadastro não guarda quando a senha mudou.
                linha("chave", "Senha", "••••••••", botao("Trocar", "senha")) +
                (p.aparelhos ? linha("aparelho", "Aparelhos Conectados", qtd + (qtd === 1 ? " Aparelho" : " Aparelhos"), botao("Ver", "aparelhos"),
                    esc(resumoAparelhos(p.aparelhos))) : ""))}
            ${bloco("bell", "Avisos e Privacidade",
                linha("bell", "Avisos", p.whatsapp ? "E-mail e WhatsApp" : "E-mail", link("Ajustar", "/app/perfil/configuracoes")) +
                linha("arquivo", "Seus Dados", "Cópia ou Exclusão", link("Abrir", "/app/perfil/privacidade")) +
                linha("moon", "Tema", "Claro ou Escuro", '<div class="odPilulas"><button class="odPilula" data-tema="false">Claro</button><button class="odPilula" data-tema="true">Escuro</button></div>'))}
        </div><div>
            ${bloco("wallet", "Sua Conta", `
                <div class="contaPar">Plano<b>${esc(p.plano)}</b></div>
                <div class="contaPar">Saldo<b>${dinheiro(p.saldo)}</b>${titular ? link("+ Depositar", "#conta/saldo/depositar") : ""}</div>
                ${lm ? `<div class="contaPar">Seu Limite de Gasto<b>${dinheiro(lm.disponivel)} livres de ${dinheiro(lm.teto)}</b></div>` : ""}
                ${c.limite == null ? "" : `<div class="contaPar">Consultas ${c.diaria ? "de Hoje" : "no Ciclo"}<b>${livres} de ${c.limite} livres</b>
                    <meter min="0" max="${c.limite || 1}" value="${livres}" aria-label="Consultas livres"></meter></div>`}
                ${titular ? `<div class="contaFim">${link("Ver Cotas e Benefícios", "/app/planos?estudio=1")}</div>` : ""}`)}
            ${bloco("users", "Equipe", `<div class="contaAvatares"><span aria-hidden="true">${p.equipe.map(m => `<b>${esc(iniciais(m.nome))}</b>`).join("")}
                ${p.total > p.equipe.length ? `<b class="mais">+${p.total - p.equipe.length}</b>` : ""}</span>
                ${p.total} ${p.total === 1 ? "Pessoa" : "Pessoas"} na Conta</div>` +
                p.equipe.slice(0, 3).map(m => `<div class="contaPar"><span>${esc(m.nome)}</span>${esc(m.papel)}</div>`).join("") +
                (pode("gestor") ? `<div class="contaFim">${link(p.total === 1 ? "Ver Equipe" : `Ver as ${p.total} Pessoas`, "/app/perfil/equipe?estudio=1")}</div>` : ""),
                `<span class="odChip">${p.total}</span>`)}
        </div></div>`;
    }

    function editar(acao, p, esc, recarregar) {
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
        painel.abrir({ titulo, corpo: form, pe: enviar, tamanho: "menor" });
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
