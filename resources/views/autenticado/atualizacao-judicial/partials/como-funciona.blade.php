    {{-- Como funciona. Mesmo padrão de risk/index e bi/index: <details> colapsado,
         aberto por quem quer conferir a conta antes de confiar no número. Os rótulos
         e a base legal saem das PRÓPRIAS classes de regime — se o motor mudar, este
         bloco muda junto, sem ninguém lembrar de reescrever texto. --}}
    <details class="bg-white rounded border border-gray-300 border-l-4 mb-6 group" style="border-left-color: #2563eb;">
        <summary class="cursor-pointer px-4 py-3 flex items-center justify-between list-none hover:bg-gray-50">
            <div class="flex items-center gap-2">
                <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span class="text-sm font-semibold text-gray-900">Como funciona a Atualização de Débito Judicial</span>
            </div>
            <span class="text-sm font-semibold text-gray-500 group-open:hidden">Abrir</span>
            <span class="text-sm font-semibold text-gray-500 hidden group-open:inline">Fechar</span>
        </summary>

        <div class="border-t border-gray-200 px-4 py-4 space-y-5">

            <p class="text-sm text-gray-600 leading-relaxed">
                Esta tela responde a uma pergunta só: <strong>quanto vale hoje um valor que é de outra data</strong>.
                Você lança as parcelas do processo com as datas de cada uma, escolhe o regime de correção, e a tela
                devolve o valor atualizado com <strong>memória de cálculo linha a linha</strong> — exportável em PDF e Excel.
                Nada aqui consome saldo: as séries de índice vêm de fontes públicas gratuitas.
            </p>

            {{-- 1. Lançamentos --}}
            <div>
                <p class="text-sm font-semibold text-gray-500 mb-2">1. O que você lança</p>
                <p class="text-sm text-gray-600 leading-relaxed mb-2">
                    O cálculo é uma lista de lançamentos. Cada um tem tipo, valor e data. O tipo decide
                    <strong>onde o valor entra na conta</strong> e <strong>se ele rende juros</strong>:
                </p>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="py-1.5 text-left font-semibold text-gray-500">Tipo</th>
                                <th class="py-1.5 text-left font-semibold text-gray-500">O que é</th>
                                <th class="py-1.5 text-center font-semibold text-gray-500">Corrige?</th>
                                <th class="py-1.5 text-center font-semibold text-gray-500">Rende juros?</th>
                                <th class="py-1.5 text-left font-semibold text-gray-500">Entra em</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="border-b border-gray-100">
                                <td class="py-1.5 font-semibold text-gray-800">Débito</td>
                                <td class="py-1.5 text-gray-600">O que é devido (condenação, parcela, dano)</td>
                                <td class="py-1.5 text-center text-gray-600">Sim</td>
                                <td class="py-1.5 text-center text-gray-600">Sim</td>
                                <td class="py-1.5 text-gray-600">Soma no principal</td>
                            </tr>
                            <tr class="border-b border-gray-100">
                                <td class="py-1.5 font-semibold text-gray-800">Crédito</td>
                                <td class="py-1.5 text-gray-600">O que já foi pago ou deve ser abatido</td>
                                <td class="py-1.5 text-center text-gray-600">Sim</td>
                                <td class="py-1.5 text-center text-gray-600">Sim</td>
                                <td class="py-1.5 text-gray-600">Subtrai do principal</td>
                            </tr>
                            <tr class="border-b border-gray-100">
                                <td class="py-1.5 font-semibold text-gray-800">Custas</td>
                                <td class="py-1.5 text-gray-600">Custas processuais</td>
                                <td class="py-1.5 text-center text-gray-600">Sim</td>
                                <td class="py-1.5 text-center font-semibold text-gray-800">Não</td>
                                <td class="py-1.5 text-gray-600">Fora do principal, só no total geral</td>
                            </tr>
                            <tr class="border-b border-gray-100">
                                <td class="py-1.5 font-semibold text-gray-800">Despesas</td>
                                <td class="py-1.5 text-gray-600">Perícia, diligência, reembolsos</td>
                                <td class="py-1.5 text-center text-gray-600">Sim</td>
                                <td class="py-1.5 text-center font-semibold text-gray-800">Não</td>
                                <td class="py-1.5 text-gray-600">Fora do principal, só no total geral</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="text-sm text-gray-500 leading-relaxed mt-2">
                    Custas e despesas ficam <strong>fora da base de honorários</strong> de propósito — corrigem, mas não
                    rendem juros nem viram percentual de honorário.
                </p>
            </div>

            {{-- 2. As duas datas --}}
            <div>
                <p class="text-sm font-semibold text-gray-500 mb-2">2. Cada lançamento tem duas datas — e elas são independentes</p>
                <ul class="text-sm text-gray-600 leading-relaxed space-y-1 list-disc pl-4">
                    <li><strong>Data</strong> — a data-base da <strong>correção monetária</strong>. É de quando o valor é.</li>
                    <li><strong>Início dos juros</strong> — de quando os <strong>juros</strong> passam a correr (citação, evento danoso, vencimento). Se ficar vazio, os juros correm desde a data-base.</li>
                </ul>
                <p class="text-sm text-gray-500 leading-relaxed mt-2">
                    Elas quase nunca coincidem em dano moral e em responsabilidade civil, e é por isso que são
                    dois campos e não um. Preencher só a primeira faz os juros correrem desde a data-base — confira se é isso mesmo que a sentença diz.
                </p>
            </div>

            {{-- 3. Regimes --}}
            @php
                // Puxado das classes: rotulo() e baseLegal() são strings puras, sem I/O.
                $__fabricaRegimes = app(\App\Services\Correcao\Regime\RegimeFactory::class);
                $__regimes = [
                    'taxa_legal' => 'Padrão da tela. É a regra legal vigente para dívida civil sem índice pactuado.',
                    'tema810' => 'Condenações contra a Fazenda Pública no período em que o Tema 810 rege.',
                    'selic_pura' => 'Quando a decisão manda usar só a SELIC — ela já embute correção e juros, então os juros aparecem zerados.',
                    'ipca_puro' => 'Quando a sentença manda corrigir só pelo IPCA do IBGE, sem juros (ou com os juros tratados à parte).',
                    'personalizado' => 'Quando a sentença ou o contrato fixa índice e juros próprios, ou muda de regra no meio do caminho.',
                ];
            @endphp
            <div>
                <p class="text-sm font-semibold text-gray-500 mb-2">3. Os cinco regimes de correção</p>
                <div class="space-y-2">
                    @foreach($__regimes as $__slug => $__quando)
                        @php $__r = $__fabricaRegimes->criar($__slug); @endphp
                        <div class="border-l-2 border-gray-200 pl-3">
                            <p class="text-sm font-semibold text-gray-800">{{ $__r->rotulo() }}</p>
                            <p class="text-sm text-gray-600 leading-relaxed">{{ $__r->baseLegal() }}</p>
                            <p class="text-sm text-gray-500 leading-relaxed"><span class="font-semibold">Quando usar:</span> {{ $__quando }}</p>
                        </div>
                    @endforeach
                </div>
                <p class="text-sm text-gray-500 leading-relaxed mt-2">
                    A <strong>Taxa Legal</strong> só vale a partir de <strong>30/08/2024</strong>. Se algum lançamento for
                    anterior a essa data, a tela avisa na hora — o período de antes normalmente pede o Tema 810.
                </p>
            </div>

            {{-- 4. Personalizado / fases --}}
            @php
                $__ec113 = \Illuminate\Support\Carbon::parse(\App\Services\Correcao\PresetSentenca::EC_113)->format('d/m/Y');
                $__tema810 = \Illuminate\Support\Carbon::parse(\App\Services\Correcao\PresetSentenca::TEMA_810)->format('d/m/Y');
                $__poupNova = \Illuminate\Support\Carbon::parse(\App\Services\Correcao\PresetSentenca::POUPANCA_SERIE)->format('d/m/Y');
            @endphp
            <div>
                <p class="text-sm font-semibold text-gray-500 mb-2">4. Regime personalizado: a linha do tempo em fases</p>
                <p class="text-sm text-gray-600 leading-relaxed mb-2">
                    Processo antigo raramente segue uma regra só do começo ao fim. No regime personalizado você monta
                    <strong>fases</strong>: cada uma vale de uma data em diante, com seu próprio índice e seus próprios juros
                    (taxa fixa ao mês, simples ou composta, ou juros indexados a uma série como a poupança). A primeira fase
                    é sempre aberta — vale desde a data-base do lançamento.
                </p>
                <p class="text-sm text-gray-600 leading-relaxed mb-2">
                    Os <strong>presets</strong> montam essa linha do tempo por você, a partir de contra quem é a ação, já com os marcos nas datas certas:
                </p>
                <ul class="text-sm text-gray-600 leading-relaxed space-y-1 list-disc pl-4">
                    <li><strong>Contra particular</strong> — índice da sentença + 1% a.m., virando <strong>SELIC única</strong> em {{ $__ec113 }} (EC 113/2021).</li>
                    <li><strong>Contra a Fazenda</strong> — TR + 0,5% a.m. (art. 1º-F da Lei 9.494/97), TR + juros da poupança a partir de {{ $__poupNova }} (Lei 12.703), virando <strong>IPCA-E + poupança</strong> em {{ $__tema810 }} (Tema 810), e <strong>SELIC única</strong> em {{ $__ec113 }} (EC 113/2021).</li>
                </ul>
                <p class="text-sm text-gray-500 leading-relaxed mt-2">
                    Preset é <strong>template editável, não veredito</strong>: ele preenche as fases e você confere contra
                    a sentença do caso antes de fechar o número.
                </p>
            </div>

            {{-- 5. A ordem das contas --}}
            <div>
                <p class="text-sm font-semibold text-gray-500 mb-2">5. A ordem em que a conta é feita</p>
                <p class="text-sm text-gray-600 leading-relaxed mb-2">
                    A ordem importa, e é sempre esta:
                </p>
                <ol class="text-sm text-gray-600 leading-relaxed space-y-1.5 list-decimal pl-4">
                    <li>Cada lançamento é corrigido da sua data até a data-alvo: <span class="font-mono text-sm">corrigido = valor × (índice do mês final ÷ índice do mês anterior ao da data-base)</span> — a inflação do próprio mês da data-base entra, como na Calculadora do Cidadão do Banco Central.</li>
                    <li>Os juros incidem <strong>sobre o valor já corrigido</strong>, nunca sobre o valor original.</li>
                    <li><span class="font-mono text-sm">principal = (débitos corrigidos + juros) − (créditos corrigidos + juros)</span>.</li>
                    <li>A <strong>multa</strong> é um percentual sobre o principal. A opção "multa sobre juros" decide se a base inclui os juros ou só os valores corrigidos.</li>
                    <li>Os <strong>honorários</strong> saem de uma base própria: o principal (nunca negativo) e, se você marcar, mais a multa.</li>
                    <li><span class="font-mono text-sm">total geral = principal + multa + custas e despesas corrigidas</span>.</li>
                </ol>
                <div class="mt-2 rounded border px-3 py-2" style="background-color: var(--ui-tint-amber-bg); border-color: var(--ui-tint-amber-border);">
                    <p class="text-sm leading-relaxed" style="color: var(--ui-tint-amber-text);">
                        <strong>Honorários não entram no total geral.</strong> Eles aparecem calculados ao lado, separados,
                        porque quem paga o principal e quem recebe o honorário raramente são a mesma conta. Somar os dois
                        num número só é o erro clássico dessa planilha — a tela se recusa a fazer isso por você.
                    </p>
                </div>
            </div>

            {{-- 6. Honorários --}}
            <div>
                <p class="text-sm font-semibold text-gray-500 mb-2">6. Os dois honorários</p>
                <ul class="text-sm text-gray-600 leading-relaxed space-y-1 list-disc pl-4">
                    <li><strong>Sucumbenciais</strong> — os que a parte vencida paga.</li>
                    <li><strong>Contratados</strong> — os combinados com o cliente.</li>
                </ul>
                <p class="text-sm text-gray-600 leading-relaxed mt-2">
                    Cada um é, à sua escolha, <strong>percentual sobre a base</strong> ou <strong>valor fixo</strong>. São
                    calculados de forma independente e nunca somados entre si. Se os pagamentos superarem o débito, a base
                    fica em zero — pagamento a maior não gera honorário negativo.
                </p>
                <p class="text-sm text-gray-500 leading-relaxed mt-2">
                    O honorário desta tela é <strong>derivado do valor atualizado do processo</strong>. Para honorário que
                    não depende de um débito atualizado — tabela, contrato, êxito, arbitramento — o lugar é a calculadora de honorários.
                </p>
            </div>

            {{-- 7. Índices --}}
            <div>
                <p class="text-sm font-semibold text-gray-500 mb-2">7. De onde vêm os índices</p>
                <p class="text-sm text-gray-600 leading-relaxed">
                    <strong>IPCA direto do IBGE</strong> (SIDRA, tabela 1737, número-índice), com o IPEADATA de reserva. Demais séries oficiais do <strong>IPEADATA</strong> (INPC, IGP-M, IGP-DI, INCC-DI, IPCA-E, SELIC) e do
                    <strong>Banco Central</strong> (poupança, TR, CDI, TJLP). Ficam em cache por 24h; se a fonte cair, a tela
                    usa a última série gravada no banco em vez de falhar.
                </p>
            </div>

            {{-- 8. Limites honestos --}}
            <div>
                <p class="text-sm font-semibold text-gray-500 mb-2">8. O que esperar nos casos de borda</p>
                <ul class="text-sm text-gray-600 leading-relaxed space-y-1.5 list-disc pl-4">
                    <li><strong>Índice do mês ainda não publicado</strong> — o cálculo corrige até o último mês disponível e
                        marca o resultado como <strong>defasado</strong>, dizendo até que mês foi. Não inventa projeção.</li>
                    <li><strong>Fonte indisponível e banco vazio</strong> — os valores saem <strong>nominais</strong> (sem correção),
                        com aviso explícito. A tela nunca entrega um número corrigido sem ter o índice.</li>
                    <li><strong>Correção é por mês cheio</strong> — usa o número-índice do mês da data-base e o do mês-alvo.
                        Já os <strong>juros são pro rata die</strong>: taxa mensal ÷ 30 × dias corridos.</li>
                    <li><strong>Data-alvo anterior à data do lançamento</strong> — correção e juros ficam zerados para aquela linha.</li>
                    <li><strong>Tudo em centavos inteiros</strong>, nunca em ponto flutuante, com arredondamento só na apresentação.</li>
                </ul>
            </div>

            {{-- 9. Escopo --}}
            <div class="rounded border px-3 py-2" style="background-color: var(--ui-surface-muted); border-color: var(--ui-border-soft);">
                <p class="text-sm text-gray-600 leading-relaxed">
                    <strong>O que esta tela não é:</strong> não é parecer nem substitui a conferência contra a sentença. Ela
                    aplica com precisão a regra que <em>você</em> escolheu — escolher a regra errada produz um número errado
                    com a mesma precisão. A memória de cálculo existe exatamente para isso ser conferível linha a linha.
                    Salvar é opcional: serve para reabrir e reexportar depois.
                </p>
            </div>

        </div>
    </details>
