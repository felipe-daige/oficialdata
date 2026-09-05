/**
 * Zona e domínio de um imóvel, declarados por quem leu a matrícula.
 *
 * Parceiro de `resources/views/autenticado/bens/_classificacao.blade.php`, e vale para as DUAS
 * telas que mostram bem: o dossiê `/app/bens/{tipo}/{id}` e o drawer do nó do canvas de
 * investigação. Por isso mora no layout e não numa view — o canvas injeta o parcial dentro de um
 * drawer criado por JS, e um handler preso ao carregamento de página não o alcançaria.
 *
 * 🔴 **Delegação no `document`, nunca listener por elemento.** O SPA troca só o `#app` e o drawer
 * do canvas se redesenha a cada nó aberto: qualquer listener anexado no load morreria na primeira
 * navegação, e a tela ficaria com botões que não fazem nada — a pior falha possível aqui, porque o
 * usuário acha que gravou.
 *
 * Não cobra e não consulta origem: o POST grava um fato do usuário
 * (`BuscaBensController::classificarBem`).
 */
(function () {
    'use strict';

    if (window.__bemClassificacaoLigado) return;
    window.__bemClassificacaoLigado = true;

    // Espelho do vocabulário de `App\Support\Bem`. Duas entradas cada, e o servidor recusa
    // qualquer valor fora da lista — o `in:` do `validate()` é a trava; isto aqui é só o rótulo.
    var ZONAS = { urbana: 'Zona urbana', rural: 'Zona rural' };
    var DOMINIOS = { particular: 'Domínio particular', uniao: 'Terreno da União' };

    function raiz(el) {
        return el ? el.closest('[data-classificacao]') : null;
    }

    function token() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }

    /** `hidden`, nunca `style.display`: `.flex` do Tailwind v4 vence `[hidden]` sem o `!important`
     *  do reset, e o formulário reapareceria sozinho. */
    function mostrarForm(box, aberto) {
        var form = box.querySelector('[data-classificacao-form]');
        var vista = box.querySelector('[data-classificacao-vista]');
        if (!form || !vista) return;
        form.hidden = !aberto;
        if (aberto) {
            var zona = form.querySelector('[data-classificacao-zona]');
            if (zona && zona.focus) zona.focus();
        }
    }

    function erro(box, mensagem) {
        var alvo = box.querySelector('[data-classificacao-erro]');
        if (!alvo) return;
        alvo.textContent = mensagem || '';
        alvo.hidden = !mensagem;
    }

    document.addEventListener('click', function (ev) {
        var abrir = ev.target.closest ? ev.target.closest('[data-classificacao-abrir]') : null;
        if (abrir) {
            ev.preventDefault();
            mostrarForm(raiz(abrir), true);
            return;
        }

        var cancelar = ev.target.closest ? ev.target.closest('[data-classificacao-cancelar]') : null;
        if (cancelar) {
            ev.preventDefault();
            var boxC = raiz(cancelar);
            erro(boxC, '');
            mostrarForm(boxC, false);
            return;
        }

        var salvar = ev.target.closest ? ev.target.closest('[data-classificacao-salvar]') : null;
        if (!salvar) return;

        ev.preventDefault();
        var box = raiz(salvar);
        if (!box || salvar.disabled) return;

        var url = box.getAttribute('data-url');
        var zona = box.querySelector('[data-classificacao-zona]');
        var dominio = box.querySelector('[data-classificacao-dominio]');

        salvar.disabled = true;
        var rotuloAntes = salvar.textContent;
        salvar.textContent = 'Salvando…';
        erro(box, '');

        fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': token(),
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json'
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                zona: zona ? zona.value : '',
                dominio: dominio ? dominio.value : ''
            })
        })
            .then(function (r) {
                return r.json().then(function (j) { return { ok: r.ok, corpo: j }; });
            })
            .then(function (res) {
                if (!res.ok) {
                    erro(box, (res.corpo && res.corpo.erro) || 'Não foi possível salvar.');
                    return;
                }
                // 🔴 Repinta a partir do que o SERVIDOR devolveu, nunca do que o select mostra: a
                // precedência (declaração do usuário sobre inferência do INCRA) e o rótulo da
                // origem são resolvidos no `BemEncontrado::classificacao()`. Espelhar o formulário
                // aqui duplicaria essa regra em JavaScript, e as duas divergiriam.
                repintar(box, res.corpo.classificacao || {});
                mostrarForm(box, false);
                // `showToast` é o global de `toast.js` (função solta, não `window.toast`), e o
                // tipo é `success` — o dicionário de cores lá dentro não tem 'sucesso', e uma
                // chave errada monta `className` com "undefined".
                if (typeof showToast === 'function') showToast('Classificação do imóvel salva.', 'success');
            })
            .catch(function () {
                erro(box, 'Falha de rede. Tente de novo.');
            })
            .then(function () {
                salvar.disabled = false;
                salvar.textContent = rotuloAntes;
            });
    });

    /**
     * Markup do controle, para quem desenha em JavaScript (o drawer do canvas de investigação).
     *
     * 🔴 O parcial Blade `bens._classificacao` e esta função são os DOIS renderizadores do mesmo
     * controle — um para página de servidor, outro para tela que se monta no cliente. O que NÃO se
     * duplica é o comportamento: endpoint, precedência da origem e repintura vivem só aqui embaixo,
     * e os dois markups falam pelos mesmos `data-*`. Mexeu num, confira o outro.
     *
     * @param {{classificacao: object, classificacao_url: string}} bem nó `no.bem` do grafo
     */
    window.bemClassificacaoMarkup = function (bem) {
        var cls = (bem && bem.classificacao) || {};
        var url = (bem && bem.classificacao_url) || '';
        if (!url) return '';

        var temAlgo = !!(cls.zona || cls.dominio);
        var esc = function (t) {
            return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        };
        var opcoes = function (mapa, atual, vazio) {
            var html = '<option value="">' + esc(vazio) + '</option>';
            Object.keys(mapa).forEach(function (v) {
                html += '<option value="' + esc(v) + '"' + (atual === v ? ' selected' : '') + '>' + esc(mapa[v]) + '</option>';
            });
            return html;
        };

        var vista = '';
        if (temAlgo) {
            if (cls.zona_rotulo) {
                vista += '<span class="px-1.5 py-0.5 rounded text-[10px] font-semibold" style="background-color: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46">' + esc(cls.zona_rotulo) + '</span>';
            }
            if (cls.dominio_rotulo) {
                vista += '<span class="px-1.5 py-0.5 rounded text-[10px] font-semibold" style="background-color: #eff6ff; border: 1px solid #bfdbfe; color: #1e3a8a">' + esc(cls.dominio_rotulo) + '</span>';
            }
            if (cls.origem_rotulo) {
                vista += '<span class="text-[10px] text-gray-500">' + esc(cls.origem_rotulo) + '</span>';
            }
        } else {
            // Ausência DECLARADA: o registro de imóveis não publica zona, e calar aqui faria o
            // leitor assumir urbano — o defeito corrigido em 2026-08-29.
            vista += '<span class="text-[10px] text-gray-500">Zona não informada</span>';
        }

        return '<div class="bem-classificacao" data-classificacao data-url="' + esc(url) + '">'
            + '<div data-classificacao-vista class="flex flex-wrap items-center gap-1.5">' + vista
            + '<button type="button" data-classificacao-abrir class="text-[10px] text-blue-700 underline underline-offset-2 hover:text-blue-900 cursor-pointer">'
            + (temAlgo ? 'Alterar' : 'Classificar') + '</button></div>'
            + '<div data-classificacao-form hidden class="mt-1.5 rounded border border-gray-300 bg-gray-50 p-2">'
            + '<p class="text-[11px] text-gray-600 leading-snug">O que a matrícula diz sobre este imóvel? Fica gravado como informação sua — não vira resposta de origem oficial.</p>'
            + '<div class="mt-1.5 flex flex-wrap items-end gap-2">'
            + '<label class="flex flex-col gap-0.5"><span class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Zona</span>'
            + '<select data-classificacao-zona class="rounded border border-gray-300 bg-white px-2 text-[13px] text-gray-800" style="height:30px">'
            + opcoes(ZONAS, cls.zona, 'Não informada') + '</select></label>'
            + '<label class="flex flex-col gap-0.5"><span class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Domínio</span>'
            + '<select data-classificacao-dominio class="rounded border border-gray-300 bg-white px-2 text-[13px] text-gray-800" style="height:30px">'
            + opcoes(DOMINIOS, cls.dominio, 'Não informado') + '</select></label>'
            + '<button type="button" data-classificacao-salvar class="cursor-pointer rounded bg-blue-700 px-2.5 text-[12px] font-semibold text-white hover:bg-blue-800" style="height:30px">Salvar</button>'
            + '<button type="button" data-classificacao-cancelar class="cursor-pointer rounded border border-gray-300 bg-white px-2.5 text-[12px] text-gray-700 hover:bg-gray-100" style="height:30px">Cancelar</button>'
            + '<span data-classificacao-erro hidden class="text-[11px] font-semibold" style="color:#b91c1c"></span>'
            + '</div></div></div>';
    };

    function chip(texto, fundo, borda, cor) {
        var s = document.createElement('span');
        s.className = 'px-1.5 py-0.5 rounded text-[10px] font-semibold';
        s.setAttribute('style', 'background-color: ' + fundo + '; border: 1px solid ' + borda + '; color: ' + cor);
        s.textContent = texto;
        return s;
    }

    function repintar(box, cls) {
        var vista = box.querySelector('[data-classificacao-vista]');
        if (!vista) return;

        var botao = vista.querySelector('[data-classificacao-abrir]');
        while (vista.firstChild) vista.removeChild(vista.firstChild);

        var temAlgo = false;

        if (cls.zona_rotulo) {
            vista.appendChild(chip(cls.zona_rotulo, '#ecfdf5', '#a7f3d0', '#065f46'));
            temAlgo = true;
        }
        if (cls.dominio_rotulo) {
            vista.appendChild(chip(cls.dominio_rotulo, '#eff6ff', '#bfdbfe', '#1e3a8a'));
            temAlgo = true;
        }

        var nota = document.createElement('span');
        nota.className = 'text-[10px] text-gray-500';
        if (temAlgo) {
            nota.textContent = cls.origem_rotulo || '';
        } else {
            // Ausência DECLARADA. Sem esta frase o leitor volta a assumir urbano.
            nota.textContent = 'Zona não informada';
        }
        if (nota.textContent) vista.appendChild(nota);

        if (botao) {
            botao.textContent = temAlgo ? 'Alterar' : 'Classificar';
            vista.appendChild(botao);
        }
    }
})();
