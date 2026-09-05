@props([
    // Id do elemento: quem já tem JS próprio (a vigilância) passa o dele para não perder o
    // controle que já existe; quem não tem usa o toggler genérico daqui.
    'id' => 'modal-cobertura',
    // A lista NÃO tem default de conveniência: os produtos cobrem conjuntos DIFERENTES
    // (`coberturaDetalhada()` = tudo que se vende; `coberturaPorDocumento()` = só quem aceita
    // CPF/CNPJ). Um default silencioso faria uma das telas anunciar a cobertura da outra.
    'tribunais' => [],
    'titulo' => 'Cobertura e limites',
    'subtitulo' => null,
    // Nome do plano do comprador. Só aparece quando as linhas trazem `precos`: o preço da lista é
    // o DELE (escada por plano), e sem dizer qual plano está precificado a coluna lê como preço de
    // tabela — que é justamente o que ela não é.
    'plano' => null,
    // Unidade da cobrança na LEGENDA da lista. O monitoramento cobra por varredura ("verificação");
    // um produto de assinatura passa a dele. Fica em prop porque a legenda mora ao lado dos números
    // e não pode dizer a unidade de outro produto.
    'unidadePreco' => 'verificação',
    // Expressão JS de fechamento. A vigilância passa a dela (`vigilanciaCobertura(false)`) porque
    // o `vigilanciaCaixa` também devolve o scroll do corpo e desloca sobre a sidebar.
    'fechar' => null,
    'z' => 50,
    // 'padrao' | 'denso'. O denso é o mesmo conteúdo com MENOS moldura: sem os dois cards do topo
    // (o slot `resumo` diz o mesmo em uma linha), sem o quadro em volta da lista, o limite como
    // linha de rodapé em vez de caixa âmbar, e sem a barra do botão Fechar (a faixa tem o X, e Esc
    // e o clique no fundo já fechavam). Para a tela cujo usuário abre o modal para CONSULTAR a
    // lista, não para ler a explicação.
    'variante' => 'padrao',
])
@php
    $cobertos = collect($tribunais);
    $denso = $variante === 'denso';
    $externo = (bool) $fechar;
    $fecharJs = $fechar ?: "coberturaModal('".$id."', false)";
    // Preço é OPCIONAL no componente: quem anota (`PrecoMonitoramento::anotarCobertura`) é o
    // monitoramento, cobrado por varredura. A vigilância de partes usa a mesma lista com cobrança
    // MENSAL por parte — herdar aqui um "R$ 0,30 por verificação" seria preço de outro produto.
    $temPreco = $cobertos->contains(fn ($item) => ($item['precos'] ?? []) !== []);
@endphp

@once
    <script>
        /**
         * Abre/fecha um modal de cobertura para quem NÃO traz o próprio controle.
         *
         * Centraliza sobre a ÁREA DE CONTEÚDO, não sobre a janela: a sidebar ocupa 256px à
         * esquerda no desktop, então "centro da viewport" cai visivelmente torto. No mobile ela é
         * `fixed` e sai do fluxo — aí o deslocamento tem que ser zero.
         *
         * Trava o scroll do corpo enquanto está aberto: sem isso a roda do mouse rolava a página
         * ATRÁS do modal, e a tela reaparecia em outro ponto ao fechar. A vigilância já fazia isso
         * no `vigilanciaCaixa`; as três telas agora se comportam igual.
         */
        window.coberturaModal = function (id, abrir) {
            const caixa = document.getElementById(id);

            if (!caixa) return;

            caixa.classList.toggle('hidden', !abrir);
            caixa.classList.toggle('flex', abrir);

            if (abrir) {
                const sidebar = document.querySelector('.sidebar');
                const desloca = sidebar && getComputedStyle(sidebar).position === 'sticky' ? sidebar.offsetWidth : 0;
                caixa.style.paddingLeft = desloca ? desloca + 'px' : '';
            }

            // Só devolve o scroll quando NENHUM modal continua aberto — nem outro deste tipo, nem
            // o modal HOSPEDEIRO que abriu este (a busca por CPF/CNPJ marca-se com
            // `data-trava-scroll`). Sem contar o hospedeiro, fechar a cobertura destravava a
            // página com o modal de baixo ainda na frente, e ela rolava atrás dele.
            const aberto = document.querySelector('[data-cobertura-modal]:not(.hidden), [data-trava-scroll]:not(.hidden)') !== null;
            document.body.style.overflow = aberto ? 'hidden' : '';
        };

        // Esc fecha. Listener em `document` (a tecla não chega ao modal) com flag GLOBAL: o SPA
        // reinjeta a view sem recarregar a página e cada visita empilharia mais um handler.
        // Quem trouxe controle próprio (`data-cobertura-externo`) fica de fora: a tela dele tem o
        // seu Esc, que coordena os OUTROS modais da página junto.
        if (!window.__coberturaEscLigado) {
            window.__coberturaEscLigado = true;
            document.addEventListener('keydown', function (e) {
                if (e.key !== 'Escape') return;

                document.querySelectorAll('[data-cobertura-modal]:not([data-cobertura-externo]):not(.hidden)').forEach(function (caixa) {
                    window.coberturaModal(caixa.id, false);
                    // Marca o EVENTO: este modal costuma abrir por dentro de outro (a busca por
                    // CPF/CNPJ), e o Esc do modal de baixo escuta o mesmo `document`. Sem a marca,
                    // um Esc fechava os dois de uma vez e levava junto o documento já digitado.
                    // A marca funciona em qualquer ordem de listener — quem roda depois vê.
                    e.__coberturaFechou = true;
                });
            });
        }
    </script>
