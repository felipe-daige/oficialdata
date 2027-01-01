/* Sócios de R3: descoberta deliberada, identidade declarada e contratação independente. */
(function () {
    if (window._relatoriosSociosInstalado) return;
    window._relatoriosSociosInstalado = true;
    var solicitacoes = new Map();

    document.addEventListener('click', function (event) {
        var trigger = event.target.closest('[data-rel-socios]');
        if (!trigger) return;
        var modal = document.getElementById('rel-socios-modal');
        if (!modal || modal.open) return;
        // Cada abertura tem sua própria sequência; respostas antigas nunca alteram a seguinte.
        var controller = new AbortController();
        var base = trigger.dataset.relSocios;
        var overflow = document.body.style.overflow;
        var $ = function (id) { return modal.querySelector('#rel-socios-' + id); };
        var busca = $('busca'), selecao = $('selecao'), orcamento = $('orcamento');
        var escolha = $('escolha'), finalidade = $('finalidade'), mensagem = $('mensagem');
        var identificar = $('identificar'), confirmar = $('confirmacao'), orcar = $('orcar'), gerar = $('gerar');
        var noEstudio = !!modal.closest('#relatorios-container')?.querySelector('[data-estudio-alvos]');
        var separador = ', ';
        var socios = [], opcao = {}, resultado = null, preco = null, busy = false;
        var ativo = function () { return modal.open && modal.isConnected && !controller.signal.aborted; };
        var moeda = function (n) { return Number(n).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); };
        function limparSelecao() {
            resultado = null; preco = null; selecao.hidden = true; orcamento.hidden = true;
            confirmar.checked = false; orcar.disabled = true; $('candidatos').replaceChildren();
        }
        function socioAtual() { return socios.find(function (s) { return s.chave === escolha.value; }); }
        function atualizarBusca() {
            var s = socioAtual(), publicado = s && s.cpf_publicado;
            var info = $('preco-busca');
            if (!s) info.textContent = '';
            else if (publicado) info.textContent = 'CPF já disponível no cadastro. Identificação sem custo.';
            else if (!opcao.disponivel) info.textContent = 'Busca por nome indisponível no momento.';
            else if (noEstudio) info.textContent = 'O anexo é contratado depois.';
            else {
                info.textContent = 'Busca de CPF por nome, ';
                if (opcao.cota) info.insertAdjacentHTML('beforeend', window.seloCota(opcao.cota));
                else info.append(moeda(opcao.preco));
                info.append('. O anexo é contratado depois.');
            }
            identificar.textContent = publicado ? 'Conferir CPF do cadastro' : opcao.na_cota ? 'Usar cota e buscar CPF' : 'Pagar e buscar CPF';
            identificar.disabled = busy || !s || (!publicado && !opcao.disponivel);
            if (noEstudio) {
                if (s && !publicado && opcao.disponivel) {
                    window.rodapeRelatorioEstudio(identificar, 'Buscar CPF', opcao.na_cota ? 0 : opcao.preco, opcao.cota);
                } else {
                    identificar.closest('.rodapePreco')?.replaceWith(identificar);
                    identificar.hidden = false;
                }
            }
        }
        async function http(method, suffix, dados) {
            var response = await fetch(base + suffix, { method: method, credentials: 'same-origin', signal: controller.signal,
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') || {}).content || '' },
                body: dados ? JSON.stringify(dados) : undefined });
            var r = await response.json();
            if (!response.ok || r.success === false) throw new Error(r.error || Object.values(r.errors || {}).flat().join(' ') || r.message || 'Não foi possível concluir. Tente novamente.');
            return r;
        }
        async function executar(action) {
            if (busy) return;
            busy = true; mensagem.textContent = 'Aguarde…'; atualizarBusca(); orcar.disabled = true; gerar.disabled = true;
            escolha.disabled = true; finalidade.disabled = true; confirmar.disabled = true;
            modal.querySelectorAll('input[name="socio-cpf"]').forEach(function (el) { el.disabled = true; });
            try { await action(); }
            catch (e) { if (ativo()) mensagem.textContent = e.message; }
            finally {
                busy = false;
                if (ativo()) {
                    escolha.disabled = false; finalidade.disabled = false; confirmar.disabled = false;
                    modal.querySelectorAll('input[name="socio-cpf"]').forEach(function (el) { el.disabled = false; });
                    atualizarBusca(); atualizarConfirmacao(); gerar.disabled = !preco || (noEstudio && (preco.total == null || gerar.hidden));
                }
            }
        }
        function dadosSelecao() {
            var candidato = modal.querySelector('input[name="socio-cpf"]:checked');
            return { token_selecao: resultado && resultado.token_selecao, documento: candidato && candidato.value, identidade_confirmada: confirmar.checked };
        }
        function atualizarConfirmacao() { orcar.disabled = busy || !dadosSelecao().documento || !confirmar.checked; }
        function invalidarOrcamento() { preco = null; orcamento.hidden = true; atualizarConfirmacao(); }
        function preencherCandidatos(r) {
            limparSelecao(); resultado = r;
            if (!r.candidatos.length) { mensagem.textContent = 'Nenhum CPF compatível com o cadastro societário. Não é possível gerar o anexo.'; return; }
            r.candidatos.forEach(function (c) {
                var label = document.createElement('label'); label.className = 'rel-socios-candidato';
                var radio = document.createElement('input'); radio.type = 'radio'; radio.className = 'odMarca'; radio.name = 'socio-cpf'; radio.value = c.documento; radio.required = true;
                var texto = document.createElement('span'); texto.textContent = c.nome + separador + c.documento_formatado;
                if (c.nascimento) { var nascimento = document.createElement('small'); nascimento.textContent = 'Nascimento: ' + c.nascimento; texto.appendChild(nascimento); }
                label.append(radio, texto); $('candidatos').appendChild(label);
            });
            selecao.hidden = false; mensagem.textContent = 'Escolha e confira o CPF. Mesmo um único resultado exige confirmação.';
            selecao.scrollIntoView({ block: 'nearest' });
        }
        function anexos(pedidos) {
            var container = $('anexos'); container.replaceChildren();
            if (!pedidos.length) return;
            var h = document.createElement('h3'); h.textContent = 'Anexos desta empresa'; container.appendChild(h);
            pedidos.forEach(function (p) {
                var linha = document.createElement('div'); linha.className = 'rel-socios-anexo';
                var texto = document.createElement('span'); texto.textContent = (p.nome || p.documento) + separador + p.rotulo;
                var link = document.createElement('a'); link.className = 'rel-btn rel-btn--secundario';
                link.href = p.download_url || '/app/relatorios?pedido=' + Number(p.id); link.textContent = p.download_url ? 'Baixar anexo' : 'Ver pedido';
                if (p.download_url) { link.target = '_blank'; link.rel = 'noopener'; } else { link.setAttribute('data-link', ''); }
                linha.append(texto, link); container.appendChild(linha);
            });
        }
        function fechar() { modal.close(); }
        function restaurar() {
            controller.abort(); document.body.style.overflow = overflow;
            // O diálogo permanece no DOM entre aberturas. Desconecte o relógio ao fechar.
            if (noEstudio) identificar.closest('.rodapePreco')?.replaceWith(identificar);
            if (trigger && trigger.isConnected) trigger.focus({ preventScroll: true });
            modal.removeEventListener('close', restaurar);
        }
        modal.onkeydown = function (e) {
            if (e.key !== 'Tab') return;
            var controles = Array.from(modal.querySelectorAll('button:not(:disabled), input, select, textarea, a[href]')).filter(function (el) { return el.getClientRects().length && !el.disabled; });
            var primeiro = controles[0], ultimo = controles[controles.length - 1];
            if (e.shiftKey && document.activeElement === primeiro) { e.preventDefault(); ultimo.focus(); }
            else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primeiro.focus(); }
        };
        modal.querySelector('[data-socios-fechar]').onclick = fechar;
        modal.addEventListener('close', restaurar);
        escolha.onchange = function () { limparSelecao(); atualizarBusca(); mensagem.textContent = ''; };
        finalidade.oninput = function () { limparSelecao(); mensagem.textContent = ''; };
        selecao.onchange = function (e) { if (e.target.name === 'socio-cpf') confirmar.checked = false; invalidarOrcamento(); };
        busca.onsubmit = function (e) {
            e.preventDefault(); if (!busca.reportValidity() || identificar.disabled) return;
            executar(async function () {
                var s = socioAtual(), custo = s.cpf_publicado ? 0 : opcao.preco;
                var chave = JSON.stringify([base, s.chave, finalidade.value.trim(), custo]);
                if (!solicitacoes.has(chave)) solicitacoes.set(chave, crypto.randomUUID());
                var r = await http('POST', '/buscar', { socio: s.chave, finalidade: finalidade.value.trim(), preco_confirmado: custo, idempotencia: solicitacoes.get(chave) });
                if (!ativo()) return;
                if (r.oferta) {
                    opcao = r.oferta;
                    window.atualizarSaldoCota?.(opcao.cota);
                }
                preencherCandidatos(r);
            });
        };
        selecao.onsubmit = function (e) {
            e.preventDefault(); if (!selecao.reportValidity() || orcar.disabled) return;
            executar(async function () {
                var r = await http('POST', '/orcamento', dadosSelecao());
                if (!ativo()) return;
                preco = r.preco;
                $('preco-anexo').textContent = noEstudio ? 'Anexo Patrimonial do Sócio' : 'Anexo patrimonial do sócio: ' + r.preco_label;
                if (noEstudio) window.rodapeRelatorioEstudio(gerar, 'Gerar Anexo', preco.total);
                orcamento.hidden = false; mensagem.textContent = ''; orcamento.scrollIntoView({ block: 'nearest' });
            });
        };
        gerar.onclick = function () {
            if (!preco || !confirmar.checked || (noEstudio && (gerar.disabled || gerar.hidden))) return;
            executar(async function () {
                var r = await http('POST', '', Object.assign(dadosSelecao(), { preco_confirmado: preco.total }));
                if (!ativo()) return;
                limparSelecao(); busca.hidden = true; anexos([r.pedido]);
                mensagem.textContent = 'Anexo solicitado. Acompanhe o pedido para baixar o PDF.';
            });
        };
        busca.reset(); limparSelecao(); busca.hidden = true; $('anexos').replaceChildren();
        escolha.replaceChildren(new Option('Escolha um sócio', ''));
        document.body.style.overflow = 'hidden'; modal.showModal();
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.relatoriosSocios = function () { trigger = null; if (modal.open) modal.close(); restaurar(); };
        executar(async function () {
            var r = await http('GET', '');
            if (!ativo()) return;
            socios = r.socios; opcao = r.busca; anexos(r.anexos);
            socios.forEach(function (s) { escolha.appendChild(new Option(s.nome + (s.mascara ? separador + s.mascara : ''), s.chave)); });
            busca.hidden = !socios.length;
            mensagem.textContent = socios.length ? '' : 'Nenhum sócio pessoa física identificado no cadastro deste relatório.';
        });
    });
})();
