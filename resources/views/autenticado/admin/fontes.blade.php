{{--
    Admin — Fontes: catálogo comercial e saúde operacional da MESMA linha.

    Fusão de `/app/admin/fontes` (preço/publicação) com `/app/admin/integracoes` (status/breaker/
    limiares). A linha responde de uma vez a pergunta do operador: "esta consulta está vendável
    agora, por quanto, e quem decidiu isso?".

    Redesenho de 2026-09-24: com ~180 fontes a tela era uma parede de `<details>` com até 8 badges
    cheios por linha e nenhum jeito de achar uma fonte a não ser Ctrl+F. Agora:
      - o Panorama É o filtro (clicar no número mostra as fontes daquele número);
      - barra fixa com busca por nome/chave e família;
      - a linha fechada é uma grade de 3 colunas (fonte · venda · origem) — cor só no ponto de
        status e nos alertas; o resto é texto;
      - a edição abre em duas colunas (comercial × disponibilidade) e a linha salva reabre sozinha
        depois do redirect, em vez de devolver o operador ao topo da lista.
    CSS local com tokens `--ui-*` (tema escuro incluso) e sem utility nova: classe Tailwind inédita
    não sai no CSS servido sem `npm run build`.
--}}
@php
    use App\Models\IntegracaoStatus;
    use App\Support\Dinheiro;

    // Cada tile é um filtro; `filtro` casa com os tokens de `data-flags` da linha.
    $tiles = [
        ['filtro' => 'todas', 'rotulo' => 'Fontes', 'valor' => $resumo['total'], 'nota' => 'catálogo + plataforma', 'tom' => null],
        ['filtro' => 'publicada', 'rotulo' => 'Publicadas', 'valor' => $resumo['no_catalogo'], 'nota' => 'à venda no seletor', 'tom' => null],
        ['filtro' => 'problema', 'rotulo' => 'Com problema', 'valor' => $resumo['problemas'], 'nota' => 'origem instável ou fora', 'tom' => $resumo['problemas'] > 0 ? 'red' : null],
        ['filtro' => 'vendendo-fora', 'rotulo' => 'Publicadas e fora', 'valor' => $resumo['vendendo_fora_do_ar'], 'nota' => 'no catálogo, mas bloqueadas', 'tom' => $resumo['vendendo_fora_do_ar'] > 0 ? 'amber' : null],
        ['filtro' => 'sem-saude', 'rotulo' => 'Sem medição', 'valor' => $resumo['sem_saude'], 'nota' => 'invisíveis ao breaker', 'tom' => $resumo['sem_saude'] > 0 ? 'amber' : null],
        ['filtro' => 'auto', 'rotulo' => 'Sob automático', 'valor' => $resumo['automaticas'], 'nota' => $resumo['fixadas'].' fixada(s) pelo admin', 'tom' => null],
    ];
@endphp

