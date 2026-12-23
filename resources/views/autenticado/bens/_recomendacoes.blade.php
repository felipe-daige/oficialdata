@php
    /**
     * Ampliar a busca — as portas de descoberta patrimonial deste alvo, à la carte.
     *
     * 🔴 Substituiu o botão único "Buscar de novo · R$ 3,60", que era o KIT inteiro. Três defeitos
     * dele, todos visíveis no dossiê da Lucia (18 matrículas do ONR, societária já paga):
     *
     * 1. revendia as quatro fontes do kit mesmo quando parte já tinha sido paga;
     * 2. não dizia QUAL base seria consultada — a decisão que separa "acho que tem fazenda" de
     *    "não adianta, veículo não está em base nenhuma daqui";
     * 3. não tinha como oferecer a Pesquisa Prévia do ONR, que é a única porta para imóvel com
     *    matrícula — urbano ou rural, porque o registro não separa zona —
     *    por CPF/CNPJ e cobra POR ESTADO (SP R$ 8,00 · RJ R$ 128,51) — preço único não a comporta.
     *
     * 🔴 **Nada aqui cobra.** O botão monta `/app/consultas?fonte=a,b,c&documento=X` e quem cota,
     * checa saldo, aplica safeguard e debita continua sendo o painel à la carte — um segundo
     * caminho de cobrança para o mesmo produto é onde divergência de preço e estorno duplicado
     * nascem (estado-atual.md §1).
     *
     * 🔴 **A UF da prévia nunca vem escolhida.** Ela é a UF da BUSCA, não a do cadastro do alvo:
     * quem mora em MS pode ter imóvel em SP, e responder pelo usuário protocola no estado errado —
     * emolumento pago no ONR não volta.
     *
     * Spec: docs/produtos/busca-de-bens/estado-atual.md
     */
    $rec = $recomendacoes ?? ['fontes' => [], 'previa' => null, 'total_recomendado' => 0.0, 'tem_recomendacao' => false];
    $recFontes = $rec['fontes'] ?? [];
    $recPrevia = $rec['previa'] ?? null;
    $recPreviaUfs = collect($recPrevia['ufs'] ?? [])->filter(fn ($u) => ! $u['ja_buscada'])->values();
    $recPreviaHistorico = $recPrevia['historico'] ?? [];
    $recPreviaVendavel = ($recPrevia['selecionavel'] ?? false) && $recPreviaUfs->isNotEmpty();
    $recDocumento = $documento ?? '';
    $recBrl = fn ($v) => \App\Support\Dinheiro::brl($v);
    // Estado inicial do rodapé RENDERIZADO no HTML, não montado pelo JS. O `bensRecalcular()` roda
    // logo abaixo e reescreve os três — mas um botão de compra que fica sem preço até o script
    // executar é exatamente o "R$ 0,00 anunciando busca grátis" que a §4 já custou uma vez.
    $recMarcadas = collect($recFontes)->where('recomendada', true)->pluck('chave')->all();
    $recTotalInicial = (float) ($rec['total_recomendado'] ?? 0.0);
    $recHrefInicial = '/app/consultas?documento='.urlencode($recDocumento)
        .($recMarcadas !== [] ? '&fonte='.urlencode(implode(',', $recMarcadas)) : '');
@endphp

{{-- 🔴 Gaveta desde 2026-09-05, e ela DESCEU. Este painel ficava entre a identidade do alvo e a
     lista de bens: quem abria o dossiê para ver o que o documento tem encontrava primeiro uma
     vitrine de seis itens com ~500px de altura, e no celular a primeira tela inteira não continha
     um único bem. A loja não sumiu — mudou de lugar e passou a ser pedida. O resumo (quantas bases
     faltam e o preço de entrada) fica na linha do disparador, e o botão "Ampliar a busca" do
     cabeçalho da tela traz para cá.

     ⚠️ Abre por padrão quando NÃO há bem (`$recAberto`): ali ela não é oferta ao lado de um
     resultado, é a única ação possível na tela. --}}
