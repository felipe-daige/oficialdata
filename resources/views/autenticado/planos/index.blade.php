@php
    $temAssinaturaAtiva = $assinaturaAtual && in_array($assinaturaAtual->status, ['ativa', 'inadimplente']);

    // Cor de AÇÃO do DS (docs/plataforma/design-system/README.md): navy da marca.
    $corAcao = '#1e4679';
    $corDestaque = '#f5f9fd';

    // ── Colunas, linhas e faixa saem de App\Support\Planos\MatrizPlanos, a MESMA fonte da página
    // pública de preços. Enquanto cada tela derivava os valores do seu próprio bloco `@php`, as
    // duas divergiram: a pública omitia frequência de varredura e retenção do histórico, e ninguém
    // percebeu, porque quem edita esta tela não abre a landing.
    //
    // 🔴 Atributo novo entra na classe, nunca aqui.
    //
    // A matriz existe porque o card antigo repetia 15 bullets por plano (90 linhas na tela) para
    // diferenciar os atributos; mostrar cada atributo uma vez e comparar na horizontal é o que o
    // comprador B2B faz de fato ao escolher tier.
    $colunas = \App\Support\Planos\MatrizPlanos::colunas($planos, $planoAtualCodigo);
    $grupos = \App\Support\Planos\MatrizPlanos::grupos();
    $inclusoEmTodos = \App\Support\Planos\MatrizPlanos::inclusoEmTodos();
@endphp

