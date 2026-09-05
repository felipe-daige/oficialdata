{{-- Confirmação de exclusão da central de arquivos — PEÇA ÚNICA (desktop e mobile).

     🔴 Substituiu o `confirm()` nativo em 2026-08-22, e a troca não é cosmética. O nativo falhava
     em quatro pontos que importam justamente quando o arquivo é irrecuperável:

       1. O botão afirmativo diz "OK". Quem lê rápido confirma sem nunca ler o verbo "excluir".
       2. O texto pedia "baixe uma cópia antes" e não dava como baixar — instrução sem caminho é
          instrução que ninguém segue.
       3. Não mostrava QUAL arquivo: o cliente tinha de confiar que clicou na linha certa.
       4. Um clique separava o cliente de um documento que custou emolumento de cartório e que a
          origem só reemite cobrando de novo.

     O modal responde aos quatro: nomeia a ação no botão, mostra o alvo, põe o download DENTRO da
     confirmação, e na entrega tranca o botão vermelho até o cliente ter uma cópia.

     Gatilho: `<button type="submit">` dentro do `<form>` de exclusão, com
     `onclick="return window.abrirExclusaoArquivo(event, this)"`. Sem JS o form submete direto —
     exatamente o que já acontecia com o `confirm()` desligado. Degrada, não trava.

     🔴 `data-spa-portal`: ao abrir, o modal é MOVIDO para o `<body>` (fora do `#app`) e sobrevive
     ao swap do SPA. Mesma convenção de `x-preview-arquivo`; quem remove o órfão é o
     `limparRecursos()` do `spa.js`.

     Sem classe Tailwind inédita: largura e cores vão em `style` inline, porque utilitário
     arbitrário novo não existe no bundle compilado deste app (exigiria `npm run build`). --}}
