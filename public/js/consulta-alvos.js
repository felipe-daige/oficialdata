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
    };

    var EXIBIR_CARTEIRA = 20;

    function init() {
        var raiz = document.getElementById('consulta-alvos');
        if (!raiz || raiz.dataset.iniciado === '1') return;
        raiz.dataset.iniciado = '1';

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
            relacao.push(item);
            if (!silencioso) { renderRelacao(); renderCarteira(); }
            return true;
        }
        function remover(ref) {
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
            var refs = refsExpandidas();
            var total = refs.length;
            var excede = total > LIMITE;
            $('#ca-limpar').hidden = relacao.length === 0;
            var temGrupo = relacao.some(function (i) { return i.refsGrupo; });
            $('#ca-rel-sub').textContent = total
                ? plural(total, 'alvo', 'alvos') + (temGrupo ? ' (cada membro de grupo conta como um)' : '')
                : 'Nenhum alvo ainda';

            $('#ca-rel-lista').innerHTML = relacao.map(function (i, n) {
                var flags = [];
                if (i.refsGrupo) {
                    flags.push(badge('mute', 'Grupo · ' + plural(i.refsGrupo.length, 'empresa', 'empresas')));
                } else if (i.tipoPessoa) {
                    flags.push(i.tipoPessoa === 'PF'
                        ? badge('mute', 'Pessoa' + (i.uf ? ' · ' + i.uf : ''))
                        : badge('info', 'Empresa' + (i.uf ? ' · ' + i.uf : '')));
                } else {
                    flags.push(badge('mute', i.ref.indexOf('cliente:') === 0 ? 'Cliente da carteira' : 'Participante da carteira'));
                }
                if (i.novo) flags.push(badge('ok', 'Novo na carteira'));
                var nome = i.nome || i.doc || rotuloProvisorio(i.ref);
                var doc = i.refsGrupo ? '' : (i.doc && i.doc !== nome ? i.doc : '');
                return '<li class="ca-rel-item"><span class="ca-rel-ord">' + String(n + 1).padStart(2, '0') + '</span>'
                    + '<div class="ca-rel-corpo"><div class="ca-rel-nome">' + esc(nome) + '</div>'
                    + (doc ? '<div class="ca-rel-doc">' + esc(doc) + '</div>' : '')
                    + '<div class="ca-rel-flags">' + flags.join('') + '</div></div>'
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
            $('#ca-res-pj').textContent = pj;
            $('#ca-res-pf').textContent = pf;
            $('#ca-rel-resumo .ca-resumo-grid').hidden = incerto > 0;

            var aviso = $('#ca-aviso-limite');
            aviso.hidden = !excede;
            aviso.textContent = excede
                ? 'A relação tem ' + total + ' alvos. O máximo por consulta é ' + LIMITE + '; tire ' + (total - LIMITE) + ' para continuar.'
                : '';

            var rotulo = total ? 'Escolher consultas para ' + plural(total, 'alvo', 'alvos') : 'Escolher consultas';
            var b = $('#ca-continuar');
            b.disabled = !total || excede;
            b.innerHTML = esc(rotulo) + ICO.seta;
            var bm = $('#ca-mob-continuar');
            bm.disabled = !total || excede;
            bm.textContent = total && !excede ? 'Escolher consultas' : (excede ? 'Acima do limite' : 'Escolher consultas');

            $('#ca-mob-qtd').textContent = total ? plural(total, 'alvo', 'alvos') + ' na relação' : 'Nenhum alvo';
            $('#ca-mob-det').textContent = total
                ? (incerto ? 'Toque para ver a relação' : plural(pj, 'empresa', 'empresas') + ' · ' + plural(pf, 'pessoa', 'pessoas'))
                : 'Adicione pelo campo ou pela carteira';
        }
        function continuar() {
            var refs = refsExpandidas();
            if (!refs.length || refs.length > LIMITE) return;
            var url = '/app/consultas?alvo=' + refs.join(',');
            // Fontes/kit/imóvel que vieram de um atalho da tela antiga (data-repasse, do servidor).
            if (raiz.dataset.repasse) url += '&' + raiz.dataset.repasse;
            if (typeof window.navigateTo === 'function') window.navigateTo(url); else window.location.href = url;
        }

        // ---------- Digitar ----------
        var campo = $('#ca-campo');
        var previa = $('#ca-previa');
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
            previa.innerHTML = '';
            previaSeq++;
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
                + '<fieldset><legend>Como guardar este documento</legend>' + opcoes + '</fieldset>'
                + '<label class="ca-f" data-so-cliente hidden>Cliente dono deste documento<select name="cliente_id"><option value="">Escolha o cliente</option>' + clientesOpc + '</select></label>'
                + (pf ? '<label class="ca-f">Para que você vai consultar esta pessoa? <span class="ca-sub">A lei de dados pessoais pede o motivo. Mínimo de ' + FINALIDADE_MIN + ' caracteres.</span>'
                    + '<textarea name="finalidade" required minlength="' + FINALIDADE_MIN + '" maxlength="2000"></textarea></label>' : '')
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

            form.addEventListener('submit', function (e) {
                e.preventDefault();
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
                    ].map(function (p) { return '<div><div class="ca-k">' + p[0] + '</div><div class="ca-v">' + esc(p[1] || '—') + '</div></div>'; }).join('') + '</div>'
                    : '<div class="ca-previa-rod"><span class="ca-sub">A ficha pública não respondeu agora. Dá para adicionar mesmo assim.</span></div>';
                var acao = j.na_carteira ? 'Já está na sua carteira.' : 'Fora da sua carteira. Na hora de adicionar, você escolhe como guardar.';
                previa.innerHTML = '<div class="ca-previa">' + topo + campos
                    + '<div class="ca-previa-rod"><span class="ca-sub">' + esc(acao) + '</span>'
                    + '<button type="button" class="ca-btn-pri" data-add-doc="' + esc(doc) + '"' + (jaNaRelacao ? ' disabled' : '') + '>'
                    + (jaNaRelacao ? 'Já está na relação' : 'Adicionar à relação') + '</button></div></div>';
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
                } else if (!hits.length) {
                    html += '<p class="ca-dica">' + (soDigitos
                        ? 'Nenhum documento da sua carteira tem “' + esc(digitos(termo)) + '”. ' + esc(faltamDigitos(n)) + ' Com o número completo dá para consultar alguém de fora.'
                        : 'Ninguém na carteira com “' + esc(termo.trim()) + '”. Para alguém de fora, digite o CNPJ ou o CPF completo.') + '</p>';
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

        campo.addEventListener('input', function () {
            var v = campo.value;
            var t = tipoDe(v);
            renderTipos(t);
            clearTimeout(nomeTimer);
            fecharSugestoes();
            if (t === 'CNPJ') { mostrarPreviaCnpj(digitos(v)); return; }
            previaSeq++;
            previa.innerHTML = '';
            if (t === 'CPF') { nomeTimer = setTimeout(function () { sugerir(v, true); }, 150); return; }
            if (modoSugestao(v)) { nomeTimer = setTimeout(function () { sugerir(v, false); }, 250); }
        });
        campo.addEventListener('keydown', function (e) {
            var itens = $$('.ca-sug-item');
            if (e.key === 'ArrowDown' && itens.length) { e.preventDefault(); marcarAtivo(sugAtivo + 1); return; }
            if (e.key === 'ArrowUp' && itens.length) { e.preventDefault(); marcarAtivo(sugAtivo < 0 ? itens.length - 1 : sugAtivo - 1); return; }
            if (e.key === 'Escape') {
                if (itens.length || previa.innerHTML) { e.preventDefault(); previaSeq++; previa.innerHTML = ''; fecharSugestoes(); }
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
            var busca = $('#ca-filtro').value.trim();
            var seq = ++cartSeq;
            if (seg === 'atencao') {
                if (atencao === null) { linhas = []; $('#ca-tbody').innerHTML = '<tr><td colspan="4" class="ca-vazio">Conferindo as certidões da carteira…</td></tr>'; $('#ca-cart-info').textContent = ''; return; }
                if (atencao === false) { linhas = []; $('#ca-tbody').innerHTML = '<tr><td colspan="4" class="ca-vazio">Não deu para conferir as certidões agora.</td></tr>'; $('#ca-cart-info').textContent = ''; return; }
                var bA = busca.toLowerCase();
                var dA = digitos(busca);
                linhas = atencao.linhas.filter(function (l) {
                    return !bA || String(l.nome).toLowerCase().indexOf(bA) !== -1 || (dA.length >= 3 && digitos(l.doc).indexOf(dA) !== -1);
                });
                totalSeg = busca ? linhas.length : atencao.total;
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
                    : '<div class="ca-nome-cel"><b>' + esc(l.nome) + '</b><span class="ca-sub">'
                        + esc([l.propria ? 'Sua empresa' : (l.tipoPessoa === 'PF' ? 'Pessoa física' : 'Empresa'), l.local].filter(Boolean).join(' · ')) + '</span>'
                        // O selo de risco sozinho não diz o porquê, e no celular não há hover.
                        // Incompleta não é apontamento: o texto diz o que falta consultar, sem o vermelho.
                        + (l.alertaMotivo ? '<span class="ca-sub ca-motivo" data-motivo="' + (l.alertaNivel === 'inconclusivo' ? 'falta' : 'apontamento') + '">' + esc(l.alertaMotivo) + '</span>' : '')
                        + '</div>';
                var situ = l.motivos && l.motivos.length
                    ? badgeMotivo(l.motivos[0])
                    : l.alerta
                    ? '<span title="' + esc(l.alertaDetalhe || '') + '">' + badge('mute', l.alerta, '<span class="ca-dot" style="background-color:' + hexSeguro(l.alertaHex, '#9ca3af') + '"></span>') + '</span>'
                    : '';
                return '<tr data-ref="' + esc(l.ref) + '" tabindex="0" aria-selected="' + on + '" class="' + (on ? 'is-on' : '') + '">'
                    + '<td><span class="ca-cx" aria-hidden="true">' + ICO.check + '</span></td>'
                    + '<td>' + nome + '</td>'
                    + '<td class="ca-col-doc ca-mono">' + (l.grupoId ? '<span class="ca-sub">' + esc(l.doc) + '</span>' : esc(l.doc)) + '</td>'
                    + '<td>' + situ + '</td></tr>';
            }).join('') : '<tr><td colspan="4" class="ca-vazio">'
                + (seg === 'atencao' && !busca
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
            var t = e.target.closest('[data-modo],[data-seg],tr[data-ref],[data-rm],[data-add-doc],[data-add-ref],[data-sug-ref],[data-levar],#ca-atencao-add,#ca-limpar,#ca-continuar,#ca-mob-continuar,#ca-mob-ver');
            if (!t || !raiz.contains(t)) return;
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
            if (t.id === 'ca-atencao-add') { adicionarAtencaoVisiveis(); return; }
            if (t.dataset.levar) {
                trocarModo('digitar');
                campo.value = fmtDoc(t.dataset.levar);
                campo.dispatchEvent(new Event('input'));
                campo.focus();
                return;
            }
            if (t.id === 'ca-limpar') { relacao = []; renderRelacao(); renderCarteira(); return; }
            if (t.id === 'ca-mob-ver') { $('#ca-relacao').scrollIntoView({ behavior: 'smooth', block: 'start' }); return; }
            if (t.id === 'ca-continuar' || t.id === 'ca-mob-continuar') continuar();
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
            var tr = e.target.closest && !e.target.closest('a[href]') && e.target.closest('tr[data-ref]');
            if (tr && (e.key === ' ' || e.key === 'Enter')) { e.preventDefault(); alternarPorRef(tr.dataset.ref); }
        });
        var filtroTimer = null;
        $('#ca-filtro').addEventListener('input', function () {
            clearTimeout(filtroTimer);
            filtroTimer = setTimeout(carregarCarteira, 300);
        });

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
    // `dataset.iniciado` impede init duplo.
    window.initConsultaAlvos = init;
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
    document.addEventListener('spa:navegou', init);
})();
