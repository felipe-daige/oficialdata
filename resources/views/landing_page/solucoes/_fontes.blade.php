{{--
    Catálogo público de fontes — a MESMA seção nas quatro páginas.

    Por que a lista inteira, e não um recorte por vertical: o tamanho do catálogo é o argumento.
    Quem chega pela página de imobiliária também compra fonte trabalhista, e filtrar esconderia
    justamente o que diferencia o produto de um despachante. O que muda por página é a ORDEM —
    `$destaque` sobe os grupos daquele papel para o topo, o resto continua visível abaixo.

    Os nomes e as contagens vêm de App\Support\Landing\ResumoFontesPublicas, que lê o mesmo
    catálogo da vitrine autenticada: fonte que sai de venda some daqui no mesmo ciclo, e nenhuma
    fonte em manutenção é listada como se fosse contratável.

    Parâmetros:
    - $destaque (opcional) — chaves de grupo que sobem para o topo.
    - $titulo, $texto (opcionais) — cabeçalho da seção.
    - $id (opcional) — âncora, default `fontes`.
--}}
@php
    $gruposFontes = \App\Support\Landing\ResumoFontesPublicas::ordenadoPara($destaque ?? []);
    $totalDisponivel = \App\Support\Landing\ResumoFontesPublicas::totalDisponivel();
    $totalCatalogo = array_sum(array_column($gruposFontes, 'total'));
    $emIntegracao = $totalCatalogo - $totalDisponivel;
    $destaqueChaves = $destaque ?? [];
@endphp

<section id="{{ $id ?? 'fontes' }}" class="sol-section sol-section--soft">
    <div class="sol-shell">
        <header class="sol-section-head" data-sol-reveal>
            <div>
                <span class="sol-kicker">O catálogo de fontes</span>
                <h2 class="sol-heading">{{ $titulo ?? $totalDisponivel.' fontes oficiais, numa consulta só.' }}</h2>
            </div>
            <p>{{ $texto ?? 'Cada fonte é uma chamada à origem oficial, com preço próprio e comprovante arquivado. Você monta a seleção, vê o total antes de executar e paga pelo que consultou — sem plano e sem pacote obrigatório.' }}</p>
        </header>

        <div class="sol-fontes-stats" data-sol-reveal>
            <div class="sol-fontes-stat">
                <strong>{{ $totalDisponivel }}</strong>
                <span>fontes vendáveis agora, distribuídas em {{ \App\Support\Landing\ResumoFontesPublicas::totalGrupos() }} grupos temáticos</span>
            </div>
            <div class="sol-fontes-stat">
                <strong>1</strong>
                <span>seleção resolve todas em paralelo, com o preço somado antes de executar</span>
            </div>
            <div class="sol-fontes-stat">
                <strong>PDF</strong>
                <span>comprovante de cada consulta arquivado e ligado ao cliente que o motivou</span>
            </div>
        </div>

        <div class="sol-fontes-ledger" data-sol-reveal>
            @foreach($gruposFontes as $chaveGrupo => $grupo)
                @continue($grupo['disponiveis'] === 0)
                <div class="sol-fontes-row {{ in_array($chaveGrupo, $destaqueChaves, true) ? 'sol-fontes-row--destaque' : '' }}">
                    <div class="sol-fontes-row-label">
                        <h3>{{ $grupo['label'] }}</h3>
                        <span class="sol-fontes-row-count">{{ $grupo['disponiveis'] }} disponíveis</span>
                        @if($grupo['total'] > $grupo['disponiveis'])
                            <p class="sol-fontes-row-note">+{{ $grupo['total'] - $grupo['disponiveis'] }} em integração ou fora do ar na origem — não selecionáveis, não cobradas.</p>
                        @endif
                    </div>
                    <div class="sol-fontes-list">
                        @foreach($grupo['fontes'] as $fonte)
                            <span class="sol-fonte-item">{{ $fonte['nome'] }}@if($fonte['sensivel'])<b title="Exige finalidade declarada (LGPD)">finalidade</b>@endif</span>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        <div class="sol-note" data-sol-reveal>
            A lista acima é o estado real de agora, lida do mesmo catálogo que a área logada usa para vender — não é material de marketing escrito à mão.
            @if($emIntegracao > 0)
                Outras {{ $emIntegracao }} fontes já estão mapeadas e entram conforme a origem oficial libera.
            @endif
            Fonte marcada como <b>finalidade</b> trata dado pessoal e exige declaração de propósito antes da consulta.
        </div>
    </div>
</section>
