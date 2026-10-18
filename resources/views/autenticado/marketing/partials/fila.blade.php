{{-- Coluna da fila — busca, seletor de situação, filtros extras e lista de leads.

     Extraída de index.blade.php na Task 6 (split): esta parcial é o conteúdo de `#mkt-fila`,
     tanto no full-load quanto na resposta AJAX que `marketing-fila.js` busca ao trocar de lead
     (o fetch pede a MESMA URL da index, só que com `X-Requested-With`, e o controller devolve
     a view inteira sem o layout — dali o JS lê só o `#mkt-painel`, mas a fila viaja junto).

     Variáveis vêm por herança de escopo do `@include` em index.blade.php: `$manter`, `$emDias`,
     `$corResultado`, `$servico`, `$painel`, `$filtros`, `$clientes`, `$situacoes`, `$contagens`,
     `$personas`, `$linkFiltro`, `$temFiltro`, `$fmtN`. Não redeclarar aqui. --}}
<div class="mkt-queue-tools p-3 border-b border-gray-100">
    <div class="mkt-queue-heading">
        <h2 class="text-base font-semibold text-gray-900">Fila de contatos <span class="mkt-count">{{ $fmtN($clientes->total()) }}</span></h2>
        <p>Uma conversa por vez, com todo o contexto.</p>
    </div>
    <form method="GET" action="{{ route('app.marketing.index') }}" class="space-y-3">
        <label for="mkt-q" class="sr-only">Buscar por nome, e-mail, empresa ou telefone</label>
        <div class="mkt-search-field">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4"/></svg>
        <input id="mkt-q" type="search" name="q" value="{{ $filtros['q'] }}"
               placeholder="Buscar pessoa ou empresa"
               class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
        </div>
        <div>
            <label for="mkt-situacao" class="mkt-field-label">Situação do contato</label>
            <select id="mkt-situacao" name="situacao" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
                @foreach($situacoes as $chave => $rotulo)
                    <option value="{{ $chave }}" @selected($filtros['situacao'] === $chave)>{{ $rotulo }} ({{ $fmtN($contagens[$chave] ?? 0) }})</option>
                @endforeach
            </select>
        </div>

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
                Mais filtros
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
        <div class="mkt-selection-tools">
        <span>{{ $fmtN($clientes->firstItem()) }}–{{ $fmtN($clientes->lastItem()) }} de {{ $fmtN($clientes->total()) }}</span>
        <button type="button" data-mkt-disparo-todos
                class="mt-2 text-sm font-semibold text-gray-500 hover:text-gray-700">
            Selecionar esta página
        </button>
        </div>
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
        {{-- Texto trocado pelo JS ao marcar ("… para as 2 pessoas"). Nunca só "Enviar
             boas-vindas": é o rótulo que se confundia com o envio da ficha, que vai para UMA. --}}
        <span data-mkt-disparo-rotulo>Enviar boas-vindas aos selecionados</span>
    </button>
</div>

<div class="mkt-queue-list" role="region" aria-label="Contatos da fila" tabindex="0">
@forelse($clientes as $c)
    @php
        $nome = \App\Support\TextoOficial::nomePessoa($c->name.' '.$c->sobrenome) ?: 'Sem nome';
        $ultimo = (string) $c->ultimo_contato_resultado;
        $ativo = $painel && (int) $painel['cliente']->id === (int) $c->id;
        $iniciais = collect(explode(' ', $nome))->filter()->take(2)->map(fn ($parte) => mb_substr($parte, 0, 1))->implode('');
    @endphp
    {{-- 🔴 A caixa de seleção é IRMÃ do link, nunca filha: `<input>` dentro de `<a>` é marcação
         inválida e o clique na caixa navegaria junto. Mesmo acordo do atalho de Histórico na
         sidebar. --}}
    <div class="mkt-lead-row flex items-start">
        <label class="shrink-0 pl-3 pt-3 cursor-pointer" title="Selecionar para o mutirão">
            <input type="checkbox" data-mkt-disparo-lead="{{ $c->id }}"
                   class="w-4 h-4 cursor-pointer" aria-label="Selecionar {{ $nome }}">
        </label>
        <a href="/app/marketing?{{ http_build_query(array_merge($filtrosPainel, ['lead' => $c->id])) }}"
           data-link data-mkt-lead="{{ $c->id }}"
           class="mkt-lead-link flex-1 min-w-0 block px-3 py-2.5 hover:bg-gray-50"
           @if($ativo) aria-current="true" @endif>
            <div class="mkt-lead-identity">
                <span class="mkt-avatar" aria-hidden="true">{{ $iniciais }}</span>
                <span class="mkt-lead-name text-base font-semibold text-gray-900 break-words">{{ $nome }}</span>
                <svg class="mkt-lead-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
            </div>
            <div class="mkt-lead-meta flex flex-wrap items-center gap-1.5 mt-1">
                <span class="mkt-result text-sm text-gray-600">
                    {{ $ultimo ? (\App\Models\ContatoMarketing::RESULTADOS[$ultimo] ?? $ultimo) : 'Nunca contatado' }}
                </span>
                @if($c->persona)<span class="mkt-persona text-sm text-gray-500">{{ $servico->rotuloPersona($c->persona) }}</span>@endif
            </div>
            @if($c->empresa)<p class="mkt-company text-sm text-gray-500">{{ $c->empresa }}</p>@endif
            <p class="mkt-created">Cadastro {{ $emDias($c->created_at) }}</p>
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
</div>
@if($clientes->hasPages())
    <div class="mkt-queue-pagination">{{ $clientes->withQueryString()->links('pagination::simple-tailwind') }}</div>
@endif
