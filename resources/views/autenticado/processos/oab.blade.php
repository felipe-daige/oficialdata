@php
    /**
     * Monitoramento por OAB — docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §F3.
     *
     * A promessa é "nenhuma intimação perdida", NUNCA "todos os seus processos": a busca por OAB
     * nos tribunais não garante a carteira inteira (teto de 1.000, procurador de PJ fora da lista,
     * tribunal sem busca por OAB). A frase de promessa e a cobertura por estado são conteúdo.
     */
    $oabs = $oabs ?? collect();
    $intimacoes = $intimacoes ?? collect();
    $carteira = $carteira ?? collect();
    $cobertura = $cobertura ?? [];
    $ufs = $ufs ?? [];
    $coberturaTodas = $coberturaTodas ?? [];
    $regioes = $regioes ?? [];
    $processosPorUf = $processosPorUf ?? [];
    $progressos = $progressos ?? [];
    $acompanhados = $acompanhados ?? [];
    $formatarOab = fn ($o) => $o->uf.' '.number_format((int) $o->numero, 0, '', '.');
@endphp

<div class="min-h-screen bg-gray-100">
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

    <div class="rounded overflow-hidden mb-4">
        <div class="px-4 py-3" style="background-color: var(--ui-action)">
            <h1 class="text-lg sm:text-xl font-bold text-white">Monitoramento por OAB</h1>
            <p class="text-sm max-w-3xl mt-0.5" style="color: #bfd4ec">
                Toda intimação publicada no DJEN para as OABs abaixo, em qualquer tribunal, no mesmo dia.
                A lista de processos mostra o que encontramos &mdash; não garante todos.
            </p>
        </div>
    </div>

    {{-- ═══ Adicionar OAB ═══ --}}
    <div class="bg-white rounded border border-gray-300 p-4 mb-4">
        <label for="oab-nova" class="block text-sm font-semibold text-gray-900 mb-1">Adicionar OAB</label>
        <div class="flex flex-wrap gap-2 items-center">
            <input id="oab-nova" type="text" placeholder="SP 117.177" autocomplete="off" maxlength="12"
                   autocapitalize="characters" spellcheck="false" aria-describedby="oab-nova-ajuda"
                   class="border border-gray-300 rounded px-3 py-2 text-base font-mono tracking-wide w-48"
                   onkeydown="if(event.key==='Enter'){event.preventDefault();oabAdicionar();}">
            <button type="button" onclick="oabAdicionar()" class="px-4 py-2 rounded text-sm font-semibold text-white"
                    style="background-color: var(--ui-action)">Adicionar</button>
            <span id="oab-erro" class="text-sm" style="color: var(--ui-tint-red-text)"></span>
        </div>
        <p id="oab-nova-ajuda" class="text-xs text-gray-500 mt-2">
            UF e número da inscrição &mdash; a máscara formata enquanto você digita. Pode ser a sua, a da equipe ou a de outro advogado. Cadastre também as inscrições suplementares.
            O histórico do DJEN é carregado em segundo plano &mdash; numa OAB grande, leva alguns minutos.
        </p>
    </div>

    {{-- ═══ Minhas OABs ═══ --}}
    <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
            <span class="text-base font-semibold text-gray-900">Minhas OABs</span>
            <span class="text-sm font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded">{{ $oabs->count() }}</span>
        </div>
        @forelse($oabs as $o)
            <div class="px-4 py-3 border-b border-gray-100" data-oab="{{ $o->id }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <div class="text-base font-bold text-gray-900 font-mono">OAB {{ $formatarOab($o) }}</div>
                        <div class="text-sm text-gray-600">{{ $o->titular_nome ?? 'buscando o titular no DJEN…' }}</div>
                        <div class="text-xs text-gray-500 mt-0.5">
                            {{ $o->processos_count }} processos ·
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
                        <x-progresso-card :prefixo="'oab-'.$o->id"
                                          :titulo="$progressos[$o->id]['cartao']['frase']"
                                          :detalhe="$progressos[$o->id]['cartao']['detalhe']"
                                          :dados="['oab-progresso' => $o->id]" />
                    </div>
                @endif
                {{-- Estados em RESUMO; a escolha mora no modal "Estados e tribunais" (um só para a tela,
                     repintado com os `data-*` deste botão por `public/js/oab.js`). --}}
                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                    <span class="text-xs text-gray-600 mr-1">Carteira nos tribunais de</span>
                    @forelse($o->estados ?? [] as $uf)
                        <span class="text-xs font-semibold px-1.5 py-0.5 rounded"
                              style="background-color: var(--ui-tint-action-bg); color: var(--ui-action)">{{ $uf }}</span>
                    @empty
                        <span class="text-xs text-gray-500">nenhum estado</span>
                    @endforelse
                    <button type="button"
                            data-estados-oab="{{ $o->id }}"
                            data-rotulo="{{ $formatarOab($o) }}"
                            data-estados="{{ json_encode(array_values($o->estados ?? [])) }}"
                            data-sugeridos="{{ json_encode(array_values($o->estados_sugeridos ?? [])) }}"
                            data-processos-por-uf="{{ json_encode((object) ($processosPorUf[$o->id] ?? [])) }}"
                            data-historico="{{ $o->backfill_concluido_em ? 'carregado' : 'carregando' }}"
                            class="ml-1 inline-flex items-center gap-1 px-2.5 py-1 rounded text-xs font-semibold border bg-white"
                            style="border-color: var(--ui-action); color: var(--ui-action)">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V10m4 11V10m6 11V10m4 11V10M2 10l10-6 10 6"/></svg>
                        Estados e tribunais
                    </button>
                </div>
            </div>
        @empty
            <div class="px-4 py-10 text-center text-sm text-gray-500">Nenhuma OAB cadastrada ainda.</div>
        @endforelse
    </div>

    @if(!empty($cobertura))
        {{-- ═══ Cobertura por estado — lida da lista MEDIDA (`aceitaBuscaPorOab`), nunca de texto à mão ═══ --}}
        <div class="bg-white rounded border border-gray-300 p-4 mb-4">
            <div class="text-sm font-semibold text-gray-900 mb-2">Cobertura da carteira por estado</div>
            <div class="flex flex-wrap gap-2">
                @foreach($cobertura as $uf => $nivel)
                    <span class="text-xs px-2 py-1 rounded" style="{{ $nivel === 'completa' ? 'background-color: var(--ui-tint-green-bg); border: 1px solid var(--ui-tint-green-border); color: var(--ui-tint-green-text)' : 'background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)' }}">
                        {{ $uf }} · {{ $nivel === 'completa' ? 'carteira pelo tribunal' : 'só intimações' }}
                    </span>
                @endforeach
                <span class="text-xs px-2 py-1 rounded" style="background-color: var(--ui-tint-red-bg); border: 1px solid var(--ui-tint-red-border); color: var(--ui-tint-red-text)">STF · fora do DJEN</span>
            </div>
            <p class="text-xs text-gray-500 mt-2">
                Intimações chegam de todos os tribunais do país. "Só intimações" quer dizer que, nesse estado, o
                processo aparece quando tiver a primeira publicação.
            </p>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">

        {{-- ═══ Intimações ═══ --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 text-base font-semibold text-gray-900">Intimações e publicações</div>
            @forelse($intimacoes as $c)
                <div class="px-4 py-3 border-b border-gray-100 text-sm {{ $c->status === 'C' ? 'opacity-60' : '' }}">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold text-gray-900">{{ $c->data_disponibilizacao?->format('d/m/Y') }}</span>
                        <span class="text-xs px-1.5 py-0.5 rounded" style="{{ $c->tipo === 'Intimação' ? 'background-color: var(--ui-tint-red-bg); border: 1px solid var(--ui-tint-red-border); color: var(--ui-tint-red-text)' : 'background-color: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft); color: var(--ui-text-soft)' }}">{{ $c->tipo }}</span>
                        <span class="text-xs text-gray-600">{{ $c->sigla_tribunal }}</span>
                        @if($c->status === 'C')
                            <span class="text-xs px-1.5 py-0.5 rounded" style="background-color: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft); color: var(--ui-text-soft)">cancelada{{ $c->motivo_cancelamento ? ': '.$c->motivo_cancelamento : '' }}</span>
                        @endif
                    </div>
                    <div class="text-xs text-gray-600 mt-0.5">{{ $c->orgao }}</div>
                    @if($c->processo)
                        <a href="/app/processos/{{ $c->processo_id }}" data-link class="text-sm font-mono" style="color: var(--ui-action)">{{ $c->processo->numero_formatado }}</a>
                    @endif
                    <p class="text-sm text-gray-800 mt-1 {{ $c->status === 'C' ? 'line-through' : '' }}">{{ \Illuminate\Support\Str::limit($c->texto, 300) }}</p>
                    <div class="text-xs text-gray-500 mt-1">
                        Prazo: a conferir
                        @if($c->link) · <a href="{{ $c->link }}" target="_blank" rel="noopener" class="underline">ver no tribunal</a> @endif
                    </div>
                </div>
            @empty
                <div class="px-4 py-10 text-center text-sm text-gray-500">Nenhuma publicação ainda.</div>
            @endforelse
        </div>

        {{-- ═══ Carteira ═══ --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                <span class="text-base font-semibold text-gray-900">Processos encontrados</span>
                <span class="text-sm font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded">{{ $carteira->count() }}</span>
            </div>
            @forelse($carteira as $p)
                <div class="px-4 py-2 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2 text-sm">
                    <div>
                        <a href="/app/processos/{{ $p->id }}" data-link class="font-mono" style="color: var(--ui-action)">{{ $p->numero_formatado }}</a>
                        <span class="text-xs text-gray-600 ml-1">{{ $p->tribunal ? \App\Support\Monitoramento\TribunalCnj::sigla($p->tribunal) : '' }}{{ $p->grau ? ' · '.$p->grau.'º grau' : '' }}</span>
                    </div>
                    @if($p->monitorado)
                        <span class="text-xs px-1.5 py-0.5 rounded" style="background-color: var(--ui-tint-green-bg); border: 1px solid var(--ui-tint-green-border); color: var(--ui-tint-green-text)">acompanhado</span>
                    @else
                        <a href="/app/processos/{{ $p->id }}" data-link class="text-xs font-semibold" style="color: var(--ui-action)">Acompanhar completo</a>
                    @endif
                </div>
            @empty
                <div class="px-4 py-10 text-center text-sm text-gray-500">Nenhum processo ainda.</div>
            @endforelse
        </div>
    </div>
</div>
</div>

{{-- ═══ Modal "Estados e tribunais" ═══
     Os 27 TJs, por região. Cada card: logo oficial (`x-logo-tribunal`, arquivo local), estado,
     cobertura da carteira (lida da lista MEDIDA `aceitaBuscaPorOab`), processos que esta OAB já tem
     ali e a marca de sugerido (vem das intimações). Intimações chegam do Brasil inteiro SEMPRE — o
     que se escolhe aqui é só onde TAMBÉM buscar a lista de processos no site do tribunal. --}}
<style>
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
    .oab-mini { font-size: 11px; line-height: 1.3; }
    .oab-rodape-estados { display: flex; flex-direction: column; gap: 8px; }
    .oab-rodape-estados__botoes { display: flex; gap: 8px; width: 100%; }
    @media (min-width: 640px) {
        .oab-rodape-estados { flex-direction: row; align-items: center; }
        .oab-rodape-estados > span { margin-right: auto; }
        .oab-rodape-estados__botoes { width: auto; }
    }
    .oab-ponto { display: inline-block; width: 10px; height: 10px; border-radius: 9999px; }
    .oab-regiao { font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--ui-text-muted); margin: 14px 0 6px; }
</style>

<x-modal-painel id="modal-estados-oab"
                titulo="Estados e tribunais"
                subtitulo="Onde buscar a lista de processos desta OAB no site do tribunal."
                largura="920px">
    <div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p id="titulo-estados-oab" class="text-base font-bold text-gray-900 font-mono"></p>
            <div class="flex flex-wrap gap-1.5">
                <button type="button" id="btn-sugeridos-estados-oab" class="px-2.5 py-1 rounded text-xs font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Marcar sugeridos</button>
                <button type="button" id="btn-completos-estados-oab" class="px-2.5 py-1 rounded text-xs font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">+ Todos com carteira completa</button>
                <button type="button" id="btn-limpar-estados-oab" class="px-2.5 py-1 rounded text-xs font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Limpar</button>
            </div>
        </div>

        <div id="aviso-historico-oab" hidden class="mt-3 px-3 py-2 rounded text-sm leading-relaxed"
             style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
            <strong>Carregando o histórico desta OAB no DJEN.</strong> As sugestões de estados aparecem em instantes
            &mdash; numa OAB pequena, menos de um minuto. Você já pode escolher e salvar; dá para voltar aqui depois.
        </div>

        <div class="mt-3 px-3 py-2 rounded text-sm leading-relaxed"
             style="background-color: var(--ui-tint-green-bg); border: 1px solid var(--ui-tint-green-border); color: var(--ui-tint-green-text)">
            <strong>Intimações chegam de todos os tribunais do país, sempre</strong> &mdash; independente do que você marcar aqui.
            Os estados marcados ganham também a busca da sua lista de processos no site do tribunal, que traz os processos parados.
        </div>

        <div class="mt-3 flex flex-wrap gap-3 text-xs text-gray-600">
            <span class="inline-flex items-center gap-1"><span class="oab-ponto" style="background-color: var(--ui-tint-green-text)"></span> carteira completa: o tribunal busca por OAB</span>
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
                            <span class="block text-xs text-gray-600 truncate">{{ $nome }}</span>
                            <span class="mt-1 flex flex-wrap items-center gap-1">
                                @if($nivel === 'completa')
                                    <span class="oab-mini font-semibold px-1.5 py-0.5 rounded"
                                          style="background-color: var(--ui-tint-green-bg); color: var(--ui-tint-green-text)">carteira completa</span>
                                @else
                                    <span class="oab-mini font-semibold px-1.5 py-0.5 rounded"
                                          style="background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text)">só intimações</span>
                                @endif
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

<script src="/js/oab.js" data-spa-init="iniciarTelaOab"></script>
