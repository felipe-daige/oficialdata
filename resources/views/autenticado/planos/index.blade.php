<style>
    .od-account-plans__heading { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px; padding: 8px 0; }
    .od-account-plans__heading h1 { margin: 0 0 8px; font-size: 28px; line-height: 1.3; font-weight: 700; color: var(--ui-text, #132d50); }
    .od-account-plans__heading p, .od-account-plans__selection p { font-size: 16px; line-height: 1.6; color: var(--ui-text-muted, #526175); }
    .od-account-plans__heading a { font-size: 16px; font-weight: 600; color: var(--ui-action, #1e4679); }
    .od-account-plans__current { padding: 20px; border: 1px solid #d6e1ef; border-radius: 16px; background: #fff; }
    .od-account-plans__selection { padding-top: 12px; }
    .od-account-plans__selection h2 { font-size: 22px; font-weight: 700; color: #132d50; }
    .od-account-plans .od-plan-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }
    .od-account-plans .od-plan-card { border-radius: 16px; box-shadow: none; }
    .od-account-plans .od-plan-card:hover { transform: none; }
    .od-account-plans .od-plan-card__features li { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
    .od-account-plans .od-plan-card__features li:has(strong:first-child) { align-items: start; }
    .od-account-plans .od-plan-card__features li > span { overflow-wrap: break-word; } /* nunca quebra no meio da palavra ("combinaçã/o") */
    [data-theme="dark"] .od-account-plans__current { background: #17253a; border-color: #344760; }
    [data-theme="dark"] .od-account-plans__heading h1, [data-theme="dark"] .od-account-plans__selection h2 { color: #eef3fb; }
    [data-theme="dark"] .od-account-plans__heading p, [data-theme="dark"] .od-account-plans__selection p { color: #bdcce0; }
    [data-theme="dark"] .od-account-plans__heading a { color: #93bff5; }
    .od-account-plans > div { max-width: 1480px; margin-inline: auto; }
    .od-account-plans .od-plan-card:not(.od-plan-card--horizontal) { padding: 22px 18px; }
    .od-account-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__intro { display: contents; }
    .od-account-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__name { order: 0; min-height: 58px; align-content: start; }
    .od-account-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__name h3 { font-size: 22px; }
    .od-account-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__price { order: 1; margin: 8px 0 14px; }
    .od-account-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__note { order: 1; }
    .od-account-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__quota { order: 1; }
    .od-account-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__benefits { order: 2; margin-bottom: 4px; }
    .od-account-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__included { margin: 20px 0 6px; padding-top: 16px; }
    .od-account-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__features li { gap: 10px; padding: 5px 0; }
    .od-account-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__action { order: 1; align-items: stretch; }
    .od-account-plans .od-plan-card[data-plano-card="free"] { order: 4; }
    .od-account-plans .od-plan-card[data-plano-card="free"]::before { display: none; }
    @media(max-width: 1200px) { .od-account-plans .od-plan-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .od-account-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__features li { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 10px; } .od-account-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__features li span { text-align: left; } }
    @media(max-width: 640px) { .od-account-plans .od-plan-grid { grid-template-columns: 1fr; } .od-account-plans .od-plan-card[data-plano-card="free"] { order: -1; } .od-account-plans__heading h1 { font-size: 24px; } .od-account-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__name { min-height: 32px; } }
</style>
@php
    $temAssinaturaAtiva = $assinaturaAtual && in_array($assinaturaAtual->status, ['ativa', 'inadimplente']);
    // Cancelada pelo cliente, ainda no período pago: o plano vale até `cancela_em` (Termos de Uso).
    $cancelamentoAgendado = $temAssinaturaAtiva && $assinaturaAtual->cancelamentoAgendado();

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
    // A matriz comparativa é da escada jurídica; os investigativos ficam só nos cards (2026-10-14).
    $colunasJuridicas = \App\Support\Planos\MatrizPlanos::daCategoria($colunas, 'juridico');
    $grupos = \App\Support\Planos\MatrizPlanos::grupos();
    $inclusoEmTodos = \App\Support\Planos\MatrizPlanos::inclusoEmTodos();
@endphp

<div class="min-h-screen bg-gray-100 od-account-plans">
    {{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
         tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8 space-y-4">

        {{-- Planos simples 2026-10 (estilo Linear/Notion): uma linha de status, Gratuito, quatro planos pagos, Empresarial e a matriz
             completa recolhida embaixo. A regra de cobrança não mudou — só a tela. --}}
        <x-abas-pagina familia="financeiro" atual="planos" />
        <header class="od-account-plans__heading">
            <div><h1>Seu plano e suas consultas</h1><p>Acompanhe sua cota e escolha o plano que combina com a rotina da sua equipe.</p></div>
            <a href="{{ route('app.saldo') }}" data-link>Ver saldo e consumo →</a>
        </header>

        @php
            $donoTrial = auth()->user()->accountOwner();
            $emTrial = $donoTrial->hasActiveTrial();
            $emAcordo = $planoAtualCodigo === \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO;
            $acordo = $emAcordo ? ($assinaturaAtual->acordo_personalizado ?? []) : [];
        @endphp

        {{-- Topo: UMA linha — onde você está e quando renova; o ciclo e a gestão à direita. --}}
        <section class="od-account-plans__current flex flex-wrap items-center justify-between gap-3" aria-label="Assinatura atual">
            <div class="min-w-0">
                <p class="text-base font-semibold text-gray-900" data-planos-status>
                    @if($temAssinaturaAtiva)
                        Você está no {{ $acordo['rotulo'] ?? $assinaturaAtual->plan->nome ?? 'plano atual' }}@if($cancelamentoAgendado) · cancelada · benefícios até {{ $assinaturaAtual->cancela_em->format('d/m/Y') }}@elseif($assinaturaAtual->renova_em) · renova em {{ $assinaturaAtual->renova_em->format('d/m/Y') }}@endif
                        @if($assinaturaAtual->status === 'inadimplente')
                            <span class="ml-1 whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: #b91c1c">Pagamento pendente</span>
                        @endif
                    @elseif($emTrial)
                        Período de teste até {{ $donoTrial->trial_expires_at->format('d/m/Y H:i') }}
                    @elseif($emAcordo)
                        Você está num acordo personalizado
                    @else
                        Você está no Gratuito
                    @endif
                </p>
                {{-- Trial e acordo personalizado: uma linha discreta, não um card. --}}
                @if($emTrial)
                    <p class="text-sm text-gray-500">Benefícios do {{ \App\Support\TrialOferta::ehManual($donoTrial->trial_source) ? 'plano '.\App\Support\TrialOferta::planoNomeDe($donoTrial->trial_source) : 'trial vigente' }} até a data indicada. Ao vencer, vale a assinatura contratada ou o Gratuito.</p>
                @elseif($emAcordo)
                    <p class="text-sm text-gray-500">Consultas fora da cota: {{ isset($acordo['beneficios']['extraordinarias_margem_centavos']) ? \App\Support\Planos\MatrizPlanos::cobrancaConsultas($acordo['beneficios']) : (['normal' => 'tabela normal', 'custo' => 'preço de custo', 'cortesia' => 'cortesia'][$acordo['modo_consultas'] ?? 'normal'] ?? 'condição negociada') }}{{ ! empty($acordo['fontes']) ? ', com condições por fonte' : '' }} · mensalidade {{ isset($acordo['mensalidade_centavos']) ? 'R$ '.number_format($acordo['mensalidade_centavos'] / 100, 2, ',', '.').'/mês' : 'a definir' }} · {{ ! empty($acordo['termina_em']) ? 'válido até '.\Carbon\Carbon::parse($acordo['termina_em'])->format('d/m/Y H:i') : 'sem prazo definido' }}.</p>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <div class="inline-flex items-center gap-0.5 rounded border border-gray-300 bg-white p-0.5" role="radiogroup" aria-label="Ciclo de cobrança">
                    <label class="cursor-pointer">
                        <input type="radio" name="ciclo" value="mensal" checked class="sr-only">
                        <span data-ciclo-opcao="mensal" class="block px-3 py-1.5 rounded text-sm font-semibold transition-colors">Mensal</span>
                    </label>
                    <label class="cursor-pointer">
                        <input type="radio" name="ciclo" value="anual" class="sr-only">
                        <span data-ciclo-opcao="anual" class="block px-3 py-1.5 rounded text-sm font-semibold transition-colors whitespace-nowrap">Anual</span>
                    </label>
                </div>
                @if($temAssinaturaAtiva && ! $cancelamentoAgendado)
                    {{-- Reusa o modal de cancelamento (assinatura.js escuta este id). --}}
                    <button type="button" id="assinatura-cancelar" class="text-sm font-semibold text-gray-700 underline hover:text-gray-900">Gerenciar assinatura</button>
                @endif
            </div>
        </section>

        <x-planos.regras-consultas :compacto="true" />

        <div class="od-account-plans__selection">@if(\App\Support\Planos\EscadaPlanos::cotaDiaria())<h2>Escolha sua cota por dia</h2><p>Compare o que está incluído e o preço das consultas além da cota.</p>@else<h2>Escolha sua cota mensal</h2><p>Compare o que está incluído e a condição das consultas extraordinárias e excedentes.</p>@endif</div>

        <div data-planos-cards>
            <x-planos.vitrine :colunas="$colunas" ciclo="app" cta="autenticado.planos._cta"
                :cta-dados="['temAssinaturaAtiva' => $temAssinaturaAtiva, 'planoAtualOrdem' => $planoAtualOrdem, 'planoAtualCategoria' => $planoAtualCategoria ?? 'juridico', 'whatsappUrl' => $whatsappUrl]" />
        </div>
        <p class="text-sm text-gray-600">Partes: uma combinação de cliente, tribunal e grau, com verificação semanal nos destinos elegíveis. Relatórios incluídos: uma UF, sem adicionais.</p>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-gray-600">Os planos jurídicos pagos incluem cálculos judiciais ilimitados. Veja os demais recursos no comparativo.</p>
            <button type="button" data-planos-comparar-toggle aria-expanded="false" aria-controls="planos-comparativo"
                class="text-sm font-semibold text-gray-900 underline hover:text-gray-600">Comparar todos os recursos</button>
        </div>

        {{-- Matriz completa, RECOLHIDA por padrão. Continua inteira no HTML: é ela que os testes de
             matriz cobrem (mesmas linhas da página pública). --}}
        <div id="planos-comparativo" hidden class="space-y-4">
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="overflow-x-auto">
                {{-- Larguras por breakpoint: no mobile a coluna de plano ocupa quase toda a viewport
                     (rótulo 140 + plano 210 ≈ 350 de 356 úteis), então a rolagem para numa coluna
                     inteira em vez de deixar meia coluna cortada na borda. --}}
                <table class="w-full min-w-[1400px] sm:min-w-[944px] border-collapse text-left">
                    <thead>
                        <tr>
                            <th scope="col" class="sticky left-0 z-10 bg-white w-[140px] min-w-[140px] sm:w-[176px] sm:min-w-[176px] px-4 py-3 border-b border-gray-200 align-bottom">
                                <span class="text-base font-semibold text-gray-900">Comparativo</span>
                            </th>
                            @foreach($colunasJuridicas as $codigo => $col)
                                {{-- Cada fatia do cabeçalho tem altura fixa (selo, nome, preço, nota) para as
                                     colunas alinharem. Planos simples 2026-10: o CTA morou para os
                                     cards — aqui é só comparação. --}}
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
                                           data-nota-mensal="R$ {{ number_format($col['preco_ano'], 0, ',', '.') }}/ano no ciclo anual"
                                           data-nota-anual="Equivale a R$ {{ number_format($col['preco_ano'] / 12, 0, ',', '.') }}/mês">R$ {{ number_format($col['preco_ano'], 0, ',', '.') }}/ano no ciclo anual</p>
                                    @endif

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
                                <th scope="colgroup" colspan="{{ count($colunasJuridicas) + 1 }}" class="bg-gray-50 p-0 border-y border-gray-200 text-left">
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
                                    @foreach($colunasJuridicas as $codigo => $col)
                                        @php $valor = $col['valores'][$chave]; @endphp
                                        <td class="px-3 py-2 text-center align-middle border-l border-gray-100"
                                            @if($col['is_recomendado'] || $col['is_melhor_custo']) style="background-color: {{ $corDestaque }}" @endif>
                                            @if($valor === true)
                                                <svg class="w-3.5 h-3.5 inline-block" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: var(--ui-tint-green-text)" role="img" aria-label="Incluído"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            @elseif($valor === false)
                                                <span class="text-gray-300 text-sm" aria-label="Não incluído">-</span>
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

        </div>

        <p class="text-sm text-gray-500">
            {{ \App\Support\Planos\EscadaPlanos::cotaDiaria() ? 'As consultas incluídas no plano renovam todo dia à meia-noite.' : 'As consultas incluídas no plano renovam a cada ciclo.' }} Para consultar além da cota ou sem assinatura,
            <a href="/app/saldo" data-link class="text-gray-900 underline hover:text-gray-600">Adicione saldo avulso</a>
            e use quando precisar.
        </p>

    </div>

    {{-- Modal de pagamento da assinatura. Quem abre/fecha é o `assinatura.js`: gera a fatura do
         Asaas e mostra o link dela. Daqui vem só o esqueleto canônico. --}}
    <x-modal-painel id="assinatura-modal" titulo="Pagamento da assinatura" largura="28rem"
                    fechar-id="assinatura-fechar" :esc-externo="true">
            @php $cartaoAssinatura = auth()->user() ? app(\App\Services\Pagamentos\CarteiraCartoes::class)->ativo(auth()->user()) : null; @endphp
            @if($cartaoAssinatura)
                {{-- Cartão salvo (2026-10-21): a 1ª mensalidade é cobrada agora e as próximas caem no mesmo cartão. --}}
                <div id="assinatura-cartao" class="space-y-2 pb-3 mb-3 border-b border-gray-200">
                    <p class="text-sm text-gray-700">Pague agora no cartão salvo <strong>{{ $cartaoAssinatura->rotulo() }}</strong>. As próximas mensalidades caem nele.</p>
                    <div class="flex">
                        <x-botao-modal id="assinatura-cartao-pagar">Pagar agora no cartão {{ $cartaoAssinatura->rotulo() }}</x-botao-modal>
                    </div>
                    <p class="text-sm text-gray-500">Prefere outra forma? Abaixo, Pix, boleto ou outro cartão.</p>
                </div>
            @endif
            <div id="assinatura-asaas" class="space-y-3">
                <p class="text-sm text-gray-700">Você escolhe <strong>Pix, boleto ou cartão</strong> na página de pagamento do Asaas. No cartão, as próximas mensalidades são cobradas automaticamente.</p>
                @if($pedirDocumento ?? false)
                    <div class="space-y-1">
                        <label for="assinatura-documento" class="block text-sm font-medium text-gray-700">CPF ou CNPJ de quem paga</label>
                        <input id="assinatura-documento" type="text" inputmode="numeric" autocomplete="off" maxlength="18"
                               placeholder="000.000.000-00"
                               class="w-full rounded border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-offset-0" style="--tw-ring-color: var(--ui-action)">
                        <p class="text-sm text-gray-500">Obrigatório para emitir a cobrança. Fica salvo no seu cadastro.</p>
                    </div>
                @endif
                <p class="text-sm text-gray-500">O plano muda quando o pagamento é confirmado: Pix e cartão em minutos, boleto em até 3 dias úteis.</p>
                <div class="flex">
                    <x-botao-modal id="assinatura-asaas-gerar">Continuar para o pagamento</x-botao-modal>
                </div>
                <div id="assinatura-asaas-pronta" class="hidden space-y-3">
                    <p class="text-sm text-gray-700">Fatura gerada. Abra a página de pagamento, pague e volte aqui: o plano aparece assim que o Asaas confirmar.</p>
                    <div class="flex">
                        <a id="assinatura-asaas-pagar" href="#" target="_blank" rel="noopener"
                           class="flex-1 inline-flex items-center justify-center rounded text-sm px-4 text-white font-semibold transition-opacity hover:opacity-90"
                           style="background-color: #1e4679; min-height: 2.75rem">Abrir página de pagamento</a>
                    </div>
                </div>
            </div>
        <p id="assinatura-erro" class="hidden mt-3 text-sm" style="color: var(--ui-tint-red-text)"></p>
    </x-modal-painel>

    @if($temAssinaturaAtiva)
        {{-- Cancelamento: o peso visual fica em MANTER a assinatura; o fundo fecha pelo mesmo
             botão do X, sem cancelar coisa nenhuma. --}}
        <x-modal-painel id="assinatura-cancel-modal" titulo="Cancelar assinatura?" largura="32rem"
                        subtitulo="Plano {{ $assinaturaAtual->plan->nome ?? 'atual' }} · ciclo {{ $assinaturaAtual->ciclo }}"
                        fechar-id="assinatura-cancel-fechar" :esc-externo="true">
            <div class="space-y-3">
                {{-- Mesma regra de AccountSubscription::cancelarNoFimDoPeriodo(): ativa com renovação
                     futura vale até ela; pendente ou sem data, encerra na hora. --}}
                <div class="rounded p-3" style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border)">
                    @if($assinaturaAtual->status === 'ativa' && $assinaturaAtual->renova_em?->isFuture())
                        <p class="text-sm font-semibold text-gray-900">O plano segue até {{ $assinaturaAtual->renova_em->format('d/m/Y') }}.</p>
                        <p class="text-sm text-gray-600 mt-1">O cancelamento interrompe as próximas cobranças. Até essa data você usa tudo o que o plano inclui; depois, a conta passa para o Gratuito.</p>
                    @else
                        <p class="text-sm font-semibold text-gray-900">O cancelamento vale na hora.</p>
                        <p class="text-sm text-gray-600 mt-1">Não há período pago pela frente: a conta passa para o Gratuito e nada mais é cobrado.</p>
                    @endif
                </div>

                <div class="space-y-2 text-sm text-gray-700">
                    <div class="flex items-start gap-2">
                        <span class="mt-1 h-1.5 w-1.5 rounded-full shrink-0" style="background-color: #047857"></span>
                        <span>Seus dados, relatórios, histórico e o saldo comprado permanecem na conta.</span>
                    </div>
                    <div class="flex items-start gap-2">
                        <span class="mt-1 h-1.5 w-1.5 rounded-full shrink-0" style="background-color: #047857"></span>
                        <span>Você pode assinar outro plano depois, se precisar.</span>
                    </div>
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

<script>
    window.__ASSINAR_URL = @json(route('app.assinatura.criar'));
    window.__TROCAR_URL = @json(route('app.assinatura.trocar'));
    window.__CANCELAR_URL = @json(route('app.assinatura.cancelar'));
    window.__CSRF = @json(csrf_token());
</script>
<script src="{{ asset('js/assinatura.js') }}?v={{ filemtime(public_path('js/assinatura.js')) }}"></script>
