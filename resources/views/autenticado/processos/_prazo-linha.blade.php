@php
    /**
     * Linha de compromisso da agenda — usada nos grupos diários e em Eventos anteriores.
     *
     * Extraída porque os dois lugares mostram exatamente o mesmo item: duplicar a marcação faria
     * o selo de cobertura divergir entre eles, que é a informação que menos pode divergir.
     *
     * @var array<string,mixed> $item
     * @var \Illuminate\Support\Carbon $hoje
     * @var string $alerta
     */
    $passou = $item['data']->lt($hoje);
    $descoberto = ! ($item['monitorado'] ?? true);
    $semDono = ($item['parte'] ?? '') === 'Sem cliente vinculado';

    // Tudo que o filtro de texto varre, num atributo só: o JS compara contra ESTA string em vez
    // de sair lendo nós de texto da linha (que mudariam de forma a cada ajuste de marcação).
    $busca = mb_strtolower(trim(implode(' ', array_filter([
        $item['parte'] ?? null,
        $item['processo'] ?? null,
        $item['acao'] ?? $item['titulo'] ?? null,
        $item['classe'] ?? null,
        $item['detalhe'] ?? null,
    ]))));
@endphp

<li class="pz-linha" data-pz-item data-tipo="{{ $item['tipo'] }}"
    data-monitorado="{{ $descoberto ? '0' : '1' }}"
    data-data="{{ $item['data']->format('Y-m-d') }}" data-busca="{{ $busca }}">
    <div class="pz-linha-conteudo">
        <button type="button" class="pz-linha-selecao" data-pz-selecionar="{{ $item['uid'] }}" aria-expanded="false" aria-controls="pz-detalhes" aria-label="Ver detalhes: {{ $item['parte'] }}, {{ $item['data']->format('d/m') }}, {{ $item['acao'] ?? $item['titulo'] }}, CNJ {{ $item['processo'] }}"></button>
        <span class="pz-linha-data"><strong>{{ $item['data']->format('d/m') }}</strong><span>{{ $item['data']->locale('pt_BR')->isoFormat('ddd') }}</span></span>
        <span class="pz-tipo pz-tipo-{{ $item['tipo'] }}" style="background-color: {{ $item['tipo'] === 'prazo' ? '#fffbeb' : '#eef2ff' }}"><i aria-hidden="true"></i>{{ $item['tipo'] === 'prazo' ? 'Início de prazo' : 'Audiência' }}</span>
        <span class="pz-linha-cliente"><strong>{{ $item['parte'] ?? 'Sem cliente vinculado' }}</strong><span>{{ $item['classe'] }}</span></span>
        <span class="pz-linha-evento">
            <span>{{ $item['acao'] ?? $item['titulo'] }}</span>
            <span class="pz-cnj-acoes">
                <span class="pz-cnj">CNJ {{ $item['processo'] }}</span>
                <button type="button" class="pz-copiar pz-copiar-linha" data-copiar="{{ $item['processo'] }}" aria-label="Copiar número do processo" title="Copiar CNJ">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="8" y="8" width="12" height="13" rx="2"/><path d="M15 8V3H3v13h5"/></svg>
                </button>
            </span>
        </span>
        <span class="pz-seta" aria-hidden="true">›</span>
    </div>
</li>
