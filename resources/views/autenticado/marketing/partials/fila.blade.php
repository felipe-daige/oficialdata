{{-- Coluna da fila — chips de situação, busca, filtros avançados e a lista de leads.

     Extraída de index.blade.php na Task 6 (split): esta parcial é o conteúdo de `#mkt-fila`,
     tanto no full-load quanto na resposta AJAX que `marketing-fila.js` busca ao trocar de lead
     (o fetch pede a MESMA URL da index, só que com `X-Requested-With`, e o controller devolve
     a view inteira sem o layout — dali o JS lê só o `#mkt-painel`, mas a fila viaja junto).

     Variáveis vêm por herança de escopo do `@include` em index.blade.php: `$manter`, `$emDias`,
     `$corResultado`, `$servico`, `$painel`, `$filtros`, `$clientes`, `$situacoes`, `$contagens`,
     `$personas`, `$linkFiltro`, `$temFiltro`, `$fmtN`. Não redeclarar aqui. --}}
<div class="p-3 border-b border-gray-100">
    {{-- Filas, com o tamanho de cada uma. O chip diz quantos existem do outro lado: uma faixa de
         filtros sem número obriga a clicar em todos para descobrir onde está o trabalho. --}}
    <div class="flex flex-wrap gap-1.5 mb-3">
        @foreach($situacoes as $chave => $rotulo)
            @php
                $qtd = $contagens[$chave] ?? 0;
                $ativa = $filtros['situacao'] === $chave;
            @endphp
            <a href="{{ $linkFiltro(['situacao' => $chave]) }}" data-link
               class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-sm font-semibold {{ $ativa ? 'text-white border-transparent' : 'bg-white border-gray-300 text-gray-600 hover:border-gray-400' }}"
               @if($ativa) style="background-color:#0b1f3a" aria-current="page" @endif>
                {{ $rotulo }}
                <span class="tabular-nums {{ $ativa ? 'text-white' : 'text-gray-500' }}">{{ $fmtN($qtd) }}</span>
            </a>
        @endforeach
    </div>

    <form method="GET" class="space-y-2">
        <input type="hidden" name="situacao" value="{{ $filtros['situacao'] }}">

        <input id="mkt-q" type="text" name="q" value="{{ $filtros['q'] }}"
               placeholder="nome, e-mail, empresa ou telefone"
               class="w-full text-sm py-2 px-3 border border-gray-300 rounded focus:border-gray-800 focus:ring-0 focus:outline-none">

        {{-- Filtros que não mudam a cada clique ficam recolhidos: a coluna é estreita, e três
             `<select>` sempre visíveis empurrariam a lista para baixo da dobra. Abre sozinho
             quando algum deles já está fora do padrão — senão o operador acharia que "limpou"
             um filtro que continua valendo, escondido. --}}
        <details class="text-sm" @if($filtros['persona'] !== '' || (int) $filtros['dias'] !== 30 || $filtros['ordenar'] !== 'created_at') open @endif>
            <summary class="cursor-pointer font-semibold text-gray-500 select-none">Filtros avançados</summary>
            <div class="mt-2 space-y-2">
                <div>
                    <label for="mkt-persona" class="block text-sm font-semibold text-gray-500 mb-1">Perfil declarado</label>
                    <select id="mkt-persona" name="persona" class="w-full text-sm py-2 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
                        <option value="">Todos os perfis</option>
                        @foreach($personas as $slug => $rotulo)
                            <option value="{{ $slug }}" @selected($filtros['persona'] === $slug)>{{ $rotulo }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="mkt-dias" class="block text-sm font-semibold text-gray-500 mb-1">Cadastrados em</label>
                    <select id="mkt-dias" name="dias" class="w-full text-sm py-2 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
                        @foreach([1 => 'Hoje', 7 => '7 dias', 30 => '30 dias', 90 => '90 dias', 0 => 'Sempre'] as $val => $lbl)
                            <option value="{{ $val }}" @selected((int) $filtros['dias'] === $val)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="mkt-ordenar" class="block text-sm font-semibold text-gray-500 mb-1">Ordenar por</label>
                    <select id="mkt-ordenar" name="ordenar" class="w-full text-sm py-2 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
                        @foreach(['created_at' => 'Cadastro mais recente', 'ultimo_contato_em' => 'Último contato', 'proximo_retorno_em' => 'Retorno mais próximo'] as $val => $lbl)
                            <option value="{{ $val }}" @selected($filtros['ordenar'] === $val)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </details>

        <div class="flex gap-2">
            <button type="submit" class="flex-1 text-sm font-semibold py-2 px-3 rounded text-white hover:opacity-90" style="background-color:#1d4ed8">Filtrar</button>
            @if($temFiltro)
                <a href="/app/marketing" data-link class="inline-flex items-center justify-center px-3 py-2 rounded-md border border-gray-300 text-sm font-bold text-gray-600 bg-white hover:bg-gray-50">Limpar</a>
            @endif
        </div>
    </form>
</div>

@forelse($clientes as $c)
    @php
        $nome = trim($c->name.' '.$c->sobrenome) ?: 'Sem nome';
        $ultimo = (string) $c->ultimo_contato_resultado;
        $ativo = $painel && (int) $painel['cliente']->id === (int) $c->id;
    @endphp
    <a href="/app/marketing?{{ http_build_query(array_merge($manter, ['situacao' => $filtros['situacao'], 'lead' => $c->id])) }}"
       data-link data-mkt-lead="{{ $c->id }}"
       class="block px-3 py-2.5 border-b border-gray-100 hover:bg-gray-50 {{ $ativo ? 'bg-gray-50' : '' }}"
       @if($ativo) style="box-shadow: inset 3px 0 0 #0b1f3a" aria-current="true" @endif>
        <div class="flex items-baseline justify-between gap-2">
            <span class="font-semibold text-gray-900 truncate">{{ $nome }}</span>
            <span class="text-sm text-gray-500 shrink-0">{{ $emDias($c->created_at) }}</span>
        </div>
        <div class="flex items-center gap-1.5 mt-0.5">
            <span class="whitespace-nowrap rounded px-2 py-0.5 text-sm font-semibold text-white"
                  style="background-color:{{ $ultimo ? ($corResultado[$ultimo] ?? '#6b7280') : '#b45309' }}">
                {{ $ultimo ? (\App\Models\ContatoMarketing::RESULTADOS[$ultimo] ?? $ultimo) : 'Nunca contatado' }}
            </span>
            <span class="text-sm text-gray-500 truncate">{{ $servico->rotuloPersona($c->persona) }}</span>
        </div>
    </a>
@empty
    <div class="px-3 py-10 text-center text-gray-500 text-sm">
        Nenhum cliente neste filtro.
    </div>
@endforelse
