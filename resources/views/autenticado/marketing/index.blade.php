{{-- Marketing — a fila de trabalho do dia, em split: fila à esquerda, ficha do lead à direita.

     A tela responde três perguntas, nessa ordem: o que está ATRASADO, quem chegou AGORA e quem
     ninguém tocou. Por isso os cartões do topo são links de filtro e não enfeite: o número que
     assusta tem de ser o caminho para a lista que ele conta.

     Task 6 (2026-09-22): virou split — a listagem em tabela cedeu lugar a uma fila estreita
     (`partials/fila.blade.php`) e à ficha do lead (`<x-marketing.painel-lead>`) ao lado, a MESMA
     peça usada em `/app/marketing/ficha/{id}` e na coluna do WhatsApp. O botão "WhatsApp" que
     abria `wa.me` morreu aqui — a ficha abre o painel INTERNO (`/app/whatsapp?lead={id}`), nunca
     o app externo.

     Ver docs/plataforma/perfil-marketing.md --}}
@php
    use App\Support\HoraBr;

    $fmtN = fn ($v) => number_format((float) $v, 0, ',', '.');

    // Dias contados no fuso de leitura: "hoje" às 21h de São Paulo é 00h de amanhã em UTC, e a
    // lista dizia "ontem" para um cadastro de vinte minutos atrás.
    $emDias = function ($data) {
        if (! $data) {
            return '—';
        }
        $d = \Carbon\Carbon::parse($data)->setTimezone(HoraBr::FUSO)->startOfDay();
        $dias = (int) $d->diffInDays(\Carbon\Carbon::now(HoraBr::FUSO)->startOfDay(), false);
        return match (true) {
            $dias === 0 => 'hoje',
            $dias === 1 => 'ontem',
            $dias > 1 => 'há '.$dias.' dias',
            $dias === -1 => 'amanhã',
            default => 'em '.abs($dias).' dias',
        };
    };

    $corResultado = [
        'pendente' => '#b45309',
        'respondeu' => '#1d4ed8',
        'sem_resposta' => '#6b7280',
        'agendado' => '#7c3aed',
        'convertido' => '#15803d',
        'descartado' => '#b91c1c',
    ];

    // Os filtros que sobrevivem a um clique em chip/cartão/ordenação. `page` fica de fora de
    // propósito: mudar de filtro e cair na página 4 da lista nova é como um filtro parece vazio.
    $manter = array_filter([
        'q' => $filtros['q'],
        'dias' => $filtros['dias'],
        'persona' => $filtros['persona'],
        'ordenar' => $filtros['ordenar'],
    ], fn ($v) => $v !== '' && $v !== null);

    $linkFiltro = fn (array $troca) => '/app/marketing?'.http_build_query(array_merge($manter, $troca));

    $temFiltro = $filtros['q'] !== '' || $filtros['persona'] !== '' || $filtros['situacao'] !== 'todos' || (int) $filtros['dias'] !== 30;

    // `page` fica de fora de `$manter` de propósito (comentário acima) — mas o registro de contato
    // é o caso oposto: quem estava na página 3 da fila quer voltar para ELA, não para a página 1.
    // Só entra aqui, no que alimenta o formulário oculto do painel — nunca nos links de filtro/chip.
    $filtrosPainel = array_merge($manter, ['situacao' => $filtros['situacao']]);
    if ((int) request('page', 1) > 1) {
        $filtrosPainel['page'] = (int) request('page');
    }
@endphp
<link rel="stylesheet" href="{{ asset('css/marketing-console.css') }}?v={{ filemtime(public_path('css/marketing-console.css')) }}">
<style>
    #mkt-page :is(input, select, textarea, button, a, summary):focus-visible {
        outline: 2px solid var(--ui-action, #1e4679);
        outline-offset: 2px;
    }
    #mkt-page button:disabled { opacity: 0.6; cursor: not-allowed; }