@endonce

{{-- ═══════════════════════════════════════════════════════════════════════════════════════════
     Modal de cobertura — ESQUELETO CANÔNICO das três telas (painel, acervo e vigilância)

     A pergunta é sempre a mesma ("vocês atendem o meu tribunal, quanto custa e o que NÃO cobre?"),
     então a resposta tem sempre a mesma forma e a mesma ordem:

        1. faixa navy com título e assunto        (§Faixa NAVY do design system)
        2. O QUE FAZEMOS   — slot `promessa`
        3. COMO COBRAMOS   — slot `cobranca`  (opcional)
        4. TRIBUNAIS COBERTOS — a lista, desenhada aqui (contagem, instâncias, preço)
        5. O QUE NÃO COBRIMOS — slot `limite`, sempre em âmbar
        6. nota fina        — slot `nota`

     O que muda entre as telas é só o CONTEÚDO desses slots e a lista recebida. Ordem, chrome e
     rótulos vivem aqui: quando a estrutura era livre por tela, o limite aparecia no meio numa e no
     fim na outra, e o preço às vezes não aparecia.

     O slot padrão (sem nome) ainda é aceito e cai depois da lista — compatibilidade para uma
     chamada nova que precise de um bloco fora do esqueleto; o normal é usar os nomeados.
     ═══════════════════════════════════════════════════════════════════════════════════════════ --}}
