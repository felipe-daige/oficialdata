{{-- Coluna da fila — chips de situação, busca, filtros avançados e a lista de leads.

     Extraída de index.blade.php na Task 6 (split): esta parcial é o conteúdo de `#mkt-fila`,
     tanto no full-load quanto na resposta AJAX que `marketing-fila.js` busca ao trocar de lead
     (o fetch pede a MESMA URL da index, só que com `X-Requested-With`, e o controller devolve
     a view inteira sem o layout — dali o JS lê só o `#mkt-painel`, mas a fila viaja junto).

     Variáveis vêm por herança de escopo do `@include` em index.blade.php: `$manter`, `$emDias`,
     `$corResultado`, `$servico`, `$painel`, `$filtros`, `$clientes`, `$situacoes`, `$contagens`,
     `$personas`, `$linkFiltro`, `$temFiltro`, `$fmtN`. Não redeclarar aqui. --}}
<div class="p-3 border-b border-gray-100">
    <div class="mkt-queue-heading"><h2 class="text-base font-semibold text-gray-900 mb-3">Fila de contatos <span class="text-sm font-normal text-gray-500">({{ $fmtN($clientes->total()) }})</span></h2><p>Selecione uma pessoa para continuar.</p></div>
    {{-- Filas, com o tamanho de cada uma. O chip diz quantos existem do outro lado: uma faixa de
         filtros sem número obriga a clicar em todos para descobrir onde está o trabalho. --}}
    {{-- No mobile os 9 chips quebravam em três linhas e empurravam a lista para fora da tela;
         viram faixa que rola de lado. Em `lg+` voltam a quebrar, que é o certo na coluna de
         384px. --}}
    <div class="flex gap-1.5 mb-3 overflow-x-auto lg:flex-wrap lg:overflow-x-visible">
        @foreach($situacoes as $chave => $rotulo)
            @php
                $qtd = $contagens[$chave] ?? 0;
                $ativa = $filtros['situacao'] === $chave;
            @endphp
            <a href="{{ $linkFiltro(['situacao' => $chave]) }}" data-link
               class="shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-sm font-semibold {{ $ativa ? 'text-white border-transparent' : 'bg-white border-gray-300 text-gray-600 hover:border-gray-400' }}"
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
        {{-- Bloco, e não a forma inline com parênteses: o cast `(int)` dentro da expressão quebra
             o casador de parênteses daquela diretiva — ela compila para um `<?php(` que nunca
             fecha e derruba o arquivo inteiro. (E o nome da diretiva não se escreve aqui: mesmo
             dentro de comentário o Blade a reconhece e engole o bloco de verdade.) --}}
        @php
            $filtroAtivo = $filtros['persona'] !== ''
                || (int) $filtros['dias'] !== 30
                || $filtros['ordenar'] !== 'created_at';
        @endphp
        {{-- 🔴 Sem `open` no HTML: `<details open>` é ESTADO, não responde a media query, e no
             mobile abrir sozinho empurrava a lista para fora da tela. Quem abre é o
             `marketing-fila.js` (`ajustarFiltros`), e só em `lg+`. O ponto ao lado do rótulo é o
             que impede o mal-entendido que o `open` evitava: sem ele, quem está no celular acha
             que "limpou" um filtro que continua valendo, escondido. --}}
        <details class="text-sm" data-mkt-filtros="{{ $filtroAtivo ? 'ativo' : '' }}">
            <summary class="cursor-pointer font-semibold text-gray-500 select-none">
                Filtros avançados
                @if($filtroAtivo)
                    <span class="inline-block align-middle rounded-full" style="width:7px; height:7px; background-color:#1d4ed8" title="Há filtro ativo"></span>
                @endif
            </summary>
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

    {{-- Fora do `<form>` de propósito: marcar todos é ação de tela, e dentro dele um Enter no
         campo de busca arrastaria o estado da seleção para a querystring. --}}
    @if($clientes->count() > 0)
        <button type="button" data-mkt-disparo-todos
                class="mt-2 text-sm font-semibold text-gray-500 hover:text-gray-700">
            Marcar todos desta fila ({{ $clientes->count() }})
        </button>
    @endif
