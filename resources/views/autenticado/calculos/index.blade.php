@php
    use App\Http\Controllers\Dashboard\CalculosController;
    use App\Support\Dinheiro;
    use Illuminate\Support\Carbon;

    $tipos = CalculosController::TIPOS;

    // Rótulos de regime só aparecem na segunda linha da atualização feita no editor completo; a
    // tabela em si é genérica de propósito (ver o comentário do UNION no controller).
    $regimeLabels = [
        'taxa_legal' => 'Taxa Legal',
        'tema810' => 'Tema 810',
        'selic_pura' => 'SELIC pura',
        'ipca_puro' => 'IPCA (IBGE)',
        'personalizado' => 'Personalizado',
    ];
    // Cálculo nascido no assistente: o nome da porta é o que o advogado reconhece. O regime dele é
    // `personalizado` por construção — exibi-lo seria falso para quem escolheu o padrão legal.
    $fluxoLabels = [
        'sentenca' => 'Cumprimento de sentença',
        'atualizacao' => 'Atualização de valor',
    ];

    // Chave '' e não null: chave null de array PHP VIRA '' — o `$tipo === $slug` nunca casava e a
    // aba "Todos" jamais acendia.
    $abas = [
        '' => ['rotulo' => 'Todos', 'contagem' => $contagens['total']],
        'atualizacao' => ['rotulo' => $tipos['atualizacao']['label'], 'contagem' => $contagens['atualizacao']],
        'custo' => ['rotulo' => $tipos['custo']['label'], 'contagem' => $contagens['custo']],
    ];

    // As portas de criação, também oferecidas no modal "Novo cálculo". Aqui ficam à vista: a tela
    // vazia (ou quase) não pode depender de o usuário descobrir que o botão da faixa abre um seletor.
    $calculadoras = [
        [
            'rotulo' => 'Simulador de regimes tributários',
            'nota' => 'Compare Simples, presumido e real em uma simulação anual.',
            'href' => '/app/calculos/regimes-tributarios',
            'icone' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 7h8M8 11h2m4 0h2M8 15h2m4 0h2"/>',
        ],
        [
            'rotulo' => 'Cumprimento de sentença',
            'nota' => 'Condenação com correção, juros, multa e honorários do art. 523.',
            'href' => '/app/atualizacao-judicial/novo?fluxo=sentenca',
            'icone' => '<path d="M12 4v16"/><path d="M7 20h10"/><path d="M4.5 8h15"/><path d="M7.5 8 5 13a2.5 2.5 0 0 0 5 0L7.5 8Z"/><path d="M16.5 8 14 13a2.5 2.5 0 0 0 5 0L16.5 8Z"/>',
        ],
        [
            'rotulo' => 'Atualizar um valor',
            'nota' => 'Quanto vale hoje um valor de outra data.',
            'href' => '/app/atualizacao-judicial/novo?fluxo=atualizacao',
            'icone' => '<path d="M4 17 10 11l4 4 6-7"/><path d="M15 8h5v5"/>',
        ],
        [
            'rotulo' => 'Custo de processo',
            'nota' => 'Quanto você gasta para tocar o processo.',
            'href' => '/app/custo-processo/novo',
            'icone' => '<rect x="3.5" y="6" width="17" height="13" rx="2"/><path d="M3.5 10h17"/><path d="M15.5 14.5h2"/>',
        ],
    ];

    $quando = fn ($data) => Carbon::parse($data);
    // Menos de um minuto é "agora mesmo" — o recém-salvo não lê "há 0 segundo".
    $relativo = fn (Carbon $d) => $d->diffInSeconds(now()) < 60 ? 'agora mesmo' : $d->copy()->locale('pt_BR')->diffForHumans();
    $baseAba = fn ($slug) => '/app/calculos'.($slug === '' || $slug === null ? '' : '?tipo='.$slug);
@endphp