<style>
    .af { --af-gap: .75rem; color: var(--ui-text); }
    .af-cabecalho h1 { font-size: 1.375rem; font-weight: 700; line-height: 1.2; }
    .af-cabecalho p { color: var(--ui-text-muted); font-size: .875rem; margin-top: .25rem; max-width: 60rem; }

    .af-aviso-topo { background: var(--ui-surface); border: 1px solid var(--ui-border); border-left-width: 4px; border-radius: .375rem; padding: .625rem .875rem; font-size: .875rem; margin-bottom: .75rem; }

    /* Panorama = filtros */
    .af-tiles { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; margin-bottom: .75rem; }
    @media (min-width: 768px) { .af-tiles { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (min-width: 1200px) { .af-tiles { grid-template-columns: repeat(6, minmax(0, 1fr)); } }
    .af-tile { text-align: left; background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: .5rem; padding: .625rem .75rem; cursor: pointer; transition: border-color .12s, box-shadow .12s; min-width: 0; }
    .af-tile:hover { border-color: var(--ui-border-strong); }
    .af-tile:focus-visible { outline: 2px solid var(--ui-focus); outline-offset: 2px; }
    .af-tile[aria-pressed="true"] { border-color: var(--ui-action); box-shadow: inset 0 0 0 1px var(--ui-action); background: var(--ui-tint-action-bg); }
    .af-tile__rotulo { font-size: .8125rem; font-weight: 600; color: var(--ui-text-muted); }
    .af-tile__valor { font-size: 1.5rem; font-weight: 700; line-height: 1.15; font-variant-numeric: tabular-nums; }
    .af-tile__nota { font-size: .75rem; color: var(--ui-text-muted); line-height: 1.3; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .af-tile--red .af-tile__valor { color: var(--ui-tint-red-text); }
    .af-tile--amber .af-tile__valor { color: var(--ui-tint-amber-text); }

    /* Barra de busca fixa */
    /* Fixa só do md para cima, logo abaixo da `.topbar` (56px + borda). No celular a barra tem três
       linhas: presa ao topo, comeria um terço da tela. */
    .af-barra { z-index: 20; display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; padding: .5rem 0; margin-bottom: .5rem; background: var(--ui-canvas); }
    @media (min-width: 768px) { .af-barra { position: sticky; top: 57px; } }
    .af-busca { position: relative; flex: 1 1 16rem; min-width: 0; }
    .af-busca svg { position: absolute; left: .625rem; top: 50%; transform: translateY(-50%); width: 1rem; height: 1rem; color: var(--ui-text-faint); pointer-events: none; }
    .af-input, .af-select { height: 2.5rem; border: 1px solid var(--ui-border); border-radius: .375rem; background: var(--ui-surface); color: var(--ui-text); font-size: .875rem; padding: 0 .625rem; width: 100%; min-width: 0; }
    .af-input:focus, .af-select:focus { outline: 2px solid var(--ui-focus); outline-offset: -1px; border-color: var(--ui-action); }
    .af-busca .af-input { padding-left: 2rem; }
    .af-barra__familia { flex: 0 1 15rem; min-width: 10rem; }
    .af-barra__info { display: flex; align-items: center; gap: .5rem; font-size: .8125rem; color: var(--ui-text-muted); white-space: nowrap; }
    .af-link { background: none; border: 0; padding: 0; color: var(--ui-action); font-weight: 600; font-size: .8125rem; cursor: pointer; }
    .af-link:hover { text-decoration: underline; }
    @media (max-width: 639px) { .af-barra__familia { flex: 1 1 100%; } .af-barra__info { width: 100%; justify-content: space-between; } }

    /* Família */
    .af-familia { background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: .5rem; margin-bottom: .625rem; overflow: hidden; }
    .af-familia > summary { list-style: none; cursor: pointer; user-select: none; display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .625rem .875rem; }
    .af-familia > summary::-webkit-details-marker { display: none; }
    .af-familia > summary:hover { background: var(--ui-surface-muted); }
    .af-familia[open] > summary { border-bottom: 1px solid var(--ui-border-soft); background: var(--ui-surface-muted); }
    .af-familia__titulo { display: flex; align-items: center; gap: .5rem; min-width: 0; font-weight: 600; font-size: .9375rem; }
    .af-familia__titulo span:last-child { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .af-familia__conta { font-size: .8125rem; color: var(--ui-text-muted); white-space: nowrap; display: flex; align-items: center; gap: .5rem; }
    .af-familia__conta strong { color: var(--ui-tint-amber-text); }
    .af-chevron { width: 1rem; height: 1rem; color: var(--ui-text-faint); transition: transform .15s; flex-shrink: 0; }
    details[open] > summary .af-chevron { transform: rotate(180deg); }

    .af-cab-colunas { display: none; }
    @media (min-width: 900px) {
        .af-cab-colunas { display: grid; grid-template-columns: minmax(0, 1fr) 12rem 14rem 1rem; gap: 1rem; padding: .375rem .875rem .375rem 1.875rem; font-size: .75rem; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; color: var(--ui-text-faint); border-bottom: 1px solid var(--ui-border-soft); }
    }

    .af-ponto { width: .625rem; height: .625rem; border-radius: 999px; flex-shrink: 0; display: inline-block; }

    /* Linha da fonte */
    .af-fonte { border-top: 1px solid var(--ui-border-soft); }
    .af-fonte:first-of-type { border-top: 0; }
    .af-fonte > summary { list-style: none; cursor: pointer; padding: .625rem .875rem; display: grid; grid-template-columns: .625rem minmax(0, 1fr) 1rem; gap: .25rem .625rem; align-items: start; }
    .af-fonte > summary::-webkit-details-marker { display: none; }
    .af-fonte > summary:hover { background: var(--ui-surface-muted); }
    .af-fonte > summary:focus-visible { outline: 2px solid var(--ui-focus); outline-offset: -2px; }
    .af-fonte[open] > summary { background: var(--ui-surface-muted); }
    .af-fonte--problema > summary { box-shadow: inset 3px 0 0 var(--ui-tint-amber-text); }
    .af-fonte > summary .af-ponto { margin-top: .375rem; }
    .af-fonte__corpo { display: flex; flex-direction: column; gap: .3rem; min-width: 0; }
    .af-fonte__nome { font-weight: 600; font-size: .9375rem; line-height: 1.3; }
    .af-fonte__chave { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .75rem; color: var(--ui-text-muted); word-break: break-all; }
    .af-col { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem .5rem; font-size: .8125rem; min-width: 0; }
    .af-col__rot { display: inline; color: var(--ui-text-faint); font-size: .75rem; font-weight: 600; }
    .af-preco { font-weight: 700; font-variant-numeric: tabular-nums; }
    .af-sub { color: var(--ui-text-muted); }
    .af-flags { display: flex; flex-wrap: wrap; gap: .25rem; }
    .af-flag { display: inline-flex; align-items: center; font-size: .75rem; font-weight: 600; line-height: 1.2; padding: .125rem .4rem; border-radius: .25rem; border: 1px solid var(--ui-border); color: var(--ui-text-soft); background: var(--ui-surface); white-space: nowrap; }
    .af-flag--amber { border-color: var(--ui-tint-amber-border); background: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text); }
    .af-flag--red { border-color: var(--ui-tint-red-border); background: var(--ui-tint-red-bg); color: var(--ui-tint-red-text); }
    .af-flag--blue { border-color: var(--ui-tint-action-border); background: var(--ui-tint-action-bg); color: var(--ui-tint-action-text); }
    .af-flag--cinza { background: var(--ui-surface-strong); border-color: var(--ui-surface-strong); }
    .af-fonte > summary .af-chevron { margin-top: .2rem; }

    @media (min-width: 900px) {
        .af-fonte > summary { grid-template-columns: .625rem minmax(0, 1fr) 1rem; }
        .af-fonte__corpo { display: grid; grid-template-columns: minmax(0, 1fr) 12rem 14rem; gap: 1rem; align-items: start; }
        .af-col__rot { display: none; }
        .af-col--venda, .af-col--origem { flex-direction: column; align-items: flex-start; gap: .125rem; }
    }

    /* Edição */
    .af-edicao { border-top: 1px solid var(--ui-border-soft); background: var(--ui-surface); }
    .af-alerta { padding: .625rem .875rem; font-size: .875rem; background: var(--ui-tint-amber-bg); color: var(--ui-text); border-bottom: 1px solid var(--ui-tint-amber-border); }
    .af-alerta strong { font-weight: 600; }
    .af-form { padding: .875rem; display: flex; flex-direction: column; gap: .875rem; }
    .af-colunas { display: grid; grid-template-columns: minmax(0, 1fr); gap: .875rem; }
    @media (min-width: 1024px) { .af-colunas--duas { grid-template-columns: minmax(0, 1fr) minmax(0, 1.35fr); } }
    .af-bloco { border: 1px solid var(--ui-border-soft); border-radius: .5rem; padding: .75rem; display: flex; flex-direction: column; gap: .75rem; min-width: 0; }
    .af-bloco--mudo { background: var(--ui-surface-muted); }
    .af-bloco h3 { font-size: .9375rem; font-weight: 600; }
    .af-bloco h3 small { display: block; font-size: .8125rem; font-weight: 400; color: var(--ui-text-muted); margin-top: .125rem; }
    .af-campos { display: grid; grid-template-columns: minmax(0, 1fr); gap: .75rem; }
    @media (min-width: 640px) { .af-campos--2 { grid-template-columns: repeat(2, minmax(0, 1fr)); } .af-campos--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    .af-campo { display: flex; flex-direction: column; gap: .25rem; min-width: 0; }
    .af-campo--largo { grid-column: 1 / -1; }
    .af-campo > span { font-size: .8125rem; font-weight: 600; color: var(--ui-text-soft); }
    .af-ajuda { font-size: .8125rem; color: var(--ui-text-muted); line-height: 1.45; }
    .af-input--num { text-align: right; font-variant-numeric: tabular-nums; }

    .af-switch { display: flex; align-items: center; gap: .625rem; cursor: pointer; font-size: .875rem; min-height: 2.5rem; }
    .af-switch input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .af-switch__trilho { width: 2.25rem; height: 1.25rem; border-radius: 999px; background: var(--ui-border-strong); position: relative; flex-shrink: 0; transition: background .15s; }
    .af-switch__trilho::after { content: ""; position: absolute; top: .125rem; left: .125rem; width: 1rem; height: 1rem; border-radius: 999px; background: #fff; transition: transform .15s; box-shadow: 0 1px 2px rgba(0,0,0,.25); }
    .af-switch input:checked + .af-switch__trilho { background: var(--ui-action-solido); }
    .af-switch input:checked + .af-switch__trilho::after { transform: translateX(1rem); }
    .af-switch input:focus-visible + .af-switch__trilho { outline: 2px solid var(--ui-focus); outline-offset: 2px; }

    .af-sub-det { border: 1px solid var(--ui-border-soft); border-radius: .375rem; }
    .af-sub-det > summary { list-style: none; cursor: pointer; padding: .5rem .75rem; display: flex; align-items: center; justify-content: space-between; gap: .5rem; font-size: .875rem; }
    .af-sub-det > summary::-webkit-details-marker { display: none; }
    .af-sub-det > summary:hover { background: var(--ui-surface-muted); }
    .af-sub-det__corpo { padding: .75rem; border-top: 1px solid var(--ui-border-soft); display: flex; flex-direction: column; gap: .625rem; }

    .af-acoes { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; padding-top: .75rem; border-top: 1px solid var(--ui-border-soft); }
    .af-btn { height: 2.5rem; padding: 0 1.125rem; border-radius: .375rem; font-size: .875rem; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; }
    .af-btn--primario { background: var(--ui-action-solido); color: #fff; border: 1px solid var(--ui-action-solido); }
    .af-btn--primario:hover { opacity: .9; }
    .af-btn--sec { background: var(--ui-surface); color: var(--ui-text-soft); border: 1px solid var(--ui-border); }
    .af-btn--sec:hover { background: var(--ui-surface-muted); }
    .af-btn:focus-visible { outline: 2px solid var(--ui-focus); outline-offset: 2px; }
    @media (max-width: 639px) { .af-acoes .af-btn { flex: 1 1 100%; } .af-acoes .af-ajuda { width: 100%; } }

    .af-trilha { width: 100%; font-size: .8125rem; border-collapse: collapse; }
    .af-trilha th { text-align: left; font-weight: 600; color: var(--ui-text-muted); padding: .25rem .75rem .25rem 0; }
    .af-trilha td { padding: .3rem .75rem .3rem 0; border-top: 1px solid var(--ui-border-soft); vertical-align: top; }
    .af-trilha .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
    .af-rolagem { overflow-x: auto; }

    .af-vazio { text-align: center; padding: 2.5rem 1rem; color: var(--ui-text-muted); font-size: .875rem; background: var(--ui-surface); border: 1px dashed var(--ui-border); border-radius: .5rem; }
    .af [hidden] { display: none !important; }
</style>

<div class="min-h-screen bg-gray-100">
    <div class="admin-page af w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8" data-admin-fontes>

        <div class="af-cabecalho mb-4 sm:mb-5">
            <h1>Admin — Fontes</h1>
            <p>
                Preço, publicação e saúde de cada consulta no mesmo lugar. O breaker fecha a fonte sozinho quando a
                origem cai; aqui você vê a evidência, força o estado, calibra os limiares e ajusta o preço.
            </p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'fontes'])

        @if(session('status') || session('ok'))
            <div class="af-aviso-topo" role="status" style="border-left-color:var(--ui-tint-green-text)">{{ session('status') ?? session('ok') }}</div>
        @endif

        @if($errors->any())
            <div class="af-aviso-topo" role="alert" style="border-left-color:var(--ui-tint-red-text)">{{ $errors->first() }}</div>
        @endif

        @if(! $saudeAtiva)
            <div class="af-aviso-topo" style="border-left-color:#b45309">
                <strong>Detecção automática DESLIGADA</strong> (CONSULTAS_SAUDE_ATIVO): o breaker não fecha nem reabre fonte nenhuma sozinho.
            </div>
        @endif

        <div class="af-tiles" role="group" aria-label="Panorama — clique para filtrar">
            @foreach($tiles as $t)
                <button type="button" class="af-tile {{ $t['tom'] ? 'af-tile--'.$t['tom'] : '' }}"
                        data-filtro="{{ $t['filtro'] }}" aria-pressed="{{ $t['filtro'] === 'todas' ? 'true' : 'false' }}">
                    <div class="af-tile__rotulo">{{ $t['rotulo'] }}</div>
                    <div class="af-tile__valor">{{ $t['valor'] }}</div>
                    <div class="af-tile__nota" title="{{ $t['nota'] }}">{{ $t['nota'] }}</div>
                </button>
            @endforeach
        </div>

        <div class="af-barra">
            <label class="af-busca">
                <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.45 4.39l3.08 3.08a.75.75 0 11-1.06 1.06l-3.08-3.08A7 7 0 012 9z" clip-rule="evenodd"/></svg>
                <input type="search" class="af-input" data-busca placeholder="Buscar por nome ou chave…" aria-label="Buscar fonte" autocomplete="off">
            </label>
            <select class="af-select af-barra__familia" data-familia aria-label="Filtrar por família">
                <option value="">Todas as famílias</option>
                @foreach($grupos as $i => $grupo)
                    <option value="{{ $i }}">{{ $grupo['titulo'] }} ({{ $grupo['total'] }})</option>
                @endforeach
            </select>
            <div class="af-barra__info">
                <span data-contador aria-live="polite">{{ $resumo['total'] }} fontes</span>
                <span style="display:inline-flex;gap:.875rem">
                    <button type="button" class="af-link" data-limpar hidden>Limpar filtros</button>
                    <button type="button" class="af-link" data-alternar-tudo>Expandir famílias</button>
                </span>
            </div>
        </div>

        <div class="af-vazio" data-vazio hidden>Nenhuma fonte com esse filtro.</div>

        @foreach($grupos as $i => $grupo)
            {{-- Família sem problema nasce FECHADA: com ~180 fontes, tudo aberto é uma parede. --}}
            <details class="af-familia" data-grupo="{{ $i }}" @if($grupo['problemas'] > 0) open @endif>
                <summary>
                    <span class="af-familia__titulo">
                        <span class="af-ponto" style="background-color:{{ $grupo['problemas'] > 0 ? '#b45309' : '#047857' }}"></span>
                        <span>{{ $grupo['titulo'] }}</span>
                    </span>
                    <span class="af-familia__conta">
                        <span data-grupo-filtrado hidden></span>
                        <span data-grupo-conta>
                            @if($grupo['problemas'] > 0)
                                <strong>{{ $grupo['problemas'] }} com problema</strong> de {{ $grupo['total'] }}
                            @else
                                {{ $grupo['total'] }} em ordem
                            @endif
                        </span>
                        <svg class="af-chevron" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                    </span>
                </summary>

                <div class="af-cab-colunas" aria-hidden="true">
                    <span>Fonte</span><span>Venda</span><span>Origem</span><span></span>
                </div>

                @foreach($grupo['fontes'] as $f)
                    @php
                        $s = $f['status'];
                        $temLimiares = $s !== null && filled($s->limiares);

                        // Tokens do filtro — o JS só casa strings, a regra fica aqui.
                        $flags = array_keys(array_filter([
                            // Mesmo critério do tile (`resumo.problemas`): origem não operacional. "Sem medição" tem tile próprio.
                            'problema' => $s !== null && $s->status !== IntegracaoStatus::STATUS_OPERACIONAL,
                            'publicada' => $f['no_catalogo_comercial'] && $f['publicada'],
                            'vendendo-fora' => $f['vendendo_fora_do_ar'],
                            'sem-saude' => $f['sem_saude'] && $f['no_catalogo_comercial'],
                            'auto' => $s !== null && $s->origem === IntegracaoStatus::ORIGEM_AUTO,
                        ]));

                        // UM aviso, não dois: o banner de diagnóstico e o "Por quê" do breaker
                        // dividem o mesmo bloco.
                        $aviso = null;
                        if ($f['pausada']) {
                            $aviso = ['Pausada pelo ambiente.', 'A chave está em CONSULTAS_FONTES_PAUSADAS: a consulta não roda nem cobra. Para reabrir, tire a chave do .env e recrie os containers.'];
                        } elseif ($f['vendendo_fora_do_ar']) {
                            // Não é venda quebrada: `FonteRegistry::indisponivel` barra a execução e
                            // o alvo recebe INDISPONÍVEL sem cobrança.
                            $aviso = ['No catálogo, mas a origem está fora.', 'A consulta aparece bloqueada para o usuário: não roda nem cobra. Reabra a fonte ou tire do catálogo.'];
                        } elseif ($f['sem_saude'] && $f['no_catalogo_comercial']) {
                            $aviso = ['Sem medição de saúde.', 'Esta fonte não tem linha em integracao_statuses: o breaker não a enxerga, e se a origem cair ela continua à venda até alguém perceber.'];
                        }
                        // Some na pausa por env, onde só repetiria a primeira frase.
                        $evidencia = ! $f['pausada'] ? $s?->motivo_auto : null;

                        // Sem campo editável não há o que salvar: um botão que só recarrega a página
                        // faz o operador duvidar se a ação funcionou.
                        $temEdicao = $f['no_catalogo_comercial'] || $s !== null;
                        $podeAutomatizar = $s !== null && ! $f['pausada'] && ($s->origem !== IntegracaoStatus::ORIGEM_AUTO || $s->fixado());
                        $temSaudeEditavel = $s !== null && ! $f['pausada'];
                    @endphp
                    <details class="af-fonte {{ $f['tem_problema'] ? 'af-fonte--problema' : '' }}"
                             id="fonte-{{ $f['chave'] }}"
                             data-fonte="{{ $f['chave'] }}"
                             data-busca-texto="{{ mb_strtolower($f['nome'].' '.$f['chave']) }}"
                             data-flags="{{ implode(' ', $flags) }}"
                             @if($f['tem_problema']) data-abre-sozinha open @endif>
                        {{-- Fechada tem de dizer se vende, por quanto, e se a origem responde —
                             abrir só para EDITAR. --}}
                        <summary>
                            <span class="af-ponto" style="background-color:{{ $s?->cor_hex ?? '#b45309' }}"
                                  title="{{ $s?->label ?? 'Sem medição' }}"></span>
                            <span class="af-fonte__corpo">
                                <span class="min-w-0">
                                    <span class="af-fonte__nome block">{{ $f['nome'] }}</span>
                                    <span class="af-fonte__chave block">{{ $f['chave'] }}</span>
                                </span>

                                <span class="af-col af-col--venda">
                                    <span class="af-col__rot">Venda:</span>
                                    @if($f['no_catalogo_comercial'])
                                        <span>
                                            <span class="af-preco">{{ Dinheiro::brl($f['preco']) }}</span>
                                            <span class="af-sub">· {{ $f['publicada'] ? 'No catálogo' : 'Fora do catálogo' }}</span>
                                        </span>
                                        @if($f['tem_override'])
                                            <span class="af-flag af-flag--amber">Preço customizado</span>
                                        @endif
                                    @else
                                        <span class="af-sub">Só monitorada</span>
                                    @endif
                                </span>

                                <span class="af-col af-col--origem">
                                    <span class="af-col__rot">Origem:</span>
                                    @if($s !== null)
                                        <span><span class="font-semibold" style="color:{{ $s->cor_hex }}">{{ $s->label }}</span>
                                            <span class="af-sub">· {{ $s->origem_label }}</span></span>
                                    @else
                                        <span class="af-flag af-flag--amber">Sem medição</span>
                                    @endif
                                    @if(($s !== null && ($s->fixado() || $temLimiares)) || (! $f['pronta'] && ! $f['pausada']))
                                        <span class="af-flags">
                                            @if($s?->fixado())
                                                <span class="af-flag af-flag--blue">Fixado até {{ $s->fixado_ate->format('d/m H:i') }}</span>
                                            @endif
                                            @if($temLimiares)
                                                <span class="af-flag af-flag--amber">Limiares próprios</span>
                                            @endif
                                            {{-- A pausa por env já aparece como procedência ("Pausada por
                                                 configuração"). Sobra o caso que nenhum outro sinal conta:
                                                 a origem responde, mas a fonte não está pronta. --}}
                                            @if(! $f['pronta'] && ! $f['pausada'])
                                                <span class="af-flag af-flag--cinza">Não vendável (em manutenção)</span>
                                            @endif
                                        </span>
                                    @endif
                                </span>
                            </span>
                            <svg class="af-chevron" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                        </summary>

                        <div class="af-edicao">
                            @if($aviso || $evidencia)
                                <div class="af-alerta">
                                    @if($aviso)
                                        <strong>{{ $aviso[0] }}</strong> {{ $aviso[1] }}
                                    @endif
                                    @if($evidencia)
                                        <span class="{{ $aviso ? 'block mt-1' : '' }}">
                                            <strong>Por quê:</strong> {{ $evidencia }}
                                            @if($s->detectado_em)<span class="af-sub">— detectado {{ $s->detectado_em->format('d/m/Y H:i') }}</span>@endif
                                        </span>
                                    @endif
                                </div>
                            @endif

                            {{-- UM form por fonte, DUAS decisões rotuladas: o que vendemos (comercial)
                                 × se a origem responde (disponibilidade). HTML não permite form
                                 aninhado, então "devolver ao automático" é um segundo submit
                                 (name=acao) em vez de um form próprio. --}}
                            <form method="POST" action="{{ route('app.admin.fontes.salvar', $f['chave']) }}" class="af-form" data-form-fonte>
                                @csrf

                                <div class="af-colunas {{ $s !== null ? 'af-colunas--duas' : '' }}">
                                    @if($f['no_catalogo_comercial'] || $s !== null)
                                        <div class="flex flex-col gap-3 min-w-0">
                                            @if($f['no_catalogo_comercial'])
                                                <section class="af-bloco">
                                                    <h3>O que vendemos
                                                        <small>Aceita {{ $f['tipos_planejados_label'] }}.
                                                            @if($f['requer_autenticacao'])Exige GOV.BR, certificado A1 ou conta externa. @endif
                                                            @if(! $f['registrada'])Classe Laravel ainda não registrada — não é executável. @endif
                                                        </small>
                                                    </h3>
                                                    <div class="af-campos af-campos--2">
                                                        <label class="af-campo">
                                                            <span>Preço (R$)</span>
                                                            <input type="number" step="0.01" min="0" max="9999.99" name="preco" inputmode="decimal"
                                                                   value="{{ $f['tem_override'] ? number_format($f['preco'], 2, '.', '') : '' }}"
                                                                   placeholder="{{ number_format($f['preco'], 2, '.', '') }} (padrão)"
                                                                   class="af-input af-input--num">
                                                        </label>
                                                        <label class="af-switch">
                                                            <input type="checkbox" name="ativo" value="1" @checked($f['publicada'])>
                                                            <span class="af-switch__trilho" aria-hidden="true"></span>
                                                            <span>Aparece no catálogo do usuário</span>
                                                        </label>
                                                    </div>
                                                    <p class="af-ajuda">Preço vazio usa o padrão do sistema.</p>
                                                </section>
                                            @endif

                                            <section class="af-bloco">
                                                <h3>Previsão para o usuário
                                                    <small>Aparece em /app/status só enquanto a data for hoje ou futura.</small>
                                                </h3>
                                                <label class="af-campo">
                                                    <span>Disponível a partir de</span>
                                                    <input name="previsao_disponibilidade_em" type="date"
                                                           value="{{ $s?->previsao_disponibilidade_em?->format('Y-m-d') }}"
                                                           class="af-input" style="max-width:14rem">
                                                </label>
                                                <p class="af-ajuda">Vazio ou vencido: nenhum prazo é exibido ao usuário.</p>
                                            </section>
                                        </div>
                                    @endif

                                    @if($s !== null && $f['pausada'])
                                        {{-- Pausa por env é overlay em MEMÓRIA. Campos editáveis faziam o
                                             "Salvar" gravar `fora` como decisão MANUAL — e linha fechada à
                                             mão nunca é reaberta pelo automático. Read-only é a única
                                             leitura honesta deste estado. --}}
                                        <section class="af-bloco af-bloco--mudo">
                                            <h3>Disponibilidade — definida pelo ambiente</h3>
                                            <p class="af-ajuda">
                                                Enquanto <span class="font-mono">{{ $f['chave'] }}</span> estiver na lista, o status vem da
                                                configuração: nem você nem o breaker mudam isso por aqui. Preço e publicação seguem editáveis.
                                            </p>
                                        </section>
                                    @elseif($s !== null)
                                        <section class="af-bloco">
                                            <h3>A origem responde?
                                                <small>Salvar marca a decisão como sua: o automático deixa de reabrir esta fonte sozinho.</small>
                                            </h3>
                                            <div class="af-campos af-campos--2">
                                                <label class="af-campo">
                                                    <span>Status</span>
                                                    <select name="status" aria-label="Status de {{ $f['nome'] }}" class="af-select">
                                                        @foreach($statusesValidos as $sv)
                                                            <option value="{{ $sv }}" @selected($s->status === $sv)>{{ $statusLabels[$sv] ?? $sv }}</option>
                                                        @endforeach
                                                    </select>
                                                </label>
                                                <label class="af-campo">
                                                    <span>Congelar por (min)</span>
                                                    <input name="fixar_minutos" type="number" min="0" max="10080" inputmode="numeric"
                                                           value="{{ $s->fixado() ? (int) now()->diffInMinutes($s->fixado_ate) : '' }}"
                                                           placeholder="vazio = não congela" class="af-input af-input--num">
                                                </label>
                                                <label class="af-campo af-campo--largo">
                                                    <span>Mensagem ao usuário</span>
                                                    <input name="mensagem" maxlength="500" value="{{ $s->mensagem }}" placeholder="Opcional" class="af-input">
                                                </label>
                                            </div>
                                            <p class="af-ajuda">Congelar impede o automático de mexer nela, em qualquer direção, pelo tempo informado.</p>

                                            <details class="af-sub-det">
                                                <summary>
                                                    <span><span class="font-semibold">Limiares desta fonte</span>
                                                        <span class="af-sub">— {{ $temLimiares ? 'calibrada à parte' : 'usando os globais' }}</span></span>
                                                    <svg class="af-chevron" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                                                </summary>
                                                <div class="af-sub-det__corpo">
                                                    <p class="af-ajuda">Vazio usa o valor global. Serve para origem sabidamente instável, sem afrouxar o catálogo inteiro.</p>
                                                    <div class="af-campos af-campos--3">
                                                        @foreach($limiaresEditaveis as $chaveLimiar)
                                                            <label class="af-campo">
                                                                <span>{{ $rotuloLimiar[$chaveLimiar] ?? $chaveLimiar }}</span>
                                                                <input name="limiares[{{ $chaveLimiar }}]" type="number" min="0" max="86400" inputmode="numeric"
                                                                       value="{{ data_get($s->limiares, $chaveLimiar) }}"
                                                                       placeholder="global: {{ $limiaresGlobais[$chaveLimiar] }}"
                                                                       class="af-input af-input--num">
                                                            </label>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </details>
                                        </section>
                                    @endif
                                </div>

                                @if($temEdicao || $podeAutomatizar)
                                    <div class="af-acoes">
                                        @if($temEdicao)
                                            <button type="submit" name="acao" value="salvar" class="af-btn af-btn--primario">Salvar alterações</button>
                                        @endif
                                        {{-- Escondido na pausa por env: o botão não desfaz a pausa, e
                                             oferecê-lo prometia uma ação que o servidor recusa. --}}
                                        @if($podeAutomatizar)
                                            <button type="submit" name="acao" value="automatizar" class="af-btn af-btn--sec">Devolver ao controle automático</button>
                                            <span class="af-ajuda">reabre, solta o congelamento e zera os votos acumulados</span>
                                        @endif
                                    </div>
                                @endif

                                @if($f['falhas']->isNotEmpty() || $f['transicoes']->isNotEmpty())
                                    <details class="af-sub-det">
                                        <summary>
                                            <span><span class="font-semibold">Trilha (7 dias)</span>
                                                <span class="af-sub">— {{ $f['falhas']->count() }} falha(s), {{ $f['transicoes']->count() }} mudança(s) de status</span></span>
                                            <svg class="af-chevron" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                                        </summary>
                                        <div class="af-sub-det__corpo af-rolagem">
                                            @if($f['transicoes']->isNotEmpty())
                                                <div class="text-sm font-semibold">Mudanças de status</div>
                                                <table class="af-trilha">
                                                    <tbody>
                                                    @foreach($f['transicoes'] as $t)
                                                        <tr>
                                                            <td class="af-sub whitespace-nowrap">{{ $t->created_at?->format('d/m H:i') }}</td>
                                                            <td class="whitespace-nowrap">{{ $statusLabels[$t->status_de] ?? $t->status_de }} → <span class="font-semibold">{{ $statusLabels[$t->status_para] ?? $t->status_para }}</span></td>
                                                            <td class="af-sub" style="min-width:12rem">{{ $t->motivo }}</td>
                                                        </tr>
                                                    @endforeach
                                                    </tbody>
                                                </table>
                                            @endif

                                            @if($f['falhas']->isNotEmpty())
                                                <div class="text-sm font-semibold">Últimas falhas</div>
                                                <table class="af-trilha">
                                                    <thead>
                                                    <tr><th>Quando</th><th>Código</th><th>Faturada</th><th>Alvo</th></tr>
                                                    </thead>
                                                    <tbody>
                                                    @foreach($f['falhas'] as $ev)
                                                        <tr>
                                                            <td class="af-sub whitespace-nowrap">{{ $ev->created_at?->format('d/m H:i:s') }}</td>
                                                            <td class="mono">{{ $ev->codigo }}</td>
                                                            <td>
                                                                {{-- Faturada = a origem respondeu: não vota no breaker. --}}
                                                                <span class="af-flag {{ $ev->billable ? 'af-flag--amber' : 'af-flag--cinza' }}">
                                                                    {{ $ev->billable ? 'Sim — não vota' : 'Não — vota' }}
                                                                </span>
                                                            </td>
                                                            <td class="mono af-sub whitespace-nowrap">{{ $ev->alvo_mascarado }}</td>
                                                        </tr>
                                                    @endforeach
                                                    </tbody>
                                                </table>
                                            @endif
                                        </div>
                                    </details>
                                @endif
                            </form>
                        </div>
                    </details>
                @endforeach
            </details>
        @endforeach
    </div>
</div>

<script>
    // Busca + filtro client-side: as ~180 linhas já estão no DOM, então filtrar é só esconder.
    // Os listeners ficam presos ao próprio root — o SPA troca o #app e eles vão junto, sem vazar.
    (function () {
        const root = document.querySelector('[data-admin-fontes]');
        if (!root || root.dataset.ligado) return;
        root.dataset.ligado = '1';

        const CHAVE_ULTIMA = 'oficialdata.admin.fontes.ultima';
        const busca = root.querySelector('[data-busca]');
        const familia = root.querySelector('[data-familia]');
        const contador = root.querySelector('[data-contador]');
        const limpar = root.querySelector('[data-limpar]');
        const alternar = root.querySelector('[data-alternar-tudo]');
        const vazio = root.querySelector('[data-vazio]');
        const tiles = Array.from(root.querySelectorAll('[data-filtro]'));
        const grupos = Array.from(root.querySelectorAll('[data-grupo]'));
        const total = root.querySelectorAll('[data-fonte]').length;
        let filtro = 'todas';

        const normalizar = (s) => (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();

        function aplicar() {
            const termo = normalizar(busca.value);
            const fam = familia.value;
            const filtrando = termo !== '' || fam !== '' || filtro !== 'todas';
            let visiveis = 0;

            grupos.forEach(function (g) {
                const grupoOk = fam === '' || g.dataset.grupo === fam;
                let noGrupo = 0;
                g.querySelectorAll('[data-fonte]').forEach(function (linha) {
                    const ok = grupoOk
                        && (termo === '' || normalizar(linha.dataset.buscaTexto).includes(termo))
                        && (filtro === 'todas' || (' ' + linha.dataset.flags + ' ').includes(' ' + filtro + ' '));
                    linha.hidden = !ok;
                    if (ok) noGrupo++;
                });
                g.hidden = noGrupo === 0;
                const totalGrupo = g.querySelectorAll('[data-fonte]').length;
                const filtrado = g.querySelector('[data-grupo-filtrado]');
                filtrado.hidden = !filtrando;
                g.querySelector('[data-grupo-conta]').hidden = filtrando;
                filtrado.textContent = noGrupo + ' de ' + totalGrupo;
                // Filtrar abre a família: resultado escondido atrás de um clique não é resultado.
                if (filtrando && noGrupo > 0) g.open = true;
                visiveis += noGrupo;
            });

            contador.textContent = filtrando ? visiveis + ' de ' + total + ' fontes' : total + ' fontes';
            limpar.hidden = !filtrando;
            vazio.hidden = visiveis > 0;
            tiles.forEach((t) => t.setAttribute('aria-pressed', t.dataset.filtro === filtro ? 'true' : 'false'));
        }

        tiles.forEach(function (t) {
            t.addEventListener('click', function () {
                filtro = (filtro === t.dataset.filtro) ? 'todas' : t.dataset.filtro;
                aplicar();
            });
        });
        busca.addEventListener('input', aplicar);
        familia.addEventListener('change', aplicar);
        limpar.addEventListener('click', function () {
            busca.value = ''; familia.value = ''; filtro = 'todas';
            aplicar();
            busca.focus();
        });
        alternar.addEventListener('click', function () {
            const abrir = grupos.some((g) => !g.hidden && !g.open);
            grupos.forEach(function (g) { if (!g.hidden) g.open = abrir; });
            alternar.textContent = abrir ? 'Recolher famílias' : 'Expandir famílias';
        });

        // Salvar faz redirect para o índice e jogava o operador no topo de ~180 linhas. Guarda a
        // fonte do submit e reabre a linha dela no próximo carregamento.
        root.querySelectorAll('[data-form-fonte]').forEach(function (form) {
            form.addEventListener('submit', function () {
                try { sessionStorage.setItem(CHAVE_ULTIMA, form.closest('[data-fonte]').dataset.fonte); } catch (e) {}
            });
        });
        let ultima = null;
        try { ultima = sessionStorage.getItem(CHAVE_ULTIMA); sessionStorage.removeItem(CHAVE_ULTIMA); } catch (e) {}
        const alvo = ultima ? root.querySelector('[data-fonte="' + CSS.escape(ultima) + '"]') : null;
        if (alvo) {
            alvo.open = true;
            const g = alvo.closest('[data-grupo]');
            if (g) g.open = true;
            requestAnimationFrame(() => alvo.scrollIntoView({ block: 'start', behavior: 'instant' }));
        }

        aplicar();
    })();
</script>
