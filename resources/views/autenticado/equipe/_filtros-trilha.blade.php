{{--
    Faixa de filtros da trilha. Compartilhada pela Atividade da conta e pela ficha da pessoa —
    na ficha o seletor de pessoa some (quem filtra por pessoa é a própria URL).

    Sem botão "Filtrar": o design system manda aplicar na mudança do controle. Aqui a aplicação
    é navegação de verdade (link/`submit` GET), não toggle de `display`, para deep link, botão
    voltar e paginação continuarem valendo.

    ⚠️ **Os chips de grupo são `<a data-link>`, nunca `<button>` que submete o form.** Enquanto
    foram botão, aplicar um filtro disparava `form.submit()` — recarga cheia da página — e numa
    recarga o `initEquipe` não era chamado por ninguém: os controles voltavam mudos e não dava
    para trocar de filtro sem recarregar na mão. Como link, o chip navega pelo SPA quando há JS
    e nativamente quando não há, e o estado continua sendo a URL.

    Variáveis: $acao (URL do form), $filtros, $resumoGrupos, $membros (opcional)
--}}
@php
    $membros = $membros ?? null;
    $totalEventos = array_sum($resumoGrupos);
    $janelas = [1 => 'Hoje', 7 => '7 dias', 30 => '30 dias', 90 => '90 dias'];

    // Cada chip é a URL da tela com `grupo` trocado e o RESTO dos filtros preservado — trocar
    // de grupo não pode zerar a janela nem a pessoa que a pessoa já escolheu.
    $urlDoGrupo = function (?string $grupo) use ($acao, $filtros) {
        $query = array_filter([
            'membro' => $filtros['membro'],
            'janela' => $filtros['janela'],
            'grupo' => $grupo,
        ], fn ($v) => $v !== null && $v !== '');

        return $acao.($query === [] ? '' : '?'.http_build_query($query));
    };
@endphp

<style>
.trilha-filtros { border-radius:12px; border-color:var(--ui-border); background-color:var(--ui-surface); }
.trilha-filtros__campos { display:grid; gap:16px; }
.trilha-filtros select { display:block; width:100%; min-width:0; min-height:44px; padding:10px 36px 10px 12px; border:1px solid var(--ui-border); border-radius:8px; background-color:var(--ui-surface); color:var(--ui-text); font-family:inherit; font-size:16px; line-height:1.5; }
.trilha-filtros label { margin-bottom:8px; }
.trilha-filtros__grupos { display:grid; gap:6px; }
.trilha-filtros__grupos a { display:flex; align-items:center; justify-content:space-between; gap:12px; min-height:44px; padding:10px 12px; border-radius:8px; font-weight:500; line-height:1.5; text-decoration:none; }
.trilha-filtros__grupos a[aria-current] { font-weight:600; }
.trilha-filtros__grupos a:hover { box-shadow:inset 0 0 0 1px var(--ui-tint-action-border); }
.trilha-filtros__grupos a span { flex-shrink:0; min-width:28px; padding:2px 8px; border-radius:6px; background-color:var(--ui-surface); text-align:center; opacity:1; }
.trilha-filtros select:focus-visible,.trilha-filtros__grupos a:focus-visible { outline:2px solid var(--ui-action); outline-offset:3px; }
</style>

<form method="GET" action="{{ $acao }}" class="trilha-filtros bg-white border border-gray-300 rounded overflow-hidden" data-mobile-filters data-trilha-filtros>
    <div class="px-4 py-4 border-b border-gray-200">
        <h2 class="text-base font-semibold text-gray-900">Filtros de atividade</h2>
        <p class="text-sm text-gray-500 mt-1">Atualizados ao selecionar.</p>
    </div>

    <div class="p-4 space-y-5">
        <div class="trilha-filtros__campos">
            @if($membros)
                <div>
                    <label class="block text-sm font-semibold text-gray-600 mb-1" for="filtro-membro">Pessoa</label>
                    <select name="membro" id="filtro-membro" class="border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        <option value="">Toda a equipe</option>
                        @foreach($membros as $m)
                            <option value="{{ $m->user_id }}" @selected($filtros['membro'] === $m->user_id)>{{ $m->user->name }} {{ $m->user->sobrenome }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div>
                <label class="block text-sm font-semibold text-gray-600 mb-1" for="filtro-janela">Período</label>
                <select name="janela" id="filtro-janela" class="border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    @foreach($janelas as $dias => $rotulo)
                        <option value="{{ $dias }}" @selected($filtros['janela'] === $dias)>{{ $rotulo }}</option>
                    @endforeach
                </select>
            </div>

            <noscript>
                <button class="px-3 py-2 rounded text-sm font-bold text-white" style="background-color:var(--ui-action)">Aplicar</button>
            </noscript>
        </div>

        {{-- Chip de filtro ativo em pastel, não em sólido: a faixa fica ACIMA do conteúdo e um
             bloco escuro aqui pesaria mais que a trilha que ele filtra (design system). --}}
        <p class="text-sm font-semibold text-gray-600">Tipo de atividade</p>
        <div class="trilha-filtros__grupos" role="navigation" aria-label="Tipo de atividade">
            {{-- O hidden acompanha o grupo vigente por dois motivos: mantém o grupo ao trocar de
                 pessoa/período pelos selects, e é de onde o modal Exportar lê o filtro atual. --}}
            <input type="hidden" name="grupo" id="filtro-grupo" value="{{ $filtros['grupo'] }}">
            <a href="{{ $urlDoGrupo(null) }}" data-link data-trilha-grupo=""
               @if($filtros['grupo'] === null) aria-current="true" @endif
               class="px-2 py-0.5 rounded text-sm font-semibold border"
               style="{{ $filtros['grupo'] === null ? 'background-color:var(--ui-tint-action-bg);color:var(--ui-tint-action-text);border-color:var(--ui-tint-action-border)' : 'background-color:var(--ui-surface);color:var(--ui-text-muted);border-color:var(--ui-border)' }}">
                Todas as atividades <span class="tabular-nums opacity-70">{{ $totalEventos }}</span>
            </a>
            @foreach(\App\Support\TrilhaConta::GRUPOS as $chave => $meta)
                @php $ativo = $filtros['grupo'] === $chave; @endphp
                <a href="{{ $urlDoGrupo($chave) }}" data-link data-trilha-grupo="{{ $chave }}"
                   @if($ativo) aria-current="true" @endif
                   class="px-2 py-0.5 rounded text-sm font-semibold border"
                   style="{{ $ativo ? 'background-color:var(--ui-tint-action-bg);color:var(--ui-tint-action-text);border-color:var(--ui-tint-action-border)' : 'background-color:var(--ui-surface);color:var(--ui-text-muted);border-color:var(--ui-border)' }}">
                    {{ $meta['label'] }} <span class="tabular-nums opacity-70">{{ $resumoGrupos[$chave] ?? 0 }}</span>
                </a>
            @endforeach
        </div>
    </div>
</form>
