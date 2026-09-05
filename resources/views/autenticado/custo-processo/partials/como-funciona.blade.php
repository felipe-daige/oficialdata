    {{-- Como funciona. Mesmo padrão de atualizacao-judicial/index e risk/index:
         <details> colapsado, aberto por quem quer conferir a conta antes de
         confiar no número. Rótulos de categoria, tipo e frequência saem das
         constantes do PRÓPRIO motor — se ele mudar, este bloco muda junto. --}}
    @php
        $__cats = \App\Services\CustoProcesso\MotorCustoProcesso::CATEGORIA_LABEL;
        $__tipos = \App\Services\CustoProcesso\MotorCustoProcesso::TIPO_LABEL;
        $__freqs = \App\Services\CustoProcesso\MotorCustoProcesso::FREQUENCIA_LABEL;
        $__catalogo = \App\Services\CustoProcesso\CatalogoCustoProcesso::todos();
        $__diasPadrao = \App\Services\CustoProcesso\MotorCustoProcesso::DIAS_UTEIS_MES_PADRAO;
        $__semanasPadrao = number_format(\App\Services\CustoProcesso\MotorCustoProcesso::SEMANAS_MES_PADRAO, 2, ',', '.');
    @endphp
    <details class="bg-white rounded border border-gray-300 border-l-4 mb-6 group" style="border-left-color: #2563eb;">
        <summary class="cursor-pointer px-4 py-3 flex items-center justify-between list-none hover:bg-gray-50">
            <div class="flex items-center gap-2">
                <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span class="text-sm font-semibold text-gray-900">Como funciona o Cálculo de Custo de Processo</span>
            </div>
            <span class="text-[11px] font-semibold text-gray-500 group-open:hidden">Abrir</span>
            <span class="text-[11px] font-semibold text-gray-500 hidden group-open:inline">Fechar</span>
        </summary>

        <div class="border-t border-gray-200 px-4 py-4 space-y-5">

            <p class="text-xs text-gray-600 leading-relaxed">
                Esta tela responde a uma pergunta só: <strong>quanto vou gastar se aceitar este processo</strong>.
                Você descreve o período, lança as linhas de custo com o valor que cada uma tem
                <em>na sua banca</em>, e a tela soma tudo ao longo do tempo — com a conta de cada linha aberta,
                exportável em PDF e Excel.
            </p>

            {{-- 0. O que a calculadora NÃO faz. Vem primeiro de propósito: é a
                 decisão de produto que explica por que não existe campo de
                 "horas faturáveis" nem de encargos trabalhistas. --}}
            <div class="rounded border px-3 py-2.5" style="background-color: var(--ui-tint-amber-bg); border-color: var(--ui-tint-amber-border);">
                <p class="text-[11px] font-semibold uppercase tracking-wide mb-1" style="color: var(--ui-tint-amber-text);">O que ela não faz</p>
                <p class="text-xs leading-relaxed" style="color: var(--ui-tint-amber-text);">
                    A calculadora <strong>não infere nada sobre o seu escritório</strong>. Ela não estima seu
                    aproveitamento de tempo, não deduz custo-hora a partir de salário e encargos, e não decide
                    sozinha que fatia da sua estrutura pertence a este processo. Esses números dependem da
                    realidade da sua banca e só você os tem. <strong>Ela fornece os campos; você preenche os
                    valores.</strong> O único ajuste de proporção é a alocação — e ela é um botão seu.
                </p>
            </div>

            {{-- 1. Período --}}
            <div>
                <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-2">1. O período manda em tudo</p>
                <p class="text-xs text-gray-600 leading-relaxed mb-2">
                    Você informa por <strong>quantos meses</strong> espera cuidar do processo. Toda linha recorrente
                    ou por hora é multiplicada por esse período (ou por um recorte dele). Junto vêm dois
                    multiplicadores de tempo, <strong>editáveis e à vista</strong>:
                </p>
                <ul class="text-xs text-gray-600 leading-relaxed space-y-1 list-disc pl-4">
                    <li><strong>Dias úteis por mês</strong> — padrão {{ $__diasPadrao }}. Converte horas <em>por dia</em> em horas no mês.</li>
                    <li><strong>Semanas por mês</strong> — padrão {{ $__semanasPadrao }} (52 ÷ 12). Converte horas <em>por semana</em> em horas no mês.</li>
                </ul>
                <p class="text-[11px] text-gray-500 leading-relaxed mt-2">
                    Eles ficam visíveis porque são premissa, não regra: se sua banca conta 22 dias, troque.
                    Escondidos, o total não fecharia com a sua conta de cabeça e o número perderia serventia.
                </p>
            </div>

            {{-- 2. Tipos de linha --}}
            <div>
                <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-2">2. Cada custo entra como uma linha, de um dos três tipos</p>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="py-1.5 text-left font-semibold text-gray-500">Tipo</th>
                                <th class="py-1.5 text-left font-semibold text-gray-500">Para quê</th>
                                <th class="py-1.5 text-left font-semibold text-gray-500">O valor unitário é</th>
                                <th class="py-1.5 text-left font-semibold text-gray-500">A conta</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="border-b border-gray-100">
                                <td class="py-1.5 font-semibold text-gray-800">{{ $__tipos['hora'] }}</td>
                                <td class="py-1.5 text-gray-600">Gente trabalhando no processo</td>
                                <td class="py-1.5 text-gray-600">R$ por hora</td>
                                <td class="py-1.5 text-gray-600 font-mono text-[11px]">pessoas × horas × frequência × meses × R$/h</td>
                            </tr>
                            <tr class="border-b border-gray-100">
                                <td class="py-1.5 font-semibold text-gray-800">{{ $__tipos['recorrente'] }}</td>
                                <td class="py-1.5 text-gray-600">Custo fixo que se repete todo mês</td>
                                <td class="py-1.5 text-gray-600">R$ por mês</td>
                                <td class="py-1.5 text-gray-600 font-mono text-[11px]">quantidade × R$/mês × meses</td>
                            </tr>
                            <tr class="border-b border-gray-100">
                                <td class="py-1.5 font-semibold text-gray-800">{{ $__tipos['avulso'] }}</td>
                                <td class="py-1.5 text-gray-600">Desembolso pontual (custas, perícia, viagem)</td>
                                <td class="py-1.5 text-gray-600">R$ por unidade</td>
                                <td class="py-1.5 text-gray-600 font-mono text-[11px]">quantidade × R$</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="text-[11px] text-gray-500 leading-relaxed mt-2">
                    A conta de cada linha aparece escrita por extenso na tela, ao lado do valor. Você confere sem refazer.
                </p>
            </div>

            {{-- 3. Frequência --}}
            <div>
                <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-2">3. Frequência — só nas linhas por hora</p>
                <p class="text-xs text-gray-600 leading-relaxed mb-2">
                    Diz em que ritmo as horas se repetem. É o que transforma "4 horas" em "4 horas durante 18 meses":
                </p>
                <ul class="text-xs text-gray-600 leading-relaxed space-y-1 list-disc pl-4">
                    <li><strong>{{ ucfirst($__freqs['dia']) }}</strong> — multiplica por dias úteis × meses</li>
                    <li><strong>{{ ucfirst($__freqs['semana']) }}</strong> — multiplica por semanas/mês × meses</li>
                    <li><strong>{{ ucfirst($__freqs['mes']) }}</strong> — multiplica pelos meses</li>
                    <li><strong>{{ ucfirst($__freqs['total']) }}</strong> — não multiplica por nada: é o esforço fechado que você já estimou (ex.: 30 h para redigir a inicial)</li>
                </ul>
                <p class="text-[11px] text-gray-500 leading-relaxed mt-2">
                    Use <em>{{ $__freqs['total'] }}</em> para tarefas de uma vez só (petição inicial, recurso, sustentação) e
                    <em>{{ $__freqs['semana'] }}</em> ou <em>{{ $__freqs['mes'] }}</em> para o acompanhamento de rotina.
                </p>
            </div>

            {{-- 4. Recorte do período --}}
            <div>
                <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-2">4. Nem todo custo dura o processo inteiro</p>
                <p class="text-xs text-gray-600 leading-relaxed">
                    Cada linha tem <strong>mês de início</strong> e <strong>duração própria</strong>. O perito que atua por
                    2 meses não é cobrado pelos 48 do processo; o preparo recursal cai no mês em que o recurso sai.
                    Se você deixar a duração em branco, a linha vale do mês de início até o fim do período.
                </p>
                <p class="text-[11px] text-gray-500 leading-relaxed mt-2">
                    É isso também que alimenta o <strong>fluxo mensal</strong>: linhas por hora e mensais diluem por igual
                    nos meses que ocupam, e as avulsas caem inteiras no mês de início.
                </p>
            </div>

            {{-- 5. Alocação --}}
            <div>
                <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-2">5. Alocação — quanto deste custo é deste processo</p>
                <p class="text-xs text-gray-600 leading-relaxed">
                    Percentual por linha, <strong>100% por padrão</strong>. Serve para o custo compartilhado: se você toca
                    30 processos, o aluguel inteiro não é deste caso. Coloque a fatia que julgar justa — a tela mostra o
                    valor bruto e o valor já alocado lado a lado, então a conta continua auditável.
                </p>
                <p class="text-[11px] text-gray-500 leading-relaxed mt-2">
                    A calculadora não sugere um percentual, e isso é proposital: ela não sabe quantos processos você
                    toca nem como sua banca rateia. Nas linhas de equipe dedicadas ao caso, deixe 100%.
                </p>
            </div>

            {{-- 6. Reembolsável --}}
            <div>
                <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-2">6. Reembolsável — sai do caixa, mas volta</p>
                <p class="text-xs text-gray-600 leading-relaxed">
                    Marque as linhas que o cliente adianta ou devolve (custas, perícia, viagem). Elas continuam somando
                    no total — porque o dinheiro sai do seu bolso na hora — mas a tela separa dois números:
                </p>
                <ul class="text-xs text-gray-600 leading-relaxed space-y-1 list-disc pl-4 mt-2">
                    <li><strong>Custo total no período</strong> — tudo que você desembolsa</li>
                    <li><strong>Custo líquido</strong> — o que de fato não volta: total menos reembolsável</li>
                </ul>
            </div>

            {{-- 7. Categorias --}}
            <div>
                <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-2">7. Categorias e o catálogo de linhas</p>
                <p class="text-xs text-gray-600 leading-relaxed mb-2">
                    O editor traz um catálogo de linhas prontas — <strong>com descrição e formato, sem valor</strong>.
                    Você adiciona com um clique e digita quanto custa na sua banca:
                </p>
                <ul class="text-xs text-gray-600 leading-relaxed space-y-1 list-disc pl-4">
                    @foreach($__catalogo as $__slug => $__grupo)
                        <li>
                            <strong>{{ $__grupo['rotulo'] }}</strong> ({{ count($__grupo['itens']) }} linhas sugeridas) — {{ $__grupo['nota'] }}
                        </li>
                    @endforeach
                </ul>
                <p class="text-[11px] text-gray-500 leading-relaxed mt-2">
                    Nenhuma sugestão traz preço preenchido. Sugerir R$/hora de advogado seria a mesma inferência que a
                    calculadora recusa fazer.
                </p>
            </div>

            {{-- 8. O que sai --}}
            <div>
                <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-2">8. O que a tela devolve</p>
                <ul class="text-xs text-gray-600 leading-relaxed space-y-1 list-disc pl-4">
                    <li><strong>Custo total no período</strong> e <strong>custo líquido</strong> (descontado o reembolsável)</li>
                    <li><strong>Quebra por categoria</strong>, com percentual de cada uma sobre o total</li>
                    <li><strong>Total de horas de equipe</strong> no período</li>
                    <li><strong>Média por mês</strong> e <strong>fluxo mensal</strong> — quando o dinheiro sai, mês a mês, com acumulado</li>
                    <li><strong>Memória linha a linha</strong>, com a multiplicação escrita por extenso</li>
                    <li>Exportação em <strong>PDF</strong> e <strong>Excel</strong> (3 abas: custos, resumo e fluxo)</li>
                </ul>
            </div>

            {{-- 9. Escopo --}}
            <div class="rounded border border-gray-200 bg-gray-50 px-3 py-2.5">
                <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Escopo — o que fica de fora</p>
                <ul class="text-xs text-gray-600 leading-relaxed space-y-1 list-disc pl-4">
                    <li>Isto é <strong>estimativa de custo, não proposta de honorário</strong>. A tela não sugere preço nem margem.</li>
                    <li>Não calcula risco de sucumbência, probabilidade de êxito nem valor da causa.</li>
                    <li>Não corrige valores no tempo: R$ 1.000 no mês 1 e no mês 40 somam igual. Para trazer valores de datas diferentes para uma data só, use a <strong>Atualização de Débito Judicial</strong> — é a calculadora irmã, e as duas são <strong>independentes</strong>: nenhum total de uma entra na outra.</li>
                    <li>Os valores são os que <strong>você</strong> informou. A qualidade da estimativa é a qualidade das suas premissas.</li>
                </ul>
            </div>

        </div>
    </details>
