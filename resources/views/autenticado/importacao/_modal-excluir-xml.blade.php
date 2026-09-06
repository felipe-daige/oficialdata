{{-- Modal de exclusão de importação XML (espelha o do EFD). Acionado por qualquer
     botão com data-excluir-xml="{id}" [data-filename] [data-redirect]. Reutilizável em
     xml-detalhes e no histórico. --}}
{{-- Mesmo esqueleto do modal de exclusão do EFD (`_modal-excluir-importacao`): faixa navy, folha
     no celular, fundo que não fecha e o peso visual em MANTER. --}}
<x-modal-painel id="modal-excluir-xml" titulo="Excluir importação XML" largura="28rem"
                :fundo="false" fechar-id="excluir-xml-cancelar" :esc-externo="true">
    <x-slot:subtitulo><span id="excluir-xml-arquivo"></span></x-slot:subtitulo>

    <div class="text-sm text-gray-700">
        <p class="mb-3">Esta ação é <strong>irreversível</strong>. Serão apagados:</p>
        <ul id="excluir-xml-impacto" class="mb-4 space-y-1 text-sm text-gray-600"></ul>
        <label class="flex items-start gap-2 rounded border border-gray-200 p-3">
            <input type="checkbox" id="excluir-xml-participantes" class="mt-0.5">
            <span class="text-sm text-gray-700">
                Também excluir os participantes desta importação
                <span id="excluir-xml-part-detalhe" class="block text-gray-500"></span>
            </span>
        </label>
    </div>

    <x-slot:rodape>
        <div class="flex items-center gap-2">
            <x-botao-modal variante="perigo-saida" id="excluir-xml-confirmar">Excluir definitivamente</x-botao-modal>
            <x-botao-modal id="excluir-xml-cancelar-rodape">Manter importação</x-botao-modal>
        </div>
    </x-slot:rodape>
</x-modal-painel>

<script>
(function () {
    if (window._excluirImportacaoXmlInit) return;
    window._excluirImportacaoXmlInit = true;

    var modal = document.getElementById('modal-excluir-xml');
    if (!modal) return;
    var elArquivo = document.getElementById('excluir-xml-arquivo');
    var elImpacto = document.getElementById('excluir-xml-impacto');
    var elPartDet = document.getElementById('excluir-xml-part-detalhe');
    var chkPart = document.getElementById('excluir-xml-participantes');
    var btnConfirmar = document.getElementById('excluir-xml-confirmar');
    // Duas saídas para o mesmo fecha: o X da faixa e o botão do rodapé.
    var botoesCancelar = ['excluir-xml-cancelar', 'excluir-xml-cancelar-rodape']
        .map(function (id) { return document.getElementById(id); })
        .filter(Boolean);
    var atual = { id: null, redirect: null, trigger: null };

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }
    function abrir() { window.modalPainel('modal-excluir-xml', true); }
    function fechar() { window.modalPainel('modal-excluir-xml', false); }

    function onClickExcluir(btn) {
        atual.id = btn.getAttribute('data-excluir-xml');
        atual.redirect = btn.getAttribute('data-redirect');
        atual.trigger = btn;
        chkPart.checked = false;
        elArquivo.textContent = btn.getAttribute('data-filename') || '';
        elImpacto.innerHTML = '<li>Carregando prévia…</li>';
        elPartDet.textContent = '';
        abrir();

        fetch('/app/importacao/xml/' + atual.id + '/preview-exclusao', {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            elImpacto.innerHTML = '<li>' + d.notas + ' notas e ' + d.itens + ' itens</li>';
            var p = d.participantes || {};
            elPartDet.textContent = (p.orfaos || 0) + ' órfãos serão excluídos · ' + (p.compartilhados || 0) + ' compartilhados serão preservados';
        })
        .catch(function () { elImpacto.innerHTML = '<li style="color:var(--ui-tint-red-text)">Falha ao carregar prévia.</li>'; });
    }

    function confirmar() {
        if (!atual.id) return;
        btnConfirmar.disabled = true;
        btnConfirmar.textContent = 'Excluindo…';
        fetch('/app/importacao/xml/' + atual.id, {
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
        var btn = e.target.closest('[data-excluir-xml]');
        if (btn && !btn.disabled) { e.preventDefault(); onClickExcluir(btn); }
    }
    document.addEventListener('click', handler);
    botoesCancelar.forEach(function (b) { b.addEventListener('click', fechar); });
    btnConfirmar.addEventListener('click', confirmar);

    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.excluirImportacaoXml = function () {
        document.removeEventListener('click', handler);
        window._excluirImportacaoXmlInit = false;
    };
})();
</script>
