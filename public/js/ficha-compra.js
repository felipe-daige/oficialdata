/* Ficha do Imóvel: formulário da nova ficha e acompanhamento do pedido. Preço e valor vêm sempre do servidor;
 * a estimativa do recibo (antes da cotação) é só o preço de vitrine. */
(function () {
    'use strict';
    var $ = function (id) { return document.getElementById(id); };
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var brl = function (v) { return (v < 0 ? '- ' : '') + 'R$ ' + Math.abs(v).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };

    var form = $('ficha-form');
    if (form) {
        const tipos = form.closest('.pedido-incorporado') && form.querySelector('.a-tipos');
        // Na gaveta os tipos são pílulas que rolam de lado: a escolhida começa no meio.
        const tipoAtual = tipos && tipos.querySelector('[aria-current]');
        if (tipoAtual) tipos.scrollLeft = tipoAtual.offsetLeft - (tipos.clientWidth - tipoAtual.offsetWidth) / 2;
        if (tipos) tipos.addEventListener('click', function (event) {
            const link = event.target.closest('a');
            if (!link || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
            event.preventDefault();
            window.location.replace(link.href);
        });
        var erro = $('ficha-erro'), cotar = $('ficha-cotar'), pagar = $('ficha-pagar');
        var linhas = $('recibo-linhas'), situacao = $('recibo-situacao'), nota = $('recibo-nota');
        var r = JSON.parse(form.dataset.recibo || '{}');
        var cotado = false;
        var relogioRecibo;
        var esperando = function (sim) {
            clearTimeout(relogioRecibo);
            if (sim) {
                relogioRecibo = setTimeout(function () {
                    linhas.setAttribute('aria-busy', 'true');
                    situacao.textContent = 'Calculando';
                }, 150);
            } else {
                linhas.removeAttribute('aria-busy');
                situacao.textContent = cotado ? 'Valor exato' : 'Estimativa';
            }
        };
        var mostrarErro = function (texto) { erro.textContent = texto || ''; erro.hidden = !texto; if (texto) erro.scrollIntoView({ block: 'center' }); };
        var pintar = function (lista) {
            linhas.textContent = '';
            lista.forEach(function (l) {
                var d = document.createElement('div'), dt = document.createElement('dt'), dd = document.createElement('dd');
                d.dataset.forte = l[2] ? 'true' : 'false'; dt.textContent = l[0]; dd.textContent = l[1];
                d.appendChild(dt); d.appendChild(dd); linhas.appendChild(d);
            });
        };
        var posCotacao = function (sim) {
            cotado = sim;
            form.querySelectorAll('[data-pos-cotacao]').forEach(function (e) { e.hidden = !sim; });
            cotar.hidden = sim; pagar.hidden = !sim;
            situacao.textContent = sim ? 'Valor exato' : 'Estimativa';
        };
        // Estimativa: o que a vitrine diz, com o desconto do plano, o crédito e o saldo de quem entrou.
        // Posso alugar?: o inquilino tem preço fechado; o fiador soma o preço dele e o cartório do estado do imóvel dele.
        var estimarLocacao = function () {
            var campo = function (n) { return ((form.querySelector('[name="' + n + '"]') || {}).value || '').trim(); };
            var comFiador = campo('fiador[documento]') !== '', uf = campo('fiador[imovel][uf]'), p = r.ufs[uf];
            var parte = r.base + (comFiador ? r.fiador : 0), desc = Math.round(parte * r.desconto) / 100;
            var semTaxa = comFiador && !p, taxa = comFiador && p ? p.taxa : 0, nosso = parte - desc, total = nosso + taxa;
            var l = [['Inquilino', brl(r.base)]];
            if (comFiador) l.push(['Fiador, com a matrícula lida', brl(r.fiador)]);
            if (desc > 0) l.push(['Desconto do plano, ' + r.desconto + '%', brl(-desc)]);
            if (comFiador) l.push(['Emolumento', semTaxa ? 'Escolha o estado' : brl(taxa)]);
            l.push(['Total', semTaxa ? brl(nosso) + ' + emolumento' : brl(total), true]);
            if (r.conta && !semTaxa) {
                var doCredito = Math.min(r.credito, nosso), doSaldo = Math.min(r.saldo, total - doCredito);
                if (doCredito > 0) l.push(['Sai do crédito', brl(-doCredito)]);
                if (doSaldo > 0) l.push(['Sai do saldo', brl(-doSaldo)]);
                l.push(['Falta no Pix', brl(Math.max(0, total - doCredito - doSaldo)), true]);
            }
            pintar(l);
            nota.textContent = comFiador ? 'O valor exato vem do cartório antes de você pagar.' : 'Sem fiador não há emolumento.';
        };
        var estimar = function () {
            if (r.locacao) return estimarLocacao();
            // Certidão de IPTU: preço fechado da prefeitura, sem cartório nem desconto.
            if (r.semCartorio) {
                var base = r.base;
                if (r.consultaPessoa) {
                    var documento = form.elements.namedItem('pessoa[documento]')?.value.replace(/[^a-z0-9]/gi, '') || '';
                    var tipo = r.tipo || (documento.length === 14 ? 'PJ' : documento.length === 11 ? 'PF' : null);
                    var estado = form.elements.namedItem('uf')?.value;
                    var valores = Object.entries(r.precos).filter(([uf]) => !estado || uf === estado)
                        .flatMap(([, precos]) => tipo ? [precos[tipo]] : Object.values(precos))
                        .filter(Number.isFinite);
                    if (!valores.length) {
                        pintar([]);
                        nota.textContent = 'Consulta indisponível para este documento e estado.';
                        return;
                    }
                    base = Math.min(...valores);
                }
                var fechado = r.consultaPessoa ? [[base < Math.max(...valores) ? 'A partir de' : 'Consulta', brl(base), true]]
                    : [[r.rotulo || 'Documento', brl(base)], ['Total', brl(base), true]];
                if (r.conta) {
                    var doCred = Math.min(r.credito, base), doSal = Math.min(r.saldo, base - doCred);
                    if (doCred > 0) fechado.push(['Sai do crédito', brl(-doCred)]);
                    if (doSal > 0) fechado.push(['Sai do saldo', brl(-doSal)]);
                    if (!r.consultaPessoa || doCred || doSal) fechado.push(['Falta no Pix', brl(Math.max(0, base - doCred - doSal)), true]);
                }
                pintar(fechado);
                nota.textContent = r.notaFechada || 'Preço fechado. A prefeitura não cobra taxa.';
                return;
            }
            // Busca de bens e pesquisa prévia no Brasil inteiro: os estados marcados.
            var ufs = r.bens || r.multiUf ? Array.prototype.map.call(form.querySelectorAll('input[name="ufs[]"]:checked'), function (i) { return i.value; })
                : [(form.querySelector('[name="' + (r.campoUf || 'imovel[uf]') + '"]') || {}).value].filter(Boolean);
            // Kit da escritura: cada vendedor além do primeiro soma `extra` à nossa parte.
            var extras = r.kit ? Math.max(0, form.querySelectorAll('[data-vendedor]').length - 1) : 0;
            // Documento avulso: a execução entra na nossa parte, mas o desconto do plano é só sobre a taxa.
            var base = r.base + extras * (r.extra || 0), exec = r.execucao || 0, desc = Math.round(base * r.desconto) / 100, busca = 0, taxa = 0, falta = false;
            ufs.forEach(function (u) { var p = r.ufs[u]; if (p) { busca += p.busca; taxa += p.taxa; } else falta = true; });
            // Certidão por tipo: o cartório só se sabe na cotação do robô.
            if (r.semEstimativa) falta = true;
            var nosso = base + exec - desc + busca, total = nosso + taxa;
            var l = [[r.rotulo || 'Ficha', brl(base - extras * (r.extra || 0) + exec)]];
            if (extras > 0) l.push([extras === 1 ? '1 vendedor a mais' : extras + ' vendedores a mais', brl(extras * r.extra)]);
            if (r.bens) l.push([ufs.length > 1 ? 'Busca em ' + ufs.length + ' estados' : 'Busca em ' + (ufs[0] || 'um estado'), brl(busca)]);
            if (desc > 0) l.push(['Desconto do plano, ' + r.desconto + '%', brl(-desc)]);
            l.push([r.rotuloCartorio || (ufs.length > 1 ? 'Emolumentos' : 'Emolumento'), ufs.length && !falta ? brl(taxa) : (r.textoCartorio || (r.semEstimativa ? 'Cotado no cartório escolhido' : (r.multiUf ? 'Marque os estados' : 'Escolha o estado')))]);
            l.push(['Total', ufs.length && !falta ? brl(total) : brl(nosso) + ' + emolumento', true]);
            if (r.conta && ufs.length && !falta) {
                var doCredito = Math.min(r.credito, nosso), doSaldo = Math.min(r.saldo, total - doCredito);
                if (doCredito > 0) l.push(['Sai do crédito', brl(-doCredito)]);
                if (doSaldo > 0) l.push(['Sai do saldo', brl(-doSaldo)]);
                l.push(['Falta no Pix', brl(Math.max(0, total - doCredito - doSaldo)), true]);
            }
            pintar(l);
            if (r.orcamento) return; // cadeia: a nota da página fica
            nota.textContent = r.bens && !ufs.length ? 'Escolha pelo menos um estado.' : 'O valor exato vem do cartório antes de você pagar.';
        };
        var enviar = function (url, botao, ocupado) {
            var rotulo = botao.textContent;
            botao.disabled = true; botao.textContent = ocupado; mostrarErro('');
            const dados = new FormData(form);
            // Uma nova cotação pode esconder dados de pagamento que a pessoa já digitou.
            if (url === form.dataset.cotar) {
                form.querySelectorAll('[data-pos-cotacao] [name]').forEach(campo => dados.delete(campo.name));
            }
            return fetch(url, { method: 'POST', body: dados, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } })
                .then(function (x) { return x.json().catch(function () { return {}; }).then(function (j) { return { ok: x.ok, status: x.status, j: j }; }); })
                .then(function (x) {
                    if (x.ok) return x.j;
                    var primeira = x.j.errors && Object.values(x.j.errors)[0];
                    throw new Error(x.j.erro || (primeira && primeira[0]) || (x.status === 429 ? 'Muitas tentativas. Espere alguns minutos.' : x.status === 419 ? 'A página expirou. Recarregue e tente de novo.' : 'Não deu certo agora. Tente de novo em instantes.'));
                })
                .finally(function () { botao.disabled = false; botao.textContent = rotulo; });
        };
        // Certidão por tipo: a cotação sai do robô em segundos; pergunta a cada 3 s, por até 3 minutos.
        var esperar = function (url, tentativas) {
            return new Promise(function (ok, falha) {
                var passo = function (n) {
                    fetch(url, { headers: { Accept: 'application/json' } })
                        .then(function (x) { return x.json().catch(function () { return {}; }).then(function (j) { return { ok: x.ok, j: j }; }); })
                        .then(function (x) {
                            if (!x.ok) return falha(new Error(x.j.erro || 'Não deu para ver o preço agora. Tente de novo.'));
                            if (!x.j.cotando) return ok(x.j);
                            if (n <= 1) return falha(new Error('O cartório demorou a responder. Tente de novo em instantes.'));
                            setTimeout(function () { passo(n - 1); }, 3000);
                        })
                        .catch(function () { falha(new Error('Não deu para ver o preço agora. Tente de novo.')); });
                };
                passo(tentativas);
            });
        };
        const fiador = $('ficha-fiador');
        const camposFiador = fiador ? Array.from(fiador.querySelectorAll('input, select')) : [];
        function camposValidos() {
            if (fiador) {
                const preenchido = camposFiador.some(campo => campo.value.trim() !== '');
                camposFiador.forEach(campo => {
                    if (campo.type !== 'date') campo.required = preenchido;
                });
                if (preenchido && camposFiador.some(campo => campo.required && !campo.value.trim())) {
                    fiador.open = true;
                }
            }
            return (!window.CampoArquivo || window.CampoArquivo.pronto(form)) && (!window.FichaMascaras || window.FichaMascaras.validar(form));
        }
        cotar.addEventListener('click', function () {
            if (!camposValidos()) return;
            var botao = this;
            var notaEstimativa = nota.textContent;
            var notaCalculando = 'O cartório escolhido está calculando o valor. Leva alguns segundos.';
            esperando(true);
            enviar(form.dataset.cotar, botao, r.semCartorio ? 'Conferindo...' : 'Consultando o cartório...').then(function (p) {
                if (!p.cotando) return p;
                botao.disabled = true;
                botao.textContent = 'Consultando o cartório...';
                nota.textContent = notaCalculando;
                return esperar(p.url, 60).finally(function () { botao.disabled = false; botao.textContent = 'Ver o valor exato'; });
            }).then(function (p) {
                var campoCotacao = form.querySelector('[name="cotacao"]');
                if (campoCotacao) campoCotacao.value = p.cotacao || '';
                var nome = r.rotulo || 'Ficha';
                var l = [[r.desconto > 0 ? nome + ', com o desconto do plano' : nome, p.nosso], [r.rotuloCartorio || 'Emolumento', p.cartorio], ['Total', p.total, true]];
                // Posso alugar? sem fiador: não há cartório.
                if ((r.locacao || r.semCartorio) && p.cartorio === 'R$ 0,00') l.splice(1, 1);
                if (r.conta) {
                    if (p.da_conta) l.push(['Sai do crédito e do saldo', '- ' + p.da_conta]);
                    l.push(['Falta no Pix', p.pix || 'R$ 0,00', true]);
                }
                if (r.consultaPessoa && l.length === 3 && !p.da_conta && p.pix === p.total) l = [['Total no Pix', p.total, true]];
                pintar(l);
                posCotacao(true);
                pagar.textContent = p.pix ? 'Gerar o Pix de ' + p.pix : (r.pedir || 'Pedir a ficha');
                var oPedido = r.destinoPedido || (r.semCartorio ? 'o pedido vai à prefeitura' : r.rotulo ? 'o pedido vai ao cartório' : 'a ficha começa');
                nota.textContent = !p.pix ? 'Sem Pix: ' + oPedido + ' agora.'
                    : p.minimo ? 'O Pix mínimo é ' + p.pix + '. O que sobrar fica no saldo da conta.' : oPedido.charAt(0).toUpperCase() + oPedido.slice(1) + ' quando o Pix cair.';
                form.querySelector('[data-pos-cotacao] input').focus({ preventScroll: true });
            }).catch(function (e) {
                if (nota.textContent === notaCalculando) nota.textContent = notaEstimativa;
                mostrarErro(e.message);
            }).finally(function () { esperando(false); });
        });
        // Mudou o imóvel, a pessoa ou os estados: o valor exato deixa de valer e volta a estimativa.
        form.addEventListener('input', function (e) {
            if (/^(imovel|vendedor|iptu|proprietario|pessoa|ufs?|certidao|fiador|monitor|eprotocolo|leitura)/.test(e.target.name || '')) { if (cotado && !r.orcamento) posCotacao(false); estimar(); }
        });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (!cotado || pagar.disabled) return;
            if (!camposValidos()) return;
            enviar(form.dataset.pagar, pagar, 'Enviando...').then(function (x) { (form.closest('.pedido-incorporado') ? window.parent : window).location.assign(x.url); }).catch(function (x) { mostrarErro(x.message); });
        });

        // A matrícula de exemplo acende o campo que a pessoa preenche.
        var acender = function (k) { form.querySelectorAll('[data-doc-alvo]').forEach(function (s) { s.dataset.on = s.dataset.docAlvo === k ? 'true' : 'false'; }); };
        form.querySelectorAll('[data-doc]').forEach(function (campo) {
            var k = campo.dataset.doc, alvo = form.querySelector('[data-doc-alvo="' + k + '"]');
            var escrever = function () {
                var v = (campo.value || '').trim();
                alvo.textContent = v ? (k === 'cart' ? v + 'º' : k === 'cid' ? v.toUpperCase() : v) : alvo.dataset.vazio;
            };
            campo.addEventListener('focus', function () { acender(k); });
            campo.addEventListener('input', function () { escrever(); acender(k); });
            campo.addEventListener('change', escrever);
            escrever();
        });
        // Kit da escritura: o mapa escolhe a UF do imóvel (só estado aceso) e mostra o que vem no kit nela.
        var mapa = form.querySelector('.a-mapa');
        if (mapa) {
            var noMapa = JSON.parse(mapa.dataset.escritura || '{}'), campoUf = form.querySelector('input[name="imovel[uf]"]');
            var estados = Array.prototype.slice.call(mapa.querySelectorAll('[role="radio"][data-acesa="1"]'));
            var listar = function (alvo, itens) {
                alvo.textContent = '';
                itens.forEach(function (t) { var li = document.createElement('li'); li.textContent = t; alvo.appendChild(li); });
            };
            var escolher = function (uf, foco) {
                var d = noMapa[uf];
                if (!d || !d.acesa) return;
                campoUf.value = uf;
                estados.forEach(function (g) {
                    var sim = g.dataset.mapaUf === uf;
                    g.setAttribute('aria-checked', sim ? 'true' : 'false'); g.tabIndex = sim ? 0 : -1;
                    if (sim && foco) g.focus();
                });
                mapa.querySelectorAll('[data-mapa-rotulo]').forEach(function (t) { t.classList.toggle('a-mapa__rotulo--sel', t.dataset.mapaRotulo === uf); });
                form.querySelectorAll('[data-kit-escolher]').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.kitEscolher === uf ? 'true' : 'false'); });
                form.querySelector('[data-kit-vazio]').hidden = true;
                form.querySelector('[data-kit-lista]').hidden = false;
                form.querySelector('[data-kit-titulo]').textContent = 'Imóvel em ' + uf;
                listar(form.querySelector('[data-kit-vem]'), d.vem || []);
                listar(form.querySelector('[data-kit-nao]'), d.nao_vem_agora || []);
                form.querySelector('[data-kit-nao-rot]').hidden = !(d.nao_vem_agora || []).length;
                if (cotado) posCotacao(false);
                estimar();
            };
            mapa.addEventListener('click', function (e) {
                var g = e.target.closest('[data-mapa-uf], [data-mapa-rotulo]');
                if (g) escolher(g.dataset.mapaUf || g.dataset.mapaRotulo, false);
            });
            // Teclado: setas andam entre os estados acesos; Enter ou espaço escolhe.
            mapa.addEventListener('keydown', function (e) {
                var i = estados.indexOf(document.activeElement);
                if (i < 0) return;
                if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); escolher(estados[i].dataset.mapaUf, true); return; }
                var passo = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[e.key];
                if (!passo) return;
                e.preventDefault();
                escolher(estados[(i + passo + estados.length) % estados.length].dataset.mapaUf, true);
            });
            form.querySelectorAll('[data-kit-escolher]').forEach(function (b) { b.addEventListener('click', function () { escolher(b.dataset.kitEscolher, false); }); });
        }
        // Kit da escritura: até 4 vendedores; o cônjuge entra como mais um.
        var vendedores = form.querySelector('[data-kit-lista-vendedores]'), mais = form.querySelector('[data-kit-mais]');
        if (vendedores && mais) {
            var maximo = parseInt(form.querySelector('[data-kit-vendedores]').dataset.max, 10) || 4;
            var renumerar = function () {
                var todos = vendedores.querySelectorAll('[data-vendedor]');
                todos.forEach(function (f, i) {
                    f.querySelector('[data-n]').textContent = i + 1;
                    f.querySelectorAll('[name]').forEach(function (c) { c.name = c.name.replace(/^vendedores\[\d+\]/, 'vendedores[' + i + ']'); });
                    f.querySelector('[data-remover]').hidden = todos.length === 1;
                });
                mais.hidden = todos.length >= maximo;
                if (cotado) posCotacao(false);
                estimar();
            };
            mais.addEventListener('click', function () {
                var novo = vendedores.querySelector('[data-vendedor]').cloneNode(true);
                novo.querySelectorAll('input, select').forEach(function (c) { c.value = ''; });
                vendedores.appendChild(novo);
                renumerar();
                novo.querySelector('input').focus();
            });
            vendedores.addEventListener('click', function (e) {
                var b = e.target.closest('[data-remover]');
                if (!b) return;
                b.closest('[data-vendedor]').remove();
                renumerar();
                mais.focus();
            });
        }
        estimar();
        // Cadeia dominial: não há valor antes do pedido. Os dados de quem pede aparecem já, e o botão pede o orçamento.
        if (r.orcamento) {
            posCotacao(true);
            situacao.textContent = 'Estimativa';
        }
    }

    // Pedido aberto: copiar o Pix e acompanhar a situação. Reiniciável quando a área troca a ficha sem recarregar.
    var vigia = null;
    var iniciar = function () {
        if (vigia) { clearInterval(vigia); vigia = null; }
        var pedido = $('ficha-pedido');
        if (!pedido) return;
        var copiar = $('ficha-copiar');
        if (copiar) copiar.addEventListener('click', function () {
            var campo = $('ficha-pix');
            var feito = function () { copiar.textContent = 'Código copiado'; };
            if (navigator.clipboard) navigator.clipboard.writeText(campo.value).then(feito, function () { campo.select(); });
            else { campo.select(); document.execCommand('copy'); feito(); }
        });
        // A tela do pedido (js/ficha-tela.js) acompanha sozinha enquanto processa: recarregar aqui cortaria a chegada.
        if (document.querySelector('#ficha-tela[data-andamento]')) return;
        var status = pedido.dataset.status;
        if (status === 'aguardando_pagamento' || status === 'em_producao') {
            vigia = setInterval(function () {
                if (document.hidden) return;
                fetch(pedido.dataset.situacao, { headers: { Accept: 'application/json' } }).then(function (x) { return x.ok ? x.json() : null; })
                    .then(function (j) { if (j && j.status !== status) window.location.reload(); }).catch(function () {});
            }, status === 'aguardando_pagamento' ? 5000 : 20000);
        }
    };
    window.FichaPedido = { iniciar: iniciar };
    iniciar();
})();