<style>
    #calculos-lista .calc-intro { padding: 24px; }
    #calculos-lista .calc-intro [data-abrir-novo-calculo] { background:#fff; color:#15375e; border:1px solid #fff; padding:10px 16px; min-height:44px; border-radius:4px; }
    #calculos-lista .calc-intro [data-abrir-novo-calculo]:hover { background:#e5eef8; }
    #calculos-lista .calc-intro [data-abrir-novo-calculo]:focus-visible { outline:3px solid #fff; outline-offset:3px; }
    #calculos-lista .calc-intro p { max-width: 620px; line-height: 1.6; }
    #calculos-lista .calc-section-heading { display:flex; align-items:center; justify-content:space-between; gap:16px; padding:20px 0 16px; }
    #calculos-lista .calc-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:16px; }
    #calculos-lista .calc-porta { display:flex; flex-direction:column; align-items:flex-start; gap:16px; padding:24px; border:1px solid var(--ui-border); border-radius:4px; background:var(--ui-surface); color:var(--ui-text); transition:border-color .15s, box-shadow .15s; }
    #calculos-lista a.calc-porta:hover { border-color:var(--ui-action); box-shadow:0 4px 16px rgba(30,70,121,.09); }
    #calculos-lista a:focus-visible { outline:2px solid var(--ui-action); outline-offset:3px; }
    #calculos-lista .calc-porta-icone { display:flex; align-items:center; justify-content:center; width:44px; height:44px; border-radius:8px; background:var(--ui-tint-action-bg); color:var(--ui-action); flex-shrink:0; }
    #calculos-lista .calc-porta-icone svg { width:24px; height:24px; }
    #calculos-lista .calc-porta-copy { flex:1; }
    #calculos-lista .calc-porta-nota { display:block; margin-top:8px; font-size:14px; line-height:1.6; color:var(--ui-text-muted); }
    #calculos-lista .calc-porta-acao { display:flex; align-items:center; gap:8px; font-size:14px; font-weight:600; color:var(--ui-action); }
    #calculos-lista .calc-breve { margin:12px 0 24px; font-size:14px; color:var(--ui-text-muted); }
    #calculos-lista .calc-list-toolbar { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:16px; padding:20px 24px; }
    #calculos-lista .calc-tabs { display:flex; gap:24px; padding:0 24px; overflow-x:auto; border-bottom:1px solid var(--ui-border); }
    #calculos-lista .calc-tab { display:inline-flex; align-items:center; gap:8px; padding:12px 0; border-bottom:2px solid transparent; white-space:nowrap; color:var(--ui-text-muted); font-size:14px; font-weight:600; }
    #calculos-lista .calc-tab[aria-current] { color:var(--ui-action); border-bottom-color:var(--ui-action); }
    #calculos-lista .calc-tab-count { display:inline-flex; align-items:center; justify-content:center; min-width:24px; padding:0 6px; border-radius:4px; font-variant-numeric:tabular-nums; }
    #calculos-lista .calc-busca { position:relative; width:min(100%,320px); }
    #calculos-lista .calc-busca svg { position:absolute; left:12px; top:50%; transform:translateY(-50%); width:18px; height:18px; color:var(--ui-text-muted); pointer-events:none; }
    #calculos-lista .calc-busca input { padding-left:40px; min-height:44px; }
    #calculos-lista tr[data-recem-salvo] { background:var(--ui-tint-green-bg); box-shadow:inset 3px 0 0 var(--ui-tint-green-text); }
    #calculos-lista .calc-abrir { display:inline-flex; align-items:center; justify-content:center; min-height:44px; padding:0 12px; gap:6px; font-weight:600; color:var(--ui-action); white-space:nowrap; }
    #calculos-lista .calc-acoes { display:flex; align-items:center; justify-content:flex-end; flex-wrap:wrap; gap:4px; }
    #calculos-lista .calc-excluir { display:inline-flex; align-items:center; justify-content:center; gap:6px; min-height:44px; padding:0 12px; font-size:14px; color:var(--ui-tint-red-text); border:1px solid var(--ui-border); border-radius:4px; cursor:pointer; }
    #calculos-lista .calc-excluir:hover { background:var(--ui-tint-red-bg); }
    #calculos-lista .calc-excluir:focus-visible { outline:3px solid var(--ui-focus); outline-offset:2px; }
    #calculos-lista .calc-abrir:hover { text-decoration:underline; }
    #calculos-lista .calc-empty { padding:48px 24px; }
    @media(max-width:767px) {
        #calculos-lista .calc-grid { grid-template-columns:1fr; gap:10px; }
        #calculos-lista .calc-porta { flex-direction:row; align-items:center; gap:14px; padding:16px; }
        #calculos-lista .calc-porta-acao span { display:none; }
        #calculos-lista .calc-porta-nota { margin-top:4px; }
        #calculos-lista .calc-intro, #calculos-lista .calc-list-toolbar { padding:20px 16px; }
        #calculos-lista .calc-tabs { padding:0 16px; gap:20px; }
        #calculos-lista .calc-busca { width:100%; }
        #calculos-lista .calc-busca input { font-size:16px; }
        #calculos-lista .calc-empty { padding:32px 16px; }
    }
