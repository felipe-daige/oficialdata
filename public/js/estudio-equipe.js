// Equipe no Estúdio: a pessoa, o convite e a atividade em uma gaveta só.
(() => {
    "use strict";
    const assets = document.getElementById("equipeAssets").dataset;
    const papeis = JSON.parse(assets.papeis), padroes = JSON.parse(assets.padroes);
    const PAPEIS = { owner: ["Titular", "Dono da conta", "identidade"], admin: ["Gestor", "Usa tudo e cuida da equipe", "integridade"],
        operador: ["Operador", "Consulta e edita", "papel"], leitura: ["Só Leitura", "Vê, sem gastar", "leitura"] };
    const MODULOS = { consultas: ["Consultas", "busca"], processos: ["Processos", "processos"], clientes: ["Pessoas", "identidade"],
        documentos: ["Arquivos", "certidoes"], tarefas: ["Tarefas", "tarefa"], painel: ["Início e Alertas", "localizar"] };
    const ATIVIDADE = { navegacao: "leitura", arquivos: "baixar", consumo: "busca" };
    const esc = v => String(v ?? "").replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[c]);
    const { icone } = categoriasEstudio;
    const gaveta = () => window.EstudioGaveta;
    const no = html => { const m = document.createElement("template"); m.innerHTML = html.trim(); return m.content.firstElementChild; };

    async function pedir(url, metodo = "GET", dados) {
        const r = await fetch(url, {
            method: metodo, cache: "no-store", body: dados && JSON.stringify(dados),
            headers: { Accept: "application/json", "Content-Type": "application/json", "X-Requested-With": "XMLHttpRequest",
                "X-CSRF-TOKEN": document.querySelector("meta[name=csrf-token]").content },
        });
        const json = await r.json().catch(() => null);
        if (!r.ok || !json) throw Error(Object.values(json?.errors ?? {}).flat()[0] || (r.status < 500 && json?.message) || "Não foi possível concluir. Tente de novo.");
        return json;
    }
    function desenhar(raiz) {
        for (const el of raiz.querySelectorAll("[data-letras]")) el.outerHTML = identidadeEstudio.letras(el.dataset.letras);
        for (const el of raiz.querySelectorAll("[data-categoria]")) el.outerHTML = icone(el.dataset.categoria);
    }
    async function atualizar() {
        try {
            const r = await fetch(location.pathname + location.search, { cache: "no-store" });
            const nova = r.ok && new DOMParser().parseFromString(await r.text(), "text/html");
            const trecho = nova && nova.querySelector("#listaEquipe");
            if (!trecho) return;
            desenhar(trecho);
            document.getElementById("listaEquipe").replaceWith(trecho);
            document.getElementById("summary").innerHTML = nova.getElementById("summary").innerHTML;
        } catch {}
    }

    // Papel e acesso são os mesmos no convite e na pessoa. O gestor usa tudo, então não tem o que ligar.
    function acesso(papel, permissoes) {
        const opcoes = papeis.includes(papel) ? papeis : [papel, ...papeis];
        return `<h3>Papel</h3><div class="odPar" role="radiogroup" aria-label="Papel">${opcoes.map(p => `<button type="button" class="odOpcao" role="radio"
                data-papel="${p}" aria-checked="${p === papel}">${icone(PAPEIS[p][2])}<span><b>${PAPEIS[p][0]}</b><small>${PAPEIS[p][1]}</small></span></button>`).join("")}</div>
            <div data-acessos><h3>O Que Pode Usar</h3><div class="odItens odAcessos">${Object.entries(MODULOS).map(([m, [nome, desenho]]) =>
                `<div class="odItem">${icone(desenho)}<div class="odItemTexto"><b>${nome}</b></div>
                <button type="button" class="odChave" role="switch" aria-label="${nome}" aria-checked="${!!permissoes[m]}" data-modulo="${m}"></button></div>`).join("")}</div></div>`;
    }
    function ligarAcesso(form) {
        const chaves = [...form.querySelectorAll("[data-modulo]")];
        const papel = () => form.querySelector("[data-papel][aria-checked=true]").dataset.papel;
        const mostrar = () => { form.querySelector("[data-acessos]").hidden = papel() === "admin"; };
        mostrar();
        form.addEventListener("click", e => {
            const chave = e.target.closest("[data-modulo]"), opcao = e.target.closest("[data-papel]");
            if (chave) chave.setAttribute("aria-checked", String(chave.getAttribute("aria-checked") !== "true"));
            if (!opcao || opcao.getAttribute("aria-checked") === "true") return;
            for (const o of form.querySelectorAll("[data-papel]")) o.setAttribute("aria-checked", String(o === opcao));
            // Trocar o papel volta aos acessos de costume dele.
            for (const c of chaves) c.setAttribute("aria-checked", String(!!padroes[opcao.dataset.papel][c.dataset.modulo]));
            mostrar();
        });
        return () => ({ papel: papel(), permissoes: Object.fromEntries(chaves.map(c => [c.dataset.modulo, c.getAttribute("aria-checked") === "true"])) });
    }
    async function gravar(form, pe, acao, aviso) {
        const erro = form.querySelector("[role=alert]");
        const botoes = [...pe.querySelectorAll("button")];
        erro.textContent = "";
        botoes.forEach(b => { b.disabled = true; });
        try {
            await acao();
            if (gaveta().el.contains(form)) gaveta().fechar();
            window.avisoEstudio(aviso);
            atualizar();
        } catch (e) {
            erro.textContent = e.message;
            erro.scrollIntoView({ block: "nearest" });
        } finally { botoes.forEach(b => { b.disabled = false; }); }
    }

    function convidar(origem) {
        const papel = papeis.includes("operador") ? "operador" : papeis[0];
        const form = no(`<form class="odForm" id="equipeForm"><label>E-mail<input class="odCampo" type="email" name="email" maxlength="255" required autocomplete="off"></label>
            ${acesso(papel, padroes[papel])}<p role="alert"></p></form>`);
        const ler = ligarAcesso(form);
        const pe = no('<div class="odPeAcoes"><button type="button" class="odBotao" data-cancelar>Cancelar</button><button type="submit" form="equipeForm" class="odBotao principal">Enviar Convite</button></div>');
        gaveta().abrir({ titulo: "Convidar Pessoa", apoio: "Equipe", selo: no(icone("convite")), corpo: form, pe, tamanho: "menor", origem });
        pe.querySelector("[data-cancelar]").onclick = () => gaveta().fechar();
        form.onsubmit = e => {
            e.preventDefault();
            gravar(form, pe, () => pedir("/app/equipe/convites", "POST", { email: form.elements.email.value, ...ler() }), "Convite enviado");
        };
    }

    const linhaAtividade = a => {
        const quando = dataEstudio.quando(a.quando).replace(/^[HO]/, l => l.toLowerCase());
        const valor = a.valor ? moedaEstudio.formatarReais(a.valor) : "";
        return `<div class="odItem">${icone(ATIVIDADE[a.grupo] || "tarefa")}<div class="odItemTexto"><b>${esc(a.verbo)}</b>
            <small>${[esc(a.objeto), valor, quando].filter(Boolean).join(", ")}</small></div></div>`;
    };
    function pessoa(p, origem) {
        const l = p.limite;
        const limite = l ? `<h3>Limite de Gasto</h3><label>Quanto Esta Pessoa Pode Gastar
            <input class="odCampo" name="limite" inputmode="decimal" placeholder="Sem Limite" value="${l.teto === null ? "" : l.teto.toLocaleString("pt-BR", { minimumFractionDigits: 2 })}"></label>
            ${l.teto === null ? "" : `<p>Já gastou ${moedaEstudio.formatarReais(l.consumido)}. Restam ${moedaEstudio.formatarReais(l.disponivel)}.</p>`}` : "";
        const form = no(`<form class="odForm" id="equipeForm">${p.pode_gerir ? acesso(p.papel, p.permissoes) + limite : ""}
            <h3>Atividade</h3><div data-atividade>${p.atividade.itens.length ? `<div class="odItens">${p.atividade.itens.map(linhaAtividade).join("")}</div>`
                : "<p>Nada nos últimos 30 dias.</p>"}</div>
            ${p.atividade.paginas > 1 ? '<button type="button" class="odBotao" data-mais>Ver Mais</button>' : ""}<p role="alert"></p></form>`);
        const pe = p.pode_gerir ? no('<div class="odPeAcoes"><button type="button" class="odBotao apagar" data-remover>Remover da Equipe</button><button type="submit" form="equipeForm" class="odBotao principal">Salvar</button></div>') : null;
        gaveta().abrir({ titulo: p.nome, apoio: PAPEIS[p.papel]?.[0], selo: no(icone("identidade")), corpo: form, pe, tamanho: "menor", origem });
        let pagina = 1;
        const mais = form.querySelector("[data-mais]");
        if (mais) mais.onclick = async () => {
            mais.disabled = true;
            try {
                const { atividade } = await pedir(`/app/perfil/equipe/membro/${p.id}?estudio=1&page=${pagina + 1}`);
                pagina = atividade.pagina;
                form.querySelector("[data-atividade] .odItens").insertAdjacentHTML("beforeend", atividade.itens.map(linhaAtividade).join(""));
                mais.hidden = pagina >= atividade.paginas;
            } catch (e) { form.querySelector("[role=alert]").textContent = e.message; }
            mais.disabled = false;
        };
        if (!pe) { form.onsubmit = e => e.preventDefault(); return; }
        const ler = ligarAcesso(form);
        const antes = JSON.stringify(ler());
        const campo = form.elements.limite, limiteAntes = campo?.value;
        form.onsubmit = e => {
            e.preventDefault();
            const novo = ler(), texto = campo?.value.trim().replace(/^R\$\s*/, "");
            if (campo && texto && !/^(\d{1,3}(\.\d{3})*|\d+)(,\d{1,2})?$/.test(texto)) {
                form.querySelector("[role=alert]").textContent = "Escreva o limite em reais, como 150,00.";
                return campo.focus();
            }
            gravar(form, pe, async () => {
                if (JSON.stringify(novo) !== antes) await pedir("/app/equipe/membros/" + p.id, "PATCH", novo);
                if (campo && campo.value !== limiteAntes) await pedir(`/app/equipe/membros/${p.id}/cota`, "PATCH",
                    texto ? { cota_reais: texto.replace(/\./g, "").replace(",", ".") } : { sem_teto: true });
            }, "Alterações salvas");
        };
        pe.querySelector("[data-remover]").onclick = async () => {
            if (!await window.confirmarAcao(`Remover ${p.nome} da equipe? O acesso termina agora. O que a pessoa fez continua na conta.`, "Remover da Equipe")) return;
            gravar(form, pe, () => pedir("/app/equipe/membros/" + p.id, "DELETE"), "Pessoa removida da equipe");
        };
    }
    async function abrir(id, origem) {
        const espera = gaveta().esperar({ nome: "Pessoa", selo: no(icone("identidade")), tamanho: "menor", origem });
        try {
            const p = await pedir(`/app/perfil/equipe/membro/${id}?estudio=1`);
            if (gaveta().vigente(espera)) pessoa(p, origem);
        } catch (e) {
            if (gaveta().vigente(espera)) gaveta().falhar(espera, e.message, () => abrir(id, origem));
        }
    }

    desenhar(document);
    document.addEventListener("click", async e => {
        const alvo = e.target.closest("[data-membro], [data-convidar], [data-cancelar-convite]");
        if (!alvo) return;
        e.preventDefault();
        if (alvo.dataset.membro) return abrir(alvo.dataset.membro, alvo);
        if (alvo.hasAttribute("data-convidar")) return convidar(alvo);
        if (!await window.confirmarAcao("Cancelar este convite? O link enviado deixa de funcionar.", "Cancelar Convite")) return;
        alvo.disabled = true;
        try {
            await pedir("/app/equipe/convites/" + alvo.dataset.cancelarConvite, "DELETE");
            window.avisoEstudio("Convite cancelado");
            atualizar();
        } catch (erro) {
            alvo.disabled = false;
            window.avisoEstudio(erro.message, { estado: "falhou" });
        }
    });
})();
