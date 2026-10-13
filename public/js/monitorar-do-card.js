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

    // CSS próprio, injetado uma vez: classe nova em `public/js` só existe no Tailwind depois de
    // `npm run build`, e classe ausente falha em silêncio. Cor vem de token para o dark mode seguir
    // junto (docs/plataforma/design-system/README.md); fixa só sobre a faixa navy.
    var CSS =
        '#' + ID + '{position:fixed;inset:0;z-index:60;display:flex;align-items:flex-end;justify-content:center;background:var(--ui-overlay,rgba(15,23,42,.55));animation:mdc-fade .15s ease-out}' +
        '#' + ID + ' .mdc-painel{background:var(--ui-surface,#fff);color:var(--ui-text,#111827);width:100%;max-height:92vh;max-height:92dvh;display:flex;flex-direction:column;overflow:hidden;border-radius:16px 16px 0 0;box-shadow:0 -10px 40px rgba(15,23,42,.3);animation:mdc-sobe .22s cubic-bezier(.2,.8,.2,1)}' +
        '#' + ID + ' .mdc-alca{display:block;width:40px;height:4px;border-radius:2px;background:rgba(255,255,255,.45);margin:0 auto 10px}' +
        '#' + ID + ' .mdc-topo{flex-shrink:0;background:var(--ui-action-solido,#1e4679);color:#fff;padding:10px 16px 16px}' +
        '#' + ID + ' .mdc-topo-linha{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}' +
        '#' + ID + ' .mdc-rotulo{font-size:12px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:#bfd4ec}' +
        '#' + ID + ' .mdc-titulo{margin-top:4px;font-size:18px;font-weight:700;line-height:1.3;color:#fff;word-break:break-word}' +
        '#' + ID + ' .mdc-num{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;letter-spacing:.01em}' +
        '#' + ID + ' .mdc-x{flex-shrink:0;width:44px;height:44px;display:inline-flex;align-items:center;justify-content:center;border:1px solid rgba(255,255,255,.3);border-radius:8px;color:#fff;background:transparent;cursor:pointer}' +
        '#' + ID + ' .mdc-x:hover{background:rgba(255,255,255,.1)}' +
        '#' + ID + ' .mdc-corpo{flex:1 1 auto;overflow-y:auto;overscroll-behavior:contain;-webkit-overflow-scrolling:touch;padding:16px}' +
        '#' + ID + ' .mdc-rodape{flex-shrink:0;border-top:1px solid var(--ui-border-soft,#e5e7eb);background:var(--ui-surface-muted,#f9fafb);padding:12px 16px;padding-bottom:calc(12px + env(safe-area-inset-bottom,0px));display:flex;flex-direction:column;gap:8px}' +
        '#' + ID + ' .mdc-rodape:empty{display:none}' +
        '#' + ID + ' .mdc-status{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;border:1px solid;font-size:13px;font-weight:600}' +
        '#' + ID + ' .mdc-status::before{content:"";width:8px;height:8px;border-radius:50%;background:currentColor}' +
        '#' + ID + ' .mdc-ok{background:var(--ui-tint-green-bg);border-color:var(--ui-tint-green-border);color:var(--ui-tint-green-text)}' +
        '#' + ID + ' .mdc-alerta{background:var(--ui-tint-amber-bg);border-color:var(--ui-tint-amber-border);color:var(--ui-tint-amber-text)}' +
        '#' + ID + ' .mdc-info{background:var(--ui-tint-action-bg);border-color:var(--ui-tint-action-border);color:var(--ui-tint-action-text)}' +
        '#' + ID + ' .mdc-secao+.mdc-secao{margin-top:16px}' +
        '#' + ID + ' .mdc-h{font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--ui-text-muted,#6b7280);margin-bottom:8px}' +
        '#' + ID + ' .mdc-texto{font-size:14px;line-height:1.55;color:var(--ui-text-soft,#374151)}' +
        '#' + ID + ' .mdc-texto+.mdc-texto{margin-top:6px}' +
        '#' + ID + ' .mdc-ficha{display:grid;grid-template-columns:1fr;border:1px solid var(--ui-border-soft,#e5e7eb);border-radius:10px;overflow:hidden;margin:0}' +
        '#' + ID + ' .mdc-ficha>div{padding:10px 12px;border-bottom:1px solid var(--ui-border-soft,#e5e7eb);min-width:0;background:var(--ui-surface,#fff)}' +
        '#' + ID + ' .mdc-ficha dt{font-size:12px;font-weight:600;color:var(--ui-text-muted,#6b7280)}' +
        '#' + ID + ' .mdc-ficha dd{margin:2px 0 0;font-size:14px;font-weight:500;color:var(--ui-text,#111827);overflow-wrap:anywhere}' +
        '#' + ID + ' .mdc-precos{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:8px}' +
        '#' + ID + ' .mdc-preco{border:1px solid var(--ui-border-soft,#e5e7eb);border-radius:10px;padding:10px 12px;background:var(--ui-surface-muted,#f9fafb)}' +
        '#' + ID + ' .mdc-preco span{display:block;font-size:12px;font-weight:600;color:var(--ui-text-muted,#6b7280)}' +
        '#' + ID + ' .mdc-preco strong{display:block;margin-top:2px;font-size:18px;font-weight:700;color:var(--ui-text,#111827)}' +
        '#' + ID + ' .mdc-select{display:block;width:100%;min-height:48px;padding:10px 12px;border:1px solid var(--ui-border,#d1d5db);border-radius:8px;background:var(--ui-surface,#fff);color:var(--ui-text,#111827);font-size:16px}' +
        '#' + ID + ' .mdc-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;width:100%;min-height:48px;padding:10px 16px;border-radius:8px;font-size:15px;font-weight:600;text-align:center;text-decoration:none;cursor:pointer;border:1px solid transparent}' +
        '#' + ID + ' .mdc-btn:disabled{opacity:.6;cursor:wait}' +
        '#' + ID + ' .mdc-primario{background:var(--ui-action-solido,#1e4679);color:#fff}' +
        '#' + ID + ' .mdc-primario:hover{background:var(--ui-action-hover,#285990)}' +
        '#' + ID + ' .mdc-secundario{background:var(--ui-surface,#fff);border-color:var(--ui-border,#d1d5db);color:var(--ui-text,#111827)}' +
        '#' + ID + ' .mdc-secundario:hover{border-color:var(--ui-border-strong,#9ca3af)}' +
        '#' + ID + ' .mdc-link{color:var(--ui-action,#1e4679);font-weight:600;text-decoration:underline;text-underline-offset:2px}' +
        '#' + ID + ' .mdc-retorno:empty{display:none}' +
        '#' + ID + ' .mdc-retorno p{font-size:14px;font-weight:500;padding:10px 12px;border-radius:8px;border:1px solid}' +
        '#' + ID + ' .mdc-esqueleto{height:14px;border-radius:6px;background:var(--ui-surface-strong,#e5e7eb);animation:mdc-pulsa 1.2s ease-in-out infinite}' +
        '#' + ID + ' .mdc-esqueleto+.mdc-esqueleto{margin-top:10px}' +
        '#' + ID + ' .mdc-spin{display:inline-block;flex-shrink:0;width:18px;height:18px;border-radius:50%;border:2px solid currentColor;border-right-color:transparent;animation:mdc-gira .7s linear infinite}' +
        '#' + ID + ' .mdc-carregando{display:flex;align-items:center;gap:10px;font-size:14px;font-weight:500;color:var(--ui-action,#1e4679);margin-bottom:16px}' +
        '#' + ID + ' .mdc-esq-grade{display:grid;grid-template-columns:1fr;gap:12px;border:1px solid var(--ui-border-soft,#e5e7eb);border-radius:10px;padding:12px;margin-top:16px}' +
        '#' + ID + ' .mdc-esq-grade>div>.mdc-esqueleto:first-child{height:10px;width:40%}' +
        '#' + ID + ' .mdc-esq-botao{height:48px;border-radius:8px;width:100%}' +
        '@keyframes mdc-fade{from{opacity:0}}' +
        '@keyframes mdc-sobe{from{transform:translateY(24px);opacity:0}}' +
        '@keyframes mdc-pulsa{50%{opacity:.45}}' +
        '@keyframes mdc-gira{to{transform:rotate(360deg)}}' +
        '@media (min-width:480px){#' + ID + ' .mdc-esq-grade{grid-template-columns:1fr 1fr}}' +
        '@media (min-width:640px){#' + ID + ' .mdc-esq-botao{width:200px}}' +
        '@media (min-width:480px){#' + ID + ' .mdc-ficha{grid-template-columns:1fr 1fr}#' + ID + ' .mdc-ficha>div:nth-child(odd){border-right:1px solid var(--ui-border-soft,#e5e7eb)}}' +
        '@media (min-width:640px){' +
            '#' + ID + '{align-items:center;padding:24px}' +
            '#' + ID + ' .mdc-painel{max-width:34rem;border-radius:12px;max-height:88vh;box-shadow:0 20px 50px rgba(15,23,42,.28)}' +
            '#' + ID + ' .mdc-alca{display:none}' +
            '#' + ID + ' .mdc-topo{padding:18px 24px}' +
            '#' + ID + ' .mdc-titulo{font-size:20px}' +
            '#' + ID + ' .mdc-corpo{padding:20px 24px}' +
            '#' + ID + ' .mdc-rodape{flex-direction:row-reverse;flex-wrap:wrap;align-items:center;padding:14px 24px}' +
            '#' + ID + ' .mdc-rodape .mdc-retorno{flex-basis:100%}' +
            '#' + ID + ' .mdc-btn{width:auto}' +
        '}' +
        '@media (prefers-reduced-motion:reduce){#' + ID + ',#' + ID + ' .mdc-painel,#' + ID + ' .mdc-esqueleto{animation:none}#' + ID + ' .mdc-spin{animation-duration:1.6s}}';

    function garantirCss() {
        if (document.getElementById(ID + '-css')) return;
        var st = document.createElement('style');
        st.id = ID + '-css';
        st.textContent = CSS;
        document.head.appendChild(st);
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

    function abrir(rotulo, titulo, tituloMono) {
        fechar();
        garantirCss();

        var caixa = document.createElement('div');
        caixa.id = ID;
        caixa.setAttribute('role', 'dialog');
        caixa.setAttribute('aria-modal', 'true');
        caixa.setAttribute('aria-labelledby', ID + '-titulo');
        caixa.innerHTML =
            '<div class="mdc-painel">' +
                '<header class="mdc-topo">' +
                    '<span class="mdc-alca" aria-hidden="true"></span>' +
                    '<div class="mdc-topo-linha">' +
                        '<div style="min-width:0">' +
                            '<p class="mdc-rotulo">' + esc(rotulo) + '</p>' +
                            '<h2 id="' + ID + '-titulo" class="mdc-titulo' + (tituloMono ? ' mdc-num' : '') + '">' + esc(titulo) + '</h2>' +
                        '</div>' +
                        '<button type="button" aria-label="Fechar" data-fechar class="mdc-x">' +
                            '<svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>' +
                        '</button>' +
                    '</div>' +
                '</header>' +
                '<div class="mdc-corpo" data-corpo data-mp-corpo aria-busy="true">' +
                    // Esqueleto com a FORMA do resultado (status, texto, ficha): o conteúdo entra no
                    // lugar sem o modal pular de altura.
                    '<p class="mdc-carregando" role="status"><span class="mdc-spin" aria-hidden="true"></span><span data-carregando-texto>Calculando cobertura e preço…</span></p>' +
                    '<div class="mdc-esqueleto" style="width:9rem;height:26px;border-radius:999px;margin-bottom:16px"></div>' +
                    '<div class="mdc-esqueleto" style="width:92%"></div>' +
                    '<div class="mdc-esqueleto" style="width:68%"></div>' +
                    '<div class="mdc-esq-grade">' +
                        [60, 80, 50, 70].map(function (w) {
                            return '<div><div class="mdc-esqueleto"></div><div class="mdc-esqueleto" style="width:' + w + '%"></div></div>';
                        }).join('') +
                    '</div>' +
                '</div>' +
                '<footer class="mdc-rodape" data-rodape><div class="mdc-esqueleto mdc-esq-botao"></div></footer>' +
            '</div>';

        caixa.addEventListener('click', function (e) {
            if (e.target === caixa || e.target.closest('[data-fechar]')) fechar();
        });

        document.body.appendChild(caixa);
        document.body.style.overflow = 'hidden';
        document.addEventListener('keydown', aoTeclar);
        var x = caixa.querySelector('.mdc-x');
        if (x) x.focus();

        // O SPA troca só o `#app`: sem isto o modal sobreviveria à navegação por cima da tela nova.
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.monitorarDoCard = fechar;

        return caixa.querySelector('.mdc-painel');
    }

    function secao(titulo, conteudo) {
        return '<section class="mdc-secao">' + (titulo ? '<h3 class="mdc-h">' + esc(titulo) + '</h3>' : '') + conteudo + '</section>';
    }

    function status(tipo, texto) {
        return '<div class="mdc-secao"><span class="mdc-status mdc-' + tipo + '">' + esc(texto) + '</span></div>';
    }

    function botao(acao, rotulo) {
        return '<button type="button" data-acao="' + acao + '" class="mdc-btn mdc-primario">' + esc(rotulo) + '</button>';
    }

    function retornoVazio(qual) {
        return '<div class="mdc-retorno" data-retorno="' + qual + '"></div>';
    }

    // Link para pedir cobertura. Rota EXTERNA (WhatsApp): sem `data-link` (docs/plataforma/spa.md).
    function linkSuporte(d, rotulo, primario) {
        if (!d.suporte_url) return '';
        return '<a href="' + esc(d.suporte_url) + '" target="_blank" rel="noopener" data-suporte-cobertura ' +
            'class="mdc-btn ' + (primario ? 'mdc-primario' : 'mdc-secundario') + '">' + esc(rotulo) + '</a>';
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

        return secao('Sobre o processo', '<dl class="mdc-ficha">' +
            campos.map(function (c) {
                return '<div><dt>' + esc(c.rotulo) + '</dt><dd>' + esc(c.valor) + '</dd></div>';
            }).join('') +
            '</dl>');
    }

    // Cada bloco devolve o corpo (rola) e o rodapé (fixo, com a ação) — no celular o botão fica
    // sempre ao alcance do polegar, por mais longa que seja a ficha.
    function blocoProcesso(d) {
        var p = d.processo || {};

        if (p.ja_monitorado && p.processo_id) {
            return {
                corpo: status('ok', 'Já monitorado') + ficha(d) +
                    secao('', '<p class="mdc-texto">Este processo já está no seu monitoramento. Avisamos a cada movimentação.</p>'),
                rodape: '<a href="/app/processos/' + encodeURIComponent(p.processo_id) + '" data-link data-fechar class="mdc-btn mdc-primario">Abrir o processo</a>',
            };
        }

        if (!p.coberto) {
            var portal = p.portal_oficial_url
                // Rota EXTERNA: sem `data-link` (docs/plataforma/spa.md).
                ? '<a href="' + esc(p.portal_oficial_url) + '" target="_blank" rel="noopener" class="mdc-btn mdc-secundario">Consultar no portal do tribunal</a>'
                : '';
            return {
                corpo: status('alerta', 'Ainda sem cobertura' + (d.tribunal_sigla ? ' no ' + d.tribunal_sigla : '')) +
                    secao('', '<p class="mdc-texto">' + esc(p.motivo || 'Ainda não cobrimos este tribunal.') + '</p>' +
                        '<p class="mdc-texto">Fale com a gente: dependendo do tribunal ou órgão, conseguimos abrir a cobertura.</p>') +
                    ficha(d),
                rodape: linkSuporte(d, 'Pedir cobertura ao suporte', true) + portal,
            };
        }

        var inicial = Number(p.preco_inicial || 0);
        var cada = Number(p.preco_verificacao || 0);
        var precos = '<div class="mdc-precos">' +
            (p.consulta_inicial ? '<div class="mdc-preco"><span>Consulta inicial</span><strong>' + esc(reais(inicial)) + '</strong></div>' : '') +
            '<div class="mdc-preco"><span>' + (p.consulta_inicial ? 'Cada próxima verificação' : 'Cada verificação') + '</span><strong>' + esc(reais(cada)) + '</strong></div>' +
            '</div>';

        return {
            corpo: status('ok', 'Coberto' + (d.tribunal_sigla ? ' no ' + d.tribunal_sigla : '')) +
                secao('', '<p class="mdc-texto">Avisamos a cada movimentação deste processo no ' + esc(d.tribunal_sigla || 'tribunal') + '.</p>') +
                secao('Quanto custa', precos) +
                ficha(d),
            rodape: retornoVazio('processo') + botao('processo', 'Monitorar este processo'),
        };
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

        if (!v.disponivel) {
            return {
                corpo: status('alerta', 'Indisponível') +
                    secao('', '<p class="mdc-texto">' + esc(v.motivo || 'Indisponível para esta consulta.') + '</p>'),
                rodape: linkSuporte(d, 'Falar com o suporte', true),
            };
        }

        var destinos = v.destinos || [];
        var sugerido = v.sugerido || '';
        if (!sugerido) {
            var livre = destinos.filter(function (x) { return !x.ja_ativa; })[0] || destinos[0];
            sugerido = livre ? livre.tribunal + '|' + livre.grau : '';
        }

        var aviso = v.tribunal_do_processo_coberto === false && d.tribunal_sigla
            ? '<div class="mdc-secao"><p class="mdc-texto mdc-status mdc-alerta" style="display:block;border-radius:8px;font-weight:500">No ' + esc(d.tribunal_sigla) +
              ' ainda não vigiamos por CPF/CNPJ. Escolha outro tribunal.</p></div>'
            : '';

        var opcoes = destinos.map(function (x) {
            var chave = x.tribunal + '|' + x.grau;
            return '<option value="' + esc(chave) + '"' + (chave === sugerido ? ' selected' : '') + '>' + esc(rotuloDestino(x)) + '</option>';
        }).join('');

        return {
            corpo: secao('Parte', '<p class="mdc-texto" style="font-weight:600;color:var(--ui-text,#111827)">' + esc(v.parte || 'Parte da consulta') + '</p>' +
                    '<p class="mdc-texto">Avisamos quando surgir processo NOVO com este CPF/CNPJ no tribunal escolhido. Verificação ' + esc(v.cadencia || '') + '. Assinatura mensal por tribunal e instância.</p>') +
                aviso +
                secao('', '<label class="mdc-h" style="display:block" for="' + ID + '-destino">Tribunal</label>' +
                    '<select id="' + ID + '-destino" data-destino class="mdc-select">' + opcoes + '</select>' +
                    '<div class="mdc-preco" style="margin-top:8px"><span>Mensalidade</span><strong data-destino-preco style="font-size:15px;font-weight:600"></strong></div>') +
                (d.suporte_url
                    ? secao('', '<p class="mdc-texto">O tribunal que você precisa não está na lista? ' +
                      '<a href="' + esc(d.suporte_url) + '" target="_blank" rel="noopener" data-suporte-cobertura class="mdc-link">Peça ao suporte</a>' +
                      ' — dependendo do tribunal, conseguimos abrir a cobertura.</p>')
                    : ''),
            rodape: retornoVazio('vigilancia') + botao('vigilancia', 'Vigiar este CPF/CNPJ'),
        };
    }

    function atualizarDestino(corpo, d) {
        var dest = destinoEscolhido(corpo, d);
        var precoEl = corpo.querySelector('[data-destino-preco]');
        var botaoEl = corpo.querySelector('[data-acao="vigilancia"]');
        if (!dest || !precoEl) return;

        var preco = Number(dest.preco_mensal || 0);
        precoEl.innerHTML = dest.ja_ativa
            ? 'Você já vigia este CPF/CNPJ no ' + esc(dest.sigla) + '. <a href="/app/vigilancia" data-link data-fechar class="mdc-link">Ver vigilâncias</a>'
            : (preco === 0 ? 'Sem custo no seu plano' : esc(reais(preco)) + '/mês no ' + esc(dest.sigla));
        if (botaoEl) botaoEl.style.display = dest.ja_ativa ? 'none' : '';
    }

    function retorno(corpo, qual, html, cor) {
        var alvo = corpo.querySelector('[data-retorno="' + qual + '"]');
        if (alvo) alvo.innerHTML = '<p style="background: var(--ui-tint-' + cor + '-bg); border-color: var(--ui-tint-' + cor + '-border); color: var(--ui-tint-' + cor + '-text)">' + html + '</p>';
    }

    function confirmar(corpo, d, qual, botaoEl) {
        var rotuloOriginal = botaoEl.innerHTML;
        botaoEl.disabled = true;
        botaoEl.setAttribute('aria-busy', 'true');
        botaoEl.innerHTML = '<span class="mdc-spin" aria-hidden="true"></span>' + (qual === 'processo' ? 'Ligando o monitoramento…' : 'Assinando a vigilância…');
        var sel = corpo.querySelector('[data-destino]');
        if (sel) sel.disabled = true;

        function destravar() {
            botaoEl.disabled = false;
            botaoEl.removeAttribute('aria-busy');
            botaoEl.innerHTML = rotuloOriginal;
            if (sel) sel.disabled = false;
        }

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
                    ? 'Monitoramento ligado. <a href="/app/processos/' + encodeURIComponent(r.json.processo_id) + '" data-link data-fechar class="mdc-link">Abrir o processo</a>'
                    : 'Vigilância assinada. A primeira verificação já foi agendada.', 'green');
                if (typeof window.showToast === 'function') {
                    window.showToast(qual === 'processo' ? 'Processo em monitoramento.' : 'Vigilância assinada.', 'success');
                }
                return;
            }

            destravar();
            var msg = (r.json && (r.json.erro || r.json.message)) || 'Não foi possível concluir. Tente de novo.';
            retorno(corpo, qual, esc(msg), 'red');
        }).catch(function () {
            destravar();
            retorno(corpo, qual, 'Falha de conexão. Tente de novo.', 'red');
        });
    }

    window.monitorarDoCard = function (botaoCard) {
        var numero = botaoCard.getAttribute('data-numero') || '';
        var resultadoId = botaoCard.getAttribute('data-resultado-id');
        // `processo`: a linha pediu o monitoramento DAQUELE processo; `vigilancia`: o atalho da lista
        // pediu a vigilância da parte. Cada botão abre só a sua oferta — o nome do botão é a promessa.
        var foco = botaoCard.getAttribute('data-foco') === 'vigilancia' ? 'vigilancia' : 'processo';
        var painel = foco === 'processo'
            ? abrir('Cotar monitoramento processual', botaoCard.getAttribute('data-numero-formatado') || numero, true)
            : abrir('Cotar monitoramento de partes', 'Processos novos deste CPF/CNPJ', false);
        var corpo = painel.querySelector('[data-corpo]');
        var rodape = painel.querySelector('[data-rodape]');

        function falha(msg) {
            corpo.removeAttribute('aria-busy');
            corpo.innerHTML = status('alerta', 'Não deu para verificar') + secao('', '<p class="mdc-texto">' + esc(msg) + '</p>');
            rodape.innerHTML = '<button type="button" data-fechar class="mdc-btn mdc-secundario">Fechar</button>';
        }

        // Prévia que demora (cobertura de tribunal lenta): avisa que segue calculando, sem prometer prazo.
        var lento = setTimeout(function () {
            var t = painel.querySelector('[data-carregando-texto]');
            if (t) t.textContent = 'Ainda calculando — alguns tribunais demoram a responder…';
        }, 6000);

        postar('/app/processos/opcoes-do-card', {
            numero: foco === 'processo' ? numero : (numero || null),
            resultado_id: resultadoId ? Number(resultadoId) : null,
        }).then(function (r) {
            clearTimeout(lento);
            if (!document.getElementById(ID)) return;

            if (!r.ok) {
                falha((r.json && r.json.erro) || 'Não foi possível verificar agora.');
                return;
            }

            var d = r.json;
            try {
                d.campos_linha = JSON.parse(botaoCard.getAttribute('data-campos') || '[]');
            } catch (_) {
                d.campos_linha = [];
            }
            var bloco = foco === 'processo' ? blocoProcesso(d) : blocoVigilancia(d);
            corpo.removeAttribute('aria-busy');
            corpo.innerHTML = bloco.corpo;
            rodape.innerHTML = bloco.rodape || '';

            var sel = painel.querySelector('[data-destino]');
            if (sel) {
                sel.addEventListener('change', function () { atualizarDestino(painel, d); });
                atualizarDestino(painel, d);
            }

            painel.querySelectorAll('[data-acao]').forEach(function (el) {
                el.addEventListener('click', function () {
                    confirmar(painel, d, el.getAttribute('data-acao'), el);
                });
            });
        }).catch(function () {
            clearTimeout(lento);
            if (document.getElementById(ID)) falha('Falha de conexão. Tente de novo.');
        });
    };
})();
