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

    return { barra, caixa, linha, repetir, anunciar, aguardar };
})();
