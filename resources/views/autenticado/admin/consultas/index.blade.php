@php
    use App\Support\Dinheiro;
    use App\Support\Documento;
    use App\Support\HoraBr;

    // Tom pelo DESFECHO, não pela família do código: sucesso verde, recusa da origem sobre o alvo
    // âmbar (não é defeito nosso), falha nossa/transitória vermelha.
    $_tom = function (?string $status): array {
        return match ($status) {
            'sucesso' => ['#047857', '#ecfdf5'],
            'nao_encontrado', 'indeterminado', 'sem_emissao' => ['#1d4ed8', '#eff6ff'],
            // A chamada deu certo, mas nem todas as partes (TRFs) emitiram — ver `partes` na linha.
            'parcial' => ['#b45309', '#fffbeb'],
            'em_emissao' => ['var(--ui-tint-amber-text)', 'var(--ui-tint-amber-bg)'],
            'erro_participante' => ['#b45309', '#fffbeb'],
            'retry' => ['#b45309', '#fffbeb'],
            'fatal' => ['#dc2626', '#fef2f2'],
            default => ['#6b7280', '#f9fafb'],
        };
    };
    $_rotulo = [
        'em_emissao' => 'Aguardando emissão',
        'sucesso' => 'sucesso',
        'nao_encontrado' => 'nada consta',
        'indeterminado' => 'indeterminado',
        // A origem respondeu, não havia o que emitir, e o valor voltou ao cliente.
        'sem_emissao' => 'sem emissão · estornado',
        'parcial' => 'parcial',
        // Fonte que não vale para o tipo do alvo (ex.: mandado de prisão para CNPJ). Sem rótulo, o
        // selo saía com a chave crua "nao_aplicavel".
        'nao_aplicavel' => 'não se aplica',
        'erro_participante' => 'recusa da origem',
        'retry' => 'falha temporária',
        'fatal' => 'falha permanente',
    ];

    // A listagem mantém um grupo fechado por consulta em qualquer tamanho de tela.
    // Só o acesso direto a um lote abre seus detalhes automaticamente.
    $_expandir = filled($filtros['lote'] ?? null);

    // Selo do bloco de monitoramento. Tokens de tema, não hex: precisa ler no claro e no escuro.
    // Fica neste bloco do topo: um bloco PHP aberto depois das diretivas inline compila errado.
    $_tomMonitor = fn (string $desfecho): array => match ($desfecho) {
        'novidade' => ['var(--ui-tint-green-text)', 'var(--ui-tint-green-bg)'],
        'indisponivel', 'nao_executada' => ['var(--ui-tint-amber-text)', 'var(--ui-tint-amber-bg)'],
        'sem_resposta' => ['var(--ui-tint-red-text)', 'var(--ui-tint-red-bg)'],
        default => ['var(--ui-tint-action-text)', 'var(--ui-tint-action-bg)'],
    };
    // Selo da situação do monitoramento (bloco "Monitoramentos"), mesmos tokens de tema.
    $_tomSituacao = fn (string $situacao): array => match ($situacao) {
        'ativo' => ['var(--ui-tint-green-text)', 'var(--ui-tint-green-bg)', 'em monitoramento'],
        'pausado' => ['var(--ui-tint-amber-text)', 'var(--ui-tint-amber-bg)', 'pausado'],
        default => ['var(--ui-text-muted)', 'var(--ui-surface-muted)', 'encerrado'],
    };
    // Datas gravadas em UTC (convenção do Laravel), exibidas na hora de São Paulo.
    $_fmt = fn ($d, string $formato = 'd/m/Y H:i'): ?string => HoraBr::de($d, $formato);
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page trilha-pagina w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>
            <h1 class="sr-only" data-admin-title>Admin — Trilha de consultas</h1>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'trilha-consultas'])

        {{-- Uma aba por unidade (20/10/2026): pedido, certidão monitorada, processo/parte/OAB
             monitorado e chamada fora de pedido. Trocar de aba leva pessoa, período e busca. --}}
        @php
            $_comum = array_filter(array_intersect_key($filtros, array_flip(['user', 'de', 'ate', 'q'])))
                + (($filtros['escopo'] ?? null) === \App\Services\Admin\TrilhaConsultasService::ESCOPO_PESSOA ? ['escopo' => $filtros['escopo']] : []);
            $_abas = [
                'trilha-pedidos' => ['Pedidos', route('app.admin.consultas', $_comum)],
                'trilha-certidoes' => ['Certidões monitoradas', route('app.admin.consultas', ['aba' => 'certidoes'] + $_comum)],
                'trilha-processos' => ['Processos e OAB monitorados', route('app.admin.consultas', ['aba' => 'processos'] + $_comum)],
                'trilha-fora' => ['Fora de pedido', route('app.admin.consultas', ['aba' => 'fora'] + $_comum)],
            ];
        @endphp
        <x-admin.abas :abas="$_abas" :ativa="'trilha-'.$aba" rotulo="Abas da trilha de consultas" class="mb-4"
            :contagens="['trilha-pedidos' => $emAndamento->count(), 'trilha-fora' => $semCliente]"
            :tons="['trilha-pedidos' => '#047857']" />

        <p class="text-sm text-gray-500 mb-4">Horários de Brasília.</p>

        @if(filled($filtros['lote'] ?? null))
            <div class="mb-3 flex items-center gap-2">
                <span class="px-2 py-0.5 rounded text-sm font-mono" style="color:var(--ui-tint-action-text);background-color:var(--ui-tint-action-bg)">lote #{{ $filtros['lote'] }}</span>
                <a href="{{ route('app.admin.consultas', array_filter(array_merge($filtros, ['lote' => null]))) }}" class="text-sm text-gray-500 hover:text-gray-900">soltar o lote</a>
            </div>
        @endif

        <form method="GET" action="{{ route('app.admin.consultas') }}" class="flex flex-wrap items-end gap-3 mb-4" data-mobile-filters>
            <input type="hidden" name="lote" value="{{ $filtros['lote'] ?? '' }}" data-filtro>
            <input type="hidden" name="aba" value="{{ $aba }}">
            @if(filled($filtros['monitoramento_situacao'] ?? null))
                <input type="hidden" name="monitoramento_situacao" value="{{ $filtros['monitoramento_situacao'] }}">
            @endif
            @include('autenticado.admin.consultas._seletor-pessoa')

            <label class="block" style="flex:1 1 14rem">
                <span class="text-sm font-semibold text-gray-600">Fonte</span>
                    <select name="fonte" style="border:1px solid var(--ui-border)" class="auth-control mt-1 w-full rounded text-sm">
                    <option value="">Todas</option>
                    @foreach($fontes as $chave => $nome)
                        <option value="{{ $chave }}" @selected(($filtros['fonte'] ?? '') === $chave)>{{ $nome }}</option>
                    @endforeach
                </select>
            </label>
            {{-- Resultado e código são do lote: só nas abas que listam lotes. --}}
            @if(in_array($aba, ['pedidos', 'certidoes'], true))
            <label class="block" style="flex:0 0 10rem">
                <span class="text-sm font-semibold text-gray-600">Resultado</span>
                    <select name="status" style="border:1px solid var(--ui-border)" class="auth-control mt-1 w-full rounded text-sm">
                    <option value="">Todos</option>
                    @foreach($_rotulo as $valor => $rotulo)
                        <option value="{{ $valor }}" @selected(($filtros['status'] ?? '') === $valor)>{{ $rotulo }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block" style="flex:0 0 6rem">
                <span class="text-sm font-semibold text-gray-600">Código</span>
                <input type="text" name="codigo" value="{{ $filtros['codigo'] ?? '' }}" placeholder="620"
                       style="border:1px solid var(--ui-border)" class="auth-control mt-1 w-full rounded text-sm px-2">
            </label>
            @endif
            <label class="block" style="flex:0 0 9rem">
                <span class="text-sm font-semibold text-gray-600">De</span>
                <input type="date" name="de" value="{{ $filtros['de'] ?? '' }}"
                       style="border:1px solid var(--ui-border)" class="auth-control mt-1 w-full rounded text-sm px-2">
            </label>
            <label class="block" style="flex:0 0 9rem">
                <span class="text-sm font-semibold text-gray-600">Até</span>
                <input type="date" name="ate" value="{{ $filtros['ate'] ?? '' }}"
                       style="border:1px solid var(--ui-border)" class="auth-control mt-1 w-full rounded text-sm px-2">
            </label>
            <label class="block" style="flex:1 1 14rem">
                <span class="text-sm font-semibold text-gray-600">Alvo ou e-mail</span>
                <input type="text" name="q" value="{{ $filtros['q'] ?? '' }}"
                       placeholder="{{ $aba === 'processos' ? 'Número do processo, OAB, parte ou e-mail' : 'CNPJ, razão social ou e-mail' }}"
                       style="border:1px solid var(--ui-border)" class="auth-control mt-1 w-full rounded text-sm px-2">
            </label>
            @if($aba === 'processos')
            <label class="block" style="flex:0 0 11rem">
                <span class="text-sm font-semibold text-gray-600">Tipo</span>
                <select name="monitoramento_tipo" style="border:1px solid var(--ui-border)" class="auth-control mt-1 w-full rounded text-sm">
                    <option value="">Todos</option>
                    @foreach(['processo' => 'Processos', 'parte' => 'Partes', 'oab' => 'OAB'] as $_valor => $_nome)
                        <option value="{{ $_valor }}" @selected(($filtros['monitoramento_tipo'] ?? '') === $_valor)>{{ $_nome }}</option>
                    @endforeach
                </select>
            </label>
            @endif
            @if($aba === 'fora')
            <label class="block" style="flex:0 0 11rem">
                <span class="text-sm font-semibold text-gray-600">Quem pediu</span>
                <select name="execucao" style="border:1px solid var(--ui-border)" class="auth-control mt-1 w-full rounded text-sm">
                    <option value="">Todos</option>
                    <option value="sem_cliente" @selected(($filtros['execucao'] ?? '') === 'sem_cliente')>Só sem cliente</option>
                </select>
            </label>
            @endif
            <button data-admin-button="primary" type="submit" class="auth-control text-sm hover:opacity-90" >Filtrar</button>
            <a data-admin-button="secondary" href="{{ route('app.admin.consultas', $aba === 'pedidos' ? [] : ['aba' => $aba]) }}" class="auth-control inline-flex items-center text-sm">Limpar</a>
        </form>

        {{-- Seletor de situação das duas abas de monitoramento: os encerrados ficam na mesma lista,
             atrás de um clique, em vez de virar uma quarta lista. --}}
        @php
            $_situacoes = function (object $contagem) use ($filtros, $aba): array {
                $base = array_filter(array_merge($filtros, ['monitoramento_situacao' => null, 'aba' => $aba, 'escopo' => ($filtros['escopo'] ?? null) === 'pessoa' ? 'pessoa' : null]));

                return [
                    [null, 'Todos', $contagem->ativos + $contagem->pausados + $contagem->encerrados, route('app.admin.consultas', $base)],
                    ['ativo', 'Em monitoramento', $contagem->ativos, route('app.admin.consultas', $base + ['monitoramento_situacao' => 'ativo'])],
                    ['pausado', 'Pausados', $contagem->pausados, route('app.admin.consultas', $base + ['monitoramento_situacao' => 'pausado'])],
                    ['encerrado', 'Encerrados', $contagem->encerrados, route('app.admin.consultas', $base + ['monitoramento_situacao' => 'encerrado'])],
                ];
            };
        @endphp

        @if($aba === 'pedidos' && $emAndamento->isNotEmpty())
            <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-lg font-semibold text-gray-900">Em andamento — crédito já debitado, linhas ainda nascendo</span>
                    <div class="text-sm text-gray-500 mt-0.5">
                        O saldo sai no pedido; cada linha da trilha só aparece quando o alvo termina. Um lote de 15 alvos leva minutos com a tabela de baixo vazia.
                    </div>
                </div>
                <div class="overflow-x-auto">
                <table class="w-full text-sm tabela-cards">
                    <thead class="bg-gray-50 text-sm text-gray-500">
                        <tr>
                            <th class="px-3 py-2.5 text-left">Pedido</th>
                            <th class="px-3 py-2.5 text-left">Usuário</th>
                            <th class="px-3 py-2.5 text-left">Alvos prontos</th>
                            <th class="px-3 py-2.5 text-left">Fontes</th>
                            <th class="px-3 py-2.5 text-right">Cobrado</th>
                            <th class="px-3 py-2.5 text-left">Pedido há</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                    @foreach($emAndamento as $voo)
                        @php($_lento = $voo->minutos >= 30)
                        <tr>
                            <td class="px-3 py-2 font-mono text-sm" data-label="Pedido">
                                <a href="{{ route('app.admin.consultas', ['lote' => $voo->id]) }}" class="text-gray-900 hover:underline">#{{ $voo->id }}</a>
                                <div class="text-sm text-gray-500">{{ $voo->status }}</div>
                                <div class="text-sm text-gray-500" title="Tela de onde o pedido saiu">via {{ $voo->tela }}</div>
                            </td>
                            <td class="px-3 py-2" data-label="Usuário">
                                <a href="{{ route('app.admin.consultas', ['user' => $voo->user_id]) }}" class="text-gray-900 hover:underline">{{ $voo->user_nome }}</a>
                                <div class="text-sm text-gray-500">{{ $voo->user_email }}</div>
                                <div class="text-sm text-gray-500">Conta responsável</div>
                                @foreach($voo->executores->reject(fn ($e) => (int) $e->id === (int) $voo->user_id) as $executor)
                                    <div class="text-sm text-gray-600">Executor: <a href="{{ route('app.admin.consultas', ['user' => $executor->id]) }}" class="hover:underline">{{ $executor->name }} — {{ $executor->email }}</a></div>
                                @endforeach
                            </td>
                            <td class="px-3 py-2 text-sm text-gray-700" data-label="Alvos prontos">
                                {{ $voo->concluidos }} de {{ $voo->total }}
                                <div style="height:4px;width:7rem;background-color:var(--ui-surface-strong);border-radius:9999px;margin-top:4px">
                                    <div style="height:4px;width:{{ $voo->percentual }}%;background-color:{{ $_lento ? '#b45309' : '#047857' }};border-radius:9999px"></div>
                                </div>
                            </td>
                            <td class="px-3 py-2 text-sm text-gray-600" data-label="Fontes">{{ $voo->fontes }}</td>
                            <td class="px-3 py-2 text-right text-sm text-gray-900 whitespace-nowrap" data-label="Cobrado">{{ Dinheiro::brl($voo->cobrado) }}</td>
                            <td class="px-3 py-2 text-sm whitespace-nowrap" data-label="Pedido há"
                                style="color:{{ $_lento ? 'var(--ui-tint-amber-text)' : 'var(--ui-text-muted)' }}">
                                {{ $voo->minutos }} min
                                <div class="text-sm text-gray-500">{{ $_fmt($voo->criado_em, 'd/m H:i') }}</div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            </div>
        @endif

        {{-- Toda chamada a fornecedor, uma linha por chamada, com quem pediu (20/10/2026). Parte do
             ledger `provedor_custos`, não do pedido: aparece também o que não virou lote nem
             verificação — canário, smoke, agente na linha de comando e o gasto no ONR sem dono. --}}
        @if($aba === 'fora')
            <section class="bg-white rounded border border-gray-300 overflow-hidden mb-6" aria-labelledby="trilha-execucoes-titulo" data-trilha-execucoes>
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <h2 id="trilha-execucoes-titulo" class="text-lg font-semibold text-gray-900">Fora de pedido — chamadas a fornecedor sem pedido nem monitoramento</h2>
                    <div class="text-sm text-gray-500 mt-0.5">
                        Investigação, canário, smoke, testes e linha de comando: o que nenhuma outra aba mostra. Chamada sem lote nem conta aparece como <strong style="color:var(--ui-tint-red-text)">sem cliente</strong>.
                    </div>
                    <div class="text-sm text-gray-600 mt-1 flex flex-wrap gap-x-2 gap-y-0.5" data-execucoes-resumo>
                        <span><strong class="text-gray-900">{{ number_format((int) $resumoExecucoes->chamadas, 0, ',', '.') }}</strong> chamadas</span>
                        <span>·</span><span>custo <strong class="text-gray-900">{{ Dinheiro::brl((float) $resumoExecucoes->custo) }}</strong></span>
                        <span>·</span>
                        <a href="{{ route('app.admin.consultas', array_filter(array_merge($filtros, ['execucao' => 'sem_cliente']))) }}" class="hover:underline"
                           style="color:{{ (int) $resumoExecucoes->sem_cliente > 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-text)' }}">
                            <strong>{{ number_format((int) $resumoExecucoes->sem_cliente, 0, ',', '.') }}</strong> sem cliente
                            ({{ Dinheiro::brl((float) $resumoExecucoes->custo_sem_cliente) }})
                        </a>
                    </div>
                </div>
                <div class="overflow-x-auto">
                <table class="w-full text-sm tabela-cards">
                    <thead class="bg-gray-50 text-sm text-gray-500">
                        <tr>
                            <th class="px-3 py-2.5 text-left">Quando</th>
                            <th class="px-3 py-2.5 text-left">Quem pediu</th>
                            <th class="px-3 py-2.5 text-left">Canal</th>
                            <th class="px-3 py-2.5 text-left">Fonte</th>
                            <th class="px-3 py-2.5 text-left">Retorno</th>
                            <th class="px-3 py-2.5 text-right">Custo</th>
                            <th class="px-3 py-2.5 text-right">Cobrado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                    @forelse($execucoes as $ex)
                        <tr data-execucao="{{ $ex->id }}" data-categoria="{{ $ex->categoria }}"
                            @if($ex->categoria === 'sem_cliente') style="background-color:var(--ui-tint-red-bg)" @endif>
                            <td class="px-3 py-2 align-top text-gray-700 whitespace-nowrap" data-label="Quando">{{ $_fmt($ex->created_at, 'd/m/Y H:i:s') }}</td>
                            <td class="px-3 py-2 align-top" data-label="Quem pediu">
                                @if($ex->quem_id !== null)
                                    <a href="{{ route('app.admin.consultas', ['user' => $ex->quem_id]) }}" class="text-gray-900 hover:underline">{{ $ex->quem_nome }}</a>
                                    <div class="text-sm text-gray-500">{{ $ex->quem_email }}@if($ex->categoria === 'interno') · interno @endif</div>
                                @elseif($ex->categoria === 'sem_cliente')
                                    <span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:var(--ui-tint-red-text);background-color:var(--ui-tint-red-bg);border:1px solid var(--ui-tint-red-text)">SEM CLIENTE</span>
                                @elseif($ex->categoria === 'sem_conta')
                                    <span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:var(--ui-tint-amber-text);background-color:var(--ui-tint-amber-bg)">conta não registrada</span>
                                @else
                                    {{-- Titular é a própria OficialData: canário, smoke, linha de comando, suíte de testes. --}}
                                    <span class="text-gray-900">OficialData</span>
                                    <div class="text-sm text-gray-500">interno</div>
                                @endif
                            </td>
                            <td class="px-3 py-2 align-top text-gray-700" data-label="Canal">
                                {{ $ex->canal }}
                                @if($ex->consulta_lote_id)
                                    <div class="text-sm"><a href="{{ route('app.admin.consultas', ['lote' => $ex->consulta_lote_id]) }}" class="hover:underline" style="color:var(--ui-tint-action-text)">lote #{{ $ex->consulta_lote_id }}</a></div>
                                @endif
                            </td>
                            <td class="px-3 py-2 align-top text-gray-900" data-label="Fonte">
                                {{ $ex->fonte_nome }}
                                <div class="text-sm text-gray-500 break-all">{{ $ex->provedor }} · {{ $ex->slug }}</div>
                            </td>
                            <td class="px-3 py-2 align-top text-gray-700 whitespace-nowrap" data-label="Retorno">{{ $ex->status ?? '—' }}@if(filled($ex->code)) · {{ $ex->code }}@endif</td>
                            <td class="px-3 py-2 align-top text-right tabular-nums whitespace-nowrap {{ $ex->custo_reais > 0 ? 'font-semibold text-gray-900' : 'text-gray-500' }}" data-label="Custo">{{ Dinheiro::brl($ex->custo_reais) }}</td>
                            <td class="px-3 py-2 align-top text-right tabular-nums whitespace-nowrap text-gray-700" data-label="Cobrado">{{ $ex->preco_cliente_reais !== null ? Dinheiro::brl($ex->preco_cliente_reais) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-3 py-6 text-center text-gray-500 text-sm">Nenhuma chamada a fornecedor com estes filtros.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                </div>
            </section>
            <div class="mb-6 -mt-4">{{ $execucoes->links() }}</div>
        @endif

        {{-- Certidões monitoradas: uma assinatura por alvo (renovação pelo vencimento ou consulta a
             cada N dias). Os disparos dela viram lote e aparecem logo abaixo, na mesma lista dos
             pedidos — clicar no alvo recorta os dois pelo documento. --}}
        @if($aba === 'certidoes')
            <section class="bg-white rounded border border-gray-300 overflow-hidden mb-6" aria-labelledby="trilha-certidoes-titulo" data-trilha-certidoes>
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <h2 id="trilha-certidoes-titulo" class="text-lg font-semibold text-gray-900">Certidões monitoradas — CNPJ e CPF</h2>
                    <div class="text-sm text-gray-500 mt-0.5">
                        Um por alvo: renovação antes de vencer ou consulta periódica. Cada disparo vira um lote, listado abaixo.
                    </div>
                    @include('autenticado.admin.consultas._situacoes', ['situacoes' => $_situacoes($contagemCertidoes)])
                </div>
                <div class="overflow-x-auto">
                <table class="w-full text-sm tabela-cards">
                    <thead class="bg-gray-50 text-sm text-gray-500">
                        <tr>
                            <th class="px-3 py-2.5 text-left">Situação</th>
                            <th class="px-3 py-2.5 text-left">Conta</th>
                            <th class="px-3 py-2.5 text-left">Alvo</th>
                            <th class="px-3 py-2.5 text-left">O que acompanha</th>
                            <th class="px-3 py-2.5 text-left">Período</th>
                            <th class="px-3 py-2.5 text-right" title="Quantas vezes o monitoramento rodou e quanto cobrou no total.">Disparos</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                    @forelse($certidoes as $cert)
                        @php([$_corSit, $_fundoSit, $_rotSit] = $_tomSituacao($cert->situacao))
                        <tr data-certidao-monitorada="{{ $cert->id }}">
                            <td class="px-3 py-2 align-top whitespace-nowrap" data-label="Situação">
                                <div>
                                    <span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:{{ $_corSit }};background-color:{{ $_fundoSit }}">{{ $_rotSit }}</span>
                                    @if($cert->situacao === 'pausado' && $cert->pausada_motivo)
                                        <div class="text-sm text-gray-500 mt-0.5">por {{ $cert->pausada_motivo }}</div>
                                    @endif
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top" data-label="Conta">
                                <div>
                                    <a href="{{ route('app.admin.consultas', ['aba' => 'certidoes', 'user' => $cert->user_id]) }}" class="text-gray-900 hover:underline">{{ $cert->user_nome }}</a>
                                    <div class="text-sm text-gray-500">{{ $cert->user_email }}</div>
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top text-gray-900" data-label="Alvo">
                                <div>
                                    @if($cert->documento)
                                        <a href="{{ route('app.admin.consultas', array_filter(['aba' => 'certidoes', 'user' => $filtros['user'] ?? null, 'q' => $cert->documento])) }}"
                                           class="hover:underline" title="Ver os disparos deste alvo">{{ $cert->rotulo }}</a>
                                        <div class="text-sm text-gray-500 font-mono whitespace-nowrap">{{ Documento::formatar($cert->documento) }}</div>
                                    @else
                                        {{ $cert->rotulo }}
                                    @endif
                                    <div class="text-sm text-gray-500">{{ $cert->alvo_tipo_rotulo }}</div>
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top text-gray-700" data-label="O que acompanha">
                                <div>
                                    <div class="text-gray-900">{{ implode(', ', $cert->fontes_nomes) ?: '—' }}</div>
                                    <div class="text-sm text-gray-500">{{ $cert->modo_rotulo }}</div>
                                </div>
                            </td>
                            {{-- Início e fim numa coluna só: com as duas, a tabela não cabia ao lado da sidebar. --}}
                            <td class="px-3 py-2 align-top whitespace-nowrap tabular-nums" data-label="Período">
                                <div>
                                    <div class="text-gray-700">desde {{ $_fmt($cert->inicio) ?? '—' }}</div>
                                    @if($cert->fim)
                                        <div class="text-gray-700" title="O cancelamento não grava a hora: é a última alteração da assinatura.">até ≈ {{ $_fmt($cert->fim) }}</div>
                                    @elseif($cert->situacao === 'ativo' && $cert->proxima_execucao_em)
                                        <div class="text-sm text-gray-500">próximo {{ $_fmt($cert->proxima_execucao_em) }}</div>
                                    @else
                                        <div class="text-sm text-gray-500">em andamento</div>
                                    @endif
                                    @if($cert->ultima_execucao_em)
                                        <div class="text-sm text-gray-500">último {{ $_fmt($cert->ultima_execucao_em) }}</div>
                                    @endif
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top text-right whitespace-nowrap" data-label="Disparos">
                                <div>
                                    <div class="font-semibold tabular-nums text-gray-900">{{ number_format($cert->disparos, 0, ',', '.') }}</div>
                                    @if($cert->cobrado > 0)
                                        <div class="text-sm text-gray-500">{{ Dinheiro::brl($cert->cobrado) }}</div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-6 text-center text-gray-500 text-sm">Nenhuma certidão monitorada com estes filtros.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                </div>
            </section>
            <div class="mb-6 -mt-4">{{ $certidoes->links() }}</div>
            <h2 class="text-lg font-semibold text-gray-900 mb-2">Disparos — um lote por execução do monitoramento</h2>
        @endif

        @if(in_array($aba, ['pedidos', 'certidoes'], true))
        <div class="bg-white rounded border border-gray-300 overflow-hidden trilha-caixa">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2 trilha-resumo">
                <span class="text-base font-semibold text-gray-900 trilha-resumo__titulo">
                    {{ number_format($lotes->total(), 0, ',', '.') }} {{ $aba === 'certidoes' ? 'disparo(s)' : 'pedido(s)' }} ·
                    {{ number_format($resumo->alvos, 0, ',', '.') }} alvo(s) em {{ number_format($resumo->lotes, 0, ',', '.') }} lote(s)
                </span>
                {{-- Os dois lados do dinheiro na mesma faixa: o custo vem do ledger `provedor_custos`
                     (o que o fornecedor faturou), o cobrado é do LOTE inteiro e já LÍQUIDO de estorno. --}}
                <span class="text-sm text-gray-500 trilha-resumo__dinheiro"
                      title="Custo: ledger provedor_custos — o que o fornecedor faturou de nós. Lote anterior a 08/09/2026 não tem o vínculo gravado e entra como não medido. Cobrado: o débito do lote inteiro (não das linhas filtradas), menos o que foi estornado. Bônus: a parte do cobrado que saiu de saldo promocional (trial, ajuste do admin, saldo do plano). Receita: o resto — só o que entrou pelo Mercado Pago. Margem = receita − custo. Só clientes: contas internas (admin, e-mail do domínio próprio, smoke) ficam fora do dinheiro, como no painel admin.">
                    {{-- Cada par rótulo/valor num `trilha-kpi`: no celular os três viram blocos
                         lado a lado em vez de uma frase que quebrava no meio do valor. --}}
                    <span class="trilha-kpi">custo provedor <strong class="text-gray-900">{{ Dinheiro::brl($resumo->custo) }}</strong></span>
                    <span class="trilha-sep">·</span> <span class="trilha-kpi">cobrado nos lotes <strong class="text-gray-900">{{ Dinheiro::brl($resumo->cobrado) }}</strong></span>
                    {{-- Cobrado não é receita: consulta paga com trial ou ajuste do admin não trouxe
                         dinheiro. O bônus sai do cobrado antes da margem. --}}
                    <span class="trilha-sep">·</span> <span class="trilha-kpi">bônus <strong class="text-gray-900">{{ Dinheiro::brl($resumo->bonus) }}</strong></span>
                    <span class="trilha-sep">·</span> <span class="trilha-kpi">receita <strong class="text-gray-900">{{ Dinheiro::brl($resumo->receita) }}</strong></span>
                    <span class="trilha-sep">·</span> <span class="trilha-kpi">margem <strong style="color:{{ $resumo->margem < 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-tint-green-text)' }}">{{ Dinheiro::brl($resumo->margem) }}</strong></span>
                    {{-- Uso nosso fica fora da margem (regra do /app/admin), mas não some: o custo
                         dele é dinheiro que saiu, e escondê-lo inflaria a operação. --}}
                    @if($resumo->lotes_internos > 0)
                        <span class="trilha-sep">·</span> <span class="trilha-kpi" title="Lotes de contas internas (admin, e-mail do domínio próprio, smoke): fora do custo, do cobrado e da margem acima.">uso interno <strong class="text-gray-900">{{ Dinheiro::brl($resumo->custo_interno) }}</strong> em {{ number_format($resumo->lotes_internos, 0, ',', '.') }} lote(s)</span>
                    @endif
                    {{-- Margem cheia por falta de medição é a mentira mais convincente que uma tela
                         de dinheiro conta. Enquanto houver lote faturado sem linha no ledger, a
                         faixa DIZ que o custo está subestimado. --}}
                    @if(! $resumo->custo_medido)
                        <span class="ml-1 px-1.5 py-0.5 rounded font-semibold trilha-resumo__alerta"
                              style="color:#b45309;background-color:#fef3c7"
                              title="Estes lotes têm chamada faturada pela origem e nenhuma linha em provedor_custos — o custo real é MAIOR que o exibido, e a margem, menor.">
                            {{ $resumo->lotes_sem_custo }} lote(s) sem custo medido
                        </span>
                    @endif
                    @if(! $resumo->receita_medida)
                        <span class="ml-1 px-1.5 py-0.5 rounded font-semibold trilha-resumo__alerta"
                              style="color:#b45309;background-color:#fef3c7"
                              title="Estes lotes cobraram e não têm débito rateado no ledger — não dá para separar receita de bônus, e ficam fora da receita e da margem.">
                            {{ $resumo->lotes_sem_receita }} lote(s) sem receita medida
                        </span>
                    @endif
                </span>
            </div>
            <div class="overflow-x-auto">
            {{-- `trilha-lotes`: no celular o <tr> do lote vira card em grid próprio, como o
                 `.admin-users-table`. O `tabela-cards` genérico rotula célula a célula e o
                 cabeçalho fechado media 284px — 25 lotes davam 8 telas de rolagem. --}}
            <table class="w-full text-sm tabela-cards trilha-lotes">
                <thead class="bg-gray-50 text-sm text-gray-500">
                    <tr>
                        <th class="px-3 py-2.5 text-left">Pedido</th>
                        <th class="px-3 py-2.5 text-left">Usuário</th>
                        <th class="px-3 py-2.5 text-left">Alvo</th>
                        <th class="px-3 py-2.5 text-left">Fontes</th>
                        <th class="px-3 py-2.5 text-right" title="Custo: o que a OficialData pagou aos provedores nas fontes deste pedido. Cobrado: o débito do lote inteiro.">Dinheiro</th>
                        <th class="px-3 py-2.5 text-left">Horários e tempos</th>
                    </tr>
                </thead>
                @forelse($lotes as $lote)
                    @php($_linhas = $linhasPorLote[$lote->id] ?? collect())
                    <tbody class="border-t border-gray-200" data-consulta-lote="{{ $lote->id }}" data-aberto="{{ $_expandir ? '1' : '0' }}">
                        {{-- O card inteiro abre: mirar num chevron de 44px com o polegar é o que
                             faz uma tela "ter mobile" no papel e não no uso. O handler mora aqui e
                             NÃO no botão — nos dois, o clique no chevron borbulharia e o lote
                             abriria e fecharia no mesmo toque. O `closest('a')` deixa os links
                             (usuário) navegarem sem abrir um lote que a navegação vai descartar. --}}
                        <tr class="trilha-lote-cab {{ $temposPorLote->has($lote->id) ? 'trilha-lote-cab--assincrona' : '' }}" style="cursor:pointer"
                            onclick="if(event.target.closest('a'))return;var g=this.closest('tbody'),b=this.querySelector('button[aria-expanded]'),f=g.dataset.aberto==='1';g.dataset.aberto=f?'0':'1';g.querySelector('.trilha-fontes').hidden=f;b.setAttribute('aria-expanded',f?'false':'true');b.firstElementChild.textContent=f?'▸':'▾';">
                            <td class="px-3 py-2 align-top trilha-cel--pedido" data-label="Pedido">
                                {{-- O botão fica pelo teclado e pelo leitor de tela: Enter nele
                                     dispara o mesmo click, que sobe para a linha. --}}
                                <button data-admin-control="selection" type="button" aria-controls="trilha-fontes-{{ $lote->id }}" aria-expanded="{{ $_expandir ? 'true' : 'false' }}"
                                        class="flex items-center gap-1 font-mono text-sm text-gray-900 hover:underline">
                                    <span style="width:.7rem;display:inline-block;color:#9ca3af">{{ $_expandir ? '▾' : '▸' }}</span>#{{ $lote->id }}
                                </button>
                                <div class="text-sm text-gray-500 trilha-status">{{ $lote->status_label }}</div>
                                <div class="text-sm text-gray-500" title="Tela de onde o pedido saiu">via {{ $lote->tela }}</div>
                            </td>
                            {{-- Autoria só acrescenta informação quando alguém além do titular
                                 executou. A conta responsável segue visível em todos os casos. --}}
                            @php($_outrosExecutores = $lote->executores->reject(fn ($e) => (int) $e->id === (int) $lote->user_id))
                            <td class="px-3 py-2 align-top trilha-cel--usuario" data-label="Usuário">
                                <div class="trilha-quem">
                                    @if($_outrosExecutores->isNotEmpty())
                                        <span class="trilha-quem__rotulo">Consultado por</span>
                                        @foreach($_outrosExecutores as $executor)
                                            <a href="{{ route('app.admin.consultas', ['user' => $executor->id]) }}" class="trilha-quem__nome hover:underline">{{ $executor->name }}</a>@if(! $loop->last),@endif
                                        @endforeach
                                    @else
                                        <span class="trilha-quem__rotulo">Conta responsável</span>
                                    @endif
                                    <div class="trilha-quem__conta">@if($_outrosExecutores->isNotEmpty())na conta de @endif<a href="{{ route('app.admin.consultas', ['user' => $lote->user_id]) }}" class="hover:underline">{{ $lote->user_nome }}</a></div>
                                </div>
                                <div class="trilha-quem-desktop">
                                    <a href="{{ route('app.admin.consultas', ['user' => $lote->user_id]) }}" class="text-gray-900 hover:underline">{{ $lote->user_nome }}</a>
                                    <div class="text-sm text-gray-500">{{ $lote->user_email }}</div>
                                    <div class="text-sm text-gray-500">Conta responsável</div>
                                    @foreach($_outrosExecutores as $executor)
                                        <div class="text-sm text-gray-600">Executor:
                                            <a href="{{ route('app.admin.consultas', ['user' => $executor->id]) }}" class="hover:underline">{{ $executor->name }} — {{ $executor->email }}</a>
                                        </div>
                                    @endforeach
                                </div>
                            </td>
                            {{-- O alvo é o ASSUNTO do pedido: no celular vira o bloco de destaque do
                                 card, com rótulo próprio (lá não existe cabeçalho de coluna). --}}
                            <td class="px-3 py-2 align-top trilha-cel--alvo" data-label="Alvo">
                                <div class="trilha-alvo">
                                    <div class="trilha-rotulo-mobile">{{ $lote->alvos === 1 ? 'Alvo' : 'Alvos' }}</div>
                                    @if($lote->alvos === 1)
                                        {{-- Sem razão social o documento é o que identifica: um "—" na
                                             primeira linha e o CPF embaixo parecia alvo vazio. --}}
                                        @if(filled($lote->alvo_nome) || ! $lote->alvo_documento)
                                            <div class="text-gray-900">{{ $lote->alvo_nome ?: '—' }}</div>
                                        @endif
                                        @if($lote->alvo_documento)
                                            <div class="text-sm font-mono {{ filled($lote->alvo_nome) ? 'text-gray-500' : 'text-gray-900 trilha-alvo__doc-principal' }}">{{ Documento::formatar($lote->alvo_documento) }}</div>
                                        @endif
                                    @else
                                        <div class="text-gray-900">{{ $lote->alvos }} alvos</div>
                                    @endif
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top trilha-cel--fontes" data-label="Fontes">
                                <div class="text-gray-900">{{ $lote->fontes }} {{ $lote->fontes === 1 ? 'fonte' : 'fontes' }}</div>
                                {{-- A quebra por desfecho é o que faz o cabeçalho valer sozinho: sem
                                     ela o operador teria de abrir todos os lotes para achar a falha. --}}
                                <div class="flex flex-wrap gap-1 mt-0.5">
                                    @foreach($lote->desfechos as $_status => $_quantas)
                                        @php([$_cor, $_fundo] = $_tom($_status))
                                        <span class="whitespace-nowrap px-1.5 py-0.5 rounded text-sm font-semibold"
                                              style="color:{{ $_cor }};background-color:{{ $_fundo }}">
                                            {{ $_quantas }} {{ $_rotulo[$_status] ?? $_status }}
                                        </span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top text-right text-sm whitespace-nowrap trilha-cel--dinheiro" data-label="Dinheiro">
                                {{-- Wrapper único: no card do celular a célula é flex e três divs
                                     irmãs entrariam na mesma linha, colando "cobrado" no valor. --}}
                                <div class="trilha-dinheiro">
                                    @if($lote->custo_medido)
                                        <div class="text-gray-600">{{ Dinheiro::brl($lote->custo) }} <span class="text-gray-500">custo</span></div>
                                    @else
                                        <div class="text-gray-500" title="Este pedido queimou chamada faturada pela origem e não tem linha em provedor_custos (vínculo gravado só a partir de 08/09/2026). Zero aqui seria invenção.">— <span>custo não medido</span></div>
                                    @endif
                                    <div class="text-gray-900">{{ Dinheiro::brl($lote->cobrado) }}
                                        <span class="text-gray-500">cobrado</span>
                                        @if($lote->estornado > 0)
                                            <span class="text-gray-500" title="Bruto de {{ Dinheiro::brl($lote->cobrado + $lote->estornado) }} menos {{ Dinheiro::brl($lote->estornado) }} estornados por fonte que não entregou.">(líq.)</span>
                                        @endif
                                    </div>
                                    {{-- A margem sai da RECEITA, não do cobrado: o que foi pago com
                                         trial/ajuste/saldo do plano não trouxe dinheiro. --}}
                                    @if($lote->receita === null)
                                        <div class="text-gray-500" title="Lote cobrado sem débito rateado no ledger: não dá para separar o que foi dinheiro do que foi bônus.">— <span>receita não medida</span></div>
                                    @elseif($lote->bonus > 0)
                                        <div class="text-gray-900">{{ Dinheiro::brl($lote->receita) }} <span class="text-gray-500">receita</span>
                                            <span class="px-1.5 rounded font-semibold" style="color:#1d4ed8;background-color:#dbeafe" title="Parte do cobrado que saiu de saldo promocional (trial, ajuste do admin, saldo do plano).">{{ Dinheiro::brl($lote->bonus) }} bônus</span>
                                        </div>
                                    @endif
                                    @if($lote->interna)
                                        <div class="text-gray-500" title="Conta interna (admin, e-mail do domínio próprio ou smoke): fora da margem.">— <span>conta interna</span></div>
                                    @elseif($lote->custo_medido && $lote->margem !== null)
                                        <div style="color:{{ $lote->margem < 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-tint-green-text)' }}">{{ Dinheiro::brl($lote->margem) }} <span class="text-gray-500">margem</span></div>
                                    @else
                                        <div class="text-gray-500">— <span>margem</span></div>
                                    @endif
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top text-sm text-gray-500 whitespace-nowrap trilha-cel--data" data-label="Horários e tempos">
                                @if(($temposPorLote->get($lote->id) ?? collect())->isNotEmpty())
                                    @include('autenticado.admin.consultas._tempos', ['tempos' => $temposPorLote->get($lote->id), 'identificarFonte' => $lote->fontes > 1])
                                @else
                                    {{ $_fmt($lote->ultima) ?? '—' }}
                                    @if($lote->duracao_ms !== null)
                                        <div title="Do início ao fechamento do processamento desta consulta.">Processamento: {{ \App\Support\Duracao::humana($lote->duracao_ms) }}</div>
                                    @endif
                                @endif
                            </td>
                        </tr>
                        <tr id="trilha-fontes-{{ $lote->id }}" class="trilha-fontes" @if(! $_expandir) hidden @endif>
                            <td colspan="6" class="px-3 pb-3 pt-0" style="background-color:#f9fafb">
                                <table class="w-full text-sm tabela-cards trilha-fontes-tabela">
                                    <thead class="text-sm text-gray-500">
                                        <tr>
                                            <th class="px-2 py-1.5 text-left">Data</th>
                                            @if($lote->alvos > 1)<th class="px-2 py-1.5 text-left">Alvo</th>@endif
                                            <th class="px-2 py-1.5 text-left">Fonte</th>
                                            <th class="px-2 py-1.5 text-left">Resultado</th>
                                            <th class="px-2 py-1.5 text-left">Código</th>
                                            <th class="px-2 py-1.5 text-right">Custo provedor</th>
                                            <th class="px-2 py-1.5 text-right" title="O que o cliente pagou por esta fonte no pedido, antes de estorno. Registrado desde 30/09/2026, só em consulta avulsa.">Cobrado</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-200">
                                    @foreach($_linhas as $linha)
                                        @php([$_cor, $_fundo] = $_tom($linha->status))
                                        <tr>
                                            <td class="px-2 py-1.5 text-sm text-gray-500 whitespace-nowrap trilha-fcel--data" data-label="Data">
                                                {{ $_fmt($linha->consultado_em) ?? '—' }}
                                                @if(($linha->tempo_ms ?? null) !== null)
                                                    <div title="Soma das chamadas desta fonte à origem neste pedido (medido desde 25/09/2026).">chamadas: {{ \App\Support\Duracao::humana($linha->tempo_ms) }}</div>
                                                @endif
                                            </td>
                                            @if($lote->alvos > 1)
                                                <td class="px-2 py-1.5 text-sm trilha-fcel--alvo" data-label="Alvo">
                                                    <div class="trilha-alvo-fonte">
                                                        <div class="text-gray-900">{{ $linha->alvo_nome ?: '—' }}</div>
                                                        <div class="text-sm text-gray-500 font-mono">{{ $linha->alvo_documento ? Documento::formatar($linha->alvo_documento) : '' }}</div>
                                                    </div>
                                                </td>
                                            @endif
                                            <td class="px-2 py-1.5 text-gray-700 trilha-fcel--fonte" data-label="Fonte">
                                                <div>
                                                    <div>{{ $linha->fonte_nome }}</div>
                                                    <div class="text-sm text-gray-500 font-mono">{{ $linha->fonte_chave }}</div>
                                                </div>
                                            </td>
                                            <td class="px-2 py-1.5 trilha-fcel--resultado" data-label="Resultado">
                                                <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold"
                                                      style="color:{{ $_cor }};background-color:{{ $_fundo }}">
                                                    {{ $_rotulo[$linha->status] ?? ($linha->status ?: 'sem registro') }}
                                                </span>
                                                @if($linha->error_message)
                                                    <div class="text-sm text-gray-500 mt-0.5">{{ $linha->error_message }}</div>
                                                @endif
                                                @if($linha->tentativas)
                                                    <div class="text-sm text-gray-500 mt-0.5">{{ $linha->tentativas }} tentativa(s)</div>
                                                @endif
                                                {{-- 🔴 Re-execução não pode se passar por consulta normal. Sem este selo, a
                                                     linha da CEAT do lote 622 dizia "sucesso 200 às 23:55" e escondia que a
                                                     primeira chamada queimou R$ 0,24 num 607, o cliente foi estornado e a
                                                     certidão saiu numa SEGUNDA chamada, paga por nós. Âmbar de atenção
                                                     (#b45309) porque é desvio do fluxo normal, não erro atual. --}}
                                                @if($linha->reexecutada)
                                                    <div class="text-sm mt-0.5" style="color:#b45309"
                                                         title="Fonte re-executada por consultas:backfill-fonte @if($linha->reexecucao_motivo)— {{ $linha->reexecucao_motivo }}@endif. O cliente não foi cobrado de novo; a chamada foi paga por nós.">
                                                        re-executada{{ $linha->reexecucao_em ? ' em '.$_fmt($linha->reexecucao_em) : '' }}
                                                        @if($linha->reexecucao_status_anterior)
                                                            <span class="text-gray-500">· antes: {{ $linha->reexecucao_status_anterior }}</span>
                                                        @endif
                                                    </div>
                                                @endif
                                            </td>
                                            <td class="px-2 py-1.5 font-mono text-sm trilha-fcel--codigo" data-label="Código">
                                                {{-- 🔴 Houve retry: mostrar só o 200 de agora apagaria o código que
                                                     falhou — no lote 622, o 607 que custou R$ 0,24 e não entregou
                                                     certidão. A sequência vem do ledger (uma linha por chamada, que
                                                     sobrevive à limpeza do `_fontes_erro`); o `codigo_anterior` do
                                                     meta cobre o lote velho, sem vínculo no ledger. --}}
                                                @php($_antes = $linha->codigos_chamadas
                                                        ? array_slice($linha->codigos_chamadas, 0, -1)
                                                        : array_filter([$linha->reexecucao_codigo_anterior]))
                                                @if($_antes)
                                                    <span style="color:#b45309"
                                                          title="Código que a origem devolveu antes do retry. A chamada que falhou também foi cobrada.">{{ implode(' → ', $_antes) }}</span>
                                                    <span class="text-gray-400">→</span>
                                                @endif
                                                <span style="color:{{ $_cor }}">{{ $linha->codigo ?? '—' }}</span>
                                                {{-- Um número inferido citado à InfoSimples como se tivesse sido lido é
                                                     uma discussão perdida: a linha diz quando não viu o código. --}}
                                                {{-- 🔴 O código é da CHAMADA. Fonte com partes (TRF1–TRF5 do CJF) pode
                                                     voltar 200 com só algumas emitidas — a linha diz quais. --}}
                                                @if(!empty($linha->partes))
                                                    @php($_ok = count(array_filter($linha->partes, fn ($p) => $p['entregou'])))
                                                    <div class="mt-0.5 font-sans text-sm" style="color:{{ $_ok === count($linha->partes) ? '#047857' : '#b45309' }}">
                                                        {{ $_ok }} de {{ count($linha->partes) }} emitidas
                                                    </div>
                                                    <div class="flex flex-wrap gap-1 font-sans">
                                                        @foreach($linha->partes as $_p)
                                                            <span class="rounded px-1 text-xs font-semibold"
                                                                  style="color:{{ $_p['entregou'] ? '#047857' : '#b45309' }};background-color:{{ $_p['entregou'] ? '#ecfdf5' : '#fffbeb' }}"
                                                                  title="{{ $_p['sigla'] }}: {{ str_replace('_', ' ', $_p['resultado']) }}">{{ $_p['sigla'] }} {{ $_p['entregou'] ? '✓' : '✗' }}</span>
                                                        @endforeach
                                                    </div>
                                                @endif
                                                @if($linha->codigo_derivado)
                                                    <div class="text-sm text-gray-500" title="Resultado anterior ao registro do código; inferido do desfecho.">derivado</div>
                                                @elseif($linha->billable === false)
                                                    <div class="text-sm text-gray-500" title="A origem não faturou esta chamada.">não faturada</div>
                                                @endif
                                            </td>
                                            {{-- O ledger tem a chave (lote, fonte), não o alvo: num lote de
                                                 vários alvos a mesma fonte gerou N chamadas e a linha fica
                                                 em "—". O total honesto está no cabeçalho do pedido. --}}
                                            <td class="px-2 py-1.5 text-right text-sm text-gray-600 whitespace-nowrap trilha-fcel--custo" data-label="Custo provedor"
                                                @if($linha->custo === null) title="Sem custo atribuível a esta linha: ou a origem não faturou, ou o lote tem vários alvos e o ledger não guarda qual chamada foi de qual." @endif>
                                                {{ $linha->custo === null ? '—' : Dinheiro::brl($linha->custo) }}
                                                {{-- Duas chamadas na mesma fonte do mesmo pedido = a origem faturou duas
                                                     vezes. Somar em silêncio esconderia metade do custo de um defeito nosso. --}}
                                                @if(($linha->custo_chamadas ?? 0) > 1)
                                                    <div class="text-sm" style="color:#b45309"
                                                         title="A origem faturou {{ $linha->custo_chamadas }} chamadas desta fonte neste pedido — o valor acima é a soma.">
                                                        {{ $linha->custo_chamadas }} chamadas
                                                    </div>
                                                @endif
                                            </td>
                                            <td class="px-2 py-1.5 text-right text-sm text-gray-900 whitespace-nowrap trilha-fcel--cobrado" data-label="Cobrado"
                                                @if($linha->cobrado === null) title="Preço por fonte não registrado: pedido anterior a 30/09/2026 ou lote de plano. O total cobrado está no cabeçalho do pedido." @endif>
                                                {{ $linha->cobrado === null ? '—' : Dinheiro::brl($linha->cobrado) }}
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                    </tbody>
                @empty
                    <tbody>
                        <tr><td colspan="6" class="px-3 py-6 text-center text-gray-500 text-sm">Nenhuma consulta com esses filtros.</td></tr>
                    </tbody>
                @endforelse
            </table>
            </div>
        </div>

        <div class="mt-4">{{ $lotes->links() }}</div>
        @endif

        {{-- Monitoramentos: um por alvo, com início e encerramento, em monitoramento primeiro
             (20/10/2026). Responde "o que está sendo acompanhado"; o histórico abaixo responde "o que
             rodou". Os dois na aba de processos e OAB. --}}
        @if($aba === 'processos')
            <section class="bg-white rounded border border-gray-300 overflow-hidden" aria-labelledby="trilha-monitoramentos-titulo">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <h2 id="trilha-monitoramentos-titulo" class="text-lg font-semibold text-gray-900">Monitoramentos — processos, partes e OAB</h2>
                    <div class="text-sm text-gray-500 mt-0.5">
                        Um por alvo, com início e encerramento. Em monitoramento primeiro, depois pausados e encerrados.
                    </div>
                    @include('autenticado.admin.consultas._situacoes', ['situacoes' => $_situacoes($contagemMonitoramentos)])
                </div>
                <div class="overflow-x-auto">
                <table class="w-full text-sm tabela-cards">
                    <thead class="bg-gray-50 text-sm text-gray-500">
                        <tr>
                            <th class="px-3 py-2.5 text-left">Situação</th>
                            <th class="px-3 py-2.5 text-left">Conta</th>
                            <th class="px-3 py-2.5 text-left">Alvo</th>
                            <th class="px-3 py-2.5 text-left">Início</th>
                            <th class="px-3 py-2.5 text-left">Encerramento</th>
                            <th class="px-3 py-2.5 text-right" title="Verificações registradas desde 20/10/2026">Verificações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                    @forelse($monitoramentos as $mon)
                        @php([$_corSit, $_fundoSit, $_rotSit] = $_tomSituacao($mon->situacao))
                        <tr data-monitoramento-alvo="{{ $mon->tipo }}:{{ $mon->alvo_id }}">
                            <td class="px-3 py-2 align-top whitespace-nowrap" data-label="Situação">
                                <span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:{{ $_corSit }};background-color:{{ $_fundoSit }}">{{ $_rotSit }}</span>
                            </td>
                            <td class="px-3 py-2 align-top" data-label="Conta">
                                <div>
                                    <a href="{{ route('app.admin.consultas', ['user' => $mon->user_id]) }}" class="text-gray-900 hover:underline">{{ $mon->user_nome }}</a>
                                    <div class="text-sm text-gray-500">{{ $mon->user_email }}</div>
                                </div>
                            </td>
                            {{-- O alvo filtra o histórico de verificações abaixo por ele. Tipo e fonte vão
                                 de legenda: numa coluna própria, o nome do tribunal espremia a tabela. --}}
                            <td class="px-3 py-2 align-top text-gray-900" data-label="Alvo">
                                <div>
                                    <a href="{{ route('app.admin.consultas', array_filter(['user' => $filtros['user'] ?? null, 'monitoramento_tipo' => $mon->tipo, 'q' => $mon->rotulo])) }}"
                                       class="hover:underline {{ $mon->tipo === 'processo' ? 'font-mono whitespace-nowrap' : '' }}" title="Ver as verificações deste alvo">{{ $mon->rotulo ?: '—' }}</a>
                                    <div class="text-sm text-gray-500">{{ $mon->tipo_rotulo }}{{ $mon->fonte_nome ? ' · '.$mon->fonte_nome : '' }}</div>
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top text-gray-700 whitespace-nowrap tabular-nums" data-label="Início">{{ $_fmt($mon->inicio) ?? '—' }}</td>
                            <td class="px-3 py-2 align-top whitespace-nowrap tabular-nums" data-label="Encerramento">
                                @if($mon->fim)
                                    <span class="text-gray-700" @if($mon->fim_aproximado) title="Cancelada antes de 20/10/2026, quando o encerramento passou a ser gravado: é a última alteração da vigilância." @endif>{{ $mon->fim_aproximado ? '≈ ' : '' }}{{ $_fmt($mon->fim) }}</span>
                                @else
                                    <span class="text-gray-500">em andamento</span>
                                @endif
                            </td>
                            <td class="px-3 py-2 align-top text-right whitespace-nowrap" data-label="Verificações">
                                <div>
                                    <div class="font-semibold tabular-nums text-gray-900">{{ number_format((int) $mon->verificacoes, 0, ',', '.') }}</div>
                                    @if($mon->ultima_verificacao)
                                        <div class="text-sm text-gray-500">última {{ $_fmt($mon->ultima_verificacao) }}</div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-6 text-center text-gray-500 text-sm">Nenhum monitoramento com estes filtros.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                </div>
            </section>
            <div class="mt-4">{{ $monitoramentos->links() }}</div>
        @endif

        {{-- Verificações de processo, parte e OAB: rodam sozinhas e não viram lote, então a lista
             acima nunca as mostrou (20/10/2026). Uma linha por verificação, sem expansão — não há
             fontes dentro. Some quando o filtro é de lote, resultado ou código, que são do pedido. --}}
        @if($aba === 'processos')
            <section class="bg-white rounded border border-gray-300 overflow-hidden mt-6" aria-labelledby="trilha-monitoramento-titulo">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <h2 id="trilha-monitoramento-titulo" class="text-lg font-semibold text-gray-900">Verificações do monitoramento</h2>
                    <div class="text-sm text-gray-500 mt-0.5">
                        Verificações automáticas do agendador, uma linha por verificação. Não viram pedido. Registro desde 20/10/2026.
                    </div>
                    {{-- O mesmo recorte da lista: pessoa, fonte, período, busca e tipo. --}}
                    <div class="text-sm text-gray-600 mt-1 flex flex-wrap gap-x-2 gap-y-0.5" data-monitoramento-resumo>
                        <span><strong class="text-gray-900">{{ number_format((int) $resumoMonitoramento->verificacoes, 0, ',', '.') }}</strong> verificações</span>
                        <span>·</span><span><strong class="text-gray-900">{{ (int) $resumoMonitoramento->com_novidade }}</strong> com novidade</span>
                        <span>·</span><span><strong style="color:{{ (int) $resumoMonitoramento->sem_resposta > 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-text)' }}">{{ (int) $resumoMonitoramento->sem_resposta }}</strong> sem resposta ou adiadas</span>
                        <span>·</span><span>cobrado <strong class="text-gray-900">{{ Dinheiro::brl((float) $resumoMonitoramento->cobrado) }}</strong></span>
                        <span>·</span><span>estornado <strong class="text-gray-900">{{ Dinheiro::brl((float) $resumoMonitoramento->estornado) }}</strong></span>
                        <span>·</span><span>líquido <strong class="text-gray-900">{{ Dinheiro::brl($resumoMonitoramento->liquido) }}</strong></span>
                        {{-- O lado do fornecedor: a chamada da varredura saiu da aba "Fora de pedido". --}}
                        <span>·</span><span title="Ledger provedor_custos, origem monitoramento e vigilância de parte, no mesmo recorte de pessoa e período.">custo provedor <strong class="text-gray-900">{{ Dinheiro::brl($custoMonitoramento) }}</strong></span>
                        @if((int) $resumoMonitoramento->sem_valor > 0)
                            <span>·</span><span title="Verificações sem cobrança anotada: anteriores à anotação, ou cujo débito expirou antes de a varredura terminar.">{{ (int) $resumoMonitoramento->sem_valor }} sem valor registrado</span>
                        @endif
                    </div>
                </div>
                <div class="overflow-x-auto">
                <table class="w-full text-sm tabela-cards">
                    <thead class="bg-gray-50 text-sm text-gray-500">
                        <tr>
                            <th class="px-3 py-2.5 text-left">Quando</th>
                            <th class="px-3 py-2.5 text-left">Conta</th>
                            <th class="px-3 py-2.5 text-left">Tipo</th>
                            <th class="px-3 py-2.5 text-left">Alvo</th>
                            <th class="px-3 py-2.5 text-left">Fonte</th>
                            <th class="px-3 py-2.5 text-left">Resultado</th>
                            <th class="px-3 py-2.5 text-right" title="Débito da verificação e o motivo. R$ 0 por franquia, mês pago ou cota do plano não deixa linha no extrato, por isso o motivo aparece aqui.">Cobrado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                    @forelse($monitoramento as $exec)
                        @php([$_cor, $_fundo] = $_tomMonitor($exec->desfecho))
                        <tr data-monitoramento-execucao="{{ $exec->id }}">
                            <td class="px-3 py-2 align-top text-gray-700 whitespace-nowrap" data-label="Quando">{{ $_fmt($exec->created_at) }}</td>
                            <td class="px-3 py-2 align-top" data-label="Conta">
                                <a href="{{ route('app.admin.consultas', ['user' => $exec->user_id]) }}" class="text-gray-900 hover:underline">{{ $exec->user_nome }}</a>
                                <div class="text-sm text-gray-500">{{ $exec->user_email }}</div>
                            </td>
                            <td class="px-3 py-2 align-top text-gray-700" data-label="Tipo">{{ $exec->tipo_rotulo }}</td>
                            {{-- O alvo filtra a trilha por ele: o histórico de verificações de UM processo é a pergunta do suporte. --}}
                            <td class="px-3 py-2 align-top text-gray-900" data-label="Alvo">
                                {{-- Um item só: no celular o `td` vira flex, e o selo solto espremia o alvo. --}}
                                <div>
                                    @if(filled($exec->alvo_rotulo))
                                        <a href="{{ route('app.admin.consultas', array_filter(['user' => $filtros['user'] ?? null, 'monitoramento_tipo' => $exec->tipo, 'q' => $exec->alvo_rotulo])) }}"
                                           class="hover:underline {{ $exec->tipo === 'processo' ? 'font-mono' : '' }}" title="Ver todas as verificações deste alvo">{{ $exec->alvo_rotulo }}</a>
                                    @else
                                        —
                                    @endif
                                    {{-- Situação de HOJE: a linha é história, o selo diz que o acompanhamento acabou. --}}
                                    @if($exec->situacao_alvo === 'encerrado')
                                        <div class="mt-0.5"><span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:var(--ui-text-muted);background-color:var(--ui-surface-muted);border:1px solid var(--ui-border)" data-situacao-alvo="encerrado">monitoramento encerrado{{ $exec->encerrado_em ? ' em '.$_fmt($exec->encerrado_em) : '' }}</span></div>
                                    @elseif($exec->situacao_alvo === 'pausado')
                                        <div class="mt-0.5"><span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:var(--ui-tint-amber-text);background-color:var(--ui-tint-amber-bg)" data-situacao-alvo="pausado">monitoramento pausado</span></div>
                                    @endif
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top text-gray-700" data-label="Fonte">{{ $exec->fonte_nome }}</td>
                            <td class="px-3 py-2 align-top" data-label="Resultado">
                                <span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:{{ $_cor }};background-color:{{ $_fundo }}">{{ $exec->desfecho_rotulo }}</span>
                            </td>
                            <td class="px-3 py-2 align-top text-right whitespace-nowrap" data-label="Cobrado">
                                @if($exec->valor_cobrado !== null)
                                    <div class="font-semibold tabular-nums text-gray-900">{{ Dinheiro::brl($exec->valor_cobrado) }}</div>
                                @else
                                    <div class="text-gray-500">—</div>
                                @endif
                                <div class="text-sm text-gray-500">{{ $exec->cobranca_rotulo }}</div>
                                @if($exec->valor_estornado > 0)
                                    <div class="text-sm font-semibold" style="color:var(--ui-tint-green-text)">estornado {{ Dinheiro::brl($exec->valor_estornado) }}</div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-3 py-6 text-center text-gray-500 text-sm">Nenhuma verificação de monitoramento com estes filtros.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                </div>
            </section>
            <div class="mt-4">{{ $monitoramento->links() }}</div>
        @endif
    </div>
</div>

<style>
    /* A linha escolhida ganha faixa navy à esquerda em vez de fundo forte: a coluna de números é
       o conteúdo, e um bloco colorido atrás dela atrapalharia a leitura. */
    .trilha-pessoa--ativa {
        background-color: var(--ui-tint-action-bg);
        box-shadow: inset 3px 0 0 var(--ui-tint-action-text);
    }

    /* No celular o painel usa a largura toda da barra: 320px fixos num viewport de 390 sobram
       margem à direita e ainda apertam e-mail e número na mesma linha. */
    @media (max-width: 767px) {
        .trilha-pessoa-painel {
            width: 100%;
        }
    }

    /* Em 320px "#603 concluido" não cabe ao lado da data e o navegador quebrava DENTRO da
       palavra ("conclui/do"). Cada pedaço fica inteiro e desce junto quando falta largura. */
    @media (max-width: 767px) {
        .trilha-lotes .trilha-cel--pedido {
            flex-wrap: wrap;
        }
        .trilha-lotes .trilha-cel--pedido > * {
            white-space: nowrap;
        }
    }

    /* Celular (2026-09-24): um card por pedido, sem a moldura da caixa em volta — antes era card
       dentro de card, com borda e respiro dobrados. Escopo `.trilha-pagina` para ganhar do
       `.tabela-cards` genérico do app.css sem mexer nele (lá o `tr` vira card branco). */
    @media (max-width: 767px) {
        .trilha-pagina .trilha-caixa { background: transparent; border: 0; border-radius: 0; overflow: visible; }
        .trilha-pagina .trilha-resumo {
            display: block; padding: .75rem; margin-bottom: .75rem;
            background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: .5rem;
        }
        .trilha-pagina .trilha-resumo__titulo { display: block; font-size: .9375rem; margin-bottom: .5rem; }
        .trilha-pagina .trilha-resumo__dinheiro { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem; }
        .trilha-pagina .trilha-sep { display: none; }
        .trilha-pagina .trilha-kpi { display: flex; flex-direction: column; font-size: .75rem; line-height: 1.3; }
        .trilha-pagina .trilha-kpi strong { font-size: .9375rem; }
        .trilha-pagina .trilha-resumo__alerta { grid-column: 1 / -1; margin: 0 !important; justify-self: start; }

        .trilha-pagina .trilha-lotes > tbody {
            display: block; margin-bottom: .5rem; overflow: hidden;
            background: var(--ui-surface); border: 1px solid var(--ui-border) !important; border-radius: .5rem;
        }
        .trilha-pagina .trilha-lotes > tbody[data-aberto="1"] { border-color: var(--ui-action) !important; }
        .trilha-pagina .trilha-lotes .trilha-lote-cab {
            margin: 0; border: 0; border-radius: 0; background: transparent; padding: .5rem 0;
            grid-template-areas:
                "pedido   data"
                "usuario  usuario"
                "alvo     alvo"
                "fontes   fontes"
                "dinheiro dinheiro";
            gap: .125rem .5rem;
        }
        .trilha-pagina .trilha-lotes .trilha-lote-cab > td { padding: .125rem .75rem !important; }
        .trilha-pagina .trilha-lotes .trilha-cel--pedido { justify-content: flex-start; align-items: center; }
        .trilha-pagina .trilha-status {
            font-size: .75rem; padding: .0625rem .375rem; border-radius: .25rem;
            background: var(--ui-surface-strong); color: var(--ui-text-soft);
        }
        .trilha-pagina .trilha-lotes .trilha-cel--data { font-size: .8125rem; }
        .trilha-pagina .trilha-lotes .trilha-lote-cab--assincrona {
            grid-template-areas: "pedido pedido" "usuario usuario" "alvo alvo" "fontes fontes" "data data" "dinheiro dinheiro";
        }
        .trilha-pagina .trilha-lotes .trilha-lote-cab--assincrona .trilha-cel--data {
            display: block; text-align: left; white-space: normal;
        }
        .trilha-pagina [data-tempos-pedido] {
            display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .375rem; font-size: .875rem;
        }
        .trilha-pagina [data-tempos-pedido] > div:not([data-tempo-etapa]) { grid-column: 1 / -1; }
        .trilha-pagina [data-tempo-etapa] > .font-semibold { display: block; }
        .trilha-pagina .trilha-rotulo-mobile { display: block; font-size: .6875rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--ui-text-faint); }
        .trilha-pagina .trilha-lotes .trilha-cel--alvo { padding: .25rem .75rem .375rem !important; }
        .trilha-pagina .trilha-alvo {
            padding: .5rem .625rem; border-radius: .375rem;
            background: var(--ui-tint-action-bg); border-left: 3px solid var(--ui-action);
        }
        .trilha-pagina .trilha-lotes .trilha-cel--alvo .text-gray-900 { font-size: 1.0625rem; font-weight: 700; line-height: 1.3; }
        .trilha-pagina .trilha-lotes .trilha-cel--alvo .font-mono { font-size: .875rem; color: var(--ui-text-soft); }
        .trilha-pagina .trilha-alvo-fonte .text-gray-900 { font-weight: 700; }
        .trilha-pagina .trilha-lotes .trilha-cel--alvo .trilha-alvo__doc-principal { font-size: 1rem; color: var(--ui-text); }
        .trilha-pagina .trilha-quem { display: block; font-size: .9375rem; line-height: 1.35; }
        .trilha-pagina .trilha-quem-desktop { display: none; }
        .trilha-pagina .trilha-quem__rotulo { font-size: .8125rem; color: var(--ui-text-muted); }
        .trilha-pagina .trilha-quem__nome { font-weight: 700; color: var(--ui-text); }
        .trilha-pagina .trilha-quem__conta { font-size: .8125rem; color: var(--ui-text-muted); }
        .trilha-pagina .trilha-lotes .trilha-cel--fontes { padding-top: .375rem !important; }
        .trilha-pagina .trilha-lotes .trilha-cel--fontes > div:first-child { display: none; }
        .trilha-pagina .trilha-lotes .trilha-cel--dinheiro,
        .trilha-pagina .trilha-lotes .trilha-cel--dinheiro > * { text-align: left; white-space: normal; }
        .trilha-pagina .trilha-lotes .trilha-cel--dinheiro { margin-top: .375rem; padding-top: .5rem !important; border-top: 1px dashed var(--ui-border-soft) !important; }
        .trilha-pagina .trilha-dinheiro { display: flex; flex-wrap: wrap; gap: .125rem .875rem; font-size: .8125rem; }

        .trilha-pagina .trilha-lotes .trilha-fontes { border-top: 1px solid var(--ui-border-soft) !important; background: var(--ui-surface-muted) !important; padding-top: .5rem !important; }
        /* Data e custo dividiam a mesma linha com rótulos em caixa-alta de 14px e se sobrepunham
           ("16:59" por baixo de "CUSTO PROVEDOR"). Rótulo pequeno e sem caixa-alta, colado ao
           valor, e data sozinha na linha dela. */
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela tr {
            background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: .375rem;
            grid-template-areas:
                "alvo       alvo"
                "fonte      fonte"
                "resultado  resultado"
                "codigo     custo"
                "codigo     cobrado"
                "data       data";
            gap: .125rem .75rem;
        }
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela td[data-label] {
            display: flex; justify-content: flex-start; align-items: baseline; gap: .375rem; font-size: .8125rem;
        }
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela td[data-label]::before {
            font-size: .75rem; font-weight: 600; text-transform: none; letter-spacing: 0; margin: 0;
        }
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--custo,
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--cobrado { justify-content: flex-end; }
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--cobrado { grid-area: cobrado; }
        /* Resultado EMPILHA: selo, motivo e tentativas. Em linha (flex da regra acima) o selo caía
           por cima do motivo, que virava uma coluna de 200px, e "4 tentativa(s)" quebrava letra a
           letra ao lado — foi o card do CENPROT-SP no lote 747. */
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--resultado {
            flex-direction: column; align-items: flex-start; gap: .25rem;
        }
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--resultado > * { margin-top: 0 !important; max-width: 100%; }
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--resultado > div { font-size: .8125rem; line-height: 1.4; }
        /* O `min-width: 0` genérico espremia o código até "20 / 0" ao lado de "não faturada". */
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--codigo { flex-wrap: wrap; }
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--codigo > * { white-space: nowrap; flex-shrink: 0; }
        .trilha-pagina .trilha-lotes .trilha-fontes-tabela .trilha-fcel--fonte > div > div:first-child { font-weight: 600; }
    }

    @media (max-width: 359px) {
        .trilha-pagina [data-tempos-pedido] { grid-template-columns: 1fr; }
        .trilha-pagina [data-tempo-etapa] { display: grid; grid-template-columns: 6rem minmax(0, 1fr); gap: 0 .375rem; }
        .trilha-pagina [data-tempo-etapa] > .font-semibold { white-space: nowrap; }
        .trilha-pagina [data-tempo-etapa] > div { grid-column: 2; }
    }

    .trilha-rotulo-mobile { display: none; }
    .trilha-quem { display: none; }
    .trilha-cel--alvo .text-gray-900, .trilha-alvo-fonte .text-gray-900 { font-weight: 600; }

    /* Dedo não é ponteiro fino: a linha volta ao alvo de 44px que o design system pede, sem
       inflar o desktop, onde a lista precisa caber sem virar rolagem infinita. */
    @media (pointer: coarse) {
        .trilha-pessoa-painel [data-pessoa-opcao] {
            min-height: 44px;
        }
    }
</style>

<script>
(function () {
    if (window._cleanupFunctions && window._cleanupFunctions.trilhaPessoa) {
        window._cleanupFunctions.trilhaPessoa();
    }

    // Conta a partir da duração calculada pelo servidor: o relógio/fuso do navegador não interfere.
    var inicioContadores = performance.now();
    var contadores = Array.from(document.querySelectorAll('[data-trilha-decorrido-ms]'));
    function atualizarContadores() {
        contadores.forEach(function (contador) {
            var segundos = Math.floor((Number(contador.dataset.trilhaDecorridoMs) + performance.now() - inicioContadores) / 1000);
            var horas = Math.floor(segundos / 3600), minutos = Math.floor((segundos % 3600) / 60);
            contador.textContent = horas ? horas + ' h ' + minutos + ' min'
                : minutos ? minutos + ' min ' + (segundos % 60) + ' s' : segundos + ' s';
        });
    }
    var intervaloContadores = contadores.length ? setInterval(atualizarContadores, 1000) : null;

    function fecharPops(exceto) {
        document.querySelectorAll('[data-pop-panel]').forEach(function (p) {
            if (p === exceto) return;
            p.classList.add('hidden');
            var ch = p.parentElement.querySelector('[data-pop-chevron]');
            if (ch) ch.style.transform = '';
        });
    }

    function onClick(e) {
        var toggle = e.target.closest('[data-pop-toggle]');
        if (toggle) {
            e.preventDefault();
            var panel = toggle.parentElement.querySelector('[data-pop-panel]');
            var aberto = !panel.classList.contains('hidden');
            fecharPops();
            if (!aberto) {
                panel.classList.remove('hidden');
                var ch = toggle.querySelector('[data-pop-chevron]');
                if (ch) ch.style.transform = 'rotate(180deg)';
                var busca = panel.querySelector('[data-pessoa-busca]');
                if (busca) busca.focus();
            }
            return;
        }

        // Escolher a linha JÁ aplica o filtro: o operador veio trocar de pessoa, não preencher um
        // formulário. O submit leva junto fonte, período e busca que já estavam na tela.
        var opcao = e.target.closest('[data-pessoa-opcao]');
        if (opcao) {
            e.preventDefault();
            var form = opcao.closest('form');
            form.querySelector('[data-pessoa-user]').value = opcao.dataset.user || '';
            form.querySelector('[data-pessoa-escopo]').value = opcao.dataset.escopo || 'conta';
            form.requestSubmit ? form.requestSubmit() : form.submit();
            return;
        }

        if (!e.target.closest('[data-pop-panel]')) fecharPops();
    }

    function onBusca(e) {
        var campo = e.target.closest('[data-pessoa-busca]');
        if (!campo) return;
        var termo = campo.value.trim().toLowerCase();
        var lista = campo.closest('[data-pop-panel]').querySelector('[data-pessoa-lista]');
        var achou = 0;

        lista.querySelectorAll('[data-pessoa-opcao]').forEach(function (linha) {
            var bate = !termo || (linha.dataset.busca || '').indexOf(termo) !== -1;
            linha.hidden = !bate;
            if (bate) achou++;
        });

        // Bloco de conta sem nenhuma linha visível some inteiro, senão sobram separadores órfãos.
        lista.querySelectorAll(':scope > div').forEach(function (bloco) {
            var visiveis = bloco.querySelectorAll('[data-pessoa-opcao]:not([hidden])').length;
            bloco.hidden = visiveis === 0;
        });

        var vazio = lista.querySelector('[data-pessoa-vazio]');
        if (vazio) vazio.classList.toggle('hidden', achou > 0);
    }

    function onKey(e) {
        if (e.key === 'Escape') fecharPops();
    }

    document.addEventListener('click', onClick);
    document.addEventListener('input', onBusca);
    document.addEventListener('keydown', onKey);

    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.trilhaPessoa = function () {
        if (intervaloContadores !== null) clearInterval(intervaloContadores);
        document.removeEventListener('click', onClick);
        document.removeEventListener('input', onBusca);
        document.removeEventListener('keydown', onKey);
    };
})();
</script>
