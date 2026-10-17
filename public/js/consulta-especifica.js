/* Consultas específicas na etapa Alvos. Adaptador do executor compartilhado, sem carregar Fontes. */
(function () {
    'use strict';
    // Os dois modais compartilham avisos persistentes, ligados ao campo para leitores de tela.
    window.prepararValidacaoConsultaModal = function (form, problema, mascarar) {
        form.noValidate = true;
        var avisos = new Map();
        function visivel(el) { return !el.disabled && el.getClientRects().length > 0; }
        function mostrar(el, texto) {
            var aviso = avisos.get(el);
            var id = form.id + '-erro-' + (el.id || el.name);
            if (!aviso) aviso = form.querySelector('#' + id);
            if (!aviso && !texto) return;
            if (!aviso) {
                aviso = document.createElement('span');
                aviso.id = id;
                aviso.className = 'ce-campo-erro';
                aviso.setAttribute('aria-live', 'polite');
                el.insertAdjacentElement('afterend', aviso);
            }
            avisos.set(el, aviso);
            aviso.textContent = texto;
            aviso.hidden = !texto;
            var ids = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (id) { return id && id !== aviso.id; });
            if (texto) { ids.push(aviso.id); el.setAttribute('aria-invalid', 'true'); }
            else el.removeAttribute('aria-invalid');
            if (ids.length) el.setAttribute('aria-describedby', ids.join(' '));
            else el.removeAttribute('aria-describedby');
        }
        function atualizar() {
            avisos.forEach(function (aviso, el) { if (!aviso.hidden) mostrar(el, visivel(el) ? problema(el) : ''); });
        }
        function entrada(e) {
            if (e.isComposing) return;
            if (mascarar) mascarar(e.target);
            atualizar();
        }
        form.addEventListener('input', entrada);
        form.addEventListener('compositionend', entrada);
        form.addEventListener('change', atualizar);
        // Um snapshot SPA pode conter os avisos da visita anterior.
        form.querySelectorAll('input:not([type=radio]),select,textarea').forEach(function (el) { mostrar(el, ''); });
        return {
            atualizar: atualizar,
            limpar: function () { avisos.forEach(function (_, el) { mostrar(el, ''); }); },
            validar: function () {
                var primeiro;
                form.querySelectorAll('input:not([type=radio]),select,textarea').forEach(function (el) {
                    var texto = visivel(el) ? problema(el) : '';
                    mostrar(el, texto);
                    if (texto && !primeiro) primeiro = el;
                });
                if (primeiro) { primeiro.focus({ preventScroll: true }); primeiro.scrollIntoView({ block: 'center', behavior: 'instant' }); }
                return !primeiro;
            },
        };
    };
    window.criarConsultaEspecifica = function (raiz, contexto) {
        if (raiz._especifica) return raiz._especifica;
        var $ = function (id) { return raiz.querySelector('#' + id); };
        var modal = $('ca-especifica'), form = $('ce-form'), acao = $('ce-acao');
        if (modal.open) modal.close(); // Um snapshot SPA não restaura a camada modal do navegador.
        var tipo, fonte, token, ocupado = false, envioAtivo = false, incerto = false, sequencia = 0, listaSeq = 0, localSeq = 0;
        var foco, pagina = 1, itens = [], timer, rascunhos = {};
        var associacaoExplicita = false;
        var modoMatricula = 'conta', escolhendoMatricula = false, selecionada = null, filtroMatriculas = 'todas', expandida = null;
        var chave = raiz.dataset.rascunhoChave + ':pedido-especifico';
        var nomes = { titular_telefone: 'Titularidade do telefone', confirmacao_veicular: 'Confirmação veicular', registradores_matricula: 'Visualização da matrícula', registradores_certidao: 'Certidão de inteiro teor' };
        var brl = function (v) { return Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); };
        var esc = contexto.esc;
        function chaveCampo() { return tipo === 'imovel' ? 'imovel_matricula' : tipo === 'placa' ? 'placa' : 'telefone'; }
        var validacao = window.prepararValidacaoConsultaModal(form, function (el) {
            var valor = el.value.trim();
            if (el.id === 'ce-valor') {
                if (tipo === 'telefone') return /^(?:55)?[1-9]\d{9,10}$/.test(valor.replace(/\D/g, '')) ? '' : 'Informe o telefone com DDD: (11) 98765-4321 ou (11) 3456-7890.';
                if (tipo === 'placa') return /^[A-Z]{3}\d[A-Z0-9]\d{2}$/.test(valor) ? '' : 'Informe a placa completa: ABC1D23 ou ABC1234.';
                return /^[A-Za-z0-9.\/-]{1,40}$/.test(valor) ? '' : 'Informe o número da matrícula ou o CNM, conforme o documento do imóvel.';
            }
            if (el.id === 'ce-uf' && !valor) return 'Escolha a UF onde fica o cartório.';
            if (el.id === 'ce-municipio' && !valor) return 'Escolha o município do cartório após selecionar a UF.';
            if (el.id === 'ce-cartorio-numero' && !valor) return 'Escolha o cartório após selecionar o município.';
            if (el.id === 'ce-associacao' && !valor) return 'Escolha a pessoa ou empresa à qual esta consulta será associada.';
            var minimo = Number(raiz.dataset.finalidadeMin || 10);
            if (el.id === 'ce-finalidade' && valor.length < minimo) return 'Descreva o motivo da consulta com pelo menos ' + minimo + ' caracteres.';
            return '';
        }, function (el) {
            if (el.id === 'ce-valor') window.CamposConsulta.aplicarMascaraEntrada(el, chaveCampo());
            if (el.id === 'ce-busca') window.CamposConsulta.aplicarMascaraEntrada(el, 'imovel_matricula');
        });
        function status(texto, erro) { $('ce-status').textContent = texto; $('ce-status').classList.toggle('ca-erro', !!erro); }
        function mensagem(r, padrao) { return contexto.erroDe(r, padrao); }
        function invalidar() {
            if (ocupado || incerto) return;
            sequencia++; token = null;
            $('ce-revisao').hidden = true;
            acao.textContent = escolhendoMatricula ? 'Continuar' : 'Conferir valor'; acao.disabled = !fonte;
            status('');
        }
        function travar(valor) {
            ocupado = valor;
            modal.setAttribute('aria-busy', String(valor));
            form.querySelectorAll('input,select,textarea').forEach(function (el) { el.disabled = valor || incerto; });
            form.querySelectorAll('.ce-modos button,.ce-filtros button,[data-ce-expandir],#ce-mais,#ce-trocar').forEach(function (el) { el.disabled = valor || incerto; });
            acao.disabled = valor;
            modal.querySelectorAll('[data-ce-fechar]').forEach(function (el) { el.disabled = envioAtivo; });
        }
        function dados() {
            if (tipo === 'telefone') return { telefone: $('ce-valor').value.replace(/\D/g, '') };
            if (tipo === 'placa') return { placa: $('ce-valor').value.toUpperCase().replace(/[-\s]/g, '') };
            return { imovel_matricula: $('ce-valor').value.trim(), imovel_uf: $('ce-uf').value, imovel_municipio: $('ce-municipio').value, imovel_cartorio: $('ce-cartorio-numero').value };
        }
        function guardarVisita() {
            if (!tipo || incerto) return;
            rascunhos[tipo] = { dados: dados(), fonte: fonte, finalidade: $('ce-finalidade').value, ref: associacaoExplicita ? $('ce-associacao').value : null };
        }
        function opcoes(el, lista, label, valor) {
            el.replaceChildren(new Option(label, ''));
            lista.forEach(function (item) { el.add(new Option(typeof item === 'string' ? item : item.rotulo, typeof item === 'string' ? item : String(item.numero))); });
            var normalizar = function (v) { return String(v || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toUpperCase(); };
            var correspondente = Array.from(el.options).find(function (op) { return normalizar(op.value) === normalizar(valor); });
            el.value = correspondente ? correspondente.value : '';
            validacao.atualizar();
        }
        async function localidades(d) {
            var seq = ++localSeq;
            opcoes($('ce-municipio'), [], 'Escolha o município'); opcoes($('ce-cartorio-numero'), [], 'Escolha o cartório');
            if (!$('ce-uf').value || !fonte) return;
            status('Carregando municípios…');
            var r = await contexto.req('/app/consulta/nova/fontes/municipios-cartorio?uf=' + encodeURIComponent($('ce-uf').value) + '&fonte=' + fonte);
            if (seq !== localSeq || !modal.open) return;
            if (!r.success) { status(mensagem(r, 'Não foi possível carregar os municípios. Escolha a UF novamente.'), true); return; }
            opcoes($('ce-municipio'), r.municipios || [], 'Escolha o município', d && d.imovel_municipio);
            status((r.municipios || []).length ? '' : 'Nenhum município disponível neste estado para o serviço.');
            if ($('ce-municipio').value) await cartorios(d);
        }
        async function cartorios(d) {
            var seq = ++localSeq;
            opcoes($('ce-cartorio-numero'), [], 'Escolha o cartório');
            if (!$('ce-municipio').value) return;
            status('Carregando cartórios…');
            var r = await contexto.req('/app/consulta/nova/fontes/cartorios-cartorio?uf=' + encodeURIComponent($('ce-uf').value) + '&municipio=' + encodeURIComponent($('ce-municipio').value) + '&fonte=' + fonte);
            if (seq !== localSeq || !modal.open) return;
            if (!r.success) { status(mensagem(r, 'Não foi possível carregar os cartórios. Escolha o município novamente.'), true); return; }
            opcoes($('ce-cartorio-numero'), r.cartorios || [], 'Escolha o cartório', d && d.imovel_cartorio);
            status((r.cartorios || []).length ? '' : 'Nenhum cartório disponível. Confira o município ou tente novamente.');
        }
        function linha(item, indice) {
            var d = item.dados || {}, aberto = item.referencia === expandida, marcada = selecionada && selecionada.referencia === item.referencia;
            var titulo = 'Matrícula ' + (d.imovel_matricula || 'Não informada');
            var encontrado = item.origem === 'Encontradas em consultas';
            var estado = item.documento_url ? 'Documento disponível' : encontrado ? 'Referência encontrada' : item.estado;
            var data = /^\d{4}-\d{2}-\d{2}$/.test(item.data || '') ? item.data.split('-').reverse().join('/') : item.data || 'Não informada';
            return '<article class="ce-item' + (marcada ? ' ce-item-selecionada' : '') + '"><div class="ce-item-cabecalho">'
                + '<label class="ce-item-escolha"><input type="radio" name="ce-matricula" data-ce-item="' + indice + '"' + (marcada ? ' checked' : '') + ' aria-label="Selecionar ' + esc(titulo) + ' para novo pedido"><span><strong>' + esc(titulo) + '</strong>'
                + '<span class="ce-item-cartorio">' + esc(item.cartorio_nome || (d.imovel_cartorio ? d.imovel_cartorio + 'º Registro de Imóveis' : 'Cartório a completar')) + '</span>'
                + '<span class="ca-sub">' + esc([d.imovel_municipio, d.imovel_uf].filter(Boolean).join('/') || 'Localidade a completar') + '</span></span></label>'
                + '<span class="ce-item-estado' + (item.documento_url ? ' ce-estado-documento' : encontrado ? ' ce-estado-referencia' : '') + '">' + esc(estado || 'Sem documento na conta') + '</span>'
                + '<button type="button" class="ce-expandir" data-ce-expandir="' + indice + '" aria-expanded="' + aberto + '" aria-controls="ce-item-detalhes-' + indice + '" aria-label="Detalhes de ' + esc(titulo) + '"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button></div>'
                + '<div class="ce-item-detalhes" id="ce-item-detalhes-' + indice + '"' + (aberto ? '' : ' hidden') + '><dl><div><dt>Pessoa ou empresa associada</dt><dd>' + esc(item.alvo_nome || 'Sem associação informada') + '</dd></div><div><dt>Data da consulta</dt><dd>' + esc(data) + '</dd></div></dl>'
                + '<p class="ca-sub">' + esc(item.origem + (item.tambem_encontrada ? ' · também encontrada em consultas' : '')) + '</p>'
                + (!item.documento_url ? '<p class="ca-sub">' + esc(encontrado ? 'Sem documento na conta. Os dados do cartório podem precisar de complemento.' : item.estado || 'Sem documento na conta.') + '</p>' : '')
                + '<div class="ce-item-acoes">'
                + (item.documento_url ? '<a class="ca-btn" href="' + esc(item.documento_url) + '" target="_blank" rel="noopener">Abrir documento · grátis</a>' : '')
                + (item.ver_url ? '<a class="ca-link" href="' + esc(item.ver_url) + '" target="_blank" rel="noopener">Ver resultado anterior · grátis</a>' : '') + '</div></div></article>';
        }
        function renderizarLista() {
            var visiveis = itens.filter(function (item) { return filtroMatriculas === 'todas' || item.origem === filtroMatriculas; });
            $('ce-lista').innerHTML = visiveis.length ? itens.map(function (item, i) { return visiveis.includes(item) ? linha(item, i) : ''; }).join('')
                : '<p class="ce-lista-vazia">Nenhuma matrícula ' + ($('ce-busca').value ? 'encontrada para este número' : 'neste filtro') + '. Você pode informar uma nova matrícula pelo botão acima.</p>';
        }
        function exibirModoMatricula(modo, preencher) {
            modoMatricula = modo;
            escolhendoMatricula = modo === 'conta' && !preencher;
            $('ce-manual').setAttribute('aria-pressed', String(modo === 'nova'));
            $('ce-conta').setAttribute('aria-pressed', String(modo === 'conta'));
            $('ce-acervo').hidden = !escolhendoMatricula;
            $('ce-preenchimento').hidden = escolhendoMatricula;
            $('ce-imovel-resumo').hidden = modo !== 'conta' || !preencher;
            $('ce-imovel-selecionado').textContent = selecionada ? 'Matrícula ' + (selecionada.dados.imovel_matricula || 'a completar') : '';
            $('ce-valor-label').textContent = modo === 'nova' ? 'Número da nova matrícula ou CNM' : 'Número da matrícula ou CNM';
            $('ce-proximo-ajuda').hidden = !escolhendoMatricula;
            validacao.limpar(); invalidar();
        }
        async function listar(mais) {
            var seq = ++listaSeq;
            if (!mais) { pagina = 1; itens = []; $('ce-lista').textContent = 'Carregando matrículas…'; }
            $('ce-mais').disabled = true;
            var r = await contexto.req(raiz.dataset.urlMatriculas + '?termo=' + encodeURIComponent($('ce-busca').value.trim()) + '&pagina=' + pagina);
            if (seq !== listaSeq || !modal.open) return;
            $('ce-mais').disabled = false;
            if (!r.success) { if (mais) pagina--; $('ce-lista').textContent = mensagem(r, 'Não foi possível listar. Você pode informar outra matrícula.'); return; }
            (r.consultadas || []).concat(r.encontradas || []).forEach(function (item) {
                if (!itens.some(function (anterior) { return anterior.referencia === item.referencia; })) itens.push(item);
            });
            if (!mais) expandida = selecionada ? selecionada.referencia : itens[0] && itens[0].referencia;
            renderizarLista();
            $('ce-mais').hidden = !r.mais_consultadas && !r.mais_encontradas;
        }
        function associacoes(sugerida) {
            var refs = contexto.refs();
            var op = refs.map(function (ref) { return { ref: ref, nome: contexto.nome(ref) }; });
            var propria = raiz.dataset.empresaPropria;
            if (propria && !op.some(function (a) { return a.ref === propria; })) op.push({ ref: propria, nome: 'Sua empresa própria' });
            if (sugerida && !op.some(function (a) { return a.ref === sugerida; })) op.push({ ref: sugerida, nome: contexto.nome(sugerida) });
            $('ce-associacao').replaceChildren(new Option('Escolha uma pessoa ou empresa', ''));
            op.forEach(function (a) { $('ce-associacao').add(new Option(a.nome + (a.ref === propria ? ' · empresa própria' : ''), a.ref)); });
            $('ce-associacao').value = sugerida || (refs.length === 1 ? refs[0] : (!refs.length ? propria : ''));
        }
        async function abrir(entrada, inicial) {
            if (ocupado) return;
            guardarVisita();
            tipo = entrada; fonte = tipo === 'telefone' ? 'titular_telefone' : tipo === 'placa' ? 'confirmacao_veicular' : null;
            modal.classList.toggle('ce-imovel', tipo === 'imovel');
            incerto = false; token = null; sequencia++; localSeq++; listaSeq++;
            clearTimeout(timer); selecionada = null; filtroMatriculas = 'todas'; expandida = null; escolhendoMatricula = false;
            validacao.limpar();
            foco = document.activeElement;
            var salvo = inicial || rascunhos[tipo] || {}, d = salvo.dados || {};
            associacaoExplicita = !!salvo.ref;
            // Matrícula sempre pede escolha explícita antes de revelar o acervo.
            $('ce-servicos').hidden = tipo !== 'imovel';
            form.querySelectorAll('[name=servico]').forEach(function (el) { el.checked = false; });
            $('ce-titulo').textContent = tipo === 'imovel' ? 'Consultar matrícula' : nomes[fonte];
            $('ce-alcance').textContent = tipo === 'imovel' ? 'Escolha o documento e depois informe ou selecione uma matrícula da conta.' : tipo === 'placa' ? 'Confirmação de dados veiculares em base privada. Não comprova propriedade nem oferece um dossiê completo.' : 'Informações sobre o titular associado ao número em base privada, sujeitas a conferência.';
            $('ce-valor-label').textContent = tipo === 'imovel' ? 'Número da matrícula ou CNM' : tipo === 'placa' ? 'Placa do veículo' : 'Telefone ou celular com DDD';
            $('ce-valor').value = d.imovel_matricula || d.telefone || d.placa || '';
            window.CamposConsulta.aplicarMascaraEntrada($('ce-valor'), tipo === 'imovel' ? 'imovel_matricula' : tipo === 'placa' ? 'placa' : 'telefone');
            $('ce-valor').inputMode = tipo === 'telefone' ? 'tel' : 'text';
            $('ce-valor').placeholder = tipo === 'telefone' ? '(11) 98765-4321' : tipo === 'placa' ? 'ABC1D23 ou ABC1234' : 'Número da matrícula ou CNM';
            $('ce-uf').value = d.imovel_uf || '';
            $('ce-finalidade').value = salvo.finalidade || '';
            $('ce-finalidade-campo').hidden = tipo === 'imovel';
            $('ce-finalidade').required = tipo !== 'imovel';
            $('ce-associacao').required = tipo !== 'telefone';
            $('ce-associacao-campo').hidden = tipo === 'telefone';
            $('ce-associacao-ajuda').hidden = tipo === 'telefone';
            $('ce-telefone-cliente').hidden = tipo !== 'telefone';
            $('ce-dados').hidden = tipo === 'imovel'; $('ce-preenchimento').hidden = false;
            $('ce-modos').hidden = tipo !== 'imovel'; $('ce-imovel-resumo').hidden = true; $('ce-proximo-ajuda').hidden = true;
            $('ce-cartorio').hidden = tipo !== 'imovel'; $('ce-acervo').hidden = true;
            $('ce-busca').value = '';
            form.querySelectorAll('[data-ce-filtro]').forEach(function (el) { el.setAttribute('aria-pressed', String(el.dataset.ceFiltro === 'todas')); });
            associacoes(salvo.ref);
            invalidar(); travar(false);
            if (!modal.open) modal.showModal();
            var pendente;
            try { pendente = sessionStorage.getItem(chave); } catch (e) {}
            if (pendente) {
                token = pendente; incerto = true; $('ce-servicos').hidden = true; $('ce-dados').hidden = true;
                $('ce-titulo').textContent = 'Recuperar solicitação enviada';
                $('ce-alcance').textContent = 'Há um envio aguardando confirmação nesta aba. Recupere a mesma solicitação antes de criar outra.';
                acao.textContent = 'Recuperar solicitação'; travar(false);
            } else if (tipo !== 'imovel') $('ce-valor').focus();
            // Preserva só nesta visita os dados recebidos de um item histórico.
            modal._dadosIniciais = d;
        }
        form.addEventListener('change', function (e) {
            if (ocupado || incerto) return;
            if (e.target.name === 'servico') {
                var preencher = dados();
                if (!preencher.imovel_municipio && (modal._dadosIniciais || {}).imovel_municipio) preencher = modal._dadosIniciais;
                fonte = e.target.value; $('ce-dados').hidden = false;
                $('ce-titulo').textContent = nomes[fonte];
                exibirModoMatricula(selecionada ? 'conta' : preencher.imovel_matricula ? 'nova' : 'conta', selecionada && !escolhendoMatricula);
                localidades(preencher); listar(false);
                (escolhendoMatricula ? $('ce-manual') : $('ce-valor')).focus(); return;
            }
            if (e.target.hasAttribute('data-ce-item')) {
                selecionarMatricula(Number(e.target.dataset.ceItem)); return;
            }
            invalidar();
            if (e.target.id === 'ce-associacao') associacaoExplicita = true;
            if (e.target.id === 'ce-uf') { modal._dadosIniciais = {}; localidades(); }
            if (e.target.id === 'ce-municipio') { modal._dadosIniciais = {}; cartorios(); }
        });
        form.addEventListener('input', function (e) {
            if (ocupado || incerto || e.isComposing) return;
            if (e.target.id === 'ce-busca') {
                selecionada = null; atualizarCartoes();
                listaSeq++; clearTimeout(timer); timer = setTimeout(function () { listar(false); }, 300);
                return;
            }
            invalidar();
        });
        form.addEventListener('compositionend', function (e) { e.target.dispatchEvent(new Event('input', { bubbles: true })); });
        function selecionarMatricula(indice) {
            var item = itens[indice];
            if (!item || ocupado || incerto) return;
            selecionada = item; expandida = item.referencia;
            var d = item.dados || {};
            invalidar(); $('ce-valor').value = d.imovel_matricula || ''; $('ce-uf').value = d.imovel_uf || '';
            window.CamposConsulta.aplicarMascaraEntrada($('ce-valor'), chaveCampo());
            validacao.atualizar();
            modal._dadosIniciais = d;
            // A fonte escolhida no modal nunca é substituída pela fonte do histórico.
            if (item.alvo_ref) { associacaoExplicita = true; associacoes(item.alvo_ref); }
            // Atualiza o cartão sem reconstruir os radios: setas do teclado mantêm o foco.
            atualizarCartoes(); localidades(d);
        }
        function atualizarCartoes() {
            $('ce-lista').querySelectorAll('[data-ce-item]').forEach(function (el) {
                var item = itens[Number(el.dataset.ceItem)], card = el.closest('.ce-item');
                el.checked = !!selecionada && item.referencia === selecionada.referencia;
                card.classList.toggle('ce-item-selecionada', el.checked);
                var aberto = item.referencia === expandida;
                card.querySelector('[data-ce-expandir]').setAttribute('aria-expanded', String(aberto));
                card.querySelector('.ce-item-detalhes').hidden = !aberto;
            });
        }
        $('ce-lista').addEventListener('click', function (e) {
            var b = e.target.closest('[data-ce-expandir]');
            if (!b || ocupado || incerto) return;
            var item = itens[Number(b.dataset.ceExpandir)];
            expandida = expandida === item.referencia ? null : item.referencia;
            atualizarCartoes();
        });
        $('ce-manual').addEventListener('click', function () {
            if (ocupado || incerto) return;
            if (modoMatricula === 'nova') { $('ce-valor').focus(); return; }
            invalidar(); modal._dadosIniciais = {}; $('ce-valor').value = ''; $('ce-uf').value = '';
            opcoes($('ce-municipio'), [], 'Escolha a UF primeiro'); opcoes($('ce-cartorio-numero'), [], 'Escolha o município primeiro');
            selecionada = null; localSeq++; exibirModoMatricula('nova'); $('ce-valor').focus();
        });
        $('ce-conta').addEventListener('click', function () {
            if (ocupado || incerto) return;
            exibirModoMatricula('conta'); renderizarLista(); $('ce-busca').focus();
        });
        $('ce-trocar').addEventListener('click', function () {
            if (ocupado || incerto) return;
            exibirModoMatricula('conta'); $('ce-busca').focus();
        });
        form.querySelectorAll('[data-ce-filtro]').forEach(function (el) { el.addEventListener('click', function () {
            if (ocupado || incerto) return;
            filtroMatriculas = el.dataset.ceFiltro;
            if (selecionada && filtroMatriculas !== 'todas' && selecionada.origem !== filtroMatriculas) selecionada = null;
            form.querySelectorAll('[data-ce-filtro]').forEach(function (b) { b.setAttribute('aria-pressed', String(b === el)); });
            renderizarLista();
        }); });
        $('ce-mais').addEventListener('click', function () {
            if (ocupado || incerto) return;
            pagina++; listar(true);
        });
        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            if (ocupado || (!fonte && !incerto)) return;
            if (escolhendoMatricula && !incerto) {
                if (!selecionada) {
                    status('Selecione uma matrícula da conta ou use Informar nova matrícula.', true);
                    var primeira = $('ce-lista').querySelector('[data-ce-item]');
                    (primeira || $('ce-manual')).focus(); return;
                }
                exibirModoMatricula('conta', true); $('ce-valor').focus(); return;
            }
            if (!token) {
                var d = dados();
                if (!validacao.validar()) { status('Confira os campos destacados para continuar.', true); return; }
                var seq = ++sequencia;
                travar(true); status('Conferindo disponibilidade, valor e saldo…');
                var r = await contexto.req(raiz.dataset.urlCotar, { method: 'POST', body: { fonte: fonte, alvo_ref: tipo === 'telefone' ? null : $('ce-associacao').value, dados: d, finalidade_sensivel: $('ce-finalidade').value.trim() } });
                if (seq !== sequencia || !modal.isConnected) return;
                travar(false);
                if (!r.success || !r.cotacao_token || r.cap_gratuito && r.cap_gratuito.bloqueado) {
                    status(mensagem(r, r.saldo_suficiente === false ? 'Saldo insuficiente. Adicione saldo e confira o valor novamente.' : r.preco_estimado ? 'Não há preço definitivo para confirmar. Complete os dados do cartório.' : 'Não foi possível confirmar esta consulta. Confira os dados e tente novamente.'), true); return;
                }
                token = r.cotacao_token;
                var total = Number(r.custo_total_reais);
                $('ce-revisao').innerHTML = '<strong>' + esc(nomes[fonte]) + ' · ' + esc(brl(total)) + '</strong>'
                    + '<div>' + esc(Object.values(d).filter(Boolean).join(' · ')) + '</div>'
                    + (tipo === 'telefone' ? '<div>Cadastro automático do titular como cliente pelo CPF/CNPJ encontrado.</div>' : '<div>Associação: ' + esc($('ce-associacao').selectedOptions[0].textContent) + '</div>')
                    + '<div>Saldo após a consulta: ' + esc(brl(Number(r.saldo_disponivel_reais) - total)) + '</div>'
                    + (r.franquia_celulas_cobertas ? '<div>Consome a cota disponível do plano.</div>' : '')
                    + (r.prazo ? '<div>Prazo informado pelo cartório: ' + esc(r.prazo) + '.</div>' : '')
                    + (tipo === 'imovel' ? '<p class="ca-sub">Inclui taxas e emolumentos cotados para este cartório. Após o protocolo, o ato registral não permite estorno. A entrega segue o processamento e o prazo do cartório; acompanhe o pedido no resultado.</p>' : '');
                $('ce-revisao').hidden = false; status('Confira os dados e confirme para solicitar.');
                acao.textContent = total > 0 ? 'Solicitar por ' + brl(total) : (r.franquia_celulas_cobertas ? 'Confirmar com a cota do plano' : 'Confirmar sem custo');
                $('ce-revisao').scrollIntoView({ block: 'end', behavior: 'instant' });
                acao.focus({ preventScroll: true }); return;
            }
            incerto = true;
            try { sessionStorage.setItem(chave, token); } catch (err) { incerto = false; status('Habilite o armazenamento da sessão para enviar com proteção contra repetição.', true); return; }
            envioAtivo = true; travar(true); status('Enviando solicitação. Aguarde a confirmação…');
            var resultado = await contexto.req(raiz.dataset.urlExecutar, { method: 'POST', body: { cotacao_token: token } });
            envioAtivo = false;
            if (resultado.success && resultado.redirect_url) {
                try { sessionStorage.removeItem(chave); } catch (err) {}
                incerto = false; travar(false); modal.close(); contexto.salvar();
                if (typeof window.navigateTo === 'function') window.navigateTo(resultado.redirect_url); else window.location.href = resultado.redirect_url;
                return;
            }
            // 419/429/403 de middleware não conciliam um envio anterior: só o executor pode
            // afirmar que recusou sem executar. Conservar o token evita uma nova cobrança.
            if (resultado.pedido_recusado_sem_execucao === true) {
                try { sessionStorage.removeItem(chave); } catch (err) {}
                incerto = false; travar(false); invalidar();
            } else { travar(false); acao.textContent = 'Recuperar solicitação'; }
            status(mensagem(resultado, 'Resposta incerta. Recupere a mesma solicitação; não crie outro pedido.'), true);
        });
        modal.addEventListener('cancel', function (e) { if (envioAtivo) e.preventDefault(); });
        modal.addEventListener('keydown', function (e) {
            if (e.key !== 'Tab') return;
            var controles = Array.from(modal.querySelectorAll('button, input, select, textarea, a[href], summary'))
                .filter(function (el) { return !el.disabled && el.tabIndex >= 0 && el.getClientRects().length; });
            var primeiro = controles[0], ultimo = controles[controles.length - 1];
            if (primeiro && e.shiftKey && document.activeElement === primeiro) { e.preventDefault(); ultimo.focus(); }
            else if (ultimo && !e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primeiro.focus(); }
        });
        modal.querySelectorAll('[data-ce-fechar]').forEach(function (el) { el.addEventListener('click', function () { if (!envioAtivo) modal.close(); }); });
        modal.addEventListener('close', function () { guardarVisita(); sequencia++; listaSeq++; localSeq++; clearTimeout(timer); if (!envioAtivo) travar(false); if (foco && foco.isConnected) foco.focus(); });
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.consultaEspecifica = function () { sequencia++; listaSeq++; localSeq++; clearTimeout(timer); };
        raiz._especifica = { abrir: abrir };
        return raiz._especifica;
    };
})();