</style>
<div class="min-h-screen bg-gray-100" id="mkt-page">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mkt-heading mb-2 flex items-center justify-between gap-3">
            <div><p class="mkt-eyebrow">Central de relacionamento</p><h1 class="text-xl sm:text-2xl font-bold text-gray-900">Marketing</h1></div>
            {{-- Sem `data-link`: a resposta é um arquivo, e o SPA jogaria o CSV dentro do #app. --}}
            <a href="/app/marketing/exportar.csv?{{ http_build_query(array_merge($manter, ['situacao' => $filtros['situacao']])) }}"
               class="admin-action inline-flex items-center gap-1.5 px-3 py-2 rounded-md border border-gray-300 text-sm font-bold text-gray-700 bg-white hover:bg-gray-50">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/></svg>
                Gerar relatório CSV
            </a>
        </div>

        <p class="text-sm text-gray-500 mb-4">Seu dia de contatos: priorize os retornos e continue cada conversa com contexto.</p>

        @include('autenticado.marketing.partials.nav', ['tab' => 'clientes'])

        @include('autenticado.marketing.partials.avisos')

        <section class="mkt-priorities" aria-label="Prioridades de contato">
            @include('autenticado.marketing.partials.fila-kpis', ['refinado' => true])
        </section>

        {{-- O split. `lg:` porque abaixo disso a fila é a tela inteira e o clique vai para a
             ficha — duas colunas em 900px deixariam as duas ilegíveis. --}}
        {{-- 🔴 No mobile é UM painel por vez, como o inbox: a fila tem chips, busca, filtros e até
             20 leads, então o painel nascia mais de uma tela abaixo — selecionar alguém e ter de
             rolar até o formulário era o trabalho inteiro. Em `lg+` nada muda: as duas colunas
             lado a lado, que é o que `max-lg:hidden` deixa de valer acima de `lg`. --}}
        <div class="lg:flex lg:gap-4 lg:items-start" id="mkt-split">
            <div class="bg-white rounded-lg border border-gray-300 lg:w-96 lg:shrink-0 {{ ($leadExplicito ?? false) ? 'max-lg:hidden' : '' }}"
                 id="mkt-fila" data-spa-list>
                @include('autenticado.marketing.partials.fila')
            </div>

            {{-- A linha da fila continua apontando para `?lead={id}`: um endereço só, que funciona
                 em qualquer largura e sobrevive a ser compartilhado — quem abre o link no celular
                 cai direto na ficha, quem abre no desktop vê o split. A ficha
                 `/app/marketing/ficha/{id}` segue existindo como permalink, alcançada pelo nome do
                 lead no painel. --}}
            <div class="mt-4 lg:mt-0 lg:flex-1 lg:min-w-0 {{ ($leadExplicito ?? false) ? '' : 'max-lg:hidden' }}" id="mkt-painel" aria-label="Pessoa selecionada">
                <p class="mkt-panel-label">Contexto do contato</p>
                {{-- Volta para a fila: no mobile o painel ocupa a tela e a esconde. Fora do
                     `<x-marketing.painel-lead>` de propósito — o componente serve três molduras e
                     não deve saber que existe uma fila ao lado. --}}
                <button type="button" data-mkt-voltar
                        class="lg:hidden mb-3 inline-flex items-center gap-1.5 text-sm font-semibold px-2.5 py-1.5 rounded border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                    &larr; Voltar à fila
                </button>
                @if($painel)
                    <x-marketing.painel-lead
                        :cliente="$painel['cliente']"
                        :perfil-declarado="$painel['perfilDeclarado']"
                        :historico="$painel['historico']"
                        :modelos="$painel['modelos']"
                        :filtros="$filtrosPainel" :simples="true" />
                @else
                    <div class="bg-white rounded border border-gray-300 p-8 text-center text-sm text-gray-500">
                        Nenhum cliente neste filtro.
                        @if($temFiltro)<a href="/app/marketing" data-link class="font-semibold text-blue-700 hover:underline">Limpar os filtros</a>.@endif
                    </div>
                @endif
            </div>
        </div>


        {{-- Confirmação do mutirão. FORA de `#mkt-fila` de propósito: a fila inteira é reinjetada
             por AJAX a cada troca de lead, e um modal lá dentro seria recriado no meio da leitura
             (perdendo o conteúdo e os listeners).

             🔴 Ninguém dispara às cegas: a caixa lista quem recebe, o TEXTO exato de cada um e
             quem fica de fora com o motivo. Num envio único o erro aparece na hora; num lote, o
             erro que ninguém vê é o caro — e quem recebe é gente de verdade, com o número da
             empresa no remetente. --}}
        <x-modal-painel id="mkt-modal-disparo" titulo="Enviar boas-vindas" largura="40rem">
            <div class="space-y-3">
                <p id="mkt-disparo-resumo" class="text-sm text-gray-600">Calculando…</p>

                <div id="mkt-disparo-enviaveis" class="max-h-72 overflow-y-auto border border-gray-200 rounded divide-y divide-gray-100"></div>

                <div id="mkt-disparo-pulados-bloco" class="hidden">
                    <p class="text-sm font-bold text-gray-900 mb-1">Ficam de fora</p>
                    <ul id="mkt-disparo-pulados" class="text-sm text-gray-600 space-y-0.5"></ul>
                </div>

                {{-- O ritmo não é detalhe de implementação: quem clica precisa saber que o lote
                     leva meia hora, senão acha que travou e clica de novo. --}}
                <p id="mkt-disparo-ritmo" class="text-sm text-gray-500"></p>
                <p id="mkt-disparo-erro" class="hidden text-sm" style="color:#b91c1c"></p>
            </div>

            <x-slot:rodape>
                <div class="flex items-center gap-2">
                    <x-botao-modal id="mkt-disparo-confirmar">Confirmar envio</x-botao-modal>
                    <x-botao-modal variante="saida" id="mkt-disparo-cancelar">Cancelar</x-botao-modal>
                </div>
            </x-slot:rodape>
        </x-modal-painel>
    </div>
</div>
<script src="{{ asset('js/marketing-fila.js') }}?v={{ @filemtime(public_path('js/marketing-fila.js')) ?: time() }}" defer data-spa-init="initMarketingFila"></script>
