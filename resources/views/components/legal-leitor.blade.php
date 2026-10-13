{{--
    Leitor de documento legal em modal — lê Termos de Uso / Política de Privacidade
    SEM sair da tela onde o usuário está.

    Por que existe: `/termos` e `/privacidade` são rotas PÚBLICAS. Abrir uma delas a
    partir do app faz full-page reload (o SPA só intercepta /app/*) e joga o titular
    na landing; a partir do formulário de criação de conta, perde o formulário todo.
    Agora essas páginas ficam só para visitante/SEO e quem está dentro lê aqui.

    Uso — qualquer elemento com data-attribute (listener é delegado, funciona em
    conteúdo carregado depois pelo SPA):

        <button type="button" data-legal-abrir="termos">Ler</button>
        <button type="button" data-legal-abrir="termos" data-legal-modo="marcar"
                data-legal-alvo="#terms_aceitos">Ler e concordar</button>
        <button type="button" data-legal-abrir="privacidade" data-legal-modo="aceite"
                data-legal-apos="recarregar">Reconfirmar</button>

    Modos:
      leitura (padrão) — só mostra o texto.
      marcar           — confirma no cliente e marca o checkbox `data-legal-alvo`
                         (signup: a conta ainda não existe; interstitial: um POST só no fim).
      aceite           — POST /app/legal/{slug}/aceitar; carimba versão + trilha LGPD.

    Em `marcar` e `aceite` a confirmação só destrava depois que o texto foi rolado até
    o fim — é a evidência de que o documento foi APRESENTADO, não só linkado.
--}}
<div id="legal-leitor" class="hidden fixed inset-0 z-50 flex items-center justify-center px-3 py-6"
     style="background-color: rgba(0,0,0,0.55);"
     onclick="if(event.target===this)window.legalLeitor.fechar()"
     tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="legal-leitor-titulo">
    <div class="bg-white rounded border border-gray-300 w-full flex flex-col"
         style="max-width: 46rem; max-height: 90vh; box-shadow: 0 10px 30px rgba(0,0,0,0.2);">

        <div class="flex items-start justify-between gap-3 px-4 py-3 border-b border-gray-200 bg-gray-50">
            <div class="min-w-0">
                <p class="text-base font-semibold text-gray-900">Documento legal</p>
                <h3 id="legal-leitor-titulo" class="text-base font-bold text-gray-900 mt-0.5">Carregando…</h3>
                <div class="mt-1.5 flex flex-wrap items-center gap-2">
                    <span id="legal-leitor-versao" class="px-1.5 py-0.5 rounded text-sm font-bold tracking-wide text-white" style="background-color: #0b1f3a">VERSÃO —</span>
                    <span id="legal-leitor-vigencia" class="text-sm text-gray-500"></span>
                </div>
            </div>
            <button type="button" aria-label="Fechar" class="cursor-pointer text-gray-500 hover:text-gray-700 text-2xl leading-none"
                    onclick="window.legalLeitor.fechar()">&times;</button>
        </div>

        <div id="legal-leitor-corpo" data-mp-corpo class="overflow-y-auto p-4 sm:p-6 grow" style="min-height: 12rem;">
            <p class="text-sm text-gray-500">Carregando o texto…</p>
        </div>

        {{-- Barra de leitura colada no fim do texto: mostra que ainda falta documento embaixo. --}}
        <div id="legal-leitor-trilho" class="hidden h-1" style="background-color: var(--ui-surface-strong)">
            <div id="legal-leitor-barra" class="h-full" style="width: 0%; background-color: #047857"></div>
        </div>

        <div class="border-t border-gray-200 bg-white px-4 py-3">
            <p id="legal-leitor-erro" class="empty:hidden text-sm text-red-600 mb-2"></p>

            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
                <div class="min-w-0">
                    <p id="legal-leitor-pct" class="hidden text-sm font-semibold text-gray-700 tabular-nums" aria-live="polite">0% lido</p>
                    {{-- versão pública em aba nova: sem data-link, senão o SPA sequestra a rota --}}
                    <a id="legal-leitor-publico" href="#" target="_blank" rel="noopener"
                       class="text-sm text-gray-500 hover:underline">Abrir versão pública em nova aba</a>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="window.legalLeitor.fechar()"
                            class="cursor-pointer min-h-10 px-3 py-2 rounded border border-gray-300 text-sm text-gray-700 hover:bg-gray-50">Fechar</button>
                    {{-- NUNCA fica desabilitado: enquanto falta texto ele avança a leitura, no fim
                         ele confirma. Botão travado é o que fazia o usuário achar que quebrou. --}}
                    <button type="button" id="legal-leitor-confirmar" data-acao="rolar"
                            class="hidden cursor-pointer min-h-10 px-4 py-2 rounded text-sm font-semibold text-white hover:opacity-90"
                            style="background-color: #374151">Continuar lendo</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Guardado por flag global: o SPA reexecuta os <script> inline da view a cada
// navegação, e sem isto o listener delegado seria registrado N vezes.
if (!window.__legalLeitorPronto) {
    window.__legalLeitorPronto = true;

    window.legalLeitor = (function () {
        const cache = {};
        let estado = { modo: 'leitura', alvo: null, apos: null, slug: null, aoAceitar: null };

        const el = (id) => document.getElementById(id);

        function fechar() {
            const raiz = el('legal-leitor');
            if (raiz) raiz.classList.add('hidden');
            document.body.style.overflow = '';
        }

        // Leitura chegou ao fim? Uma vez verdadeiro, não volta: rolar pra cima de novo
        // não deveria retirar o direito de confirmar.
        let leituraCompleta = false;

        function medirLeitura() {
            const corpo = el('legal-leitor-corpo');
            const rolavel = corpo.scrollHeight - corpo.clientHeight;

            // Texto curto que cabe sem rolagem já conta como lido — senão nunca liberaria.
            if (rolavel <= 8) return 100;

            return Math.min(100, Math.round(((corpo.scrollTop + corpo.clientHeight) / corpo.scrollHeight) * 100));
        }

        function pintarProgresso() {
            const pct = medirLeitura();
            if (pct >= 99) leituraCompleta = true;

            el('legal-leitor-barra').style.width = pct + '%';
            el('legal-leitor-pct').textContent = leituraCompleta ? 'Documento lido' : pct + '% lido';

            const botao = el('legal-leitor-confirmar');
            if (leituraCompleta) {
                botao.dataset.acao = 'confirmar';
                botao.textContent = 'Li e concordo';
                botao.style.backgroundColor = '#0b1f3a';
            } else {
                botao.dataset.acao = 'rolar';
                botao.textContent = 'Continuar lendo';
                botao.style.backgroundColor = '#374151';
            }
        }

        function ligarGate() {
            const corpo = el('legal-leitor-corpo');
            const botao = el('legal-leitor-confirmar');
            if (!corpo || !botao) return;

            leituraCompleta = false;
            corpo.onscroll = pintarProgresso;
            pintarProgresso();

            // O botão NUNCA fica inerte: enquanto falta texto ele avança uma tela; no fim
            // ele confirma. Antes era um botão desabilitado atrás de um checkbox também
            // desabilitado — dois cliques sem resposta, que passavam por bug.
            botao.onclick = () => {
                if (botao.dataset.acao === 'confirmar') {
                    confirmar();

                    return;
                }

                // Atribuição direta, não `scrollBy({behavior:'smooth'})`: o scroll suave não
                // acontece sob prefers-reduced-motion nem em headless, e o botão ficava
                // clicando sem sair do lugar — de novo com cara de quebrado.
                corpo.scrollTop = corpo.scrollTop + Math.round(corpo.clientHeight * 0.9);
                pintarProgresso();
            };
        }

        function confirmar() {
            const botao = el('legal-leitor-confirmar');
            const erro = el('legal-leitor-erro');
            if (erro) erro.textContent = '';

            if (estado.modo === 'marcar') {
                const alvo = estado.alvo ? document.querySelector(estado.alvo) : null;
                if (alvo) {
                    // Checkbox desabilitado não é enviado no POST. Quem nasce travado
                    // (interstitial de re-aceite) é liberado aqui, depois da leitura.
                    alvo.disabled = false;
                    alvo.checked = true;
                    alvo.dispatchEvent(new Event('change', { bubbles: true }));
                }
                if (typeof estado.aoAceitar === 'function') estado.aoAceitar(estado.slug);
                fechar();
                return;
            }

            botao.disabled = true;
            botao.textContent = 'Registrando…';

            fetch('/app/legal/' + encodeURIComponent(estado.slug) + '/aceitar', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            })
                .then((r) => r.ok ? r.json() : Promise.reject(r))
                .then((dados) => {
                    if (typeof estado.aoAceitar === 'function') estado.aoAceitar(estado.slug, dados);
                    if (estado.apos === 'recarregar') { window.location.reload(); return; }
                    fechar();
                })
                .catch(() => {
                    botao.disabled = false;
                    botao.textContent = 'Li e concordo';
                    if (erro) erro.textContent = 'Não foi possível registrar o aceite agora. Tente de novo em instantes.';
                });
        }

        function pintar(dados) {
            el('legal-leitor-titulo').textContent = dados.titulo;
            el('legal-leitor-versao').textContent = 'VERSÃO ' + dados.versao;
            el('legal-leitor-vigencia').textContent = dados.vigente_desde ? 'Vigente desde ' + dados.vigente_desde : '';
            el('legal-leitor-publico').href = dados.url_publica;
            const corpo = el('legal-leitor-corpo');
            corpo.innerHTML = dados.html;
            corpo.scrollTop = 0;

            const confirmavel = estado.modo !== 'leitura';
            el('legal-leitor-confirmar').classList.toggle('hidden', !confirmavel);
            el('legal-leitor-pct').classList.toggle('hidden', !confirmavel);
            el('legal-leitor-trilho').classList.toggle('hidden', !confirmavel);

            const botao = el('legal-leitor-confirmar');
            botao.disabled = false;

            if (confirmavel) ligarGate();
        }

        function abrir(slug, opcoes) {
            opcoes = opcoes || {};
            estado = {
                modo: opcoes.modo || 'leitura',
                alvo: opcoes.alvo || null,
                apos: opcoes.apos || null,
                aoAceitar: opcoes.aoAceitar || null,
                slug: slug,
            };

            const raiz = el('legal-leitor');
            if (!raiz) return;
            el('legal-leitor-erro').textContent = '';
            raiz.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
            raiz.focus();

            if (cache[slug]) { pintar(cache[slug]); return; }

            el('legal-leitor-titulo').textContent = 'Carregando…';
            el('legal-leitor-corpo').innerHTML = '<p class="text-sm text-gray-500">Carregando o texto…</p>';

            fetch('/legal/' + encodeURIComponent(slug) + '/conteudo', {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            })
                .then((r) => r.ok ? r.json() : Promise.reject(r))
                .then((dados) => { cache[slug] = dados; pintar(dados); })
                .catch(() => {
                    el('legal-leitor-corpo').innerHTML =
                        '<p class="text-sm text-red-600">Não foi possível carregar o documento. Tente de novo ou abra a versão pública.</p>';
                });
        }

        return { abrir, fechar };
    })();

    function abrirPeloGatilho(gatilho) {
        window.legalLeitor.abrir(gatilho.dataset.legalAbrir, {
            modo: gatilho.dataset.legalModo || 'leitura',
            alvo: gatilho.dataset.legalAlvo || null,
            apos: gatilho.dataset.legalApos || null,
        });
    }

    // `closest` e não `matches`: o gatilho pode ser o CARD inteiro, e o clique chega
    // no título, no ícone ou no texto de dentro dele.
    document.addEventListener('click', function (evento) {
        const gatilho = evento.target.closest('[data-legal-abrir]');
        if (!gatilho) return;
        evento.preventDefault();
        abrirPeloGatilho(gatilho);
    });

    // Card clicável precisa abrir no teclado também — <div role="button"> não dispara
    // click com Enter/Espaço sozinho, ao contrário de <button>.
    document.addEventListener('keydown', function (evento) {
        if (evento.key !== 'Enter' && evento.key !== ' ') return;
        const gatilho = evento.target.closest('[data-legal-abrir][role="button"]');
        if (!gatilho) return;
        evento.preventDefault();
        abrirPeloGatilho(gatilho);
    });

    document.addEventListener('keydown', function (evento) {
        if (evento.key !== 'Escape') return;
        const raiz = document.getElementById('legal-leitor');
        if (raiz && !raiz.classList.contains('hidden')) window.legalLeitor.fechar();
    });
}
</script>

{{-- Também vive fora do layout autenticado (criar conta): traz o indicador de rolagem junto. --}}
<x-modal-rolagem />