<div class="min-h-screen bg-gray-100">
    {{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
         tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8 space-y-4">

        @if($planoAtualCodigo === \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO)
            @php
                $acordo = $assinaturaAtual->acordo_personalizado ?? [];
            @endphp
            <div class="rounded border border-gray-300 bg-white p-4">
                <h2 class="text-base font-semibold text-gray-900">Acordo personalizado</h2>
                <p class="mt-1 text-sm text-gray-600">Consultas: {{ ['normal' => 'tabela normal', 'custo' => 'preço de custo', 'cortesia' => 'cortesia'][$acordo['modo_consultas'] ?? 'cortesia'] }}{{ ! empty($acordo['fontes']) ? ', com condições específicas por fonte' : '' }}. Confira o valor antes de consultar.</p>
                <p class="mt-1 text-sm text-gray-600">Mensalidade:
                    {{ isset($acordo['mensalidade_centavos']) ? 'R$ '.number_format($acordo['mensalidade_centavos'] / 100, 2, ',', '.').'/mês' : 'a definir' }}.
                    {{ ! empty($acordo['termina_em']) ? 'Válido até '.\Carbon\Carbon::parse($acordo['termina_em'])->format('d/m/Y H:i').'.' : 'Sem prazo definido.' }}
                </p>
            </div>
        @endif

        <x-abas-pagina familia="financeiro" atual="planos"
            descricao="Mensalidade com cota mensal de consultas, certidões e processos, além de assentos de equipe. Tokens, webhook e integração por API estão disponíveis a partir do Pro." />

        @php
            $donoTrial = auth()->user()->accountOwner();
        @endphp
        @if($donoTrial->hasActiveTrial())
            <div class="rounded border border-gray-300 bg-white p-4">
                <h2 class="text-base font-semibold text-gray-900">Trial Corporativo até {{ $donoTrial->trial_expires_at->format('d/m/Y H:i') }}</h2>
                <p class="mt-1 text-sm text-gray-600">Benefícios, preços e limites do Corporativo, com {{ \App\Support\Dinheiro::brl($donoTrial->trial_credits_granted) }} de saldo inicial. O saldo mensal da assinatura não faz parte do trial. Ao vencer, vale sua assinatura contratada ou o plano Gratuito.</p>
            </div>
        @endif

        {{-- O ciclo é um controle da TABELA, não uma seção — por isso ele fica colado nela, à
             direita, e não numa linha própria. O título saiu daqui: quem nomeia a tela agora é
             a aba ativa da faixa acima. --}}
        <div class="flex flex-wrap items-end justify-end gap-3">
            <div class="flex items-center gap-2">
                <span class="text-sm font-semibold text-gray-600">Ciclo</span>
                <div class="inline-flex items-center gap-0.5 rounded border border-gray-300 bg-white p-0.5">
                    <label class="cursor-pointer">
                        <input type="radio" name="ciclo" value="mensal" checked class="sr-only">
                        <span data-ciclo-opcao="mensal" class="block px-3 py-1.5 rounded text-sm font-semibold transition-colors">Mensal</span>
                    </label>
                    <label class="cursor-pointer">
                        <input type="radio" name="ciclo" value="anual" class="sr-only">
                        <span data-ciclo-opcao="anual" class="block px-3 py-1.5 rounded text-sm font-semibold transition-colors whitespace-nowrap">Anual −17%</span>
                    </label>
                </div>
            </div>
        </div>

        {{-- Minha assinatura (quando ativa/inadimplente) --}}
        @if($temAssinaturaAtiva)
            <div class="bg-white rounded border border-gray-300 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gray-700">
                    <span class="text-base font-semibold text-gray-900">Sua assinatura</span>
                    <span class="font-semibold text-gray-900">{{ $assinaturaAtual->plan->nome ?? '—' }}</span>
                    <span class="text-sm text-gray-500">ciclo {{ $assinaturaAtual->ciclo }}</span>
                    @if($assinaturaAtual->status === 'inadimplente')
                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: #b91c1c">Pagamento pendente</span>
                    @else
                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: #047857">Ativa</span>
                    @endif
                    @if($assinaturaAtual->renova_em)
                        <span class="text-sm text-gray-500">· próxima cobrança {{ $assinaturaAtual->renova_em->format('d/m/Y') }}</span>
                    @endif
                </div>
                <button type="button" id="assinatura-cancelar" class="px-3 py-2 text-sm font-semibold rounded border border-gray-300 text-gray-700 hover:bg-gray-50">Cancelar assinatura</button>
            </div>
        @endif

        {{-- ── Matriz comparativa.
             `overflow-x-auto` com a primeira coluna em `sticky left-0` mantém o nome do atributo
             visível enquanto se rola pelos seis tiers — é o que faz a tabela sobreviver a 390px
             sem virar seis cards empilhados de novo. --}}
        {{-- Abaixo de lg só cabe pouco mais de uma coluna de plano por vez. Os chips levam direto
             ao tier escolhido em vez de exigir arrastar às cegas por seis colunas. --}}
        <div class="xl:hidden flex items-center gap-2 overflow-x-auto pb-1" data-planos-chips>
            <span class="shrink-0 text-sm font-semibold text-gray-600">Ver plano</span>
            @foreach($colunas as $codigo => $col)
                <button type="button" data-plano-chip="{{ $codigo }}"
                    class="shrink-0 px-2.5 py-0.5 rounded border border-gray-300 bg-white text-gray-700 text-sm font-semibold">{{ $col['nome'] }}</button>
            @endforeach
        </div>

        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="overflow-x-auto" data-planos-scroll data-plano-inicial="{{ $temAssinaturaAtiva && isset($colunas[$planoAtualCodigo]) ? $planoAtualCodigo : 'profissional' }}">
                {{-- Larguras por breakpoint: no mobile a coluna de plano ocupa quase toda a viewport
                     (rótulo 140 + plano 210 ≈ 350 de 356 úteis), então a rolagem para numa coluna
                     inteira em vez de deixar meia coluna cortada na borda. --}}
                <table class="w-full min-w-[1400px] sm:min-w-[944px] border-collapse text-left">
                    <thead>
                        <tr>
                            <th scope="col" class="sticky left-0 z-10 bg-white w-[140px] min-w-[140px] sm:w-[176px] sm:min-w-[176px] px-4 py-3 border-b border-gray-200 align-bottom">
                                <span class="text-base font-semibold text-gray-900">Comparativo</span>
                            </th>
                            @foreach($colunas as $codigo => $col)
                                {{-- Cada fatia do cabeçalho tem altura fixa (selo, nome, preço, nota, CTA, rodapé)
                                     para que as seis colunas alinhem linha a linha mesmo quando só uma delas
                                     carrega o aviso de teto do Mercado Pago. --}}
                                <th scope="col" data-plano-col="{{ $codigo }}"
                                    class="w-[210px] min-w-[210px] sm:w-[128px] sm:min-w-[128px] px-2.5 pt-3 pb-3 border-b border-gray-200 border-l border-gray-200 align-top"
                                    @if($col['is_recomendado'] || $col['is_melhor_custo']) style="background-color: {{ $corDestaque }}" @endif>

                                    {{-- Altura FIXA para as seis colunas alinharem o nome do plano na mesma
                                         linha, com ou sem selo. `h-4` era a altura do próprio selo: ele
                                         preenchia a caixa inteira e encostava no nome do plano logo abaixo,
                                         sem folga nenhuma. A caixa precisa ser maior que o selo, não do
                                         tamanho dele. --}}
                                    <div class="h-5 mb-2.5">
                                        @if($col['is_atual'])
                                            <span class="px-1.5 py-0.5 rounded text-sm font-semibold text-white" style="background-color: #047857">Plano atual</span>
                                        @elseif($col['is_recomendado'])
                                            <span class="px-1.5 py-0.5 rounded text-sm font-semibold text-white" style="background-color: {{ $corAcao }}">Recomendado</span>
                                        @elseif($col['is_melhor_custo'])
                                            <span class="px-1.5 py-0.5 rounded text-sm font-semibold text-white" style="background-color: #0f766e">Melhor custo</span>
                                        @elseif($col['is_ao_custo'])
                                            {{-- Único selo que não é opinião nossa sobre o plano: é o que ele
                                                 FAZ com o preço. Navy do design system porque é informação de
                                                 cobrança, não recomendação comercial. --}}
                                            <span class="px-1.5 py-0.5 rounded text-sm font-semibold text-white" style="background-color: #1e293b">Consultas ao custo</span>
                                        @endif
                                    </div>

                                    <p class="text-sm font-bold text-gray-900">{{ $col['nome'] }}</p>

                                    @if($col['is_free'])
                                        <p class="text-base lg:text-lg font-bold text-gray-900 mt-1 h-6 leading-6">Grátis</p>
                                        <p class="text-sm text-gray-500 mt-1 h-7 overflow-hidden leading-snug font-normal normal-case tracking-normal">1 CNPJ monitorado, sem cartão</p>
                                    @else
                                        <p class="text-base lg:text-lg font-bold text-gray-900 mt-1 h-6 leading-6 whitespace-nowrap">R$&nbsp;<span
                                                data-preco
                                                data-preco-mensal="{{ number_format($col['preco_mes'], 0, ',', '.') }}"
                                                data-preco-anual="{{ number_format($col['preco_ano'], 0, ',', '.') }}">{{ number_format($col['preco_mes'], 0, ',', '.') }}</span><span
                                                data-preco-sufixo class="text-sm font-medium text-gray-500">/mês</span></p>
                                        <p class="text-sm text-gray-500 mt-1 h-7 overflow-hidden leading-snug font-normal normal-case tracking-normal"
                                           data-preco-nota
                                           data-nota-mensal="R$ {{ number_format($col['preco_ano'], 0, ',', '.') }}/ano no ciclo anual (−17%)"
                                           data-nota-anual="Equivale a R$ {{ number_format($col['preco_ano'] / 12, 0, ',', '.') }}/mês">R$ {{ number_format($col['preco_ano'], 0, ',', '.') }}/ano no ciclo anual (−17%)</p>
                                    @endif

                                    <div class="mt-1">
                                        @if($col['is_atual'])
                                            <button type="button" disabled class="w-full inline-flex items-center justify-center px-2 py-2 text-sm font-semibold text-gray-500 rounded border border-gray-300 bg-gray-50 cursor-default">Plano atual</button>
                                        @elseif($col['is_free'])
                                            {{-- O Gratuito (codigo `free`) só vira CTA quando existe plano pago vigente: descer até ele = cancelar. --}}
                                            @if($temAssinaturaAtiva)
                                                <button type="button" data-cancelar class="w-full inline-flex items-center justify-center px-2 py-2 text-sm font-semibold rounded border border-gray-300 text-gray-700 hover:bg-gray-50">Voltar ao Gratuito</button>
                                            @else
                                                <button type="button" disabled class="w-full inline-flex items-center justify-center px-2 py-2 text-sm font-semibold text-gray-500 rounded border border-gray-300 bg-gray-50 cursor-default">Plano atual</button>
                                            @endif
                                        @elseif(! $col['plano']->mpPlanId('mensal') && ! $col['plano']->mpPlanId('anual'))
                                            {{-- Task 2b (2026-09-30): os 4 preapproval_plan foram ZERADOS em produção de
                                                 propósito (preço da escada antiga) — renderizar o CTA ativo aqui levaria o
                                                 cliente a um erro no Brick do MP. Fica fechado até a Task 5 ressincronizar. --}}
                                            <button type="button" disabled class="w-full inline-flex items-center justify-center px-2 py-2 text-sm font-semibold text-gray-500 rounded border border-gray-300 bg-gray-50 cursor-default">Assinatura em breve</button>
                                            <a href="{{ $whatsappUrl }}?text={{ rawurlencode('Olá! Tenho interesse no plano '.$col['nome'].' e não encontrei o botão de assinar. Pode me ajudar?') }}"
                                               target="_blank" rel="noopener"
                                               class="mt-1 block text-center text-sm text-gray-500 underline hover:text-gray-700">Fale conosco</a>
                                        @else
                                            @php
                                                $modo = $temAssinaturaAtiva ? 'trocar' : 'assinar';
                                                $labelBase = ! $temAssinaturaAtiva
                                                    ? 'Assinar'
                                                    : ($col['plano']->ordem > $planoAtualOrdem ? 'Fazer upgrade' : 'Fazer downgrade');
                                            @endphp
                                            <button type="button"
                                                data-assinar
                                                data-modo="{{ $modo }}"
                                                data-label-base="{{ $labelBase }}"
                                                data-plano="{{ $codigo }}"
                                                data-nome="{{ $col['nome'] }}"
                                                data-ciclo-mensal-centavos="{{ $col['plano']->preco_mensal_centavos }}"
                                                data-ciclo-anual-centavos="{{ $col['plano']->preco_anual_centavos }}"
                                                class="w-full inline-flex items-center justify-center px-2 py-2 text-sm font-semibold text-white rounded hover:opacity-90"
                                                style="background-color: {{ $corAcao }}">{{ $labelBase }}</button>
                                        @endif
                                    </div>

                                    {{-- Slot sempre presente (mesmo vazio) para o CTA das seis colunas cair na
                                         mesma linha. O ciclo anual destes tiers passa do teto de cobrança
                                         automática do Mercado Pago: o cartão recusa e a assinatura nem nasce,
                                         então o aviso tem que vir antes de digitar o cartão. --}}
                                    <p class="text-sm text-gray-500 mt-1.5 h-3 leading-3 font-normal normal-case tracking-normal">
                                        @if($col['acima_teto'])
                                            Anual pelo
                                            <a href="{{ config('support.comercial_whatsapp_url') }}?text={{ rawurlencode('Olá! Quero assinar o plano '.$col['nome'].' no ciclo anual (R$ '.number_format($col['preco_ano'], 2, ',', '.').').') }}"
                                               target="_blank" rel="noopener" class="underline hover:text-gray-700">atendimento</a>.
                                        @endif
                                    </p>
                                </th>
                            @endforeach
                        </tr>
                    </thead>

                    <tbody>
                        @foreach($grupos as $grupo => $linhas)
                            <tr>
                                {{-- O rótulo do grupo vive num `sticky` interno: a célula tem colspan e
                                     começa na borda esquerda da TABELA, que sai de vista assim que se
                                     rola na horizontal — sem isto a faixa vira uma barra cinza sem texto. --}}
                                <th scope="colgroup" colspan="{{ count($colunas) + 1 }}" class="bg-gray-50 p-0 border-y border-gray-200 text-left">
                                    <div class="sticky left-0 w-fit px-4 py-1.5">
                                        <span class="text-base font-semibold text-gray-900">{{ $grupo }}</span>
                                    </div>
                                </th>
                            </tr>
                            @foreach($linhas as [$chave, $rotulo, $ajuda])
                                <tr class="border-b border-gray-100 last:border-b-0">
                                    <th scope="row" class="sticky left-0 z-10 bg-white px-4 py-2 text-left align-middle font-normal">
                                        <span class="text-sm text-gray-700" @if($ajuda) title="{{ $ajuda }}" @endif>{{ $rotulo }}</span>
                                    </th>
                                    @foreach($colunas as $codigo => $col)
                                        @php $valor = $col['valores'][$chave]; @endphp
                                        <td class="px-3 py-2 text-center align-middle border-l border-gray-100"
                                            @if($col['is_recomendado'] || $col['is_melhor_custo']) style="background-color: {{ $corDestaque }}" @endif>
                                            @if($valor === true)
                                                <svg class="w-3.5 h-3.5 inline-block" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: var(--ui-tint-green-text)" role="img" aria-label="Incluído"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            @elseif($valor === false)
                                                <span class="text-gray-300 text-sm" aria-label="Não incluído">—</span>
                                            @else
                                                <span class="text-sm text-gray-800">{{ $valor }}</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Faixa do que é igual nos seis tiers: sai da matriz para não virar seis colunas de check
             idênticos, mas continua dito — é argumento de venda ("nada que você já paga por uso é
             bloqueado por tier"). --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <span class="text-base font-semibold text-gray-900">Incluído em todos os planos</span>
            </div>
            <div class="px-4 py-3 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-x-6 gap-y-1.5">
                @foreach($inclusoEmTodos as $item)
                    <div class="flex items-start gap-2">
                        <svg class="w-3.5 h-3.5 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: var(--ui-tint-green-text)"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                        <span class="text-sm text-gray-700">{{ $item }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        <p class="text-sm text-gray-500">
            O saldo é pré-pago em reais e cada plano libera o seu a cada ciclo. Estourou, ou prefere não assinar?
            <a href="/app/saldo" data-link class="text-gray-900 underline hover:text-gray-600">Adicione saldo avulso</a>
            e use quando precisar.
        </p>

    </div>

    {{-- Modal do cartão (Card Payment Brick) --}}
    {{-- Quem abre/fecha é o `assinatura.js` (ele monta o Brick do Mercado Pago dentro). Daqui vem
         só o esqueleto canônico. --}}
    <x-modal-painel id="assinatura-modal" titulo="Dados do cartão" largura="28rem"
                    fechar-id="assinatura-fechar" :esc-externo="true">
        <div id="assinatura-brick"></div>
        <p id="assinatura-erro" class="hidden mt-3 text-sm" style="color: var(--ui-tint-red-text)"></p>
    </x-modal-painel>

    @if($temAssinaturaAtiva)
        {{-- Cancelamento: o fundo não fecha, e o peso visual fica em MANTER a assinatura. --}}
        <x-modal-painel id="assinatura-cancel-modal" titulo="Cancelar assinatura?" largura="32rem"
                        subtitulo="Plano {{ $assinaturaAtual->plan->nome ?? 'atual' }} · ciclo {{ $assinaturaAtual->ciclo }}"
                        :fundo="false" fechar-id="assinatura-cancel-fechar" :esc-externo="true">
            <div class="space-y-3">
                <div class="rounded p-3" style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border)">
                    <p class="text-sm font-semibold text-gray-900">Você mantém o saldo já concedido até o fim do ciclo.</p>
                    <p class="text-sm text-gray-600 mt-1">O cancelamento interrompe novas cobranças e novas liberações automáticas de saldo do plano.</p>
                </div>

                <div class="space-y-2 text-sm text-gray-700">
                    <div class="flex items-start gap-2">
                        <span class="mt-1 h-1.5 w-1.5 rounded-full shrink-0" style="background-color: #047857"></span>
                        <span>Seus dados, relatórios e histórico permanecem na conta.</span>
                    </div>
                    <div class="flex items-start gap-2">
                        <span class="mt-1 h-1.5 w-1.5 rounded-full shrink-0" style="background-color: #047857"></span>
                        <span>Você pode assinar outro plano depois, se precisar.</span>
                    </div>
                    @if($assinaturaAtual->renova_em)
                        <div class="flex items-start gap-2">
                            <span class="mt-1 h-1.5 w-1.5 rounded-full shrink-0" style="background-color: #b45309"></span>
                            <span>Próxima cobrança prevista: {{ $assinaturaAtual->renova_em->format('d/m/Y') }}.</span>
                        </div>
                    @endif
                </div>

                <p id="assinatura-cancel-erro" class="hidden text-sm rounded px-3 py-2" style="color: var(--ui-tint-red-text); background-color: var(--ui-tint-red-bg); border: 1px solid var(--ui-tint-red-border)"></p>
            </div>

            <x-slot:rodape>
                <div class="flex items-center gap-2">
                    <x-botao-modal variante="perigo-saida" id="assinatura-cancel-confirmar">Confirmar cancelamento</x-botao-modal>
                    <x-botao-modal id="assinatura-cancel-voltar">Manter assinatura</x-botao-modal>
                </div>
            </x-slot:rodape>
        </x-modal-painel>
    @endif
</div>

<script src="https://sdk.mercadopago.com/js/v2"></script>
<script>
    window.__MP_PUBLIC_KEY = @json($mpPublicKey);
    window.__ASSINAR_URL = @json(route('app.assinatura.criar'));
    window.__TROCAR_URL = @json(route('app.assinatura.trocar'));
    window.__CANCELAR_URL = @json(route('app.assinatura.cancelar'));
    window.__CSRF = @json(csrf_token());
    window.__MP_TETO_CENTAVOS = @json($mpTetoCentavos);
    window.__WHATSAPP_URL = @json($whatsappUrl);
</script>
<script src="{{ asset('js/assinatura.js') }}"></script>
