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
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Marketing — Clientes novos</h1>
                <p class="text-sm text-gray-500 mt-0.5">
                    Quem se cadastrou, como falar com essa pessoa e o que já foi conversado.
                    <span class="text-gray-500">· {{ $fmtN($clientes->total()) }} no filtro atual</span>
                </p>
            </div>
            {{-- Sem `data-link`: a resposta é um arquivo, e o SPA jogaria o CSV dentro do #app. --}}
            <a href="/app/marketing/exportar.csv?{{ http_build_query(array_merge($manter, ['situacao' => $filtros['situacao']])) }}"
               class="admin-action inline-flex items-center gap-1.5 px-3 py-2 rounded-md border border-gray-300 text-sm font-bold text-gray-700 bg-white hover:bg-gray-50">
                Exportar CSV
            </a>
        </div>

        @include('autenticado.marketing.partials.nav', ['tab' => 'clientes'])

        @if(session('status'))
            <div class="mb-4 rounded border p-3 text-sm" style="border-color:var(--ui-tint-green-border); background-color:var(--ui-tint-green-bg); color:var(--ui-tint-green-text)" role="status">
                {{ session('status') }}
            </div>
        @endif

        @if($errors->any())
            <div class="mb-4 rounded border p-3 text-sm" style="border-color:var(--ui-tint-red-border); background-color:var(--ui-tint-red-bg); color:var(--ui-tint-red-text)" role="alert">
                <p class="font-bold">O contato não foi registrado.</p>
                <ul class="mt-1 list-disc pl-5 space-y-0.5">
                    @foreach($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach
                </ul>
            </div>
        @endif

        {{-- Três números, não seis. `7 dias` e `30 dias` eram filtro de data vestido de número e
             vivem no seletor de período; o que sobra é o que diz o que fazer agora. --}}
        <div class="grid grid-cols-3 gap-3 mb-4">
            @foreach([
                ['Retorno atrasado', $kpis['atrasado'], '#b91c1c', ['dias' => 0, 'situacao' => 'atrasado']],
                ['Retorno hoje', $kpis['retorno_hoje'], '#7c3aed', ['dias' => 0, 'situacao' => 'retorno_hoje']],
                ['Cadastros hoje', $kpis['hoje'], '#0b1f3a', ['dias' => 1, 'situacao' => 'todos']],
            ] as [$rotulo, $valor, $cor, $destino])
                @php
                    $situacaoDestino = $destino['situacao'] ?? 'todos';
                    $ativo = $filtros['situacao'] === $situacaoDestino && (int) $filtros['dias'] === (int) $destino['dias'];
                @endphp
                <a href="/app/marketing?{{ http_build_query(array_merge(array_diff_key($manter, ['dias' => 1]), $destino)) }}" data-link
                   class="bg-white rounded border p-3 block hover:border-gray-400 {{ $ativo ? 'border-gray-800' : 'border-gray-300' }}">
                    <p class="text-sm font-semibold text-gray-500">{{ $rotulo }}</p>
                    <p class="text-2xl font-bold mt-1 tabular-nums" style="color:{{ $valor > 0 ? $cor : '#9ca3af' }}">{{ $fmtN($valor) }}</p>
                </a>
            @endforeach
        </div>

        {{-- O split. `lg:` porque abaixo disso a fila é a tela inteira e o clique vai para a
             ficha — duas colunas em 900px deixariam as duas ilegíveis. --}}
        <div class="lg:flex lg:gap-4 lg:items-start">
            <div class="bg-white rounded border border-gray-300 lg:w-96 lg:shrink-0 lg:max-h-[calc(100vh-14rem)] lg:overflow-y-auto"
                 id="mkt-fila" data-spa-list>
                @include('autenticado.marketing.partials.fila')
            </div>

            {{-- Em telas < lg o painel não some — cai ABAIXO da fila. A linha continua apontando
                 para `?lead={id}`, o mesmo endereço funciona em qualquer largura e o link
                 compartilhado não quebra. A ficha `/app/marketing/ficha/{id}` segue existindo
                 como permalink, alcançada pelo nome do lead no painel. --}}
            <div class="mt-4 lg:mt-0 lg:flex-1 lg:min-w-0" id="mkt-painel">
                @if($painel)
                    <x-marketing.painel-lead
                        :cliente="$painel['cliente']"
                        :perfil-declarado="$painel['perfilDeclarado']"
                        :historico="$painel['historico']"
                        :modelos="$painel['modelos']"
                        :filtros="$filtrosPainel" />
                @else
                    <div class="bg-white rounded border border-gray-300 p-8 text-center text-sm text-gray-500">
                        Nenhum cliente neste filtro.
                        @if($temFiltro)<a href="/app/marketing" data-link class="font-semibold text-blue-700 hover:underline">Limpar os filtros</a>.@endif
                    </div>
                @endif
            </div>
        </div>

        <div class="mt-4">{{ $clientes->withQueryString()->links() }}</div>
    </div>
</div>
<script src="{{ asset('js/marketing-fila.js') }}?v={{ @filemtime(public_path('js/marketing-fila.js')) ?: time() }}" defer data-spa-init="initMarketingFila"></script>
