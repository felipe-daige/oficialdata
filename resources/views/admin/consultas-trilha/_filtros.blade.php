@use('App\Support\Dinheiro')
@use('App\Support\Documento')
@use('App\Support\HoraBr')
        <form method="GET" action="{{ route('app.admin.consultas') }}" class="flex flex-wrap items-end gap-3 mb-4" data-mobile-filters>
            <input type="hidden" name="gaveta" value="trilha">
            <input type="hidden" name="lote" value="{{ $filtros['lote'] ?? '' }}" data-filtro>
            <input type="hidden" name="aba" value="{{ $aba }}">
            @include('admin.consultas-trilha._seletor-pessoa')

            <label class="block" style="flex:1 1 14rem">
                <span class="text-sm font-semibold adm-secundario">Fonte</span>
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
                <span class="text-sm font-semibold adm-secundario">Resultado</span>
                    <select name="status" style="border:1px solid var(--ui-border)" class="auth-control mt-1 w-full rounded text-sm">
                    <option value="">Todos</option>
                    @foreach($_rotulo as $valor => $rotulo)
                        <option value="{{ $valor }}" @selected(($filtros['status'] ?? '') === $valor)>{{ $rotulo }}</option>
                    @endforeach
                </select>
            </label>
            @endif
            <label class="block" style="flex:0 0 9rem">
                <span class="text-sm font-semibold adm-secundario">De</span>
                <input type="date" name="de" value="{{ $filtros['de'] ?? '' }}"
                       style="border:1px solid var(--ui-border)" class="auth-control mt-1 w-full rounded text-sm px-2">
            </label>
            <label class="block" style="flex:0 0 9rem">
                <span class="text-sm font-semibold adm-secundario">Até</span>
                <input type="date" name="ate" value="{{ $filtros['ate'] ?? '' }}"
                       style="border:1px solid var(--ui-border)" class="auth-control mt-1 w-full rounded text-sm px-2">
            </label>
            <label class="block" style="flex:1 1 14rem">
                <span class="text-sm font-semibold adm-secundario">Alvo ou e-mail</span>
                <input type="text" name="q" value="{{ $filtros['q'] ?? '' }}"
                       placeholder="{{ $aba === 'processos' ? 'Número do processo, OAB, parte ou e-mail' : 'CNPJ, razão social ou e-mail' }}"
                       style="border:1px solid var(--ui-border)" class="auth-control mt-1 w-full rounded text-sm px-2">
            </label>
            @if($aba === 'processos')
            <label class="block" style="flex:0 0 11rem">
                <span class="text-sm font-semibold adm-secundario">Tipo</span>
                <select name="monitoramento_tipo" style="border:1px solid var(--ui-border)" class="auth-control mt-1 w-full rounded text-sm">
                    <option value="">Todos</option>
                    @foreach(['processo' => 'Processos', 'parte' => 'Partes', 'oab' => 'OAB'] as $_valor => $_nome)
                        <option value="{{ $_valor }}" @selected(($filtros['monitoramento_tipo'] ?? '') === $_valor)>{{ $_nome }}</option>
                    @endforeach
                </select>
            </label>
            @endif
            {{-- Situação de hoje do alvo: filtro da faixa, no lugar do seletor solto acima da lista. --}}
            @if(in_array($aba, ['certidoes', 'processos'], true))
            <label class="block" style="flex:0 0 11rem">
                <span class="text-sm font-semibold adm-secundario">Situação</span>
                <select name="monitoramento_situacao" style="border:1px solid var(--ui-border)" class="auth-control mt-1 w-full rounded text-sm">
                    <option value="">Todas</option>
                    @foreach(['ativo' => 'Em monitoramento', 'pausado' => $aba === 'certidoes' ? 'Pausadas' : 'Pausados', 'encerrado' => $aba === 'certidoes' ? 'Encerradas' : 'Encerrados'] as $_valor => $_nome)
                        <option value="{{ $_valor }}" @selected(($filtros['monitoramento_situacao'] ?? '') === $_valor)>{{ $_nome }}</option>
                    @endforeach
                </select>
            </label>
            @endif
            @if($aba === 'fora')
            <label class="block" style="flex:0 0 11rem">
                <span class="text-sm font-semibold adm-secundario">Quem pediu</span>
                <select name="execucao" style="border:1px solid var(--ui-border)" class="auth-control mt-1 w-full rounded text-sm">
                    <option value="">Todos</option>
                    <option value="sem_cliente" @selected(($filtros['execucao'] ?? '') === 'sem_cliente')>Só sem cliente</option>
                </select>
            </label>
            @endif
            {{-- O raro fica guardado: código do provedor é pergunta de suporte, não de todo dia. --}}
            @if(in_array($aba, ['pedidos', 'certidoes'], true))
            <details class="trilha-mais-filtros"{{ filled($filtros['codigo'] ?? null) ? ' open' : '' }}>
                <summary class="auth-control text-sm">Mais filtros</summary>
                <label class="block trilha-mais-filtros__campo">
                    <span class="text-sm font-semibold adm-secundario">Código</span>
                    <input type="text" name="codigo" value="{{ $filtros['codigo'] ?? '' }}" placeholder="620"
                           style="border:1px solid var(--ui-border)" class="auth-control mt-1 w-full rounded text-sm px-2">
                </label>
            </details>
            @endif
            <button data-admin-button="primary" type="submit" class="auth-control text-sm hover:opacity-90" >Filtrar</button>
            <a data-admin-button="secondary" href="{{ route('app.admin.consultas', ['gaveta' => 'trilha'] + ($aba === 'pedidos' ? [] : ['aba' => $aba])) }}" class="auth-control inline-flex items-center text-sm">Limpar</a>
        </form>
