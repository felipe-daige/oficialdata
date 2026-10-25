@php
    /**
     * Monitoramento por OAB — docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §F3.
     *
     * A promessa é "nenhuma intimação perdida", NUNCA "todos os seus processos": a busca por OAB
     * nos tribunais não garante a carteira inteira (teto de 1.000, procurador de PJ fora da lista,
     * tribunal sem busca por OAB). A frase de promessa e a cobertura por estado são conteúdo.
     */
    $oabs = $oabs ?? collect();
    // O controller manda paginadores (`pi`/`pc`); lista solta (render parcial, testes) vira página única.
    $paginada = fn ($lista, string $nome) => $lista instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator ? $lista
        : new \Illuminate\Pagination\LengthAwarePaginator($lista, $lista->count(), max(1, $lista->count()), 1, ['pageName' => $nome]);
    $intimacoes = $paginada($intimacoes ?? collect(), 'pi');
    $carteira = $paginada($carteira ?? collect(), 'pc');
    $cobertura = $cobertura ?? [];
    $ufs = $ufs ?? [];
    $coberturaTodas = $coberturaTodas ?? [];
    $coberturaPorOab = $coberturaPorOab ?? [];
    $regioes = $regioes ?? [];
    $processosPorUf = $processosPorUf ?? [];
    $progressos = $progressos ?? [];
    $acompanhados = $acompanhados ?? [];
    $titulares = $titulares ?? [];
    $titularAtual = $titularAtual ?? null;
    $oabsPorPublicacao = $oabsPorPublicacao ?? [];
    $oabsPorProcesso = $oabsPorProcesso ?? [];
    $formatarOab = fn ($o) => \App\Support\TitularesOab::rotuloOab($o);
    // Seletor por titular e cabeçalho de grupo só a partir de 2 titulares: advogado com
    // suplementares (um titular) vê a tela de sempre.
    $variosTitulares = count($titulares) > 1;
    $rotuloFiltro = $titularAtual ? collect($titulares)->firstWhere('chave', $titularAtual)['rotulo'] : null;
    // Laço, nunca `flatMap`: ele junta com `array_merge` e renumera as chaves — o id da OAB se perdia.
    $grupoDe = [];
    foreach ($titulares as $g) {
        foreach ($g['oabs'] as $o) {
            $grupoDe[$o->id] = $g['chave'];
        }
    }
@endphp

