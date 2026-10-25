{{--
    A espera de processos adapta os dados do polling à Rede Oficial canônica.

    O mesmo componente atende busca por parte/documento, CNJ, colagem, OAB e vigilância.
    O ProgressoCard delega a API existente ao ProcessosAcompanhamento neste domínio.

    Spec do componente: docs/plataforma/design-system/progresso-card.md
    Spec da feature:    docs/produtos/monitoramento-processos/espera-fora-do-modal.md
--}}
@php
    // 🔴 Os data-attributes NÃO podem ser `@if` dentro da tag do componente — diretiva na lista de
    // atributos de um <x-componente> impede o Blade de compilar a tag (ela vai pra página como
    // texto literal). Eles são o gatilho do poll, então só existem quando há espera de verdade:
    // cartão escondido perguntando "já chegou?" a cada 1,5s é requisição por nada.
    $bannerDados = ($bannerVisivel ?? false) ? array_filter([
        'lote' => $bannerLote ?? null,
        'alvo' => $bannerAlvo ?? null,
        'ids' => $bannerIds ?? null,
        'tab' => $bannerTab ?? null,
    ]) : [];
@endphp
<x-processos.acompanhamento
    prefixo="banner-progresso"
    :titulo="$bannerTitulo ?? 'Consultando o tribunal…'"
    :detalhe="$bannerDetalhe ?? 'Pode deixar esta página aberta — ela se atualiza sozinha.'"
    :class="($bannerVisivel ?? false) ? '' : 'hidden'"
    :dados="$bannerDados"
    :centro="['rotulo' => 'Consulta por número', 'tipo' => 'Processo judicial',
        'nome' => isset($processo) ? ($processo->classe ?: 'Processo judicial') : 'Consulta de processos',
        'documento' => isset($processo) ? $processo->numero_formatado : '']"
/>
