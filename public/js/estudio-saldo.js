window.estudioSaldo = async function (raiz, { esc, atual, abas, acao, pedir, dinheiro, icone, bloco, link }) {
    const base = "/app/investigacao/estudio/conta/saldo";
    const pix = '<svg aria-hidden="true" viewBox="0 0 24 24"><path fill="#32BCAD" stroke="none" d="M5.283 18.36a3.505 3.505 0 0 0 2.493-1.032l3.6-3.6a.684.684 0 0 1 .946 0l3.613 3.613a3.504 3.504 0 0 0 2.493 1.032h.71l-4.56 4.56a3.647 3.647 0 0 1-5.156 0L4.85 18.36ZM18.428 5.627a3.505 3.505 0 0 0-2.493 1.032l-3.613 3.614a.67.67 0 0 1-.946 0l-3.6-3.6A3.505 3.505 0 0 0 5.283 5.64h-.434l4.573-4.572a3.646 3.646 0 0 1 5.156 0l4.559 4.559ZM1.068 9.422 3.79 6.699h1.492a2.483 2.483 0 0 1 1.744.722l3.6 3.6a1.73 1.73 0 0 0 2.443 0l3.614-3.613a2.482 2.482 0 0 1 1.744-.723h1.767l2.737 2.737a3.646 3.646 0 0 1 0 5.156l-2.736 2.736h-1.768a2.482 2.482 0 0 1-1.744-.722l-3.613-3.613a1.77 1.77 0 0 0-2.444 0l-3.6 3.6a2.483 2.483 0 0 1-1.744.722H3.791l-2.723-2.723a3.646 3.646 0 0 1 0-5.156"/></svg>';
    const painel = window.EstudioGaveta;
    const valores = [50, 100, 200];
    const atalhos = (selecionado = "") => '<div class="odPilulas" aria-label="Valores Prontos">' + valores.map(v =>
        '<button type="button" class="odPilula" data-valor="' + v + '" aria-pressed="' + (Number(selecionado) === v) + '">R$ ' + v + '</button>').join("") + '</div>';
    const botao = (rotulo, data, classe = "") => '<button type="button" class="odBotao ' + classe + '" ' + data + '>' + rotulo + '</button>';
    const doc = d => d.documento ? '<label>CPF ou CNPJ<input name="documento" class="odCampo" required maxlength="32"></label>' : "";
    const campoValor = (name, rotulo, valor, minimo) =>
        '<label>' + rotulo + '<input type="number" required step="0.01" min="' + minimo + '" class="odCampo" name="' + name + '" value="' + esc(valor) + '"></label>';
    let dados, filtro = "", geracao = 0;
    const aviso = '<div role="status"></div>';
    const mensagem = (el, texto) => el.querySelector('[role=status]').textContent = texto;
    const etapa = (n, nome) => '<p class="saldoEtapa">Etapa ' + n + ' de 3, ' + nome + '</p>';
    const planejado = () => link("Ver Tudo do Plano", "/app/planos?estudio=1");
    function render(d) {
        const c = d.cota;
        const r = d.recarga;
        const ativa = r?.status === "ativa";
        const livres = Math.max(0, c.limite - c.usado);
        const depositar = botao(icone("plus") + " Depositar", "data-depositar", "principal");
        raiz.innerHTML = abas("Saldo") + aviso + [
            '<div class="contaGrade saldoStudio"><div>',
            '<section class="contaBloco saldoHero"><div>Saldo Disponível<strong>' + dinheiro(d.saldo) + '</strong><div class="saldoAcoes">' +
                depositar + atalhos() + '</div><p>Pix, Cartão ou Boleto</p></div>' + (c.limite == null ? "" :
                '<div class="contaPar">Cota ' + (c.diaria ? "de Hoje" : "do Ciclo") + '<b>' + livres + ' de ' + c.limite +
                ' livres</b><meter min="0" max="' + (c.limite || 1) + '" value="' + livres + '" aria-label="Consultas livres"></meter></div>') + '</section>',
            '<div class="saldoCartoes">',
            bloco("wallet", "Cartão Salvo", '<div class="saldoDescricao"><strong>' + esc(d.cartao || "Sem Cartão Salvo") +
                '</strong><p>Usado em depósitos, na recarga automática e na assinatura.</p></div><div class="contaFim">' +
                botao(d.cartao ? "Trocar Cartão" : "Adicionar Cartão", "data-cartao") + (d.cartao ? botao("Remover", "data-remover") : "") + '</div>'),
            bloco("renovar", "Recarga Automática", '<div class="saldoDescricao"><span class="odChip ' + (ativa ? "ok" : "neutro") +
                '">' + (ativa ? "Ligada" : r?.status === "pendente" ? "Aguardando Pagamento" : r ? "Pagamento Pendente" : "Desligada") + '</span><p>' +
                (ativa ? "Adiciona " + dinheiro(r.valor) + " quando o saldo fica abaixo de " + dinheiro(r.limite_creditos) + "." :
                    "Escolha quanto depositar quando o saldo baixar.") + '</p></div><div class="contaFim">' + botao("Ajustar Valores", "data-recarga") + '</div>',
                '<button type="button" class="odChave" role="switch" aria-label="Recarga Automática" aria-checked="' + ativa + '" data-chave></button>'),
            '</div>',
            bloco("list", "Extrato", '<div id="saldoExtrato"></div><div class="contaFim">' + link("Ver Extrato Completo", "/app/saldo") + "</div>",
                '<div class="odPilulas saldoFiltros" aria-label="Mostrar no Extrato">' + [["", "Tudo"], ["entradas", "Entradas"], ["saidas", "Saídas"]]
                    .map(([f, nome]) => '<button class="odPilula" data-filtro="' + f + '" aria-pressed="' + (filtro === f) + '">' + nome + '</button>').join("") + "</div>"),
            '</div><div>',
            bloco("star", "Plano " + esc(d.plano), '<div class="contaPar">Mensalidade<b>' + dinheiro(d.mensalidade) +
                '</b></div>' + (c.limite == null ? "" : '<div class="contaPar">Consultas<b>' + c.limite + (c.diaria ? " por dia" : " no ciclo") +
                '</b></div>') + '<div class="contaFim">' + planejado() + '</div>'),
            '</div></div>',
            '<div class="odBarraCelular">' + botao(icone("more") + " Mais Ações", "data-mais") + depositar + '</div>',
            '<dialog class="odFolha" aria-labelledby="saldoFolha" closedby="any"><h2 id="saldoFolha">Mais Ações</h2>' + planejado() + link("Ver Extrato Completo", "/app/saldo") + '</dialog>',
        ].join("");
        extrato(d.extrato);
    }
    function extrato(linhas) {
        raiz.querySelector("#saldoExtrato").innerHTML = linhas.map(t =>
            '<div class="saldoTransacao"><time>' + esc(t.data) + '</time>' +
            (t.logo ? '<span class="odLogo"><img src="' + esc(t.logo) + '" alt="' + esc(t.orgao) + '"></span>' :
                '<i>' + (t.pix ? pix : icone("wallet")) + '</i>') +
            '<strong>' + esc(t.descricao || "Movimentação") + '</strong><b class="' + (t.valor > 0 ? "entrada" : "") + '">' +
            (t.valor > 0 ? "+ " : t.valor < 0 ? "− " : "") + dinheiro(Math.abs(t.valor)) + '</b></div>').join("") ||
            '<div class="saldoDescricao">Nenhuma movimentação.</div>';
    }
    async function carregar(texto = "") {
        const numero = ++geracao;
        const resposta = await pedir(base + (filtro ? "?mostrar=" + filtro : ""));
        if (!atual() || numero !== geracao) return;
        dados = resposta;
        if (!raiz.querySelector(".saldoStudio")) render(resposta);
        else if (!texto) extrato(resposta.extrato);
        else render(resposta);
        mensagem(raiz, texto);
    }
    function gaveta(titulo, html, enviar, voltar) {
        const form = document.createElement("form");
        form.className = "contaForm";
        form.id = "contaForm";
        form.innerHTML = html + aviso;
        // O botão que envia fica no rodapé fixo da gaveta.
        const enviarBotao = form.querySelector("button.odBotao:not([type=button])");
        enviarBotao.setAttribute("form", form.id);
        painel.abrir({ titulo, corpo: form, pe: enviarBotao, tamanho: "menor", voltar });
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
    function deposito(valor = "", troca = false) {
        const titulo = troca ? "Cartão Salvo" : "Depositar";
        const form = gaveta(titulo, etapa(1, "Valor") + campoValor("amount", "Valor em Reais", valor, dados.minimo) + atalhos(valor) +
            (troca ? '<p>Faça um depósito com o novo cartão para salvá-lo na conta.</p>' : "") +
            '<button class="odBotao principal">Continuar</button>', ({ amount }) => pagamento(amount, troca));
        form.onclick = e => {
            const v = e.target.closest("[data-valor]")?.dataset.valor;
            if (!v) return;
            form.elements.amount.value = v;
            for (const b of form.querySelectorAll("[data-valor]")) b.setAttribute("aria-pressed", String(b.dataset.valor === v));
        };
    }
    function pagamento(amount, troca) {
        let forma = troca ? "cartao" : "pix";
        const formas = troca ? [["cartao", "Novo Cartão", icone("wallet")]] : [
            ["pix", "Pix", pix], ["cartao", "Novo Cartão", icone("wallet")], ["boleto", "Boleto", icone("doc")],
            ...(dados.cartao ? [["cartao_salvo", dados.cartao, icone("wallet")]] : []),
        ];
        const form = gaveta(troca ? "Cartão Salvo" : "Depositar", etapa(2, "Pagamento") + '<p>' + dinheiro(amount) + '</p><div class="saldoOpcoes" role="radiogroup" aria-label="Forma de Pagamento">' +
            formas.map(([v, nome, svg]) => '<button type="button" class="odOpcao" role="radio" data-forma="' + v +
                '" aria-checked="' + (v === forma) + '" tabindex="' + (v === forma ? 0 : -1) + '">' + svg + esc(nome) + '</button>').join("") +
            '</div>' + doc(dados) + '<button class="odBotao principal">Gerar Pagamento</button>', async (campos, origem) => {
            const r = await pedir("/app/pagamento/asaas", "POST", { ...campos, amount: Number(amount), forma });
            if (atual() && painel.el.contains(origem) && painel.el.open) acompanhar(r);
        }, () => deposito(amount, troca));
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
    function acompanhar(r) {
        const caixa = document.createElement("div");
        caixa.className = "contaForm";
        painel.abrir({ titulo:"Depositar", corpo:caixa, tamanho:"menor" });
        let ultimo;
        function ver(s) {
            painel.pe();
            if (s.saldo_liberado) {
                caixa.innerHTML = etapa(3, "Pronto") + '<strong>Saldo Disponível</strong><p>' + dinheiro(s.comprovante?.saldo_atual) + '</p>' + aviso;
                carregar("Depósito confirmado.").catch(e => mensagem(caixa,e.message));
                return;
            }
            if (["cancelled","rejected","refunded","charged_back","overdue"].includes(s.status)) {
                caixa.innerHTML = etapa(3, "Pronto") + '<p>Pagamento encerrado. Confira o extrato para ver os detalhes.</p>';
                return;
            }
            const pixDados = s.point_of_interaction?.transaction_data;
            caixa.innerHTML = etapa(3, "Pronto") + '<strong>Aguardando Pagamento</strong>' +
                (s.mensagem ? '<p>' + esc(s.mensagem) + '</p>' : "") +
                (pixDados?.qr_code_base64 ? '<img class="saldoQr" alt="QR Code Pix" src="data:image/png;base64,' + esc(pixDados.qr_code_base64) + '">' : "") +
                (pixDados?.qr_code ? '<label>Pix Copia e Cola<input class="odCampo" readonly value="' + esc(pixDados.qr_code) + '"></label>' : "") +
                (s.boleto?.linha_digitavel ? '<label>Linha Digitável<input class="odCampo" readonly value="' + esc(s.boleto.linha_digitavel) + '"></label>' : "") +
                aviso;
            if (s.invoice_url?.startsWith("https://")) {
                const abrirPagamento = document.createElement("a");
                Object.assign(abrirPagamento, { className: "odBotao principal", target: "_blank", rel: "noopener noreferrer", href: s.invoice_url, textContent: "Abrir Pagamento" });
                painel.pe(abrirPagamento);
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
        if ("mais" in d) raiz.querySelector(".odFolha").showModal();
        if ("depositar" in d || "valor" in d) deposito(d.valor);
        if ("cartao" in d) deposito("", true);
        if ("remover" in d) confirmar("Remover Cartão", "Remover o cartão salvo da conta?", "/app/pagamento/meios/remover");
        if ("recarga" in d) recarga(dados.recarga?.status === "ativa");
        if ("chave" in d) {
            if (dados.recarga?.status === "ativa") confirmar("Desligar Recarga", "Desligar a recarga automática?", "/app/recarga-automatica/cancelar");
            else recarga();
        }
        if ("filtro" in d) {
            filtro = d.filtro;
            for (const item of raiz.querySelectorAll("[data-filtro]")) item.setAttribute("aria-pressed", String(item === b));
            try { await carregar(); } catch (erro) { mensagem(raiz, erro.message); }
        }
    };
    try {
        await carregar();
        if (atual() && acao === "depositar") deposito();
    } catch (erro) { mensagem(raiz, erro.message); }
};
