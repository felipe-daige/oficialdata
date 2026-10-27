/**
 * Campo automático na home e busca única no acervo: reconhece e formata sem truncar, abrindo
 * a revisão CNJ ou CPF/CNPJ já preenchida. Reutiliza os mesmos fluxos de cadastro/cobrança de
 * processos.js; OAB segue para o acompanhamento existente em /app/oab, sob o gate atual.
 *
 * Spec: docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §Busca única.
 * Os botões antigos (`btn-novo-processo`, `btn-buscar-documento`) continuam no DOM, ocultos: é por
 * eles que o `processos.js` liga os dois modais, e clicá-los reaproveita a abertura inteira.
 */
(function () {
    var UFS = ['AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE',
        'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO'];

    /**
     * @returns {{tipo: 'cnj'|'cpf'|'cnpj'|'oab'|'proad', valor: string, rotulo: string, uf?: string, numero?: string}|null}
     */
    function reconhecer(bruto) {
        var texto = String(bruto || '').trim().toUpperCase();
        if (!texto) return null;

        // OAB: letras de UF + número (a mesma leitura do `App\Support\Oab`).
        var oab = texto.replace(/[\s.\/\-]+/g, '').replace(/^OAB/, '');
        var m = oab.match(/^([A-Z]{2})(\d{1,7})$/) || oab.match(/^(\d{1,7})([A-Z]{2})$/);
        if (m) {
            var uf = /^\d/.test(m[1]) ? m[2] : m[1];
            var numero = (/^\d/.test(m[1]) ? m[1] : m[2]).replace(/^0+/, '');
            if (numero && UFS.indexOf(uf) !== -1) {
                return { tipo: 'oab', valor: uf + numero, uf: uf, numero: numero, rotulo: 'OAB ' + uf + ' ' + numero };
            }
            return null;
        }

        var digitos = texto.replace(/\D/g, '');
        var alfa = texto.replace(/[^0-9A-Z]/g, '');
        if (digitos.length === 20 && alfa === digitos) {
            return { tipo: 'cnj', valor: digitos, rotulo: 'Número do processo (CNJ)' };
        }
        // PROAD (processo administrativo do TJGO): 15 dígitos SEM pontuação. Com a máscara do CNJ,
        // 15 dígitos são um CNJ ainda incompleto. Consulta grátis: /app/processos/proad-tjgo.
        if (/^\d{15}$/.test(texto)) {
            return { tipo: 'proad', valor: texto, rotulo: 'Processo administrativo do TJGO (PROAD)' };
        }
        if (digitos.length === 11 && alfa === digitos) {
            return { tipo: 'cpf', valor: digitos, rotulo: 'CPF' };
        }
        // CNPJ numérico ou alfanumérico (IN RFB 2.229/2024): 14 posições, DV sempre numérico.
        if (alfa.length === 14 && /\d{2}$/.test(alfa)) {
            return { tipo: 'cnpj', valor: alfa, rotulo: 'CNPJ' };
        }
        return null;
    }

    function $(id) { return document.getElementById(id); }

    /** Formata sem truncar e sem impor CPF/CNPJ a um CNJ ainda incompleto. */
    function formatar(bruto) {
        var texto = String(bruto || '');
        var reconhecido = reconhecer(texto);
        var limpo = texto.trim().toUpperCase().replace(/[^0-9A-Z]/g, '');
        if (reconhecido?.tipo === 'oab') {
            var oab = limpo.replace(/^OAB/, '');
            var m = oab.match(/^([A-Z]{2})(\d{1,7})$/) || oab.match(/^(\d{1,7})([A-Z]{2})$/);
            return /^\d/.test(m[1]) ? m[1] + '/' + m[2] : m[1] + ' ' + m[2];
        }
        if (reconhecido?.tipo === 'cpf') return limpo.replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/, '$1.$2.$3-$4');
        if (reconhecido?.tipo === 'cnpj') return limpo.replace(/^(.{2})(.{3})(.{3})(.{4})(.{2})$/, '$1.$2.$3/$4-$5');
        // 15 dígitos puros ficam sem máscara: podem ser um número PROAD. O CNJ ganha a máscara a
        // partir do 16º dígito.
        if (/^\d{16,20}$/.test(limpo)) {
            var grupos = [[0, 7, ''], [7, 9, '-'], [9, 13, '.'], [13, 14, '.'], [14, 16, '.'], [16, 20, '.']];
            return grupos.map(function (g) { var trecho = limpo.slice(g[0], g[1]); return trecho ? g[2] + trecho : ''; }).join('');
        }
        // 15 dígitos vindos da máscara de CNPJ (digitação passa por ela aos 14) voltam a ser
        // dígitos puros: podem ser PROAD. Máscara de CNJ (7 dígitos + hífen) fica como está.
        if (/^\d{15}$/.test(limpo) && /^[\d.\-/\s]+$/.test(texto) && !/^\d{7}-/.test(texto.trim())) return limpo;
        // 12/13 posições podem ser continuação de CPF/CNPJ ou CNJ: conservar os caracteres.
        if (/^[\d.\-/\s]+$/.test(texto) && /^\d{1,14}$/.test(limpo)) return limpo;
        return texto;
    }

    function posicaoDepoisDe(texto, quantidade) {
        if (quantidade <= 0) return 0;
        for (var i = 0, vistos = 0; i < texto.length; i++) {
            if (/[0-9A-Za-z]/.test(texto[i]) && ++vistos === quantidade) return i + 1;
        }
        return texto.length;
    }

    function painel(id, abrir) {
        if (typeof window.modalPainel === 'function') window.modalPainel(id, abrir);
    }

    /** Abre o modal de sempre (pelo botão oculto) e entrega o valor já digitado. */
    function seguirPara(botao, campoId, valor) {
        painel('modal-buscar-processos', false);
        var b = $(botao);
        if (!b) return;
        b.click();
        var campo = $(campoId);
        if (!campo) return;
        campo.value = valor;
        campo.dispatchEvent(new Event('input'));
        if (campo.focus) campo.focus();
    }

    function acompanharOab(r, botao) {
        botao.disabled = true;
        var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        fetch('/app/oab', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ oab: r.valor }),
        }).then(function (resp) { return resp.json(); }).then(function (j) {
            if (!j || !j.ok) throw new Error((j && j.erro) || 'falha');
            painel('modal-buscar-processos', false);
            // Chega à tela com o modal "Estados e tribunais" desta OAB já aberto.
            if (typeof window.navigateTo === 'function') window.navigateTo('/app/oab?estados=' + j.id);
        }).catch(function () {
            botao.disabled = false;
            var aviso = $('reconhecido-buscar-processos');
            if (aviso) aviso.textContent = 'Não foi possível começar a acompanhar esta OAB. Tente de novo.';
        });
    }

    function iniciarBuscaProcessos() {
        var abrir = $('btn-buscar-processos');
        var campo = $('input-buscar-processos');
        var aviso = $('reconhecido-buscar-processos');
        var continuar = $('btn-continuar-buscar-processos');
        var blocoOab = $('bloco-oab-buscar-processos');
        if (!campo || !continuar || campo.__buscaProcessosBound) return;
        campo.__buscaProcessosBound = true;
        campo.dataset.buscaBound = '1';

        var atual = null;
        var compondo = false;

        function atualizar() {
            if (compondo) return;
            var anterior = campo.value;
            var inicio = campo.selectionStart ?? anterior.length;
            var fim = campo.selectionEnd ?? inicio;
            var antesInicio = (anterior.slice(0, inicio).match(/[0-9A-Za-z]/g) || []).length;
            var antesFim = (anterior.slice(0, fim).match(/[0-9A-Za-z]/g) || []).length;
            var formatado = formatar(anterior);
            if (formatado !== anterior) {
                campo.value = formatado;
                if (campo.setSelectionRange) campo.setSelectionRange(posicaoDepoisDe(formatado, antesInicio), posicaoDepoisDe(formatado, antesFim));
            }
            atual = reconhecer(campo.value);
            campo.dataset.tipoReconhecido = atual?.tipo || '';
            var indisponivel = atual && (atual.tipo === 'cpf' || atual.tipo === 'cnpj') && !$('btn-buscar-documento');
            // Monitoramento por OAB em janela fechada (`App\Support\MonitoramentoOab`): reconhece, avisa, não segue.
            var modal = $('modal-buscar-processos') || document.querySelector('.processos-busca');
            var oabFechada = atual && atual.tipo === 'oab' && !(modal && modal.dataset && modal.dataset.oabLiberado === '1');
            continuar.disabled = !atual || !!indisponivel || !!oabFechada;
            // Rótulo padrão vem da tela (`data-rotulo`): o acervo diz "Buscar"; o painel, "Continuar".
            continuar.textContent = atual && atual.tipo === 'oab' ? 'Acompanhar OAB'
                : atual && atual.tipo === 'proad' ? 'Consultar PROAD'
                    : (continuar.dataset && continuar.dataset.rotulo) || 'Continuar';
            if (blocoOab) blocoOab.hidden = !(atual && atual.tipo === 'oab') || !!oabFechada;
            if (aviso) {
                aviso.textContent = !campo.value.trim() ? ((aviso.dataset && aviso.dataset.vazio) || 'Identificamos o tipo de busca automaticamente.')
                    : indisponivel ? 'A busca por CPF/CNPJ não está disponível agora.'
                        : oabFechada ? 'Reconhecido: ' + atual.rotulo + '. O monitoramento por OAB chega em breve.'
                        : atual ? 'Reconhecido: ' + atual.rotulo
                            : 'Não reconhecido. Use o número do processo, um CPF/CNPJ, a OAB com a UF ou um número PROAD.';
            }
        }

        if (abrir) abrir.addEventListener('click', function () {
            campo.value = '';
            atualizar();
            painel('modal-buscar-processos', true);
            if (campo.focus) campo.focus();
        });
        campo.addEventListener('input', atualizar);
        // Lista colada: o <input> de texto apaga as quebras de linha e os números viravam uma
        // sequência de dígitos. Com 2+ números, entrega o texto ORIGINAL ao drawer do lote; com
        // um só, segue o fluxo de hoje.
        campo.addEventListener('paste', function (e) {
            var texto = e && e.clipboardData && e.clipboardData.getData ? e.clipboardData.getData('text') : '';
            if (!texto || !window.LoteCnj || window.LoteCnj.contar(texto) < 2) return;
            e.preventDefault();
            painel('modal-buscar-processos', false);
            window.LoteCnj.abrir(texto);
        });
        campo.addEventListener('compositionstart', function () { compondo = true; continuar.disabled = true; });
        campo.addEventListener('compositionend', function () { compondo = false; atualizar(); });
        campo.addEventListener('keydown', function (e) {
            if (compondo || e.isComposing) return;
            var pos = campo.selectionStart;
            if (e.key === 'Backspace' && !e.ctrlKey && !e.metaKey && pos > 0 && pos === campo.selectionEnd && /[.\-/\s]/.test(campo.value[pos - 1])) {
                var alvo = pos;
                while (alvo > 0 && !/[0-9A-Za-z]/.test(campo.value[alvo - 1])) alvo--;
                if (alvo > 0) {
                    e.preventDefault();
                    campo.value = campo.value.slice(0, alvo - 1) + campo.value.slice(pos);
                    campo.setSelectionRange(alvo - 1, alvo - 1);
                    atualizar();
                }
            }
            if (e.key === 'Enter' && !continuar.disabled) { e.preventDefault(); continuar.click(); }
        });
        continuar.addEventListener('click', function () {
            if (!atual || compondo || continuar.disabled) return;
            if (atual.tipo === 'cnj') return seguirPara('btn-novo-processo', 'input-numero-processo', campo.value.trim());
            if (atual.tipo === 'cpf' || atual.tipo === 'cnpj') return seguirPara('btn-buscar-documento', 'input-documento-busca', campo.value.trim());
            if (atual.tipo === 'oab') return acompanharOab(atual, continuar);
            if (atual.tipo === 'proad' && typeof window.navigateTo === 'function') {
                return window.navigateTo('/app/processos/proad-tjgo?numero_proad=' + encodeURIComponent(atual.valor));
            }
        });
        atualizar();
    }

    window.BuscaProcessos = { reconhecer: reconhecer, formatar: formatar };
    window.iniciarBuscaProcessos = iniciarBuscaProcessos;
    document.addEventListener('spa:navegou', iniciarBuscaProcessos);
    iniciarBuscaProcessos();
})();