@php
    $recAberto = $recAberto ?? false;
    $recFaltam = collect($recFontes)->reject(fn ($f) => $f['ja_consultada'])->count();
    $recMenorPreco = collect($recFontes)
        ->filter(fn ($f) => $f['selecionavel'] && ! $f['incluso_no_plano'] && ($f['cota']['cheia'] ?? true) && $f['preco'] > 0)
        ->min('preco');
    $recResumo = array_values(array_filter([
        $recFaltam > 0
            ? $recFaltam.' '.($recFaltam === 1 ? 'base ainda não consultada' : 'bases ainda não consultadas')
            : 'todas as bases do kit já rodaram para este documento',
        $recMenorPreco ? 'a partir de '.$recBrl($recMenorPreco) : null,
        $recPreviaVendavel ? 'Pesquisa Prévia do serviço de registro de imóveis por estado' : null,
    ]));
@endphp

@if($recFontes !== [] || $recPrevia !== null)
    <details id="bensAmpliar" class="group bg-white rounded border border-gray-300 mb-4 overflow-hidden" @if($recAberto) open @endif>

        <summary class="list-none [&::-webkit-details-marker]:hidden cursor-pointer select-none bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center gap-2 hover:bg-gray-100">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"
                 class="shrink-0 text-gray-400 transition-transform group-open:rotate-90">
                <path d="m9 18 6-6-6-6" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span class="min-w-0 flex-1">
                <span class="block text-sm font-semibold text-gray-900">Ampliar a busca</span>
                <span class="block text-sm text-gray-600 leading-relaxed">
                    {{ implode(' · ', $recResumo) }}, nada é consultado sem o seu clique.
                </span>
            </span>
        </summary>

        <div class="divide-y divide-gray-200">
            {{-- Primeiro as selecionáveis. A linha por estado só entra nesse grupo se houver UF disponível. --}}
            @foreach(collect($recFontes)->partition('selecionavel') as $grupoFontes)
                @foreach($grupoFontes as $fonte)
                    @php
                        // Fonte em manutenção continua na lista com a caixa desativada: sumir com ela faria o
                        // usuário concluir que o produto não alcança aquela base — e ela volta a vender
                        // em dias. O motivo vem do catálogo, não de texto escrito aqui.
                        $recLigavel = $fonte['selecionavel'];
                        $recGratis = $fonte['incluso_no_plano'] || $fonte['preco'] <= 0;
                    @endphp
                    <label class="flex items-start gap-2.5 px-4 py-2.5 {{ $recLigavel ? 'cursor-pointer hover:bg-gray-50' : '' }}">
                        <input type="checkbox"
                               class="bens-rec-fonte mt-0.5 h-4 w-4 rounded border-gray-300 shrink-0 {{ $recLigavel ? 'cursor-pointer' : '' }}"
                               value="{{ $fonte['chave'] }}"
                               data-preco="{{ number_format((float) $fonte['preco'], 2, '.', '') }}"
                               @isset($fonte['cota']) data-cota="{{ json_encode($fonte['cota']) }}" @endisset
                               onchange="bensRecalcular()"
                               @checked($fonte['recomendada'])
                               @disabled(! $recLigavel)>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
                                <span class="text-base font-semibold text-gray-900">{{ $fonte['nome'] }}</span>
                                @isset($fonte['cota'])
                                    <x-consultas.selo-cota :cota="$fonte['cota']" />
                                @endisset

                                @if($fonte['ja_consultada'])
                                    {{-- Já paga: fica desmarcada e DIZ quando rodou. Refazer é decisão do
                                         usuário (a base da Receita é mensal, o INPI muda), mas cobra de
                                         novo — marcar por padrão o que já foi pago é vender duas vezes. --}}
                                    <span class="px-1.5 py-0.5 rounded text-sm font-semibold"
                                          style="background-color: var(--ui-tint-green-bg); border: 1px solid var(--ui-tint-green-border); color: var(--ui-tint-green-text)">
                                        Já consultada{{ $fonte['consultado_em'] ? ' · '.$fonte['consultado_em']->format('d/m/Y') : '' }}
                                    </span>
                                @endif

                                @unless($recLigavel)
                                    <span class="px-1.5 py-0.5 rounded text-sm font-semibold"
                                          style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
                                        {{ $fonte['estado_label'] }}
                                    </span>
                                @endunless

                                @if($fonte['sensivel'])
                                    <span class="px-1.5 py-0.5 rounded text-sm font-semibold"
                                          style="background-color: var(--ui-canvas); border: 1px solid var(--ui-border-soft); color: var(--ui-text-soft)"
                                          title="Fonte sensível: o painel pede a finalidade declarada antes de executar.">
                                        Exige finalidade
                                    </span>
                                @endif
                            </div>

                            @if($fonte['descricao'])
                                <p class="text-sm text-gray-500 leading-relaxed mt-0.5">{{ $fonte['descricao'] }}</p>
                            @endif

                            @unless($recLigavel)
                                @if($fonte['motivo_manutencao'])
                                    <p class="text-sm leading-relaxed mt-0.5" style="color: var(--ui-tint-amber-text)">{{ $fonte['motivo_manutencao'] }}</p>
                                @endif
                            @endunless
                        </div>

                        @unless(isset($fonte['cota']))
                            <span class="text-sm font-semibold text-right {{ $recGratis ? 'text-green-700' : 'text-gray-700' }}" style="max-width:38%">
                                @if($fonte['incluso_no_plano'])
                                    Incluída no plano
                                @elseif($fonte['preco'] <= 0)
                                    Grátis
                                @else
                                    {{ $fonte['preco_a_partir_de'] ? 'a partir de ' : '' }}{{ $recBrl($fonte['preco']) }}
                                @endif
                            </span>
                        @endunless
                    </label>
                @endforeach

                {{-- ONR: linha própria porque o preço só existe depois de escolhido o estado. --}}
                @if($recPrevia !== null && $recPreviaVendavel === $loop->first)
                    <div class="px-4 py-2.5">
                        <div class="flex items-start gap-2.5">
                            <input type="checkbox" id="bensPreviaCheck"
                                   class="mt-0.5 h-4 w-4 rounded border-gray-300 shrink-0"
                                   onchange="bensRecalcular()"
                                   @disabled(true)>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
                                    {{-- `<label for>` em vez de embrulhar a linha inteira: aqui dentro
                                         mora um `<select>`, e um label envolvendo-o faria cada clique no
                                         seletor de estado alternar o checkbox. --}}
                                    <label for="bensPreviaCheck" class="text-base font-semibold text-gray-900 cursor-pointer">{{ $recPrevia['nome'] }}</label>
                                    @isset($recPrevia['cota'])
                                        <x-consultas.selo-cota :cota="$recPrevia['cota']" />
                                    @endisset
                                    @if($recPreviaHistorico === [])
                                        <span class="px-1.5 py-0.5 rounded text-sm font-semibold"
                                              style="background-color: var(--ui-tint-action-bg); border: 1px solid var(--ui-tint-action-border); color: var(--ui-tint-action-text)">
                                            Nunca feita para este documento
                                        </span>
                                    @endif
                                    @unless($recPrevia['selecionavel'])
                                        <span class="px-1.5 py-0.5 rounded text-sm font-semibold"
                                              style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
                                            {{ $recPrevia['estado_label'] }}
                                        </span>
                                    @endunless
                                </div>

                                <p class="text-sm text-gray-500 leading-relaxed mt-0.5">
                                    É a única porta que acha imóvel com matrícula, urbano ou rural, a
                                    partir do CPF/CNPJ. Roda por
                                    <strong>estado</strong>: cada UF é um pedido e uma cobrança, e o
                                    emolumento varia 16x entre elas.
                                    <button type="button" onclick="window.abrirCoberturaPrevia && window.abrirCoberturaPrevia()"
                                            class="font-semibold text-blue-700 hover:underline cursor-pointer">Ver a cobertura por estado</button>
                                </p>

                                {{-- 🔴 O que já foi pesquisado, com o estado NOMEADO. "Já feita" sem dizer
                                     onde transformaria uma busca no MS em resposta sobre São Paulo. --}}
                                @if($recPreviaHistorico !== [])
                                    <p class="text-sm leading-relaxed mt-1" style="color: var(--ui-tint-green-text)">
                                        <span class="font-semibold">Já pesquisado:</span>
                                        @foreach($recPreviaHistorico as $i => $feita)
                                            {{ $i > 0 ? ' · ' : '' }}{{ $feita['nome'] }}@if($feita['consultado_em']) ({{ $feita['consultado_em']->format('d/m/Y') }})@endif
                                        @endforeach
                                    </p>
                                @endif

                                @if($recPreviaVendavel)
                                    <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                        <select id="bensPreviaUf" onchange="bensRecalcular()"
                                                class="min-w-0 max-w-full rounded border border-gray-300 px-2 py-2 text-sm text-gray-800 cursor-pointer">
                                            <option value="" data-preco="0">Escolha o estado…</option>
                                            @foreach($recPreviaUfs as $ufOpcao)
                                                <option value="{{ $ufOpcao['uf'] }}" data-preco="{{ number_format((float) $ufOpcao['preco'], 2, '.', '') }}">
                                                    {{ $ufOpcao['nome'] }}: {{ $recBrl($ufOpcao['preco']) }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <span id="bensPreviaAviso" class="text-sm text-gray-500 leading-relaxed">
                                            O estado não vem escolhido de propósito: o imóvel pode estar
                                            fora do estado onde a pessoa mora.
                                        </span>
                                    </div>
                                @elseif($recPrevia['selecionavel'])
                                    <p class="text-sm leading-relaxed mt-1" style="color: var(--ui-tint-amber-text)">
                                        Todos os estados com emolumento medido já foram pesquisados para
                                        este documento.
                                    </p>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif
            @endforeach
        </div>

        {{-- Rodapé: o total e o único botão que sai desta tela. Preço some quando nada está
             marcado — "R$ 0,00" ao lado de um botão de compra anuncia busca grátis, que é a
             reclamação legítima que o `kitInfo['disponivel']` já evitou uma vez (§4). --}}
        <div class="bg-gray-50 px-4 py-2.5 border-t border-gray-200 flex flex-wrap items-center justify-between gap-2">
            <p id="bensRecResumo" class="text-sm text-gray-600 leading-relaxed">
                @if($recMarcadas === [])
                    Marque ao menos uma base para continuar.
                @else
                    {{ count($recMarcadas) === 1 ? '1 base selecionada' : count($recMarcadas).' bases selecionadas' }}
                    · cotação exata e débito acontecem no painel de consultas.
                @endif
            </p>
            {{-- 🔴 `data-no-active` obrigatório: o `setActiveLink` do `layout.js` varre TODO
                 `[data-link]` que não seja botão de classe `btn-*`, tira o `font-semibold` e
                 acrescenta `text-gray-600`. Sem o atributo, o rótulo branco deste botão azul
                 nascia cinza e sem peso — o mesmo defeito que a topbar já documenta. --}}
            <a id="bensRecBotao" href="{{ $recHrefInicial }}" data-link data-no-active
               class="inline-flex items-center px-3 py-2 rounded text-base font-semibold text-white cursor-pointer"
               style="background-color: #1d4ed8; {{ $recMarcadas === [] ? 'opacity: 0.45; pointer-events: none' : '' }}"
               aria-disabled="{{ $recMarcadas === [] ? 'true' : 'false' }}">
                Buscar
                <span id="bensRecTotal" class="ml-1.5 font-normal opacity-80">{{ $recMarcadas === [] ? '' : $recBrl($recTotalInicial) }}</span>
            </a>
        </div>
    </details>

    @include('autenticado.partials.cobertura-previa-onr')

    <script>
        // Um único ponto decide preço, resumo e destino: enquanto o total viesse do servidor e a URL
        // fosse montada no clique, marcar uma fonte mudava o número e não mudava o link (ou o
        // contrário). Aqui a mesma leitura dos checkboxes produz os três.
        function bensRecalcular() {
            var painel = document.getElementById('bensAmpliar');
            if (! painel) { return; }

            var chaves = [];
            var celulas = [];

            painel.querySelectorAll('.bens-rec-fonte').forEach(function (cb) {
                // 🔴 `disabled` é gate de VENDA: fonte em manutenção não entra na conta nem no link,
                // mesmo que algo a marque por código. Mesma regra do prefill de `/app/consultas`.
                if (! cb.checked || cb.disabled) { return; }
                chaves.push(cb.value);
                celulas.push({ alvo: 0, valor: Math.round(100 * Number(cb.dataset.preco || 0)),
                    cota: cb.dataset.cota ? JSON.parse(cb.dataset.cota) : null });
            });
            var estimativa = window.estimarCotaConsultas(celulas);
            var total = estimativa.total / 100;

            var check = document.getElementById('bensPreviaCheck');
            var seletor = document.getElementById('bensPreviaUf');
            var uf = '';

            if (seletor) {
                var opcao = seletor.options[seletor.selectedIndex];
                uf = seletor.value;
                // Escolher o estado É a decisão de comprar: manter o checkbox desligado depois
                // disso obrigaria a dizer a mesma coisa duas vezes. Limpar o estado desliga junto —
                // pedido sem UF é recusado no checkout, e um botão que não executa é pior que um
                // botão ausente.
                if (check) {
                    check.disabled = uf === '';
                    if (uf === '') { check.checked = false; }
                    else if (! check.dataset.tocado) { check.checked = true; }
                }
                if (check && check.checked && uf !== '') {
                    chaves.push('pesquisa_previa_bens');
                    total += parseFloat((opcao && opcao.dataset.preco) || '0');
                } else {
                    uf = '';
                }
            }

            var documento = {!! json_encode($recDocumento) !!};
            var botao = document.getElementById('bensRecBotao');
            var resumo = document.getElementById('bensRecResumo');
            var valor = document.getElementById('bensRecTotal');

            if (botao) {
                botao.href = '/app/consultas?documento=' + encodeURIComponent(documento)
                    + (chaves.length ? '&fonte=' + encodeURIComponent(chaves.join(',')) : '')
                    + (uf ? '&uf=' + encodeURIComponent(uf) : '');
                // Sem nada marcado o botão não vira link morto: ele some do fluxo de clique e o
                // resumo assume a explicação.
                botao.style.opacity = chaves.length ? '' : '0.45';
                botao.style.pointerEvents = chaves.length ? '' : 'none';
                botao.setAttribute('aria-disabled', chaves.length ? 'false' : 'true');
            }

            if (valor) {
                valor.textContent = !chaves.length ? '' : estimativa.cobertas && !total ? 'Na cota' : bensRecBrl(total);
            }

            if (resumo) {
                resumo.textContent = chaves.length === 0
                    ? 'Marque ao menos uma base para continuar.'
                    : (chaves.length === 1 ? '1 base selecionada' : chaves.length + ' bases selecionadas')
                        + ' · cotação exata e débito acontecem no painel de consultas.';
            }
        }

        function bensRecBrl(valor) {
            return 'R$ ' + valor.toFixed(2).replace('.', ',');
        }

        (function () {
            var check = document.getElementById('bensPreviaCheck');
            // Marca que o usuário mexeu no checkbox da prévia: sem isto, trocar de estado depois de
            // desmarcar a linha voltaria a ligá-la sozinha.
            if (check) {
                check.addEventListener('click', function () { check.dataset.tocado = '1'; });
            }
            bensRecalcular();
        })();
    </script>
@endif
