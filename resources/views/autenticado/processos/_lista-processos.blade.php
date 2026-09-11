@once
    <link rel="stylesheet" href="{{ asset('css/processos-acervo.css') }}?v={{ filemtime(public_path('css/processos-acervo.css')) }}">
@endonce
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
    /**
     * Grau só quando a lista tem as DUAS instâncias — mesma régua da área, e pelo mesmo motivo.
     *
     * Enquanto o acervo do TJSP vinha só do 1º grau, imprimir "1º grau" em toda linha era a coluna
     * morta que a reforma de 2026-08-06 removeu. Desde 2026-09-06 o 2º grau entrou (25 recursos ao
     * lado de 30 processos de origem no MESMO cliente) e nada na linha dizia qual era qual: os dois
     * são `8.26`, o foro do 2º grau é uma câmara e a classe nem sempre denuncia ("Habeas Corpus"
     * pode ser originário).
     *
     * Aqui a condição é a lista, não o filtro: diferente da área, o grau não tem `<select>` — quem
     * revela a mistura é a própria página.
     */
    $mostrarGrau = collect($processos)->pluck('grau')->filter()->unique()->count() > 1;
    $ocultarMonitorado = $ocultarMonitorado ?? false;

    /**
     * Dentro do GRUPO de um cliente, as instâncias ganham subtítulo — e SÓ ali.
     *
     * A lista plana é FILA DE TRABALHO, ordenada por urgência (`ORDEM_PADRAO = utilidade`).
     * Separá-la por grau enterraria um prazo de amanhã do 2º grau embaixo de trinta processos sem
     * prazo do 1º: trocaria a promessa central do produto por arrumação. O grupo do cliente é
     * CARTEIRA — ali "o que ele tem em cada instância" é a leitura natural, e a ordem por urgência
     * continua valendo dentro de cada bloco.
     *
     * `sortKeys()` mantém 1º antes de 2º; sem ele a ordem dos blocos seguiria o acaso da primeira
     * linha de cada grau.
     */
    $blocos = $dentroDeGrupo && $mostrarGrau
        ? collect($processos)->groupBy(fn ($p) => (int) ($p->grau ?: 0))->sortKeys()
        : collect([0 => collect($processos)]);
@endphp

{{-- CADA PROCESSO É UM CARTÃO, nos dois consumidores (lista plana e grupo expandido).
     Era uma pilha de linhas brancas separadas por `divide-gray-200`: com prazo, badge, título,
     contexto e rodapé de movimentação dentro de cada uma, o filete de 1px não dava conta de dizer
     onde um processo acabava e o próximo começava — e o rodapé âmbar de um parecia cabeçalho do
     seguinte. O cartão branco sobre o cinza `#f3f4f6` resolve isso sem nenhum rótulo novo.

     O cinza e o respiro só vêm quando a lista se banha sozinha: dentro do grupo quem já pinta o
     fundo e recua é `_grupos-clientes`, e repetir aqui daria padding duplo. --}}
<div class="{{ $dentroDeGrupo ? 'space-y-2' : 'space-y-2 p-3' }}"
     @style(['background-color: var(--ui-canvas)' => ! $dentroDeGrupo])>
    @foreach($blocos as $grauDoBloco => $doGrau)
    {{-- Subtítulo da instância. Discreto de propósito: é organização, não alerta — os tons fortes
         desta tela pertencem ao prazo. --}}
    @if($dentroDeGrupo && $mostrarGrau && $grauDoBloco > 0)
        <p class="flex items-baseline gap-2 px-1 pt-1 text-sm font-semibold" style="color:#4b5563">
            {{ $grauDoBloco }}º grau
            <span class="font-normal text-gray-500">{{ count($doGrau) }} {{ count($doGrau) === 1 ? 'processo' : 'processos' }}</span>
        </p>
    @endif
    @foreach($doGrau as $p)
        <div class="processo-previa__cartao">
        @include('autenticado.processos._linha-processo', [
            'p' => $p,
            'ultima' => $ultimas[$p->id] ?? null,
            // Resolvidos em lote pelo controller: um `max(prazo_inicio_em)` por linha seria N+1
            // sobre a tabela mais volumosa do domínio.
            'prazo' => $prazos[$p->id] ?? null,
            'verificadoRef' => $verificadoRef,
            'compacto' => $compacto,
            'mostrarArea' => $mostrarArea,
            'mostrarGrau' => $mostrarGrau,
            // Dentro do grupo de um cliente a coluna "Parte" repetiria o mesmo nome em todas as
            // linhas — vira ruído no lugar de dado.
            'ocultarParte' => $dentroDeGrupo,
            // Dentro de "Em monitoramento" o selo verde repete o nome do bloco em TODO cartão.
            // No acervo, onde convivem monitorado e não monitorado, ele continua distinguindo.
            'ocultarMonitorado' => $ocultarMonitorado ?? false,
        ])
        </div>
    @endforeach
    @endforeach
</div>
