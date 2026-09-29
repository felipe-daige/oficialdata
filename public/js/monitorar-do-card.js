/**
 * Botão "Monitorar" de um processo listado num card de resultado de consulta.
 *
 * Spec: docs/produtos/monitoramento-processos/monitorar-a-partir-do-card.md
 *
 * Global (carregado no layout) porque o card chega de vários lugares — detalhe do lote, perfil,
 * clearance, nota EFD — e em alguns por HTML via AJAX, onde `<script>` da view não roda. O botão
 * chama `window.monitorarDoCard(this)` por `onclick` inline, então não há listener para vazar.
 *
 * 🔴 Nada aqui decide preço nem cobertura: tudo vem da prévia (`/app/processos/opcoes-do-card`),
 * e confirmar reusa as rotas de sempre com `preco_confirmado` — preço que mudou volta 409.
 */
(function () {
    'use strict';

    var ID = 'modal-monitorar-do-card';

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function esc(texto) {
        var div = document.createElement('div');
        div.textContent = texto == null ? '' : String(texto);
        return div.innerHTML;
    }

    function reais(valor) {
        var n = Number(valor || 0);
        return n === 0 ? 'sem custo' : n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    }

    function postar(url, corpo) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf(),
            },
            body: JSON.stringify(corpo),
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (json) {
                return { status: r.status, ok: r.ok, json: json };
            });
        });
    }

    function fechar() {
        var caixa = document.getElementById(ID);
        if (caixa) caixa.remove();
        document.removeEventListener('keydown', aoTeclar);
        document.body.style.overflow = '';
        if (window._cleanupFunctions) delete window._cleanupFunctions.monitorarDoCard;
    }

    function aoTeclar(e) {
        if (e.key === 'Escape') fechar();
    }

    function abrir(titulo, subtitulo) {
        fechar();

        var caixa = document.createElement('div');
        caixa.id = ID;
        caixa.setAttribute('role', 'dialog');
        caixa.setAttribute('aria-modal', 'true');
        caixa.setAttribute('aria-labelledby', ID + '-titulo');
        caixa.className = 'fixed inset-0 flex items-end sm:items-center justify-center p-0 sm:p-4';
        caixa.style.zIndex = '60';
        caixa.style.backgroundColor = 'rgba(17, 24, 39, 0.55)';
        caixa.innerHTML =
            '<div class="bg-white w-full flex flex-col overflow-hidden rounded-t sm:rounded" ' +
            'style="max-width: 32rem; box-shadow: 0 20px 50px rgba(15, 23, 42, 0.28); max-height: 92vh; max-height: 92dvh">' +
                '<div class="flex items-start justify-between gap-3 shrink-0 px-4 sm:px-5 py-3" style="background-color: var(--ui-action)">' +
                    '<div class="min-w-0">' +
                        '<h2 id="' + ID + '-titulo" class="text-sm font-bold text-white leading-tight">' + esc(titulo) + '</h2>' +
                        '<p class="text-sm leading-relaxed mt-0.5 font-mono" style="color: #bfd4ec">' + esc(subtitulo) + '</p>' +
                    '</div>' +
                    '<button type="button" aria-label="Fechar" data-fechar ' +
                    'class="shrink-0 w-10 h-10 -mr-2 -mt-1 inline-flex items-center justify-center rounded transition-opacity hover:opacity-70" style="color: #bfd4ec">' +
                        '<svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>' +
                    '</button>' +
                '</div>' +
                '<div class="flex-1 overflow-y-auto px-4 sm:px-5 py-4" data-corpo>' +
                    '<p class="text-sm text-gray-600">Verificando o que dá para acompanhar…</p>' +
                '</div>' +
            '</div>';

        caixa.addEventListener('click', function (e) {
            if (e.target === caixa || e.target.closest('[data-fechar]')) fechar();
        });

        document.body.appendChild(caixa);
        document.body.style.overflow = 'hidden';
        document.addEventListener('keydown', aoTeclar);

        // O SPA troca só o `#app`: sem isto o modal sobreviveria à navegação por cima da tela nova.
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.monitorarDoCard = fechar;

        return caixa.querySelector('[data-corpo]');
    }

    function cartao(conteudo) {
        return '<section class="rounded border border-gray-200 bg-white px-4 py-3">' + conteudo + '</section>';
    }

    function botao(acao, rotulo) {
        return '<button type="button" data-acao="' + acao + '" ' +
            'class="mt-3 inline-flex min-h-11 w-full sm:w-auto items-center justify-center rounded px-4 py-2 text-sm font-semibold text-white hover:opacity-90" ' +
            'style="background-color: var(--ui-action)">' + esc(rotulo) + '</button>';
    }

    // Link para pedir cobertura. Rota EXTERNA (WhatsApp): sem `data-link` (docs/plataforma/spa.md).
    function linkSuporte(d, rotulo) {
        if (!d.suporte_url) return '';
        return '<a href="' + esc(d.suporte_url) + '" target="_blank" rel="noopener" data-suporte-cobertura ' +
            'class="mt-3 inline-flex min-h-11 items-center gap-1.5 rounded border px-3 py-1.5 text-sm font-semibold hover:underline" ' +
            'style="border-color: var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg); color: var(--ui-action)">' +
            esc(rotulo) + '</a>';
    }

    // Ficha do processo: o que o número diz (servidor) + o que a linha do card já trazia. Aparece
    // COM ou SEM cobertura — é o que deixa o cliente decidir se pede a cobertura.
    function ficha(d) {
        var vistos = {};
        var campos = [].concat(d.identificacao || [], d.campos_linha || []).filter(function (c) {
            var chave = String(c.rotulo || '').toLowerCase();
            if (!c.valor || vistos[chave]) return false;
            vistos[chave] = true;
            return true;
        });
        if (!campos.length) return '';

        return '<dl class="mb-3 grid grid-cols-1 gap-x-4 gap-y-2 rounded border border-gray-100 bg-gray-50 px-3 py-2.5 sm:grid-cols-2">' +
            campos.map(function (c) {
                return '<div class="min-w-0"><dt class="text-sm font-medium text-gray-600">' + esc(c.rotulo) + '</dt>' +
                    '<dd class="mt-0.5 break-words text-sm font-medium text-gray-900">' + esc(c.valor) + '</dd></div>';
            }).join('') +
            '</dl>';
    }

    function blocoProcesso(d) {
        var p = d.processo || {};
        var titulo = ficha(d) + '<h3 class="text-sm font-semibold text-gray-900">Monitorar este processo</h3>';

        if (p.ja_monitorado && p.processo_id) {
            return cartao(titulo +
                '<p class="mt-1 text-sm text-gray-600">Este processo já está no seu monitoramento.</p>' +
                '<a href="/app/processos/' + encodeURIComponent(p.processo_id) + '" data-link data-fechar ' +
                'class="mt-3 inline-flex min-h-11 items-center text-sm font-semibold hover:underline" style="color: var(--ui-action)">Abrir o processo</a>');
        }

        if (!p.coberto) {
            var portal = p.portal_oficial_url
                // Rota EXTERNA: sem `data-link` (docs/plataforma/spa.md).
                ? '<a href="' + esc(p.portal_oficial_url) + '" target="_blank" rel="noopener" ' +
                  'class="mt-3 inline-flex min-h-11 items-center text-sm font-semibold hover:underline" style="color: var(--ui-action)">Consultar no portal do tribunal</a>'
                : '';
            return cartao(titulo +
                '<p class="mt-1 text-sm text-gray-600">' + esc(p.motivo || 'Ainda não cobrimos este tribunal.') + '</p>' +
                '<p class="mt-2 text-sm text-gray-600">Fale com a gente: dependendo do tribunal ou órgão, conseguimos abrir a cobertura.</p>' +
                '<div class="flex flex-wrap items-center gap-x-4">' + linkSuporte(d, 'Pedir cobertura ao suporte') + portal + '</div>');
        }

        var inicial = Number(p.preco_inicial || 0);
        var cada = Number(p.preco_verificacao || 0);
        var precos = p.consulta_inicial
            ? 'Consulta inicial: <strong>' + esc(reais(inicial)) + '</strong> · cada próxima verificação: <strong>' + esc(reais(cada)) + '</strong>'
            : 'Cada verificação: <strong>' + esc(reais(cada)) + '</strong>';

        return cartao(titulo +
            '<p class="mt-1 text-sm text-gray-600">Avisamos a cada movimentação deste processo no ' + esc(d.tribunal_sigla || 'tribunal') + '.</p>' +
            '<p class="mt-2 text-sm text-gray-700">' + precos + '</p>' +
            '<div data-retorno="processo"></div>' +
            botao('processo', 'Monitorar este processo'));
    }

    function rotuloDestino(dest) {
        var preco = Number(dest.preco_mensal || 0);
        return dest.sigla + ' · ' + dest.grau + 'ª instância — ' +
            (dest.ja_ativa ? 'já vigiado' : (preco === 0 ? 'sem custo' : reais(preco) + '/mês'));
    }

    function destinoEscolhido(corpo, d) {
        var sel = corpo.querySelector('[data-destino]');
        var chave = sel ? sel.value : '';
        return (d.vigilancia.destinos || []).filter(function (x) { return x.tribunal + '|' + x.grau === chave; })[0] || null;
    }

    function blocoVigilancia(d) {
        var v = d.vigilancia || {};
        var titulo = '<h3 class="text-sm font-semibold text-gray-900">Vigiar ' + esc(v.parte || 'a parte') + '</h3>';

        if (!v.disponivel) {
            return cartao('<h3 class="text-sm font-semibold text-gray-900">Vigiar a parte</h3>' +
                '<p class="mt-1 text-sm text-gray-600">' + esc(v.motivo || 'Indisponível para esta consulta.') + '</p>' +
                linkSuporte(d, 'Falar com o suporte'));
        }

        var destinos = v.destinos || [];
        var sugerido = v.sugerido || '';
        if (!sugerido) {
            var livre = destinos.filter(function (x) { return !x.ja_ativa; })[0] || destinos[0];
            sugerido = livre ? livre.tribunal + '|' + livre.grau : '';
        }

        var aviso = v.tribunal_do_processo_coberto === false && d.tribunal_sigla
            ? '<p class="mt-2 text-sm" style="color: var(--ui-tint-amber-text)">No ' + esc(d.tribunal_sigla) +
              ' ainda não vigiamos por CPF/CNPJ. Escolha outro tribunal.</p>'
            : '';

        var opcoes = destinos.map(function (x) {
            var chave = x.tribunal + '|' + x.grau;
            return '<option value="' + esc(chave) + '"' + (chave === sugerido ? ' selected' : '') + '>' + esc(rotuloDestino(x)) + '</option>';
        }).join('');

        return cartao(titulo +
            '<p class="mt-1 text-sm text-gray-600">Avisamos quando surgir processo NOVO com este CPF/CNPJ no tribunal escolhido. Verificação ' + esc(v.cadencia || '') + '. Assinatura mensal por tribunal e instância.</p>' +
            aviso +
            '<label class="mt-3 block text-sm font-medium text-gray-700" for="' + ID + '-destino">Tribunal</label>' +
            '<select id="' + ID + '-destino" data-destino class="mt-1 block w-full min-h-11 rounded border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900">' + opcoes + '</select>' +
            '<p class="mt-2 text-sm text-gray-700" data-destino-preco></p>' +
            '<div data-retorno="vigilancia"></div>' +
            botao('vigilancia', 'Vigiar este CPF/CNPJ') +
            (d.suporte_url
                ? '<p class="mt-3 text-sm text-gray-600">O tribunal que você precisa não está na lista? ' +
                  '<a href="' + esc(d.suporte_url) + '" target="_blank" rel="noopener" data-suporte-cobertura class="font-semibold underline" style="color: var(--ui-action)">Peça ao suporte</a>' +
                  ' — dependendo do tribunal, conseguimos abrir a cobertura.</p>'
                : ''));
    }

    function atualizarDestino(corpo, d) {
        var dest = destinoEscolhido(corpo, d);
        var precoEl = corpo.querySelector('[data-destino-preco]');
        var botaoEl = corpo.querySelector('[data-acao="vigilancia"]');
        if (!dest || !precoEl) return;

        var preco = Number(dest.preco_mensal || 0);
        precoEl.innerHTML = dest.ja_ativa
            ? 'Você já vigia este CPF/CNPJ no ' + esc(dest.sigla) + '. <a href="/app/vigilancia" data-link data-fechar class="font-semibold underline" style="color: var(--ui-action)">Ver vigilâncias</a>'
            : (preco === 0 ? '<strong>Sem custo</strong> no seu plano' : '<strong>' + esc(reais(preco)) + '/mês</strong> no ' + esc(dest.sigla));
        if (botaoEl) botaoEl.classList.toggle('hidden', !!dest.ja_ativa);
    }

    function retorno(corpo, qual, html, cor) {
        var alvo = corpo.querySelector('[data-retorno="' + qual + '"]');
        if (alvo) alvo.innerHTML = '<p class="mt-2 text-sm font-medium" style="color: ' + cor + '">' + html + '</p>';
    }

    function confirmar(corpo, d, qual, botaoEl) {
        botaoEl.disabled = true;
        botaoEl.style.opacity = '0.6';

        var pedido = qual === 'processo'
            ? postar('/app/processos/monitorar', {
                numero: d.numero,
                cliente_id: d.cliente_id,
                participante_id: d.participante_id,
                preco_confirmado: Number(d.processo.preco_verificacao || 0),
            })
            : (function () {
                var dest = destinoEscolhido(corpo, d);
                return postar('/app/vigilancia', {
                    alvo: d.vigilancia.alvo,
                    tribunal: dest ? dest.tribunal : null,
                    grau: dest ? dest.grau : 1,
                    frequencia_dias: d.vigilancia.frequencia_dias,
                    preco_confirmado: Number(dest ? dest.preco_mensal : 0),
                });
            })();

        pedido.then(function (r) {
            if (r.ok && (qual !== 'processo' || r.json.ok)) {
                botaoEl.remove();
                retorno(corpo, qual, qual === 'processo'
                    ? 'Monitoramento ligado. <a href="/app/processos/' + encodeURIComponent(r.json.processo_id) + '" data-link data-fechar class="underline">Abrir o processo</a>'
                    : 'Vigilância assinada. A primeira verificação já foi agendada.', '#047857');
                if (qual === 'vigilancia') {
                    var sel = corpo.querySelector('[data-destino]');
                    if (sel) sel.disabled = true;
                }
                if (typeof window.showToast === 'function') {
                    window.showToast(qual === 'processo' ? 'Processo em monitoramento.' : 'Vigilância assinada.', 'success');
                }
                return;
            }

            botaoEl.disabled = false;
            botaoEl.style.opacity = '';
            var msg = (r.json && (r.json.erro || r.json.message)) || 'Não foi possível concluir. Tente de novo.';
            retorno(corpo, qual, esc(msg), '#b91c1c');
        }).catch(function () {
            botaoEl.disabled = false;
            botaoEl.style.opacity = '';
            retorno(corpo, qual, 'Falha de conexão. Tente de novo.', '#b91c1c');
        });
    }

    window.monitorarDoCard = function (botaoCard) {
        var numero = botaoCard.getAttribute('data-numero') || '';
        var resultadoId = botaoCard.getAttribute('data-resultado-id');
        // `processo`: a linha pediu o monitoramento DAQUELE processo; `vigilancia`: o atalho da lista
        // pediu a vigilância da parte. Cada botão abre só a sua oferta — o nome do botão é a promessa.
        var foco = botaoCard.getAttribute('data-foco') === 'vigilancia' ? 'vigilancia' : 'processo';
        var corpo = foco === 'processo'
            ? abrir('Cotar monitoramento processual', botaoCard.getAttribute('data-numero-formatado') || numero)
            : abrir('Cotar monitoramento de partes', 'Processos novos deste CPF/CNPJ');

        postar('/app/processos/opcoes-do-card', {
            numero: foco === 'processo' ? numero : (numero || null),
            resultado_id: resultadoId ? Number(resultadoId) : null,
        }).then(function (r) {
            if (!document.getElementById(ID)) return;

            if (!r.ok) {
                corpo.innerHTML = '<p class="text-sm" style="color: #b91c1c">' +
                    esc((r.json && r.json.erro) || 'Não foi possível verificar agora.') + '</p>';
                return;
            }

            var d = r.json;
            try {
                d.campos_linha = JSON.parse(botaoCard.getAttribute('data-campos') || '[]');
            } catch (_) {
                d.campos_linha = [];
            }
            corpo.innerHTML = foco === 'processo' ? blocoProcesso(d) : blocoVigilancia(d);

            var sel = corpo.querySelector('[data-destino]');
            if (sel) {
                sel.addEventListener('change', function () { atualizarDestino(corpo, d); });
                atualizarDestino(corpo, d);
            }

            corpo.querySelectorAll('[data-acao]').forEach(function (el) {
                el.addEventListener('click', function () {
                    confirmar(corpo, d, el.getAttribute('data-acao'), el);
                });
            });
        }).catch(function () {
            corpo.innerHTML = '<p class="text-sm" style="color: #b91c1c">Falha de conexão. Tente de novo.</p>';
        });
    };
})();