@once
    <div id="excluir-arquivo-modal" data-spa-portal class="hidden fixed inset-0 z-50 overflow-y-auto"
         role="dialog" aria-modal="true" aria-labelledby="excluir-arquivo-titulo" aria-describedby="excluir-arquivo-corpo">
        <div class="absolute inset-0" style="background-color: rgba(15, 23, 42, 0.55)"
            onclick="window.fecharExclusaoArquivo && window.fecharExclusaoArquivo(this)"></div>

        {{-- Centraliza na vertical SEM `min-h-full`/`min-h-screen`: `min-height:100%` inline não
             depende de utilitário existir no bundle compilado. O `overflow-y-auto` fica na raiz e
             não no painel — assim, num celular baixo, o modal rola inteiro em vez de espremer o
             corpo do texto e esconder os botões abaixo da dobra. --}}
        <div class="relative flex items-center justify-center p-4" style="min-height: 100%">
        <div class="relative mx-auto w-full bg-white border border-gray-300 rounded shadow-xl overflow-hidden"
             style="max-width: 30rem">

            {{-- CABEÇALHO. Três camadas de sinal, da mais rápida para a mais lenta: a barra
                 lateral colorida (periférica), o ícone (reconhecido antes de ler) e só então o
                 texto. Vermelho e o triângulo só na ENTREGA — gastar o sinal forte na exclusão de
                 um recibo reversível é o que faz ninguém acreditar nele quando importa. --}}
            <div class="flex items-start gap-3 px-4 py-3.5 border-b border-gray-200"
                 data-excluir-faixa style="background-color: var(--ui-surface-muted); border-left: 3px solid #6b7280">
                <span class="w-8 h-8 shrink-0 rounded-full flex items-center justify-center" data-excluir-medalhao style="background-color: var(--ui-surface-strong)">
                    <svg class="w-4 h-4 hidden" data-excluir-icone="alerta" fill="none" stroke="#b91c1c" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                    </svg>
                    <svg class="w-4 h-4 hidden" data-excluir-icone="lixeira" fill="none" stroke="#4b5563" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 7h12m-10 0l1 12h6l1-12m-6 0V4h4v3"/>
                    </svg>
                </span>
                <div class="min-w-0 flex-1">
                    <p class="text-[9px] uppercase tracking-wider font-semibold" data-excluir-tarja style="color: var(--ui-text-muted)">Excluir arquivo</p>
                    <h2 id="excluir-arquivo-titulo" class="text-sm font-bold text-gray-900 mt-0.5 leading-snug" data-excluir-titulo>Excluir este arquivo?</h2>
                </div>
                {{-- Fechar no canto: mesma convenção do `x-preview-arquivo`. Sem ele, sair daqui
                     dependia de acertar o backdrop ou de saber que Esc funciona. --}}
                <button type="button" class="p-1.5 rounded text-gray-400 hover:text-gray-700 hover:bg-gray-200 shrink-0" aria-label="Fechar sem excluir"
                    onclick="window.fecharExclusaoArquivo && window.fecharExclusaoArquivo(this)">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M6 18L18 6"/></svg>
                </button>
            </div>

            {{-- QUAL arquivo — faixa de largura inteira, não um cartão com borda dentro do corpo.
                 🔴 A primeira versão dava a esta linha o elemento mais pesado da tela (caixa
                 emoldurada, ícone de 32 px) para a informação MENOS decisiva, enquanto a
                 consequência ficava em texto raso. Faixa fina resolve os dois: identifica o alvo
                 sem disputar peso com o texto que decide. --}}
            <div class="flex items-center gap-2.5 px-4 py-2 border-b border-gray-200 bg-gray-50">
                <span class="shrink-0 rounded px-1.5 py-0.5 text-[9px] font-bold text-gray-600 bg-white border border-gray-200" data-excluir-extensao>PDF</span>
                <p class="text-[11px] text-gray-700 min-w-0 flex-1 break-words" data-excluir-nome></p>
                <span class="text-[10px] text-gray-400 shrink-0 tabular-nums" data-excluir-tamanho></span>
            </div>

            <div class="px-4 py-3.5">
                {{-- A CONSEQUÊNCIA, em dois slots de TEXTO — nunca `innerHTML`: nome de arquivo é
                     dado do usuário, e dois `textContent` custam nada e fecham a porta.
                     🔴 Tamanho em `style`, não em `text-[12px]`: utilitário arbitrário inédito não
                     existe no bundle compilado deste app e falha em SILÊNCIO — a primeira versão
                     usava `text-[11.5px]`, a regra não existia e o parágrafo caía nos 16px do body,
                     maior que o próprio título. `text-[9px]/[10px]/[11px]` já existem. --}}
                <p id="excluir-arquivo-corpo" class="leading-relaxed text-gray-600" style="font-size: 12px" data-excluir-corpo></p>
                <p class="hidden leading-relaxed font-semibold text-gray-900 mt-2" style="font-size: 12px" data-excluir-destaque></p>

                {{-- Trava da ENTREGA. Só aparece quando apagar custa dinheiro para desfazer.
                     🔴 Fundo NEUTRO de propósito. A primeira versão pintou esta caixa de âmbar e o
                     modal ficou com dois acentos brigando em 480 px — o vermelho do cabeçalho
                     perdia força. Aqui a caixa é um caminho de saída, não um alarme; a cor só entra
                     na linha do motivo, e só enquanto ela de fato bloqueia. --}}
                <div class="hidden mt-3 rounded border border-gray-200 bg-gray-50 px-3 py-3" data-excluir-trava>
                    <a href="#" data-excluir-baixar
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded text-[11px] font-semibold text-white"
                       style="background-color: var(--ui-action)"
                       onclick="window.marcarCopiaExclusao && window.marcarCopiaExclusao()">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v12m0 0l-4-4m4 4l4-4M5 20h14"/>
                        </svg>
                        Baixar uma cópia agora
                    </a>
                    {{-- "ou" separa as duas saídas: sem ele elas parecem etapas de uma sequência
                         ("baixe E confirme"), quando são alternativas. Texto simples, sem as linhas
                         que ladeavam a palavra — `h-px` + `flex-1` renderizou com um dos lados
                         colapsado, e um filete torto chama mais atenção do que a palavra. --}}
                    <p class="text-[9px] uppercase tracking-wider text-gray-400 mt-2.5 mb-1.5">ou</p>
                    <label class="flex items-start gap-2 cursor-pointer">
                        <input type="checkbox" id="excluir-arquivo-copia" class="mt-0.5 shrink-0">
                        <span class="text-[11px] leading-snug text-gray-700">Já tenho uma cópia guardada fora da OficialData.</span>
                    </label>
                </div>
            </div>

            {{-- A TRILHA vive colada ao rodapé porque fala do SISTEMA, não deste arquivo: é a
                 resposta para "e se eu precisar provar que a consulta aconteceu?", a pergunta que
                 manteve a exclusão travada até 2026-08-22. No meio do corpo ela flutuava entre dois
                 blocos, sem pertencer a nenhum. --}}
            <p class="text-[10px] leading-snug text-gray-500 px-4 py-2 border-t border-gray-200 bg-gray-50 flex items-start gap-1.5">
                <svg class="w-3 h-3 shrink-0 mt-px" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <span>O arquivo some, o registro não: fica gravado que ele existiu, quem excluiu e quando.</span>
            </p>

            <div class="px-4 py-3 border-t border-gray-200">
                {{-- 🔴 O motivo da trava é TEXTO, não `title`. Tooltip não existe em toque: no
                     celular o botão ficava apagado sem nenhuma explicação de por quê, que é a
                     receita para o cliente concluir que a tela quebrou. `aria-live` porque a linha
                     aparece e some conforme a caixa é marcada. --}}
                {{-- 🔴 Esconde por `display` inline, NUNCA pela classe `hidden`: este parágrafo é
                     `flex`, e no Tailwind v4 o `.flex` vence o `[hidden]` do reset — a linha ficaria
                     visível o tempo todo, anunciando trava onde não há. Mesmo bug de
                     `feedback-tailwind4-button-cursor-e-hidden`. --}}
                <p class="text-[10px] leading-snug mb-2.5 flex items-start gap-1.5" data-excluir-motivo style="color: var(--ui-tint-amber-text); display: none" aria-live="polite">
                    <svg class="w-3 h-3 shrink-0 mt-px" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                    </svg>
                    <span data-excluir-motivo-texto></span>
                </p>
                <div class="flex items-center justify-end gap-2">
                    {{-- A opção segura vem primeiro e recebe o foco ao abrir. Em diálogo destrutivo
                         o padrão do teclado tem de ser "não fiz nada". --}}
                    <button type="button" id="excluir-arquivo-manter" class="inline-flex items-center px-3 py-2 rounded text-[11px] font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-100"
                        onclick="window.fecharExclusaoArquivo && window.fecharExclusaoArquivo(this)">
                        Manter arquivo
                    </button>
                    {{-- O verbo do botão é o que vai acontecer, nomeando o documento. "OK" era o
                         pior defeito do `confirm()` nativo: o afirmativo não dizia nada. --}}
                    <button type="button" id="excluir-arquivo-confirmar"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded text-[11px] font-semibold text-white"
                        style="background-color: #b91c1c"
                        onclick="window.confirmarExclusaoArquivo && window.confirmarExclusaoArquivo()">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 7h12m-10 0l1 12h6l1-12m-6 0V4h4v3"/>
                        </svg>
                        <span data-excluir-acao>Excluir</span>
                    </button>
                </div>
            </div>
        </div>
        </div>
    </div>

    {{-- Inline, não arquivo JS: o gatilho é `onclick` e precisa da função definida já no primeiro
         clique, sem depender de ordem de <script> nem de cache de asset. --}}
    <script>
        (function () {
            if (window.abrirExclusaoArquivo) return;

            var formAlvo = null;
            var gatilhoAlvo = null;   // devolve o foco a quem abriu, ao fechar
            var enviando = false;

            function modal() {
                var todos = document.querySelectorAll('#excluir-arquivo-modal');
                if (!todos.length) return null;
                var m = todos[0];
                for (var i = todos.length - 1; i > 0; i--) todos[i].remove();
                if (m.parentElement !== document.body) document.body.appendChild(m);
                return m;
            }

            function travado(m) {
                var trava = m.querySelector('[data-excluir-trava]');
                if (trava.classList.contains('hidden')) return false;
                return !m.querySelector('#excluir-arquivo-copia').checked;
            }

            function pintarBotao(m) {
                var botao = m.querySelector('#excluir-arquivo-confirmar');
                var motivo = m.querySelector('[data-excluir-motivo]');
                var bloqueado = travado(m);

                botao.disabled = bloqueado || enviando;
                botao.style.opacity = botao.disabled ? '.45' : '';
                botao.style.cursor = botao.disabled ? 'not-allowed' : 'pointer';
                m.querySelector('[data-excluir-motivo-texto]').textContent = bloqueado
                    ? 'Baixe uma cópia ou confirme que já tem uma para liberar a exclusão.'
                    : '';
                motivo.style.display = bloqueado ? 'flex' : 'none';
            }

            // Só o que é focável DENTRO do modal — o Tab não pode escapar para a página atrás, que
            // continua ali inteira e clicável por teclado.
            function focaveis(m) {
                return Array.prototype.filter.call(
                    m.querySelectorAll('button, a[href], input, [tabindex]:not([tabindex="-1"])'),
                    function (el) { return !el.disabled && el.offsetParent !== null; }
                );
            }

            window.abrirExclusaoArquivo = function (e, gatilho) {
                var m = modal();
                if (!m) return true;                     // sem modal, o form submete como antes
                if (e && e.preventDefault) e.preventDefault();

                enviando = false;
                formAlvo = gatilho.closest('form');
                gatilhoAlvo = gatilho;
                var d = gatilho.dataset;
                var entrega = d.exclusaoEntrega === '1';

                m.querySelector('[data-excluir-nome]').textContent = d.exclusaoNome || '';
                m.querySelector('[data-excluir-tamanho]').textContent = d.exclusaoTamanho || '';
                m.querySelector('[data-excluir-extensao]').textContent = d.exclusaoExtensao || 'ARQ';
                m.querySelector('[data-excluir-titulo]').textContent = d.exclusaoTitulo || 'Excluir este arquivo?';
                m.querySelector('[data-excluir-tarja]').textContent = d.exclusaoTarja || 'Excluir arquivo';
                m.querySelector('[data-excluir-corpo]').textContent = d.exclusaoCorpo || '';
                m.querySelector('[data-excluir-acao]').textContent = d.exclusaoAcao || 'Excluir';

                var destaque = m.querySelector('[data-excluir-destaque]');
                destaque.textContent = d.exclusaoDestaque || '';
                destaque.classList.toggle('hidden', !d.exclusaoDestaque);

                var faixa = m.querySelector('[data-excluir-faixa]');
                faixa.style.borderLeftColor = entrega ? '#b91c1c' : '#6b7280';
                faixa.style.backgroundColor = entrega ? 'var(--ui-surface)' : 'var(--ui-surface-muted)';
                m.querySelector('[data-excluir-tarja]').style.color = entrega ? 'var(--ui-tint-red-text)' : 'var(--ui-text-muted)';

                // Ícone e medalhão: o triângulo de alerta é reconhecido antes do texto ser lido, e
                // por isso fica reservado ao caso que não volta. O recibo leva a lixeira neutra.
                m.querySelector('[data-excluir-medalhao]').style.backgroundColor = entrega ? 'var(--ui-tint-red-bg)' : 'var(--ui-surface-strong)';
                m.querySelector('[data-excluir-icone="alerta"]').classList.toggle('hidden', !entrega);
                m.querySelector('[data-excluir-icone="lixeira"]').classList.toggle('hidden', entrega);

                var trava = m.querySelector('[data-excluir-trava]');
                var caixa = m.querySelector('#excluir-arquivo-copia');
                caixa.checked = false;

                // A trava só existe onde apagar é irreversível E há de onde baixar. Sem URL de
                // download ela viraria um bloqueio sem saída — o cliente não teria como cumprir.
                if (entrega && d.exclusaoDownload) {
                    trava.classList.remove('hidden');
                    m.querySelector('[data-excluir-baixar]').setAttribute('href', d.exclusaoDownload);
                } else {
                    trava.classList.add('hidden');
                }

                pintarBotao(m);
                caixa.onchange = function () { pintarBotao(m); };

                m.classList.remove('hidden');
                document.body.classList.add('overflow-hidden');
                m.querySelector('#excluir-arquivo-manter').focus();
                return false;
            };

            // Baixou pelo botão do modal: a caixa se marca sozinha. O objetivo da trava é o cliente
            // TER a cópia, não ele declarar que tem.
            window.marcarCopiaExclusao = function () {
                var m = modal();
                if (!m) return;
                m.querySelector('#excluir-arquivo-copia').checked = true;
                pintarBotao(m);
            };

            window.confirmarExclusaoArquivo = function () {
                var m = modal();
                if (!m || !formAlvo || enviando || travado(m)) return;

                // 🔴 Trava de duplo clique. Excluir é POST não idempotente: o segundo envio, com o
                // arquivo já apagado, volta em erro e o cliente lê "não foi possível excluir" para
                // uma exclusão que funcionou.
                enviando = true;
                m.querySelector('[data-excluir-acao]').textContent = 'Excluindo…';
                m.querySelector('#excluir-arquivo-manter').disabled = true;
                pintarBotao(m);

                // `form.submit()` NÃO dispara os handlers de submit — é o que impede este clique de
                // reabrir o próprio modal em laço.
                formAlvo.submit();
            };

            function fechar(m) {
                if (!m || enviando) return;   // no meio do envio, fechar só esconderia o progresso
                m.classList.add('hidden');
                document.body.classList.remove('overflow-hidden');
                if (gatilhoAlvo && document.contains(gatilhoAlvo)) gatilhoAlvo.focus();
                formAlvo = null;
                gatilhoAlvo = null;
            }

            window.fecharExclusaoArquivo = function (el) {
                fechar(el && el.closest ? el.closest('#excluir-arquivo-modal') : modal());
            };

            document.addEventListener('keydown', function (e) {
                var aberto = document.querySelector('#excluir-arquivo-modal:not(.hidden)');
                if (!aberto) return;

                if (e.key === 'Escape') {
                    fechar(aberto);
                    return;
                }

                if (e.key !== 'Tab') return;

                var lista = focaveis(aberto);
                if (!lista.length) return;
                var primeiro = lista[0];
                var ultimo = lista[lista.length - 1];

                if (e.shiftKey && document.activeElement === primeiro) {
                    e.preventDefault();
                    ultimo.focus();
                } else if (!e.shiftKey && document.activeElement === ultimo) {
                    e.preventDefault();
                    primeiro.focus();
                }
            });
        })();
    </script>
@endonce
