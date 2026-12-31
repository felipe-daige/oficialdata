{{-- Visualizador de arquivo do disco privado (comprovante de consulta, /app/arquivos).
     PEÇA ÚNICA: antes existiam duas cópias do mesmo modal (`comprovante-preview-*` e
     `arquivo-preview-*`) e elas já divergiam. Quem dispara é um `<a>` com
     `onclick="return window.abrirPreviewArquivo(event, this)"` e os dados em
     `data-preview-url` / `data-download-url` / `data-preview-nome`.

     🔴 NO CELULAR O MODAL NÃO ABRE — e é de propósito. Navegador de celular não tem
     visualizador de PDF dentro de iframe (Chrome/Firefox Android renderizam um quadro
     vazio; o do iOS depende de `Range`), e 85% dos comprovantes são PDF. A aba nativa é
     a única superfície que pinta o documento, com zoom, páginas e compartilhar. Por isso
     o gatilho é `<a href="…?preview=1" target="_blank">`: no desktop (ponteiro fino) o JS
     intercepta e abre o modal; em qualquer toque o clique segue como navegação normal.
     `window.open` não serve — bloqueador de pop-up mata. Sem `data-link`: o SPA não pode
     injetar um PDF dentro do `#app`.

     🔴 `data-spa-portal`: ao abrir, o modal é MOVIDO para o `<body>` (fora do `#app`) e
     por isso sobrevive ao swap do SPA. Quem remove o órfão é o `limparRecursos()` do
     `spa.js`; o handler ainda deduplica sozinho, porque swap parcial de container
     (lista paginada) não passa por lá. --}}
@once
    <div id="preview-arquivo-modal" data-spa-portal class="hidden fixed inset-0 z-50" role="dialog" aria-modal="true" aria-label="Visualização do arquivo">
        <div class="absolute inset-0" style="background-color: rgba(15, 23, 42, 0.55)"
            onclick="window.fecharPreviewArquivo && window.fecharPreviewArquivo(this)"></div>
        {{-- Classes idênticas às do modal antigo (base full-bleed + `sm:`): o modal só abre
                 em ≥640px, então quem vale é sempre a faixa `sm:`. Reaproveitar a string evita
                 classe inédita no Tailwind v4, que exigiria `npm run build` para existir no CSS. --}}
        <div class="relative mx-auto w-full h-[100dvh] sm:my-6 sm:w-[calc(100%-3rem)] sm:h-[calc(100dvh-3rem)] bg-white border-0 sm:border border-gray-300 rounded-none sm:rounded shadow-xl flex flex-col overflow-hidden" style="max-width: 1200px">
            <div class="flex items-center justify-between gap-3 px-4 py-2.5 border-b border-gray-200 bg-gray-50 shrink-0">
                <span id="preview-arquivo-titulo" class="text-sm font-semibold text-gray-800 truncate"></span>
                <div class="flex items-center gap-2 shrink-0">
                    <a id="preview-arquivo-abrir" href="#" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 min-h-10 px-3 py-1.5 rounded text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-100">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5h5m0 0v5m0-5l-7 7M18 14v4a2 2 0 01-2 2H6a2 2 0 01-2-2V8a2 2 0 012-2h4"></path></svg>
                        Abrir em nova aba
                    </a>
                    <a id="preview-arquivo-baixar" href="#" class="inline-flex items-center gap-1.5 min-h-10 px-3 py-1.5 rounded text-sm font-semibold text-white hover:opacity-90" style="background-color: var(--ui-action)">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v12m0 0l-4-4m4 4l4-4M5 20h14"></path></svg>
                        Baixar
                    </a>
                    <button type="button" class="p-1.5 rounded text-gray-500 hover:bg-gray-200" aria-label="Fechar visualização"
                        onclick="window.fecharPreviewArquivo && window.fecharPreviewArquivo(this)">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 6l12 12M6 18L18 6"></path></svg>
                    </button>
                </div>
            </div>
            <iframe id="preview-arquivo-frame" src="about:blank" class="flex-1 w-full min-h-0 bg-gray-100" title="Visualização do arquivo"></iframe>
        </div>
    </div>

    {{-- Inline, não arquivo JS: o gatilho é `onclick` e precisa da função já definida no
         primeiro clique, sem depender de ordem de <script> nem de cache de asset. Se este
         script não rodar, o `<a>` segue abrindo o arquivo em nova aba — degrada, não quebra. --}}
    <script>
        (function () {
            if (window.abrirPreviewArquivo) return;

            /* Modal só onde ele funciona: tela larga E ponteiro fino (mouse/trackpad).
               Celular em paisagem passa de 640px — largura sozinha não decide. iPad
               responde `pointer: coarse` e também vai para a aba nativa, que no iOS é
               melhor visualizador de PDF do que qualquer iframe. */
            function ehDesktop() {
                return !!(window.matchMedia && window.matchMedia('(min-width: 640px) and (pointer: fine)').matches);
            }

            function modal() {
                var todos = document.querySelectorAll('#preview-arquivo-modal');
                if (!todos.length) return null;
                var m = todos[0];
                for (var i = todos.length - 1; i > 0; i--) todos[i].remove();
                if (m.parentElement !== document.body) document.body.appendChild(m);
                return m;
            }

            window.abrirPreviewArquivo = function (e, gatilho) {
                if (!ehDesktop()) return true;          // deixa o <a target="_blank"> navegar
                var m = modal();
                if (!m) return true;
                if (e && e.preventDefault) e.preventDefault();

                m.querySelector('#preview-arquivo-titulo').textContent = gatilho.dataset.previewNome || '';
                m.querySelector('#preview-arquivo-baixar').setAttribute('href', gatilho.dataset.downloadUrl || gatilho.href);
                m.querySelector('#preview-arquivo-abrir').setAttribute('href', gatilho.dataset.previewUrl || gatilho.href);

                /* 🔴 iframe NOVO a cada abertura, em vez de trocar o `src` do mesmo nó.
                   Um frame que já exibiu PDF não repinta ao receber outro `src` em vários
                   navegadores: o preview continuava mostrando o comprovante ANTERIOR. */
                var velho = m.querySelector('#preview-arquivo-frame');
                var novo = velho.cloneNode(false);
                novo.src = gatilho.dataset.previewUrl || gatilho.href;
                velho.parentNode.replaceChild(novo, velho);

                m.classList.remove('hidden');
                document.body.classList.add('overflow-hidden');
                return false;
            };

            window.fecharPreviewArquivo = function (el) {
                var m = el && el.closest ? el.closest('#preview-arquivo-modal') : null;
                if (!m) return;
                var frame = m.querySelector('#preview-arquivo-frame');
                if (frame) frame.src = 'about:blank';   // corta o download em andamento
                m.classList.add('hidden');
                document.body.classList.remove('overflow-hidden');
            };

            document.addEventListener('keydown', function (e) {
                if (e.key !== 'Escape') return;
                document.querySelectorAll('#preview-arquivo-modal:not(.hidden)').forEach(function (m) {
                    var frame = m.querySelector('#preview-arquivo-frame');
                    if (frame) frame.src = 'about:blank';
                    m.classList.add('hidden');
                });
                document.body.classList.remove('overflow-hidden');
            });
        })();
    </script>
@endonce
