{{-- ═══ Confirmação de exclusão de uma importação EFD ═══
     PARTIAL porque duas telas pedem a mesma decisão: o histórico (`importacao/historico`) e o
     detalhe (`importacao/efd-detalhes`). O bloco estava duplicado byte a byte nas duas — markup e
     script — e é o tipo de cópia que só se descobre desalinhada depois que alguém mexe numa delas.

     Chrome canônico (`x-modal-painel`): faixa navy, folha no celular, rodapé fixo. O fundo NÃO
     fecha e o peso visual fica em MANTER: apagar importação leva junto participantes e notas, e
     não há desfazer. --}}
<x-modal-painel id="modal-excluir-importacao" titulo="Excluir importação" largura="28rem"
                :fundo="false" fechar-id="excluir-cancelar" :esc-externo="true">
    <x-slot:subtitulo><span id="excluir-arquivo"></span></x-slot:subtitulo>

    <div class="text-sm text-gray-700">
        <p class="mb-3">Esta ação é <strong>irreversível</strong>. Serão apagados:</p>
        <ul id="excluir-impacto" class="mb-4 space-y-1 text-xs text-gray-600"></ul>
        <label class="flex items-start gap-2 rounded border border-gray-200 p-3">
            <input type="checkbox" id="excluir-participantes" class="mt-0.5">
            <span class="text-xs text-gray-700">
                Também excluir os participantes desta importação
                <span id="excluir-part-detalhe" class="block text-gray-500"></span>
            </span>
        </label>
    </div>

    <x-slot:rodape>
        <div class="flex items-center gap-2">
            <x-botao-modal variante="perigo-saida" id="excluir-confirmar">Excluir definitivamente</x-botao-modal>
            <x-botao-modal id="excluir-cancelar-rodape">Manter importação</x-botao-modal>
        </div>
    </x-slot:rodape>
</x-modal-painel>

<script>
(function () {
    if (window._excluirImportacaoInit) return;
    window._excluirImportacaoInit = true;

    var modal = document.getElementById('modal-excluir-importacao');
    if (!modal) return;
    var elArquivo = document.getElementById('excluir-arquivo');
    var elImpacto = document.getElementById('excluir-impacto');
    var elPartDet = document.getElementById('excluir-part-detalhe');
    var chkPart = document.getElementById('excluir-participantes');
    var btnConfirmar = document.getElementById('excluir-confirmar');
    // Duas saídas para o mesmo fecha: o X da faixa e o botão do rodapé.
    var botoesCancelar = ['excluir-cancelar', 'excluir-cancelar-rodape']
        .map(function (id) { return document.getElementById(id); })
        .filter(Boolean);
    var atual = { id: null, redirect: null, trigger: null };

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }
    // Abrir/fechar passam pelo componente: ele trava o scroll do corpo e centraliza sobre a área
    // de conteúdo (a sidebar desloca o centro da janela em 256px no desktop).
    function abrir() { window.modalPainel('modal-excluir-importacao', true); }
    function fechar() { window.modalPainel('modal-excluir-importacao', false); }

    function onClickExcluir(btn) {
        atual.id = btn.getAttribute('data-excluir-importacao');
        atual.redirect = btn.getAttribute('data-redirect');
        atual.trigger = btn;
        chkPart.checked = false;
        elArquivo.textContent = btn.getAttribute('data-filename') || '';
        elImpacto.innerHTML = '<li>Carregando prévia…</li>';
        elPartDet.textContent = '';
        abrir();

        fetch('/app/importacao/efd/' + atual.id + '/preview-exclusao', {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            elImpacto.innerHTML =
                '<li>' + d.notas + ' notas e ' + d.itens + ' itens</li>' +
                '<li>' + d.catalogo + ' itens de catálogo</li>' +
                '<li>' + d.apuracoes + ' apurações · ' + d.retencoes + ' retenções · ' + d.divergencias + ' divergências</li>';
            var p = d.participantes || {};
            elPartDet.textContent = (p.orfaos || 0) + ' órfãos serão excluídos · ' + (p.compartilhados || 0) + ' compartilhados serão preservados';
        })
        .catch(function () { elImpacto.innerHTML = '<li style="color:var(--ui-tint-red-text)">Falha ao carregar prévia.</li>'; });
    }

    function confirmar() {
        if (!atual.id) return;
        btnConfirmar.disabled = true;
        btnConfirmar.textContent = 'Excluindo…';
        fetch('/app/importacao/efd/' + atual.id, {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf(),
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ excluir_participantes: chkPart.checked })
        })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
        .then(function (res) {
            btnConfirmar.disabled = false;
            btnConfirmar.textContent = 'Excluir definitivamente';
            if (!res.ok || !res.j.success) {
                elImpacto.innerHTML = '<li style="color:var(--ui-tint-red-text)">' + (res.j.error || 'Falha ao excluir.') + '</li>';
                return;
            }
            fechar();
            if (atual.redirect) {
                window.location.href = atual.redirect;
            } else if (atual.trigger) {
                var row = atual.trigger.closest('tr, [data-importacao-card]');
                if (row) row.remove();
            }
        })
        .catch(function () {
            btnConfirmar.disabled = false;
            btnConfirmar.textContent = 'Excluir definitivamente';
            elImpacto.innerHTML = '<li style="color:var(--ui-tint-red-text)">Erro de rede ao excluir.</li>';
        });
    }

    function handler(e) {
        var btn = e.target.closest('[data-excluir-importacao]');
        if (btn && !btn.disabled) { e.preventDefault(); onClickExcluir(btn); }
    }
    document.addEventListener('click', handler);
    botoesCancelar.forEach(function (b) { b.addEventListener('click', fechar); });
    btnConfirmar.addEventListener('click', confirmar);

    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.excluirImportacao = function () {
        document.removeEventListener('click', handler);
        window._excluirImportacaoInit = false;
    };
})();
</script>
