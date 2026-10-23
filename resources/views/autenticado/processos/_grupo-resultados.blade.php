@php
    $pg = $paginacaoGrupo;
    $primeiro = $pg['total'] ? ($pg['page'] - 1) * $pg['per_page'] + 1 : 0;
    $ultimo = min($pg['page'] * $pg['per_page'], $pg['total']);
@endphp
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
                data-vincular-recorte="{{ json_encode(\Illuminate\Support\Arr::only($grupoFiltros ?? [], ['grupo', 'busca', 'filtro', 'area', 'grau', 'tribunal', 'gaveta'])) }}"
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
    @include('autenticado.processos._lista-processos', ['leituraFoco' => true])
@endif
@include('autenticado.processos._grupo-paginacao')