<div class="oab-pagina min-h-screen bg-gray-100">
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

    <header class="oab-cabecalho">
        <div>
            <p class="text-sm font-semibold" style="color: var(--ui-action)">Diário de Justiça Eletrônico Nacional</p>
        </div>
        <a href="/app/processos" data-link class="oab-acao-secundaria">Ver monitoramento processual <span aria-hidden="true">↗</span></a>
    </header>
    <div class="oab-resumo" aria-label="Resumo do monitoramento">
        <div><span class="text-sm text-gray-600">OABs cadastradas</span><strong>{{ number_format($oabs->count(), 0, ',', '.') }}</strong><span class="text-sm text-gray-500">Inscrições do escritório</span></div>
        <div data-resumo-publicacoes="{{ $intimacoes->total() }}"><span class="text-sm text-gray-600">Publicações</span><strong>{{ number_format($intimacoes->total(), 0, ',', '.') }}</strong><span class="text-sm text-gray-500">{{ $rotuloFiltro ? 'De '.$rotuloFiltro : 'De todas as OABs, sem repetir' }}</span></div>
        <div data-resumo-processos="{{ $carteira->total() }}"><span class="text-sm text-gray-600">Processos encontrados</span><strong>{{ number_format($carteira->total(), 0, ',', '.') }}</strong><span class="text-sm text-gray-500">{{ $rotuloFiltro ? 'De '.$rotuloFiltro : 'De todas as OABs, sem repetir' }}</span></div>
    </div>

    {{-- ═══ Adicionar OAB ═══ --}}
    <div class="bg-white rounded border border-gray-300 p-4 mb-4">
        <label for="oab-nova" class="block text-sm font-semibold text-gray-900 mb-1">Adicionar OAB</label>
        <div class="flex flex-wrap gap-2 items-center">
            <input id="oab-nova" type="text" placeholder="SP 117.177" autocomplete="off" maxlength="20"
                   autocapitalize="characters" spellcheck="false" aria-describedby="oab-nova-ajuda oab-erro"
                   class="border border-gray-300 rounded px-3 py-2 text-base font-mono tracking-wide w-48"
                   onkeydown="if(event.key==='Enter'){event.preventDefault();oabAdicionar();}">
            <button type="button" onclick="oabAdicionar()" class="px-4 py-2 rounded text-sm font-semibold text-white"
                    style="background-color: var(--ui-action)">Adicionar</button>
            <span id="oab-erro" role="alert" class="text-sm" style="color: var(--ui-tint-red-text)"></span>
        </div>
        <p id="oab-nova-ajuda" class="text-sm text-gray-500 mt-2">
            Informe a UF e o número da inscrição; no TJGO, inclua o complemento N/A/B/S, como GO 47.081A. Adicione as OABs da equipe e as inscrições suplementares.
            O histórico do DJEN é carregado em segundo plano &mdash; numa OAB grande, leva alguns minutos.
        </p>
    </div>

    {{-- ═══ Minhas OABs ═══ --}}
    <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
            <h2 class="text-base font-semibold text-gray-900">Minhas OABs</h2>
            <span class="text-sm font-semibold text-gray-600 px-2 py-0.5 rounded" style="background-color: var(--ui-surface-muted)">{{ $oabs->count() }}</span>
        </div>
        @php $grupoAnterior = null; @endphp
        @forelse($oabs->sortBy(fn ($o) => array_search($grupoDe[$o->id] ?? '', array_column($titulares, 'chave'))) as $o)
            @if($variosTitulares && ($grupoDe[$o->id] ?? null) !== $grupoAnterior)
                @php $grupoAnterior = $grupoDe[$o->id] ?? null; $g = collect($titulares)->firstWhere('chave', $grupoAnterior); @endphp
                <div class="oab-grupo px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-2" data-grupo-titular="{{ $grupoAnterior }}">
                    <span class="text-sm font-semibold text-gray-900">{{ $g['rotulo'] }}</span>
                    <span class="text-sm text-gray-500">{{ $g['oabs']->count() }} {{ $g['oabs']->count() === 1 ? 'inscrição' : 'inscrições' }}</span>
                </div>
            @endif
            <div class="oab-inscricao {{ $variosTitulares ? 'oab-inscricao--compacta' : '' }} px-4 py-3 border-b border-gray-100" data-oab="{{ $o->id }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <div class="text-base font-bold text-gray-900 font-mono">OAB {{ $formatarOab($o) }}</div>
                        @if($o->titular_nome)
                            @unless($variosTitulares)<div class="text-sm text-gray-600">{{ $o->titular_nome }}</div>@endunless
                        @elseif($o->backfill_concluido_em)
                            <div class="text-sm text-gray-600">Nenhuma publicação no DJEN para esta inscrição &mdash; confira o número e a UF.</div>
                        @else
                            <div class="text-sm text-gray-600">buscando o titular no DJEN…</div>
                        @endif
                        <div class="text-sm text-gray-500 mt-0.5">
                            {{ number_format($o->processos_count, 0, ',', '.') }} processos ·
                            {{ number_format($o->comunicacoes_count ?? 0, 0, ',', '.') }} publicações ·
                            {{ $o->backfill_concluido_em ? 'histórico carregado' : 'carregando histórico…' }}
                            @if($o->ultima_varredura_em) · última varredura {{ $o->ultima_varredura_em->timezone('America/Sao_Paulo')->format('d/m H:i') }} @endif
                        </div>
                    </div>
                    <button type="button"
                            data-remover-oab="{{ $o->id }}"
                            data-rotulo="{{ $formatarOab($o) }}"
                            data-titular="{{ $o->titular_nome }}"
                            data-processos="{{ $o->processos_count }}"
                            data-publicacoes="{{ $o->comunicacoes_count ?? 0 }}"
                            data-acompanhados="{{ (int) ($acompanhados[$o->id] ?? 0) }}"
                            class="text-sm text-gray-500 hover:text-gray-800 underline-offset-2 hover:underline">Parar de acompanhar</button>
                </div>
                {{-- Cartão de espera (`x-progresso-card`, padrão único) enquanto o histórico do DJEN ou a
                     busca nos tribunais roda. `public/js/oab.js` consulta `/app/oab/{id}/progresso` a cada 3 s e
                     repassa o `cartao` do servidor ao `ProgressoCard.atualizar()` — os números vêm prontos de lá. --}}
                @if(isset($progressos[$o->id]) && ! $progressos[$o->id]['concluido'])
                    <div class="mt-3">
                        <x-processos.acompanhamento :prefixo="'oab-'.$o->id"
                                          :titulo="$progressos[$o->id]['cartao']['frase']"
                                          :detalhe="$progressos[$o->id]['cartao']['detalhe']"
                                          :dados="['oab-progresso' => $o->id]"
                                          :centro="['rotulo' => 'Busca por OAB', 'tipo' => 'Inscrição profissional', 'nome' => $o->titular_nome ?: $formatarOab($o), 'documento' => $formatarOab($o), 'fonte' => $progressos[$o->id]['fase'] === 'historico' ? 'DJEN' : 'Tribunais']"
                                          :fontes="$progressos[$o->id]['cartao']['unidades'] ?? []"
                                          :contador="$progressos[$o->id]['cartao']['contador'] ?? null"
                                          :fracao="$progressos[$o->id]['cartao']['fracao'] ?? null" />
                    </div>
                @endif
                {{-- Estados em RESUMO; a escolha mora no modal "Estados e tribunais" (um só para a tela,
                     repintado com os `data-*` deste botão por `public/js/oab.js`). --}}
                @if($somenteAlertas ?? false)
                <p class="mt-2 text-sm text-gray-600" data-oab-somente-alertas>
                    No plano Gratuito, esta OAB recebe os alertas de intimação do DJEN. A busca da carteira nos tribunais vem com os planos pagos.
                    <a href="/app/planos" data-link class="font-semibold underline" style="color: var(--ui-action)">Ver planos</a>
                </p>
                @else
                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                    <span class="text-sm text-gray-600 mr-1">Carteira nos tribunais de</span>
                    @forelse($o->estados ?? [] as $uf)
                        <span class="text-sm font-semibold px-1.5 py-0.5 rounded"
                              style="background-color: var(--ui-tint-action-bg); color: var(--ui-action)">{{ $uf }}</span>
                    @empty
                        <span class="text-sm text-gray-500">nenhum estado</span>
                    @endforelse
                    <button type="button"
                            data-estados-oab="{{ $o->id }}"
                            data-cobertura-oab='@json($coberturaPorOab[$o->id] ?? $coberturaTodas)'
                            data-rotulo="{{ $formatarOab($o) }}"
                            data-estados="{{ json_encode(array_values($o->estados ?? [])) }}"
                            data-sugeridos="{{ json_encode(array_values($o->estados_sugeridos ?? [])) }}"
                            data-processos-por-uf="{{ json_encode((object) ($processosPorUf[$o->id] ?? [])) }}"
                            data-historico="{{ $o->backfill_concluido_em ? 'carregado' : 'carregando' }}"
                            class="ml-1 inline-flex items-center gap-1 px-2.5 py-1 rounded text-sm font-semibold border bg-white"
                            style="border-color: var(--ui-action); color: var(--ui-action)">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V10m4 11V10m6 11V10m4 11V10M2 10l10-6 10 6"/></svg>
                        Estados e tribunais
                    </button>
                </div>
                @endif
            </div>
        @empty
            <div class="px-4 py-10 text-center text-sm text-gray-500"><p class="text-base font-semibold text-gray-900">Comece pela primeira inscrição</p><p class="mt-2">Adicione uma OAB acima para carregar o histórico e escolher os estados da carteira.</p></div>
        @endforelse
    </div>

    @if(!empty($cobertura))
        {{-- ═══ Cobertura por estado — lida da lista MEDIDA (`aceitaBuscaPorOab`), nunca de texto à mão ═══ --}}
        <div class="bg-white rounded border border-gray-300 p-4 mb-4">
            <div class="text-sm font-semibold text-gray-900 mb-2">Cobertura da carteira por estado</div>
            <div class="flex flex-wrap gap-2">
                @foreach($cobertura as $uf => $nivel)
                    <span class="text-sm px-2 py-1 rounded" style="{{ $nivel === 'completa' ? 'background-color: var(--ui-tint-green-bg); border: 1px solid var(--ui-tint-green-border); color: var(--ui-tint-green-text)' : 'background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)' }}">
                        {{ $uf }} · {{ $nivel === 'completa' ? 'carteira pelo tribunal' : ($nivel === 'parcial' ? 'carteira parcial' : 'só intimações') }}
                    </span>
                @endforeach
                <span class="text-sm px-2 py-1 rounded" style="background-color: var(--ui-tint-red-bg); border: 1px solid var(--ui-tint-red-border); color: var(--ui-tint-red-text)">STF · fora do DJEN</span>
            </div>
            <p class="text-sm text-gray-500 mt-2">
                As publicações disponíveis no DJEN são buscadas independentemente dos estados selecionados. "Só intimações" quer dizer que, nesse estado, o
                processo aparece quando tiver a primeira publicação. No GO, a busca no Projudi exige inscrição com complemento; sem ele, chegam apenas publicações do DJEN. A carteira GO reúne a busca de arquivados e a busca padrão, sem duplicar processos. Não inclui acervos físicos, SEEU ou detalhes sigilosos. A coleta avança em etapas de quatro páginas até terminar os dois recortes públicos anunciados pelo tribunal. Se a origem falhar ou o total de páginas mudar, os processos já encontrados são preservados e a coleta permanece pendente.
            </p>
            @if(isset($cobertura['MT']))
                <p class="text-sm text-gray-500 mt-2">No TJMT, a busca continua automaticamente nas páginas seguintes. A consulta pública tem limite de resultados e pode mudar durante a coleta; por isso a carteira é apresentada como parcial. Processos sigilosos podem não aparecer.</p>
            @endif
        </div>
    @endif

    <p class="text-sm text-gray-600 mb-4">A carteira reúne os processos encontrados e pode não incluir todos os processos da OAB. Abra o acompanhamento completo para acompanhar todas as movimentações de um processo.</p>
    @php
        // Cada lista anda sozinha: o link de uma preserva a página da outra.
        $urlOab = fn (int $pi, int $pc) => '/app/oab?'.($titularAtual ? 't='.urlencode($titularAtual).'&' : '').'pi='.$pi.($pc > 1 ? '&pc='.$pc : '');
    @endphp

    @if($variosTitulares)
        {{-- ═══ Filtro por titular — link comum (SPA), o servidor recorta as listas ═══ --}}
        @php
            $nPub = fn (string $chave) => isset($publicacoesPorTitular[$chave]) ? number_format($publicacoesPorTitular[$chave], 0, ',', '.') : null;
            $urlTitular = fn (?string $chave) => $chave ? '/app/oab?t='.urlencode($chave) : '/app/oab';
        @endphp
        {{-- Desktop: chips. Celular (<640px): lista suspensa — com 10+ advogados os chips viravam 4
             linhas empurrando as publicações; o seletor nativo do celular aguenta qualquer tamanho.
             `onchange` inline de propósito: o SPA não recarrega um .js já carregado. --}}
        <nav class="oab-filtro oab-filtro--chips mb-4" aria-label="Filtrar por advogado">
            <span class="text-sm font-semibold text-gray-700">Mostrar</span>
            <a href="/app/oab" data-link data-filtro-titular="todas" class="oab-filtro__chip" @if(! $titularAtual) aria-current="true" @endif>Todas as OABs @if($nPub(''))<span class="oab-filtro__n">{{ $nPub('') }}</span>@endif</a>
            @foreach($titulares as $g)
                <a href="{{ $urlTitular($g['chave']) }}" data-link data-filtro-titular="{{ $g['chave'] }}" class="oab-filtro__chip" @if($titularAtual === $g['chave']) aria-current="true" @endif
                   @if($g['oabs']->count() > 1) title="{{ $g['oabs']->count() }} inscrições: {{ $g['oabs']->map(fn ($o) => \App\Support\TitularesOab::rotuloOab($o))->implode(', ') }}" @endif>
                    {{ $g['rotulo'] }} <span class="oab-filtro__n">{{ $nPub($g['chave']) ?? 0 }}</span>
                </a>
            @endforeach
        </nav>
        <div class="oab-filtro--lista mb-4">
            <label for="oab-filtro-select" class="block text-sm font-semibold text-gray-700 mb-1">Mostrar publicações de</label>
            <select id="oab-filtro-select" class="oab-filtro__select"
                    onchange="var u=this.value; if (window.navigateTo) { window.navigateTo(u); } else { window.location.href = u; }">
                <option value="/app/oab" @if(! $titularAtual) selected @endif>Todas as OABs ({{ $nPub('') ?? 0 }})</option>
                @foreach($titulares as $g)
                    <option value="{{ $urlTitular($g['chave']) }}" @if($titularAtual === $g['chave']) selected @endif>{{ $g['rotulo'] }}{{ $g['oabs']->count() > 1 ? ' · '.$g['oabs']->count().' inscrições' : '' }} ({{ $nPub($g['chave']) ?? 0 }})</option>
                @endforeach
            </select>
        </div>
    @endif
    <div class="oab-resultados">

        {{-- ═══ Intimações ═══ --}}
        <div id="oab-intimacoes" data-oab-lista class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 text-base font-semibold text-gray-900 flex items-start justify-between gap-2"><div><h2>Intimações e publicações</h2><p class="text-sm font-normal text-gray-500 mt-1">Mais recentes primeiro · datas de disponibilização</p></div><span class="text-sm font-semibold text-gray-600 px-2 py-0.5 rounded shrink-0" data-total-publicacoes="{{ $intimacoes->total() }}" style="background-color: var(--ui-surface-muted)">{{ number_format($intimacoes->total(), 0, ',', '.') }}</span></div>
            @include('autenticado.processos._oab-paginacao', ['pag' => $intimacoes, 'rotulo' => 'publicações', 'posicao' => 'topo',
                'link' => fn (int $n) => $urlOab($n, $carteira->currentPage())])
            @forelse($intimacoes as $c)
                @php
                    $publicacao = \App\Services\Djen\DjenTexto::apresentar($c->texto);
                @endphp
                <div class="oab-publicacao px-4 py-3 border-b border-gray-100 text-sm {{ $c->status === 'C' ? 'opacity-60' : '' }}">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-base font-semibold text-gray-900">{{ $c->data_disponibilizacao?->format('d/m/Y') }}</span>
                        <span class="text-base font-medium px-2 py-0.5 rounded" style="{{ $c->tipo === 'Intimação' ? 'background-color: var(--ui-tint-red-bg); border: 1px solid var(--ui-tint-red-border); color: var(--ui-tint-red-text)' : 'background-color: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft); color: var(--ui-text-soft)' }}">{{ $c->tipo }}</span>
                        @if(! empty($oabsPorPublicacao[$c->djen_id]))
                            <span class="oab-selo" data-oabs-publicacao="{{ implode(' · ', $oabsPorPublicacao[$c->djen_id]) }}">Para OAB {{ implode(' · ', $oabsPorPublicacao[$c->djen_id]) }}</span>
                        @endif
                        @if($c->status === 'C')
                            <span class="text-sm px-1.5 py-0.5 rounded" style="background-color: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft); color: var(--ui-text-soft)">cancelada{{ $c->motivo_cancelamento ? ': '.$c->motivo_cancelamento : '' }}</span>
                        @endif
                    </div>
                    <div class="oab-tribunal mt-3 mb-3">
                        <x-logo-tribunal :sigla="$c->sigla_tribunal ?? ''" />
                        <div>
                            <p class="text-base font-bold text-gray-900">{{ $c->sigla_tribunal ?: 'Tribunal não informado' }}</p>
                            @if($c->orgao)<p class="text-sm text-gray-600">{{ $c->orgao }}</p>@endif
                        </div>
                    </div>
                    @if($c->processo)
                        <a href="/app/processos/{{ $c->processo_id }}" data-link class="text-base font-mono oab-numero" style="color: var(--ui-action)">{{ $c->processo->numero_formatado }}</a>
                    @endif
                    @if($publicacao['titulo'])
                        <p class="oab-identificacao text-sm text-gray-600 mt-2">{{ $publicacao['titulo'] }}</p>
                    @endif
                    @if($publicacao['resumo'])
                        <dl class="oab-resumo-publicacao mt-3 {{ $c->status === 'C' ? 'line-through' : '' }}" aria-label="Resumo da publicação">
                            @foreach($publicacao['resumo'] as $item)
                                <div><dt>{{ $item['rotulo'] }}</dt><dd>{{ $item['valor'] }}</dd></div>
                            @endforeach
                        </dl>
                    @elseif($c->processo && $c->status !== 'C')
                        <div class="mt-3">
                            <button type="button" class="oab-acao-secundaria" data-verificar-processo-oab
                                    data-numero="{{ $c->processo->numero_cnj }}"
                                    data-processo="{{ $c->processo_id }}"
                                    data-feedback="oab-consulta-{{ $c->id }}"
                                    aria-controls="oab-consulta-{{ $c->id }}">
                                Consultar no tribunal
                            </button>
                            <div id="oab-consulta-{{ $c->id }}" class="text-sm text-gray-600 mt-2" role="status" aria-live="polite"></div>
                        </div>
                    @endif
                    @if($publicacao['expansivel'])
                        <details class="oab-leitura mt-3">
                            <summary class="text-sm font-semibold" style="color: var(--ui-action)">Ler publicação completa</summary>
                            @if($publicacao['campos'])
                                <dl class="oab-ficha mt-3">
                                    @foreach($publicacao['campos'] as $campo)
                                        <div><dt class="text-sm text-gray-500">{{ $campo['rotulo'] }}</dt><dd class="text-base text-gray-900">{{ $campo['valor'] }}</dd></div>
                                    @endforeach
                                </dl>
                            @endif
                            <h3 class="text-sm font-semibold text-gray-600 mt-3">Texto da publicação</h3>
                            <div class="oab-teor text-base text-gray-800 mt-2 {{ $c->status === 'C' ? 'line-through' : '' }}">{{ $publicacao['integral'] }}</div>
                        </details>
                    @endif
                    <div class="text-sm text-gray-500 mt-1">
                        Prazo: a conferir
                        @if($c->link) · <a href="{{ $c->link }}" target="_blank" rel="noopener" class="underline">ver no tribunal</a> @endif
                    </div>
                </div>
            @empty
                <div class="px-4 py-10 text-center text-sm text-gray-500"><p class="text-base font-semibold text-gray-900">Nenhuma publicação ainda.</p><p class="mt-2">As publicações aparecem aqui conforme o histórico das OABs é carregado e novas verificações são concluídas.</p></div>
            @endforelse
            @include('autenticado.processos._oab-paginacao', ['pag' => $intimacoes, 'rotulo' => 'publicações', 'posicao' => 'base',
                'link' => fn (int $n) => $urlOab($n, $carteira->currentPage())])
        </div>

        {{-- ═══ Carteira ═══ --}}
        <div id="oab-carteira" data-oab-lista class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                <h2 class="text-base font-semibold text-gray-900">Processos encontrados</h2>
                <span class="text-sm font-semibold text-gray-600 px-2 py-0.5 rounded" data-total-carteira="{{ $carteira->total() }}" style="background-color: var(--ui-surface-muted)">{{ number_format($carteira->total(), 0, ',', '.') }}</span>
            </div>
            @include('autenticado.processos._oab-paginacao', ['pag' => $carteira, 'rotulo' => 'processos', 'posicao' => 'topo',
                'link' => fn (int $n) => $urlOab($intimacoes->currentPage(), $n)])
            @forelse($carteira as $p)
                <div class="px-4 py-2 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2 text-sm">
                    <div>
                        <a href="/app/processos/{{ $p->id }}" data-link class="text-base font-mono oab-numero" style="color: var(--ui-action)">{{ $p->numero_formatado }}</a>
                        <span class="text-sm text-gray-600 ml-1">{{ $p->tribunal ? \App\Support\Monitoramento\TribunalCnj::sigla($p->tribunal) : '' }}{{ $p->grau ? ' · '.$p->grau.'º grau' : '' }}</span>
                        @if(! empty($oabsPorProcesso[$p->id]))
                            <div class="mt-1"><span class="oab-selo" data-oabs-processo="{{ implode(' · ', $oabsPorProcesso[$p->id]) }}">OAB {{ implode(' · ', $oabsPorProcesso[$p->id]) }}</span></div>
                        @endif
                    </div>
                    @if($p->monitorado)
                        <span class="text-sm px-1.5 py-0.5 rounded" style="background-color: var(--ui-tint-green-bg); border: 1px solid var(--ui-tint-green-border); color: var(--ui-tint-green-text)">acompanhado</span>
                    @else
                        <a href="/app/processos/{{ $p->id }}" data-link class="text-sm font-semibold" style="color: var(--ui-action)">Acompanhar completo</a>
                    @endif
                </div>
            @empty
                <div class="px-4 py-10 text-center text-sm text-gray-500"><p class="text-base font-semibold text-gray-900">Nenhum processo ainda.</p><p class="mt-2">A carteira é formada pelas publicações do DJEN e pelas buscas nos estados selecionados.</p></div>
            @endforelse
            @include('autenticado.processos._oab-paginacao', ['pag' => $carteira, 'rotulo' => 'processos', 'posicao' => 'base',
                'link' => fn (int $n) => $urlOab($intimacoes->currentPage(), $n)])
        </div>
    </div>