</style>

<div id="calculos-lista" class="min-h-screen bg-gray-100">
{{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
     tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8 space-y-4">

    {{-- ── HEADER ────────────────────────────────────────────────────────────────────────
         Faixa NAVY — mesma âncora de `processos/index`, `processos/show` e do acervo.
         Spec: docs/plataforma/design-system/README.md §Faixa NAVY no cabeçalho da tela --}}
    <div class="rounded overflow-hidden">
        <div class="calc-intro flex flex-wrap items-center justify-between gap-3"
             style="background-color: #15375e">
            <div class="min-w-0">
                <h1 class="text-xl sm:text-2xl font-bold text-white">Cálculos</h1>
                <p class="text-sm mt-0.5" style="color: #bfd4ec">
                    Cálculos judiciais com memória e exportação. Simulação de regimes tributários para comparar cenários.
                </p>
            </div>
            {{-- O modal continua sendo a porta a partir de qualquer ponto da tela (e do Ctrl+K).
                 Ver partials/modal-novo-calculo.blade.php. --}}
            <x-botao-faixa variante="principal" data-abrir-novo-calculo class="w-full sm:w-auto">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14M5 12h14"></path>
                </svg>
                Novo cálculo
            </x-botao-faixa>
        </div>
    </div>

    @if(session('success'))
        <div class="rounded border px-4 py-2 text-sm flex items-center gap-2" role="status"
             style="background-color: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border); color: var(--ui-tint-green-text);">
            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 5 5L20 7"/></svg>
            {{ session('success') }}
        </div>
    @endif

    <section aria-labelledby="calc-comecar">
        <div class="calc-section-heading">
            <h2 id="calc-comecar" class="text-lg font-semibold text-gray-900">Começar um cálculo</h2>
        </div>
        <div class="calc-grid">
            @foreach($calculadoras as $calc)
                <a href="{{ $calc['href'] }}" data-link class="calc-porta">
                    <span class="calc-porta-icone">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $calc['icone'] !!}</svg>
                    </span>
                    <span class="calc-porta-copy min-w-0">
                        <span class="block text-base font-semibold leading-tight">{{ $calc['rotulo'] }}</span>
                        <span class="calc-porta-nota">{{ $calc['nota'] }}</span>
                    </span>
                    <span class="calc-porta-acao"><span>Começar cálculo</span><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 12h15m-6-6 6 6-6 6"/></svg></span>
                </a>
            @endforeach
        </div>
        <p class="calc-breve">Honorários · Em breve</p>
    </section>

    {{-- ── MEUS CÁLCULOS ───────────────────────────────────────────────────────────────── --}}
    <section class="bg-white rounded border border-gray-300 overflow-hidden" aria-labelledby="calc-salvos">
        <div class="calc-list-toolbar">
            <div class="flex flex-wrap items-center gap-3">
                <h2 id="calc-salvos" class="text-base font-semibold text-gray-900">Meus cálculos</h2>
                {{-- Filtro por tipo. Link real (não JS): funciona com data-link no SPA,
                     sobrevive a F5 e pode ser colado em conversa. A busca some ao trocar de aba de
                     propósito: aba é "que tipo", busca é "qual" — trocar de tipo recomeça. --}}

            </div>
            {{-- GET simples (recarrega a página): o SPA não intercepta formulário, e a URL com `q`
                 é colável como qualquer outra. --}}
            <form method="GET" action="/app/calculos" class="calc-busca w-full sm:w-72" role="search">
                @if($tipo)<input type="hidden" name="tipo" value="{{ $tipo }}">@endif
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/></svg>
                <input type="search" name="q" value="{{ $busca }}" maxlength="100"
                       placeholder="Buscar nome ou processo" aria-label="Buscar cálculo"
                       class="auth-control w-full border border-gray-300 rounded text-sm bg-white">
            </form>
        </div>

        <nav class="calc-tabs" aria-label="Filtrar por tipo">
            @foreach($abas as $slug => $aba)
                @php($ativa = ($tipo ?? '') === $slug)
                <a href="{{ $baseAba($slug) }}" data-link
                   @if($ativa) aria-current="page" @endif
                   class="calc-tab">
                    {{ $aba['rotulo'] }}
                    <span class="calc-tab-count" style="background-color: var(--ui-surface-muted)">{{ $aba['contagem'] }}</span>
                </a>
            @endforeach
        </nav>

        @if($calculos->isEmpty())
            <div class="calc-empty text-center">
                @if($busca !== '')
                    <p class="text-base font-semibold text-gray-900">Nenhum cálculo encontrado para &ldquo;{{ $busca }}&rdquo;.</p>
                    <p class="text-sm text-gray-500 mt-1">
                        A busca olha o nome do cálculo e o número do processo.
                        <a href="{{ $baseAba($tipo) }}" data-link class="underline text-gray-700">Limpar busca</a>
                    </p>
                @else
                    <svg class="w-10 h-10 mx-auto mb-3" style="color: var(--ui-text-faint)" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8.5 7h7M8.5 11h.01M12 11h.01M15.5 11h.01M8.5 14.5h.01M12 14.5h.01M15.5 14.5h.01M8.5 18h.01M12 18h3.5"/></svg>
                    <p class="text-base font-semibold text-gray-900">
                        {{ $tipo === null ? 'Nenhum cálculo salvo ainda.' : 'Nenhum cálculo deste tipo.' }}
                    </p>
                    <p class="text-sm text-gray-500 mt-1 max-w-md mx-auto">
                        Cálculos judiciais aparecem aqui automaticamente, desde o rascunho. A simulação de regimes tributários fica apenas na tela da calculadora.
                    </p>
                @endif
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm tabela-cards">
                    <thead>
                        <tr class="border-b border-gray-300">
                            <th class="px-4 py-2.5 text-left text-sm font-semibold text-gray-600 bg-gray-50">Nome</th>
                            <th class="px-3 py-2.5 text-left text-sm font-semibold text-gray-600 bg-gray-50">Tipo</th>
                            <th class="px-3 py-2.5 text-left text-sm font-semibold text-gray-600 bg-gray-50">Processo</th>
                            <th class="px-3 py-2.5 text-left text-sm font-semibold text-gray-600 bg-gray-50">Cliente</th>
                            <th class="px-3 py-2.5 text-left text-sm font-semibold text-gray-600 bg-gray-50">Atualizado</th>
                            <th class="px-4 py-2.5 bg-gray-50"><span class="sr-only">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($calculos as $c)
                            @php($meta = $tipos[$c->tipo])
                            @php($url = $meta['url'].'/'.$c->id)
                            @php($data = $quando($c->updated_at))
                            <tr class="hover:bg-gray-50/50 transition-colors"
                                @if($recemSalvo === $c->tipo.'-'.$c->id) data-recem-salvo="1" @endif>
                                <td class="px-4 py-3">
                                    <a href="{{ $url }}" data-link
                                       class="text-base font-semibold text-gray-900 hover:underline">{{ $c->titulo }}</a>
                                    {{-- Segunda linha: o resumo que CADA tipo sabe dar. Não vira
                                         coluna porque as duas calculadoras não têm um "valor"
                                         comparável — ver o UNION no CalculosController. --}}
                                    <div class="text-sm text-gray-500 mt-0.5">
                                        @if($c->rascunho)
                                            <span class="rounded px-2 py-0.5 text-sm" style="background-color:#fef3c7;color:#92400e">Rascunho</span>
                                            · Continue de onde parou
                                        @elseif($c->tipo === 'atualizacao')
                                            @if($c->fluxo && isset($fluxoLabels[$c->fluxo]))
                                                {{ $fluxoLabels[$c->fluxo] }} · assistente
                                            @else
                                                {{ $regimeLabels[$c->regime] ?? ($c->regime ?: 'Taxa Legal') }}
                                                · {{ $c->itens_count }} {{ $c->itens_count == 1 ? 'lançamento' : 'lançamentos' }}
                                            @endif
                                        @else
                                            {{ $c->duracao_meses }} {{ $c->duracao_meses == 1 ? 'mês' : 'meses' }}
                                            · <span class="font-semibold text-gray-700">{{ Dinheiro::brl($c->total_cents / 100) }}</span>
                                            · {{ $c->itens_count }} {{ $c->itens_count == 1 ? 'linha' : 'linhas' }}
                                        @endif
                                    </div>
                                </td>
                                <td class="px-3 py-3 align-top" data-label="Tipo">
                                    <span class="inline-block px-2 py-0.5 rounded text-sm font-semibold text-white whitespace-nowrap"
                                          style="background-color: {{ $meta['cor'] }};"
                                          title="{{ $meta['titulo'] }}">{{ $meta['label'] }}</span>
                                </td>
                                <td class="px-3 py-3 align-top text-gray-600 font-mono text-sm" data-label="Processo">{{ $c->numero_processo ?: '—' }}</td>
                                <td class="px-3 py-3 align-top text-gray-700" data-label="Cliente">{{ $c->cliente_nome ?: '—' }}</td>
                                <td class="px-3 py-3 align-top text-gray-600 whitespace-nowrap" data-label="Atualizado">
                                    <span title="{{ $data->format('d/m/Y H:i') }}">{{ $data->format('d/m/Y') }}</span>
                                    <span class="block text-sm text-gray-500">{{ $relativo($data) }}</span>
                                </td>
                                <td class="px-4 py-3 align-top text-right">
                                    <div class="calc-acoes">
                                    <a href="{{ $url }}" data-link class="calc-abrir" aria-label="Abrir {{ $c->titulo }}">
                                        {{ $c->rascunho ? 'Continuar' : 'Abrir' }}
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
                                    </a>
                                    <form method="POST" action="{{ $url }}"
                                          data-excluir-calculo data-titulo="{{ $c->titulo }}"
                                          data-rascunho="{{ $c->rascunho ? '1' : '0' }}" data-tipo="{{ $meta['titulo'] }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="calc-excluir" aria-label="Excluir {{ $c->rascunho ? 'rascunho' : 'cálculo' }}: {{ $c->titulo }}">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M9 6V4h6v2M5 6l1 14h12l1-14M10 10v6M14 10v6"/></svg>
                                            Excluir
                                        </button>
                                    </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($calculos->hasPages())
                <div class="px-4 py-3 border-t border-gray-200">
                    {{ $calculos->links() }}
                </div>
            @endif
        @endif
    </section>
</div>
</div>

@include('autenticado.partials.modal-novo-calculo')

<x-modal-painel id="modal-excluir-calculo" titulo="Excluir cálculo?" largura="30rem"
    fechar="window.fecharExclusaoCalculo()" :fundo="false" aria-describedby="calculo-excluir-aviso">
    <style>
        #modal-excluir-calculo .ce-intro { display:flex; gap:12px; align-items:flex-start; margin-bottom:20px; }
        #modal-excluir-calculo .ce-icone { display:flex; align-items:center; justify-content:center; flex:0 0 44px; height:44px; border-radius:12px; background-color:#fee2e2; color:#b91c1c; }
        #modal-excluir-calculo .ce-registro { padding:16px; border:1px solid var(--ui-border); border-radius:8px; background:var(--ui-surface-muted); overflow-wrap:anywhere; }
        #modal-excluir-calculo .ce-acoes { display:flex; justify-content:flex-end; gap:12px; }
        #modal-excluir-calculo .ce-botao { min-height:44px; border-radius:6px; padding:10px 18px; font-size:14px; font-weight:600; cursor:pointer; }
        #modal-excluir-calculo .ce-cancelar { border:1px solid var(--ui-border-strong); background:var(--ui-surface); color:var(--ui-text); }
        #modal-excluir-calculo .ce-confirmar { border:1px solid #b91c1c; background-color:#b91c1c; color:#fff; }
        #modal-excluir-calculo .ce-botao:focus-visible { outline:3px solid var(--ui-focus); outline-offset:3px; }
        #modal-excluir-calculo .ce-botao:disabled { opacity:.65; cursor:wait; }
        @media(max-width:639px) { #modal-excluir-calculo .ce-acoes { flex-direction:column-reverse; } #modal-excluir-calculo .ce-botao { width:100%; } }
    </style>
    <div class="ce-intro">
        <span class="ce-icone" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M9 6V4h6v2M5 6l1 14h12l1-14M10 10v6M14 10v6"/></svg></span>
        <div>
            <p data-excluir-descricao class="text-base font-semibold text-gray-900">Este cálculo será removido da sua conta.</p>
            <p id="calculo-excluir-aviso" class="text-sm text-gray-600 mt-1">Esta ação é definitiva e não pode ser desfeita.</p>
        </div>
    </div>
    <div class="ce-registro">
        <p data-excluir-tipo class="text-sm text-gray-500"></p>
        <p data-excluir-nome class="text-base font-semibold text-gray-900 mt-1"></p>
    </div>
    <x-slot:rodape>
        <div class="ce-acoes">
            <button type="button" data-excluir-cancelar class="ce-botao ce-cancelar">Cancelar</button>
            <button type="button" data-excluir-confirmar class="ce-botao ce-confirmar">Excluir cálculo</button>
        </div>
    </x-slot:rodape>
</x-modal-painel>
<script src="/js/calculos-lista.js?v={{ filemtime(public_path('js/calculos-lista.js')) }}" data-spa-init="initCalculosLista"></script>