</div>

{{-- Barra do mutirão. Nasce escondida e aparece quando há alguém marcado — barra permanente
     ocuparia altura da fila para dizer "0 selecionados", e a coluna já é estreita.
     🔴 `data-mkt-disparo-barra` e não um id solto: a fila inteira é reinjetada por AJAX ao trocar
     de lead, e o JS religa pelos atributos. --}}
<div data-mkt-disparo-barra class="hidden sticky top-0 z-10 px-3 py-2 border-b border-gray-200 bg-gray-50">
    <div class="flex items-center gap-2">
        <span data-mkt-disparo-conta class="text-sm font-bold text-gray-900">0</span>
        <span class="text-sm text-gray-600">selecionados</span>
        <button type="button" data-mkt-disparo-limpar class="ml-auto text-sm font-semibold text-gray-500 hover:text-gray-700">Limpar</button>
    </div>
    <button type="button" data-mkt-disparo-abrir
            class="admin-action w-full mt-2 inline-flex items-center justify-center px-3 py-1.5 rounded text-sm font-semibold text-white hover:opacity-90"
            style="background-color:#15803d">
        Enviar boas-vindas
    </button>
</div>

@forelse($clientes as $c)
    @php
        $nome = \App\Support\TextoOficial::nomePessoa($c->name.' '.$c->sobrenome) ?: 'Sem nome';
        $ultimo = (string) $c->ultimo_contato_resultado;
        $ativo = $painel && (int) $painel['cliente']->id === (int) $c->id;
    @endphp
    {{-- 🔴 A caixa de seleção é IRMÃ do link, nunca filha: `<input>` dentro de `<a>` é marcação
         inválida e o clique na caixa navegaria junto. Mesmo acordo do atalho de Histórico na
         sidebar. --}}
    <div class="mkt-lead-row flex items-start border-b border-gray-100 {{ $ativo ? 'bg-gray-50' : '' }}">
        <label class="shrink-0 pl-3 pt-3 cursor-pointer" title="Selecionar para o mutirão">
            <input type="checkbox" data-mkt-disparo-lead="{{ $c->id }}"
                   class="w-4 h-4 cursor-pointer" aria-label="Selecionar {{ $nome }}">
        </label>
        <a href="/app/marketing?{{ http_build_query(array_merge($manter, ['situacao' => $filtros['situacao'], 'lead' => $c->id])) }}"
           data-link data-mkt-lead="{{ $c->id }}"
           class="flex-1 min-w-0 block px-3 py-2.5 hover:bg-gray-50"
           @if($ativo) style="box-shadow: inset 3px 0 0 #0b1f3a" aria-current="true" @endif>
            <div class="flex items-baseline justify-between gap-2">
                <span class="font-semibold text-gray-900 truncate">{{ $nome }}</span>
                <span class="text-sm text-gray-500 shrink-0">{{ $emDias($c->created_at) }}</span>
            </div>
            <div class="flex items-center gap-1.5 mt-0.5">
                <span class="mkt-result whitespace-nowrap rounded px-2 py-0.5 text-sm font-semibold text-white"
                      style="background-color:{{ $ultimo ? ($corResultado[$ultimo] ?? '#6b7280') : '#b45309' }}">
                    {{ $ultimo ? (\App\Models\ContatoMarketing::RESULTADOS[$ultimo] ?? $ultimo) : 'Nunca contatado' }}
                </span>
                <span class="text-sm text-gray-500 truncate">{{ $servico->rotuloPersona($c->persona) }}</span>
            </div>
            @if($c->empresa)<p class="mkt-company text-sm text-gray-500">{{ $c->empresa }}</p>@endif
            @if($c->proximo_retorno_em)
                <p class="mkt-return text-sm">Retorno {{ \App\Support\HoraBr::de($c->proximo_retorno_em, 'd/m H:i') }}</p>
            @endif
        </a>
    </div>
@empty
    <div class="px-3 py-10 text-center text-gray-500 text-sm">
        <strong>Nenhuma pessoa neste filtro</strong><p>Tente outra situação ou limpe os filtros para ver a fila completa.</p>
    </div>
@endforelse