</div>
</div>

{{-- ═══ Modal "Estados e tribunais" ═══
     Os 27 TJs, por região. Cada card: logo oficial (`x-logo-tribunal`, arquivo local), estado,
     cobertura da carteira (lida da lista MEDIDA `aceitaBuscaPorOab`), processos que esta OAB já tem
     ali e a marca de sugerido (vem das intimações). Publicações disponíveis no DJEN independem dos estados selecionados — o
     que se escolhe aqui é só onde TAMBÉM buscar a lista de processos no site do tribunal. --}}
<style>
    .oab-tribunal { display: flex; align-items: center; gap: 12px; }
    .oab-tribunal > div { min-width: 0; overflow-wrap: anywhere; }
    .oab-cabecalho { display: flex; align-items: center; justify-content: space-between; gap: 24px; flex-wrap: wrap; margin-bottom: 24px; }
    .oab-acao-secundaria { display: inline-flex; align-items: center; justify-content: center; gap: 12px; min-height: 44px; padding: 10px 14px; border: 1px solid var(--ui-border-soft); border-radius: 4px; background: var(--ui-surface); color: var(--ui-action); font-size: 14px; font-weight: 600; }
    .oab-resumo { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); margin-bottom: 20px; background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: 4px; }
    .oab-resumo > div { display: flex; flex-direction: column; gap: 4px; padding: 18px 24px; }
    .oab-resumo > div + div { border-left: 1px solid var(--ui-border-soft); }
    .oab-resumo strong { font-size: 28px; line-height: 1.25; color: var(--ui-text); font-variant-numeric: tabular-nums; }
    .oab-resultados { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr); align-items: start; gap: 20px; }
    .oab-resultados > div { min-width: 0; }
    .oab-paginacao { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 10px 16px; border-top: 1px solid var(--ui-border); font-size: 14px; }
    .oab-paginacao[data-posicao="topo"] { border-top: 0; border-bottom: 1px solid var(--ui-border); }
    .oab-pag-posicao { color: var(--ui-text-muted); text-align: center; }
    .oab-pag-botao { flex-shrink: 0; padding: 6px 12px; border-radius: 4px; border: 1px solid var(--ui-border); color: var(--ui-action); font-weight: 600; white-space: nowrap; }
    a.oab-pag-botao:hover { background-color: var(--ui-surface-muted); }
    .oab-pag-botao[aria-disabled="true"] { opacity: .4; cursor: default; }
    [data-oab-lista][aria-busy="true"] { opacity: .55; transition: opacity .15s; }
    @media (max-width: 640px) { .oab-pag-total { display: none; } }
    .oab-publicacao { padding: 20px; line-height: 1.65; overflow-wrap: anywhere; }
    .oab-resumo-publicacao { display: grid; gap: 8px; padding: 14px 16px; background: var(--ui-surface-muted); border-left: 3px solid var(--ui-action); }
    .oab-resumo-publicacao > div { display: grid; grid-template-columns: 100px minmax(0, 1fr); gap: 12px; }
    .oab-resumo-publicacao dt { font-size: 14px; color: var(--ui-text-muted); }
    .oab-resumo-publicacao dd { margin: 0; font-size: 16px; font-weight: 600; color: var(--ui-text); overflow-wrap: anywhere; }
    @media (max-width: 639px) { .oab-resumo-publicacao > div { grid-template-columns: minmax(0, 1fr); gap: 2px; } }
    .oab-identificacao { overflow-wrap: anywhere; }
    .oab-ficha { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 20px; padding-bottom: 16px; border-bottom: 1px solid var(--ui-border-soft); }
    .oab-ficha dd { white-space: pre-line; margin: 3px 0 0; overflow-wrap: anywhere; }
    @media (max-width: 639px) { .oab-ficha { grid-template-columns: minmax(0, 1fr); } }
    .oab-teor { white-space: pre-line; line-height: 1.75; overflow-wrap: anywhere; }
    .oab-leitura summary { cursor: pointer; padding: 8px 0; }
    .oab-leitura[open] { padding: 12px 16px; background: var(--ui-surface-muted); border-left: 3px solid var(--ui-action); }
    .oab-numero { overflow-wrap: anywhere; }
    .oab-inscricao { padding: 20px; }
    .oab-inscricao--compacta { padding: 12px 20px; }
    .oab-grupo { background: var(--ui-surface-muted); }
    .oab-filtro { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .oab-filtro__chip { display: inline-flex; align-items: center; gap: 6px; min-height: 36px; padding: 6px 12px; border: 1px solid var(--ui-border-soft); border-radius: 9999px; background: var(--ui-surface); color: var(--ui-text); font-size: 14px; font-weight: 600; overflow-wrap: anywhere; }
    .oab-filtro__chip:hover { border-color: var(--ui-border); }
    .oab-filtro__chip[aria-current="true"] { border-color: var(--ui-action); background: var(--ui-tint-action-bg); color: var(--ui-action); }
    .oab-filtro__n { font-size: 12px; padding: 0 6px; border-radius: 9999px; background: var(--ui-surface-muted); color: var(--ui-text-muted); }
    .oab-filtro--lista { display: none; }
    .oab-filtro__select { width: 100%; min-height: 44px; padding: 8px 12px; border: 1px solid var(--ui-border); border-radius: 4px; background: var(--ui-surface); color: var(--ui-text); font-size: 16px; }
    @media (max-width: 639px) { .oab-filtro--chips { display: none; } .oab-filtro--lista { display: block; } }
    .oab-selo { display: inline-block; font-size: 13px; font-weight: 600; padding: 1px 8px; border-radius: 4px; border: 1px solid var(--ui-border-soft); color: var(--ui-text-muted); font-family: ui-monospace, monospace; }
    .oab-pagina button, .oab-pagina input { min-height: 44px; }
    .oab-pagina a:focus-visible, .oab-pagina button:focus-visible, .oab-pagina input:focus-visible { outline: 2px solid var(--ui-action); outline-offset: 3px; }
    @media (max-width: 900px) { .oab-resultados { grid-template-columns: minmax(0, 1fr); } }
    @media (max-width: 639px) {
        .oab-resumo { grid-template-columns: minmax(0, 1fr); }
        .oab-resumo > div { display: grid; grid-template-columns: 1fr auto; padding: 14px 16px; }
        .oab-resumo strong { grid-column: 2; grid-row: 1 / 3; align-self: center; }
        .oab-resumo > div + div { border-left: 0; border-top: 1px solid var(--ui-border-soft); }
    }

    .oab-uf-grade { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 8px; }
    .oab-uf { position: relative; display: flex; gap: 10px; align-items: flex-start; width: 100%; text-align: left;
              padding: 10px 34px 10px 10px; border: 1px solid var(--ui-border-soft); border-radius: 6px; cursor: pointer;
              transition: border-color .15s, box-shadow .15s, background-color .15s; }
    .oab-uf:hover { border-color: var(--ui-border); }
    .oab-uf:focus-visible { outline: 2px solid var(--ui-action); outline-offset: 2px; }
    .oab-uf--marcado { border-color: var(--ui-action); box-shadow: inset 0 0 0 1px var(--ui-action); background-color: var(--ui-tint-action-bg) !important; }
    .oab-uf__check { position: absolute; top: 10px; right: 10px; width: 18px; height: 18px; border-radius: 4px;
                     border: 1.5px solid var(--ui-border); display: flex; align-items: center; justify-content: center; }
    .oab-uf__check svg { opacity: 0; transition: opacity .1s; }
    .oab-uf--marcado .oab-uf__check { background-color: var(--ui-action); border-color: var(--ui-action); }
    .oab-uf--marcado .oab-uf__check svg { opacity: 1; }
    .oab-uf__sugerido { display: none; }
    .oab-uf--sugerido .oab-uf__sugerido { display: inline-flex; }
    .oab-uf__monograma { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 40px; height: 40px;
                         border-radius: 4px; font: 700 11px/1.1 ui-monospace, monospace; text-align: center; color: var(--ui-text-muted); background: var(--ui-surface-muted); }
    .oab-mini { font-size: 14px; line-height: 1.3; }
    .oab-rodape-estados { display: flex; flex-direction: column; gap: 8px; }
    .oab-rodape-estados__botoes { display: flex; gap: 8px; width: 100%; }
    @media (min-width: 640px) {
        .oab-rodape-estados { flex-direction: row; align-items: center; }
        .oab-rodape-estados > span { margin-right: auto; }
        .oab-rodape-estados__botoes { width: auto; }
    }
    .oab-ponto { display: inline-block; width: 10px; height: 10px; border-radius: 9999px; }
    .oab-regiao { font-size: 14px; font-weight: 700; color: var(--ui-text-muted); margin: 14px 0 6px; }
</style>

<x-modal-painel id="modal-estados-oab"
                titulo="Estados e tribunais"
                subtitulo="Onde buscar a lista de processos desta OAB no site do tribunal."
                largura="920px">
    <div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p id="titulo-estados-oab" class="text-base font-bold text-gray-900 font-mono"></p>
            <div class="flex flex-wrap gap-1.5">
                <button type="button" id="btn-sugeridos-estados-oab" class="px-2.5 py-1 rounded text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Marcar sugeridos</button>
                <button type="button" id="btn-completos-estados-oab" class="px-2.5 py-1 rounded text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">+ Todos com busca no tribunal</button>
                <button type="button" id="btn-limpar-estados-oab" class="px-2.5 py-1 rounded text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Limpar</button>
            </div>
        </div>

        <div id="aviso-historico-oab" hidden class="mt-3 px-3 py-2 rounded text-sm leading-relaxed"
             style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
            <strong>Carregando o histórico desta OAB no DJEN.</strong> As sugestões de estados aparecem em instantes
            &mdash; numa OAB pequena, menos de um minuto. Você já pode escolher e salvar; dá para voltar aqui depois.
        </div>

        <div class="mt-3 px-3 py-2 rounded text-sm leading-relaxed"
             style="background-color: var(--ui-tint-green-bg); border: 1px solid var(--ui-tint-green-border); color: var(--ui-tint-green-text)">
            <strong>As publicações disponíveis no DJEN são buscadas independentemente dos estados selecionados.</strong>
            Nos estados com busca habilitada para esta inscrição, a seleção também consulta a lista pública no tribunal. A cobertura indicada abaixo tem limites de acervo e páginas.
        </div>

        <div class="mt-3 flex flex-wrap gap-3 text-sm text-gray-600">
            <span class="inline-flex items-center gap-1"><span class="oab-ponto" style="background-color: var(--ui-tint-green-text)"></span> carteira pelo tribunal: busca pública por OAB</span>
            <span class="inline-flex items-center gap-1"><span class="oab-ponto" style="background-color: var(--ui-tint-amber-text)"></span> carteira parcial: acervos e páginas limitados</span>
            <span class="inline-flex items-center gap-1"><span class="oab-ponto" style="background-color: var(--ui-tint-amber-text)"></span> só intimações: os processos aparecem quando forem publicados</span>
            <span class="inline-flex items-center gap-1"><span class="oab-ponto" style="background-color: var(--ui-action)"></span> sugerido: há intimações suas ali</span>
        </div>

        @foreach($regioes as $regiao => $estados)
            <div class="oab-regiao">{{ $regiao }}</div>
            <div class="oab-uf-grade">
                @foreach($estados as $uf => $nome)
                    @php
                        $sigla = $uf === 'DF' ? 'TJDFT' : 'TJ'.$uf;
                        $codigo = strtolower($sigla);
                        $marca = config('orgaos.tribunais.'.$codigo) ?: config('orgaos.marcas.'.$codigo);
                        $nivel = $coberturaTodas[$uf] ?? 'intimacoes';
                    @endphp
                    <button type="button" role="checkbox" aria-checked="false" class="oab-uf bg-white"
                            data-uf-card="{{ $uf }}" data-nivel="{{ $nivel }}" aria-label="{{ $sigla }} — {{ $nome }}">
                        @if(! empty($marca['logo']))
                            <x-logo-tribunal :sigla="$sigla" />
                        @else
                            <span class="oab-uf__monograma" aria-hidden="true">TJ<br>{{ $uf === 'DF' ? 'DFT' : $uf }}</span>
                        @endif
                        <span class="min-w-0">
                            <span class="block text-sm font-bold text-gray-900">{{ $sigla }}</span>
                            <span class="block text-sm text-gray-600 truncate">{{ $nome }}</span>
                            <span class="mt-1 flex flex-wrap items-center gap-1">
                                <span data-cobertura-label class="oab-mini font-semibold px-1.5 py-0.5 rounded"
                                      style="background-color: var(--ui-tint-{{ $nivel === 'completa' ? 'green' : 'amber' }}-bg); color: var(--ui-tint-{{ $nivel === 'completa' ? 'green' : 'amber' }}-text)">{{ $nivel === 'completa' ? 'carteira pelo tribunal' : ($nivel === 'parcial' ? 'carteira parcial' : 'só intimações') }}</span>
                                <span class="oab-uf__sugerido oab-mini font-semibold px-1.5 py-0.5 rounded"
                                      style="background-color: var(--ui-tint-action-bg); color: var(--ui-action)">sugerido</span>
                            </span>
                            <span class="block oab-mini text-gray-500 mt-0.5" data-processos-uf="{{ $uf }}"></span>
                        </span>
                        <span class="oab-uf__check" aria-hidden="true">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        </span>
                    </button>
                @endforeach
            </div>
        @endforeach
    </div>
    <x-slot:rodape>
        {{-- Celular: contador na linha de cima, e os dois botões juntos embaixo com o "Salvar"
             ocupando o resto — no `flex-wrap` solto o Salvar caía sozinho, em meia largura. --}}
        <div class="oab-rodape-estados mt-3">
            <span id="contador-estados-oab" class="text-sm text-gray-600" aria-live="polite"></span>
            <div class="oab-rodape-estados__botoes">
                <button type="button" onclick="window.modalPainel && window.modalPainel('modal-estados-oab', false)"
                        class="shrink-0 inline-flex items-center justify-center rounded border border-gray-300 bg-white text-gray-600 hover:bg-gray-50 text-sm font-medium px-4"
                        style="min-height: 2.75rem">Cancelar</button>
                <button type="button" id="btn-salvar-estados-oab"
                        class="inline-flex items-center justify-center rounded text-white text-sm font-semibold px-5 transition-opacity hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed"
                        style="background-color: var(--ui-action); min-height: 2.75rem; flex: 1 1 auto">Salvar e buscar carteira</button>
            </div>
        </div>
    </x-slot:rodape>
</x-modal-painel>

{{-- ═══ Modal: parar de acompanhar uma OAB ═══
     Mesmo desenho do `_modal-parar-monitoramento` (substitui o `confirm()` nativo, que não dizia QUAL
     OAB nem o que se perde). Quem para uma OAB arrisca a intimação FUTURA — é isso que o bloco âmbar
     diz primeiro. Os números vêm do servidor no botão de cada OAB e o `public/js/oab.js` preenche.
     Clique no fundo desligado: numa decisão que desliga o aviso de prazo, sair sem responder é a
     saída ambígua entre "cancelei" e "cliquei fora sem querer". --}}
<x-modal-painel id="modal-remover-oab"
                titulo="Parar de acompanhar a OAB"
                subtitulo="O que para de acontecer, e o que continua na sua conta."
                largura="32rem"
                :fundo="false">
    <div class="space-y-3">
        <div class="border border-gray-200 rounded px-3 py-2 bg-gray-50">
            <p class="font-mono text-sm font-bold text-gray-900" id="remover-oab-rotulo">…</p>
            <p class="text-sm text-gray-600 mt-0.5" id="remover-oab-titular"></p>
        </div>

        <div class="rounded px-3 py-2 text-sm leading-relaxed"
             style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
            <p class="font-semibold text-sm">A partir de agora, para de acontecer</p>
            <p class="mt-1" id="remover-oab-para">
                Não varremos mais o DJEN para esta OAB. Intimação nova &mdash; inclusive a que
                <strong>abre prazo</strong> &mdash; deixa de gerar aviso na tela e por e-mail, e a busca semanal
                da carteira nos tribunais também para.
            </p>
            <p class="mt-1" id="remover-oab-some"></p>
        </div>

        <div class="rounded px-3 py-2 text-sm leading-relaxed border border-gray-200 text-gray-600">
            <p class="font-semibold text-sm text-gray-600">Continua na sua conta</p>
            <p class="mt-1" id="remover-oab-fica"></p>
            <p class="mt-1" id="remover-oab-acompanhados" hidden></p>
        </div>

        <fieldset id="remover-oab-opcoes-processos" class="rounded border border-gray-200 p-3" hidden>
            <legend class="text-base font-semibold text-gray-900 px-1">Também parar os processos associados?</legend>
            <label class="flex items-start gap-2 text-sm text-gray-700 py-2">
                <input type="radio" name="remover-oab-processos" id="remover-oab-manter-processos" value="manter" checked>
                <span>Não, manter o acompanhamento dos processos.</span>
            </label>
            <label class="flex items-start gap-2 text-sm text-gray-700 py-2">
                <input type="radio" name="remover-oab-processos" id="remover-oab-parar-processos" value="parar">
                <span>Sim, parar também o acompanhamento dos processos associados.</span>
            </label>
            <p class="text-sm text-gray-500 mt-2">Ao escolher sim, as verificações desses processos param, inclusive se estiverem vinculados a outra OAB. Os processos e o histórico permanecem no acervo; as outras OABs continuam ativas.</p>
        </fieldset>

        <p class="text-sm text-gray-500 leading-relaxed">
            Mudou de ideia depois? Basta cadastrar a OAB de novo: o histórico é carregado outra vez, sem custo.
        </p>
    </div>
    <x-slot:rodape>
        {{-- O botão seguro é o SÓLIDO: num produto de prazo, o clique que continua protegendo o usuário
             recebe o peso visual; parar é a saída, com o âmbar de atenção. --}}
        <div class="flex items-center gap-2 mt-3">
            <button type="button" id="btn-confirmar-remover-oab"
                    class="shrink-0 inline-flex items-center justify-center rounded text-sm font-semibold px-4 disabled:opacity-50"
                    style="min-height: 2.75rem; background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
                Parar de acompanhar
            </button>
            <button type="button" id="btn-manter-oab"
                    class="flex-1 inline-flex items-center justify-center rounded text-white text-sm font-semibold px-4 transition-opacity hover:opacity-90"
                    style="background-color: var(--ui-action); min-height: 2.75rem">
                Continuar acompanhando
            </button>
        </div>
        <p id="remover-oab-erro" class="text-sm mt-2" style="color: var(--ui-tint-red-text)"></p>
    </x-slot:rodape>
</x-modal-painel>

<script>
/* paginarOab:inicio — ver _oab-paginacao.blade.php. Inline de propósito: o SPA não recarrega um .js
   já carregado, e a paginação dependente do oab.js ficava inerte até o F5. */
window.paginarOab = function (link, ev) {
    if (ev && (ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.button > 0)) return true;
    var lista = link && link.closest ? link.closest('[data-oab-lista]') : null;
    if (!lista || typeof fetch !== 'function' || typeof DOMParser === 'undefined') return true;
    if (ev && ev.preventDefault) ev.preventDefault();
    if (lista.getAttribute('aria-busy') === 'true') return false;

    var destino = link.getAttribute('href');
    var barra = link.closest('.oab-paginacao');
    var posicao = barra ? barra.getAttribute('data-posicao') : null;
    // Onde a barra clicada está NA TELA: depois da troca ela volta para o mesmo ponto, sem salto.
    var antes = barra ? barra.getBoundingClientRect().top : null;
    lista.setAttribute('aria-busy', 'true');

    fetch(destino, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' }, credentials: 'same-origin' })
        .then(function (r) { if (!r.ok) throw new Error('http'); return r.text(); })
        .then(function (html) {
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var nova = doc.getElementById(lista.id);
            if (!nova) throw new Error('sem lista');
            lista.innerHTML = nova.innerHTML;
            // A lista vizinha guarda nos links a página DESTA: troca só as barras dela.
            Array.prototype.slice.call(document.querySelectorAll('[data-oab-lista]')).forEach(function (outra) {
                if (outra === lista) return;
                var fresca = doc.getElementById(outra.id);
                if (!fresca) return;
                Array.prototype.slice.call(outra.querySelectorAll('.oab-paginacao')).forEach(function (velha) {
                    var par = fresca.querySelector('.oab-paginacao[data-posicao="' + velha.getAttribute('data-posicao') + '"]');
                    if (par) velha.outerHTML = par.outerHTML;
                });
            });
            // A lista JÁ trocou: daqui em diante erro não vira recarga da tela.
            try {
                history.replaceState(history.state, '', destino);
                if (typeof window.oabLigarConsultaProcesso === 'function') window.oabLigarConsultaProcesso(lista);
                var mesma = posicao ? lista.querySelector('.oab-paginacao[data-posicao="' + posicao + '"]') : null;
                if (mesma && antes !== null) window.scrollBy(0, mesma.getBoundingClientRect().top - antes);
            } catch (e) { /* acabamento opcional */ }
        })
        .catch(function () { window.location.href = destino; })
        .finally(function () { lista.removeAttribute('aria-busy'); });

    return false;
};
/* paginarOab:fim */
</script>
<script src="/js/oab.js?v={{ filemtime(public_path('js/oab.js')) }}" data-spa-init="iniciarTelaOab"></script>
