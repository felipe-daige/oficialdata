{{-- Importação EFD - Detalhes --}}
@php
    [$badgeStyle, $badgeLabel] = match($importacao->status) {
        'concluido' => ['background-color: #047857', 'Concluído'],
        'processando' => ['background-color: #b45309', 'Processando'],
        'erro' => ['background-color: #dc2626', 'Erro'],
        default => ['background-color: #9ca3af', 'Pendente'],
    };

    $tipoStyle = str_contains(strtolower($importacao->tipo_efd ?? ''), 'pis')
        || $importacao->tipo_efd === 'efd-contrib'
        ? 'background-color: #0f766e'
        : 'background-color: #4338ca';

    $emProcessamento = in_array($importacao->status, ['processando', 'pendente'], true);
    $concluido = $importacao->status === 'concluido';

    $tipoEfdJs = (str_contains(strtolower($importacao->tipo_efd ?? ''), 'pis') || $importacao->tipo_efd === 'efd-contrib')
        ? 'contrib'
        : 'fiscal';
    $tabIdQuery = request()->query('tab_id', '');
@endphp

<div class="bg-gray-100 min-h-screen" id="efd-detalhes-container">
    {{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
         tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        @include('autenticado.importacao.efd-detalhes._header')
        @include('autenticado.importacao.efd-detalhes._info-card')

        @if($emProcessamento)
            <div id="efd-progresso-root"
                 class="mb-4"
                 data-tab-id="{{ $tabIdQuery }}"
                 data-tipo="{{ $tipoEfdJs }}"
                 data-importacao-id="{{ $importacao->id }}"
                 data-iniciado-em="{{ optional($importacao->created_at)->timestamp }}">

                <div id="efd-progresso-card" class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Andamento da Importação</span>
                        <span id="efd-progresso-percent" class="text-[10px] text-gray-500 font-mono">0%</span>
                    </div>
                    <div class="p-4">
                        <div class="w-full h-1.5 rounded-full overflow-hidden" style="background-color: var(--ui-surface-strong)">
                            <div id="efd-progresso-bar" class="h-full" style="background-color: #1f2937; width: 0%; transition: width 350ms ease-out"></div>
                        </div>
                        <p id="efd-progresso-etapa" class="text-xs text-gray-600 mt-3">Preparando importação...</p>
                        <p id="efd-progresso-meta" class="text-[11px] text-gray-500 mt-1 hidden"></p>
                        @include('autenticado.partials.progresso-tempo', [
                            'prefixo' => 'efd-progresso',
                            'dica' => 'processamos o arquivo SPED no servidor — pode levar alguns minutos.',
                        ])
                        <div id="efd-progresso-steps" class="mt-3 flex flex-wrap gap-2">
                            @php
                                $etapas = $tipoEfdJs === 'fiscal'
                                    ? [
                                        ['key' => 'participantes', 'label' => 'Participantes'],
                                        ['key' => 'notas_mercadorias', 'label' => 'NF-e Mercadorias'],
                                        ['key' => 'notas_transportes', 'label' => 'CT-e'],
                                        ['key' => 'catalogo', 'label' => 'Catálogo'],
                                        ['key' => 'apuracao_icms', 'label' => 'Apuração ICMS'],
                                    ]
                                    : [
                                        ['key' => 'participantes', 'label' => 'Participantes'],
                                        ['key' => 'notas_servicos', 'label' => 'Notas Serviço'],
                                        ['key' => 'notas_mercadorias', 'label' => 'NF-e Mercadorias'],
                                        ['key' => 'catalogo', 'label' => 'Catálogo'],
                                        ['key' => 'apuracao_pis_cofins', 'label' => 'Apuração PIS/COFINS'],
                                        ['key' => 'retencoes_fonte', 'label' => 'Retenções'],
                                    ];
                            @endphp

                            @foreach($etapas as $etapa)
                                <div class="etapa-item inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-gray-100 text-xs font-medium text-gray-400" data-etapa="{{ $etapa['key'] }}">
                                    <span class="etapa-icon flex items-center justify-center w-3.5 h-3.5">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4"></path>
                                        </svg>
                                    </span>
                                    <span>{{ $etapa['label'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded border border-gray-300 p-6 text-center">
                <p class="text-sm text-gray-500">Os dados da importação aparecerão aqui assim que o processamento terminar.</p>
                <p class="text-xs text-gray-400 mt-1">Você pode fechar esta aba e voltar depois pelo histórico.</p>
            </div>
        @endif

        @if($importacao->status === 'erro')
            @include('autenticado.partials.system-critical-error', [
                'errorUi' => app(\App\Support\SystemCriticalError::class)->forAsyncFailure(
                    null,
                    null,
                    [
                        'context' => 'importacao-efd',
                        'url' => request()->getPathInfo(),
                        'reference' => 'Importação #'.$importacao->id,
                    ]
                ),
            ])
        @endif

        @if($concluido)
            @include('autenticado.importacao.efd-detalhes._sticky-nav')
            @include('autenticado.importacao.efd-detalhes._indicadores')
            @include('autenticado.importacao.efd-detalhes._resumo-tributario')
            @include('autenticado.importacao.efd-detalhes._cliente')
            @include('autenticado.importacao.efd-detalhes._participantes')
            @include('autenticado.importacao.efd-detalhes._resumo-final')

            @include('autenticado.partials._consolidado-fiscal')
            @include('autenticado.importacao.efd-detalhes._catalogo')
            @include('autenticado.importacao.efd-detalhes._apuracao-icms')
            @include('autenticado.importacao.efd-detalhes._retencoes')
            @include('autenticado.importacao.efd-detalhes._apuracao-pis-cofins')

            @if(!empty($resumoFinal['analise_fiscal']) || !empty($resumoFinal['alertas']))
                @include('autenticado.importacao.efd-detalhes._analise-fiscal')
            @endif
        @endif
    </div>
</div>

@if($emProcessamento)
<script src="/js/efd-importacao-progresso.js?v={{ filemtime(public_path('js/efd-importacao-progresso.js')) }}"></script>
@endif

@include('autenticado.importacao._modal-excluir-importacao')

@if(! $emProcessamento)
{{-- Modal: exportar planilha (tudo em ZIP ou um único CSV) --}}
<x-modal-painel id="modal-exportar-planilha" titulo="Exportar planilha" largura="28rem"
                subtitulo="Baixe tudo de uma vez ou apenas um dataset. CSV abre no Excel/Google Sheets."
                fechar-id="exportar-fechar" :esc-externo="true">
    <a href="/app/importacao/efd/{{ $importacao->id }}/exportar" data-exportar-opcao
        class="flex items-center justify-between rounded border px-3 py-2.5 hover:opacity-90"
        style="border-color: var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg)">
        <span class="text-sm font-semibold" style="color: var(--ui-tint-action-text)">Tudo (ZIP de CSVs)</span>
        <span class="text-[11px] font-medium" style="color: #2563eb">.zip</span>
    </a>
    <p class="mt-4 mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-gray-400">Ou um único CSV</p>
    <div class="space-y-1">
        @foreach(\App\Services\Efd\EfdPlanilhaExportService::DATASETS as $key => $label)
            <a href="/app/importacao/efd/{{ $importacao->id }}/exportar?dataset={{ $key }}" data-exportar-opcao
                class="flex items-center justify-between rounded border border-gray-200 px-3 py-2 hover:bg-gray-50">
                <span class="text-sm text-gray-700">{{ $label }}</span>
                <span class="text-[11px] text-gray-400">.csv</span>
            </a>
        @endforeach
    </div>

    <x-slot:rodape>
        <x-acoes-modal fechar-id="exportar-fechar-rodape" rotulo-cancelar="Fechar" class="justify-end" />
    </x-slot:rodape>
</x-modal-painel>

<script>
(function () {
    if (window._exportarPlanilhaInit) return;
    window._exportarPlanilhaInit = true;

    var modal = document.getElementById('modal-exportar-planilha');
    if (!modal) return;

    function abrir() { window.modalPainel('modal-exportar-planilha', true); }
    function fechar() { window.modalPainel('modal-exportar-planilha', false); }

    function handler(e) {
        var btn = e.target.closest('[data-exportar-planilha]');
        if (btn) { e.preventDefault(); abrir(); }
    }
    document.addEventListener('click', handler);
    // O X da faixa e o Fechar do rodapé; o clique no fundo é do componente.
    ['exportar-fechar', 'exportar-fechar-rodape'].forEach(function (id) {
        var b = document.getElementById(id);
        if (b) b.addEventListener('click', fechar);
    });
    // Após disparar o download (browser baixa sem navegar), fecha o modal.
    modal.querySelectorAll('[data-exportar-opcao]').forEach(function (a) {
        a.addEventListener('click', function () { setTimeout(fechar, 400); });
    });

    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.exportarPlanilha = function () {
        document.removeEventListener('click', handler);
        window._exportarPlanilhaInit = false;
    };
})();
</script>
@endif

@if($concluido)
<script>
function _efdFormatBRL(valor) {
    return 'R$ ' + Number(valor || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function _efdFormatDate(val) {
    if (!val) return '-';
    var p = val.split('T')[0].split('-');
    return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : val;
}

function _efdRenderNotas(contentDiv, notas, biHtml, cache, pid) {
    cache[pid] = notas;
    var notasHtml = '';
    if (notas && notas.length > 0) {
        notasHtml = '<div class="overflow-x-auto mt-2"><table class="w-full text-xs border border-gray-300 rounded">' +
            '<thead class="bg-gray-50"><tr>' +
            '<th class="px-2 py-1 text-left text-gray-500 uppercase tracking-wide">Nº Doc</th>' +
            '<th class="px-2 py-1 text-left text-gray-500 uppercase tracking-wide">Série</th>' +
            '<th class="px-2 py-1 text-left text-gray-500 uppercase tracking-wide">Modelo</th>' +
            '<th class="px-2 py-1 text-left text-gray-500 uppercase tracking-wide">Emissão</th>' +
            '<th class="px-2 py-1 text-center text-gray-500 uppercase tracking-wide">Tipo</th>' +
            '<th class="px-2 py-1 text-right text-gray-500 uppercase tracking-wide">Valor</th>' +
            '</tr></thead><tbody class="divide-y divide-gray-200">' +
            notas.slice(0, 50).map(function(n) {
                var tipoHtml = n.tipo_operacao === 'entrada'
                    ? '<span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #047857">Entrada</span>'
                    : '<span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #b45309">Saída</span>';
                return '<tr class="hover:bg-gray-50 cursor-pointer" onclick="window.location=\'/app/notas/efd/' + n.id + '\'">' +
                    '<td class="px-2 py-1 font-mono text-gray-900">' + (n.numero || '-') + '</td>' +
                    '<td class="px-2 py-1 text-gray-700">' + (n.serie || '-') + '</td>' +
                    '<td class="px-2 py-1 text-gray-700">' + (n.modelo || '-') + '</td>' +
                    '<td class="px-2 py-1 text-gray-700">' + _efdFormatDate(n.data_emissao) + '</td>' +
                    '<td class="px-2 py-1 text-center">' + tipoHtml + '</td>' +
                    '<td class="px-2 py-1 text-right text-gray-900 font-mono">' + _efdFormatBRL(n.valor_total) + '</td>' +
                    '</tr>';
            }).join('') +
            '</tbody></table>' +
            (notas.length > 50 ? '<p class="text-xs text-gray-400 mt-1">Mostrando 50 de ' + notas.length + ' notas.</p>' : '') +
            '</div>';
    } else {
        notasHtml = '<p class="text-xs text-gray-400 mt-2">Nenhuma nota disponível.</p>';
    }
    contentDiv.innerHTML = biHtml + notasHtml;
}

function _efdInitCollapseToggles() {
    document.querySelectorAll('.efd-collapse-toggle').forEach(function(btn) {
        if (btn._efdBound) return;
        btn._efdBound = true;
        btn.addEventListener('click', function() {
            var targetId = this.getAttribute('data-target');
            var target = document.getElementById(targetId);
            if (!target) return;
            var isHidden = target.classList.contains('hidden');
            target.classList.toggle('hidden');
            var chevron = this.querySelector('.efd-chevron');
            if (chevron) {
                chevron.style.transform = isHidden ? 'rotate(90deg)' : '';
            }
        });
    });
}

function _efdInitScrollSpy() {
    // Idempotente: remove um scroll listener anterior antes de registrar (esta página não
    // tem guard de re-entrada e pode re-inicializar no SPA).
    if (window._cleanupFunctions && window._cleanupFunctions.efdDetalhesScroll) {
        window._cleanupFunctions.efdDetalhesScroll();
    }
    var nav = document.getElementById('efd-sticky-nav');
    if (!nav) return;
    var links = nav.querySelectorAll('.efd-nav-link');
    if (!links.length) return;

    var sections = [];
    links.forEach(function(link) {
        var id = link.getAttribute('href');
        if (id && id.startsWith('#')) {
            var el = document.getElementById(id.substring(1));
            if (el) {
                sections.push({ link: link, el: el });
                link.addEventListener('click', function(e) {
                    e.preventDefault();
                    var headerOffset = 100;
                    var elementPosition = el.getBoundingClientRect().top;
                    var offsetPosition = elementPosition + window.pageYOffset - headerOffset;
                    window.scrollTo({ top: offsetPosition, behavior: 'smooth' });
                    if (history.pushState) {
                        history.pushState(null, null, id);
                    }
                });
            }
        }
    });

    function updateActive() {
        var scrollY = window.scrollY + 120;
        var active = null;
        for (var i = sections.length - 1; i >= 0; i--) {
            if (sections[i].el.offsetTop <= scrollY) {
                active = sections[i].link;
                break;
            }
        }
        links.forEach(function(l) {
            l.classList.remove('bg-gray-800', 'text-white', 'border-gray-800');
            l.classList.add('text-gray-600');
        });
        if (active) {
            active.classList.add('bg-gray-800', 'text-white', 'border-gray-800');
            active.classList.remove('text-gray-600');
        }

        var btnTopo = document.getElementById('btn-voltar-topo');
        var btnSticky = document.getElementById('btn-voltar-sticky');
        if (btnTopo && btnSticky) {
            var topoRect = btnTopo.getBoundingClientRect();
            if (topoRect.bottom < 0) {
                btnSticky.classList.remove('opacity-0', 'pointer-events-none', 'translate-x-4');
                btnSticky.classList.add('opacity-100', 'translate-x-0');
            } else {
                btnSticky.classList.remove('opacity-100', 'translate-x-0');
                btnSticky.classList.add('opacity-0', 'pointer-events-none', 'translate-x-4');
            }
        }
    }

    window.addEventListener('scroll', updateActive, { passive: true });
    updateActive();
    // SPA: remover o listener de scroll de window ao navegar (spa.js → limparRecursos),
    // senão acumula um novo a cada visita à página de detalhes.
    if (!window._cleanupFunctions) window._cleanupFunctions = {};
    window._cleanupFunctions.efdDetalhesScroll = function () {
        window.removeEventListener('scroll', updateActive);
    };
}

function _efdInitCatalogoSearch() {
    var input = document.getElementById('busca-catalogo');
    if (!input || input._efdBound) return;
    input._efdBound = true;
    input.addEventListener('input', function() {
        var q = this.value.toLowerCase().trim();
        var rows = document.querySelectorAll('#tbody-catalogo tr');
        var cards = document.querySelectorAll('#mobile-catalogo > div');
        var zero = document.getElementById('zero-state-catalogo');
        var visible = 0;
        function filterEl(el) {
            var cod = el.getAttribute('data-cod') || '';
            var desc = el.getAttribute('data-desc') || '';
            var ncm = el.getAttribute('data-ncm') || '';
            var match = !q || cod.includes(q) || desc.includes(q) || ncm.includes(q);
            el.style.display = match ? '' : 'none';
            if (match) visible++;
        }
        rows.forEach(filterEl);
        cards.forEach(filterEl);
        if (zero) zero.classList.toggle('hidden', visible > 0 || !q);
    });
}

window.asyncLoadEFD = function(url, sections) {
    sections.forEach(function(id) {
        var sec = document.getElementById(id);
        if (sec) {
            sec.style.opacity = '0.5';
            sec.style.pointerEvents = 'none';
        }
    });

    fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' } })
        .then(function(res) { return res.text(); })
        .then(function(html) {
            var parser = new DOMParser();
            var doc = parser.parseFromString(html, 'text/html');
            var updatedOne = false;

            sections.forEach(function(id) {
                var oldSec = document.getElementById(id);
                var newSec = doc.getElementById(id);
                if (oldSec && newSec) {
                    oldSec.innerHTML = newSec.innerHTML;
                    oldSec.style.opacity = '';
                    oldSec.style.pointerEvents = '';
                    updatedOne = true;
                }
            });

            if (updatedOne) {
                if (window.initImportacao) window.initImportacao();
                if (history.pushState) history.pushState(null, '', url);
            } else {
                window.location.href = url;
            }
        })
        .catch(function() {
            window.location.href = url;
        });
};

window.initImportacao = function() {
    function navigateToHref(el) {
        var href = el.getAttribute('data-href');
        if (!href) return;
        var link = document.createElement('a');
        link.setAttribute('data-link', '');
        link.href = href;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }

    document.querySelectorAll('[data-href]').forEach(function(row) {
        if (row._efdRowBound) return;
        row._efdRowBound = true;
        row.addEventListener('click', function() { navigateToHref(this); });
    });

    function bindAsyncPagination(sectionId, targetSections) {
        var section = document.getElementById(sectionId);
        if (!section || section._efdAsyncBound) return;
        section._efdAsyncBound = true;

        section.addEventListener('click', function(e) {
            var a = e.target.closest('a[data-async-pagination]');
            if (a && section.contains(a)) {
                e.preventDefault();
                e.stopPropagation();
                window.asyncLoadEFD(a.href, targetSections);
            }
        });
    }

    bindAsyncPagination('participantes-section', ['participantes-section', 'resumo-final-section']);
    bindAsyncPagination('resumo-final-section', ['participantes-section', 'resumo-final-section']);
    bindAsyncPagination('catalogo-section', ['catalogo-section']);

    var notasCache = {};
    var container = document.getElementById('tabela-notas-participantes-detalhes');
    if (container && !container._efdInitDone) {
        container._efdInitDone = true;
        container.addEventListener('click', function(e) {
            var btn = e.target.closest('.btn-expand-notas-detalhes');
            if (!btn) return;
            e.stopPropagation();

            var pid = parseInt(btn.dataset.participanteId);
            var importacaoId = parseInt(btn.dataset.importacaoId);
            var notaIds = [];
            var bi = {};
            try { notaIds = JSON.parse(btn.dataset.notaIds || '[]'); } catch (x) {}
            try { bi = JSON.parse(btn.dataset.bi || '{}'); } catch (x) {}

            var parentTr = btn.closest('tr');
            if (!parentTr) return;

            var existingRow = parentTr.nextElementSibling;
            if (existingRow && existingRow.classList.contains('expand-notas-row-detalhes')) {
                existingRow.remove();
                btn.textContent = '\u25B6';
                return;
            }
            btn.textContent = '\u25BC';

            var expandTr = document.createElement('tr');
            expandTr.className = 'expand-notas-row-detalhes bg-gray-50';
            expandTr.innerHTML = '<td colspan="6" class="px-4 py-3"><div class="expand-content text-sm"><div class="text-gray-500 text-xs">Carregando notas...</div></div></td>';
            parentTr.after(expandTr);
            var contentDiv = expandTr.querySelector('.expand-content');

            var biHtml = '';
            if (bi && Object.keys(bi).length > 0) {
                biHtml = '<div class="flex flex-wrap gap-4 mb-2">' +
                    Object.entries(bi).map(function(kv) {
                        return '<span class="text-xs text-gray-600"><span class="font-medium text-gray-700">' + kv[0].replace(/_/g, ' ') + ':</span> ' + kv[1] + '</span>';
                    }).join('') + '</div>';
            }

            if (notasCache[pid] !== undefined) {
                _efdRenderNotas(contentDiv, notasCache[pid], biHtml, notasCache, pid);
                return;
            }

            var url = notaIds.length > 0
                ? '/app/importacao/efd/notas?' + notaIds.map(function(id) { return 'ids[]=' + id; }).join('&')
                : '/app/importacao/efd/notas-participante?participante_id=' + pid + '&importacao_id=' + importacaoId;

            fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function(r) { return r.ok ? r.json() : []; })
                .catch(function() { return []; })
                .then(function(notas) { _efdRenderNotas(contentDiv, notas, biHtml, notasCache, pid); });
        });
    }

    _efdInitCollapseToggles();
    _efdInitScrollSpy();
    _efdInitCatalogoSearch();

    var inputSearch = document.getElementById('busca-participantes-efd');
    if (!inputSearch || inputSearch._efdBound) return;
    inputSearch._efdBound = true;
    inputSearch.addEventListener('input', function() {
        var q = this.value.toLowerCase().trim();
        var rows = document.querySelectorAll('#tbody-participantes-efd tr');
        var cards = document.querySelectorAll('#mobile-participantes-efd > div');
        var zeroBusca = document.getElementById('zero-state-busca');
        var visible = 0;
        function filterEl(el) {
            var razao = el.getAttribute('data-razao') || '';
            var doc = el.getAttribute('data-doc') || '';
            var match = !q || razao.includes(q) || doc.includes(q);
            el.style.display = match ? '' : 'none';
            if (match) visible++;
        }
        rows.forEach(filterEl);
        cards.forEach(filterEl);
        if (zeroBusca) zeroBusca.classList.toggle('hidden', visible > 0 || !q);
    });
};

window.initImportacao();
</script>
@endif
