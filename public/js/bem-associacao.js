/**
 * Associação manual de placa a um alvo, e o desfazer dela.
 *
 * Parceiro de `resources/views/autenticado/bens/_associar-placa.blade.php` e do trecho de
 * `alvo.blade.php` que imprime a nota em cada linha declarada.
 *
 * 🔴 **Delegação no `document`, nunca listener por elemento.** O SPA troca só o `#app`: qualquer
 * listener anexado no load morreria na primeira navegação, e a tela ficaria com botões que não
 * fazem nada — a pior falha possível aqui, porque o usuário acha que gravou.
 *
 * Não cobra e não consulta origem: os dois endpoints gravam (e apagam) um fato do usuário.
 */
(function () {
    'use strict';

    if (window.__bemAssociacaoLigado) return;
    window.__bemAssociacaoLigado = true;

    function token() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }

    /** `hidden`, nunca `style.display`: `.flex` do Tailwind v4 vence `[hidden]` sem o `!important`
     *  do reset, e o formulário reapareceria sozinho. */
    function mostrarForm(box, aberto) {
        var form = box.querySelector('[data-associacao-form]');
        var vista = box.querySelector('[data-associacao-vista]');
        if (!form || !vista) return;
        form.hidden = !aberto;
        if (aberto) {
            var placa = form.querySelector('[data-associacao-placa]');
            if (placa && placa.focus) placa.focus();
        }
    }

    function erro(box, mensagem) {
        var el = box.querySelector('[data-associacao-erro]');
        if (!el) return;
        el.textContent = mensagem || '';
        el.hidden = !mensagem;
    }

    function salvar(box) {
        var placa = box.querySelector('[data-associacao-placa]');
        var vinculo = box.querySelector('[data-associacao-vinculo]');
        var nota = box.querySelector('[data-associacao-nota]');
        var botao = box.querySelector('[data-associacao-salvar]');
        if (!placa || !vinculo || !nota) return;

        var valorPlaca = (placa.value || '').trim();
        var valorNota = (nota.value || '').trim();

        // Mensagem local só para o que é OBVIAMENTE vazio; a regra de verdade é o `validate()` do
        // servidor, e é a resposta dele que a tela mostra quando a placa não presta.
        if (!valorPlaca) return erro(box, 'Informe a placa.');
        if (valorNota.length < 3) return erro(box, 'Escreva por que você está associando.');

        erro(box, '');
        if (botao) botao.disabled = true;

        fetch(box.getAttribute('data-url'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': token(),
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                alvo_tipo: box.getAttribute('data-alvo-tipo'),
                alvo_id: box.getAttribute('data-alvo-id'),
                placa: valorPlaca,
                vinculo: vinculo.value,
                nota: valorNota
            })
        }).then(function (r) {
            return r.json().then(function (corpo) { return { ok: r.ok, corpo: corpo }; });
        }).then(function (res) {
            if (botao) botao.disabled = false;

            if (!res.ok) {
                var msg = res.corpo && (res.corpo.erro || res.corpo.message);
                return erro(box, msg || 'Não foi possível associar.');
            }

            // Recarrega em vez de montar o card aqui: a lista é AGRUPADA por tipo/vínculo no
            // Blade, e remontar no cliente duplicaria essa lógica — duas regras de agrupamento
            // divergem no primeiro caso de borda.
            window.location.reload();
        }).catch(function () {
            if (botao) botao.disabled = false;
            erro(box, 'Falha de rede.');
        });
    }

    function desassociar(botao) {
        if (botao.disabled) return;
        botao.disabled = true;

        fetch(botao.getAttribute('data-url'), {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': token(),
                'X-Requested-With': 'XMLHttpRequest'
            }
        }).then(function (r) {
            botao.disabled = false;
            if (r.ok) window.location.reload();
        }).catch(function () {
            botao.disabled = false;
        });
    }

    document.addEventListener('click', function (ev) {
        var alvo = ev.target;
        if (!alvo || !alvo.closest) return;

        var desfazer = alvo.closest('[data-associacao-desfazer]');
        if (desfazer) {
            ev.preventDefault();
            return desassociar(desfazer);
        }

        var box = alvo.closest('[data-associacao]');
        if (!box) return;

        if (alvo.closest('[data-associacao-abrir]')) {
            ev.preventDefault();
            return mostrarForm(box, true);
        }

        if (alvo.closest('[data-associacao-cancelar]')) {
            ev.preventDefault();
            erro(box, '');
            return mostrarForm(box, false);
        }

        if (alvo.closest('[data-associacao-salvar]')) {
            ev.preventDefault();
            return salvar(box);
        }
    });

    // Enter no campo de texto salva: quem digita placa e motivo não tira a mão do teclado.
    document.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Enter') return;

        var alvo = ev.target;
        if (!alvo || !alvo.closest) return;
        if (!alvo.matches('[data-associacao-placa], [data-associacao-nota]')) return;

        var box = alvo.closest('[data-associacao]');
        if (!box) return;

        ev.preventDefault();
        salvar(box);
    });
})();
