/**
 * Botão único "Buscar processos" — um campo que reconhece o que foi digitado e segue para o fluxo
 * que já existe. Não é um segundo caminho de cobrança: número CNJ e CPF/CNPJ abrem os MESMOS modais
 * de sempre (`processos.js`), só que já preenchidos; OAB leva ao monitoramento por OAB (`/app/oab`).
 *
 * Spec: docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §Busca única.
 * Os botões antigos (`btn-novo-processo`, `btn-buscar-documento`) continuam no DOM, ocultos: é por
 * eles que o `processos.js` liga os dois modais, e clicá-los reaproveita a abertura inteira.
 */
(function () {
    var UFS = ['AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE',
        'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO'];

    /**
     * @returns {{tipo: 'cnj'|'cpf'|'cnpj'|'oab', valor: string, rotulo: string, uf?: string, numero?: string}|null}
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

        function atualizar() {
            atual = reconhecer(campo.value);
            var indisponivel = atual && (atual.tipo === 'cpf' || atual.tipo === 'cnpj') && !$('btn-buscar-documento');
            // Monitoramento por OAB em janela fechada (`App\Support\MonitoramentoOab`): reconhece, avisa, não segue.
            var modal = $('modal-buscar-processos') || document.querySelector('.processos-busca');
            var oabFechada = atual && atual.tipo === 'oab' && !(modal && modal.dataset && modal.dataset.oabLiberado === '1');
            continuar.disabled = !atual || !!indisponivel || !!oabFechada;
            continuar.textContent = atual && atual.tipo === 'oab' ? 'Acompanhar OAB' : 'Continuar';
            if (blocoOab) blocoOab.hidden = !(atual && atual.tipo === 'oab') || !!oabFechada;
            if (aviso) {
                aviso.textContent = !campo.value.trim() ? 'Identificamos o tipo de busca automaticamente.'
                    : indisponivel ? 'A busca por CPF/CNPJ não está disponível agora.'
                        : oabFechada ? 'Reconhecido: ' + atual.rotulo + '. O monitoramento por OAB chega em breve.'
                        : atual ? 'Reconhecido: ' + atual.rotulo
                            : 'Não reconhecido. Use o número do processo, um CPF/CNPJ ou a OAB com a UF.';
            }
        }

        if (abrir) abrir.addEventListener('click', function () {
            campo.value = '';
            atualizar();
            painel('modal-buscar-processos', true);
            if (campo.focus) campo.focus();
        });
        campo.addEventListener('input', atualizar);
        campo.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !continuar.disabled) { e.preventDefault(); continuar.click(); }
        });
        continuar.addEventListener('click', function () {
            if (!atual) return;
            if (atual.tipo === 'cnj') return seguirPara('btn-novo-processo', 'input-numero-processo', campo.value.trim());
            if (atual.tipo === 'cpf' || atual.tipo === 'cnpj') return seguirPara('btn-buscar-documento', 'input-documento-busca', campo.value.trim());
            if (atual.tipo === 'oab') return acompanharOab(atual, continuar);
        });
        atualizar();
    }

    window.BuscaProcessos = { reconhecer: reconhecer };
    window.iniciarBuscaProcessos = iniciarBuscaProcessos;
    iniciarBuscaProcessos();
})();
