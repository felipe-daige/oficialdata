/* Relatórios: estado por entrada e reinicialização no histórico SPA. */
(function () {
'use strict';

window.initRelatorios = function () {
    var raiz = document.getElementById('relatorios-container');
    if (!raiz || raiz._relatoriosLigado) return;
    raiz._relatoriosLigado = true;
    var estudio = raiz.querySelector('[data-estudio-alvos]');
    var noEstudio = !!estudio;
    if (estudio?.dataset.relogioCota) window.relogioCotaEstudio?.sincronizar(JSON.parse(estudio.dataset.relogioCota));
    window.initRelatorioImovel?.();
    var dadosIniciais = JSON.parse(raiz.querySelector('[data-relatorios-iniciais]')?.textContent || '{}');
    var porId = function (id) { return id ? raiz.querySelector('#' + CSS.escape(id)) : null; };
    var transporte = new AbortController();
    var entradaRelatorios = (history.state || {}).__oficialdataSpa?.key || null;
    var restaurando = false;
    var modoRelatorio = 'novo';
    var ultimoOrcamento = null;

    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var cobertura = JSON.parse(raiz.dataset.cobertura || '{}');
    var observacoesCobertura = JSON.parse(raiz.dataset.observacoesCobertura || '{}');
    var minFinalidade = parseInt(raiz.dataset.finalidadeMin || '10', 10);
    var form = porId('rel-form');
    var doc = porId('rel-documento');
    var nome = porId('rel-nome');
    var etapa2 = porId('rel-etapa2');
    var erro = porId('rel-erro');
    var pagar = porId('rel-pagar');
    var relTipo = porId('rel-tipo');
    var precosBens = JSON.parse(raiz.dataset.precosBens || '{}');
    var extrasBens = porId('rel-empresas-extras');
    var incluirCartorios = porId('rel-incluir-cartorios');
    var ufSugestaoBens = null;
    function bensAtivo() { return relTipo.value === 'bens'; }
    function inquilinoAtivo() { return relTipo.value === 'inquilino'; }
    var finalidadeInquilino = raiz.dataset.inquilinoFinalidade || '';
    /** "2.500,00" / "2500.5" → 2500.5; vazio ou inválido → null. */
    function valorAluguel() {
        var t = (porId('rel-aluguel').value || '').replace(/[^\d,.]/g, '');
        if (t.indexOf(',') !== -1) t = t.replace(/\./g, '').replace(',', '.');
        var n = parseFloat(t);
        return isFinite(n) && n > 0 ? n : null;
    }
    var separador = ', ';
    function dinheiro(valor) {
        if (noEstudio && valor != null && Number(valor) === 0) return 'Na Cota';
        return Number(valor).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    }
    // Célula de preço: no Estúdio, o valor zero é a cota do plano e leva o selo da plataforma
    // (sem contador: a cotação do relatório não devolve as usadas).
    function precoEm(elemento, valor) {
        if (noEstudio && valor != null && Number(valor) === 0 && window.seloConsumo) elemento.innerHTML = window.seloConsumo({ tipo: 'cota' });
        else elemento.textContent = dinheiro(valor);
    }
    /* R4 com fiador (r4-inquilino.md, "Fiador"): o bloco só existe para quem o portão libera. */
    var blocoFiador = porId('rel-fiador');
    var fiadorObrigatorios = { documento: 'Informe o CPF ou CNPJ do fiador.', nome: 'Informe o nome do fiador.', matricula: 'Informe o número da matrícula do imóvel do fiador.', cartorio: 'Informe o número do cartório do imóvel do fiador.', municipio: 'Informe o município do imóvel do fiador.', uf: 'Informe a UF do imóvel do fiador.' };
    var fiadorOrcado = 'null';
    function fiadorValor(c) { var el = porId('rel-fiador-' + c); return el ? el.value.trim() : ''; }
    function fiadorPreenchido() { return !!blocoFiador && inquilinoAtivo() && ['documento', 'nome', 'nascimento', 'matricula', 'cartorio', 'municipio', 'uf'].some(function (c) { return fiadorValor(c) !== ''; }); }
    function fiadorFaltando() { return Object.keys(fiadorObrigatorios).filter(function (c) { return fiadorValor(c) === ''; }); }
    /** Corpo do fiador para orçamento e pedido; `null` sem fiador ou com dados incompletos (o pedido acusa os campos). */
    function fiadorDados() {
        if (!fiadorPreenchido()) return null;
        return { documento: digitos(fiadorValor('documento')), nome: fiadorValor('nome'), nascimento: fiadorValor('nascimento') || null,
            imovel: { matricula: fiadorValor('matricula'), cartorio: fiadorValor('cartorio'), municipio: fiadorValor('municipio'), uf: fiadorValor('uf') } };
    }
    function fiadorParaOrcamento() { return fiadorPreenchido() && fiadorFaltando().length === 0 ? fiadorDados() : null; }
    function statusFiador(texto) { var el = porId('rel-fiador-status'); if (el) el.textContent = texto || ''; }
    var tipoAtual = null;
    var timerOrcamento = null;
    var timerStatus = null;
    var pedidoAtual = null;
    var pedidos = {};
    var encerrado = false;
    (dadosIniciais.historico || []).forEach(function (p) { pedidos[p.id] = p; });

    function mostrar(el, on) { if (el) el.hidden = !on; }
    var passoAtual = 1;
    var relatorioEscolhido = false;
    var continuar = porId('rel-continuar');
    function separarItensDoEstudio(el) {
        if (!noEstudio || !el) return;
        el.style.whiteSpace = 'pre-line';
        el.textContent = el.textContent.replace(/\s*·\s*/g, '\n');
    }
    function atualizarNavegacao() {
        raiz.dataset.passoAtual = String(passoAtual);
        porId('rel-etapa-contagem').textContent = 'Etapa ' + passoAtual + ' de 5';
        raiz.querySelectorAll('[data-rel-inicial]').forEach(function (el) { mostrar(el, passoAtual === 1); });
        var alvoPronto = !!documentoOrcado && documentoOrcado === digitos(doc.value);
        continuar.disabled = !alvoPronto;
        raiz.querySelectorAll('[data-rel-passo]').forEach(function (b) {
            var passo = Number(b.dataset.relPasso);
            b.disabled = passoAtual >= 4
                ? (passo < 4 || !pedidoAtual || (passo === 5 && !pedidoAtual.pronto) || (passo === 4 && pedidoAtual.pronto))
                : (passo > 3 || (passo === 2 && !relatorioEscolhido) || (passo === 3 && !alvoPronto));
            if (passo === passoAtual) b.setAttribute('aria-current', 'step');
            else b.removeAttribute('aria-current');
        });
        var titulo = relTipo.options[relTipo.selectedIndex].text;
        porId('rel-resumo-escolhas').textContent = passoAtual >= 4 && pedidoAtual
            ? pedidoAtual.tipo_rotulo + ', ' + (pedidoAtual.nome || pedidoAtual.documento)
            : relatorioEscolhido
            ? titulo + (nome.value ? ', ' + nome.value : '')
            : 'Escolha o relatório para começar.';
        separarItensDoEstudio(porId('rel-resumo-escolhas'));
        salvarEstado();
    }
    function irParaPasso(passo, focar) {
        if (passo === 3 && (!documentoOrcado || documentoOrcado !== digitos(doc.value))) return;
        if (passo < 4) fecharPrevia();
        modoRelatorio = passo >= 4 ? 'pedido' : 'novo';
        mostrar(porId('rel-imovel-pedido'), false);
        passoAtual = passo;
        mostrar(raiz.querySelector('.rel-navegacao'), true);
        mostrar(porId('rel-modelos'), passo === 1);
        mostrar(raiz.querySelector('.rel-como'), passo === 1);
        mostrar(porId('rel-pedido'), passo === 2 || passo === 3);
        mostrar(porId('rel-andamento'), passo >= 4);
        mostrar(porId('rel-metodologia'), passo === 5 && !!pedidoAtual?.pronto);
        mostrar(porId('rel-alvo-etapa'), passo === 2);
        mostrar(porId('rel-alvo-acoes'), passo === 2);
        mostrar(etapa2, passo === 3);
        setErro(''); atualizarNavegacao();
        if (focar === false) return;
        if (passo === 3) atualizarCobertura();
        var buscaComTeclado = passo === 2 && !window.matchMedia('(max-width: 640px), (pointer: coarse)').matches;
        var destino = passo === 1 ? porId('rel-modelos-titulo') : passo === 2 ? (buscaComTeclado ? doc : porId('rel-alvo-etapa').querySelector('h3')) : passo === 3 ? etapa2.querySelector('h3') : porId('rel-andamento-titulo');
        destino.setAttribute('tabindex', buscaComTeclado ? '0' : '-1');
        destino.focus({ preventScroll: true });
        var topoVisivel = 0;
        document.querySelectorAll('.topbar, .mobile-auth-topbar').forEach(function (el) {
            if (el.getClientRects().length) topoVisivel = Math.max(topoVisivel, el.getBoundingClientRect().bottom);
        });
        var ancora = passo === 1 ? porId('rel-modelos-titulo') : raiz.querySelector('.rel-navegacao');
        ancora.style.scrollMarginTop = Math.max(0, topoVisivel) + 12 + 'px';
        ancora.scrollIntoView({ behavior: 'instant', block: 'start' });
    }
    continuar.addEventListener('click', function () { irParaPasso(3); });
    raiz.querySelectorAll('[data-rel-voltar], [data-rel-passo]').forEach(function (b) {
        b.addEventListener('click', function () { irParaPasso(Number(b.dataset.relVoltar || b.dataset.relPasso)); });
    });
    function setErro(msg) { erro.textContent = msg || ''; mostrar(erro, !!msg); }
    var camposInvalidos = {};
    function limparErroCampo(id) {
        var campo = porId(id), registro = camposInvalidos[id];
        if (!campo || !registro) return;
        campo.removeAttribute('aria-invalid');
        var descricoes = (campo.getAttribute('aria-describedby') || '').split(' ').filter(function (v) { return v && v !== registro.mensagem.id; });
        if (descricoes.length) campo.setAttribute('aria-describedby', descricoes.join(' '));
        else campo.removeAttribute('aria-describedby');
        registro.bloco.classList.remove('rel-campo--invalido');
        registro.mensagem.remove(); delete camposInvalidos[id];
        if (!Object.keys(camposInvalidos).length) setErro('');
    }
    function destacarCampo(id, mensagem) {
        var campo = porId(id);
        if (!campo || campo.closest('[hidden]')) return;
        limparErroCampo(id);
        var bloco = campo.closest('.rel-campo, .rel-aceite') || campo;
        var aviso = document.createElement('p');
        aviso.id = id + '-erro'; aviso.className = 'rel-erro-campo'; aviso.textContent = mensagem;
        bloco.appendChild(aviso); bloco.classList.add('rel-campo--invalido');
        campo.setAttribute('aria-invalid', 'true');
        campo.setAttribute('aria-describedby', ((campo.getAttribute('aria-describedby') || '') + ' ' + aviso.id).trim());
        camposInvalidos[id] = { bloco: bloco, mensagem: aviso };
    }
    function focarPrimeiroErro() {
        var id = Object.keys(camposInvalidos)[0], campo = porId(id);
        if (!campo) return false;
        if (id === 'rel-ufs') campo.setAttribute('tabindex', '-1');
        campo.focus({ preventScroll: true });
        campo.scrollIntoView({ block: 'center', behavior: 'instant' });
        return true;
    }
    form.addEventListener('input', function (e) { if (e.target.id) limparErroCampo(e.target.id); });
    form.addEventListener('change', function (e) {
        if (e.target.id) limparErroCampo(e.target.id);
        if (e.target.name === 'ufs[]' && ufsMarcadas().length) limparErroCampo('rel-ufs');
    });
    form.addEventListener('reset', function () { Object.keys(camposInvalidos).forEach(limparErroCampo); });
    function cnpjEstudio(v) {
        if (!noEstudio) return '';
        var limpo = (v || '').toUpperCase().replace(/[.\s/-]/g, '');
        return /^[A-Z0-9]{12}\d{2}$/.test(limpo) ? limpo : '';
    }
    function digitos(v) { return cnpjEstudio(v) || (v || '').replace(/\D/g, ''); }
    function ufsMarcadas() {
        return Array.prototype.map.call(raiz.querySelectorAll('#rel-ufs input:checked'), function (i) { return i.value; });
    }
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }

    function http(metodo, url, corpo) {
        return fetch(url, {
            method: metodo,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: corpo ? JSON.stringify(corpo) : undefined,
            credentials: 'same-origin',
            signal: transporte.signal
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) {
                if (encerrado || !raiz.isConnected) throw new DOMException('Tela encerrada', 'AbortError');
                if (!r.ok) {
                    var msg = j.error || (j.errors ? Object.values(j.errors)[0][0] : null) || j.message || 'Não foi possível concluir. Tente de novo.';
                    var e = new Error(msg); e.dados = j; throw e;
                }
                return j;
            });
        });
    }

    function pintarCobertura(tipo) {
        var legendaBens = porId('rel-legenda-bens');
        legendaBens.hidden = !bensAtivo();
        porId('rel-mapa-instrucao').textContent = bensAtivo()
            ? 'Verde indica disponibilidade para pesquisar imóveis, antes de executar a busca. Cada estado selecionado tem seu próprio preço. O contorno destacado e a sigla sublinhada mostram sua seleção; clique novamente para remover.'
            : 'As cores mostram as fontes disponíveis neste relatório. A cobertura se atualiza automaticamente. Certidões por solicitação dependem do prazo da origem. Estados selecionados têm contorno destacado e sigla sublinhada; clique novamente para remover.';
        if (bensAtivo()) {
            raiz.querySelector('.rel-mapa-legenda').hidden = true;
            var disponiveis = [], indisponiveis = [];
            raiz.querySelectorAll('.rel-uf').forEach(function (el) {
                var preco = precosBens[el.dataset.uf];
                var texto = preco == null ? 'Pesquisa indisponível' : 'Pesquisa disponível' + separador + dinheiro(preco);
                (preco == null ? indisponiveis : disponiveis).push(el.dataset.uf);
                el.querySelector('input').disabled = preco == null;
                if (preco == null) el.querySelector('input').checked = false;
                el.querySelector('[data-cobertura-uf]').textContent = texto;
                var estado = raiz.querySelector('[data-mapa-uf="' + el.dataset.uf + '"]');
                estado.dataset.cobertura = texto; estado.dataset.categoria = preco == null ? 'sem' : 'completo';
                estado.setAttribute('aria-label', el.dataset.uf + separador + texto);
                estado.querySelector('title').textContent = el.dataset.uf + separador + texto;
                raiz.querySelector('[data-mapa-rotulo="' + el.dataset.uf + '"]').dataset.categoria = estado.dataset.categoria;
            });
            legendaBens.querySelector('[data-bens-legenda="disponivel"]').textContent = disponiveis.join(separador) || 'Nenhum estado';
            legendaBens.querySelector('[data-bens-legenda="indisponivel"]').textContent = indisponiveis.join(separador) || 'Nenhum estado';
            return;
        }
        raiz.querySelector('.rel-mapa-legenda').hidden = false;
        raiz.querySelectorAll('#rel-ufs input').forEach(function (i) { i.disabled = false; });
        var grupos = { completo: [], certidoes: [], processos: [], sem: [] };
        raiz.querySelectorAll('.rel-uf').forEach(function (el) {
            var c = (cobertura[el.dataset.uf] || {})[tipo] || {};
            var categoria = c.certidoes && c.processos ? 'completo' : (c.certidoes ? 'certidoes' : (c.processos ? 'processos' : 'sem'));
            var texto = { completo: 'certidões e processos', certidoes: 'só certidões', processos: 'só processos', sem: 'sem cobertura online' }[categoria];
            grupos[categoria].push(el.dataset.uf);
            el.querySelector('[data-cobertura-uf]').textContent = texto;
            el.classList.toggle('rel-uf--sem', !c.certidoes && !c.processos);
            var estado = raiz.querySelector('[data-mapa-uf="' + el.dataset.uf + '"]');
            estado.dataset.cobertura = texto;
            estado.dataset.categoria = categoria;
            var rotulo = raiz.querySelector('[data-mapa-rotulo="' + el.dataset.uf + '"]');
            rotulo.dataset.categoria = categoria;
            estado.setAttribute('aria-label', el.dataset.uf + separador + texto);
            estado.querySelector('title').textContent = el.dataset.uf + separador + texto;
            estado.classList.toggle('rel-mapa__estado--sem', !c.certidoes && !c.processos);
        });
        Object.keys(grupos).forEach(function (categoria) {
            raiz.querySelector('[data-legenda-cobertura="' + categoria + '"] [data-legenda-ufs]').textContent = grupos[categoria].join(separador) || 'Nenhum estado';
        });
    }

    function atualizarMapa() {
        var escolhidas = ufsMarcadas();
        raiz.querySelectorAll('[data-mapa-uf]').forEach(function (estado) {
            var on = escolhidas.indexOf(estado.dataset.mapaUf) !== -1;
            estado.setAttribute('aria-checked', String(on));
            raiz.querySelector('[data-mapa-rotulo="' + estado.dataset.mapaUf + '"]').classList.toggle('rel-mapa__rotulo--selecionado', on);
        });
        porId('rel-ufs-selecionadas').innerHTML = escolhidas.length ? escolhidas.map(function (uf) {
            var estado = raiz.querySelector('[data-mapa-uf="' + uf + '"]');
            return '<button type="button" class="rel-mapa-chip" data-remover-uf="' + uf + '" aria-label="Remover ' + uf + '"><strong>' + uf + '</strong><span>' + esc(estado.dataset.cobertura || '') + '</span><span aria-hidden="true">×</span></button>';
        }).join('') : '<p class="rel-ajuda">Nenhum estado selecionado.</p>';
        var detalhes = porId('rel-cobertura-detalhes');
        var observacoes = bensAtivo() ? [] : escolhidas.filter(function (uf) {
            return ((cobertura[uf] || {})[tipoAtual] || {}).processos && observacoesCobertura[uf];
        }).map(function (uf) { return observacoesCobertura[uf]; });
        detalhes.textContent = observacoes.join(' ');
        detalhes.hidden = observacoes.length === 0;
    }

    function quantidadeEmpresas() {
        return ['essencial', 'completo'].indexOf(relTipo.value) !== -1 ? Number(porId('rel-aprofundar-empresas').value || 0) : 0;
    }
    function mostrarAprofundamento() {
        mostrar(porId('rel-aprofundamento'), ['essencial', 'completo'].indexOf(relTipo.value) !== -1);
    }
    function configurarCamposDoRelatorio(r) {
        ultimoOrcamento = r;
        mostrar(porId('rel-credito-opcao'), aceitaCreditoCompleto());
        var camposTjms = r.campos_tjms || [];
        mostrar(porId('rel-dados-tjms'), camposTjms.length > 0);
        raiz.querySelectorAll('[data-tjms-campo]').forEach(function (el) { el.hidden = camposTjms.indexOf(el.dataset.tjmsCampo) === -1; });
        if (camposTjms.length && !porId('rel-tjms-nome').value) porId('rel-tjms-nome').value = nome.value;

        if (r.cobertura) cobertura = r.cobertura;
        porId('rel-cobertura-prometida').textContent = 'Blocos previstos: ' + ((r.cobertura_prometida || {}).blocos || []).map(function (b) { return b.rotulo; }).join(separador);
        mostrarAprofundamento();
        tipoAtual = r.tipo_pessoa;
        etapa2.classList.toggle('rel-configuracao--bens', bensAtivo());
        mostrar(porId('rel-toolbar-bens'), bensAtivo());
        mostrar(porId('rel-detalhes-bens'), bensAtivo());
        if (bensAtivo() && r.preco && r.preco.precos_por_uf) precosBens = r.preco.precos_por_uf;
        pintarCobertura(tipoAtual);
        mostrar(porId('rel-opcoes-bens'), bensAtivo());
        porId('rel-ufs-rotulo').textContent = bensAtivo() ? 'Pesquisa em cartório (opcional)' : (inquilinoAtivo() ? 'UF do imóvel' : 'UFs do Tribunal de Justiça');
        if (inquilinoAtivo()) porId('rel-ufs-ajuda').textContent = 'Marque a UF do imóvel; ela está inclusa no preço. Outras UFs, onde o pretendente morou ou trabalhou, custam à parte. Tab e Espaço ou Enter para selecionar.';
        else porId('rel-ufs-ajuda').textContent = bensAtivo() ? 'Escolha onde pesquisar imóveis do alvo.' : 'Selecione os estados. A primeira UF está inclusa no preço.';
        if (bensAtivo()) {
            porId('rel-nacional-preco').textContent = 'Pesquisa nacional: ' + Object.keys(precosBens).length + ' UFs' + separador + dinheiro(r.preco.nacional_total) + ' de pesquisa, além do valor do relatório. MA sem preço disponível.';
            var vistos = {}; (r.base_propria || []).forEach(function (b) { if (b.uf) vistos[b.uf] = b.consultado_em; });
            porId('rel-acervo-bens').textContent = Object.keys(vistos).length ? 'Base própria: ' + Object.keys(vistos).map(function (uf) { return uf + separador + 'já visto aqui em ' + (vistos[uf] ? new Date(vistos[uf]).toLocaleDateString('pt-BR') : 'data não informada'); }).join('; ') : 'A base própria não tem imóvel anterior para este documento.';
        }
    }
    function linhasDeIdentificacao(r) {
        var id = r.identificacao || {};
        if (bensAtivo() && id.uf) ufSugestaoBens = id.uf;
        var nomeAlvo = id.nome || nome.value;
        var linhas = nomeAlvo ? ['<strong>' + esc(nomeAlvo) + '</strong>'] : [];
        if (noEstudio) {
            linhas.push('<strong>' + (tipoAtual === 'PF' ? 'CPF' : 'CNPJ') + '</strong><br>' + esc(r.documento));
            if (id.situacao) linhas.push('<strong>Situação</strong><br>' + esc(id.situacao));
            if (id.uf) linhas.push('<strong>Sede</strong><br>' + esc(id.municipio || '') + '/' + esc(id.uf));
            return linhas;
        }
        linhas.push(esc(r.documento) + ', ' + (tipoAtual === 'PF' ? 'Pessoa física' : 'Empresa') + (id.situacao ? ', ' + esc(id.situacao) : ''));
        if (origemAlvo) linhas.push(esc(origemAlvo));
        if (id.uf) linhas.push('Sede: ' + esc(id.municipio || '') + '/' + esc(id.uf));
        return linhas;
    }
    function aplicarOrcamento(r, marcarUfs) {
        configurarCamposDoRelatorio(r);
        var linhas = linhasDeIdentificacao(r);
        if (tipoAtual === 'PF' && inquilinoAtivo()) linhas.push('Nome e data de nascimento vêm do cadastro em bureau de crédito e são conferidos na Receita Federal.');
        else if (tipoAtual === 'PF' && !bensAtivo()) linhas.push('O nome e a data de nascimento são localizados na base privada e conferidos na Receita Federal. Sem UF marcada, usamos a do endereço encontrado.');
        selecionado.innerHTML = linhas.join('<br>');
        mostrar(selecionado, true);
        if (marcarUfs) {
            raiz.querySelectorAll('#rel-ufs input').forEach(function (i) { i.checked = (r.ufs || []).indexOf(i.value) !== -1; });
        }
        atualizarMapa();
        var sem = r.ufs_sem_cobertura || [];
        var avisoSem = porId('rel-sem-cobertura');
        avisoSem.textContent = sem.length ? 'Sem certidão nem processo online do Tribunal de Justiça em: ' + sem.join(', ') + '. Essas UFs aparecem no relatório como não cobertas.' : '';
        mostrar(avisoSem, sem.length > 0);
        porId('rel-preco').textContent = r.preco_label;
        var p = r.preco || {};
        mostrar(porId('rel-preco-credito'), p.credito_completo != null);
        if (p.credito_completo != null) {
            precoEm(porId('rel-preco-sem-credito'), p.total - p.credito_completo);
            precoEm(porId('rel-preco-adicional-credito'), p.credito_completo);
        }
        var comFiador = inquilinoAtivo() && Number(p.fiador_bruto || 0) > 0;
        mostrar(porId('rel-preco-fiador'), comFiador && (!noEstudio || Number(p.nosso) !== Number(p.total)));
        if (comFiador) {
            precoEm(porId('rel-preco-fiador-nosso'), p.nosso - (p.credito_completo || 0));
            if (r.emolumento_label) porId('rel-preco-fiador-cartorio').textContent = r.emolumento_label;
            else precoEm(porId('rel-preco-fiador-cartorio'), p.emolumentos || 0);
        }
        if (blocoFiador) statusFiador(comFiador ? 'Fiador incluído no preço.' : (fiadorPreenchido() ? 'Preencha CPF ou CNPJ, nome, matrícula, cartório, município e UF para incluir o fiador no preço.' : ''));
        var det = (bensAtivo() ? p.ufs : (p.ufs || 1)) + (p.ufs > 1 ? ' UFs' : ' UF');
        if (p.desconto_pct) det += separador + r.bruto_label + ' com ' + String(p.desconto_pct).replace('.', ',') + '% de desconto do plano';
        else if (p.regra === 'custo') det += separador + 'preço de custo do seu plano';
        // Sem pesquisa em cartório a base é o total, já mostrado no botão.
        mostrar(porId('rel-preco-bens'), bensAtivo() && (!noEstudio || Number(p.base_total) !== Number(p.total)));
        if (bensAtivo()) {
            det = 'Até ' + p.empresas + ' empresas' + (p.desconto_pct ? separador + p.desconto_pct + '% de desconto aplicado' : '');
            porId('rel-empresas-quantidade').textContent = 'Até ' + p.empresas + ' empresas';
            porId('rel-empresas-inclusao').textContent = Number(extrasBens.value) > 0
                ? (p.empresas - Number(extrasBens.value)) + ' incluídas + ' + Number(extrasBens.value) + ' adicionais'
                : 'Incluídas automaticamente';
            porId('rel-escopo-cartorios').textContent = !incluirCartorios.checked ? 'Sem pesquisa em cartório' : 'Cartórios nos estados escolhidos';
            porId('rel-ampliar-empresas-rotulo').textContent = 'Pesquisar mais empresas' + (Number(extrasBens.value) > 0 ? separador + 'até ' + p.empresas + ' empresas' : '');
            precoEm(porId('rel-preco-base-bens'), p.base_total);
            precoEm(porId('rel-preco-emolumentos'), p.emolumentos);
            precoEm(porId('rel-preco-taxas'), p.taxas_pesquisa);
            porId('rel-cartorios-status').textContent = p.ufs
                ? 'Cartórios: ' + p.ufs + (p.ufs === 1 ? ' estado' : ' estados') + separador + dinheiro(p.imoveis_total)
                : (incluirCartorios.checked ? 'Escolha os estados para incluir cartórios.' : noEstudio ? 'Sem pesquisa em cartório' : 'Sem cartórios, R$ 0,00');
        }
        if (p.aprofundamento) det += separador + 'até ' + p.aprofundamento.quantidade + ' empresas: ' + dinheiro(p.aprofundamento.total) + ' (incluído no total)';
        porId('rel-preco-det').textContent = det;
        pagar.disabled = false;
        if (noEstudio) window.rodapeRelatorioEstudio(pagar, 'Gerar Relatório', p.total);
        mostrar(etapa2, passoAtual === 3);
    }

    function invalidarPreco() {
        pagar.disabled = true;
        mostrar(porId('rel-preco-credito'), false);
        if (noEstudio && pagar.closest('.rodapePreco')) window.rodapeRelatorioEstudio(pagar, 'Gerar Relatório');
    }

    function orcar(marcarUfs) {
        setErro('');
        var documento = digitos(doc.value);
        var seq = ++orcamentoSeq;
        documentoOrcado = null; invalidarPreco(); identificar.disabled = true; atualizarNavegacao();
        identificar.textContent = 'Calculando preço…';
        var corpo = { documento: documento, tipo: relTipo.value, aprofundar_empresas: quantidadeEmpresas(), empresas_extras: bensAtivo() ? Number(extrasBens.value || 0) : 0 };
        if (creditoCompletoAtivo()) corpo.credito_completo = true;
        if (bensAtivo()) {
            if (!incluirCartorios.checked) corpo.ufs = [];
            else if (!marcarUfs) corpo.ufs = ufsMarcadas();
            else if (ufSugestaoBens && precosBens[ufSugestaoBens] != null) corpo.ufs = [ufSugestaoBens];
        } else if (!marcarUfs) corpo.ufs = ufsMarcadas();
        var fiadorCorpo = inquilinoAtivo() ? fiadorParaOrcamento() : null;
        if (fiadorCorpo) corpo.fiador = fiadorCorpo;
        return http('POST', '/app/relatorios/orcamento', corpo).then(function (r) {
            if (seq !== orcamentoSeq || !document.body.contains(raiz)) return;
            aplicarOrcamento(r, marcarUfs); documentoOrcado = documento; fiadorOrcado = JSON.stringify(fiadorCorpo); atualizarNavegacao();
        }).catch(function (e) { if (seq === orcamentoSeq) setErro(e.message); })
            .finally(function () {
                if (seq === orcamentoSeq) { identificar.disabled = false; atualizarEntradaExterna();
        identificar.textContent = temNome(doc.value) ? 'Buscar CPF/CNPJ fora do acervo' : 'Identificar e calcular preço'; }
            });
    }

    var sugestoes = porId('rel-sugestoes');
    var conteudoSugestoes = porId('rel-sugestoes-conteudo');
    var acoesBusca = porId('rel-busca-acoes');
    var novoDocumento = porId('rel-novo-documento');
    var adicionarNovo = porId('rel-adicionar-novo');
    var nomeNovo = porId('rel-novo-nome');
    var finNovo = porId('rel-novo-finalidade');
    var guardarNovo = porId('rel-guardar-novo');
    var novoStatus = porId('rel-novo-status');
    var documentoNovo = null, guardandoNovo = false;
    var buscaStatus = porId('rel-busca-status');
    var selecionado = porId('rel-alvo-selecionado');
    var identificar = porId('rel-identificar');
    var buscaTimer = null;
    var buscaSeq = 0;
    var hits = [];
    var ativo = -1;
    var nomeAutomatico = null;
    var origemAlvo = null;
    var pessoaEstudio = null;
    var enviandoEstudio = false;
    var orcamentoSeq = 0;
    var documentoOrcado = null;

    var opcoesDescoberta = JSON.parse(raiz.dataset.descoberta || '{}');
    var abrirDescoberta = porId('rel-abrir-descoberta');
    var painelDescoberta = porId('rel-descoberta');
    var tipoDescoberta = porId('rel-descoberta-tipo');
    var finalidadeDescoberta = porId('rel-descoberta-finalidade');
    var btnDescobrir = porId('rel-descobrir');
    var statusDescoberta = porId('rel-descoberta-status');
    var resultadosDescoberta = porId('rel-descoberta-resultados');
    var candidatosExternos = [], chaveDescoberta = null, payloadDescoberta = null, descobrindo = false;
    function pintarCandidatos() {
        resultadosDescoberta.innerHTML = candidatosExternos.map(function (c, i) {
            return '<button type="button" class="rel-candidato" data-candidato="' + i + '"><strong>' + esc(c.nome) + '</strong><span>' + esc(c.documento_formatado) + '</span>'
                + (c.nascimento || c.sexo ? '<span>' + esc([c.nascimento ? 'Nascimento: ' + c.nascimento : '', c.sexo ? 'Sexo: ' + c.sexo : ''].filter(Boolean).join(', ')) + '</span>' : '')
                + '<small>' + esc(c.origem) + '</small><b>Selecionar para o relatório →</b></button>';
        }).join('');
    }
    function limparDescoberta() {
        chaveDescoberta = null; payloadDescoberta = null; candidatosExternos = [];
        resultadosDescoberta.innerHTML = ''; statusDescoberta.textContent = '';
    }
    function atualizarEntradaExterna() {
        limparDescoberta(); mostrar(painelDescoberta, false);
        mostrar(abrirDescoberta, false); mostrar(identificar, false); mostrar(novoDocumento, false); documentoNovo = null;
    }
    function pintarDescoberta() {
        var tipo = tipoDescoberta.value, opcao = opcoesDescoberta[tipo] || {};
        var valor = Number(opcao.preco || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
        mostrar(porId('rel-descoberta-finalidade-campo'), tipo === 'PF');
        var info = porId('rel-descoberta-info');
        info.textContent = tipo === 'PF'
            ? (opcao.cota ? '' : 'Busca por nome completo, ' + valor + '. ')
                + (opcao.na_cota ? 'A busca usa a cota mesmo sem correspondências. Em caso de falha, a unidade volta para o plano.'
                    : 'A busca é cobrada mesmo sem correspondências. Em caso de falha, o valor é estornado.')
                + ' Confira nascimento e sexo para distinguir homônimos.'
            : 'Busca gratuita por razão social exata na base RFB. A cobertura inclui empresas que são sócias de outras empresas; não encontrar um CNPJ não significa que a empresa não existe.';
        if (tipo === 'PF' && opcao.cota) info.insertAdjacentHTML('afterbegin', window.seloCota(opcao.cota) + ' ');
        btnDescobrir.textContent = (tipo === 'PF' ? 'Buscar CPF, ' : 'Buscar CNPJ, ') + (opcao.na_cota ? 'Usar Cota' : valor);
        btnDescobrir.disabled = !opcao.disponivel;
        if (!opcao.disponivel) statusDescoberta.textContent = 'Busca indisponível agora. Informe o CPF/CNPJ diretamente ou tente mais tarde.';
    }
    function abrirBuscaExterna() {
        if (!temNome(doc.value)) return;
        buscaSeq++; clearTimeout(buscaTimer); fecharSugestoes(); statusBusca('');
        mostrar(sugestoes, true); mostrar(painelDescoberta, true); mostrar(acoesBusca, false); conteudoSugestoes.innerHTML = ''; mostrar(novoDocumento, false);
        pintarDescoberta(); tipoDescoberta.focus({ preventScroll: true });
    }
    // Manter o campo focado até o clique: fechar sugestões no blur deslocava o botão.
    [abrirDescoberta, identificar].forEach(function (botao) {
        botao.addEventListener('pointerdown', function (e) { e.preventDefault(); });
    });
    abrirDescoberta.addEventListener('click', abrirBuscaExterna);
    tipoDescoberta.addEventListener('change', function () { limparDescoberta(); pintarDescoberta(); });
    finalidadeDescoberta.addEventListener('input', function () { limparDescoberta(); });
    btnDescobrir.addEventListener('click', function () {
        if (descobrindo || noEstudio) return;
        var termo = doc.value.trim(), finalidade = finalidadeDescoberta.value.trim(), tipo = tipoDescoberta.value;
        if (termo.split(/\s+/).filter(Boolean).length < 2) { statusDescoberta.textContent = 'Informe o nome completo ou a razão social com pelo menos duas palavras.'; doc.focus(); return; }
        if (tipo === 'PF' && finalidade.length < minFinalidade) { statusDescoberta.textContent = 'Descreva a finalidade com pelo menos ' + minFinalidade + ' caracteres.'; finalidadeDescoberta.focus(); return; }
        var opcao = opcoesDescoberta[tipo] || {};
        if (!opcao.disponivel) return;
        var payload = { nome: termo, tipo_pessoa: tipo, finalidade: tipo === 'PF' ? finalidade : null, preco_confirmado: Number(opcao.preco || 0) };
        var serializado = JSON.stringify(payload);
        if (payloadDescoberta !== serializado || !chaveDescoberta) {
            chaveDescoberta = window.crypto.randomUUID ? window.crypto.randomUUID() : Date.now().toString(36) + '-' + Math.random().toString(36).slice(2) + '-relatorios';
            payloadDescoberta = serializado;
        }
        payload.idempotencia = chaveDescoberta;
        descobrindo = true; btnDescobrir.disabled = true; tipoDescoberta.disabled = true; doc.readOnly = true; finalidadeDescoberta.readOnly = true; identificar.disabled = true;
        statusDescoberta.textContent = 'Buscando na origem… Aguarde a resposta.'; resultadosDescoberta.innerHTML = '';
        http('POST', '/app/relatorios/descobrir-alvo', payload).then(function (r) {
            if (!document.body.contains(raiz)) return;
            if (r.oferta) {
                opcoesDescoberta[tipo] = r.oferta;
                window.atualizarSaldoCota?.(r.oferta.cota);
                pintarDescoberta();
            }
            candidatosExternos = r.candidatos || [];
            var total = Number(r.total_origem || candidatosExternos.length);
            statusDescoberta.textContent = candidatosExternos.length
                ? (candidatosExternos.length === 1 ? 'Uma correspondência encontrada.' : candidatosExternos.length + ' correspondências encontradas.') + ' Confira os dados e escolha para continuar.' + (total > candidatosExternos.length ? ' A origem informou ' + total + ' correspondências e retornou apenas parte delas.' : '')
                : (tipo === 'PJ' ? 'Nenhum CNPJ encontrado nesta base parcial. Confira a razão social exata ou informe o CNPJ diretamente.' : 'A origem não retornou CPF para este nome. ' + (r.na_cota ? 'A busca usou a cota do plano.' : 'A busca foi concluída pelo valor informado.'));
            pintarCandidatos();
        }).catch(function (e) {
            if (!document.body.contains(raiz)) return;
            if (e.dados && e.dados.tentativa_finalizada) { chaveDescoberta = null; payloadDescoberta = null; }
            statusDescoberta.textContent = e.message + (e.dados ? '' : ' Clique novamente para recuperar a mesma solicitação, sem repetir a cobrança.');
        }).finally(function () {
            descobrindo = false; tipoDescoberta.disabled = false; doc.readOnly = false; finalidadeDescoberta.readOnly = false; identificar.disabled = false;
            btnDescobrir.disabled = !opcoesDescoberta[tipo]?.disponivel;
            salvarEstado();
        });
    });
    resultadosDescoberta.addEventListener('click', function (e) {
        var botao = e.target.closest('[data-candidato]'); if (!botao) return;
        var c = candidatosExternos[Number(botao.dataset.candidato)]; if (!c) return;
        var finalidadeEscolhida = finalidadeDescoberta.value;
        doc.value = c.documento_formatado; doc.dispatchEvent(new Event('input', { bubbles: true }));
        abrirNovoDocumento();
        if (c.documento.length === 11) { nomeNovo.value = c.nome; finNovo.value = finalidadeEscolhida; }

    });

    function temNome(v) { return !cnpjEstudio(v) && /[a-zÀ-ÿ]/i.test(v || ''); }
    function normalizarTexto(v) { return String(v || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); }
    function statusBusca(msg) { buscaStatus.textContent = msg || ''; mostrar(buscaStatus, !!msg); }
    function fecharSugestoes() {
        mostrar(sugestoes, false);
        doc.setAttribute('aria-expanded', 'false');
        doc.removeAttribute('aria-activedescendant');
        hits = []; ativo = -1;
    }
    function destacar(texto, termo, numero) {
        texto = String(texto || '');
        var alvo = numero ? digitos(termo) : normalizarTexto(termo.trim());
        if (!alvo) return esc(texto);
        var chars = '', mapa = [];
        for (var i = 0; i < texto.length; i++) {
            var n = numero ? (/\d/.test(texto[i]) ? texto[i] : '') : normalizarTexto(texto[i]);
            for (var j = 0; j < n.length; j++) { chars += n[j]; mapa.push(i); }
        }
        var pos = chars.indexOf(alvo);
        if (pos === -1) return esc(texto);
        var inicio = mapa[pos], fim = mapa[pos + alvo.length - 1] + 1;
        return esc(texto.slice(0, inicio)) + '<mark>' + esc(texto.slice(inicio, fim)) + '</mark>' + esc(texto.slice(fim));
    }
    function marcarAtivo(indice) {
        if (!hits.length) return;
        ativo = (indice + hits.length) % hits.length;
        sugestoes.querySelectorAll('[role="option"]').forEach(function (el, i) {
            el.setAttribute('aria-selected', String(i === ativo));
            if (i === ativo) { doc.setAttribute('aria-activedescendant', el.id); el.scrollIntoView({ block: 'nearest' }); }
        });
    }
    function buscarAlvos() {
        clearTimeout(buscaTimer);
        var termo = doc.value.trim();
        var letras = (termo.match(/[a-zÀ-ÿ]/gi) || []).length;
        var numero = !temNome(termo);
        if ((numero && digitos(termo).length < 4) || (!numero && letras < 2)) {
            fecharSugestoes(); statusBusca(''); return Promise.resolve();
        }
        var seq = ++buscaSeq;
        fecharSugestoes(); statusBusca('Buscando no seu acervo…');
        doc.setAttribute('aria-busy', 'true');
        return http('GET', '/app/relatorios/alvos?busca=' + encodeURIComponent(termo)).then(function (r) {
            if (seq !== buscaSeq || !document.body.contains(raiz)) return;
            hits = r.data || []; ativo = -1;
            statusBusca(hits.length ? '' : 'Nenhum alvo encontrado no seu acervo.');
            conteudoSugestoes.innerHTML = '<div class="rel-sug-cab">' + (hits.length ? (r.aproximada ? 'Nomes parecidos no seu acervo' : 'No seu acervo') : 'Buscar ou adicionar') + '</div>'
                + '<div role="listbox" id="rel-sugestoes-lista" aria-label="Pessoas e empresas do seu acervo">'
                + hits.map(function (h, i) {
                    var iniciais = (h.nome || '').split(/\s+/).filter(Boolean).slice(0, 2).map(function (v) { return v[0]; }).join('');
                    var inicio = '<div class="rel-sug-item" role="option" id="rel-sug-' + i + '" aria-selected="false" data-indice="' + i + '">'
                        + '<span class="rel-sug-avatar" aria-hidden="true">' + esc(iniciais.toUpperCase()) + '</span>'
                        + '<div class="rel-sug-id"><strong>' + destacar(h.nome, termo, false) + '</strong><span>' + destacar(h.documento_formatado, numero ? termo : '', numero);
                    var acao = '<span class="rel-sug-acao" aria-hidden="true">Selecionar</span></div>';
                    if (noEstudio) {
                        var local = [h.municipio, h.uf].filter(Boolean).join('/');
                        return inicio + (local ? '<br>' + esc(local) : '') + '</span>'
                            + '<span class="rel-sug-origem">' + (h.tipo_pessoa === 'PF' ? 'Pessoa Física' : 'Empresa') + '</span></div>'
                            + acao;
                    }
                    return inicio
                        + (h.municipio || h.uf ? ', ' + esc([h.municipio, h.uf].filter(Boolean).join('/')) : '') + '</span>'
                        + '<span class="rel-sug-origem">' + esc(h.origem) + ', ' + (h.tipo_pessoa === 'PF' ? 'Pessoa física' : 'Empresa') + '</span></div>'
                        + acao;
                }).join('') + '</div><div class="rel-sug-rod">↑ ↓ para escolher, Enter para selecionar, Esc para fechar</div>';
            separarItensDoEstudio(conteudoSugestoes.querySelector('.rel-sug-rod'));
            pintarAcaoNova(termo);
            mostrar(sugestoes, true); doc.setAttribute('aria-expanded', 'true');
            if (hits.length === 1) marcarAtivo(0);
        }).catch(function (e) {
            if (seq === buscaSeq) { fecharSugestoes(); conteudoSugestoes.innerHTML = ''; pintarAcaoNova(termo); mostrar(sugestoes, !acoesBusca.hidden); statusBusca('Não foi possível buscar no acervo. ' + e.message); }
        }).finally(function () { if (seq === buscaSeq) doc.removeAttribute('aria-busy'); });
    }
    function preencherPessoaSelecionada(h, pessoaId) {
        ufSugestaoBens = h.uf || null;
        buscaSeq++; clearTimeout(buscaTimer); doc.removeAttribute('aria-busy');
        doc.value = h.documento_formatado;
        nome.value = h.nome; nomeAutomatico = h.nome;
        pessoaEstudio = pessoaId || null;
        if (noEstudio) {
            origemAlvo = null;
            selecionado.innerHTML = '<strong>' + esc(h.nome) + '</strong><br>' + esc(h.documento_formatado);
            return;
        }
        origemAlvo = h.origem + ' do seu acervo';
        selecionado.innerHTML = '<strong>' + esc(h.nome) + '</strong><br>' + esc(h.documento_formatado) + ', ' + esc(h.origem) + ' do seu acervo';
    }
    function escolherAlvo(h, pessoaId) {
        if (!h) return;
        preencherPessoaSelecionada(h, pessoaId);
        mostrar(selecionado, true); fecharSugestoes(); statusBusca(''); mostrar(painelDescoberta, false); mostrar(abrirDescoberta, false);
        mostrar(identificar, false); identificar.textContent = 'Identificar e calcular preço';
        doc.focus({ preventScroll: true });
        mostrar(etapa2, false); tipoAtual = null; documentoOrcado = null;
        orcar(true);
    }
    sugestoes.addEventListener('pointerdown', function (e) { if (e.target.closest('[role="option"]')) e.preventDefault(); });
    sugestoes.addEventListener('click', function (e) { var item = e.target.closest('[data-indice]'); if (item) escolherAlvo(hits[Number(item.dataset.indice)]); });
    sugestoes.addEventListener('mousemove', function (e) {
        var item = e.target.closest('[data-indice]'); if (item && ativo !== Number(item.dataset.indice)) marcarAtivo(Number(item.dataset.indice));
    });
    function pintarAcaoNova(termo) {
        var numero = digitos(termo), porNome = temNome(termo);
        var completo = !porNome && (numero.length === 11 || numero.length === 14);
        var existe = hits.some(function (h) { return h.documento === numero; });
        mostrar(abrirDescoberta, !noEstudio && porNome);
        mostrar(adicionarNovo, (completo && !existe) || (noEstudio && porNome));
        mostrar(acoesBusca, porNome || (completo && !existe));
        if (noEstudio) {
            adicionarNovo.setAttribute('aria-haspopup', 'dialog');
            adicionarNovo.innerHTML = '<strong><span aria-hidden="true">+</span> Adicionar Alvo</strong>';
            return;
        }
        adicionarNovo.innerHTML = '<strong>+ Adicionar ' + esc(termo) + ' ao acervo</strong><span>Documento novo, guardar e usar no relatório</span>';
    }
    function selecionarGuardado(h) {
        ufSugestaoBens = h.uf || null;
        nome.value = h.nome; nomeAutomatico = h.nome;
        origemAlvo = h.origem || 'No seu acervo';
        selecionado.innerHTML = '<strong>' + esc(h.nome) + '</strong><br>' + esc(doc.value) + ', ' + esc(h.origem || 'No seu acervo');
        mostrar(selecionado, true); fecharSugestoes(); mostrar(novoDocumento, false); statusBusca('');
        if (finNovo.value.trim()) porId('rel-finalidade').value = finNovo.value.trim();
        orcar(true);
    }
    function abrirNovoDocumento() {
        var numero = digitos(doc.value);
        if (guardandoNovo) return;
        if (noEstudio) {
            if (!window.EstudioAlvos) return setErro('Não foi possível abrir Adicionar Alvo. Tente novamente.');
            var termo = doc.value.trim(), porNome = temNome(termo);
            buscaSeq++; clearTimeout(buscaTimer); doc.removeAttribute('aria-busy');
            fecharSugestoes(); statusBusca('');
            window.EstudioAlvos.abrir({
                tipo: porNome ? undefined : numero.length === 11 ? 'cpf' : 'cnpj',
                valor: porNome ? '' : termo, nome: porNome ? termo : '', origem: doc,
                aoUsar: function (alvo) {
                    if (!encerrado && raiz.isConnected) escolherAlvo(alvo, alvo.id);
                },
            });
            return;
        }
        if (![11, 14].includes(numero.length)) return;
        var atual = doc.value, seq = ++buscaSeq;
        clearTimeout(buscaTimer); doc.removeAttribute('aria-busy');
        documentoNovo = numero; nomeNovo.value = ''; novoStatus.textContent = ''; finNovo.value = '';
        mostrar(novoDocumento, true); mostrar(nomeNovo.parentElement, numero.length === 11); mostrar(guardarNovo, numero.length === 11);
        mostrar(porId('rel-novo-finalidade-campo'), numero.length === 11);
        porId('rel-novo-titulo').textContent = 'Adicionar ' + atual + ' ao acervo';
        mostrar(sugestoes, true); mostrar(acoesBusca, false); conteudoSugestoes.innerHTML = ''; mostrar(painelDescoberta, false);
        if (numero.length === 14) {
            novoStatus.textContent = 'Conferindo a ficha pública…'; adicionarNovo.disabled = true; guardandoNovo = true; doc.readOnly = true;
            http('POST', '/app/consultas/alvos/carteira', { documentos: [numero] }).then(function (r) {
                if (seq !== buscaSeq || doc.value !== atual || !document.body.contains(raiz)) return;
                var h = (r.resultados || [])[0];
                if (!h || !['criado', 'existente'].includes(h.status)) throw new Error(h && h.motivo || r.error || 'Não foi possível guardar este CNPJ.');
                selecionarGuardado(h);
            }).catch(function (e) { if (seq === buscaSeq) { mostrar(novoDocumento, true); mostrar(guardarNovo, false); mostrar(porId('rel-novo-finalidade-campo'), false); novoStatus.textContent = e.message; } })
                .finally(function () { adicionarNovo.disabled = false; guardandoNovo = false; doc.readOnly = false; });
            return;
        }
        mostrar(novoDocumento, true); mostrar(guardarNovo, true); mostrar(porId('rel-novo-finalidade-campo'), true);
        porId('rel-novo-titulo').textContent = 'Adicionar ' + atual + ' ao acervo';
        nomeNovo.focus({ preventScroll: true });
    }
    adicionarNovo.addEventListener('click', abrirNovoDocumento);
    guardarNovo.addEventListener('click', function () {
        if (noEstudio || guardandoNovo || documentoNovo !== digitos(doc.value)) return;
        var nomeInformado = nomeNovo.value.trim(), finalidade = finNovo.value.trim(), numero = documentoNovo, seq = buscaSeq;
        if (!nomeInformado || finalidade.length < minFinalidade) { novoStatus.textContent = 'Informe o nome completo e a finalidade com pelo menos ' + minFinalidade + ' caracteres.'; return; }
        guardandoNovo = true; guardarNovo.disabled = true; doc.readOnly = true;
        http('POST', '/app/consulta/nova/alvo/resolver', { documento: numero }).then(function (r) {
            if (!r.success) throw new Error(r.error || 'Não foi possível conferir o documento.');
            if (r.status === 'existente') return r;
            return http('POST', '/app/consulta/nova/alvo/resolver', { documento: numero, nome: nomeInformado, finalidade: finalidade, associacao: 'novo_cliente' });
        }).then(function (r) {
            if (!r.success) throw new Error(r.error || 'Não foi possível guardar o documento.');
            if (seq === buscaSeq && numero === digitos(doc.value) && document.body.contains(raiz)) selecionarGuardado(r);
        }).catch(function (e) { if (seq === buscaSeq) novoStatus.textContent = e.message; })
            .finally(function () { guardandoNovo = false; guardarNovo.disabled = false; doc.readOnly = false; });
    });

    function identificarAlvo() {
        if (temNome(doc.value)) return noEstudio ? abrirNovoDocumento() : abrirBuscaExterna();
        var d = digitos(doc.value);
        if (d.length !== 11 && d.length !== 14) { setErro('Informe um CPF/CNPJ completo ou selecione um alvo encontrado no acervo.'); doc.focus(); return; }
        var h = noEstudio && hits.find(function (h) { return h.documento === d; });
        if (h) return escolherAlvo(h);
        buscaSeq++; clearTimeout(buscaTimer); doc.removeAttribute('aria-busy'); fecharSugestoes(); statusBusca('');
        abrirNovoDocumento();
    }
    identificar.addEventListener('click', identificarAlvo);
    doc.addEventListener('input', function (e) {
        if (!e.isComposing && window.CamposConsulta) window.CamposConsulta.aplicarMascaraEntrada(doc, 'documento');
        orcamentoSeq++; documentoOrcado = null; tipoAtual = null;
        buscaSeq++; clearTimeout(buscaTimer); clearTimeout(timerOrcamento);
        identificar.disabled = false; doc.removeAttribute('aria-busy');
        mostrar(etapa2, false); mostrar(selecionado, false); fecharSugestoes(); statusBusca(''); setErro('');
        if (nomeAutomatico !== null && nome.value === nomeAutomatico) nome.value = '';
        raiz.querySelectorAll('[data-tjms-campo] input, [data-tjms-campo] select').forEach(function (el) { el.value = ''; });
        nomeAutomatico = null; ufSugestaoBens = null;
        origemAlvo = null; pessoaEstudio = null;
        atualizarEntradaExterna(); atualizarNavegacao();
        identificar.textContent = temNome(doc.value) ? 'Buscar CPF/CNPJ fora do acervo' : 'Identificar e calcular preço';
        if (!e.isComposing) buscaTimer = setTimeout(buscarAlvos, 250);
    });
    doc.addEventListener('compositionend', function () { doc.dispatchEvent(new Event('input', { bubbles: true })); });
    doc.addEventListener('focus', function () {
        if (noEstudio && !selecionado.hidden) return;
        if (hits.length) { mostrar(sugestoes, true); doc.setAttribute('aria-expanded', 'true'); }
        else if (doc.value.trim().length >= 2 && !documentoOrcado) { clearTimeout(buscaTimer); buscaTimer = setTimeout(buscarAlvos, 250); }
    });
    doc.addEventListener('blur', function () {
        buscaSeq++; clearTimeout(buscaTimer); doc.removeAttribute('aria-busy');
        // Como em Consultas, a prévia continua aberta para escolher ou guardar um alvo.
        doc.removeAttribute('aria-activedescendant');
    });
    doc.addEventListener('keydown', function (e) {
        if (e.isComposing) return;
        var aberto = !sugestoes.hidden && hits.length;
        if (e.key === 'ArrowDown' && aberto) { e.preventDefault(); marcarAtivo(ativo + 1); return; }
        if (e.key === 'ArrowUp' && aberto) { e.preventDefault(); marcarAtivo(ativo < 0 ? hits.length - 1 : ativo - 1); return; }
        if (e.key === 'Escape') { e.preventDefault(); buscaSeq++; clearTimeout(buscaTimer); fecharSugestoes(); statusBusca(''); doc.removeAttribute('aria-busy'); return; }
        if (e.key === 'Enter') {
            e.preventDefault();
            if (aberto && ativo >= 0) escolherAlvo(hits[ativo]);
            else if (aberto) marcarAtivo(0);
            else identificarAlvo();
        }
    });
    function alternarUf(uf) {
        var input = raiz.querySelector('#rel-ufs input[value="' + uf + '"]');
        if (!input || input.disabled || !tipoAtual) return;
        input.checked = !input.checked;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }
    porId('rel-ufs').addEventListener('click', function (e) {
        var estado = e.target.closest('[data-mapa-uf], [data-mapa-rotulo], [data-remover-uf]');
        if (estado) alternarUf(estado.dataset.mapaUf || estado.dataset.mapaRotulo || estado.dataset.removerUf);
    });
    porId('rel-ufs').addEventListener('keydown', function (e) {
        var estado = e.target.closest('[data-mapa-uf]');
        if (estado && (e.key === ' ' || e.key === 'Enter')) { e.preventDefault(); alternarUf(estado.dataset.mapaUf); }
    });
    ['focusin', 'focusout'].forEach(function (evento) {
        porId('rel-ufs').addEventListener(evento, function (e) {
            var estado = e.target.closest('[data-mapa-uf]');
            if (estado) raiz.querySelector('[data-mapa-rotulo="' + estado.dataset.mapaUf + '"]').classList.toggle('rel-mapa__rotulo--foco', evento === 'focusin');
        });
    });
    porId('rel-ufs').addEventListener('change', function () {
        if (bensAtivo() && ufsMarcadas().length) incluirCartorios.checked = true;
        atualizarMapa();
        orcamentoSeq++; documentoOrcado = null; invalidarPreco();
        clearTimeout(timerOrcamento);
        timerOrcamento = setTimeout(function () { orcar(false); }, 250);
    });

    function aceitaCreditoCompleto() {
        return ['completo', 'inquilino'].includes(relTipo.value);
    }
    function creditoCompletoAtivo() {
        return aceitaCreditoCompleto() && porId('rel-credito-completo')?.checked;
    }
    porId('rel-credito-completo')?.addEventListener('change', function () { orcar(false); });

    function trocarRelatorio() {
        mostrar(porId('rel-credito-opcao'), aceitaCreditoCompleto());
        if (!aceitaCreditoCompleto() && porId('rel-credito-completo')) porId('rel-credito-completo').checked = false;
        orcamentoSeq++; documentoOrcado = null; invalidarPreco();
        porId('rel-pedido-titulo').textContent = bensAtivo() ? 'Nova busca de bens' : (inquilinoAtivo() ? 'Novo relatório do inquilino' : (relTipo.value === 'completo' ? 'Novo relatório Completo' : 'Novo relatório Essencial'));
        mostrar(porId('rel-opcoes-bens'), bensAtivo());
        mostrarAprofundamento();
        mostrar(porId('rel-opcoes-inquilino'), inquilinoAtivo());
        var fin = porId('rel-finalidade');
        if (inquilinoAtivo() && !fin.value.trim()) fin.value = finalidadeInquilino;
        else if (!inquilinoAtivo() && fin.value.trim() === finalidadeInquilino) fin.value = '';
        if (window.campoMotivo) window.campoMotivo.atualizar(fin);
        if (tipoAtual) { pintarCobertura(tipoAtual); orcar(true); }
    }
    relTipo.addEventListener('change', trocarRelatorio);
    function escolherRelatorio(tipo) {
        if (pedidoAtual && passoAtual >= 4) pedidoAtual = null;
        var mudou = relTipo.value !== tipo;
        if (tipo === 'bens') {
            incluirCartorios.checked = true;
            porId('rel-opcoes-pesquisa').open = false;
            porId('rel-ampliar-empresas').open = Number(extrasBens.value) > 0;
        }
        relTipo.value = tipo; relatorioEscolhido = true;
        if (mudou) trocarRelatorio();
        else if (tipo === 'bens' && tipoAtual) orcar(true);
        irParaPasso(2);
    }
    porId('rel-novo').addEventListener('click', function () { escolherRelatorio('essencial'); });
    var novoCompleto = porId('rel-novo-completo');
    if (novoCompleto) novoCompleto.addEventListener('click', function () { escolherRelatorio('completo'); });
    var novoInquilino = porId('rel-novo-inquilino');
    if (novoInquilino) novoInquilino.addEventListener('click', function () { escolherRelatorio('inquilino'); });
    var novoBens = porId('rel-novo-bens');
    if (novoBens) novoBens.addEventListener('click', function () { escolherRelatorio('bens'); });
    porId('rel-aprofundar-empresas').addEventListener('change', function () { if (digitos(doc.value).length >= 11) orcar(false); });
    // Mexer no fiador muda o preço: o pagamento fica travado até o orçamento novo voltar.
    if (blocoFiador) blocoFiador.addEventListener('input', function (ev) {
        if (ev.target && ev.target.id) limparErroCampo(ev.target.id);
        orcamentoSeq++; invalidarPreco(); clearTimeout(timerOrcamento);
        // `tipoAtual` (e não `documentoOrcado`): um orçamento recusado zera o segundo, e corrigir o
        // fiador tem de refazer o preço sem obrigar a identificar o alvo de novo.
        timerOrcamento = setTimeout(function () { if (tipoAtual) orcar(false); }, 400);
    });
    extrasBens.addEventListener('input', function () { orcamentoSeq++; documentoOrcado = null; invalidarPreco(); clearTimeout(timerOrcamento); timerOrcamento = setTimeout(function () { if (tipoAtual) orcar(false); }, 250); });
    function selecionarBens(todas) {
        limparErroCampo('rel-ufs');
        incluirCartorios.checked = todas;
        raiz.querySelectorAll('#rel-ufs input').forEach(function (i) { i.checked = todas && precosBens[i.value] != null; });
        atualizarMapa(); orcar(false);
    }
    porId('rel-todas-bens').addEventListener('click', function () { selecionarBens(true); });
    porId('rel-limpar-bens').addEventListener('click', function () { selecionarBens(false); });
    incluirCartorios.addEventListener('change', function () {
        limparErroCampo('rel-ufs');
        if (incluirCartorios.checked) orcar(true);
        else selecionarBens(false);
    });

    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        if (noEstudio && enviandoEstudio) return;
        if (passoAtual !== 3) { if (!continuar.disabled) irParaPasso(3); else identificarAlvo(); return; }
        if (noEstudio && (pagar.disabled || pagar.hidden)) return;
        if (!sugestoes.hidden && !novoDocumento.hidden) { guardarNovo.click(); return; }
        if (etapa2.hidden || !documentoOrcado || documentoOrcado !== digitos(doc.value)) { identificarAlvo(); return; }
        if (inquilinoAtivo() && JSON.stringify(fiadorParaOrcamento()) !== fiadorOrcado) { orcar(false); return; }
        var fin = porId('rel-finalidade').value.trim();
        Object.keys(camposInvalidos).forEach(limparErroCampo);
        if (fin.length < minFinalidade) destacarCampo('rel-finalidade', 'Descreva a finalidade com pelo menos ' + minFinalidade + ' caracteres.');
        if (ufsMarcadas().length === 0 && ((bensAtivo() && incluirCartorios.checked) || (!bensAtivo() && tipoAtual === 'PJ') || quantidadeEmpresas() > 0 || inquilinoAtivo())) {
            destacarCampo('rel-ufs', inquilinoAtivo() ? 'Marque a UF do imóvel.' : 'Selecione ao menos um estado para a pesquisa.');
        }
        if (inquilinoAtivo()) {
            if (valorAluguel() === null) destacarCampo('rel-aluguel', 'Informe o valor do aluguel.');
            if (!porId('rel-aceite').checked) destacarCampo('rel-aceite', 'Confirme que o pretendente autorizou a análise.');
            if (fiadorPreenchido()) {
                fiadorFaltando().forEach(function (c) { destacarCampo('rel-fiador-' + c, fiadorObrigatorios[c]); });
                if (fiadorFaltando().length) blocoFiador.open = true;
            }
        }
        if (focarPrimeiroErro()) {
            setErro('Preencha os campos destacados para gerar o relatório.');
            return;
        }
        var rotuloPagar = pagar.textContent;
        pagar.disabled = true; pagar.textContent = 'Gerando…';
        var pedido = { tipo: relTipo.value, aprofundar_empresas: quantidadeEmpresas(), empresas_extras: bensAtivo() ? Number(extrasBens.value || 0) : 0, documento: digitos(doc.value), nome: nome.value.trim() || null, dados_tjms: Object.fromEntries(((ultimoOrcamento || {}).campos_tjms || []).map(function (campo) { return [campo, porId('rel-tjms-' + campo).value.trim() || null]; })), ufs: ufsMarcadas(), finalidade: fin, aluguel: inquilinoAtivo() ? valorAluguel() : null, aceite: inquilinoAtivo() && porId('rel-aceite').checked, fiador: inquilinoAtivo() ? fiadorDados() : null };
        if (creditoCompletoAtivo()) Object.assign(pedido, { credito_completo: true, preco_confirmado: ultimoOrcamento?.preco?.total });
        function gerar() { return http('POST', '/app/relatorios', pedido); }
        // Só Adicionar Alvo fornece um id de pessoa. A busca compartilhada identifica pelo documento.
        function prepararPessoa() {
            enviandoEstudio = true;
            return http('POST', '/app/investigacao/estudio/consultas/alvos', {
                previa: false, finalidade: fin,
                pessoas: [{
                    id: pessoaEstudio || undefined, documento: pedido.documento,
                    nome: pedido.nome && pedido.nome.length <= 120 ? pedido.nome : undefined,
                }],
            }).then(function (r) {
                var alvo = r.encontrados && r.encontrados[0];
                if (!alvo || !alvo.pessoa_id || alvo.documento !== pedido.documento)
                    throw new Error('Confira o documento da pessoa antes de gerar o relatório.');
                return gerar();
            });
        }
        (noEstudio ? prepararPessoa() : gerar())
            .then(function (r) {
                form.reset(); fiadorOrcado = 'null'; statusFiador(''); if (blocoFiador) blocoFiador.open = false; mostrar(porId('rel-preco-fiador'), false);
                mostrar(porId('rel-opcoes-inquilino'), inquilinoAtivo()); atualizarEntradaExterna(); mostrar(etapa2, false); mostrar(selecionado, false); fecharSugestoes(); statusBusca('');
                buscaSeq++; clearTimeout(buscaTimer); orcamentoSeq++; documentoOrcado = null; tipoAtual = null; nomeAutomatico = null; origemAlvo = null; pessoaEstudio = null;
                relatorioEscolhido = false;
                acompanhar(r.pedido);
            })
            .catch(function (e) {
                var msg = e.message;
                if (e.dados?.preco && creditoCompletoAtivo()) {
                    orcar(false).then(function () { setErro(msg); });
                    return;
                }
                Object.entries((e.dados || {}).errors || {}).forEach(function (entrada) {
                    var chave = entrada[0].replace(/^dados_tjms\./, '');
                    var id = ((ultimoOrcamento || {}).campos_tjms || []).includes(chave)
                        ? 'rel-tjms-' + chave : ({ finalidade: 'rel-finalidade', ufs: 'rel-ufs', aluguel: 'rel-aluguel', aceite: 'rel-aceite' })[chave];
                    if (!id && /^fiador\./.test(chave)) { id = 'rel-fiador-' + chave.split('.').pop(); if (blocoFiador) blocoFiador.open = true; }
                    if (id) destacarCampo(id, Array.isArray(entrada[1]) ? entrada[1][0] : entrada[1]);
                });
                focarPrimeiroErro();
                if (e.dados && e.dados.recarregar_url) msg += ' ';
                setErro(msg);
                if (e.dados && e.dados.recarregar_url) {
                    var a = document.createElement('a'); a.href = e.dados.recarregar_url; a.textContent = 'Recarregar saldo'; a.setAttribute('data-link', ''); a.style.fontWeight = '600'; a.style.color = 'inherit';
                    erro.appendChild(a);
                }
            })
            .finally(function () { enviandoEstudio = false; pagar.disabled = false; pagar.textContent = rotuloPagar; });
    });

    var painel = porId('rel-andamento');
    var formDados = porId('rel-form-dados');
    var trilhaUi = null;
    var previewPedido = null;

    function fecharPrevia(focar) {
        if (porId('rel-preview').open) porId('rel-preview').close();
        limparPrevia();
        if (focar) porId('rel-preview-toggle')?.focus({ preventScroll: true });
    }

    function limparPrevia() {
        porId('rel-preview-pdf').removeAttribute('src');
        porId('rel-preview-abrir').removeAttribute('href');
        porId('rel-preview-baixar').removeAttribute('href');
        document.documentElement.classList.remove('rel-pdf-aberto');
        previewPedido = null;
        atualizarBotaoPrevia();
    }

    function atualizarBotaoPrevia() {
        var botao = porId('rel-preview-toggle');
        if (!botao) return;
        var aberto = porId('rel-preview').open;
        botao.setAttribute('aria-expanded', String(aberto));
        botao.textContent = aberto ? 'Ocultar pré-visualização' : 'Pré-visualizar PDF';
    }

    porId('rel-andamento-acoes').addEventListener('click', function (ev) {
        if (!ev.target.closest('#rel-preview-toggle') || !pedidoAtual?.preview_url) return;
        if (porId('rel-preview').open) { fecharPrevia(true); return; }
        previewPedido = pedidoAtual.id;
        porId('rel-preview-pdf').title = 'PDF, ' + (pedidoAtual.nome || pedidoAtual.documento);
        porId('rel-preview-pdf').src = pedidoAtual.preview_url;
        porId('rel-preview-abrir').href = pedidoAtual.preview_url;
        porId('rel-preview-baixar').href = pedidoAtual.download_url;
        porId('rel-preview').showModal();
        document.documentElement.classList.add('rel-pdf-aberto');
        atualizarBotaoPrevia();
        porId('rel-preview-fechar').focus({ preventScroll: true });
    });
    porId('rel-preview-fechar').addEventListener('click', function () { fecharPrevia(true); });
    porId('rel-preview').addEventListener('cancel', function (ev) { ev.preventDefault(); fecharPrevia(true); });
    porId('rel-preview').addEventListener('close', function () { if (!porId('rel-preview').open) limparPrevia(); });
    porId('rel-preview').addEventListener('click', function (ev) {
        if (ev.target !== porId('rel-preview')) return;
        var caixa = ev.target.getBoundingClientRect();
        if (ev.clientX < caixa.left || ev.clientX > caixa.right || ev.clientY < caixa.top || ev.clientY > caixa.bottom) fecharPrevia(true);
    });

    function pintarPedido(p) {
        if (previewPedido !== p.id || !p.preview_url || porId('rel-preview-pdf').getAttribute('src') !== p.preview_url) fecharPrevia();
        var metodologia = porId('rel-metodologia');
        if (metodologia) {
            metodologia.hidden = !p.pronto;
            metodologia.querySelectorAll('[data-metodologia-tipo]').forEach(function (bloco) {
                bloco.hidden = !bloco.dataset.metodologiaTipo.split(' ').includes(p.tipo);
            });
        }
        pedidoAtual = p;
        passoAtual = p.pronto ? 5 : 4;
        atualizarNavegacao();
        porId('rel-andamento-titulo').textContent = (p.socio_anexo_origem_id ? 'Anexo de sócio, ' : (p.tipo === 'bens' ? 'Busca de bens, ' : (p.tipo === 'inquilino' ? 'Inquilino, ' : (p.tipo === 'completo' ? 'Completo, ' : 'Relatório de ')))) + (p.nome || p.documento);
        var st = porId('rel-andamento-status');
        st.textContent = p.pronto ? (p.cobertura_parcial ? 'Entrega parcial' : p.semaforo_rotulo) : p.rotulo;
        st.style.backgroundColor = p.pronto ? (p.cobertura_parcial ? '#b45309' : p.semaforo_hex) : (p.status === 'falhou' ? '#b91c1c' : (p.aguardando_dados ? '#b45309' : '#1e4679'));
        porId('rel-etapas').innerHTML = (p.etapas || []).map(function (e) {
            return '<div class="rel-etapa rel-etapa--' + e.estado + '">' + esc(e.rotulo) + '</div>';
        }).join('');
        pintarTrilha(p);
        var msg = porId('rel-andamento-msg');
        msg.textContent = p.mensagem_andamento || (p.status === 'falhou' ? (p.erro || 'O relatório não pôde ser concluído.') :
            (p.pronto ? 'Pronto. ' + (p.paginas ? p.paginas + ' páginas.' : '') : 'O relatório aguarda as consultas e os documentos solicitados. O prazo depende de cada origem; você pode sair e acompanhar pelo histórico.'));
        mostrar(formDados, !!p.aguardando_dados);
        if (p.pronto && p.cobertura_parcial) msg.textContent = 'Entrega parcial: confira os blocos ausentes no PDF. ' + (p.compensacao_cobertura > 0 ? 'Compensação em saldo: ' + dinheiro(p.compensacao_cobertura) + '.' : 'Compensação sujeita à conciliação dos custos pagos.');
        if (p.arquivo_expirado) {
            st.textContent = 'PDF expirado';
            st.style.backgroundColor = '#b45309';
            msg.textContent = 'O prazo de guarda do PDF terminou. O arquivo consolidado foi excluído; o histórico do pedido e os registros financeiros permanecem disponíveis.';
        } else if (p.pronto && p.retencao_expira_em) {
            msg.textContent += ' Baixe sua cópia até ' + new Date(p.retencao_expira_em).toLocaleDateString('pt-BR') + '.';
        }
        if (p.aguardando_dados) porId('rel-dados-msg').textContent = p.erro || 'Informe a data de nascimento para continuar.';
        porId('rel-andamento-acoes').innerHTML = p.download_url
            ? '<a class="rel-btn rel-btn--primario" href="' + esc(p.download_url) + '" target="_blank" rel="noopener">Baixar PDF</a>' : '';
        if (p.preview_url) porId('rel-andamento-acoes').innerHTML += '<button id="rel-preview-toggle" type="button" class="rel-btn rel-btn--secundario" aria-controls="rel-preview" aria-expanded="false">Pré-visualizar PDF</button>';
        atualizarBotaoPrevia();
        (p.certidoes_posteriores || []).forEach(function (c) {
            porId('rel-andamento-acoes').innerHTML += '<a class="rel-btn rel-btn--secundario" href="' + esc(c.url) + '" data-link>Certidão TJMS ' + esc(c.modelo) + ', ' + esc(c.estado) + '</a>';
        });
        if ((p.certidoes_posteriores || []).length) msg.textContent += ' Certidões TJMS: acompanhe e baixe os documentos no lote vinculado, sem nova cobrança. O PDF do relatório retrata o momento da montagem; SAJ não cobre eproc.';
        if (p.matricula_url) porId('rel-andamento-acoes').innerHTML += '<a class="rel-btn rel-btn--secundario" href="' + esc(p.matricula_url) + '" target="_blank" rel="noopener">Baixar matrícula do cartório</a>';
        if (p.socios_url) porId('rel-andamento-acoes').innerHTML += '<button type="button" class="rel-btn rel-btn--secundario" data-rel-socios="' + esc(p.socios_url) + '">Aprofundar sócios</button>';
        if (p.socio_anexo_origem_id) porId('rel-andamento-acoes').innerHTML += '<a class="rel-btn rel-btn--secundario" href="/app/relatorios?pedido=' + Number(p.socio_anexo_origem_id) + '" data-link>Ver relatório da empresa</a>';
    }

    // Trilha do passo 4 (docs/produtos/relatorios/trilha-processamento.md). Sem `trilha` no payload
    // — histórico, resposta da compra, cache antigo — as quatro barras continuam valendo; a trilha
    // já pintada do MESMO pedido fica, porque a leitura seguinte a traz de novo.
    function pintarTrilha(p) {
        var raizTrilha = porId('rel-trilha');
        if (trilhaUi && trilhaUi.pedidoId !== p.id) { trilhaUi.destruir(); trilhaUi = null; }
        if (p.trilha && window.RelatorioTrilha) {
            mostrar(raizTrilha, true);
            if (!trilhaUi) { trilhaUi = window.RelatorioTrilha.criar(raizTrilha); trilhaUi.pedidoId = p.id; }
            trilhaUi.pintar(p.trilha, p);
        }
        mostrar(raizTrilha, !!trilhaUi);
        mostrar(porId('rel-etapas'), !trilhaUi);
    }

    // Uma leitura já com a trilha, sem esperar os 4 s do polling — e a única que um pedido pronto
    // recebe, porque pedido fechado não entra na rodada.
    function carregarTrilha(id) {
        http('GET', '/app/relatorios/' + id + '?trilha=1').then(function (r) {
            if (encerrado || !pedidoAtual || pedidoAtual.id !== r.pedido.id) return;
            atualizarHistorico(r.pedido);
            pintarPedido(r.pedido);
        }).catch(function () { /* Fica nas barras; o polling tenta de novo se o pedido estiver aberto. */ });
    }

    function atualizarHistorico(p) {
        pedidos[p.id] = p;
        var tabela = porId('rel-historico');
        var linha = tabela.querySelector('[data-pedido="' + p.id + '"]');
        if (!linha) {
            linha = document.createElement('tr');
            linha.dataset.pedido = p.id;
            tabela.querySelector('tbody').prepend(linha);
        }
        var resultado = p.cobertura_parcial ? '<span class="rel-badge" style="background-color:#b45309">Entrega parcial</span>' : p.semaforo || (p.tipo === 'bens' && p.pronto)
            ? '<span class="rel-badge" style="background-color:' + esc(p.tipo === 'bens' ? '#1e4679' : p.semaforo_hex) + '">' + esc(p.semaforo_rotulo) + '</span>' : '-';
        var acao = '<button type="button" class="rel-btn rel-btn--secundario" data-acompanhar="' + p.id + '">' + (p.aberto ? 'Acompanhar' : 'Ver pedido') + '</button>' + (p.download_url
            ? '<a class="rel-btn rel-btn--secundario" href="' + esc(p.download_url) + '" target="_blank" rel="noopener">Baixar PDF</a>'
            : '');
        var html = '<td class="rel-tabela__alvo"><div><strong>' + esc(p.nome || p.documento) + '</strong><br><span class="rel-ajuda">' + esc(p.documento) + ', ' + esc(p.tipo_rotulo) + (p.ufs.length ? ', ' + esc(p.ufs.join(', ')) : '') + '</span></div></td>'
            + '<td data-rotulo="Pedido em">' + esc(p.pedido_em) + '</td>'
            + '<td data-rotulo="Situação">' + esc(p.arquivo_expirado ? 'PDF expirado' : p.rotulo) + (p.estornado ? ', valor devolvido' : '') + '</td>'
            + '<td data-rotulo="Resultado">' + resultado + '</td>'
            + '<td data-rotulo="Valor">' + esc(p.preco_label) + '</td><td data-rotulo=""><div class="rel-historico-acoes">' + acao + '</div></td>';
        if (linha.dataset.conteudo !== html) { linha.innerHTML = html; linha.dataset.conteudo = html; }
        mostrar(tabela, true);
        mostrar(porId('rel-historico-vazio'), false);
        atualizarContagem();
    }

    function atualizarContagem() {
        var total = Object.values(pedidos).filter(function (p) { return p.aberto; }).length;
        porId('rel-historico-titulo').textContent = 'Seus relatórios' + (total ? ', ' + total + ' em andamento' : '');
    }

    function acompanhar(p) {
        if (pedidoAtual && pedidoAtual.id !== p.id) formDados.reset();
        atualizarHistorico(p);
        pintarPedido(p);
        irParaPasso(p.pronto ? 5 : 4);
        if (!p.trilha) carregarTrilha(p.id);
        agendar();
    }

    // Uma rodada acompanha todos os pedidos abertos; só o selecionado altera o painel.
    function agendar() {
        clearTimeout(timerStatus);
        if (encerrado || !Object.values(pedidos).some(function (p) { return p.aberto; })) return;
        timerStatus = setTimeout(function () {
            if (encerrado || !document.body.contains(raiz)) return;
            var abertos = Object.values(pedidos).filter(function (p) { return p.aberto; });
            Promise.all(abertos.map(function (p) {
                var comTrilha = pedidoAtual && pedidoAtual.id === p.id && passoAtual >= 4;
                return http('GET', '/app/relatorios/' + p.id + (comTrilha ? '?trilha=1' : '')).then(function (r) {
                    if (encerrado) return;
                    atualizarHistorico(r.pedido);
                    if (pedidoAtual && pedidoAtual.id === r.pedido.id && passoAtual >= 4) pintarPedido(r.pedido);
                }).catch(function () { /* Mantém o pedido e tenta novamente na próxima rodada. */ });
            })).then(agendar);
        }, 4000);
    }

    porId('rel-gerar-outro').addEventListener('click', function () {
        pedidoAtual = null;
        form.reset(); formDados.reset(); documentoOrcado = null; ultimoOrcamento = null; tipoAtual = null;
        nomeAutomatico = null; origemAlvo = null; pessoaEstudio = null; relatorioEscolhido = false;
        mostrar(selecionado, false); atualizarEntradaExterna(); fecharSugestoes();
        trocarRelatorio();
        irParaPasso(1);
    });

    formDados.addEventListener('submit', function (ev) {
        ev.preventDefault();
        if (!pedidoAtual) return;
        http('POST', '/app/relatorios/' + pedidoAtual.id + '/dados', { nascimento: porId('rel-nascimento').value })
            .then(function (r) { acompanhar(r.pedido); })
            .catch(function (e) { porId('rel-dados-msg').textContent = e.message; });
    });

    porId('rel-historico').addEventListener('click', function (ev) {
        var botao = ev.target.closest('[data-acompanhar]');
        if (!botao) return;
        var p = pedidos[botao.dataset.acompanhar];
        if (p) acompanhar(p);
    });

    function camposDoFormulario(formulario) {
        if (!formulario) return {};
        var campos = {};
        formulario.querySelectorAll('input[id], select[id], textarea[id]').forEach(function (el) {
            if (el.type !== 'file') campos[el.id] = { valor: el.value, marcado: el.checked };
        });
        return campos;
    }
    function aplicarCampos(formulario, campos) {
        if (!formulario || !campos) return;
        formulario.querySelectorAll('input[id], select[id], textarea[id]').forEach(function (el) {
            var campo = campos[el.id];
            if (!campo || el.type === 'file') return;
            if (el.tagName === 'SELECT' && !Array.from(el.options).some(function (o) { return o.value === campo.valor; })) return;
            el.value = campo.valor;
            if (typeof campo.marcado === 'boolean') el.checked = campo.marcado;
        });
    }
    function salvarEstado() {
        if (restaurando || encerrado || !raiz.isConnected || location.pathname !== '/app/relatorios') return;
        var atual = history.state || {};
        var entradaAtual = atual.__oficialdataSpa?.key || null;
        if (entradaRelatorios && entradaRelatorios !== entradaAtual) return;
        entradaRelatorios = entradaAtual;
        var imovel = porId('rel-imovel-form');
        var estado = {
            versao: 1, escopo: raiz.dataset.estadoEscopo, entrada: entradaAtual,
            url: location.pathname + location.search, modo: modoRelatorio, passo: passoAtual,
            escolhido: relatorioEscolhido, campos: camposDoFormulario(form),
            ufs: ufsMarcadas(),
            documentoOrcado: documentoOrcado, orcamento: ultimoOrcamento,
            ufSugestaoBens: ufSugestaoBens, nomeAutomatico: nomeAutomatico, origemAlvo: origemAlvo,
            pedidoId: pedidoAtual?.id || null,
            dadosPedido: camposDoFormulario(formDados),
            busca: { novoDocumento: documentoNovo, novoAberto: !novoDocumento.hidden, descobertaAberta: !painelDescoberta.hidden,
                chave: chaveDescoberta, payload: payloadDescoberta, candidatos: candidatosExternos, mensagem: statusDescoberta.textContent },
            imovel: imovel?._relatorioImovel?.capturar() || null,
        };
        // Apresentação da entrada do navegador; orçamento e cobrança continuam validados no servidor.
        try { history.replaceState(Object.assign({}, atual, { oficialdataRelatorios: estado }), '', location.href); }
        catch (_) { /* Navegação continua se o navegador recusar armazenar o rascunho. */ }
    }
    function lerEstado() {
        var estado = (history.state || {}).oficialdataRelatorios;
        if (!estado || estado.versao !== 1 || estado.escopo !== raiz.dataset.estadoEscopo
            || estado.entrada !== entradaRelatorios || estado.url !== location.pathname + location.search) return null;
        return estado;
    }
    function restaurarEstado() {
        var estado = lerEstado();
        if (!estado) return false;
        if (estado.modo === 'pedido' && estado.pedidoId) {
            aplicarCampos(formDados, estado.dadosPedido);
            if (pedidos[estado.pedidoId]) acompanhar(pedidos[estado.pedidoId]);
            else http('GET', '/app/relatorios/' + Number(estado.pedidoId)).then(function (r) { acompanhar(r.pedido); }).catch(function (e) { if (!encerrado) setErro(e.message); });
            return true;
        }
        var tipoSalvo = estado.campos?.['rel-tipo']?.valor;
        if (tipoSalvo && !Array.from(relTipo.options).some(function (o) { return o.value === tipoSalvo; })) return false;
        restaurando = true;
        aplicarCampos(form, estado.campos);
        porId('rel-ampliar-empresas').open = Number(extrasBens.value) > 0;
        doc.readOnly = false; identificar.disabled = false; guardarNovo.disabled = false;
        pagar.textContent = 'Pagar e gerar relatório';
        raiz.querySelectorAll('#rel-ufs input').forEach(function (el) { el.checked = (estado.ufs || []).includes(el.value); });
        relatorioEscolhido = !!estado.escolhido;
        ufSugestaoBens = estado.ufSugestaoBens || null;
        nomeAutomatico = estado.nomeAutomatico || null;
        origemAlvo = estado.origemAlvo || null;
        trocarRelatorio();
        if (estado.orcamento && estado.documentoOrcado === digitos(doc.value)) {
            aplicarOrcamento(estado.orcamento, false);
            documentoOrcado = estado.documentoOrcado;
        }
        if (origemAlvo && nome.value) {
            selecionado.innerHTML = '<strong>' + esc(nome.value) + '</strong><br>' + esc(doc.value) + ', ' + esc(origemAlvo);
            mostrar(selecionado, true);
        }
        var imovel = porId('rel-imovel-form');
        if (estado.modo === 'imovel' && imovel?._relatorioImovel) {
            imovel._relatorioImovel.restaurar(estado.imovel);
            modoRelatorio = 'imovel';
        } else {
            var passo = relatorioEscolhido ? Math.min(3, Math.max(1, Number(estado.passo) || 1)) : 1;
            if (passo === 3 && !documentoOrcado) passo = 2;
            irParaPasso(passo, false);
            var busca = estado.busca || {};
            chaveDescoberta = busca.chave || null; payloadDescoberta = busca.payload || null;
            candidatosExternos = busca.candidatos || [];
            if (!noEstudio && busca.descobertaAberta) {
                mostrar(sugestoes, true); mostrar(painelDescoberta, true); mostrar(acoesBusca, false); conteudoSugestoes.innerHTML = '';
                tipoDescoberta.disabled = false; finalidadeDescoberta.readOnly = false;
                pintarDescoberta(); pintarCandidatos(); statusDescoberta.textContent = busca.mensagem || '';
            } else if (!noEstudio && busca.novoAberto && busca.novoDocumento === digitos(doc.value)) {
                documentoNovo = busca.novoDocumento;
                mostrar(sugestoes, true); mostrar(novoDocumento, true); mostrar(acoesBusca, false); conteudoSugestoes.innerHTML = '';
                var pf = documentoNovo.length === 11;
                mostrar(nomeNovo.parentElement, pf); mostrar(guardarNovo, pf); mostrar(porId('rel-novo-finalidade-campo'), pf);
                porId('rel-novo-titulo').textContent = 'Adicionar ' + doc.value + ' ao acervo';
            }
        }
        atualizarNavegacao();
        if (modoRelatorio === 'imovel') raiz.querySelectorAll('[data-rel-inicial]').forEach(function (el) { mostrar(el, false); });
        restaurando = false;
        salvarEstado();
        return true;
    }
    raiz.addEventListener('input', salvarEstado);
    raiz.addEventListener('change', salvarEstado);
    raiz.addEventListener('relatorios:estado', salvarEstado);
    raiz.addEventListener('click', function () { queueMicrotask(salvarEstado); });
    raiz.addEventListener('relatorios:imovel', function (ev) {
        modoRelatorio = ev.detail.aberto ? 'imovel' : 'novo';
        mostrar(raiz.querySelector('.rel-navegacao'), !ev.detail.aberto);
        if (!ev.detail.aberto) irParaPasso(1);
        salvarEstado();
    });
    window.addEventListener('pagehide', salvarEstado);
    atualizarContagem();
    agendar();
    var timerCobertura = null, buscandoCobertura = false;
    function atualizarCobertura() {
        if (encerrado || !document.body.contains(raiz) || document.hidden || buscandoCobertura) return;
        buscandoCobertura = true;
        var tipoPedido = relTipo.value;
        var versaoOrcamento = orcamentoSeq;
        fetch('/app/relatorios/cobertura?tipo=' + encodeURIComponent(tipoPedido), {
            cache: 'no-store', credentials: 'same-origin', signal: transporte.signal,
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { if (!r.ok) throw new Error(); return r.json(); }).then(function (r) {
            if (encerrado || !document.body.contains(raiz) || tipoPedido !== relTipo.value || versaoOrcamento !== orcamentoSeq || !r.cobertura) return;
            var mudou = JSON.stringify(cobertura) !== JSON.stringify(r.cobertura)
                || (bensAtivo() && JSON.stringify(precosBens) !== JSON.stringify(r.precos_bens));
            cobertura = r.cobertura;
            observacoesCobertura = r.observacoes || {};
            if (r.precos_bens) precosBens = r.precos_bens;
            if (tipoAtual) { pintarCobertura(tipoAtual); atualizarMapa(); }
            if (mudou && documentoOrcado && passoAtual <= 3) orcar(false);
        }).catch(function () { /* Mantém a última leitura; orçamento e contratação revalidam no servidor. */ })
        .finally(function () { buscandoCobertura = false; });
    }
    function aoRetomarCobertura() { atualizarCobertura(); }
    timerCobertura = setInterval(atualizarCobertura, 30000);
    document.addEventListener('visibilitychange', aoRetomarCobertura);
    window.addEventListener('focus', aoRetomarCobertura);
    atualizarCobertura();
    var pedidoSelecionado = dadosIniciais.pedidoSelecionado || null;
    if (pedidoSelecionado) {
        var estadoPedido = lerEstado();
        if (estadoPedido?.pedidoId === pedidoSelecionado.id) aplicarCampos(formDados, estadoPedido.dadosPedido);
        acompanhar(pedidoSelecionado);
    }
    else if (raiz.dataset.tipoInicial || !restaurarEstado()) {
        irParaPasso(1, false);
        var atalhosRelatorio = { essencial: 'rel-novo', completo: 'rel-novo-completo', bens: 'rel-novo-bens', inquilino: 'rel-novo-inquilino', imovel: 'rel-novo-imovel' };
        var botaoInicial = porId(atalhosRelatorio[raiz.dataset.tipoInicial] || '');
        if (botaoInicial && !botaoInicial.disabled) botaoInicial.click();
    }
    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.relatorios = function () {
        fecharPrevia();
        if (noEstudio) window.EstudioGaveta?.dispensar();
        encerrado = true; transporte.abort();
        if (trilhaUi) { trilhaUi.destruir(); trilhaUi = null; }
        clearTimeout(timerStatus); clearTimeout(timerOrcamento); clearTimeout(buscaTimer); clearInterval(timerCobertura);
        document.removeEventListener('visibilitychange', aoRetomarCobertura); window.removeEventListener('focus', aoRetomarCobertura);
        window.removeEventListener('pagehide', salvarEstado);
        buscaSeq++; orcamentoSeq++;
        var imovel = porId('rel-imovel-form');
        imovel?._relatorioImovel?.encerrar();
    };
};

document.addEventListener('spa:navegou', window.initRelatorios);
window.initRelatorios();
})();
