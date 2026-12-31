"use strict";

globalThis.esqueletoEstudio = (() => {
    // Mesmos intervalos de resources/js/spa.js. O Estúdio não carrega a SPA.
    const ESPERA = 180, MINIMO = 320;
    const pendentes = new WeakMap();
    const tamanho = valor => typeof valor === "number" ? valor + "px" : valor;
    const barra = (largura, altura = ".74em") =>
        `<span aria-hidden="true" class="es-barra" style="width:${tamanho(largura)};height:${tamanho(altura)}"></span>`;
    const caixa = (largura, altura = largura, raio = 9) =>
        `<span aria-hidden="true" class="es-caixa" style="width:${tamanho(largura)};height:${tamanho(altura)};border-radius:${tamanho(raio)}"></span>`;
    const linha = (html, classe = "") =>
        `<div aria-hidden="true" class="es-linha ${classe}">${html}</div>`;
    const repetir = (quantidade, montar) => Array.from({ length: quantidade }, (_, i) => montar(i)).join("");

    // A espera de toda gaveta é esta. data-espera avisa a gaveta que a próxima tela é a mesma, já pronta.
    const naGaveta = (nome = "Conteúdo") => `<div class="passo esqueletoGaveta" role="status" aria-busy="true" data-espera>
        <span class="es-leitor">Carregando ${nome}</span><div class="esTitulo" aria-hidden="true">${barra(190, 16)}</div>
        ${repetir(4, i => `<div class="esOpcao" style="--i:${i}" aria-hidden="true">${caixa(40, 40, 10)}
        <span class="es-texto">${barra([168, 136, 184, 150][i], 14)}${barra([124, 164, 104, 140][i], 11)}</span></div>`)}</div>`;
    // O resultado por pessoa: quem foi consultado e uma linha por categoria, no tamanho das prontas.
    const categorias = nome => `<div class="passo esqueletoGaveta esCategorias" role="status" aria-busy="true" data-espera>
        <span class="es-leitor">Carregando ${nome}</span><div class="esPessoa" aria-hidden="true">${caixa(48, 48, "50%")}
        <span class="es-texto">${barra(190, 18)}${barra(132, 13)}</span></div>
        ${repetir(4, i => `<div class="esCategoria" style="--i:${i}" aria-hidden="true">${caixa(40, 38, 11)}${barra([150, 96, 118, 104][i], 15)}${barra([96, 104, 84, 110][i], 17)}</div>`)}</div>`;
    const peGaveta = () => caixa("100%", 52, 12);
    // As pessoas de uma busca que já está na tela.
    const fichas = (quantas = 5) => repetir(quantas, i => `<div class="linhaFicha" aria-hidden="true" data-espera>${caixa(40, 40, "50%")}
        <span class="es-texto">${barra([168, 132, 190, 150][i % 4], 15)}${barra(124, 12)}</span></div>`);

    function anunciar(alvo, nome) {
        const aviso = document.createElement("span");
        aviso.className = "es-leitor";
        aviso.setAttribute("role", "status");
        aviso.textContent = "Carregando " + nome;
        alvo.setAttribute("aria-busy", "true");
        alvo.append(aviso);
        function encerrar() {
            aviso.remove();
            alvo.removeAttribute("aria-busy");
            alvo.removeAttribute("data-esqueleto");
        }
        return { aviso, encerrar };
    }

    // O chamador mantém o conteúdo fixo. desenhar pode devolver HTML para o
    // bloco todo ou preencher só os espaços de dados, sem recriar controles.
    async function aguardar(alvo, promessa, { nome, desenhar, pronto, erro, atual = () => true }) {
        pendentes.get(alvo)?.();
        const { aviso, encerrar } = anunciar(alvo, nome);
        const vigente = () => pendentes.get(alvo) === cancelar && alvo.isConnected && atual();
        let desde;
        const timer = setTimeout(() => {
            if (!vigente()) return;
            desde = Date.now();
            alvo.setAttribute("data-esqueleto", "");
            const html = desenhar?.();
            if (typeof html === "string") {
                alvo.innerHTML = html;
                alvo.append(aviso);
            }
        }, ESPERA);
        function cancelar() {
            clearTimeout(timer);
            encerrar();
            pendentes.delete(alvo);
        }
        pendentes.set(alvo, cancelar);
        try {
            let dado, falha, sucesso = false;
            try {
                dado = await promessa;
                sucesso = true;
            } catch (e) {
                falha = e;
            }
            clearTimeout(timer);
            if (!vigente()) return;
            const restante = desde === undefined ? 0 : MINIMO - (Date.now() - desde);
            if (restante > 0) await new Promise(resolve => setTimeout(resolve, restante));
            if (!vigente()) return;
            if (!sucesso) {
                if (erro) return erro(falha);
                throw falha;
            }
            return pronto(dado);
        } finally {
            if (pendentes.get(alvo) === cancelar) cancelar();
        }
    }

    return { naGaveta, categorias, peGaveta, fichas, barra, caixa, linha, repetir, anunciar, aguardar };
})();