<div id="{{ $id }}" data-cobertura-modal @if($externo) data-cobertura-externo @endif
     @class(['hidden fixed inset-0 justify-center', 'items-center p-4' => ! $denso,
             'items-end sm:items-center p-0 sm:p-4' => $denso])
     style="z-index: {{ (int) $z }}; background-color: rgba(17, 24, 39, 0.55)"
     onclick="if (event.target === event.currentTarget) { {{ $fecharJs }} }"
     role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-titulo">
    {{-- No celular a caixa encosta no rodapé e ocupa a largura inteira: com margem dos quatro
         lados sobravam 358px para uma lista de duas colunas de dado, e o polegar alcança o topo
         flutuante pior do que a base. Do `sm` para cima volta a ser modal centralizado. --}}
    <div @class(['w-full max-w-2xl flex flex-col overflow-hidden', 'bg-gray-100 rounded' => ! $denso,
                 'bg-white rounded-t sm:rounded' => $denso])
         style="box-shadow: 0 20px 50px rgba(15, 23, 42, 0.28); max-height: {{ $denso ? '85vh' : '90vh' }}">

        {{-- Faixa navy: é o mesmo cabeçalho das telas que abrem este modal, então ele lê como
             continuação da página e não como caixa de sistema. Antes era header branco sobre corpo
             branco — o título tinha o mesmo peso de qualquer rótulo de dentro. --}}
        <div @class(['flex items-start justify-between gap-4 shrink-0 px-5', 'py-3.5' => ! $denso, 'py-2.5' => $denso])
             style="background-color: var(--ui-action)">
            <div class="min-w-0">
                <h2 id="{{ $id }}-titulo" @class(['font-bold text-white uppercase tracking-wide leading-tight', 'text-sm sm:text-base' => ! $denso, 'text-sm' => $denso])>
                    {{ $titulo }}
                    @if($denso && $cobertos->isNotEmpty())
                        {{-- Chip SÓLIDO, não translúcido: em rgba(255,255,255,0.16) sobre o navy a
                             contagem tinha ~2:1 de contraste e sumia na faixa — era o número que a
                             tela existe para dar. Branco cheio com o texto no navy da marca é o par
                             de maior contraste disponível aqui, e o mesmo da ação principal da
                             faixa da página (botão branco / texto navy). --}}
                        <span class="align-middle ml-2 text-[10px] font-bold tracking-normal normal-case rounded px-2 py-0.5 whitespace-nowrap"
                              style="background-color: var(--ui-surface); color: var(--ui-action)">
                            {{ $cobertos->count() }} {{ $cobertos->count() === 1 ? 'tribunal' : 'tribunais' }}
                        </span>
                    @endif
                </h2>
                @if($subtitulo)
                    <p class="text-xs leading-snug mt-0.5" style="color: #bfd4ec">{{ $subtitulo }}</p>
                @endif
            </div>
            <button type="button" onclick="{{ $fecharJs }}" aria-label="Fechar"
                    class="shrink-0 w-8 h-8 inline-flex items-center justify-center rounded transition-opacity hover:opacity-70"
                    style="color: #bfd4ec; margin: -0.15rem -0.35rem 0 0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/>
                </svg>
            </button>
        </div>

        <div @class(['flex-1 overflow-y-auto', 'px-4 py-4 space-y-3' => ! $denso, 'px-5 py-4 space-y-4' => $denso])>

            {{-- ── 1 e 2. O que fazemos · Como cobramos ─────────────────────────────────────
                 Lado a lado a partir de `sm`: empilhados, os dois blocos de texto empurravam o
                 bloco âmbar (o LIMITE) para fora da altura do modal, e o limite é justamente o que
                 não pode depender de rolagem. Em mobile a coluna única volta. --}}
            {{-- Denso: uma linha antes da lista, no lugar dos dois cards. A legenda do preço é
                 gerada aqui (e não pelo chamador) para continuar dizendo a unidade e o plano REAIS
                 mesmo quando o texto do `resumo` mudar. --}}
            @if($denso)
                @if(isset($resumo) || $temPreco)
                    <p class="text-xs text-gray-600 leading-relaxed">
                        @isset($resumo){{ $resumo }}@endisset
                        @if($temPreco)
                            Valores por <strong class="text-gray-700">{{ $unidadePreco }}</strong>@if($plano) no plano
                            <strong class="text-gray-700">{{ $plano }}</strong>@endif.
                        @endif
                    </p>
                @endif
            @elseif(isset($promessa) || isset($cobranca))
                <div class="grid grid-cols-1 @if(isset($promessa) && isset($cobranca)) sm:grid-cols-2 @endif gap-3">
                    {{-- `h-full` + corpo em `flex-1`: os dois cards fecham na MESMA altura mesmo
                         com textos de tamanhos diferentes. Sem isso um deles termina no meio da
                         linha do outro e a dupla lê como duas caixas soltas. --}}
                    @isset($promessa)
                        <div class="bg-white rounded border border-gray-300 overflow-hidden h-full flex flex-col">
                            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">O que fazemos</span>
                            </div>
                            <div class="px-4 py-3 space-y-2.5 flex-1">{{ $promessa }}</div>
                        </div>
                    @endisset

                    @isset($cobranca)
                        <div class="bg-white rounded border border-gray-300 overflow-hidden h-full flex flex-col">
                            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Como cobramos</span>
                            </div>
                            <div class="px-4 py-3 space-y-2.5 flex-1">{{ $cobranca }}</div>
                        </div>
                    @endisset
                </div>
            @endif

            {{-- ── 3. Tribunais cobertos ────────────────────────────────────────────────────── --}}
            <div @class(['bg-white rounded border border-gray-300 overflow-hidden' => ! $denso])>
                @unless($denso)
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-2">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Tribunais cobertos</span>
                    <span class="text-[10px] font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded shrink-0">
                        {{ $cobertos->count() }} {{ $cobertos->count() === 1 ? 'tribunal' : 'tribunais' }}
                    </span>
                </div>
                @endunless

                {{-- A legenda do preço fica FORA das linhas: repetir a unidade em 12 linhas
                     empurraria a sigla do tribunal (que é o que se procura aqui) para o canto.
                     No denso ela já saiu na linha de contexto, acima. --}}
                @if($temPreco && ! $denso)
                    <p class="text-[11px] text-gray-500 leading-snug px-4 pt-2.5">
                        Valores por <strong class="text-gray-700">{{ $unidadePreco }}</strong>@if($plano) no plano
                        <strong class="text-gray-700">{{ $plano }}</strong>@endif.
                    </p>
                @endif

                @if($denso && $cobertos->isNotEmpty())
                    <div class="flex items-center gap-2 mb-1">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest shrink-0">Tribunais cobertos</span>
                        <span class="flex-1 border-t border-gray-200" aria-hidden="true"></span>
                    </div>
                @endif

                @if($cobertos->isEmpty())
                    <p @class(['text-sm text-gray-500', 'px-4 py-3' => ! $denso])>Nenhum tribunal disponível no momento.</p>
                @else
                    {{-- Duas colunas a partir de `sm`: são ~12 tribunais, e em coluna única a lista
                         sozinha passava da altura do modal — o limite (o bloco âmbar logo abaixo)
                         ficava atrás de uma rolagem que ninguém precisava fazer.
                         Grade com `gap: 1px` sobre fundo cinza é o divisor do design system: uma
                         linha só entre as células, sem borda dupla no encontro das colunas. --}}
                    <div @class(['px-4 pt-2.5 pb-4' => ! $denso])>
                    <ul @class([
                            'grid grid-cols-1 sm:grid-cols-2',
                            'border border-gray-200 rounded overflow-hidden' => ! $denso,
                            'gap-x-8' => $denso,
                        ])
                        @if(! $denso) style="gap: 1px; background-color: var(--ui-surface-strong)" @endif>
                        @foreach($cobertos as $item)
                            @php
                                // Instâncias importam: um tribunal pode valer duas consultas distintas
                                // (no TJSP, 1º e 2º grau são acervos separados). Sem isto, a contagem
                                // por tribunal faz a cobertura parecer menor do que é.
                                $instancias = \App\Support\Monitoramento\TribunalCnj::instancias($item['graus'] ?? []);
                                $precos = $item['precos'] ?? [];
                                $distintos = array_values(array_unique(array_map(
                                    fn ($p) => round((float) $p, 2),
                                    $precos,
                                )));
                                $legenda = $item['descricao'].($instancias !== '' ? ' · '.$instancias : '');
                            @endphp
                            {{-- Divisor só HORIZONTAL no enxuto: a linha vertical entre as colunas
                                 não separava nada que o espaço já não separasse, e fechava a lista
                                 num quadro de planilha. --}}
                            <li @class(['bg-white px-3 py-1.5' => ! $denso, 'py-2 border-b border-gray-100' => $denso])>
                                <div class="flex items-baseline justify-between gap-2">
                                    <span class="text-sm text-gray-900 font-semibold shrink-0">{{ $item['sigla'] }}</span>
                                    @if($denso)
                                        {{-- Celular: tudo na MESMA linha. Em duas linhas por tribunal a
                                             lista media 730px e virava rolagem sem fim; o que se procura
                                             aqui é a sigla, e o resto é confirmação. --}}
                                        <span class="sm:hidden text-[11px] text-gray-500 truncate min-w-0 flex-1">{{ $legenda }}</span>
                                    @endif
                                    @if($precos !== [])
                                        {{-- Um preço por GRAU quando eles divergem, e não a média nem o
                                             menor: no mesmo tribunal um grau pode ser robô próprio (escada
                                             por plano) e o outro a gêmea paga. Mostrar um número só faria a
                                             tela prometer o barato e a fatura cobrar o caro. --}}
                                        {{-- Preço é dado SECUNDÁRIO da linha: em azul negrito ele
                                             disputava a leitura com a sigla, que é o que se procura. --}}
                                        <span class="shrink-0 text-xs font-semibold tabular-nums text-right" style="color: var(--ui-action)">
                                            @if(count($distintos) === 1)
                                                {{ $distintos[0] <= 0 ? 'Incluído' : \App\Support\Dinheiro::brl($distintos[0]) }}
                                            @else
                                                @foreach($precos as $grau => $preco)
                                                    <span class="whitespace-nowrap">{{ $grau }}ª {{ $preco <= 0 ? 'incluída' : \App\Support\Dinheiro::brl($preco) }}</span>@if(! $loop->last)<span class="text-gray-300"> · </span>@endif
                                                @endforeach
                                            @endif
                                        </span>
                                    @endif
                                </div>
                                <div @class(['text-[11px] leading-tight mt-0.5 text-gray-500', 'hidden sm:block' => $denso])>
                                    {{ $item['descricao'] }}@if($instancias !== '')<span class="text-gray-300"> · </span>{{ $instancias }}@endif
                                </div>
                            </li>
                        @endforeach

                        {{-- Contagem ímpar em duas colunas deixa a última célula vazia, e o fundo
                             cinza da grade aparece como um buraco no canto do quadro. A célula
                             branca fecha o retângulo. --}}
                        @if(! $denso && $cobertos->count() % 2 === 1)
                            <li class="bg-white hidden sm:block" aria-hidden="true"></li>
                        @endif
                    </ul>
                    </div>
                @endif
            </div>

            {{-- ── 4. O que NÃO cobrimos ────────────────────────────────────────────────────── --}}
            @isset($limite)
                @if($denso)
                    {{-- Mesma informação, sem o quadro: depois da lista não há concorrência pela
                         atenção, então o ícone âmbar sozinho já marca que ali é ressalva. --}}
                    {{-- Barra à esquerda, não quadro: o âmbar continua marcando a ressalva, sem
                         desenhar mais uma caixa depois de uma lista que já não tem nenhuma. --}}
                    <div class="flex items-start gap-2 pl-3 py-1"
                         style="border-left: 3px solid var(--ui-tint-red-border); background-color: var(--ui-tint-amber-bg)">
                        <svg class="w-3.5 h-3.5 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2"
                             viewBox="0 0 24 24" aria-hidden="true" style="color: var(--ui-tint-amber-text)">
                            <path stroke-linecap="round" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/>
                        </svg>
                        <div class="text-[11px] leading-relaxed space-y-1 pr-2" style="color: var(--ui-tint-amber-text)">{{ $limite }}</div>
                    </div>
                @else
                {{-- Âmbar e sempre depois da lista: o limite é o que o cliente descobre tarde se a
                     tela não disser, e ele só faz sentido depois de ver a lista que ele limita. --}}
                <div class="rounded overflow-hidden" style="border: 1px solid var(--ui-tint-amber-border)">
                    <div class="px-4 py-2 border-b flex items-center gap-2"
                         style="background-color: var(--ui-tint-amber-bg); border-color: var(--ui-tint-amber-border)">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2"
                             viewBox="0 0 24 24" aria-hidden="true" style="color: var(--ui-tint-amber-text)">
                            <path stroke-linecap="round" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/>
                        </svg>
                        <span class="text-[10px] font-semibold uppercase tracking-widest" style="color: var(--ui-tint-amber-text)">
                            O que não cobrimos
                        </span>
                    </div>
                    <div class="px-4 py-3 space-y-2.5" style="background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text)">{{ $limite }}</div>
                </div>
                @endif
            @endisset

            {{-- Bloco livre, para o que não couber no esqueleto. Vazio nas três telas de hoje. --}}
            {{ $slot }}

            {{-- ── 5. Nota fina ─────────────────────────────────────────────────────────────── --}}
            @isset($nota)
                <p class="text-[11px] text-gray-500 leading-relaxed px-1">{{ $nota }}</p>
            @endisset
        </div>

        @unless($denso)
        <div class="border-t border-gray-300 px-4 py-3 flex justify-end shrink-0 bg-white">
            <button type="button" onclick="{{ $fecharJs }}"
                    class="auth-control inline-flex items-center rounded font-medium border border-gray-300 text-gray-700 hover:bg-gray-50">
                Fechar
            </button>
        </div>
        @endunless
    </div>
</div>
