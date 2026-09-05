{{-- Marketing — a fila de trabalho do dia.

     A tela responde três perguntas, nessa ordem: o que está ATRASADO, quem chegou AGORA e quem
     ninguém tocou. Por isso os cartões do topo são links de filtro e não enfeite: o número que
     assusta tem de ser o caminho para a lista que ele conta.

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
    $rotuloResultado = \App\Models\ContatoMarketing::RESULTADOS;

    // Os filtros que sobrevivem a um clique em chip/cartão/ordenação. `page` fica de fora de
    // propósito: mudar de filtro e cair na página 4 da lista nova é como um filtro parece vazio.
    $manter = array_filter([
        'q' => $filtros['q'],
        'dias' => $filtros['dias'],
        'persona' => $filtros['persona'],
        'ordenar' => $filtros['ordenar'],
    ], fn ($v) => $v !== '' && $v !== null);

    $linkFiltro = fn (array $troca) => '/app/marketing?'.http_build_query(array_merge($manter, $troca));

    $iniciais = function ($nome, $email) {
        $partes = preg_split('/\s+/', trim((string) $nome)) ?: [];
        $partes = array_values(array_filter($partes));
        if ($partes === []) {
            return mb_strtoupper(mb_substr((string) $email, 0, 1));
        }
        $ultima = count($partes) > 1 ? end($partes) : '';
        return mb_strtoupper(mb_substr($partes[0], 0, 1).mb_substr((string) $ultima, 0, 1));
    };

    $temFiltro = $filtros['q'] !== '' || $filtros['persona'] !== '' || $filtros['situacao'] !== 'todos' || (int) $filtros['dias'] !== 30;
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Marketing — Clientes novos</h1>
                <p class="text-xs text-gray-500 mt-0.5">
                    Quem se cadastrou, como falar com essa pessoa e o que já foi conversado.
                    <span class="text-gray-400">· {{ $fmtN($clientes->total()) }} no filtro atual</span>
                </p>
            </div>
            {{-- Sem `data-link`: a resposta é um arquivo, e o SPA jogaria o CSV dentro do #app. --}}
            <a href="/app/marketing/exportar.csv?{{ http_build_query(array_merge($manter, ['situacao' => $filtros['situacao']])) }}"
               class="admin-action inline-flex items-center gap-1.5 px-3 py-2 rounded-md border border-gray-300 text-[11px] font-bold uppercase tracking-wide text-gray-700 bg-white hover:bg-gray-50">
                Exportar CSV
            </a>
        </div>

        @include('autenticado.marketing.partials.nav', ['tab' => 'clientes'])

        @if(session('status'))
            <div class="mb-4 rounded border p-3 text-[12px]" style="border-color:var(--ui-tint-green-border); background-color:var(--ui-tint-green-bg); color:var(--ui-tint-green-text)" role="status">
                {{ session('status') }}
            </div>
        @endif

        @if($errors->any())
            <div class="mb-4 rounded border p-3 text-[12px]" style="border-color:var(--ui-tint-red-border); background-color:var(--ui-tint-red-bg); color:var(--ui-tint-red-text)" role="alert">
                <p class="font-bold">O contato não foi registrado.</p>
                <ul class="mt-1 list-disc pl-5 space-y-0.5">
                    @foreach($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach
                </ul>
            </div>
        @endif

        {{-- Números do topo: contam PESSOA, nunca dinheiro. Os três primeiros são chegada (o que
             marketing não controla), os três últimos são fila (o que marketing controla). Cada um
             leva para a lista que ele conta. --}}
        <div class="grid grid-cols-2 lg:grid-cols-6 gap-3 mb-4">
            @foreach([
                ['Cadastros hoje', $kpis['hoje'], '#0b1f3a', ['dias' => 1, 'situacao' => 'todos']],
                ['Últimos 7 dias', $kpis['semana'], '#1d4ed8', ['dias' => 7, 'situacao' => 'todos']],
                ['Últimos 30 dias', $kpis['mes'], '#475569', ['dias' => 30, 'situacao' => 'todos']],
                ['Retorno atrasado', $kpis['atrasado'], '#b91c1c', ['dias' => 0, 'situacao' => 'atrasado']],
                ['Retorno hoje', $kpis['retorno_hoje'], '#7c3aed', ['dias' => 0, 'situacao' => 'retorno_hoje']],
                ['Sem contato (30d)', $kpis['sem_contato'], '#b45309', ['dias' => 30, 'situacao' => 'sem_contato']],
            ] as [$rotulo, $valor, $cor, $destino])
                @php
                    $situacaoDestino = $destino['situacao'] ?? 'todos';
                    $ativo = $filtros['situacao'] === $situacaoDestino && (int) $filtros['dias'] === (int) $destino['dias'];
                @endphp
                <a href="/app/marketing?{{ http_build_query(array_merge(array_diff_key($manter, ['dias' => 1]), $destino)) }}" data-link
                   class="bg-white rounded border p-3 block hover:border-gray-400 {{ $ativo ? 'border-gray-800' : 'border-gray-300' }}">
                    <p class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide">{{ $rotulo }}</p>
                    <p class="text-2xl font-bold mt-1 tabular-nums" style="color:{{ $valor > 0 ? $cor : '#9ca3af' }}">{{ $fmtN($valor) }}</p>
                </a>
            @endforeach
        </div>

        {{-- Filas, com o tamanho de cada uma. O chip diz quantos existem do outro lado: uma faixa
             de filtros sem número obriga a clicar em todos para descobrir onde está o trabalho. --}}
        <div class="flex flex-wrap gap-1.5 mb-3">
            @foreach($situacoes as $chave => $rotulo)
                @php
                    $qtd = $contagens[$chave] ?? 0;
                    $ativa = $filtros['situacao'] === $chave;
                @endphp
                <a href="{{ $linkFiltro(['situacao' => $chave]) }}" data-link
                   class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-full border text-[11px] font-semibold {{ $ativa ? 'text-white border-transparent' : 'bg-white border-gray-300 text-gray-600 hover:border-gray-400' }}"
                   @if($ativa) style="background-color:#0b1f3a" aria-current="page" @endif>
                    {{ $rotulo }}
                    <span class="tabular-nums {{ $ativa ? 'text-white' : 'text-gray-400' }}">{{ $fmtN($qtd) }}</span>
                </a>
            @endforeach
        </div>

        <form method="GET" class="bg-white rounded border border-gray-300 p-3 mb-4 flex flex-col sm:flex-row sm:items-end gap-3" data-mobile-filters>
            <input type="hidden" name="situacao" value="{{ $filtros['situacao'] }}">
            <div class="flex-1">
                <label for="mkt-q" class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Buscar</label>
                <input id="mkt-q" type="text" name="q" value="{{ $filtros['q'] }}" placeholder="nome, e-mail, empresa ou telefone" class="w-full text-[13px] py-2.5 px-3 border border-gray-300 rounded focus:border-gray-800 focus:ring-0 focus:outline-none">
            </div>
            <div class="sm:w-52">
                <label for="mkt-persona" class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Perfil declarado</label>
                <select id="mkt-persona" name="persona" class="w-full text-[13px] py-2.5 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
                    <option value="">Todos os perfis</option>
                    @foreach($personas as $slug => $rotulo)
                        <option value="{{ $slug }}" @selected($filtros['persona'] === $slug)>{{ $rotulo }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:w-40">
                <label for="mkt-dias" class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Cadastrados em</label>
                <select id="mkt-dias" name="dias" class="w-full text-[13px] py-2.5 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
                    @foreach([1 => 'Hoje', 7 => '7 dias', 30 => '30 dias', 90 => '90 dias', 0 => 'Sempre'] as $val => $lbl)
                        <option value="{{ $val }}" @selected((int) $filtros['dias'] === $val)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:w-48">
                <label for="mkt-ordenar" class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Ordenar por</label>
                <select id="mkt-ordenar" name="ordenar" class="w-full text-[13px] py-2.5 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
                    @foreach(['created_at' => 'Cadastro mais recente', 'ultimo_contato_em' => 'Último contato', 'proximo_retorno_em' => 'Retorno mais próximo'] as $val => $lbl)
                        <option value="{{ $val }}" @selected($filtros['ordenar'] === $val)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="filtro-acao w-full sm:w-auto text-[12px] font-bold uppercase tracking-wide py-2.5 px-5 rounded text-white hover:opacity-90" style="background-color:#1d4ed8">Filtrar</button>
            @if($temFiltro)
                <a href="/app/marketing" data-link class="admin-action inline-flex items-center justify-center px-3 py-2.5 rounded-md border border-gray-300 text-[11px] font-bold uppercase tracking-wide text-gray-600 bg-white hover:bg-gray-50">Limpar</a>
            @endif
        </form>

        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <table class="w-full text-sm tabela-cards">
                <thead class="bg-gray-50 text-[10px] uppercase tracking-wide text-gray-400">
                    <tr>
                        <th class="text-left px-3 py-2.5">Cliente</th>
                        <th class="text-left px-3 py-2.5">Perfil declarado</th>
                        <th class="text-left px-3 py-2.5">Cadastro</th>
                        <th class="text-left px-3 py-2.5">Situação</th>
                        <th class="text-right px-3 py-2.5 w-72">Falar agora</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                @forelse($clientes as $c)
                    @php
                        $nome = trim($c->name.' '.$c->sobrenome);
                        $modelo = $mensagens->padrao($c);
                        $ultimo = $c->ultimo_contato_resultado;
                        $encerrado = in_array((string) $ultimo, \App\Models\ContatoMarketing::RESULTADOS_ENCERRADOS, true);
                        $retorno = $c->proximo_retorno_em && ! $encerrado
                            ? \Carbon\Carbon::parse($c->proximo_retorno_em)
                            : null;
                        $atrasado = $retorno && $retorno->isPast();
                        $novo = \Carbon\Carbon::parse($c->created_at)->setTimezone(HoraBr::FUSO)->isToday();
                    @endphp
                    <tr class="hover:bg-gray-50/60">
                        <td class="px-3 py-2.5" data-label="Cliente">
                            <div class="flex items-start gap-2.5 min-w-0">
                                {{-- Iniciais e não foto: não existe avatar no cadastro, e a bolinha
                                     dá à lista uma âncora para o olho correr entre as linhas. Some
                                     no celular: ali a tabela vira cartão e a bolinha ficaria
                                     solta no meio da linha "Cliente", empurrando o nome. --}}
                                <span class="shrink-0 hidden sm:inline-flex items-center justify-center rounded-full text-[11px] font-bold text-white"
                                      style="width:34px; height:34px; background-color:{{ $atrasado ? '#b91c1c' : ($ultimo ? ($corResultado[$ultimo] ?? '#475569') : '#334155') }}" aria-hidden="true">{{ $iniciais($nome, $c->email) }}</span>
                                <div class="min-w-0">
                                    <a href="{{ route('app.marketing.clientes.show', $c->id) }}" data-link class="text-left font-semibold text-gray-900 hover:text-blue-700 hover:underline">{{ $nome ?: 'Sem nome' }}</a>
                                    @if($novo)
                                        <span class="ml-1 px-1.5 py-0.5 rounded text-[9px] font-bold uppercase text-white" style="background-color:#0b1f3a">novo</span>
                                    @endif
                                    <span class="text-[10px] font-mono text-gray-400 ml-1">#{{ $c->id }}</span>
                                    <div class="text-[11px] text-gray-400 truncate">{{ $c->email }}</div>
                                    <div class="mt-1 flex flex-wrap gap-1">
                                        @if($c->empresa)
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase text-white" style="background-color:#334155">{{ \Illuminate\Support\Str::limit($c->empresa, 26) }}</span>
                                        @endif
                                        @if($c->marketing_opt_in)
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase text-white" style="background-color:#15803d">aceitou contato</span>
                                        @endif
                                        @if(! $c->email_verified_at)
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase text-white" style="background-color:#b45309">e-mail não confirmado</span>
                                        @endif
                                        @if($c->conta_papel && $c->conta_papel !== 'owner')
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase text-white" style="background-color:#0f766e">membro de equipe</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="px-3 py-2.5 text-[12px] text-gray-600" data-label="Perfil declarado">
                            @php($objetivo = $servico->rotuloObjetivo($c->persona, $c->objetivo_inicial))
                            <span class="block">{{ $servico->rotuloPersona($c->persona) }}{{ $c->cargo ? ' · '.$c->cargo : '' }}</span>
                            @if($objetivo)
                                {{-- "Objetivo:" e não "quer …": o rótulo vem capitalizado do catálogo do cadastro
                                     ("Avaliar um fornecedor"), e emendá-lo numa frase produzia "quer Avaliar". --}}
                                <span class="block text-[10px] text-gray-400">Objetivo: {{ \Illuminate\Support\Str::limit($objetivo, 40) }}</span>
                            @endif
                            @if($c->telefone)
                                <span class="block text-[10px] text-gray-400">{{ \App\Support\TelefoneBr::formatar($c->telefone) }}</span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5 text-[12px] text-gray-600" data-label="Cadastro">
                            <span class="block">{{ HoraBr::de($c->created_at, 'd/m/Y H:i') }}</span>
                            <span class="block text-[10px] text-gray-400">{{ $emDias($c->created_at) }}</span>
                        </td>
                        <td class="px-3 py-2.5 text-[12px]" data-label="Situação">
                            @if($ultimo)
                                <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold uppercase text-white" style="background-color:{{ $corResultado[$ultimo] ?? '#6b7280' }}">{{ $rotuloResultado[$ultimo] ?? $ultimo }}</span>
                                <span class="block text-[10px] text-gray-400 mt-0.5">
                                    {{ $emDias($c->ultimo_contato_em) }} · {{ $fmtN($c->qtd_contatos) }} contato(s){{ $c->ultimo_contato_autor ? ' · '.$c->ultimo_contato_autor : '' }}
                                </span>
                            @else
                                <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold uppercase text-white" style="background-color:#b45309">nunca contatado</span>
                            @endif
                            @if($retorno)
                                <span class="block text-[10px] font-semibold mt-0.5" style="color:{{ $atrasado ? '#b91c1c' : '#7c3aed' }}">
                                    Retorno {{ $emDias($retorno) }} ({{ HoraBr::de($retorno, 'd/m') }})
                                </span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5 text-right" data-label="Falar agora">
                            <div class="flex flex-col sm:flex-row justify-end gap-1.5">
                                @if($modelo && $modelo['whatsapp'])
                                    <a href="{{ $modelo['whatsapp'] }}" target="_blank" rel="noopener" class="admin-action inline-flex flex-1 sm:flex-none items-center justify-center gap-1.5 px-3 py-2 rounded-md text-[11px] font-bold uppercase tracking-wide text-white hover:opacity-90 whitespace-nowrap" style="background-color:#15803d" title="Abre o WhatsApp com o texto de {{ $modelo['titulo'] }}">WhatsApp</a>
                                @else
                                    <span class="inline-flex flex-1 sm:flex-none items-center justify-center px-3 py-2 rounded-md text-[11px] font-bold uppercase tracking-wide text-gray-400 border border-gray-200 whitespace-nowrap" title="Cliente não informou telefone">Sem telefone</span>
                                @endif
                                {{-- Registrar sem sair da lista: quem trabalha a fila faz dez desses
                                     seguidos, e abrir/fechar ficha em cada um era o atrito que
                                     mantinha o histórico vazio. --}}
                                <button type="button"
                                        class="admin-action inline-flex flex-1 sm:flex-none items-center justify-center gap-1.5 px-3 py-2 rounded-md text-[11px] font-bold uppercase tracking-wide text-white hover:opacity-90 whitespace-nowrap"
                                        style="background-color:#1d4ed8"
                                        data-registrar
                                        data-nome="{{ $nome ?: $c->email }}"
                                        data-acao="{{ route('app.marketing.clientes.contatos.store', $c->id) }}">Registrar</button>
                                <a href="{{ route('app.marketing.clientes.show', $c->id) }}" data-link class="admin-action inline-flex flex-1 sm:flex-none items-center justify-center gap-1.5 px-3 py-2 rounded-md border border-gray-300 text-[11px] font-bold uppercase tracking-wide text-gray-700 bg-white hover:bg-gray-50 whitespace-nowrap">Ficha</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-3 py-10 text-center text-gray-400 text-sm">
                        @if($temFiltro)
                            Nenhum cliente neste filtro.
                            <a href="/app/marketing" data-link class="font-semibold text-blue-700 hover:underline">Limpar os filtros</a>.
                        @else
                            Ninguém se cadastrou nos últimos 30 dias.
                        @endif
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $clientes->withQueryString()->links() }}</div>
    </div>
</div>

{{-- Gaveta de registro rápido. UM formulário para a lista inteira: uma cópia por linha colocaria
     vinte formulários no DOM para atender um clique. O JS só troca o `action` e o nome no título. --}}
<div id="mkt-gaveta" hidden style="position:fixed; inset:0; z-index:60;">
    <div data-fechar style="position:absolute; inset:0; background:rgba(15,23,42,.45)"></div>
    <div role="dialog" aria-modal="true" aria-labelledby="mkt-gaveta-titulo"
         style="position:absolute; right:0; top:0; bottom:0; width:100%; max-width:440px; background:#fff; box-shadow:-8px 0 24px rgba(0,0,0,.15); overflow-y:auto">
        <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between gap-3">
            <h2 id="mkt-gaveta-titulo" class="text-[12px] font-bold text-gray-800 uppercase tracking-wide">Registrar contato</h2>
            <button type="button" data-fechar class="text-[11px] font-bold uppercase tracking-wide text-gray-500 hover:text-gray-800">Fechar</button>
        </div>
        <form method="POST" id="mkt-gaveta-form" class="p-4 space-y-3">
            @csrf
            <input type="hidden" name="origem" value="lista">
            @foreach(['q' => $filtros['q'], 'situacao' => $filtros['situacao'], 'dias' => $filtros['dias'], 'ordenar' => $filtros['ordenar'], 'persona' => $filtros['persona'], 'page' => request('page')] as $campo => $valor)
                <input type="hidden" name="{{ $campo }}" value="{{ $valor }}">
            @endforeach

            <p class="text-[11px] text-gray-500" data-gaveta-pessoa></p>

            <div>
                <label for="gaveta-canal" class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Canal</label>
                <select id="gaveta-canal" name="canal" required class="w-full text-[13px] py-2.5 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
                    @foreach($canais as $val => $lbl)<option value="{{ $val }}">{{ $lbl }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="gaveta-resultado" class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Resultado</label>
                <select id="gaveta-resultado" name="resultado" required class="w-full text-[13px] py-2.5 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
                    @foreach($resultados as $val => $lbl)<option value="{{ $val }}">{{ $lbl }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="gaveta-retorno" class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Voltar a falar</label>
                <select id="gaveta-retorno" name="retorno_dias" class="w-full text-[13px] py-2.5 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
                    @foreach([0 => 'Sem retorno marcado', 1 => 'Amanhã', 2 => 'Em 2 dias', 3 => 'Em 3 dias', 7 => 'Em 1 semana', 15 => 'Em 15 dias', 30 => 'Em 30 dias'] as $val => $lbl)
                        <option value="{{ $val }}">{{ $lbl }}</option>
                    @endforeach
                </select>
                <p class="text-[10px] text-gray-400 mt-1">O retorno cai às 9h. Quem virou cliente ou foi descartado sai da fila e não recebe retorno.</p>
            </div>
            <div>
                <label for="gaveta-anotacao" class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Anotação (opcional)</label>
                <textarea id="gaveta-anotacao" name="anotacao" rows="3" maxlength="2000" placeholder="O que a pessoa disse, o que ficou combinado." class="w-full text-[13px] py-2.5 px-3 border border-gray-300 rounded focus:border-gray-800 focus:ring-0 focus:outline-none"></textarea>
            </div>
            <button type="submit" class="w-full text-[12px] font-bold uppercase tracking-wide py-2.5 px-5 rounded text-white hover:opacity-90" style="background-color:#1d4ed8">Registrar contato</button>
        </form>
    </div>
</div>

<script>
    // Listener no `document` e uma vez só: a gaveta é recriada a cada render do SPA, então quem
    // guarda referência para o nó morto para de funcionar na segunda navegação. A flag evita
    // empilhar um listener por visita à tela.
    (function () {
        if (window.__mktGavetaLigada) return;
        window.__mktGavetaLigada = true;

        const gaveta = () => document.getElementById('mkt-gaveta');

        const fechar = () => {
            const g = gaveta();
            if (g) g.hidden = true;
        };

        document.addEventListener('click', (evento) => {
            const abrir = evento.target.closest('[data-registrar]');
            if (abrir) {
                const g = gaveta();
                if (!g) return;
                const form = g.querySelector('#mkt-gaveta-form');
                form.action = abrir.dataset.acao;
                form.reset();
                g.querySelector('[data-gaveta-pessoa]').textContent = abrir.dataset.nome;
                g.hidden = false;
                g.querySelector('#gaveta-canal').focus();
                return;
            }

            if (evento.target.closest('[data-fechar]')) fechar();
        });

        document.addEventListener('keydown', (evento) => {
            if (evento.key === 'Escape') fechar();
        });
    })();
</script>
