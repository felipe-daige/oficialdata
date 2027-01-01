window.estudioSaldo = async function (raiz, { esc, atual, abas, acao, pedir, dinheiro, icone, bloco, link }) {
    const base = "/app/investigacao/estudio/conta/saldo";
    const pix = '<svg aria-hidden="true" viewBox="0 0 24 24"><path fill="#32BCAD" stroke="none" d="M5.283 18.36a3.505 3.505 0 0 0 2.493-1.032l3.6-3.6a.684.684 0 0 1 .946 0l3.613 3.613a3.504 3.504 0 0 0 2.493 1.032h.71l-4.56 4.56a3.647 3.647 0 0 1-5.156 0L4.85 18.36ZM18.428 5.627a3.505 3.505 0 0 0-2.493 1.032l-3.613 3.614a.67.67 0 0 1-.946 0l-3.6-3.6A3.505 3.505 0 0 0 5.283 5.64h-.434l4.573-4.572a3.646 3.646 0 0 1 5.156 0l4.559 4.559ZM1.068 9.422 3.79 6.699h1.492a2.483 2.483 0 0 1 1.744.722l3.6 3.6a1.73 1.73 0 0 0 2.443 0l3.614-3.613a2.482 2.482 0 0 1 1.744-.723h1.767l2.737 2.737a3.646 3.646 0 0 1 0 5.156l-2.736 2.736h-1.768a2.482 2.482 0 0 1-1.744-.722l-3.613-3.613a1.77 1.77 0 0 0-2.444 0l-3.6 3.6a2.483 2.483 0 0 1-1.744.722H3.791l-2.723-2.723a3.646 3.646 0 0 1 0-5.156"/></svg>';
    const painel = window.EstudioGaveta;
    const cartaoSvg = icone("cartao");
    const meios = { pix, cartao: cartaoSvg, boleto: icone("doc") };
    const valores = [200, 500, 1000];
    const atalhos = (selecionado = "") => '<div class="odPilulas" aria-label="Valores Prontos">' + valores.map(v =>
        '<button type="button" class="odPilula" data-valor="' + v + '" aria-pressed="' + (Number(selecionado) === v) + '">R$&nbsp;' + v.toLocaleString("pt-BR") + '</button>').join("") + '</div>';
    const botao = (rotulo, data, classe = "") => '<button type="button" class="odBotao ' + classe + '" ' + data + '>' + rotulo + '</button>';
    const doc = d => d.documento ? '<label>CPF ou CNPJ<input name="documento" class="odCampo" required maxlength="32"></label>' : "";
    const campoValor = (name, rotulo, valor, minimo) =>
        '<label>' + rotulo + '<input type="number" required step="0.01" min="' + minimo + '" class="odCampo" name="' + name + '" value="' + esc(valor) + '"></label>';
    let dados, filtro = "", linhasExtrato = 5, geracao = 0;
    const aviso = '<div role="status"></div>';
    const mensagem = (el, texto) => el.querySelector('[role=status]').textContent = texto;
    // Trilha de 3 barras do desenho: a etapa atual e as anteriores ficam azuis.
    const etapa = n => '<ol class="saldoPassos" aria-label="Etapas do Depósito">' + ["Valor", "Pagamento", "Pronto"].map((nome, i) =>
        '<li class="' + (i < n ? "feito" : "") + '"' + (i === n - 1 ? ' aria-current="step"' : "") + '><span class="tr"><i></i></span>' + nome + '</li>').join("") + '</ol>';
    const planejado = () => link("Ver Tudo do Plano", "/app/planos?estudio=1");
    const par = (rotulo, valor) => '<div class="contaPar">' + rotulo + '<b>' + valor + '</b></div>';
    function render(d) {
        const c = d.cota;
        const r = d.recarga;
        const ativa = r?.status === "ativa";
        const livres = Math.max(0, c.limite - c.usado);
        // Membro vê o caixa da conta; depósito, cartão, recarga, plano e extrato completo são do titular.
        const titular = d.titular !== false;
        const lm = d.limite_membro;
        const depositar = titular ? botao(icone("plus") + " Depositar", "data-depositar", "principal") : "";
        // Só bandeira e final: sem "Vence em", porque o Asaas não devolve a validade do cartão.
        const cartao = d.cartao ? '<div class="saldoCartao"><span class="saldoBandeira">' + esc((d.cartao.bandeira || "Cartão").toUpperCase()) +
            '</span><strong>' + (d.cartao.final ? "Final " + esc(d.cartao.final) : esc(d.cartao.rotulo)) + '</strong></div>' : "<strong>Sem Cartão Salvo</strong>";
        raiz.innerHTML = abas("Saldo") + aviso + [
            '<div class="contaGrade saldoStudio"><div>',
            '<section class="contaBloco saldoHero"><div>Saldo Disponível<strong>' + dinheiro(d.saldo) + '</strong>' + (titular ? '<div class="saldoAcoes">' +
                depositar + atalhos() + '</div><p>Pix cai na hora. Cartão também. Boleto em até 3 dias úteis.</p>' :
                '<p>Saldo da conta. Depósitos são feitos pelo titular.</p>') +
                (lm ? par("Seu Limite de Gasto", dinheiro(lm.disponivel) + " livres de " + dinheiro(lm.teto)) : "") + '</div>' + (c.limite == null ? "" :
                '<div class="saldoCota">Cota ' + (c.diaria ? "de Hoje" : "do Ciclo") + '<b>' + livres + ' de ' + c.limite +
                ' livres</b><meter min="0" max="' + (c.limite || 1) + '" value="' + livres + '" aria-label="Consultas livres"></meter>' +
                '<span class="saldoRelogio">' + icone("clock") + '</span></div>') + '</section>',
            ...(titular ? ['<div class="saldoCartoes">',
            bloco("cartao", "Cartão Salvo", '<div class="saldoDescricao">' + cartao +
                '<p>Usado em depósitos, na recarga automática e na assinatura.</p></div><div class="contaFim">' +
                botao(d.cartao ? "Trocar Cartão" : "Adicionar Cartão", "data-cartao") + (d.cartao ? botao("Remover", "data-remover") : "") + '</div>'),
            bloco("renovar", "Recarga Automática", '<div class="saldoDescricao"><span class="odChip ' + (ativa ? "ok" : "neutro") +
                '">' + (ativa ? "Ligada" : r?.status === "pendente" ? "Aguardando Pagamento" : r ? "Pagamento Pendente" : "Desligada") + '</span><p>' +
                (ativa ? "Adiciona " + dinheiro(r.valor) + " quando o saldo fica abaixo de " + dinheiro(r.limite_creditos) + "." :
                    "Escolha quanto depositar quando o saldo baixar.") + '</p></div><div class="contaFim">' + botao("Ajustar Valores", "data-recarga") + '</div>',
                '<button type="button" class="odChave" role="switch" aria-label="Recarga Automática" aria-checked="' + ativa + '" data-chave></button>'),
            '</div>'] : []),
            bloco("list", "Extrato", '<div id="saldoExtrato"></div>' + '<div class="contaFim" data-mais hidden>' + botao("Ver Mais", "data-mais-extrato") + "</div>",
                '<div class="odPilulas saldoFiltros" aria-label="Mostrar no Extrato">' + [["", "Tudo"], ["entradas", "Entradas"], ["saidas", "Saídas"]]
                    .map(([f, nome]) => '<button class="odPilula" data-filtro="' + f + '" aria-pressed="' + (filtro === f) + '">' + nome + '</button>').join("") + "</div>"),
            '</div><div>',
            bloco("star", "Plano " + esc(d.plano), par("Mensalidade", dinheiro(d.mensalidade) + " por Mês") +
                (c.limite == null ? "" : par("Consultas", c.limite + (c.diaria ? " por dia" : " no ciclo"))) +
                (d.fora_da_cota ? par("Fora da Cota", esc(d.fora_da_cota)) : "") +
                (d.renova_em ? par("Renova em", esc(d.renova_em)) : "") + (titular ? '<div class="contaFim">' + planejado() + '</div>' : "")),
            '</div></div>',
            ...(titular ? ['<div class="odBarraCelular">' + acoesEstudio.montar("Saldo e Plano", [
                { icone: "star", titulo: "Ver Tudo do Plano", apoio: "Cotas, preços e troca de plano", href: "/app/planos?estudio=1" },
            ]) + depositar + '</div>'] : []),
        ].join("");
        extrato(d);
        // O relógio da cota é o do Estúdio (estudio-relogio-cota.js), com a referência do servidor.
        const relogio = raiz.querySelector(".saldoRelogio");
        if (relogio && window.relogioCotaEstudio) relogio.append(window.relogioCotaEstudio(c));
        else relogio?.remove();
    }
    function extrato({ extrato: linhas, ha_mais }) {
        raiz.querySelector("[data-mais]").hidden = !ha_mais;
        raiz.querySelector("#saldoExtrato").innerHTML = linhas.map(t =>
            '<div class="saldoTransacao"><time>' + esc(t.data) + '</time>' +
            (t.logo ? '<span class="odLogo"><img src="' + esc(t.logo) + '" alt="' + esc(t.orgao) + '"></span>' :
                '<i>' + (meios[t.meio] || (t.pix ? pix : icone(t.cota ? "busca" : "wallet"))) + '</i>') +
            '<strong>' + esc(t.descricao || "Movimentação") + '</strong>' + (t.cota ? '<b class="cota">' + esc(t.cota) + '</b>' :
            '<b class="' + (t.valor > 0 ? "entrada" : "") + '">' + (t.valor > 0 ? "+ " : t.valor < 0 ? "− " : "") + dinheiro(Math.abs(t.valor)) + '</b>') +
            '</div>').join("") || '<div class="saldoDescricao">Nenhuma movimentação.</div>';
    }
    async function carregar(texto = "") {
        const numero = ++geracao;
        const resposta = await pedir(base + "?linhas=" + linhasExtrato + (filtro ? "&mostrar=" + filtro : ""));
        if (!atual() || numero !== geracao) return;
        dados = resposta;
        if (!raiz.querySelector(".saldoStudio")) render(resposta);
        else if (!texto) extrato(resposta);
        else render(resposta);
        mensagem(raiz, texto);
    }
    // Rodapé fixo do desenho: Cancelar (ou Voltar) e o principal, que envia o formulário.
    function rodape(principal, [rotulo, acao] = ["Cancelar", () => painel.fechar()]) {
        const pe = document.createElement("div");
        pe.className = "saldoBotoes";
        const secundario = document.createElement("button");
        Object.assign(secundario, { type: "button", className: "odBotao", textContent: rotulo, onclick: acao });
        pe.append(secundario, ...(principal ? [principal] : []));
        return pe;
    }
    function gaveta(titulo, html, enviar, secundario) {
        const form = document.createElement("form");
        form.className = "contaForm";
        form.id = "contaForm";
        form.innerHTML = html + aviso;
        const enviarBotao = form.querySelector("button.odBotao:not([type=button])");
        enviarBotao.setAttribute("form", form.id);
        painel.abrir({ titulo, selo: "saldo", corpo: form, pe: rodape(enviarBotao, secundario), tamanho: "menor" });
        form.onsubmit = async e => {
            e.preventDefault();
            const botao = e.submitter;
            botao.disabled = true;
            try { await enviar(Object.fromEntries(new FormData(form)), form); }
            catch (erro) { mensagem(form, erro.message); }
            finally { botao.disabled = false; }
        };
        return form;
    }
    const confirmar = (titulo, texto, url) => gaveta(titulo, '<p>' + texto + '</p><button class="odBotao perigo">Confirmar</button>', async () => {
        const r = await pedir(url, "POST", {});
        painel.fechar();
        await carregar(r.mensagem || "Alterações salvas.");
    });
    // Com um pedido parado por falta de saldo, o menor valor pronto que o cobre já vem marcado.
    function recomendado() {
        const { custo } = window.pedidoGuardadoEstudio || {};
        const falta = custo / 100 - Number(dados.saldo);
        return falta > 0 ? valores.find(v => v >= falta && v >= dados.minimo) : undefined;
    }
    function deposito(valor = "", troca = false) {
        const titulo = troca ? "Cartão Salvo" : "Depositar";
        const cobre = troca ? undefined : recomendado();
        valor ||= cobre || "";
        const form = gaveta(titulo, etapa(1) + campoValor("amount", "Valor em Reais", valor, dados.minimo) + atalhos(valor) +
            (cobre ? '<p class="saldoRecomendado"><span class="recomenda">Recomendado</span><span>R$&nbsp;' + cobre.toLocaleString("pt-BR") + ' Cobre Sua Consulta de ' +
                moedaEstudio.formatarCentavos(window.pedidoGuardadoEstudio.custo) + '</span></p>' : "") +
            '<div class="saldoDepois">' + par("Saldo Agora", dinheiro(dados.saldo)) + par("Saldo Depois", '<output></output>') + '</div>' +
            (troca ? '<p>Faça um depósito com o novo cartão para salvá-lo na conta.</p>' : "") +
            '<button class="odBotao principal">Continuar</button>', ({ amount }) => pagamento(amount, troca));
        const depois = () => {
            const v = Number(form.elements.amount.value);
            form.querySelector("output").textContent = dinheiro(Number(dados.saldo) + (v > 0 ? v : 0));
            for (const b of form.querySelectorAll("[data-valor]")) b.setAttribute("aria-pressed", String(Number(b.dataset.valor) === v));
        };
        depois();
        form.oninput = depois;
        form.onclick = e => {
            const v = e.target.closest("[data-valor]")?.dataset.valor;
            if (!v) return;
            form.elements.amount.value = v;
            depois();
        };
    }
    function pagamento(amount, troca) {
        let forma = troca ? "cartao" : "pix";
        const formas = troca ? [["cartao", "Novo Cartão", cartaoSvg]] : [
            ["pix", "Pix", pix], ["cartao", "Novo Cartão", cartaoSvg], ["boleto", "Boleto", icone("doc")],
            ...(dados.cartao ? [["cartao_salvo", dados.cartao.rotulo, cartaoSvg]] : []),
        ];
        const form = gaveta(troca ? "Cartão Salvo" : "Depositar", etapa(2) + '<p>' + dinheiro(amount) + '</p><div class="saldoOpcoes" role="radiogroup" aria-label="Forma de Pagamento">' +
            formas.map(([v, nome, svg]) => '<button type="button" class="odOpcao" role="radio" data-forma="' + v +
                '" aria-checked="' + (v === forma) + '" tabindex="' + (v === forma ? 0 : -1) + '">' + svg + esc(nome) + '</button>').join("") +
            '</div>' + doc(dados) + '<button class="odBotao principal">Pagar ' + dinheiro(amount) + '</button>', async (campos, origem) => {
            const r = await pedir("/app/pagamento/asaas", "POST", { ...campos, amount: Number(amount), forma });
            if (atual() && painel.el.contains(origem) && painel.el.open) acompanhar(r, troca);
        }, ["Voltar", () => deposito(amount, troca)]);
        const radios = [...form.querySelectorAll("[data-forma]")];
        function escolher(botao) {
            forma = botao.dataset.forma;
            for (const b of radios) {
                b.setAttribute("aria-checked", String(b === botao));
                b.tabIndex = b === botao ? 0 : -1;
            }
        }
        form.onclick = e => {
            const botao = e.target.closest("[data-forma]");
            if (botao) escolher(botao);
        };
        form.onkeydown = e => {
            const i = radios.indexOf(e.target);
            const passo = { ArrowUp:-1, ArrowLeft:-1, ArrowDown:1, ArrowRight:1 }[e.key];
            if (i < 0 || !passo) return;
            e.preventDefault();
            const proximo = radios[(i + passo + radios.length) % radios.length];
            escolher(proximo);
            proximo.focus();
        };
    }
    function acompanhar(r, troca = false) {
        const caixa = document.createElement("div");
        caixa.className = "contaForm";
        painel.abrir({ titulo: troca ? "Cartão Salvo" : "Depositar", selo: "saldo", corpo: caixa, tamanho:"menor" });
        let ultimo;
        const fechar = principal => {
            const botao = document.createElement("button");
            Object.assign(botao, { type: "button", className: "odBotao" + (principal ? " principal" : ""), textContent: "Fechar", onclick: () => painel.fechar() });
            return botao;
        };
        // Quem parou por falta de saldo volta ao pedido, que ainda pede a confirmação.
        function continuar(saldo) {
            const pedido = window.pedidoGuardadoEstudio;
            if (!pedido || saldo == null || (pedido.custo ?? 0) > Math.round(Number(saldo) * 100)) return;
            caixa.insertAdjacentHTML("beforeend", '<div class="saldoPedido"><span class="ic">' + categoriasEstudio.icone(pedido.simbolo) + '</span><span><b>' +
                esc(pedido.titulo + (pedido.pessoa ? " de " + pedido.pessoa : "")) + '</b><small>Seu pedido ficou guardado</small></span></div>');
            const botao = document.createElement("button");
            Object.assign(botao, { type: "button", className: "odBotao principal", onclick: pedido.retomar,
                textContent: "Continuar a Consulta" + (pedido.custo > 0 ? ", " + moedaEstudio.formatarCentavos(pedido.custo) : "") });
            painel.pe(rodape(botao, ["Fechar", () => painel.fechar()]));
        }
        function ver(s) {
            painel.pe(fechar(true));
            if (s.saldo_liberado) {
                const c = s.comprovante || {};
                caixa.innerHTML = etapa(3) + '<div class="saldoPronto"><span>' + icone("check") + '</span><h3>' + dinheiro(c.saldo_adicionado ?? s.saldo_adicionado_reais) +
                    ' na Sua Conta</h3><p>Saldo agora <b>' + dinheiro(c.saldo_atual) + '</b>.</p></div>' + aviso;
                if (c.saldo_atual != null) document.body.dataset.saldo = c.saldo_atual;
                continuar(c.saldo_atual);
                carregar("Depósito confirmado.").catch(e => mensagem(caixa,e.message));
                return;
            }
            if (["cancelled","rejected","refunded","charged_back","overdue"].includes(s.status)) {
                caixa.innerHTML = etapa(3) + '<p>Pagamento encerrado. Confira o extrato para ver os detalhes.</p>';
                return;
            }
            const pixDados = s.point_of_interaction?.transaction_data;
            caixa.innerHTML = etapa(2) + '<strong>Aguardando Pagamento</strong>' +
                (s.mensagem ? '<p>' + esc(s.mensagem) + '</p>' : "") +
                (pixDados?.qr_code_base64 ? '<img class="saldoQr" alt="QR Code Pix" src="data:image/png;base64,' + esc(pixDados.qr_code_base64) + '">' : "") +
                (pixDados?.qr_code ? '<label>Pix Copia e Cola<input class="odCampo" readonly value="' + esc(pixDados.qr_code) + '"></label>' : "") +
                (s.boleto?.linha_digitavel ? '<label>Linha Digitável<input class="odCampo" readonly value="' + esc(s.boleto.linha_digitavel) + '"></label>' : "") +
                aviso;
            if (s.invoice_url?.startsWith("https://")) {
                const abrirPagamento = document.createElement("a");
                Object.assign(abrirPagamento, { className: "odBotao principal", target: "_blank", rel: "noopener noreferrer", href: s.invoice_url, textContent: "Abrir Pagamento" });
                const pe = document.createElement("div");
                pe.className = "saldoBotoes";
                pe.append(fechar(false), abrirPagamento);
                painel.pe(pe);
            }
            const verificar = async () => {
                if (!atual() || !painel.el.open || !painel.el.contains(caixa)) return;
                try {
                    const status = await pedir(s.status_url);
                    if (atual() && painel.el.open && painel.el.contains(caixa)) {
                        if (status.status === s.status && !status.saldo_liberado) {
                            ultimo = setTimeout(verificar, 5000);
                        } else ver(status);
                    }
                } catch (erro) {
                    mensagem(caixa, erro.message);
                    ultimo = setTimeout(verificar, 8000);
                }
            };
            if (s.status_url) ultimo = setTimeout(verificar, 5000);
        }
        painel.el.addEventListener("gaveta:fechada", () => clearTimeout(ultimo), { once:true });
        ver(r);
    }
    function recarga(editar = false) {
        const r = dados.recarga;
        gaveta("Recarga Automática", campoValor("limite_creditos", "Quando o Saldo Ficar Abaixo de", r?.limite_creditos ?? "", 0.01) +
            campoValor("valor", "Depositar", r?.valor ?? "", Math.max(5, dados.minimo)) + (!dados.cartao ? doc(dados) : "") +
            '<button class="odBotao principal">' + (editar ? "Salvar" : "Ligar Recarga") + '</button>', async (campos, origem) => {
            const url = "/app/recarga-automatica/" + (editar ? "valores" : "saldo");
            const r = await pedir(url, "POST", campos);
            if (!atual() || !painel.el.contains(origem)) return;
            if (r.status_url) acompanhar(r);
            else {
                painel.fechar();
                await carregar(r.mensagem);
            }
        });
    }
    raiz.innerHTML = abas("Saldo") + '<div role="status">Carregando saldo…</div>';
    raiz.onclick = async e => {
        const b = e.target.closest("button");
        if (!b || !dados) return;
        const d = b.dataset;
        if ("depositar" in d || "valor" in d) deposito(d.valor);
        if ("cartao" in d) deposito("", true);
        if ("remover" in d) confirmar("Remover Cartão", "Remover o cartão salvo da conta?", "/app/pagamento/meios/remover");
        if ("recarga" in d) recarga(dados.recarga?.status === "ativa");
        if ("chave" in d) {
            if (dados.recarga?.status === "ativa") confirmar("Desligar Recarga", "Desligar a recarga automática?", "/app/recarga-automatica/cancelar");
            else recarga();
        }
        if ("maisExtrato" in d) {
            linhasExtrato = Math.min(500, linhasExtrato + 20);
            b.disabled = true;
            try { await carregar(); } catch (erro) { mensagem(raiz, erro.message); }
            b.disabled = false;
        }
        if ("filtro" in d) {
            filtro = d.filtro;
            linhasExtrato = 5;
            for (const item of raiz.querySelectorAll("[data-filtro]")) item.setAttribute("aria-pressed", String(item === b));
            try { await carregar(); } catch (erro) { mensagem(raiz, erro.message); }
        }
    };
    try {
        await carregar();
        if (atual() && acao === "depositar" && dados.titular !== false) deposito();
    } catch (erro) { mensagem(raiz, erro.message); }
};
