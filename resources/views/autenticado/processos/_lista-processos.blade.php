@php
    /**
     * As linhas do acervo. Um único partial para os dois consumidores — a lista plana da tela e o
     * grupo expandido por AJAX (`ProcessosController::grupo`) —, porque dois markups para a mesma
     * linha divergiriam, e o que divergiria primeiro é o `data-selecionar-processo` de que a barra
     * de lote depende.
     *
     * `divide-gray-200` de propósito: a última movimentação é separada DENTRO da linha por uma
     * borda gray-100, e com os dois no mesmo tom não dava para ver onde um processo acabava e o
     * próximo começava.
     */
    $dentroDeGrupo = $dentroDeGrupo ?? false;
    $prazos = $prazos ?? collect();
    $verificadoRef = $verificadoRef ?? null;
    $compacto = ($densidade ?? 'detalhado') === 'compacto';
    /**
     * Área só quando o FILTRO por área está ativo — é exatamente o caso que justificava mostrá-la:
     * filtrar por "Criminal" e não poder conferir na tela o que voltou.
     *
     * "Acervo com mais de uma área" foi tentado primeiro e não serve: o acervo medido tem 2 áreas
     * distintas mas 98% de um valor só, então a regra imprimia "Cível" em 24 das 25 linhas — a
     * mesma coluna morta que a reforma removeu, de volta por outra porta.
     */
    $mostrarArea = trim((string) ($area ?? '')) !== '';
    $ocultarMonitorado = $ocultarMonitorado ?? false;
@endphp

{{-- CADA PROCESSO É UM CARTÃO, nos dois consumidores (lista plana e grupo expandido).
     Era uma pilha de linhas brancas separadas por `divide-gray-200`: com prazo, badge, título,
     contexto e rodapé de movimentação dentro de cada uma, o filete de 1px não dava conta de dizer
     onde um processo acabava e o próximo começava — e o rodapé âmbar de um parecia cabeçalho do
     seguinte. O cartão branco sobre o cinza `#f3f4f6` resolve isso sem nenhum rótulo novo.

     O cinza e o respiro só vêm quando a lista se banha sozinha: dentro do grupo quem já pinta o
     fundo e recua é `_grupos-clientes`, e repetir aqui daria padding duplo. --}}
<div class="{{ $dentroDeGrupo ? 'space-y-2' : 'space-y-2 p-3' }}"
     @style(['background-color: #f3f4f6' => ! $dentroDeGrupo])>
    @foreach($processos as $p)
        <div class="bg-white border border-gray-200 rounded overflow-hidden">
        @include('autenticado.processos._linha-processo', [
            'p' => $p,
            'ultima' => $ultimas[$p->id] ?? null,
            // Resolvidos em lote pelo controller: um `max(prazo_inicio_em)` por linha seria N+1
            // sobre a tabela mais volumosa do domínio.
            'prazo' => $prazos[$p->id] ?? null,
            'verificadoRef' => $verificadoRef,
            'compacto' => $compacto,
            'mostrarArea' => $mostrarArea,
            // Dentro do grupo de um cliente a coluna "Parte" repetiria o mesmo nome em todas as
            // linhas — vira ruído no lugar de dado.
            'ocultarParte' => $dentroDeGrupo,
            // Dentro de "Em monitoramento" o selo verde repete o nome do bloco em TODO cartão.
            // No acervo, onde convivem monitorado e não monitorado, ele continua distinguindo.
            'ocultarMonitorado' => $ocultarMonitorado ?? false,
        ])
        </div>
    @endforeach
</div>
