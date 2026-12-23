/*
 * Consulta pelo alvo · etapa 1 "Quem você vai consultar?" (piloto admin).
 * Monta a RELAÇÃO de alvos e entrega `/app/consultas?alvo=cliente:1,participante:2,…`.
 * Não cria nem cobra nada por conta própria: quem casa documento, cria alvo fora da carteira e
 * cobra continua sendo o ConsultaController (resolver, resolver-lote, listas da carteira).
 * docs/produtos/consulta-cnpj/fluxo-por-alvo.md
 */
(function () {
    'use strict';

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }

    // Sempre devolve objeto: resposta não-JSON (419, 429, 500 com HTML) vira {success:false}.
    function req(url, opts) {
        opts = opts || {};
        opts.headers = Object.assign({ 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, opts.headers || {});
        if (opts.body && typeof opts.body !== 'string') {
            opts.headers['Content-Type'] = 'application/json';
            opts.headers['X-CSRF-TOKEN'] = csrf();
            opts.body = JSON.stringify(opts.body);
        }
        opts.credentials = 'same-origin';
        return fetch(url, opts).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) {
                j = j && typeof j === 'object' ? j : {};
                j._http = r.status;
                if (!r.ok && j.success === undefined) j.success = false;
                return j;
            });
        }).catch(function () {
            return { success: false, _http: 0, error: 'Sem conexão com o servidor. Tente de novo.' };
        });
    }

    function erroDe(j, padrao) {
        if (j.error) return j.error;
        if (j.errors) { for (var k in j.errors) { if (j.errors[k] && j.errors[k][0]) return j.errors[k][0]; } }
        if (j.message) return j.message;
        if (j._http === 429) return 'Muitas tentativas seguidas. Espere um minuto e tente de novo.';
        if (j._http === 419) return 'Sua sessão expirou. Recarregue a página.';
        return padrao;
    }

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function digitos(v) { return String(v || '').replace(/\D/g, ''); }
    function fmtDoc(v) {
        var d = digitos(v);
        if (d.length === 14) return d.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5');
        if (d.length === 11) return d.replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/, '$1.$2.$3-$4');
        return v || '';
    }
    function fmtData(v) {
        var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v || ''));
        return m ? m[3] + '/' + m[2] + '/' + m[1] : (v || '');
    }
    function plural(n, um, varios) { return n + ' ' + (n === 1 ? um : varios); }
    function iniciais(nome) {
        var p = String(nome || '').split(/\s+/).filter(function (w) { return w.length > 2; });
        return (p.slice(0, 2).map(function (w) { return w[0]; }).join('') || '?').toUpperCase();
    }
    function hexSeguro(h, padrao) { return /^#[0-9a-f]{3,8}$/i.test(String(h || '')) ? h : padrao; }

    // Badge: cor clara inline (regra do DS); `data-tom` é o gancho do tema escuro no CSS.
    var TONS = {
        ok: ['#e5f3ec', '#047857'], warn: ['#fdf2e2', '#a4520a'], bad: ['#fbe9ee', '#9f1239'],
        info: ['#eaf1fb', '#1e4fa0'], mute: ['#edf0f4', '#384457'],
    };
    function badge(tom, texto, prefixoHtml) {
        tom = TONS[tom] ? tom : 'mute';
        var t = TONS[tom];
        return '<span class="ca-badge" data-tom="' + tom + '" style="background-color:' + t[0] + ';color:' + t[1] + '">' + (prefixoHtml || '') + esc(texto) + '</span>';
    }

    var ICO = {
        check: '<svg fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>',
        x: '<svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>',
        grupo: '<svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20v-1a4 4 0 00-4-4H7a4 4 0 00-4 4v1m18 0v-1a4 4 0 00-3-3.87M14 3.13a4 4 0 010 7.75M10 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>',
        seta: '<svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6l6 6-6 6"/></svg>',
        predio: '<svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V5a2 2 0 012-2h6a2 2 0 012 2v16m0-10h2a2 2 0 012 2v8M9 7h2m-2 4h2m-2 4h2"/></svg>',
        chevron: '<svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 6l6 6-6 6"/></svg>',
    };

    var EXIBIR_CARTEIRA = 20;

    function init() {
        var raiz = document.getElementById('consulta-alvos');
        // A marca pertence ao nó vivo: atributos data-* viajam no snapshot do SPA,
        // mas seus listeners não, e impediriam o init ao voltar pelo histórico.
        if (!raiz || raiz._consultaAlvosIniciado) return;
        raiz._consultaAlvosIniciado = true;

        function $(sel) { return raiz.querySelector(sel); }
        function $$(sel) { return Array.prototype.slice.call(raiz.querySelectorAll(sel)); }
        function json(attr, padrao) { try { return JSON.parse(raiz.dataset[attr] || ''); } catch (e) { return padrao; } }

        var LIMITE = parseInt(raiz.dataset.limiteRelacao, 10) || 50;
        var FINALIDADE_MIN = parseInt(raiz.dataset.finalidadeMin, 10) || 10;
        var VINCULOS = json('vinculos', []);
        var VINCULO_PADRAO = raiz.dataset.vinculoPadrao || 'novo_cliente';
        var grupos = json('grupos', []);

        // Relação: {ref:'cliente:1'|'participante:2'|'grupo:3', nome, doc, tipoPessoa, uf,
        //           refsGrupo?:[...], provisorio?:bool, novo?:bool}
        var relacao = [];
        var removidos = null;
        var chaveRascunho = raiz.dataset.rascunhoChave;
        try {
            var salvo = JSON.parse(sessionStorage.getItem(chaveRascunho) || 'null');
            if (salvo && Array.isArray(salvo.itens) && Date.now() - salvo.em < 86400000) {
                relacao = salvo.itens.filter(function (i) {
                    return i && /^(cliente|participante|grupo):[1-9]\d*$/.test(i.ref)
                        && (!i.refsGrupo || (Array.isArray(i.refsGrupo) && i.refsGrupo.every(function (r) { return /^participante:[1-9]\d*$/.test(r); })));
                });
            }
        } catch (e) { /* Armazenamento indisponível não impede a consulta. */ }
        function salvarRascunho() {
            try { sessionStorage.setItem(chaveRascunho, JSON.stringify({ em: Date.now(), itens: relacao })); } catch (e) {}
        }
        // Tudo que a tela já viu da carteira, por ref — é daqui que a relação tira nome e
        // documento de quem entrou por ref, sem outra ida ao servidor.
        var conhecidos = {};
        var clientesTodos = null;
        var participantesIniciais = null;
        var seg = 'clientes';
        var linhas = [];
        var totalSeg = 0;
        var cartSeq = 0;

        function conhecer(item) {
            if (item && item.ref) conhecidos[item.ref] = Object.assign({}, conhecidos[item.ref] || {}, item);
        }
        function rotuloProvisorio(ref) {
            var p = ref.split(':');
            return (p[0] === 'cliente' ? 'Cliente' : 'Participante') + ' #' + p[1];
        }

        function refsExpandidas() {
            var vistos = {};
            var lista = [];
            relacao.forEach(function (i) {
                (i.refsGrupo || [i.ref]).forEach(function (r) { if (!vistos[r]) { vistos[r] = true; lista.push(r); } });
            });
            return lista;
        }
        function naRelacao(ref) { return relacao.some(function (i) { return i.ref === ref; }); }
        function adicionar(item, silencioso) {
            if (naRelacao(item.ref)) return false;
            removidos = null;
            relacao.push(item);
            if (!silencioso) { renderRelacao(); renderCarteira(); }
            return true;
        }
        function remover(ref) {
            removidos = relacao.slice();
            relacao = relacao.filter(function (i) { return i.ref !== ref; });
            renderRelacao(); renderCarteira();
        }
        function itemDeResposta(j) {
            var item = {
                ref: j.tipo + ':' + j.id, nome: j.nome, doc: fmtDoc(j.documento),
                tipoPessoa: j.tipo_pessoa, uf: j.uf || null,
            };
            conhecer(item);
            return item;
        }
        // Atalho só devolve refs: completa com o que a carteira já trouxe.
        function hidratar() {
            relacao.forEach(function (i) {
                if (!i.provisorio) return;
                var c = conhecidos[i.ref];
                if (c && c.nome) { Object.assign(i, { nome: c.nome, doc: c.doc, tipoPessoa: c.tipoPessoa, uf: c.uf, provisorio: false }); }
            });
        }

        // ---------- Relação ----------
        function renderRelacao() {
            hidratar();
            salvarRascunho();
            $('#ca-desfazer').hidden = !removidos;
            var refs = refsExpandidas();
            var total = refs.length;
            var excede = total > LIMITE;
            $('#ca-barra-mob').hidden = total === 0;
            raiz.classList.toggle('ca-tem-desfazer', !!removidos);
            $('#ca-limpar').hidden = relacao.length === 0;
            $('#ca-rel-total').textContent = '· ' + total;
            $('#ca-rel-sub').textContent = total ? 'Até ' + LIMITE + ' por consulta' : 'Nenhum selecionado ainda';

            $('#ca-rel-lista').innerHTML = relacao.map(function (i, n) {
                var flags = [];
                if (i.refsGrupo) {
                    flags.push(badge('mute', 'Grupo · ' + plural(i.refsGrupo.length, 'empresa', 'empresas')));
                }
                var nome = i.nome || i.doc || rotuloProvisorio(i.ref);
                var doc = i.refsGrupo ? '' : (i.doc && i.doc !== nome ? i.doc : '');
                var cnpj = !i.refsGrupo && digitos(i.doc).length === 14 ? digitos(i.doc) : '';
                return '<li class="ca-rel-item"><span class="ca-rel-ord">' + String(n + 1).padStart(2, '0') + '</span>'
                    + '<div class="ca-rel-corpo"><div class="ca-rel-nome">' + esc(nome) + '</div>'
                    + (doc ? '<div class="ca-rel-doc">' + esc(doc) + '</div>' : '')
                    + '<div class="ca-rel-flags">' + flags.join('') + '</div>'
                    + (cnpj ? '<button type="button" class="ca-link ca-rel-filiais" data-filiais="' + esc(cnpj) + '">Ver filiais</button>' : '') + '</div>'
                    + '<button type="button" class="ca-rm" data-rm="' + esc(i.ref) + '" aria-label="Tirar ' + esc(nome) + ' da relação">' + ICO.x + '</button></li>';
            }).join('');

            $('#ca-rel-vazio').hidden = relacao.length > 0;
            $('#ca-rel-resumo').hidden = relacao.length === 0;

            // Grupo só traz CNPJ (getParticipantesGrupo usa somenteCnpj), então conta como empresa.
            var pj = 0, pf = 0, incerto = 0;
            refs.forEach(function (r) {
                var dono = relacao.filter(function (i) { return i.ref === r; })[0];
                var tipo = dono ? dono.tipoPessoa : (conhecidos[r] && conhecidos[r].tipoPessoa) || 'PJ';
                if (tipo === 'PF') pf++; else if (tipo === 'PJ') pj++; else incerto++;
            });
            $('#ca-resumo-tipos').textContent = incerto ? plural(total, 'selecionado', 'selecionados')
                : [pj ? plural(pj, 'empresa', 'empresas') : '', pf ? plural(pf, 'pessoa', 'pessoas') : ''].filter(Boolean).join(' e ');

            var aviso = $('#ca-aviso-limite');
            aviso.hidden = !excede;
            aviso.textContent = excede
                ? 'A relação tem ' + total + ' alvos. O máximo por consulta é ' + LIMITE + '; tire ' + (total - LIMITE) + ' para continuar.'
                : '';
            var limite = $('#ca-limite');
            limite.textContent = total + ' de ' + LIMITE + ' selecionados';
            limite.toggleAttribute('data-excede', excede);

            $('#ca-continuar').innerHTML = esc('Escolher fontes') + ICO.seta;
            estadoContinuar();

            $('#ca-mob-qtd').textContent = total ? plural(total, 'selecionado', 'selecionados') : 'Nenhum alvo';
            $('#ca-mob-det').textContent = total
                ? (incerto ? 'Toque para ver a relação' : plural(pj, 'empresa', 'empresas') + ' · ' + plural(pf, 'pessoa', 'pessoas'))
                : 'Adicione pelo campo ou pela carteira';
        }
        // Matrícula/telefone/placa digitados sem ninguém na relação seguem direto, associados à
        // empresa própria da conta (data-empresa-propria, do servidor).
        function entradaDireta() {
            var config = entradas && entradas[entrada];
            return !!(config && !refsExpandidas().length && raiz.dataset.empresaPropria
                && $('#ca-entrada-valor').value.trim());
        }
        function estadoContinuar() {
            var total = refsExpandidas().length;
            var excede = total > LIMITE;
            var direto = entradaDireta();
            var bloqueado = excede || (!total && !direto);
            $('#ca-barra-mob').hidden = !total && !direto;
            raiz.classList.toggle('ca-entrada-direta', direto);
            $('#ca-mob-ver').disabled = direto;
            var verLista = $('.ca-mob-ver-lista');
            if (verLista) verLista.hidden = direto;
            if (direto) {
                $('#ca-mob-qtd').textContent = entradas[entrada].label;
                $('#ca-mob-det').textContent = 'Associada à sua empresa';
            }
            $('#ca-continuar').disabled = bloqueado;
            var passoFontes = raiz.querySelector('[data-cfa-ir-fontes]');
            if (passoFontes) passoFontes.setAttribute('aria-disabled', String(bloqueado));
            var bm = $('#ca-mob-continuar');
            bm.disabled = bloqueado;
            bm.textContent = excede ? 'Acima do limite' : 'Escolher fontes';
        }
        var entrada = 'pessoa';
        var entradas = {
            imovel: { label: 'Número da matrícula', placeholder: 'Ex.: 12345', campo: 'imovel_matricula', max: 40, ajuda: 'Ao continuar, escolha o serviço do imóvel: visualização, inteiro teor, certidões, monitor e outros. Depois, informe o estado, município e cartório.' },
            telefone: { label: 'Telefone ou celular com DDD', placeholder: 'Ex.: (11) 99999-9999', campo: 'telefone', fonte: 'titular_telefone', max: 20, ajuda: 'Comece pelo número para consultar informações sobre o titular.' },
            placa: { label: 'Placa do veículo', placeholder: 'Ex.: ABC1D23', campo: 'placa', fonte: 'confirmacao_veicular', max: 8, ajuda: 'Comece pela placa para consultar informações do veículo.' }
        };
        var valoresEntrada = {};
        var especifica = window.criarConsultaEspecifica(raiz, {
            req: req, esc: esc, erroDe: erroDe, refs: refsExpandidas, salvar: salvarRascunho,
            nome: function (ref) { return (conhecidos[ref] && conhecidos[ref].nome) || (ref === raiz.dataset.empresaPropria ? 'Sua empresa própria' : ref); }
        });
        $$('[data-entrada]').forEach(function (botao) {
            botao.addEventListener('click', function () {
                // Chip trancado (conta sem a fonte habilitada): explica o caminho e não abre o
                // campo. Quem decide é o servidor (`entradasBloqueadas`); o catálogo recusa igual.
                var bloqueio = $('#ca-entrada-bloqueio');
                if (botao.dataset.bloqueada) {
                    var nome = botao.dataset.entrada === 'nome' ? 'nome completo' : (botao.dataset.entrada === 'placa' ? 'placa de veículo' : 'telefone');
                    bloqueio.innerHTML = 'A consulta por ' + nome + ' fica disponível para contas habilitadas. '
                        + '<a href="/app/suporte?contexto=' + encodeURIComponent('Liberar consulta por ' + nome) + '" data-link>Fale com o suporte para liberar.</a>';
                    bloqueio.hidden = false;
                    return;
                }
                bloqueio.hidden = true;
                if (botao.dataset.entrada === 'nome') { abrirBuscaNome(campo.value); return; }
                if (entradas[botao.dataset.entrada]) { especifica.abrir(botao.dataset.entrada); return; }
                if (entrada === botao.dataset.entrada) return;
                valoresEntrada[entrada] = $('#ca-entrada-valor').value;
                entrada = botao.dataset.entrada;
                $$('[data-entrada]').forEach(function (b) { b.setAttribute('aria-pressed', String(b === botao)); });
                var config = entradas[entrada];
                $('#ca-entrada-dados').hidden = !config;
                $('#ca-entrada-erro').hidden = true;
                var input = $('#ca-entrada-valor');
                input.value = valoresEntrada[entrada] || '';
                trocarModo('digitar');
                $('.ca-modos').hidden = !!config;
                var associacao = $('#ca-associacao-busca');
                associacao.hidden = !config;
                associacao.open = false;
                (config ? associacao : $('#ca-busca-principal')).appendChild($('#ca-pessoa-busca'));
                estadoContinuar();
                if (!config) { $('#ca-campo').focus(); return; }
                $('#ca-entrada-label').textContent = config.label;
                $('#ca-entrada-ajuda').textContent = config.ajuda;
                input.placeholder = config.placeholder;
                // Limitar depois da colagem, que pode conter pontuação.
                input.removeAttribute('maxlength');
                input.inputMode = entrada === 'telefone' ? 'tel' : 'text';
                input.focus();
            });
        });
        $('#ca-entrada-valor').addEventListener('input', function (e) {
            if (e.isComposing || !entradas[entrada]) return;
            window.CamposConsulta.aplicarMascaraEntrada(this, entradas[entrada].campo);
            $('#ca-entrada-erro').hidden = true;
            estadoContinuar();
        });
        $('#ca-entrada-valor').addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' || e.isComposing) return;
            e.preventDefault();
            continuar();
        });
        $('#ca-entrada-valor').addEventListener('compositionend', function () {
            this.dispatchEvent(new Event('input', { bubbles: true }));
        });
        var modalImovel = $('#ca-imovel-modal');
        var focoAntesImovel = null;
        window.prepararFechamentoConsultaModal(modalImovel, function () { return false; });
        modalImovel.addEventListener('close', function () {
            if (focoAntesImovel && focoAntesImovel.isConnected) focoAntesImovel.focus();
        });
        $('[data-imovel-fechar]').addEventListener('click', function () { modalImovel.close(); });
        $$('[data-imovel-fonte]').forEach(function (botao) {
            botao.addEventListener('click', function () {
                modalImovel.close();
                continuar(botao.dataset.imovelFonte);
            });
        });
        function continuar(fonteImovel) {
            var refs = refsExpandidas();
            var config = entradas[entrada];
            if (config && !refs.length && raiz.dataset.empresaPropria) refs = [raiz.dataset.empresaPropria];
            if (!refs.length || refs.length > LIMITE) return;
            try { sessionStorage.removeItem(chaveRascunho + ':entrada'); } catch (e) {}
            if (config) {
                var valor = $('#ca-entrada-valor').value.trim();
                if (entrada === 'telefone') valor = digitos(valor);
                if (entrada === 'placa') valor = valor.toUpperCase().replace(/[-\s]/g, '');
                var valido = entrada === 'telefone' ? /^(?:55)?[1-9]\d{9,10}$/.test(valor)
                    : entrada === 'placa' ? /^[A-Z]{3}\d[A-Z0-9]\d{2}$/.test(valor)
                    : /^[A-Za-z0-9.\/-]{1,40}$/.test(valor);
                var erro = $('#ca-entrada-erro');
                erro.hidden = false;
                if (refs.length !== 1) { erro.textContent = 'Selecione apenas uma pessoa ou empresa para associar esta busca.'; erro.scrollIntoView({ block: 'center' }); return; }
                if (!valido) { erro.textContent = 'Confira o campo ' + config.label.toLowerCase() + '.'; $('#ca-entrada-valor').focus(); return; }
                if (entrada === 'imovel' && ['registradores_matricula', 'registradores_certidao'].indexOf(fonteImovel) === -1) {
                    erro.hidden = true;
                    $('#ca-imovel-numero').textContent = 'Matrícula ' + valor;
                    focoAntesImovel = document.activeElement;
                    if (!modalImovel.open) modalImovel.showModal();
                    return;
                }
                try {
                    sessionStorage.setItem(chaveRascunho + ':entrada', JSON.stringify({ em: Date.now(), ref: refs[0], campo: config.campo, fonte: entrada === 'imovel' ? fonteImovel : config.fonte, valor: valor }));
                } catch (e) { erro.textContent = 'O navegador não conseguiu guardar o dado. Habilite o armazenamento da sessão e tente novamente.'; return; }
                erro.hidden = true;
            }
            salvarRascunho();
            var url = '/app/consultas?fluxo=alvos&alvo=' + refs.join(',');
            // Fontes/kit/imóvel que vieram de um atalho da tela antiga (data-repasse, do servidor).
            if (raiz.dataset.repasse) url += '&' + raiz.dataset.repasse;
            if (typeof window.navigateTo === 'function') window.navigateTo(url); else window.location.href = url;
        }

        // ---------- Digitar ----------
        var campo = $('#ca-campo');
        var previa = $('#ca-previa');
        var atalhoNome = $('#ca-atalho-nome');
        var dicaFiliais = $('#ca-dica-filiais');
        $('#ca-buscar-cpf-nome').addEventListener('click', function () {
            $('[data-entrada="nome"]').click();
        });
        // "Você já consultou": matrícula, telefone, e-mail ou placa já pesquisados. Busca própria,
        // em paralelo às sugestões da carteira e com sequência própria (resposta velha não pinta).
        // docs/produtos/consulta-cnpj/historico-por-identificador.md
        var caixaJa = $('#ca-ja');
        var seqJa = 0;
        var timerJa = null;
        var CAMPO_DA_FONTE = { registradores_matricula: 'imovel_matricula', registradores_certidao: 'imovel_matricula',
            titular_telefone: 'telefone', titular_email: 'email', confirmacao_veicular: 'placa' };
        function pareceIdentificador(v) {
            var t = String(v || '').trim();
            if (!t) return false;
            if (t.indexOf('@') !== -1) return /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(t);
            if (/^[A-Za-z]{3}-?\d[A-Za-z0-9]\d{2}$/.test(t.replace(/\s/g, ''))) return true;
            // 14 dígitos (CNPJ) entram só pelo "Encontrado em consultas" — empresa achada no nome de
            // alguém; o servidor não classifica CNPJ como "já consultado".
            return /\d/.test(t) && /^[\dA-Za-z.\/\-\s()+]{1,20}$/.test(t);
        }
        function limparJa() { seqJa++; if (caixaJa) caixaJa.innerHTML = ''; }
        function buscarJa(v) {
            clearTimeout(timerJa);
            if (!caixaJa || !raiz.dataset.urlJaConsultados || !pareceIdentificador(v)) { limparJa(); return; }
            var seq = ++seqJa;
            timerJa = setTimeout(function () {
                req(raiz.dataset.urlJaConsultados + '?termo=' + encodeURIComponent(v.trim())).then(function (j) {
                    if (seq !== seqJa) return;
                    var grupos = (j && j.grupos) || [];
                    var achados = (j && j.encontrados) || [];
                    caixaJa.innerHTML = (grupos.length ? '<div class="ca-ja"><div class="ca-ja-cab">' + esc('Você já consultou') + '</div>'
                        + grupos.map(function (g, i) {
                            var quando = g.consultado_em ? g.consultado_em.split('-').reverse().slice(0, 2).join('/') : '';
                            return '<div class="ca-ja-item">'
                                + '<div class="ca-ja-id"><b>' + esc(g.rotulo) + '</b><span class="ca-sub">'
                                + esc([quando, g.alvo_nome].filter(Boolean).join(' · ')) + '</span></div>'
                                + '<div class="ca-ja-acoes">'
                                + '<a class="ca-btn" href="/app/consulta/lote/' + Number(g.lote_id) + '" data-link>Ver resultado</a>'
                                + '<button type="button" class="ca-btn-pri" data-ja-repetir="' + i + '">Consultar de novo</button>'
                                + '</div></div>';
                        }).join('') + '</div>' : '')
                        // "Encontrado em consultas": o que uma consulta DESCOBRIU (matrícula da pesquisa
                        // prévia, placa, empresa, contato da ficha), separado do que o usuário digitou.
                        + (achados.length ? '<div class="ca-ja"><div class="ca-ja-cab">' + esc('Encontrado em consultas') + '</div>'
                        + achados.map(function (g, i) {
                            var quando = g.consultado_em ? g.consultado_em.split('-').reverse().slice(0, 2).join('/') : '';
                            var pode = g.consultar_url || g.consultar_fonte;
                            return '<div class="ca-ja-item">'
                                + '<div class="ca-ja-id"><b>' + esc(g.rotulo) + '</b><span class="ca-sub">'
                                + esc([g.fonte_nome, g.alvo_nome, quando].filter(Boolean).join(' · ')) + '</span></div>'
                                + '<div class="ca-ja-acoes">'
                                + (g.ver_url ? '<a class="ca-btn" href="' + esc(g.ver_url) + '" data-link>' + esc(g.ver_rotulo || 'Ver') + '</a>' : '')
                                + (pode ? '<button type="button" class="ca-btn-pri" data-enc-consultar="' + i + '">' + esc(g.consultar_rotulo || 'Consultar') + '</button>' : '')
                                + '</div></div>';
                        }).join('') + '</div>' : '');
                    caixaJa._grupos = grupos;
                    caixaJa._achados = achados;
                }).catch(function () { if (seq === seqJa) caixaJa.innerHTML = ''; });
            }, 250);
        }
        function repetirJa(g) {
            var ref = g.alvo_ref || raiz.dataset.empresaPropria;
            var campoEntrada = CAMPO_DA_FONTE[g.fonte];
            if (!ref || !campoEntrada) return;
            if (campoEntrada !== 'email') {
                especifica.abrir(campoEntrada === 'imovel_matricula' ? 'imovel' : campoEntrada, { dados: g.dados || {}, ref: ref });
                return;
            }
            try {
                sessionStorage.setItem(chaveRascunho + ':entrada', JSON.stringify({ em: Date.now(), ref: ref, campo: campoEntrada, fonte: g.fonte, valor: g.dados[campoEntrada] || g.identificador }));
                // Só IMÓVEL vai para `:dados` (lista fechada `CAMPOS_RASCUNHO` da etapa 2): telefone,
                // e-mail e placa já viajam em `:entrada` e não ficam guardados. Merge, para não apagar
                // o imóvel salvo de outro alvo.
                if (g.tipo === 'matricula') {
                    var salvo = JSON.parse(sessionStorage.getItem(chaveRascunho + ':dados') || 'null');
                    var porAlvo = (salvo && salvo.alvos && typeof salvo.alvos === 'object') ? salvo.alvos : {};
                    porAlvo[ref] = Object.assign({}, porAlvo[ref] || {}, g.dados || {});
                    sessionStorage.setItem(chaveRascunho + ':dados', JSON.stringify({ em: Date.now(), alvos: porAlvo }));
                }
            } catch (e) { return; }
            var url = '/app/consultas?fluxo=alvos&alvo=' + encodeURIComponent(ref);
            if (typeof window.navigateTo === 'function') window.navigateTo(url); else window.location.href = url;
        }
        if (caixaJa) caixaJa.addEventListener('click', function (e) {
            var enc = e.target.closest('[data-enc-consultar]');
            if (enc && caixaJa._achados) {
                var a = caixaJa._achados[Number(enc.dataset.encConsultar)];
                if (!a) return;
                // Bem achado: link pronto da oferta (o mesmo do canvas, cartório já resolvido) — o
                // preço é confirmado lá. Contato da ficha: busca reversa pelo atalho do "Consultar de novo".
                if (a.consultar_url) {
                    if (typeof window.navigateTo === 'function') window.navigateTo(a.consultar_url); else window.location.href = a.consultar_url;
                } else if (a.consultar_fonte) {
                    repetirJa({ tipo: a.tipo, fonte: a.consultar_fonte, alvo_ref: a.alvo_ref, identificador: a.identificador, dados: a.dados || {} });
                }
                return;
            }
            var b = e.target.closest('[data-ja-repetir]');
            if (!b || !caixaJa._grupos) return;
            repetirJa(caixaJa._grupos[Number(b.dataset.jaRepetir)]);
        });
        var tipos = $('#ca-tipos');
        var previaSeq = 0;
        var nomeTimer = null;

        function tipoDe(v) {
            var d = digitos(v);
            if (d.length === 14) return 'CNPJ';
            if (d.length === 11 && !/[a-z]/i.test(v)) return 'CPF';
            if (v.trim().length >= 3 && !d.length) return 'Nome';
            return null;
        }
        function renderTipos(t) {
            tipos.innerHTML = '<span class="ca-sub">Reconhece:</span>' + ['CNPJ', 'CPF', 'Nome'].map(function (x) {
                return '<span class="ca-tipo' + (x === t ? ' is-on' : '') + '">' + (x === 'Nome' ? 'Nome na carteira' : x) + '</span>';
            }).join('');
        }
        function limparCampo() {
            campo.value = '';
            atalhoNome.hidden = true;
            previa.innerHTML = '';
            previaSeq++;
            clearTimeout(timerJa);
            limparJa();
            fecharSugestoes();
            renderTipos(null);
        }
        function resolver(documento, extra) {
            return req(raiz.dataset.urlResolver, { method: 'POST', body: Object.assign({ documento: documento }, extra || {}) });
        }
        // `onde` = elemento que recebe o formulário de alvo novo (dentro da prévia, se houver).
        function aoResolver(j, onde, nomeSugerido) {
            if (j.success && (j.status === 'existente' || j.status === 'criado')) {
                var item = itemDeResposta(j);
                if (j.status === 'criado') item.novo = true;
                adicionar(item);
                limparCampo();
                campo.focus();
                return;
            }
            if (j.success && j.status === 'novo' && j.requer_associacao) {
                // CNPJ fora da carteira vira cliente sozinho, com a ficha da Receita. CPF segue o
                // formulário: guardar pessoa física exige a finalidade (LGPD).
                if (j.tipo_pessoa === 'PJ' && raiz.dataset.urlCarteira) { guardarCnpjDireto(j, onde, nomeSugerido); return; }
                formNovo(j, onde, nomeSugerido);
                return;
            }
            mostrarErro(onde, erroDe(j, 'Não deu para usar este documento.'));
        }
        // Lotes de `data-carteira-lote` (20), EM SÉRIE: uma lista de centenas não dispara centenas de
        // idas à Receita de uma vez. `aoLote(feitos, total)` informa o progresso; `vivo()` falso
        // interrompe (a lista mudou no meio).
        function guardarNaCarteira(docs, aoLote, vivo) {
            var tamanho = Math.max(1, parseInt(raiz.dataset.carteiraLote, 10) || 20);
            var resultados = [];
            var i = 0;
            function proximo() {
                if (i >= docs.length || (vivo && !vivo())) return Promise.resolve(resultados);
                var lote = docs.slice(i, i + tamanho);
                return req(raiz.dataset.urlCarteira, { method: 'POST', body: { documentos: lote } }).then(function (j) {
                    var r = (j.success && j.resultados) || lote.map(function (d) {
                        return { documento: d, status: 'indisponivel', motivo: erroDe(j, 'Não deu para guardar agora.') };
                    });
                    resultados = resultados.concat(r);
                    i += lote.length;
                    if (aoLote) aoLote(Math.min(i, docs.length), docs.length);
                    return proximo();
                });
            }
            return proximo();
        }
        function guardarCnpjDireto(j, onde, nomeSugerido) {
            var host = onde || previa;
            mostrarAviso(host, 'Guardando ' + fmtDoc(j.documento) + ' na sua carteira…');
            guardarNaCarteira([j.documento]).then(function (rs) {
                var x = rs[0];
                if (x && (x.status === 'criado' || x.status === 'existente') && x.item) {
                    aoResolver(Object.assign({ success: true, status: x.status }, x.item), onde, nomeSugerido);
                    return;
                }
                // Sem ficha da Receita, no teto do plano ou erro: volta ao formulário de sempre.
                formNovo(j, onde, nomeSugerido);
                if (x && x.motivo) mostrarErro(host, x.motivo);
            });
        }
        function mostrarAviso(alvo, msg) {
            var velho = alvo.querySelector(':scope > .ca-aviso-carteira');
            if (velho) velho.remove();
            alvo.insertAdjacentHTML('beforeend', '<p class="ca-sub ca-aviso-carteira" role="status">' + esc(msg) + '</p>');
        }
        function mostrarErro(onde, msg) {
            var alvo = onde || previa;
            var velho = alvo.querySelector(':scope > .ca-erro');
            if (velho) velho.remove();
            alvo.insertAdjacentHTML('beforeend', '<p class="ca-erro" role="alert">' + esc(msg) + '</p>');
        }

        function formNovo(j, onde, nomeSugerido) {
            var pf = j.tipo_pessoa === 'PF';
            var host = onde || previa;
            var existente = host.querySelector('.ca-novo');
            if (existente) existente.remove();
            var rod = host.querySelector('.ca-previa-rod');
            if (rod) rod.hidden = true;

            var clientesOpc = (clientesTodos || []).filter(function (c) { return !c.propria; }).map(function (c) {
                return '<option value="' + esc(c.id) + '">' + esc(c.nome) + (c.doc ? ' · ' + esc(c.doc) : '') + '</option>';
            }).join('');
            var opcoes = VINCULOS.filter(function (o) { return (j.opcoes || []).indexOf(o.valor) !== -1; }).map(function (o) {
                return '<label class="ca-opcao"><input type="radio" name="associacao" value="' + esc(o.valor) + '"' + (o.valor === VINCULO_PADRAO ? ' checked' : '') + '>'
                    + '<b>' + esc(o.titulo) + '</b><span class="ca-sub">' + esc(o.ajuda) + '</span></label>';
            }).join('');

            host.insertAdjacentHTML('beforeend',
                '<form class="ca-novo" novalidate>'
                + '<p class="ca-novo-titulo">' + esc(fmtDoc(j.documento)) + ' ainda não está na sua carteira</p>'
                + '<p class="ca-sub">Diga como guardar antes de pôr na relação. Guardar não custa nada.</p>'
                + '<label class="ca-f">' + (pf ? 'Nome completo' : 'Razão social')
                + '<input type="text" name="nome" required maxlength="200" autocomplete="off" value="' + esc(nomeSugerido || '') + '"></label>'
                + (pf ? '<div class="ca-cpf-busca" data-cpf-busca hidden>'
                    + '<button type="button" class="ca-btn" data-buscar-nome hidden></button>'
                    + '<span class="ca-sub" data-cpf-status aria-live="polite"></span></div>' : '')
                + '<fieldset><legend>Como guardar este documento</legend>' + opcoes + '</fieldset>'
                + '<label class="ca-f" data-so-cliente hidden>Cliente dono deste documento<select name="cliente_id"><option value="">Escolha o cliente</option>' + clientesOpc + '</select></label>'
                + (pf ? '<label class="ca-f">Motivo da consulta <span class="ca-sub">Descreva para que você precisa destes dados.</span>'
                    + '<textarea name="finalidade" required minlength="' + FINALIDADE_MIN + '" maxlength="2000" placeholder="Escreva ou use um atalho abaixo"></textarea></label>' : '')
                + '<div class="ca-novo-acoes"><button type="button" class="ca-btn" data-novo-cancelar>Cancelar</button>'
                + '<button type="submit" class="ca-btn-pri">Guardar e adicionar</button></div></form>');

            var form = host.querySelector('.ca-novo');
            var soCliente = form.querySelector('[data-so-cliente]');
            function sincronizarCliente() {
                var v = (form.querySelector('input[name="associacao"]:checked') || {}).value;
                soCliente.hidden = v !== 'cliente';
            }
            form.addEventListener('change', sincronizarCliente);
            sincronizarCliente();
            form.querySelector('[data-novo-cancelar]').addEventListener('click', function () {
                form.remove();
                if (rod) rod.hidden = false;
            });
            var primeiro = form.querySelector('input[name="nome"]');
            if (primeiro && !primeiro.value) primeiro.focus();
            var cpfEmVoo = false;
            if (pf) prepararBuscaNome(form, j.documento, primeiro, function (v) { cpfEmVoo = v; });

            form.addEventListener('submit', function (e) {
                e.preventDefault();
                if (cpfEmVoo) return;
                var f = new FormData(form);
                var corpo = { nome: String(f.get('nome') || '').trim(), associacao: f.get('associacao') };
                var falta = null;
                if (!corpo.nome) falta = pf ? 'Informe o nome completo.' : 'Informe a razão social.';
                if (corpo.associacao === 'cliente') {
                    corpo.cliente_id = parseInt(f.get('cliente_id'), 10) || null;
                    if (!corpo.cliente_id) falta = falta || 'Escolha o cliente dono deste documento.';
                }
                if (pf) {
                    corpo.finalidade = String(f.get('finalidade') || '').trim();
                    if (corpo.finalidade.length < FINALIDADE_MIN) falta = falta || 'Descreva a finalidade com pelo menos ' + FINALIDADE_MIN + ' caracteres.';
                }
                var velho = form.querySelector('.ca-erro');
                if (velho) velho.remove();
                if (falta) { form.insertAdjacentHTML('beforeend', '<p class="ca-erro" role="alert">' + esc(falta) + '</p>'); return; }
                var btn = form.querySelector('button[type="submit"]');
                btn.disabled = true;
                resolver(j.documento, corpo).then(function (r) {
                    btn.disabled = false;
                    if (r.success && (r.status === 'existente' || r.status === 'criado')) { aoResolver(r, host); return; }
                    form.insertAdjacentHTML('beforeend', '<p class="ca-erro" role="alert">' + esc(erroDe(r, 'Não deu para guardar este documento.')) + '</p>');
                });
            });
        }

        // CPF novo sem nome: o mesmo par de endpoints do modal da tela antiga. `prefill` é grátis
        // (só relê o perfil PF já conhecido na conta); `descobrir-cpf` é a consulta PAGA (`/cpf3`)
        // e só nasce de clique. Quem decide se a conta pode (fonte liberada) e o preço é o servidor:
        // o botão só aparece quando o prefill oferece, com o valor que vai sair do saldo.
        var TAB_ID = 'alvos-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 8);
        function brl(v) { return Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); }
        function chaveIdempotencia() {
            return 'alvos-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2);
        }
        // A descoberta acontece na etapa Alvos. A fonte nominal nunca entra nas fontes seguintes.
        var modalNome = $('#ca-nome-modal');
        var formNome = $('#ca-nome-form');
        var validacaoNome = window.prepararValidacaoConsultaModal(formNome, function (el) {
            var valor = el.value.trim().replace(/\s+/g, ' ');
            if (el.name === 'nome' && (valor.length < 5 || valor.split(' ').length < 2 || !/^[\p{L} .'\-]+$/u.test(valor))) return 'Informe o nome completo, com pelo menos duas palavras.';
            if (el.name === 'finalidade' && el.value.trim().length < FINALIDADE_MIN) return 'Descreva o motivo da consulta com pelo menos ' + FINALIDADE_MIN + ' caracteres.';
            return '';
        }, function (el) {
            if (el.name === 'nome') window.CamposConsulta.aplicarMascaraEntrada(el, 'nome_busca');
        });
        var ofertaNome = json('buscaNome', {});
        var buscasNome = {};
        var buscaNomeAtual = null;
        var nomeOcupado = false;
        var focoAntesNome = null;
        function statusNome(texto, erro) {
            var el = $('#ca-nome-status');
            el.textContent = texto || '';
            el.classList.toggle('ca-erro', !!erro);
        }
        function ocuparNome(ocupado) {
            nomeOcupado = ocupado;
            modalNome.setAttribute('aria-busy', String(ocupado));
            $$('[data-nome-fechar]').forEach(function (b) { b.disabled = ocupado; });
            formNome.querySelectorAll('input, textarea, button').forEach(function (el) { el.disabled = ocupado; });
            $('#ca-nome-candidatos').disabled = ocupado;
            $('#ca-nome-guardar').disabled = ocupado || !$('#ca-nome-candidatos input:checked');
        }
        function mostrarCandidatosNome(busca) {
            var resposta = busca.resposta;
            formNome.hidden = true;
            $('#ca-nome-resposta').hidden = false;
            var candidatos = resposta.candidatos || [];
            $('#ca-nome-resumo').textContent = candidatos.length
                ? candidatos.length + ' pessoa(s) encontrada(s). Confira os dados antes de salvar.'
                    + (resposta.total_origem > candidatos.length ? ' A origem informou mais resultados do que devolveu; esta lista pode ser incompleta.' : '')
                : 'Nenhum CPF encontrado para este nome. Você pode fechar e conferir o nome ou informar o CPF diretamente.';
            $('#ca-nome-candidatos').innerHTML = '<legend>Confira o CPF e o nascimento e escolha a pessoa</legend>'
                + candidatos.map(function (c, i) {
                    return '<label class="ca-nome-candidato"><input type="radio" name="candidato" value="' + i + '">'
                        + '<span><b>' + esc(c.nome) + '</b><span class="ca-mono">' + esc(c.documento_formatado || fmtDoc(c.documento)) + '</span>'
                        + '<span class="ca-sub">Nascimento: ' + esc(c.nascimento || 'Não informado')
                        + (c.sexo ? ' · Sexo: ' + esc(c.sexo) : '') + '</span></span></label>';
                }).join('');
            $('#ca-nome-guardar').hidden = !candidatos.length;
            $('#ca-nome-guardar').disabled = true;
            statusNome('Busca concluída' + (resposta.preco > 0 ? ' · ' + brl(resposta.preco) + ' debitado.'
                : ofertaNome.cota ? ' · ' + ofertaNome.cota.rotulo : ' · incluída no plano.'));
        }
        function abrirBuscaNome(nome) {
            if (nomeOcupado) return;
            focoAntesNome = document.activeElement;
            var valor = String(nome || '').trim().replace(/\s+/g, ' ');
            formNome.elements.nome.value = valor;
            window.CamposConsulta.aplicarMascaraEntrada(formNome.elements.nome, 'nome_busca');
            validacaoNome.limpar();
            formNome.hidden = false;
            $('#ca-nome-resposta').hidden = true;
            const precoNome = $('#ca-nome-preco');
            precoNome.textContent = 'Cadastrar o cliente depois da busca não custa nada.';
            if (ofertaNome.cota) precoNome.insertAdjacentHTML('afterbegin', window.seloCotaHtml(ofertaNome.cota, { precoNoBotao: ofertaNome.preco }) + ' ');
            $('#ca-nome-buscar').textContent = 'Buscar CPF e dados · ' + (ofertaNome.preco > 0 ? brl(ofertaNome.preco) : ofertaNome.na_cota ? 'usar cota' : 'incluído no plano');
            statusNome('');
            buscaNomeAtual = buscasNome[valor.toLocaleUpperCase('pt-BR')] || null;
            if (buscaNomeAtual && buscaNomeAtual.resposta) mostrarCandidatosNome(buscaNomeAtual);
            if (ofertaNome.disponivel !== true && !buscaNomeAtual) {
                $('#ca-nome-buscar').disabled = true;
                statusNome('A busca por nome está indisponível para esta conta no momento.', true);
            } else {
                $('#ca-nome-buscar').disabled = false;
            }
            modalNome.showModal();
            if (!formNome.hidden) (valor.split(/\s+/).length >= 2 ? formNome.elements.finalidade : formNome.elements.nome).focus();
        }
        window.prepararFechamentoConsultaModal(modalNome, function () { return nomeOcupado; });
        modalNome.addEventListener('cancel', function (e) { if (nomeOcupado) e.preventDefault(); });
        modalNome.addEventListener('close', function () { if (focoAntesNome && focoAntesNome.isConnected) focoAntesNome.focus(); });
        $$('[data-nome-fechar]').forEach(function (b) { b.addEventListener('click', function () { if (!nomeOcupado) modalNome.close(); }); });
        formNome.addEventListener('submit', function (e) {
            e.preventDefault();
            if (nomeOcupado || ofertaNome.disponivel !== true) return;
            var nome = formNome.elements.nome.value.trim().replace(/\s+/g, ' ');
            var finalidade = formNome.elements.finalidade.value.trim();
            if (!validacaoNome.validar()) { statusNome('Confira os campos destacados para continuar.', true); return; }
            var chave = nome.toLocaleUpperCase('pt-BR');
            var busca = buscasNome[chave];
            if (!busca || (!busca.resposta && busca.finalidade !== finalidade)) {
                busca = { nome: nome, finalidade: finalidade, idempotencia: chaveIdempotencia() };
                buscasNome[chave] = busca;
            }
            buscaNomeAtual = busca;
            if (busca.resposta) { mostrarCandidatosNome(busca); return; }
            ocuparNome(true);
            statusNome('Buscando CPF e dados. Aguarde a resposta; você continua na primeira tela.');
            req(raiz.dataset.urlDescobrirNome, { method: 'POST', body: {
                nome: busca.nome, finalidade: busca.finalidade, preco_confirmado: Number(ofertaNome.preco || 0), idempotencia: busca.idempotencia,
            } }).then(function (r) {
                ocuparNome(false);
                if (!r.success) {
                    statusNome(erroDe(r, 'Não foi possível concluir a busca. Tente novamente para recuperar esta solicitação.'), true);
                    if (r.tentativa_finalizada) { $('#ca-nome-buscar').disabled = true; }
                    return;
                }
                if (r.oferta) {
                    ofertaNome = r.oferta;
                    window.atualizarSaldoCota(ofertaNome.cota);
                }
                busca.resposta = r;
                mostrarCandidatosNome(busca);
            });
        });
        $('#ca-nome-candidatos').addEventListener('change', function () { $('#ca-nome-guardar').disabled = nomeOcupado || !$('#ca-nome-candidatos input:checked'); });
        $('#ca-nome-guardar').addEventListener('click', function () {
            var escolhido = $('#ca-nome-candidatos input:checked');
            var resposta = buscaNomeAtual && buscaNomeAtual.resposta;
            var candidato = resposta && escolhido && resposta.candidatos[Number(escolhido.value)];
            if (nomeOcupado || !candidato) return;
            ocuparNome(true);
            statusNome('Salvando o cliente e adicionando à seleção…');
            req(raiz.dataset.urlGuardarCpf, { method: 'POST', body: { selecao_token: resposta.selecao_token, documento: candidato.documento } }).then(function (r) {
                ocuparNome(false);
                if (!r.success || r.tipo !== 'cliente') { statusNome(erroDe(r, 'Não foi possível salvar o cliente. Tente novamente; a busca não será cobrada de novo.'), true); return; }
                aoResolver(r);
                modalNome.close();
                // Recarrega a carteira; a seleção e o nascimento permanecem disponíveis para a etapa 2.
                if (seg === 'clientes') carregarCarteira();
            });
        });

        function prepararBuscaNome(form, documento, campoNome, emVoo) {
            var caixa = form.querySelector('[data-cpf-busca]');
            var btn = form.querySelector('[data-buscar-nome]');
            var status = form.querySelector('[data-cpf-status]');
            if (!caixa || !raiz.dataset.urlPrefill) return;
            var nomeEditado = !!campoNome.value.trim();
            var idem = chaveIdempotencia();
            campoNome.addEventListener('input', function () { nomeEditado = true; });

            function aviso(txt, tom) {
                status.textContent = txt || '';
                status.dataset.tom = tom || '';
                caixa.hidden = !txt && btn.hidden;
            }
            function preencher(nome, origem) {
                if (!nome) return;
                if (!nomeEditado || !campoNome.value.trim()) {
                    campoNome.value = nome;
                    aviso(origem, 'ok');
                } else {
                    aviso('Identidade localizada: ' + nome + '. Mantivemos o nome que você digitou.', 'ok');
                }
            }

            req(raiz.dataset.urlPrefill, { method: 'POST', body: { documento: documento, tab_id: TAB_ID } }).then(function (r) {
                if (!form.isConnected || !r.success) return;
                if (r.status === 'preenchido' && r.nome) { preencher(r.nome, 'Nome já conhecido nesta conta, sem custo.'); return; }
                var oferta = r.consulta_cpf || {};
                if (r.status !== 'oferecer_consulta' || !oferta.disponivel) return;
                btn.dataset.preco = String(oferta.preco_reais);
                btn.textContent = oferta.incluso_no_plano
                    ? 'Buscar nome pelo CPF · ' + (oferta.cota ? 'usar cota' : 'incluído no plano')
                    : 'Buscar nome pelo CPF · ' + brl(oferta.preco_reais);
                btn.hidden = false;
                aviso('Traz nome, nascimento e filiação a partir do CPF. Base privada, sem fé pública.');
                if (oferta.cota) status.insertAdjacentHTML('afterbegin', window.seloCotaHtml(oferta.cota, { precoNoBotao: oferta.preco_reais }) + ' ');
            });

            btn.addEventListener('click', function () {
                var fin = form.querySelector('textarea[name="finalidade"]');
                var finalidade = fin ? fin.value.trim() : '';
                if (finalidade.length < FINALIDADE_MIN) {
                    aviso('Descreva a finalidade abaixo (mínimo de ' + FINALIDADE_MIN + ' caracteres) antes de buscar dados pessoais.', 'erro');
                    if (fin) fin.focus();
                    return;
                }
                var rotulo = btn.textContent;
                btn.disabled = true;
                btn.textContent = 'Consultando…';
                emVoo(true);
                aviso('Consultando a identidade. Pode levar alguns segundos…');
                req(raiz.dataset.urlDescobrirCpf, {
                    method: 'POST',
                    body: { documento: documento, finalidade: finalidade, idempotency_key: idem, tab_id: TAB_ID, preco_confirmado: Number(btn.dataset.preco) },
                }).then(function (r) {
                    emVoo(false);
                    btn.disabled = false;
                    btn.textContent = rotulo;
                    if (!form.isConnected) return;
                    if (!r.success || !r.nome) {
                        aviso(erroDe(r, 'Não deu para consultar este CPF. Informe o nome manualmente.'), 'erro');
                        return;
                    }
                    btn.hidden = true;
                    if (r.cota) {
                        window.atualizarSaldoCota(r.cota);
                        if (r.oferta_nome && ofertaNome.disponivel) ofertaNome = r.oferta_nome;
                    }
                    preencher(r.nome, r.do_cache
                        ? 'Identidade já conhecida nesta conta, sem nova cobrança.'
                        : 'Nome localizado pelo CPF' + (r.preco_reais > 0 ? ' · ' + brl(r.preco_reais) + ' debitado.' : '.'));
                });
            });
        }

        function tomSituacao(s) {
            var v = String(s || '').toUpperCase();
            if (!v) return null;
            if (v === 'ATIVA') return 'ok';
            if (v === 'SUSPENSA') return 'warn';
            return 'bad';
        }
        function mostrarPreviaCnpj(doc) {
            var seq = ++previaSeq;
            var docFmt = fmtDoc(doc);
            previa.innerHTML = '<div class="ca-previa"><div class="ca-previa-top"><span class="ca-monograma">…</span>'
                + '<div class="ca-previa-id"><div class="ca-previa-nome">Lendo a ficha na Receita…</div><div class="ca-rel-doc">' + esc(docFmt) + '</div></div></div></div>';
            req(raiz.dataset.urlPrevia, { method: 'POST', body: { documento: doc } }).then(function (j) {
                if (seq !== previaSeq) return;
                if (!j.success) { previa.innerHTML = '<p class="ca-erro" role="alert">' + esc(erroDe(j, 'Não deu para ler este CNPJ agora.')) + '</p>'; return; }
                var f = j.ficha;
                var nome = f && f.razao_social ? f.razao_social : '';
                var jaNaRelacao = j.na_carteira && naRelacao(j.na_carteira);
                var tom = f ? tomSituacao(f.situacao_cadastral) : null;
                var situ = f && f.situacao_cadastral
                    ? badge(tom, f.situacao_cadastral.charAt(0).toUpperCase() + f.situacao_cadastral.slice(1).toLowerCase() + ' na Receita')
                    : '';
                var topo = '<div class="ca-previa-top"><span class="ca-monograma" aria-hidden="true">' + esc(iniciais(nome || 'CNPJ')) + '</span>'
                    + '<div class="ca-previa-id"><div class="ca-previa-nome">' + esc(nome || 'CNPJ ' + docFmt) + '</div>'
                    + '<div class="ca-rel-doc">' + esc(docFmt) + '</div></div>' + situ + '</div>';
                var campos = f
                    ? '<div class="ca-previa-campos">' + [
                        ['Sede', [f.municipio, f.uf].filter(Boolean).join('/')],
                        ['Abertura', fmtData(f.data_inicio_atividade)],
                        ['Porte', f.porte],
                        ['CNAE principal', f.cnae_principal],
                    ].map(function (p) { return '<div><div class="ca-k">' + p[0] + '</div><div class="ca-v">' + esc(p[1] || '-') + '</div></div>'; }).join('') + '</div>'
                    : '<div class="ca-previa-rod"><span class="ca-sub">A ficha pública não respondeu agora. Dá para adicionar mesmo assim.</span></div>';
                var acao = j.na_carteira ? 'Já está na sua carteira.' : 'Fora da sua carteira. Na hora de adicionar, você escolhe como guardar.';
                previa.innerHTML = '<div class="ca-previa">' + topo + campos
                    + '<div class="ca-previa-rod"><span class="ca-sub">' + esc(acao) + '</span>'
                    + '<button type="button" class="ca-btn-pri" data-add-doc="' + esc(doc) + '"' + (jaNaRelacao ? ' disabled' : '') + '>'
                    + (jaNaRelacao ? 'Já está na relação' : 'Adicionar à relação') + '</button>'
                    + '<button type="button" class="ca-btn" data-filiais="' + esc(doc) + '">Ver matriz e filiais</button></div></div>';
                previa.dataset.nomeSugerido = nome;
            });
        }
        // ---------- Sugestões enquanto digita ----------
        // A lista abre desde o começo da digitação: 2 letras de nome ou 4 dígitos de documento. O
        // trecho de documento casa em qualquer posição (raiz do CNPJ, final do CPF), como no
        // BuscaAlvos do servidor. Documento COMPLETO de CNPJ continua indo para a prévia da Receita.
        var MIN_LETRAS = 2;
        var MIN_DIGITOS = 4;
        var sugHits = [];
        var sugAtivo = -1;

        function letras(v) { return String(v || '').replace(/[^a-zA-ZÀ-ÿ]/g, ''); }
        function modoSugestao(v) {
            var d = digitos(v);
            if (letras(v).length >= MIN_LETRAS) return 'texto';
            if (!letras(v).length && d.length >= MIN_DIGITOS) return 'doc';
            return null;
        }
        function semAcento(c) { return c.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
        // Destaca o trecho digitado. Documento: casa só os dígitos, pulando ponto, barra e traço.
        function destacar(texto, termo, soDigitos) {
            texto = String(texto || '');
            var alvo = soDigitos ? digitos(termo) : semAcento(String(termo || '').trim());
            if (!alvo) return esc(texto);
            var chars = [];
            var mapa = [];
            for (var i = 0; i < texto.length; i++) {
                var n = soDigitos ? (/\d/.test(texto[i]) ? texto[i] : '') : semAcento(texto[i]);
                for (var k = 0; k < n.length; k++) { chars.push(n[k]); mapa.push(i); }
            }
            var pos = chars.join('').indexOf(alvo);
            if (pos === -1) return esc(texto);
            var ini = mapa[pos];
            var fim = mapa[pos + alvo.length - 1] + 1;
            return esc(texto.slice(0, ini)) + '<mark class="ca-marca">' + esc(texto.slice(ini, fim)) + '</mark>' + esc(texto.slice(fim));
        }
        function fecharSugestoes() {
            sugHits = [];
            sugAtivo = -1;
            campo.setAttribute('aria-expanded', 'false');
            campo.removeAttribute('aria-activedescendant');
        }
        function marcarAtivo(i) {
            var itens = $$('.ca-sug-item');
            if (!itens.length) return;
            sugAtivo = (i + itens.length) % itens.length;
            itens.forEach(function (el, k) { el.setAttribute('aria-selected', String(k === sugAtivo)); });
            campo.setAttribute('aria-activedescendant', itens[sugAtivo].id);
            itens[sugAtivo].scrollIntoView({ block: 'nearest' });
        }
        function faltamDigitos(n) {
            if (n < 11) return 'Faltam ' + (11 - n) + ' dígitos para um CPF e ' + (14 - n) + ' para um CNPJ.';
            if (n < 14) return 'Faltam ' + (14 - n) + ' dígitos para um CNPJ.';
            return '';
        }
        // `cpfCompleto`: o CPF inteiro também procura na carteira; se não achar, oferece guardar.
        function sugerir(termo, cpfCompleto) {
            var seq = ++previaSeq;
            var modo = cpfCompleto ? 'doc' : modoSugestao(termo);
            var q = encodeURIComponent(modo === 'doc' ? digitos(termo) : termo.trim());
            var soDigitos = modo === 'doc';
            Promise.all([
                req('/app/consulta/nova/clientes?busca=' + q),
                req('/app/consulta/nova/participantes?per_page=8&busca=' + q),
            ]).then(function (rs) {
                if (seq !== previaSeq) return;
                var hits = (rs[0].data || []).map(linhaCliente).concat((rs[1].data || []).map(linhaParticipante));
                if (!soDigitos) {
                    var t = semAcento(termo.trim());
                    grupos.forEach(function (g) { if (semAcento(String(g.nome)).indexOf(t) !== -1) hits.push(linhaGrupo(g)); });
                }
                hits.forEach(conhecer);
                hits = hits.slice(0, 8);
                sugHits = hits;
                sugAtivo = -1;
                var aproximada = ((rs[0].busca || {}).aproximada || (rs[1].busca || {}).aproximada) && !soDigitos;
                var n = digitos(termo).length;
                var achouExato = cpfCompleto && hits.some(function (h) { return digitos(h.doc) === digitos(termo); });

                var html = '';
                if (hits.length) {
                    html += '<div class="ca-sugestoes" role="listbox" id="ca-sug" aria-label="Alvos da sua carteira">'
                        + '<div class="ca-sug-cab">' + (aproximada
                            ? 'Nada exato com “' + esc(termo.trim()) + '”. Parecidos na sua carteira:'
                            : (soDigitos ? 'Documentos da sua carteira com “' + esc(digitos(termo)) + '”' : 'Na sua carteira')) + '</div>'
                        + hits.map(function (h, i) {
                            var on = naRelacao(h.ref);
                            var mono = h.grupoId
                                ? '<span class="ca-monograma" data-tipo="grupo" aria-hidden="true">' + ICO.grupo + '</span>'
                                : '<span class="ca-monograma" data-tipo="' + esc(h.tipoPessoa) + '" aria-hidden="true">' + esc(iniciais(h.nome)) + '</span>';
                            var tipo = h.grupoId ? 'Grupo' : (h.ref.indexOf('cliente:') === 0 ? (h.propria ? 'Sua empresa' : 'Cliente') : 'Participante');
                            var selos = badge(h.grupoId ? 'mute' : (h.ref.indexOf('cliente:') === 0 ? 'info' : 'mute'), tipo)
                                + (h.uf ? badge('mute', h.uf) : '')
                                + (on ? badge('ok', 'Já na relação') : '');
                            return '<div class="ca-sug-item" role="option" id="ca-sug-' + i + '" aria-selected="false"'
                                + (on ? ' aria-disabled="true"' : '') + ' data-sug-ref="' + esc(h.ref) + '">'
                                + mono
                                + '<div class="ca-sug-id"><div class="ca-sug-nome">' + (soDigitos ? esc(h.nome) : destacar(h.nome, termo, false)) + '</div>'
                                + '<div class="ca-sub">' + (h.grupoId ? esc(h.doc) : '<span class="ca-mono">' + destacar(h.doc, soDigitos ? termo : '', soDigitos) + '</span>')
                                + (h.local ? ' · ' + esc(h.local) : '') + '</div></div>'
                                + '<div class="ca-sug-selos">' + selos + '</div>'
                                + '<span class="ca-sug-acao" aria-hidden="true">' + (on ? '' : 'Adicionar') + '</span></div>';
                        }).join('')
                        + '<div class="ca-sug-rod ca-sub"><span class="ca-kbd">↑</span><span class="ca-kbd">↓</span> escolhe · <span class="ca-kbd">Enter</span> adiciona · <span class="ca-kbd">Esc</span> fecha</div>'
                        + '</div>';
                    campo.setAttribute('aria-expanded', 'true');
                } else {
                    fecharSugestoes();
                }

                if (cpfCompleto && !achouExato) {
                    html += '<div class="ca-previa"><div class="ca-previa-rod">'
                        + '<span class="ca-sub">CPF ' + esc(fmtDoc(termo)) + ' fora da sua carteira. Na hora de adicionar, você escolhe como guardar.</span>'
                        + '<button type="button" class="ca-btn-pri" data-add-doc="' + esc(digitos(termo)) + '">Adicionar à relação</button></div></div>';
                } else if (soDigitos && n === 8) {
                    // Radical do CNPJ: os 8 primeiros caracteres são a empresa inteira.
                    html += '<div class="ca-previa"><div class="ca-previa-rod">'
                        + '<span class="ca-sub">' + esc(digitos(termo).replace(/^(\d{2})(\d{3})(\d{3})$/, '$1.$2.$3')) + ' é o radical de um CNPJ. Veja a matriz e as filiais dessa empresa.</span>'
                        + '<button type="button" class="ca-btn-pri" data-filiais="' + esc(digitos(termo)) + '">Ver matriz e filiais</button></div></div>';
                } else if (!hits.length) {
                    html += '<p class="ca-dica">' + (soDigitos
                        ? 'Nenhum documento da sua carteira tem “' + esc(digitos(termo)) + '”. ' + esc(faltamDigitos(n)) + ' Com o número completo dá para consultar alguém de fora.'
                        : 'Ninguém na carteira com “' + esc(termo.trim()) + '”. Para alguém de fora, use Buscar CPF pelo nome abaixo ou digite o documento completo.') + '</p>';
                }
                previa.dataset.nomeSugerido = '';
                previa.innerHTML = html;
                if (hits.length === 1 && !naRelacao(hits[0].ref)) marcarAtivo(0);
            });
        }
        function escolherSugestao(ref) {
            if (!ref || naRelacao(ref)) return;
            alternarPorRef(ref, true);
            fecharSugestoes();
        }
        previa.addEventListener('mousemove', function (e) {
            var it = e.target.closest('.ca-sug-item');
            if (!it) return;
            var i = $$('.ca-sug-item').indexOf(it);
            if (i !== sugAtivo) marcarAtivo(i);
        });

        campo.addEventListener('input', function (e) {
            if (e.isComposing) return;
            window.CamposConsulta.aplicarMascaraEntrada(campo, 'documento');
            var v = campo.value;
            atalhoNome.hidden = entrada !== 'pessoa' || modoSugestao(v) !== 'texto';
            if (dicaFiliais) dicaFiliais.hidden = v.trim() !== '';
            var t = tipoDe(v);
            renderTipos(t);
            clearTimeout(nomeTimer);
            fecharSugestoes();
            buscarJa(v);
            if (t === 'CNPJ') { mostrarPreviaCnpj(digitos(v)); return; }
            previaSeq++;
            previa.innerHTML = '';
            if (t === 'CPF') { nomeTimer = setTimeout(function () { sugerir(v, true); }, 150); return; }
            if (modoSugestao(v)) { nomeTimer = setTimeout(function () { sugerir(v, false); }, 250); }
        });
        campo.addEventListener('compositionend', function () {
            campo.dispatchEvent(new Event('input', { bubbles: true }));
        });
        campo.addEventListener('keydown', function (e) {
            var itens = $$('.ca-sug-item');
            if (e.key === 'ArrowDown' && itens.length) { e.preventDefault(); marcarAtivo(sugAtivo + 1); return; }
            if (e.key === 'ArrowUp' && itens.length) { e.preventDefault(); marcarAtivo(sugAtivo < 0 ? itens.length - 1 : sugAtivo - 1); return; }
            if (e.key === 'Escape') {
                if (itens.length || previa.innerHTML || (caixaJa && caixaJa.innerHTML)) { e.preventDefault(); previaSeq++; previa.innerHTML = ''; limparJa(); fecharSugestoes(); }
                return;
            }
            if (e.key !== 'Enter') return;
            if (sugAtivo >= 0 && itens[sugAtivo]) {
                e.preventDefault();
                escolherSugestao(itens[sugAtivo].dataset.sugRef);
                return;
            }
            var t = tipoDe(campo.value);
            if (t === 'CNPJ' || t === 'CPF') {
                e.preventDefault();
                if (previa.querySelector('.ca-novo')) return;
                var b = previa.querySelector('[data-add-doc]');
                // CNPJ com a prévia ainda chegando: espera o botão — o formulário de alvo novo
                // entraria num card que a prévia vai substituir.
                if (!b || b.disabled) return;
                adicionarDocumento(digitos(campo.value));
            }
        });
        function adicionarDocumento(doc) {
            var b = previa.querySelector('[data-add-doc]');
            if (b) b.disabled = true;
            var card = previa.querySelector('.ca-previa');
            resolver(doc).then(function (j) {
                if (b) b.disabled = false;
                aoResolver(j, card, previa.dataset.nomeSugerido || '');
            });
        }

        // ---------- Colar lista ----------
        var lista = $('#ca-lista');
        var contagem = $('#ca-contagem');
        var colarTimer = null;
        var colarSeq = 0;
        lista.addEventListener('input', function () {
            clearTimeout(colarTimer);
            colarTimer = setTimeout(conferirLista, 450);
        });
        // Mesmo corte e mesma chave do resolverAlvosEmLote (Documento::normalizar), só para contar
        // repetidos: o servidor descarta a repetição calado e a pessoa precisa saber.
        function dvCnpjAlfa(base) {
            var soma = 0;
            var peso = base.length - 7;
            for (var i = 0; i < base.length; i++) {
                soma += (base.charCodeAt(i) - 48) * peso;
                peso = peso === 2 ? 9 : peso - 1;
            }
            var r = soma % 11;
            return r < 2 ? 0 : 11 - r;
        }
        function cnpjAlfaValido(a) {
            if (!/^[0-9A-Z]{12}[0-9]{2}$/.test(a) || /^(.)\1+$/.test(a)) return false;
            var d1 = dvCnpjAlfa(a.slice(0, 12));
            return d1 === +a[12] && dvCnpjAlfa(a.slice(0, 13)) === +a[13];
        }
        function chaveDocumento(item) {
            var num = digitos(item);
            var alfa = String(item).toUpperCase().replace(/[^0-9A-Z]/g, '');
            if (alfa === num) return num;
            if (alfa.length === 14 && cnpjAlfaValido(alfa)) return alfa;
            if (num.length === 11 || num.length === 14) return num;
            return alfa.length === 14 ? alfa : num;
        }
        function contarRepetidos(texto) {
            var vistos = {};
            var repetidos = 0;
            String(texto).trim().split(/[\s,;|]+/).forEach(function (item) {
                var k = chaveDocumento(item);
                if (!k) return;
                if (vistos[k]) repetidos++; else vistos[k] = true;
            });
            return repetidos;
        }
        // `semGuardar`: a reconferência depois de guardar não tenta de novo quem ficou de fora
        // (sem ficha, no teto do plano) — senão cada recontagem voltaria à Receita.
        function conferirLista(aviso, semGuardar) {
            var seq = ++colarSeq;
            if (!lista.value.trim()) { contagem.innerHTML = ''; return; }
            contagem.innerHTML = '<span class="ca-sub">Conferindo a lista na sua carteira…</span>';
            req(raiz.dataset.urlResolverLote, { method: 'POST', body: { documentos: lista.value } }).then(function (j) {
                if (seq !== colarSeq) return;
                if (!j.success) { contagem.innerHTML = '<p class="ca-erro" role="alert">' + esc(erroDe(j, 'Não deu para conferir a lista.')) + '</p>'; return; }
                var achados = (j.encontrados || []).map(itemDeResposta);
                var novos = achados.filter(function (a) { return !naRelacao(a.ref); });
                var fora = j.nao_encontrados || [];
                var foraCnpj = fora.filter(function (d) { return d.tipo_pessoa === 'PJ'; }).map(function (d) { return d.documento; });
                if (!semGuardar && foraCnpj.length && raiz.dataset.urlCarteira) {
                    // CNPJ fora da carteira vira cliente sozinho, com a ficha da Receita, e a lista é
                    // conferida de novo: ele volta como "na carteira", pronto para a relação.
                    var progresso = function (feitos, total) {
                        contagem.innerHTML = '<span class="ca-sub" role="status">Guardando na sua carteira com os dados da Receita… '
                            + feitos + ' de ' + total + ' ' + (total === 1 ? 'CNPJ' : 'CNPJs') + '</span>';
                    };
                    progresso(0, foraCnpj.length);
                    guardarNaCarteira(foraCnpj, progresso, function () { return seq === colarSeq; }).then(function (rs) {
                        if (seq !== colarSeq) return;
                        var guardados = rs.filter(function (x) { return x.status === 'criado'; }).length;
                        var falhas = rs.filter(function (x) { return x.status !== 'criado' && x.status !== 'existente'; }).length;
                        conferirLista((guardados ? plural(guardados, 'CNPJ guardado', 'CNPJs guardados') + ' na carteira como cliente. ' : '')
                            + (falhas ? plural(falhas, 'não pôde ser guardado', 'não puderam ser guardados') + ' agora (sem resposta da Receita ou limite do plano).' : ''), true);
                    });
                    return;
                }
                var invalidos = j.invalidos || [];
                var repetidos = contarRepetidos(lista.value);
                var html = (aviso ? '<p class="ca-sub" style="flex-basis:100%" role="status">' + esc(aviso) + '</p>' : '')
                    + badge('ok', plural(achados.length, 'na carteira', 'na carteira'))
                    + (achados.length && novos.length < achados.length ? badge('mute', plural(achados.length - novos.length, 'já na relação', 'já na relação')) : '')
                    + (fora.length ? badge('warn', plural(fora.length, 'fora da carteira', 'fora da carteira')) : '')
                    + (invalidos.length ? badge('bad', plural(invalidos.length, 'inválido', 'inválidos')) : '')
                    + (repetidos ? badge('mute', repetidos + (repetidos === 1 ? ' repetido, contado uma vez' : ' repetidos, contados uma vez')) : '')
                    + '<span class="ca-espaco"></span>'
                    + (novos.length ? '<button type="button" class="ca-btn-pri" id="ca-colar-add">Adicionar ' + novos.length + ' à relação</button>' : '');
                if (fora.length) {
                    html += '<div class="ca-fora" style="flex-basis:100%"><span class="ca-sub">Fora da carteira entra um a um: CPF pede a finalidade, e CNPJ que não deu para guardar sozinho pede os dados. Toque num documento para abrir no campo:</span><ul>'
                        + fora.slice(0, 20).map(function (d) { return '<li><button type="button" class="ca-link" data-levar="' + esc(d.documento) + '">' + esc(fmtDoc(d.documento)) + '</button></li>'; }).join('')
                        + (fora.length > 20 ? '<li>e mais ' + (fora.length - 20) + '</li>' : '') + '</ul></div>';
                }
                if (invalidos.length) {
                    html += '<div class="ca-fora" style="flex-basis:100%"><span class="ca-sub">Não reconhecidos (confira os números):</span><ul>'
                        + invalidos.slice(0, 20).map(function (d) { return '<li>' + esc(d.documento) + (d.motivo ? ' <span class="ca-sub">(' + esc(d.motivo) + ')</span>' : '') + '</li>'; }).join('')
                        + (invalidos.length > 20 ? '<li>e mais ' + (invalidos.length - 20) + '</li>' : '') + '</ul></div>';
                }
                contagem.innerHTML = html;
                var b = contagem.querySelector('#ca-colar-add');
                if (b) b.addEventListener('click', function () {
                    novos.forEach(function (a) { adicionar(a, true); });
                    renderRelacao(); renderCarteira();
                    var aviso = plural(novos.length, 'adicionado', 'adicionados') + ' à relação.';
                    if (!fora.length && !invalidos.length) {
                        lista.value = '';
                        contagem.innerHTML = '<p class="ca-sub" role="status">' + esc(aviso) + '</p>';
                    } else {
                        // Sobrou quem não entra direto: reconta para os números não ficarem velhos.
                        conferirLista(aviso, true);
                    }
                });
            });
        }

        // ---------- Pedem atenção ----------
        // Segmento da carteira, não painel à parte: cada alvo aparece com o MOTIVO escrito (qual
        // certidão vence e quando, qual saiu positiva). A versão de cards só dava um número e
        // "Adicionar os N" — punha na relação gente que o usuário não via.
        // null = calculando · false = falhou · {total, linhas}
        var atencao = null;
        var filtroAtencao = 'todos';
        var EXIBIR_ATENCAO = 50;
        function textoMotivo(m) {
            if (m.tipo === 'vencendo') return m.fonte + (m.dias === 0 ? ' vence hoje' : ' vence em ' + plural(m.dias, 'dia', 'dias')) + ' (' + fmtData(m.data) + ')';
            if (m.tipo === 'apontamento') return m.fonte + ' saiu positiva' + (m.data ? ' em ' + fmtData(m.data) : '');
            return 'Cliente nunca consultado';
        }
        function badgeMotivo(m) {
            if (m.tipo === 'vencendo') return badge('warn', m.dias === 0 ? 'Vence hoje' : 'Vence em ' + plural(m.dias, 'dia', 'dias'));
            if (m.tipo === 'apontamento') return badge('bad', 'Certidão positiva');
            return badge('info', 'Nunca consultado');
        }
        function carregarAtencao() {
            req(raiz.dataset.urlAtalhos).then(function (j) {
                var a = j.success && j.atalhos && j.atalhos.atencao;
                if (!a) {
                    atencao = false;
                } else {
                    var nomes = j.atalhos.nomes || {};
                    Object.keys(nomes).forEach(function (ref) {
                        var n = nomes[ref];
                        if (n && n.nome) conhecer({ ref: ref, nome: n.nome, doc: fmtDoc(n.doc), tipoPessoa: n.tipo_pessoa, uf: n.uf || null });
                    });
                    atencao = {
                        total: a.total,
                        linhas: (a.itens || []).map(function (i) {
                            var n = nomes[i.ref] || {};
                            return { ref: i.ref, nome: n.nome || rotuloProvisorio(i.ref), doc: fmtDoc(n.doc), tipoPessoa: n.tipo_pessoa || null, uf: n.uf || null, motivos: i.motivos || [] };
                        }),
                    };
                    contarSeg('atencao', a.total);
                    renderRelacao();
                }
                if (seg === 'atencao') carregarCarteira();
            });
        }
        function adicionarAtencaoVisiveis() {
            var n = 0;
            linhas.slice(0, EXIBIR_ATENCAO).forEach(function (l) {
                if (adicionar({ ref: l.ref, nome: l.nome, doc: l.doc, tipoPessoa: l.tipoPessoa, uf: l.uf }, true)) n++;
            });
            renderRelacao(); renderCarteira();
            return n;
        }

        // ---------- Carteira ----------
        // Matriz e filiais no cartão (25/11/2026): botão em toda empresa e, quando a base da Receita
        // acha mais de um estabelecimento, o número dentro dele (28/11: um botão só, com ícone, no
        // lugar de selo + link). A base é um piso (falta quem não tem contato), então sem número o
        // cartão não afirma "sem filial"; a janela mostra a lista inteira.
        // docs/produtos/consulta-cnpj/filiais.md
        var filiaisPorRaiz = {};
        var filiaisPedidas = {};
        var filiaisTeto = 1000;
        function cnpjDaLinha(l) {
            var d = digitos(l.doc);
            return !l.grupoId && d.length === 14 ? d : '';
        }
        function ehMatriz(cnpj) { return cnpj.slice(8, 12) === '0001'; }
        // Número que vai no botão: filiais na matriz, estabelecimentos (matriz incluída) numa filial.
        function contagemFiliais(cnpj) {
            var total = filiaisPorRaiz[cnpj.slice(0, 8)];
            if (!total || total < 2) return null;
            var n = ehMatriz(cnpj) ? total - 1 : total;
            var noTeto = total >= filiaisTeto;
            var txt = n.toLocaleString('pt-BR') + (noTeto ? '+' : '');
            var leitura = ehMatriz(cnpj)
                ? (noTeto ? 'mais de ' + n.toLocaleString('pt-BR') + ' filiais' : plural(n, 'filial', 'filiais'))
                : (noTeto ? 'mais de ' + n.toLocaleString('pt-BR') + ' estabelecimentos' : plural(n, 'estabelecimento', 'estabelecimentos'));
            return { txt: txt, leitura: leitura };
        }
        function rotuloFiliais(cnpj) { return ehMatriz(cnpj) ? 'Ver filiais' : 'Ver matriz e filiais'; }
        function numeroFiliais(c) { return c ? '<span class="ca-fil-n" aria-hidden="true">' + esc(c.txt) + '</span>' : ''; }
        function ariaFiliais(cnpj, c) { return rotuloFiliais(cnpj) + (c ? ', ' + c.leitura : ''); }
        function filiaisDaLinha(l) {
            var cnpj = cnpjDaLinha(l);
            if (!cnpj) return '';
            var c = contagemFiliais(cnpj);
            return '<span class="ca-cart-filiais" data-filiais-raiz="' + cnpj.slice(0, 8) + '" data-filiais-cnpj="' + cnpj + '">'
                + '<button type="button" class="ca-btn-filiais" data-filiais="' + esc(cnpj) + '" aria-label="' + esc(ariaFiliais(cnpj, c)) + '">'
                + ICO.predio + '<span>' + rotuloFiliais(cnpj) + '</span>' + numeroFiliais(c) + ICO.chevron + '</button></span>';
        }
        function contarFiliais(visiveis) {
            var url = raiz.dataset.urlFiliaisContagem;
            if (!url) return;
            var faltam = [];
            visiveis.forEach(function (l) {
                var c = cnpjDaLinha(l);
                var r = c.slice(0, 8);
                if (c && !(r in filiaisPorRaiz) && !filiaisPedidas[r] && faltam.indexOf(r) === -1) faltam.push(r);
            });
            if (!faltam.length) return;
            function liberar() { faltam.forEach(function (r) { filiaisPedidas[r] = false; }); }
            faltam.forEach(function (r) { filiaisPedidas[r] = true; });
            req(url + '?' + faltam.map(function (r) { return 'raizes[]=' + encodeURIComponent(r); }).join('&')).then(function (j) {
                liberar();
                // Base fora do ar: fica o botão sem número, e a próxima pintura tenta de novo.
                if (!j.success) return;
                if (j.teto) filiaisTeto = j.teto;
                faltam.forEach(function (r) { filiaisPorRaiz[r] = (j.totais && j.totais[r]) || 0; });
                $$('#ca-tbody .ca-cart-filiais').forEach(function (el) {
                    var btn = el.querySelector('[data-filiais]');
                    if (faltam.indexOf(el.dataset.filiaisRaiz) === -1 || !btn || btn.querySelector('.ca-fil-n')) return;
                    var c = contagemFiliais(el.dataset.filiaisCnpj);
                    if (!c) return;
                    btn.lastElementChild.insertAdjacentHTML('beforebegin', numeroFiliais(c));
                    btn.setAttribute('aria-label', ariaFiliais(el.dataset.filiaisCnpj, c));
                });
            }, liberar);
        }
        function linhaCliente(x) {
            return {
                ref: 'cliente:' + x.id, nome: x.razao_social || x.nome || fmtDoc(x.documento), doc: fmtDoc(x.documento),
                tipoPessoa: x.tipo_pessoa || (digitos(x.documento).length === 11 ? 'PF' : 'PJ'), uf: x.uf || null,
                local: [x.municipio, x.uf].filter(Boolean).join('/'), propria: !!x.is_empresa_propria,
                alerta: x.alerta_label, alertaHex: x.alerta_hex, alertaMotivo: x.alerta_motivo_curto || null, alertaNivel: x.alerta_nivel || null, alertaDetalhe: x.alerta_detalhe || null, id: x.id,
            };
        }
        function linhaParticipante(x) {
            return {
                ref: 'participante:' + x.id, nome: x.razao_social || x.nome_fantasia || x.documento_formatado || fmtDoc(x.documento),
                doc: x.documento_formatado || fmtDoc(x.documento),
                tipoPessoa: x.tipo_documento === 'PF' || x.is_cpf ? 'PF' : 'PJ', uf: x.uf || null,
                local: [x.municipio, x.uf].filter(Boolean).join('/'),
                alerta: x.alerta_label, alertaHex: x.alerta_hex, alertaMotivo: x.alerta_motivo_curto || null, alertaNivel: x.alerta_nivel || null, alertaDetalhe: x.alerta_detalhe || null,
            };
        }
        function linhaGrupo(g) {
            return { ref: 'grupo:' + g.id, nome: g.nome, doc: plural(g.total, 'empresa', 'empresas'), grupoId: g.id, total: g.total };
        }
        function contarSeg(qual, n) {
            var el = $('[data-seg-c="' + qual + '"]');
            if (el) el.textContent = n == null ? '' : Number(n).toLocaleString('pt-BR');
        }
        function carregarCarteira() {
            $('#ca-atencao-filtros').hidden = seg !== 'atencao';
            var busca = $('#ca-filtro').value.trim();
            var seq = ++cartSeq;
            if (seg === 'atencao') {
                if (atencao === null) { linhas = []; $('#ca-tbody').innerHTML = '<tr><td colspan="4" class="ca-vazio">Conferindo as certidões da carteira…</td></tr>'; $('#ca-cart-info').textContent = ''; return; }
                if (atencao === false) { linhas = []; $('#ca-tbody').innerHTML = '<tr><td colspan="4" class="ca-vazio">Não deu para conferir as certidões agora.</td></tr>'; $('#ca-cart-info').textContent = ''; return; }
                var bA = busca.toLowerCase();
                var dA = digitos(busca);
                linhas = atencao.linhas.filter(function (l) {
                    var motivoOk = filtroAtencao === 'todos' || l.motivos.some(function (m) { return filtroAtencao === 'nunca' ? !['apontamento', 'vencendo'].includes(m.tipo) : m.tipo === filtroAtencao; });
                    return motivoOk && (!bA || String(l.nome).toLowerCase().indexOf(bA) !== -1 || (dA.length >= 3 && digitos(l.doc).indexOf(dA) !== -1));
                });
                totalSeg = busca || filtroAtencao !== 'todos' ? linhas.length : atencao.total;
                renderCarteira();
                return;
            }
            if (seg === 'grupos') {
                var b = busca.toLowerCase();
                var todos = grupos.map(linhaGrupo);
                linhas = todos.filter(function (g) { return !b || g.nome.toLowerCase().indexOf(b) !== -1; });
                totalSeg = linhas.length;
                renderCarteira();
                return;
            }
            if (seg === 'clientes' && !busca && clientesTodos) {
                linhas = clientesTodos;
                totalSeg = clientesTodos.length;
                renderCarteira();
                return;
            }
            if (seg === 'participantes' && !busca && participantesIniciais) {
                linhas = participantesIniciais.linhas;
                totalSeg = participantesIniciais.total;
                renderCarteira();
                return;
            }
            $('#ca-tbody').innerHTML = '<tr><td colspan="4" class="ca-vazio">Carregando…</td></tr>';
            var url = seg === 'clientes' ? '/app/consulta/nova/clientes' : '/app/consulta/nova/participantes?per_page=' + EXIBIR_CARTEIRA;
            if (busca) url += (url.indexOf('?') === -1 ? '?' : '&') + 'busca=' + encodeURIComponent(busca);
            var segDaVez = seg;
            req(url).then(function (j) {
                if (seq !== cartSeq) return;
                if (!j.success) {
                    linhas = [];
                    totalSeg = 0;
                    $('#ca-tbody').innerHTML = '<tr><td colspan="4" class="ca-vazio">' + esc(erroDe(j, 'Não deu para carregar a carteira agora.')) + '</td></tr>';
                    $('#ca-cart-info').textContent = '';
                    return;
                }
                linhas = (j.data || []).map(segDaVez === 'clientes' ? linhaCliente : linhaParticipante);
                linhas.forEach(conhecer);
                totalSeg = segDaVez === 'participantes' && j.pagination ? j.pagination.total : linhas.length;
                if (segDaVez === 'clientes' && !busca) { clientesTodos = linhas; contarSeg('clientes', linhas.length); }
                if (segDaVez === 'participantes' && !busca) {
                    participantesIniciais = { linhas: linhas, total: totalSeg };
                    contarSeg('participantes', totalSeg);
                }
                renderCarteira();
                renderRelacao();
            });
        }
        function renderCarteira() {
            var visiveis = linhas.slice(0, seg === 'atencao' ? EXIBIR_ATENCAO : EXIBIR_CARTEIRA);
            var busca = $('#ca-filtro').value.trim();
            $('#ca-tbody').innerHTML = visiveis.length ? visiveis.map(function (l) {
                var on = naRelacao(l.ref);
                var nome = l.motivos
                    ? '<div class="ca-nome-cel"><b>' + esc(l.nome) + '</b>'
                        + l.motivos.slice(0, 3).map(function (m) {
                            return '<span class="ca-sub ca-motivo" data-motivo="' + m.tipo + '">' + esc(textoMotivo(m)) + '</span>'
                                + (m.explica ? '<span class="ca-sub ca-motivo-exp">' + esc(m.explica)
                                    // Aba nova: navegar aqui perderia a relação, que vive só nesta tela.
                                    + (m.lote_id ? ' <a class="ca-link" href="/app/consulta/lote/' + Number(m.lote_id) + '" target="_blank" rel="noopener">Ver o resultado</a>' : '')
                                    + '</span>' : '');
                        }).join('')
                        + (l.motivos.length > 3 ? '<span class="ca-sub">e mais ' + (l.motivos.length - 3) + '</span>' : '') + '</div>'
                    : l.grupoId
                    ? '<div class="ca-nome-grupo"><span class="ca-grupo-ico" aria-hidden="true">' + ICO.grupo + '</span><span class="ca-nome-cel"><b>' + esc(l.nome) + '</b><span class="ca-sub">Grupo · ' + esc(l.doc) + '</span></span></div>'
                    : '<div class="ca-nome-cel"><b>' + esc(l.nome) + '</b><span class="ca-sub ca-identificacao-local">'
                        + esc([l.propria ? 'Sua empresa' : (l.tipoPessoa === 'PF' ? 'Pessoa física' : 'Empresa'), l.local].filter(Boolean).join(' · ')) + '</span>'
                        // O selo de risco sozinho não diz o porquê, e no celular não há hover.
                        // Incompleta não é apontamento: o texto diz o que falta consultar, sem o vermelho.
                        + (l.alertaMotivo ? '<span class="ca-sub ca-motivo" data-motivo="' + (l.alertaNivel === 'inconclusivo' ? 'falta' : 'apontamento') + '">' + esc(l.alertaMotivo) + '</span>' : '')
                        + '</div>';
                if (!l.grupoId && (l.alertaMotivo || l.motivos || (l.local && l.local.length > 24))) {
                    var apoioId = 'ca-apoio-' + l.ref.replace(':', '-');
                    nome = nome.replace('</b>', '</b><div class="ca-identificacao-apoio" id="' + apoioId + '">');
                    nome = nome.slice(0, -6) + '</div><button type="button" class="ca-link ca-identificacao-ver" data-ver-identificacao aria-expanded="false" aria-controls="' + apoioId + '">Ver detalhes</button></div>';
                }
                // Por último na célula do nome: o clique cai em [data-filiais] antes do tr, então não seleciona a linha.
                var filiaisHtml = filiaisDaLinha(l);
                if (filiaisHtml) nome = nome.slice(0, -6) + filiaisHtml + '</div>';
                var situ = l.motivos && l.motivos.length
                    ? badgeMotivo(l.motivos[0])
                    : l.alerta
                    ? '<span title="' + esc(l.alertaDetalhe || '') + '">' + badge('mute', l.alerta, '<span class="ca-dot" style="background-color:' + hexSeguro(l.alertaHex, '#9ca3af') + '"></span>') + '</span>'
                    : '';
                return '<tr data-ref="' + esc(l.ref) + '" tabindex="0" aria-selected="' + on + '" class="' + (on ? 'is-on' : '') + '">'
                    + '<td><span class="ca-cart-avatar" aria-hidden="true">' + esc(iniciais(l.nome)) + '</span><span class="ca-cx" aria-hidden="true">' + ICO.check + '</span></td>'
                    + '<td>' + nome + '</td>'
                    + '<td class="ca-col-doc ca-mono">' + (l.grupoId ? '<span class="ca-sub">' + esc(l.doc) + '</span>' : esc(l.doc)) + '</td>'
                    + '<td>' + situ + '</td></tr>';
            }).join('') : '<tr><td colspan="4" class="ca-vazio">'
                + (seg === 'atencao' && filtroAtencao !== 'todos' ? 'Nenhum alvo neste filtro.'
                    : seg === 'atencao' && !busca
                    ? 'Nada pede atenção agora: nenhuma certidão vence nos próximos 15 dias, nenhuma saiu positiva e todo cliente já foi consultado.'
                    : seg === 'grupos' && !grupos.length
                    ? 'Você ainda não tem grupos de participantes.'
                    : busca ? 'Ninguém na carteira com “' + esc(busca) + '”. Para alguém de fora, digite o CNPJ ou o CPF no campo acima.'
                        : 'Ninguém aqui ainda. Para alguém de fora, digite o CNPJ ou o CPF no campo acima.')
                + '</td></tr>';
            var naRel = linhas.filter(function (l) { return naRelacao(l.ref); }).length;
            var info = '';
            if (linhas.length) {
                info = totalSeg > visiveis.length
                    ? 'Mostrando ' + visiveis.length + ' de ' + Number(totalSeg).toLocaleString('pt-BR') + '. Use o filtro para achar os outros.'
                    : 'Mostrando ' + plural(visiveis.length, 'registro', 'registros') + '.';
                if (naRel) info += ' ' + naRel + ' na relação.';
            }
            var faltam = seg === 'atencao' ? visiveis.filter(function (l) { return !naRelacao(l.ref); }).length : 0;
            $('#ca-cart-info').innerHTML = esc(info)
                + (faltam ? ' <button type="button" class="ca-link" id="ca-atencao-add">Adicionar ' + (faltam === 1 ? 'o que falta' : 'os ' + faltam + ' que faltam') + ' à relação</button>' : '');
            contarFiliais(visiveis);
        }
        function alternarPorRef(ref, deBusca) {
            if (naRelacao(ref)) { if (!deBusca) remover(ref); return; }
            var l = linhas.filter(function (x) { return x.ref === ref; })[0] || conhecidos[ref];
            if (!l) return;
            if (l.grupoId) {
                var tr = $('tr[data-ref="' + ref + '"]');
                if (tr) tr.classList.add('is-carregando');
                req('/app/consulta/nova/participantes/grupo/' + l.grupoId).then(function (j) {
                    if (tr) tr.classList.remove('is-carregando');
                    var ids = j.participante_ids || [];
                    if (!j.success || !ids.length) {
                        $('#ca-cart-info').textContent = !j.success
                            ? erroDe(j, 'Não deu para abrir o grupo agora.')
                            : 'O grupo ' + l.nome + ' não tem empresa com CNPJ para consultar.';
                        return;
                    }
                    adicionar({ ref: l.ref, nome: l.nome, doc: null, refsGrupo: ids.map(function (id) { return 'participante:' + id; }) });
                    if (deBusca) limparCampo();
                });
                return;
            }
            adicionar({ ref: l.ref, nome: l.nome, doc: l.doc, tipoPessoa: l.tipoPessoa, uf: l.uf });
            if (deBusca) limparCampo();
        }

        // ---------- Eventos ----------
        function trocarModo(m, foco) {
            $$('.ca-modo').forEach(function (b) {
                var on = b.dataset.modo === m;
                b.setAttribute('aria-selected', String(on));
                b.tabIndex = on ? 0 : -1;
                if (on && foco) b.focus();
            });
            $$('[data-painel]').forEach(function (p) { p.hidden = p.dataset.painel !== m; });
        }
        raiz.addEventListener('click', function (e) {
            // Link dentro da linha (ex.: "Ver o resultado") abre o destino, não marca a linha.
            if (e.target.closest('a[href]')) return;
            var detalhe = e.target.closest('[data-ver-identificacao]');
            if (detalhe) {
                var aberto = detalhe.getAttribute('aria-expanded') !== 'true';
                detalhe.setAttribute('aria-expanded', String(aberto));
                detalhe.textContent = aberto ? 'Ocultar detalhes' : 'Ver detalhes';
                detalhe.closest('.ca-nome-cel').classList.toggle('ca-identificacao-aberta', aberto);
                return;
            }
            var t = e.target.closest('[data-atencao],#ca-desfazer-btn,[data-modo],[data-seg],tr[data-ref],[data-rm],[data-add-doc],[data-add-ref],[data-sug-ref],[data-filiais],[data-levar],#ca-atencao-add,#ca-limpar,#ca-continuar,#ca-mob-continuar,#ca-mob-ver,[data-cfa-ir-fontes]');
            if (!t || !raiz.contains(t)) return;
            if (t.dataset.atencao) { filtroAtencao = t.dataset.atencao; $$('[data-atencao]').forEach(function (b) { b.setAttribute('aria-pressed', String(b === t)); }); carregarCarteira(); return; }
            if (t.id === 'ca-desfazer-btn' && removidos) { relacao = removidos; removidos = null; renderRelacao(); renderCarteira(); return; }
            if (t.dataset.modo) { trocarModo(t.dataset.modo); return; }
            if (t.dataset.seg) {
                seg = t.dataset.seg;
                $$('[data-seg]').forEach(function (b) { b.setAttribute('aria-pressed', String(b === t)); });
                carregarCarteira();
                return;
            }
            if (t.dataset.ref) { alternarPorRef(t.dataset.ref); return; }
            if (t.dataset.rm) { remover(t.dataset.rm); return; }
            if (t.dataset.addDoc) { adicionarDocumento(t.dataset.addDoc); return; }
            if (t.dataset.addRef) { alternarPorRef(t.dataset.addRef, true); return; }
            if (t.dataset.sugRef) { escolherSugestao(t.dataset.sugRef); return; }
            if (t.dataset.filiais) { filiais.abrir(t.dataset.filiais); return; }
            if (t.id === 'ca-atencao-add') { adicionarAtencaoVisiveis(); return; }
            if (t.dataset.levar) {
                trocarModo('digitar');
                campo.value = fmtDoc(t.dataset.levar);
                campo.dispatchEvent(new Event('input'));
                campo.focus();
                return;
            }
            if (t.id === 'ca-limpar') { removidos = relacao.slice(); relacao = []; renderRelacao(); renderCarteira(); return; }
            if (t.id === 'ca-mob-ver') { var aberta = raiz.classList.toggle('ca-revisando'); t.setAttribute('aria-expanded', String(aberta)); if (aberta) $('#ca-relacao').scrollIntoView({ behavior: 'smooth', block: 'start' }); return; }
            // O "2 · Fontes" da trilha do topo é o mesmo avanço do botão (continuar() aplica o gate).
            if (t.id === 'ca-continuar' || t.id === 'ca-mob-continuar' || t.hasAttribute('data-cfa-ir-fontes')) continuar();
        });
        raiz.addEventListener('keydown', function (e) {
            var tab = e.target.closest && e.target.closest('.ca-modo');
            if (tab && (e.key === 'ArrowRight' || e.key === 'ArrowLeft')) {
                var modos = $$('.ca-modo');
                var i = modos.indexOf(tab) + (e.key === 'ArrowRight' ? 1 : -1);
                trocarModo(modos[(i + modos.length) % modos.length].dataset.modo, true);
                e.preventDefault();
                return;
            }
            var tr = e.target.closest && !e.target.closest('a[href],button') && e.target.closest('tr[data-ref]');
            if (tr && (e.key === ' ' || e.key === 'Enter')) { e.preventDefault(); alternarPorRef(tr.dataset.ref); }
        });
        var filtroTimer = null;
        $('#ca-filtro').addEventListener('input', function () {
            clearTimeout(filtroTimer);
            filtroTimer = setTimeout(carregarCarteira, 300);
        });

        var filiais = window.criarConsultaFiliais ? window.criarConsultaFiliais(raiz, {
            req: req, esc: esc, badge: badge, erroDe: erroDe, fmtDoc: fmtDoc, naRelacao: naRelacao, itemDeResposta: itemDeResposta,
            livres: function () { return Math.max(0, LIMITE - refsExpandidas().length); },
            docNaRelacao: function (doc) { return relacao.some(function (i) { return !i.refsGrupo && digitos(i.doc) === doc; }); },
            adicionarVarios: function (itens) {
                itens.forEach(function (item) { adicionar(item, true); });
                renderRelacao(); renderCarteira();
                if (itens.length) limparCampo();
            },
        }) : { abrir: function () {} };

        contarSeg('grupos', grupos.length);
        renderTipos(null);
        renderRelacao();
        carregarAtencao();
        carregarCarteira();
        // Documento fora da carteira vindo de um atalho da tela antiga: já no campo, com a
        // prévia da Receita (o mesmo caminho de quem digita — o evento dispara a busca).
        if (raiz.dataset.documentoInicial && !campo.value) {
            campo.value = raiz.dataset.documentoInicial;
            campo.dispatchEvent(new Event('input', { bubbles: true }));
        }
        // Texto que a busca da tela inicial não reconheceu: vai para o campo, como quem digitou.
        if (raiz.dataset.buscaInicial && !campo.value) {
            campo.value = raiz.dataset.buscaInicial;
            campo.dispatchEvent(new Event('input', { bubbles: true }));
        }
        // Placa vinda da tela inicial: abre a entrada "Veículo · placa" pelo próprio chip, então a
        // conta sem a fonte vê a mesma explicação de quem clica no chip trancado.
        if (raiz.dataset.entradaInicial === 'placa') {
            var chipPlaca = $('[data-entrada="placa"]');
            if (chipPlaca) {
                chipPlaca.click();
                if (!chipPlaca.dataset.bloqueada && raiz.dataset.placaInicial) {
                    $('#ca-entrada-valor').value = raiz.dataset.placaInicial;
                    $('#ca-entrada-valor').dispatchEvent(new Event('input', { bubbles: true }));
                }
            }
        }
        if (raiz.dataset.filiaisInicial) filiais.abrir(raiz.dataset.filiaisInicial);
        // Matrícula digitada na porta pública (ConsultaPretendida): o modal de matrícula abre com
        // o número, associado à empresa própria, como quem clica no chip "Matrícula".
        if (raiz.dataset.matriculaInicial && raiz.dataset.empresaPropria) {
            especifica.abrir('imovel', { dados: { imovel_matricula: raiz.dataset.matriculaInicial }, ref: raiz.dataset.empresaPropria });
        }
        // Contagem do segmento Participantes e nomes para a relação, sem esperar o clique.
        req('/app/consulta/nova/participantes?per_page=' + EXIBIR_CARTEIRA).then(function (j) {
            if (!j.success || participantesIniciais) return;
            var ls = (j.data || []).map(linhaParticipante);
            ls.forEach(conhecer);
            participantesIniciais = { linhas: ls, total: j.pagination ? j.pagination.total : ls.length };
            contarSeg('participantes', participantesIniciais.total);
            renderRelacao();
        });
    }

    // SPA: o arquivo carrega uma vez; a view traz `data-spa-init` e o spa.js chama este init
    // quando o HTML volta ao #app. O `spa:navegou` cobre a mesma volta por outro caminho — o
    // A marca no próprio nó impede init duplo sem sobreviver aos snapshots de HTML.
    window.initConsultaAlvos = init;
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
    document.addEventListener('spa:navegou', init);
})();
