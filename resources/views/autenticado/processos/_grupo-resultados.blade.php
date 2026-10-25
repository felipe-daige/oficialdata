@php
    $pg = $paginacaoGrupo;
    $primeiro = $pg['total'] ? ($pg['page'] - 1) * $pg['per_page'] + 1 : 0;
    $ultimo = min($pg['page'] * $pg['per_page'], $pg['total']);
    // Faixas de recência do cliente (2026-10-25). Links `data-grupo-pagina`: o `processos.js` já
    // carrega no painel do grupo qualquer link com esse atributo.
    $resumoRecencia = $resumoRecencia ?? [];
    $faixaAtual = $recencia ?? '';
    $linkFaixa = fn (string $faixa) => route('app.processos.grupo', array_filter(
        array_merge($grupoFiltros ?? [], ['recencia' => $faixa]),
        fn ($v) => $v !== '' && $v !== null,
    ));
@endphp
<link rel="stylesheet" href="{{ asset('css/acervo-tabela.css') }}?v={{ filemtime(public_path('css/acervo-tabela.css')) }}">
@if(($totalSemFaixa ?? 0) > 0)
    <nav class="acervo-faixas acervo-faixas--grupo" aria-label="Filtrar os processos deste cliente pela última movimentação">
        <a href="{{ $linkFaixa('') }}" data-grupo-pagina data-no-active class="acervo-faixa" aria-current="{{ $faixaAtual === '' ? 'true' : 'false' }}">Todos <strong>{{ $totalSemFaixa }}</strong></a>
        @foreach(\App\Support\Monitoramento\RecenciaMovimentacao::FAIXAS as $faixa => $rotuloFaixa)
            @if(($resumoRecencia[$faixa] ?? 0) > 0 || $faixaAtual === $faixa)
                <a href="{{ $linkFaixa($faixa) }}" data-grupo-pagina data-no-active class="acervo-faixa acervo-faixa--{{ $faixa }}"
                   aria-current="{{ $faixaAtual === $faixa ? 'true' : 'false' }}">{{ $rotuloFaixa }} <strong>{{ $resumoRecencia[$faixa] ?? 0 }}</strong></a>
            @endif
        @endforeach
    </nav>
@endif
<div class="acervo-resultados__resumo">
    <strong>{{ $primeiro }}–{{ $ultimo }} de {{ $pg['total'] }} processos</strong>
    @if($processos->contains(fn ($p) => ! $p->monitorado))
        <label><input type="checkbox" data-grupo-selecionar-pagina> Selecionar não monitorados desta página</label>
    @endif
</div>
@if(! empty($grupoSemCliente) && $pg['total'] > 0)
    {{-- Vincular o RECORTE: a busca/filtros desta tela, todas as páginas. É o que torna viável a
         carteira de uma OAB (centenas de processos, sem CPF/CNPJ das partes para casar sozinho).
         🔴 Toda chave que filtra a listagem viaja aqui, inclusive a `gaveta`: sem ela a tela
         mostrava os processos da gaveta e o vínculo levava o grupo inteiro (revisão de 2026-10-21). --}}
    <div class="acervo-resultados__resumo">
        <button type="button" class="acervo-botao"
                data-vincular-recorte="{{ json_encode(\Illuminate\Support\Arr::only($grupoFiltros ?? [], ['grupo', 'busca', 'filtro', 'area', 'grau', 'tribunal', 'gaveta', 'recencia'])) }}"
                data-vincular-total="{{ $pg['total'] }}">
            Vincular {{ $pg['total'] === 1 ? 'este processo' : 'os '.number_format($pg['total'], 0, ',', '.').' processos deste recorte' }} a um cliente
        </button>
    </div>
@endif
@include('autenticado.processos._grupo-paginacao')
@if($pg['total'] === 0)
    <div class="acervo-grupo__estado">
        <strong>Nenhum processo com esses filtros.</strong>
        <p>Ajuste a busca ou a instância para continuar neste cliente.</p>
    </div>
@else
    @include('autenticado.processos._tabela-processos', ['dentroDeGrupo' => true])
@endif
@include('autenticado.processos._grupo-paginacao')
