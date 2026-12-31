{{-- Catálogo de fontes (etapa 1) — a GRADE que a consulta avulsa e o monitoramento mostram.

     Partial compartilhado de propósito: as duas telas vendem a mesma lista de consultas, e
     enquanto ela existia duplicada o monitoramento ficava para trás a cada fonte nova. Aqui não
     há nenhum ramo por tela — o markup é literalmente o mesmo. Quem adapta é o CONTROLLER: a tela
     de monitoramento marca a fonte não-monitorável com o mesmo vocabulário de "em manutenção"
     que a vitrine já usava (`selecionavel=false` + `estado_label` + `motivo_manutencao`), então
     o card não precisa saber em que tela está.

     Recebe do pai: $gruposFontes, $kits, $meusPlanos, $mostrarRoadmap, $totalRoadmap. Os chips
     que ABREM painel de cobertura chamam handlers globais (`window.abrirCoberturaTrf` e afins)
     definidos pelo partial `_catalogo-coberturas`; sem ele o chip vira um clique morto — as duas
     telas devem incluir os dois. --}}
<style>.tjgo-orcamento-link:focus-visible{outline:3px solid var(--ui-action);outline-offset:3px;border-radius:2px}</style>
{{-- 🔴 Este <style> vive ANTES da grade de propósito. Enquanto morava depois dela, o
     HTML trazia 3,4 MB de cards entre o primeiro `.fonte-opt-selecionada` e a regra que
     o esconde: a cada F5 todo card pintava a pílula "Selecionada ✕" por um instante antes
     de o browser chegar na folha. Era o "X que pisca" da etapa Fontes (2026-11-04). --}}
<style>
    /* Card marcado: "Selecionada ✕" no lugar do estado; hover/foco = "Remover" em vermelho. O ✓
       pequeno some — o sinal agora é a pílula, que também diz como desfazer. */
    .fonte-opt .fonte-opt-selecionada { display: none; align-items: center; gap: 4px; flex-shrink: 0; white-space: nowrap;
        border-radius: 9999px; padding: 2px 8px 2px 10px; font-size: 14px; line-height: 1.4; font-weight: 600;
        background-color: var(--ui-action-solido); color: #fff; border: 1px solid var(--ui-action); }
    .fonte-opt .fonte-opt-selecionada svg { width: 12px; height: 12px; }
    .fonte-opt .fonte-opt-selecionada-remover { display: none; }
    .fonte-opt[data-selecionada="1"] .fonte-opt-estado,
    .fonte-opt[data-selecionada="1"] .fonte-opt-marca { display: none !important; }
    .fonte-opt[data-selecionada="1"] .fonte-opt-selecionada { display: inline-flex; }
    /* Toque não tem hover (e o `:hover` gruda depois do tap): no celular fica "Selecionada ✕". */
    .fonte-opt[data-selecionada="1"]:has(input:focus-visible) .fonte-opt-selecionada { background-color: #b91c1c; border-color: #b91c1c; }
    .fonte-opt[data-selecionada="1"]:has(input:focus-visible) .fonte-opt-selecionada-sim { display: none; }
    .fonte-opt[data-selecionada="1"]:has(input:focus-visible) .fonte-opt-selecionada-remover { display: inline; }
    @media (hover: hover) {
        .fonte-opt[data-selecionada="1"]:hover .fonte-opt-selecionada { background-color: #b91c1c; border-color: #b91c1c; }
        .fonte-opt[data-selecionada="1"]:hover .fonte-opt-selecionada-sim { display: none; }
        .fonte-opt[data-selecionada="1"]:hover .fonte-opt-selecionada-remover { display: inline; }
    }
    /* Ícones de cobertura (lista/mapa) ao lado do estado: 44px no toque, 28px no mouse — no
       mouse um alvo de 44px tomava o canto do card e metade dos cliques de quem queria MARCAR a
       fonte abria a lista. */
    /* 19/11/2026: virou PÍLULA da mesma altura das vizinhas (Ordinária/Ativa), com ícone + rótulo
       ("Mapa"/"Lista"). O quadrado de 44px no celular desalinhava a fileira de selos; o alvo de
       toque de 44px continua, por um `::after` invisível que estende o clique para fora da pílula. */
    .fonte-opt .fonte-opt-cobertura-btn {
        position: relative; display: inline-flex; align-items: center; justify-content: center; gap: 4px;
        flex-shrink: 0; height: 28px; padding: 0 10px 0 8px; border-radius: 999px;
        border: 1px solid var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg);
        color: var(--ui-tint-action-text); font-size: 14px; font-weight: 600; line-height: 1; white-space: nowrap;
        cursor: pointer; transition: background-color 150ms ease, border-color 150ms ease;
    }
    .fonte-opt .fonte-opt-cobertura-btn::after { content: ""; position: absolute; inset: -8px -2px; }
    .fonte-opt .fonte-opt-cobertura-btn:hover { border-color: var(--ui-tint-action-text); }
    .fonte-opt .fonte-opt-cobertura-btn:focus-visible { outline: 2px solid var(--ui-focus); outline-offset: 2px; }
    .fonte-opt .fonte-opt-cobertura-btn svg { flex-shrink: 0; }
    /* Mouse: sem a margem extra de toque, para o clique de quem quer MARCAR o card não cair na pílula. */
    @media (pointer: fine) { .fonte-opt .fonte-opt-cobertura-btn::after { inset: 0; } }
    /* Uma coluna no celular: não há vizinho para alinhar, então o nome não reserva 2 linhas. */
    @media (max-width: 639px) { .fonte-opt .fonte-opt-nome { min-height: 0 !important; } }

    #etapa-catalogo .kit-card {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        border-radius: 0.5rem;
        border: 1px solid var(--ui-border-soft);
        background-color: var(--ui-surface);
        padding: 0.875rem;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.07);
        transition: transform 180ms cubic-bezier(.2,.8,.2,1),
                    box-shadow 180ms ease,
                    border-color 180ms ease,
                    background-color 180ms ease;
    }
    /* O preset pessoal é um `div` com dois botões dentro (aplicar + excluir): o padding vive
       no botão de aplicar, senão o "×" fica descolado do canto. */
    #etapa-catalogo .preset-pessoal.kit-card { padding: 0; }
    #etapa-catalogo .preset-aplicar { padding: 0.875rem; }

    #etapa-catalogo .kit-card::before {
        content: '';
        position: absolute;
        z-index: 1;
        top: 0;
        left: 0;
        width: 100%;
        height: 3px;
        background-color: var(--ui-action-solido);
        opacity: 0.45;
        transform: scaleX(0.28);
        transform-origin: left center;
        transition: transform 180ms cubic-bezier(.2,.8,.2,1), opacity 180ms ease;
    }
    @media (hover: hover) {
        #etapa-catalogo .kit-card:not(:disabled):hover {
            transform: translateY(-2px);
            border-color: var(--ui-border);
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.10);
        }
        #etapa-catalogo .kit-card:not(:disabled):hover::before { transform: scaleX(0.62); opacity: 0.8; }
    }
    #etapa-catalogo .kit-card:focus-visible,
    #etapa-catalogo .kit-card:focus-within { outline: none; border-color: var(--ui-action); box-shadow: 0 0 0 3px rgba(30, 70, 121, 0.16); }

    /* SELECIONADO: antes o sinal era a bolinha de 16px e um cinza de fundo quase branco —
       numa grade de 12 cards não dava para dizer qual estava aplicado sem procurar. */
    #etapa-catalogo .kit-card:has(.plano-check:not(.hidden)) {
        border-color: var(--ui-action);
        background-color: var(--ui-surface-muted);
        box-shadow: 0 0 0 1px rgba(30, 70, 121, 0.18), 0 6px 16px rgba(30, 70, 121, 0.10);
    }
    #etapa-catalogo .kit-card:has(.plano-check:not(.hidden))::before { transform: scaleX(1); opacity: 1; }
    #etapa-catalogo .kit-card:disabled { box-shadow: none; }
    #etapa-catalogo .kit-card:disabled::before { opacity: 0.25; }

    #etapa-catalogo .kit-eyebrow {
        display: block;
        font-size: 14px;
        font-weight: 700;
        letter-spacing: 0;
        text-transform: none;
        color: var(--ui-text-faint);
    }
    #etapa-catalogo .kit-nome {
        display: block;
        margin-top: 0.1rem;
        font-size: 14px;
        font-weight: 700;
        line-height: 1.25;
        color: var(--ui-text);
    }
    /* Sem sobrenome em cima, o nome é a primeira linha do card e não precisa do respiro. */
    #etapa-catalogo .kit-nome--topo { margin-top: 0; }
    #etapa-catalogo .kit-desc {
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        margin-top: 0.25rem;
        font-size: 14px;
        line-height: 1.45;
        color: var(--ui-text-muted);
    }

    #etapa-catalogo .kit-chips { display: flex; flex-wrap: wrap; gap: 0.25rem; margin-top: 0.6rem; }
    #etapa-catalogo .kit-chip {
        display: inline-flex;
        align-items: center;
        max-width: 100%;
        border-radius: 9999px;
        border: 1px solid var(--ui-border-soft);
        background-color: var(--ui-surface-muted);
        padding: 0.15rem 0.5rem;
        font-size: 14px;
        line-height: 1.5;
        color: var(--ui-text-soft);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    /* Borda tracejada = "tem mais atrás", a mesma convenção do "+N" dos chips do card de fonte.
       `cursor: default` e não `pointer`: o chip abre tooltip, quem clica está clicando no card. */
    #etapa-catalogo .kit-chip-mais {
        background-color: var(--ui-surface-muted);
        border-style: dashed;
        border-color: var(--ui-border);
        color: var(--ui-text-muted);
        font-weight: 700;
        cursor: default;
    }
    @media (hover: hover) {
        #etapa-catalogo .kit-chip-mais:hover { background-color: var(--ui-tint-action-bg); border-color: var(--ui-border-strong); color: var(--ui-text-soft); }
    }

    #etapa-catalogo .kit-rodape {
        display: flex;
        width: 100%;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        margin-top: auto;
        padding-top: 0.6rem;
        border-top: 1px solid var(--ui-border-soft);
    }
    /* O rodapé é `margin-top: auto` dentro de um card que estica na grade: no card mais alto da
       linha a margem colapsa a zero e a régua encostaria no último chip. O respiro vive no
       `margin-bottom` dos chips, que não disputa com o `auto`. */
    #etapa-catalogo .kit-chips { margin-bottom: 0.55rem; }
    #etapa-catalogo .kit-contagem { font-size: 14px; color: var(--ui-text-muted); }
    #etapa-catalogo .kit-preco { display: inline-flex; align-items: baseline; gap: 0.3rem; white-space: nowrap; }
    #etapa-catalogo .kit-desconto {
        align-self: center;
        border-radius: 9999px;
        border: 1px solid var(--ui-border-soft);
        background-color: var(--ui-tint-green-bg);
        padding: 0.1rem 0.45rem;
        font-size: 14px;
        font-weight: 700;
        line-height: 1.5;
        color: var(--ui-tint-green-text);
    }
    #etapa-catalogo .kit-fora {
        display: block;
        margin-top: 0.5rem;
        border-radius: 0.375rem;
        border: 1px solid var(--ui-tint-amber-border);
        background-color: var(--ui-tint-amber-bg);
        padding: 0.25rem 0.45rem;
        font-size: 14px;
        line-height: 1.4;
        color: var(--ui-tint-amber-text);
    }

    #etapa-catalogo .preset-excluir {
        position: absolute;
        top: 0.35rem;
        right: 0.4rem;
        z-index: 2;
        line-height: 1;
        border-radius: 9999px;
        padding: 0.15rem 0.35rem 0.25rem;
        font-size: 15px;
        font-weight: 700;
        color: var(--ui-text-faint);
        transition: color 150ms ease, background-color 150ms ease;
    }
    #etapa-catalogo .preset-excluir:hover { color: var(--ui-tint-red-text); background-color: var(--ui-tint-red-bg); }
    /* O "×" ficava colado no nome quando o preset tem nome longo — o card reserva a calha. */
    #etapa-catalogo .preset-pessoal .kit-nome { padding-right: 1.25rem; }
</style>
@php
    // Contagem da CND Municipal para o chip. Calculada aqui, e não recebida do controller, para
    // o partial não impor dado a quem só quer a grade — é config pura, sem banco. O painel que o
    // chip abre recalcula o mesmo em `_catalogo-coberturas` (leitura barata, fonte única
    // `CndMunicipalFonte::coberturaPorUf()`).
    // Cobertura da CND Municipal: UMA lista, os dois caminhos de execução dentro dela (provedor +
    // integração própria na prefeitura). Fonte única `CoberturaCndMunicipal`, a mesma que o painel
    // `cobertura-cnd-municipal` desenha — chip e painel não podem anunciar números diferentes.
    $coberturaMunicipal = \App\Services\Consultas\Cobertura\CoberturaCndMunicipal::resumo();

    // Preço do card: VALOR em destaque + unidade pequena logo depois, como numa vitrine de API —
    // o número é o que o olho procura ao varrer a grade, e o "por alvo" antes disputava peso com
    // ele. A unidade é `/alvo` e não `/consulta`: a mesma consulta é cobrada UMA VEZ POR ALVO
    // selecionado, e escrever "/consulta" prometeria um preço fechado que a seleção multiplica.
    //
    // `$aPartirDe` = fonte de repasse (emolumento de cartório), cujo preço só se conhece depois de
    // saber o imóvel. Mostrar o piso como preço fechado faria o cliente ver R$ 31 aqui e R$ 73 no
    // checkout de um cartório caro. O "varia por cartório" fica no tooltip: escrito por extenso, o
    // rótulo do preço comia a metade do rodapé que é dos chips.
    // Hex inline (regra do design system): Tailwind v4 compila cor em oklch.
    // `$precoCheio`/`$descontoPct`: quando o plano do usuário desconta esta fonte, o card risca o
    // valor de tabela e destaca o que ele PAGA — a vitrine tinha R$ 1,00 igual pra todo mundo e só
    // o resumo da etapa 3 revelava o desconto (2026-08-22). Repasse (`$aPartirDe`) nunca desconta
    // aqui (mesma regra de `precificar()`), então o card dele nem recebe `$descontoPct`.
    // `$inclusoNoPlano`: R$ 0 porque o PLANO paga, não porque a fonte é gratuita para todos —
    // a distinção é o argumento do tier, e some no dia em que a assinatura cair.
    $precoLabel = fn ($p, $aPartirDe = false, $precoCheio = null, $descontoPct = 0.0, $inclusoNoPlano = false) => $inclusoNoPlano
        ? '<span class="cursor-default" data-tip-titulo="Incluso no seu plano" data-tip="Preço de tabela '.\App\Support\Dinheiro::brl((float) ($precoCheio ?? 0)).'. Seu plano inclui esta consulta sem cobrança por alvo.">'
            .($precoCheio > 0 ? '<span class="text-sm text-gray-500 line-through">'.\App\Support\Dinheiro::brl($precoCheio).'</span> ' : '')
            .'<strong class="text-[15px] font-bold" style="color:var(--ui-tint-green-text)">Incluso</strong></span>'
        : ($p <= 0
        ? '<strong class="text-[15px] font-bold" style="color:var(--ui-tint-green-text)">Incluso</strong>'
        : ($aPartirDe
            ? '<span class="cursor-default" data-tip-titulo="Preço de repasse" data-tip="Piso do emolumento. O valor final varia por cartório e é fechado na cotação, antes de cobrar.">'
                .'<span class="text-sm text-gray-500">a partir de </span>'
                .'<strong class="text-[15px] font-bold text-gray-900">'.\App\Support\Dinheiro::brl($p).'</strong>'
                .'<span class="text-sm text-gray-500">/alvo</span></span>'
            : ($descontoPct > 0 && $precoCheio > $p
                ? '<span class="cursor-default" data-tip-titulo="Desconto do seu plano" data-tip="Preço de tabela '.\App\Support\Dinheiro::brl($precoCheio).', com '.number_format($descontoPct, 0, ',', '.').'% de desconto do seu plano.">'
                    .'<span class="text-sm text-gray-500 line-through">'.\App\Support\Dinheiro::brl($precoCheio).'</span> '
                    .'<strong class="text-[15px] font-bold" style="color:var(--ui-tint-green-text)">'.\App\Support\Dinheiro::brl($p).'</strong>'
                    .'<span class="text-sm text-gray-500">/alvo</span></span>'
                : '<span><strong class="text-[15px] font-bold text-gray-900">'.\App\Support\Dinheiro::brl($p).'</strong>'
                    .'<span class="text-sm text-gray-500">/alvo</span></span>')));

    // Fallback das marcas institucionais locais definidas em `config/orgaos.php`. Fontes que
    // agregam órgãos diferentes (CND estadual/municipal, por exemplo) ou ainda não têm uma marca
    // confiável usam uma PLACA COM SIGLA (`<x-marca-fonte>`) — nunca favicon/hotlink buscado em
    // runtime. A regra da sigla vive em `App\Support\SiglaFonte`: a vitrine pública e a página
    // da fonte desenham a mesma placa, e uma regra por view desandava a outra.

    // Cor da categoria (placa da sigla e rótulo). Mapa único em `App\Support\CorCategoria`: a
    // vitrine pública desenha a mesma placa, e duas paletas fariam a mesma consulta parecer
    // duas coisas diferentes em duas telas.
    $corCategoria = fn (string $chaveGrupo): string => \App\Support\CorCategoria::de($chaveGrupo);

    // Ícones dos chips de categoria: mapa único em `App\Support\IconeCategoria`, compartilhado com
    // a documentação da API (23/11/2026). Categoria nova cai na etiqueta genérica.
    $iconeCategoria = fn (string $chaveGrupo): string => \App\Support\IconeCategoria::de($chaveGrupo);

    // Painéis de cobertura que um chip pode abrir: nome declarado no config
    // (`catalogo_fontes.{chave}.especificidades[].modal`) → handler global do partial que o
    // registra. Mapa, e não `@if` por fonte, porque cada cobertura nova era um ramo a mais aqui —
    // e um `modal` sem entrada no mapa cai no chip de tooltip, sem clique morto.
    // `rotulo` (opcional) troca o texto do chip por um número VIVO — a contagem do ONR sai do
    // snapshot medido, e congelá-la no config envelheceria a cada remedição.
    $onrResumoChip = \App\Services\Consultas\Cartorio\CoberturaOnr::resumo();
    // UFs que a prévia alcança — do mesmo config que o painel da prévia lê, para o chip e o
    // painel nunca divergirem no número.
    // 🔴 Conta pelo PREÇO, não pelos cartórios — o mesmo critério de `precoPara()`.
    //
    // MA tem 212 cartórios e emolumento R$ 0,00 na origem (zero é desconhecido, não grátis), então
    // a fonte não se oferece para lá. Contando por `cartorios > 0` o chip anunciava 27 UFs e o
    // checkout entregava 26: número de manchete prometendo o que o gate de venda recusa.
    $onrPreviaUfs = collect((array) config('rpa.onr.cobertura_por_uf', []))
        ->filter(fn ($d) => (float) ($d['valor'] ?? 0) > 0)
        ->count();
    // Cobertura que entra no `data-busca` do card, por chave. Ver a nota no atributo.
    $coberturaBusca = ['cnd_municipal' => collect(\App\Services\Consultas\Cobertura\CoberturaCndMunicipal::porUf())
        ->flatten(1)->pluck('cidade')->implode(' ')];
    $coberturaModais = [
        'trf' => ['fn' => 'abrirCoberturaTrf', 'dica' => 'Clique para ver a lista por região.'],
        'ceat' => ['fn' => 'abrirCoberturaCeat', 'dica' => 'Clique para ver o TRT de cada estado.'],
        // Rótulo CURTO ("3.347 mun."), não "3.347 municípios": o chip divide a linha do rodapé com
        // o preço e os chips de requisito, e a palavra inteira estourava — saía truncada como
        // "3.347 ...", que esconde justamente o número que ele existe para mostrar. A palavra
        // completa continua no tooltip e no painel. Referência de tamanho: o "27 UFs" da prévia.
        'onr_matricula' => [
            'fn' => 'abrirCoberturaOnr', 'arg' => 'matricula',
            'rotulo' => number_format($onrResumoChip['matricula']['municipios'], 0, ',', '.').' mun.',
            'dica' => 'Clique para procurar o município do cartório.',
        ],
        'onr_certidao' => [
            'fn' => 'abrirCoberturaOnr', 'arg' => 'certidao',
            'rotulo' => number_format($onrResumoChip['certidao']['municipios'], 0, ',', '.').' mun.',
            'dica' => 'Clique para procurar o município do cartório.',
        ],
        // A prévia tem cobertura PRÓPRIA e de outra granularidade: ela se pede por ESTADO, então o
        // rótulo conta UFs, não municípios. Mandar este chip para o painel de municípios anunciaria
        // a cobertura de um serviço como se fosse a do outro — o falso "nada consta" com o sinal
        // trocado ([[project-falso-nada-consta-lista]]).
        'onr_previa' => [
            'fn' => 'abrirCoberturaPrevia',
            'rotulo' => $onrPreviaUfs.' UFs',
            'dica' => 'Clique para ver os estados e o emolumento de cada um.',
        ],
        // Mesmo formato curto do ONR ("73 mun."), pelo mesmo motivo de espaço no rodapé, e contagem
        // VIVA: município novo entra por config nos dois caminhos, e um número congelado aqui
        // envelheceria no primeiro que entrasse.
        // Certidão de óbito: a granularidade é o ESTADO, como a prévia do ONR — e o que muda por
        // estado aqui é o PREÇO, não a lista de serventias. Rótulo conta UFs pelo mesmo motivo.
        'certidao_obito' => [
            'fn' => 'abrirCoberturaObito',
            'rotulo' => count(\App\Support\Consultas\EmolumentoCrc::ufsDisponiveis()).' UFs',
            'dica' => 'Clique para ver o preço em cada estado.',
        ],
        // Busca Processual Nacional (19/11/2026): "nacional" no nome não diz QUAIS tribunais entram.
        // Abre o mesmo mapa + tabela da documentação da API (`CoberturaBuscaNacional`).
        'busca_nacional' => [
            'fn' => 'abrirCoberturaNacional',
            'rotulo' => 'Cobertura',
            'icone' => 'mapa',
            'dica' => 'Clique para ver no mapa os tribunais pesquisados em cada estado.',
        ],
        'cnd_municipal' => [
            'fn' => 'abrirCoberturaCndMunicipal',
            'rotulo' => number_format($coberturaMunicipal['municipios'], 0, ',', '.').' mun.',
            'dica' => 'Clique para procurar o município do consultado.',
        ],
    ];
@endphp
        {{-- ======================= ETAPA 1 — CATÁLOGO ======================= --}}
        {{-- `style="display:..."` e não a classe `hidden`: `.fonte-opt`/`grid` são utilitários de
             display na MESMA camada do Tailwind v4, e quem ganha depende da ordem do CSS buildado.
             Inline sempre vence — é a mesma razão pela qual o filtro do catálogo já usava `display`
             inline nos cards. --}}
        <section id="etapa-catalogo" data-etapa-painel="1" class="space-y-3 {{ ($fluxoPorAlvo ?? false) ? 'catalogo-por-categorias' : '' }}">
            {{-- ── DUAS TELAS NA MESMA ETAPA ────────────────────────────────────────────
                 Antes os kits eram uma FAIXA DE ATALHOS colada acima dos filtros: pílulas rolando
                 na horizontal, com o último kit sempre cortado na borda e um "Ocultar" para tirar
                 do caminho. Era um terceiro objeto disputando a mesma dobra com a busca e com a
                 grade — e sumia sozinha quando havia filtro ativo, então o usuário que voltava
                 procurando o kit não achava mais.

                 Agora a etapa 1 tem DOIS MODOS que não competem: escolher fonte por fonte (à la
                 carte) ou escolher um kit pronto. Um de cada vez, alternados na aba. A seleção é
                 a MESMA nos dois — aplicar um kit marca as consultas dele no catálogo, e mexer no
                 catálogo desmarca o kit (`marcarPlanoAtivo`). Trocar de aba nunca perde escolha.

                 Sem kit nem plano salvo não há o que alternar: a aba não aparece e a etapa abre
                 direto no catálogo, como antes. --}}
            @php
                $totalCatalogo = collect($gruposFontes)->sum(fn ($g) => collect($g['fontes'])->where('estado', '!=', 'restrita')->count())
                    + ((($fluxoPorAlvo ?? false) && ! ($modoMonitoramento ?? false) && !empty($buscaNacional) && ($buscaNacional['estado'] ?? null) !== 'restrita') ? 1 : 0);
                $totalKits = count($kits ?? []) + count($meusPlanos ?? []);
                // Chave → nome, para o card do kit dizer QUAIS consultas ele traz. Sai da mesma
                // lista que a grade desenha, então kit e catálogo nunca chamam a mesma fonte de
                // dois nomes; chave que não está na grade (fonte fora do ar) simplesmente não
                // aparece — é a mesma redução que `resumoKit()` já fez no preço.
                $nomeDaFonte = collect($gruposFontes)->flatMap(fn (array $g) => $g['fontes'])
                    ->pluck('nome', 'chave')->all();
                if (! empty($buscaNacional)) {
                    $nomeDaFonte[$buscaNacional['chave']] = $buscaNacional['titulo'];
                }
                $listaNomes = fn (array $chaves) => array_values(array_filter(
                    array_map(fn ($c) => $nomeDaFonte[$c] ?? null, $chaves)
                ));
                // O selo do kit na cota conta as usadas do eixo das fontes dele, com o número do
                // servidor. Kit com fontes de eixos diferentes leva o selo sem contador.
                $cotaDaFonte = collect($gruposFontes)->flatMap(fn (array $g) => $g['fontes'])
                    ->pluck('cota', 'chave')->filter()->all();
                $cotaDoKit = function (array $chaves) use ($cotaDaFonte) {
                    $cotas = array_values(array_filter(array_map(fn ($c) => $cotaDaFonte[$c] ?? null, $chaves)));

                    return $cotas !== [] && count(array_unique(array_column($cotas, 'eixo'))) === 1
                        ? \Illuminate\Support\Arr::only($cotas[0], ['usado', 'limite', 'diaria', 'trial'])
                        : null;
                };
                // Quantos nomes cabem no card antes do "+N". Quatro: os nomes são longos ("PGE-SP —
                // Certidão Negativa de Débitos Tributários"), então cada chip tende a uma linha, e
                // um kit de 16 consultas faria um card de meio metro ao lado de um de uma linha. O
                // resto vai para o `title`, que já carrega o texto longo do kit.
                // Era cinco: no celular (uma coluna) isso dava cinco linhas de chip por card e o
                // rodapé com o preço — que é a decisão — caía fora da tela em todos os 12 kits.
                $tetoNomes = 4;
            @endphp

            @if($fluxoPorAlvo ?? false)
                <aside class="cfa-assuntos" aria-label="Categorias de fontes">
                    @include('autenticado.consulta.partials._catalogo-categorias', ['tituloCategorias' => 'Explore por assunto'])
                    <div id="cfa-salvar-slot"></div>
                </aside>
                <div class="cfa-prateleira">
            @endif
            @if($totalKits > 0 || ($fluxoPorAlvo ?? false))
                <div id="modo-selecao" class="flex items-stretch gap-1 rounded border border-gray-300 bg-white p-1">
                    {{-- Cor no `style` (regra do design system: Tailwind v4 compila cor em oklch).
                         O estado ativo é FUNDO navy sólido, não sublinhado: a aba fica logo acima
                         de um cartão branco e um sublinhado fino sumia contra a borda dele. --}}
                    <button type="button" class="modo-aba flex-1 rounded px-3 py-1.5 text-sm font-semibold transition-colors" data-modo="catalogo">
                        Todas as fontes <span class="modo-aba-contagem ml-1 text-sm font-bold opacity-70">{{ $totalCatalogo }}</span>
                    </button>
                    <button type="button" class="modo-aba flex-1 rounded px-3 py-1.5 text-sm font-semibold transition-colors" data-modo="kits">
                        Kits prontos <span class="modo-aba-contagem ml-1 text-sm font-bold opacity-70">{{ ($fluxoPorAlvo ?? false) ? count($kits ?? []) : $totalKits }}</span>
                    </button>
                    @if($fluxoPorAlvo ?? false)
                        <button type="button" class="modo-aba flex-1 rounded px-3 py-1.5 text-sm font-semibold" data-modo="planos">Meus planos <span class="modo-aba-contagem">{{ count($meusPlanos ?? []) }}</span></button>
                    @endif
                </div>

                {{-- ── MODO KITS ────────────────────────────────────────────────────────
                     Card, não pílula: o kit é uma DECISÃO (o que entra, quanto custa, quanto
                     desconta), e na pílula só cabiam nome, número e preço — a descrição, que é o
                     que diferencia "Validação" de "Compliance", vivia no `title` e só aparecia
                     para quem parasse o mouse em cima. Aqui a aba é do kit: cabe o texto inteiro
                     sem empurrar o catálogo para fora da dobra, porque o catálogo não está junto.

                     O card usa a MESMA linguagem do card de fonte da outra aba (`.fonte-opt`):
                     trilho de cor no topo que cresce no hover e fecha na seleção, sombra rasa e
                     elevação no hover. Antes o kit era uma caixa cinza chapada ao lado de uma
                     grade com profundidade — a aba mais cara da etapa parecia a menos acabada. --}}
                <div id="painel-modo-kits" data-modo-painel="{{ ($fluxoPorAlvo ?? false) ? 'conjuntos' : 'kits' }}" style="display:none">
                    @if(($fluxoPorAlvo ?? false) && empty($kits))
                        <p data-modo-painel="kits" class="cfa-kits-vazio">Nenhum kit disponível para esta seleção. Escolha as fontes em Todas as fontes.</p>
                    @endif
                    @if(!empty($kits))
                        <div id="kits-bloco" @if($fluxoPorAlvo ?? false) data-modo-painel="kits" @endif class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach($kits as $kit)
                                @php
                                    // Campos que SÓ o monitoramento manda (o controller de lá reduz o kit
                                    // ao que dá para assinar). Na consulta avulsa eles não existem e o card
                                    // é exatamente o de sempre — nenhum ramo por tela.
                                    $kitNoKit = (int) ($kit['fontes_no_kit'] ?? count($kit['fontes']));
                                    $kitBarradas = $kit['barradas'] ?? [];
                                    $kitBloqueado = (bool) ($kit['bloqueado'] ?? false);
                                    $kitTitulo = ($kit['descricao'] ?: $kit['nome'])
                                        ."\n".count($kit['fontes']).($kitNoKit > count($kit['fontes']) ? ' de '.$kitNoKit : '')
                                        .' '.(count($kit['fontes']) === 1 ? 'consulta' : 'consultas')
                                        .', '.match (true) {
                                            isset($kit['preco_comprador']) && ($kit['na_cota'] ?? 0) > 0 && $kit['na_cota'] === count($kit['fontes']) => 'na cota do plano',
                                            isset($kit['preco_comprador']) && ($kit['na_cota'] ?? 0) > 0 => \App\Support\Dinheiro::brl($kit['preco_fora_da_cota']).' por alvo, mais '.$kit['na_cota'].' na cota',
                                            isset($kit['preco_comprador']) => $kit['preco_comprador'] <= 0 ? 'incluso' : \App\Support\Dinheiro::brl($kit['preco_comprador']).' por alvo',
                                            default => $kit['preco_total'] <= 0 ? 'incluso' : \App\Support\Dinheiro::brl($kit['preco_total']).' por alvo',
                                        };
                                    $kitNomes = $listaNomes($kit['fontes']);
                                    $kitTitulo .= "\n\n".implode("\n", $kitNomes);
                                    foreach ($kitBarradas as $b) {
                                        $kitTitulo .= "\nFora: ".$b['nome'].' - '.$b['motivo'];
                                    }
                                    if ($kit['perdeu_desconto'] ?? false) {
                                        $kitTitulo .= "\nSem o desconto do kit: o conjunto não fecha, então cada consulta vale o preço avulso.";
                                    }
                                @endphp
                                <button type="button" class="kit-card kit-preset flex h-full flex-col text-left disabled:cursor-not-allowed disabled:opacity-50"
                                        data-fontes='@json($kit['fontes'])'
                                        data-nome="{{ $kit['nome'] }}"
                                        @if($kitBarradas) data-barradas='@json(array_column($kitBarradas, 'nome'))' @endif
                                        @if($kit['perdeu_desconto'] ?? false) data-perdeu-desconto="1" @endif
                                        @disabled($kitBloqueado)
                                        title="{{ $kitTitulo }}">
                                    <span class="flex w-full items-start gap-2.5">
                                        <span class="plano-marca mt-0.5 flex h-[18px] w-[18px] flex-shrink-0 items-center justify-center rounded-full border border-gray-300">
                                            <svg class="plano-check hidden h-2.5 w-2.5 text-white" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path></svg>
                                        </span>
                                        {{-- Sem sobrenome de categoria aqui: o card de fonte usa um porque a
                                             categoria VARIA entre os cards; nesta grade todos são kit, e escrever
                                             "KIT PRONTO" doze vezes só empurra o nome para baixo. O preset pessoal
                                             logo abaixo ganha o dele — lá o rótulo separa duas coisas diferentes. --}}
                                        <span class="min-w-0 flex-1">
                                            <span class="kit-nome kit-nome--topo">{{ $kit['nome'] }}</span>
                                            @if($kit['descricao'])
                                                <span class="kit-desc">{{ $kit['descricao'] }}</span>
                                            @endif
                                        </span>
                                    </span>
                                    {{-- COMPOSIÇÃO: o kit é um conjunto de consultas, e nome + descrição
                                         diziam a finalidade sem dizer o conteúdo — "Compliance, 8
                                         consultas, R$ 5,00" não deixa comparar com o que já se sabe
                                         comprar avulso. Os nomes ficam em chips (varredura, não
                                         leitura corrida); acima de {{ $tetoNomes }} o resto vira "+N" e a lista
                                         inteira continua no `title`. --}}
                                    <span class="kit-chips">
                                        @foreach(array_slice($kitNomes, 0, $tetoNomes) as $nomeFonte)
                                            <span class="kit-chip">{{ $nomeFonte }}</span>
                                        @endforeach
                                        @if(count($kitNomes) > $tetoNomes)
                                            @php $kitOcultos = array_slice($kitNomes, $tetoNomes); @endphp
                                            {{-- O "+N" DIZ o que esconde. Antes a única saída era o `title` do card
                                                 inteiro, que o browser só abre depois de ~1s e — pior — abre com o
                                                 texto do KIT, não com a lista que falta: quem parava o mouse no "+7"
                                                 lia a descrição de novo. Mesma caixa `data-tip` dos chips do card de
                                                 fonte (`\n` vira linha; o JS usa `white-space: pre-line`).
                                                 `title=""` é obrigatório: sem ele o browser sobe até o `title` do
                                                 <button> e os dois tooltips aparecem, um por cima do outro. --}}
                                            <span class="kit-chip kit-chip-mais" title=""
                                                  data-tip-titulo="{{ count($kitOcultos) === 1 ? 'Mais uma consulta no kit' : 'Mais '.count($kitOcultos).' consultas no kit' }}"
                                                  data-tip="{{ implode("\n", array_map(fn ($n) => '· '.$n, $kitOcultos)) }}">+{{ count($kitOcultos) }}</span>
                                        @endif
                                    </span>
                                    <span class="kit-rodape">
                                        {{-- "6 de 9" quando o kit não cabe inteiro nesta tela: a contagem
                                             sozinha faria o mesmo kit parecer ter tamanhos diferentes em
                                             cada vitrine, sem dizer por quê. --}}
                                        <span class="kit-contagem">
                                            {{ count($kit['fontes']) }}@if($kitNoKit > count($kit['fontes'])) de {{ $kitNoKit }}@endif
                                            {{ count($kit['fontes']) === 1 ? 'consulta' : 'consultas' }}
                                        </span>
                                        {{-- Dinheiro num bloco só. O selo de desconto ficava no canto de
                                             cima, a mais de 100px do preço que ele desconta: o olho lia
                                             "−10%" numa varredura e o preço riscado na outra, sem juntar
                                             as duas. Agora percentual, preço de tabela e preço cobrado
                                             saem na mesma linha, na ordem em que se lê a conta. --}}
                                        {{-- Preço de QUEM VÊ (18/12/2026, `kitParaComprador`): com o desconto do plano e a cota
                                             alocada como na revisão. Antes o card dava o preço do kit em si (R$ 12,89) a quem
                                             tinha as duas consultas na cota e ia pagar R$ 0,00. --}}
                                        @php
                                            $kitComprador = isset($kit['preco_comprador']);
                                            $kitNaCota = (int) ($kit['na_cota'] ?? 0);
                                            $kitTodoNaCota = $kitComprador && $kitNaCota > 0 && $kitNaCota === count($kit['fontes']);
                                            $kitCota = $kitNaCota > 0 ? $cotaDoKit($kit['fontes']) : null;
                                        @endphp
                                        <span class="kit-preco">
                                            @if($kitTodoNaCota)
                                                <span class="font-mono text-sm text-gray-500 line-through">{{ \App\Support\Dinheiro::brl($kit['preco_comprador']) }}</span>
                                                <x-selo-consumo tipo="cota" :cota="$kitCota" />
                                            @elseif($kitComprador && $kitNaCota > 0)
                                                <strong class="font-mono text-[15px] font-bold text-gray-900">{{ \App\Support\Dinheiro::brl($kit['preco_fora_da_cota']) }}</strong><span class="text-sm text-gray-500">/alvo</span>
                                                <span class="text-sm text-gray-500">+ {{ $kitNaCota }}</span>
                                                <x-selo-consumo tipo="cota" :cota="$kitCota" />
                                            @elseif($kitComprador && $kit['preco_comprador'] <= 0)
                                                <strong class="text-[15px] font-bold" style="color:var(--ui-tint-green-text)">Incluso</strong>
                                            @elseif($kitComprador && abs($kit['preco_comprador'] - $kit['preco_total']) >= 0.01)
                                                @if($kit['desconto_percentual'] > 0)
                                                    <span class="kit-desconto">−{{ number_format($kit['desconto_percentual'], 0, ',', '.') }}%</span>
                                                @endif
                                                @if($kit['preco_comprador_bruto'] > $kit['preco_comprador'])
                                                    <span class="font-mono text-sm text-gray-500 line-through">{{ \App\Support\Dinheiro::brl($kit['preco_comprador_bruto']) }}</span>
                                                @endif
                                                <strong class="font-mono text-[15px] font-bold text-gray-900">{{ \App\Support\Dinheiro::brl($kit['preco_comprador']) }}</strong><span class="text-sm text-gray-500">/alvo</span>
                                            @elseif($kit['preco_total'] <= 0)
                                                <strong class="text-[15px] font-bold" style="color:var(--ui-tint-green-text)">Incluso</strong>
                                            @else
                                                @if($kit['desconto_percentual'] > 0)
                                                    <span class="kit-desconto">−{{ number_format($kit['desconto_percentual'], 0, ',', '.') }}%</span>
                                                @endif
                                                @if($kit['desconto_percentual'] > 0 && ($kit['preco_bruto'] ?? 0) > $kit['preco_total'])
                                                    <span class="font-mono text-sm text-gray-500 line-through">{{ \App\Support\Dinheiro::brl($kit['preco_bruto']) }}</span>
                                                @endif
                                                <strong class="font-mono text-[15px] font-bold text-gray-900">{{ \App\Support\Dinheiro::brl($kit['preco_total']) }}</strong><span class="text-sm text-gray-500">/alvo</span>
                                            @endif
                                        </span>
                                    </span>
                                    {{-- O que ficou de fora aparece NO CARD, não só no `title`: kit reduzido
                                         que se anuncia inteiro é a promessa que o checkout desmente. --}}
                                    @if($kitBarradas)
                                        <span class="kit-fora">Fora: {{ implode(', ', array_column($kitBarradas, 'nome')) }}</span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    @endif

                    {{-- Presets pessoais ("meus planos"): mesmo card dos kits + botão de excluir.
                         Salvar continua no rodapé da barra da trilha. --}}
                    <div id="meus-planos-bloco" @if($fluxoPorAlvo ?? false) data-modo-painel="planos" @endif class="{{ empty($kits) ? '' : 'mt-4' }}">
                        <div class="mb-2 flex items-center gap-2">
                            <h3 id="meus-planos-legenda" class="{{ empty($meusPlanos) ? 'hidden' : '' }} text-base font-semibold text-gray-900">Meus planos</h3>
                        </div>
                        <p id="meus-planos-vazio" class="{{ empty($meusPlanos) ? '' : 'hidden' }} rounded border border-dashed border-gray-300 px-3 py-3 text-sm text-gray-500">
                            {{-- Texto, e não estrutura, é o único que varia por tela: só a consulta
                                 avulsa tem o "Salvar como plano" no rodapé, e mandar o usuário do
                                 monitoramento procurar um botão que não existe ali é pior que não
                                 dizer nada. --}}
                            {!! $dicaPlanosVazios ?? 'Nenhum plano salvo, monte a seleção em <strong class="text-gray-600">Todas as fontes</strong> e use <strong class="text-gray-600">Salvar como plano</strong> no rodapé.' !!}
                        </p>
                        <div id="meus-planos-lista" class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach($meusPlanos as $preset)
                                @php $presetNomes = $listaNomes($preset['fontes']); @endphp
                                <div class="preset-pessoal kit-card relative flex" data-id="{{ $preset['id'] }}" data-fontes='@json($preset['fontes'])'
                                     title="{{ $preset['nome'] }} · {{ count($preset['fontes']) }} {{ count($preset['fontes']) === 1 ? 'consulta' : 'consultas' }} · {{ \App\Support\Dinheiro::brl($preset['preco_total']) }} por alvo&#10;&#10;{{ implode('&#10;', array_map(fn ($n) => '· '.$n, $presetNomes)) }}">
                                    <button type="button" class="preset-aplicar flex min-w-0 flex-1 flex-col text-left">
                                        <span class="flex w-full items-start gap-2.5">
                                            <span class="plano-marca mt-0.5 flex h-[18px] w-[18px] flex-shrink-0 items-center justify-center rounded-full border border-gray-300">
                                                <svg class="plano-check hidden h-2.5 w-2.5 text-white" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path></svg>
                                            </span>
                                            <span class="min-w-0 flex-1">
                                                <span class="kit-eyebrow">Plano salvo</span>
                                                <span class="preset-nome kit-nome truncate">{{ $preset['nome'] }}</span>
                                            </span>
                                        </span>
                                        <span class="kit-chips">
                                            @foreach(array_slice($presetNomes, 0, $tetoNomes) as $nomeFonte)
                                                <span class="kit-chip">{{ $nomeFonte }}</span>
                                            @endforeach
                                            @if(count($presetNomes) > $tetoNomes)
                                                @php $presetOcultos = array_slice($presetNomes, $tetoNomes); @endphp
                                                <span class="kit-chip kit-chip-mais" title=""
                                                      data-tip-titulo="{{ count($presetOcultos) === 1 ? 'Mais uma consulta no plano' : 'Mais '.count($presetOcultos).' consultas no plano' }}"
                                                      data-tip="{{ implode("\n", array_map(fn ($n) => '· '.$n, $presetOcultos)) }}">+{{ count($presetOcultos) }}</span>
                                            @endif
                                        </span>
                                        <span class="kit-rodape">
                                            <span class="kit-contagem">{{ count($preset['fontes']) }} {{ count($preset['fontes']) === 1 ? 'consulta' : 'consultas' }}</span>
                                            <span class="kit-preco"><strong class="font-mono text-[15px] font-bold text-gray-900">{{ \App\Support\Dinheiro::brl($preset['preco_total']) }}</strong><span class="text-sm text-gray-500">/alvo</span></span>
                                        </span>
                                    </button>
                                    <button type="button" class="preset-excluir" title="Excluir plano" data-id="{{ $preset['id'] }}" aria-label="Excluir plano">×</button>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            {{-- Catálogo: busca + chips de esfera/categoria + grade de cards. --}}
            <div id="painel-modo-catalogo" data-modo-painel="catalogo">
            {{-- ── TRAVA POR TIPO DE DOCUMENTO ──────────────────────────────────────────
                 Seleção que só roda em CPF trava os cards que só rodam em CNPJ, e vice-versa. É a
                 segunda direção da regra: o filtro da lista de alvos já existia (marcou só-CPF,
                 a etapa 2 mostra só CPFs), mas nada impedia de montar aqui uma seleção com metade
                 das consultas sem alvo possível — o usuário só descobria na etapa 2, com o card
                 dizendo "Falta um alvo CNPJ".

                 🔴 A trava tem ESCAPE, e ele não é acabamento. O lote misto (CPF do sócio + CNPJ
                 da empresa, cada consulta rodando no seu) é um caso real do vertical advocacia, e
                 foi para ele que a matriz por par (fonte, alvo) foi construída em 2026-08-17.
                 Travar sem saída devolveria justamente o `every` que ela veio matar; travar com
                 saída de um clique impede o engano e preserva a intenção — quem quer os dois
                 documentos declara isso uma vez.

                 A faixa some sozinha quando a seleção deixa de ser de um tipo só. --}}
            <div id="catalogo-trava-tipo" class="hidden mb-2 flex flex-wrap items-center gap-x-2 gap-y-1 rounded border px-3 py-2 text-sm"
                 style="border-color:var(--ui-tint-amber-border);background-color:var(--ui-tint-amber-bg)">
                <span id="catalogo-trava-tipo-fato" class="font-semibold" style="color:var(--ui-tint-amber-text)"></span>
                <span id="catalogo-trava-tipo-nota" style="color:var(--ui-tint-amber-text)"></span>
                <button type="button" id="catalogo-trava-tipo-liberar"
                        class="ml-auto cursor-pointer rounded px-2 py-1 text-sm font-semibold underline underline-offset-2"
                        style="color:var(--ui-tint-amber-text)"></button>
            </div>
            <div class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="catalogo-filtros border-b border-gray-200 bg-gray-50 px-3 py-2.5 sm:px-4">
                    {{-- Busca e FILTROS na mesma linha, com os dois eixos recolhidos por padrão.
                         Abertos, esfera e categoria somavam ~290px de chips entre o topo e o
                         primeiro card: numa tela de 900px o catálogo — que é o produto — começava
                         a 783px e aparecia como uma fatia de 100px no rodapé. Quem chega quer VER
                         as consultas; quem vai filtrar sabe que veio filtrar e paga um clique.
                         O botão conta os filtros ativos, então nada fica escondido em silêncio. --}}
                    {{-- `items-stretch`, e não `items-center`: os botões passam a herdar a altura
                         da LINHA, que é a do campo de busca. Medido em 2026-09-15 — no celular o
                         botão do catálogo ficava com 32px contra 38px dos vizinhos, porque ali o
                         rótulo some e sobra o ícone de 14px, que é menor que a linha de texto de
                         20px. Fixar `h-[38px]` resolveria hoje e quebraria no dia em que o input
                         mudar de corpo ou de padding; esticar mantém os três amarrados sozinhos.
                         O campo não muda de tamanho: a altura natural da label já é a do input. --}}
                    <div class="catalogo-busca-acoes flex items-stretch gap-2">
                        <label class="relative block min-w-0 flex-1">
                            <span class="sr-only">Buscar consulta</span>
                            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M11 18a7 7 0 110-14 7 7 0 010 14z"/></svg>
                            <input type="search" id="consulta-filtro-busca" autocomplete="off"
                                   placeholder="Buscar por nome ou finalidade…"
                                   class="catalogo-busca w-full rounded border border-gray-300 bg-white py-2 pl-9 pr-3 text-sm focus:border-gray-400 focus:outline-none focus:ring-1 focus:ring-gray-400">
                        </label>
                        {{-- O catálogo inteiro em PDF, ao lado dos filtros.

                             Sem gate: o arquivo traz preço de TABELA e nome de fonte, o mesmo que
                             esta tela já mostra a todo usuário. Quem pede "manda a lista do que
                             vocês consultam" costuma ser o próprio cliente, e até aqui a resposta
                             exigia shell no servidor.

                             SEM `data-link`, que é o que o interceptor do SPA escuta: com ele, o
                             `#app` seria trocado pelo corpo do PDF. É rota de ARQUIVO, não tela.
                             `target="_blank"` porque a vitrine costuma estar com uma seleção em
                             curso — abrir o download na mesma aba descartaria o carrinho de quem
                             só queria a lista.

                             No celular fica só o ícone: a linha divide 400px com a busca, e o
                             rótulo empurraria o campo para baixo de 120px.

                             O `@if` consulta a MESMA fonte que a rota usa para achar o arquivo:
                             numa instalação que nunca rodou `catalogo:pdf` o botão não aparece, em
                             vez de prometer um download que devolveria 404. --}}
                        @if(\App\Support\CatalogoComercialArquivo::existe())
                        <a href="{{ route('app.consulta.catalogo-pdf') }}" id="catalogo-baixar-pdf"
                           target="_blank" rel="noopener"
                           title="Baixar o catálogo completo em PDF"
                           class="inline-flex flex-shrink-0 items-center gap-1.5 rounded border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-700 transition-colors hover:bg-gray-50">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0l-4-4m4 4l4-4M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2"/></svg>
                            <span class="hidden sm:inline">Catálogo</span>
                            <span class="sr-only">Baixar o catálogo completo em PDF</span>
                        </a>
                        @endif
                        <button type="button" id="catalogo-filtros-toggle" aria-expanded="false" aria-controls="catalogo-eixos"
                                class="inline-flex flex-shrink-0 items-center gap-1.5 rounded border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-700 transition-colors hover:bg-gray-50">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M7 12h10M10 18h4"/></svg>
                            Filtros
                            {{-- Contagem dos eixos ativos: recolhido é diferente de inexistente, e
                                 filtro ligado por trás de um painel fechado é a grade curta sem
                                 explicação. Pintada pelo JS. --}}
                            <span id="catalogo-filtros-contagem" class="hidden rounded-full px-1.5 text-sm font-semibold text-white" style="background-color:var(--ui-action)"></span>
                            <svg id="catalogo-filtros-seta" class="h-3 w-3 text-gray-400 transition-transform" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                        </button>
                    </div>
                    @php
                        $totalCatalogo = collect($gruposFontes)->sum(fn ($g) => collect($g['fontes'])->where('estado', '!=', 'restrita')->count());
                        $porEsfera = collect($gruposFontes)
                            ->flatMap(fn (array $g) => $g['fontes'])
                            ->groupBy(fn (array $f) => (string) ($f['esfera'] ?? ''))
                            ->map(fn ($fontes) => count($fontes));
                    @endphp

                    {{-- DOIS eixos, DUAS faixas, nunca uma fila só de botões. Esfera responde
                         "quem manda nisso?" e categoria responde "que assunto?" — emendar as duas
                         numa faixa contínua faria "Federais" e "Certidões judiciais" parecerem
                         alternativas do mesmo conjunto, quando são filtros que se COMBINAM
                         (Federais + Certidões judiciais é uma seleção válida e frequente).
                         Separam-se por três marcas independentes: rótulo à esquerda, linha
                         divisória entre elas e forma do botão (pílula × retângulo). --}}
                    {{-- A esfera mora num PAINEL PRÓPRIO (fundo branco sobre o cinza da faixa de
                         filtros). A divisória fininha não bastava: gray-200 sobre gray-50 some, e
                         as duas fileiras de botões voltavam a ler como um bloco só. O painel é a
                         separação que sobrevive de longe. --}}
                    <div id="catalogo-eixos" style="display:none">
                    <div class="catalogo-eixo catalogo-eixo-esfera mt-3 rounded-lg border border-gray-300 bg-white p-2.5 sm:p-3">
                        <input type="hidden" id="consulta-filtro-esfera" value="">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:gap-3">
                            <span class="catalogo-eixo-titulo flex-shrink-0 text-sm font-bold text-gray-600 sm:w-20 sm:pt-2.5">Esfera</span>
                            <div id="catalogo-esferas" class="catalogo-chip-scroll -mx-2.5 flex min-w-0 flex-1 flex-nowrap gap-2 overflow-x-auto px-2.5 pb-1 sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0 sm:pb-0">
                                {{-- Pílula (`rounded-full`), enquanto categoria é retângulo: a forma
                                     sozinha já diz que os dois grupos não são a mesma lista. --}}
                                {{-- "Todas as esferas", não "Todas": a faixa de categoria logo abaixo
                                     tem o seu próprio "Todas", e dois botões azuis idênticos
                                     empilhados não dizem qual eixo cada um zera. --}}
                                <button type="button" class="catalogo-chip esfera-chip inline-flex flex-shrink-0 items-center gap-2 rounded-full border px-3.5 py-2 text-sm font-semibold transition" data-esfera="">
                                    Todas as esferas <span class="esfera-chip-contagem text-sm font-bold opacity-70">{{ $totalCatalogo }}</span>
                                </button>
                                @foreach(\App\Support\EsferaFonte::opcoes() as $opcao)
                                    <button type="button" class="catalogo-chip esfera-chip inline-flex flex-shrink-0 items-center gap-2 rounded-full border px-3.5 py-2 text-sm font-semibold transition" data-esfera="{{ $opcao['valor'] }}">
                                        {{ $opcao['label'] }} <span class="esfera-chip-contagem text-sm font-bold opacity-70">{{ $porEsfera[$opcao['valor']] ?? 0 }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    {{-- Categoria virou FAIXA DE CHIPS com contagem: o `<select>` escondia que o
                         catálogo tem N famílias e quantas consultas cada uma tem — que é
                         exatamente o que o usuário procura antes de saber o nome da fonte. O id
                         `consulta-filtro-grupo` sobrevive num hidden: continua sendo o valor que o
                         JS lê e o que o teste de view asserta. --}}
                    <input type="hidden" id="consulta-filtro-grupo" value="{{ $grupoInicial ?? '' }}">
                    @unless($fluxoPorAlvo ?? false)
                    @include('autenticado.consulta.partials._catalogo-categorias', ['tituloCategorias' => 'Categoria'])
                    @endunless
                    </div>
                </div>
                <div class="p-3 sm:p-4">

                {{-- Todas as consultas — grupos recolhíveis (abertos por padrão) --}}
                <div>
                    {{-- Título, contagem e ações numa linha só. A contagem ("120 no catálogo" /
                         "12 de 120 encontradas") morava numa linha própria sob os filtros: 26px
                         para um número que o título já estava pedindo. --}}
                    <div class="catalogo-grade-cabecalho flex flex-wrap items-center justify-between gap-x-3 gap-y-1 mb-2">
                        <p class="min-w-0 text-base font-semibold text-gray-900">
                            <span class="catalogo-titulo-longo">{{ ($mostrarRoadmap ?? false)
                                ? 'Catálogo completo (inclui o que vem por aí)'
                                : ($tituloCatalogo ?? 'Todas as consultas (avulsas)') }}</span>
                            @if($fluxoPorAlvo ?? false)<span class="catalogo-titulo-curto">Fontes</span>@endif
                            <span id="consulta-filtro-contagem" class="normal-case tracking-normal text-gray-500" aria-live="polite"></span>
                        </p>
                        <div class="flex min-w-0 items-center gap-3">
                            {{-- Busca sem acerto exato cai na aproximada (erro de digitação). O aviso
                                 existe para o resultado não parecer que a busca ignorou o que foi
                                 digitado: "jucep" trazendo JUCESP sem explicação lê como bug. --}}
                            <p id="consulta-filtro-aproximado" class="hidden min-w-0 truncate text-sm" style="color:var(--ui-tint-amber-text)" aria-live="polite"></p>
                            <button type="button" id="consulta-filtro-limpar" class="hidden flex-shrink-0 text-sm font-semibold text-gray-600 hover:text-gray-900 hover:underline">Limpar filtros</button>
                            <button type="button" id="toggle-todas" class="flex-shrink-0 text-sm font-semibold text-gray-600 hover:text-gray-900">Selecionar todas</button>
                        </div>
                    </div>
                    @if($fluxoPorAlvo ?? false)
                        <p id="catalogo-contagem-ajuda" class="catalogo-contagem-ajuda" aria-live="polite"></p>
                    @endif
                    @if(($totalRoadmap ?? 0) > 0)
                        {{-- Sem data-link: o SPA injetaria o partial e perderia o query string do modo. --}}
                        <p class="mb-2 text-sm text-gray-500">
                            @if($mostrarRoadmap ?? false)
                                Mostrando também {{ $totalRoadmap }} consulta{{ $totalRoadmap === 1 ? '' : 's' }} ainda não {{ $totalRoadmap === 1 ? 'disponível' : 'disponíveis' }}.
                                <a href="/app/consultas" data-link class="font-semibold text-gray-600 underline hover:text-gray-900">Ver só as disponíveis</a>
                            @else
                                <span class="catalogo-roadmap-longo">Outras {{ $totalRoadmap }} consulta{{ $totalRoadmap === 1 ? '' : 's' }} estão em desenvolvimento.</span>
                                <a href="{{ ($fluxoPorAlvo ?? false) ? request()->fullUrlWithQuery(['roadmap' => 1]) : '/app/consultas?roadmap=1' }}" data-link class="font-semibold text-gray-600 underline hover:text-gray-900"><span class="catalogo-roadmap-longo">Ver o que vem por aí</span>@if($fluxoPorAlvo ?? false)<span class="catalogo-roadmap-curto">{{ $totalRoadmap }} em desenvolvimento</span>@endif</a>
                            @endif
                        </p>
                    @endif
                    {{-- Grade PLANA e paginada (20 por página no desktop; 10 no celular). Os accordions
                         por grupo morreram: com a categoria virando chip de filtro, o accordion
                         repetia o mesmo recorte e brigava com a paginação — uma página que atravessa
                         dois grupos não tem onde pendurar o cabeçalho do grupo. A categoria continua
                         no card (rótulo + cor do monograma) e no `data-grupo`, que é o que o filtro
                         e a contagem dos chips leem. --}}
                    @php
                        // Achatada e reordenada: VENDÁVEL PRIMEIRO. O que não pode ser comprado agora
                        // (fonte pausada na origem ou em manutenção) desce para o fim da lista inteira
                        // — não para o fim do próprio grupo. Numa grade paginada isso é o que decide
                        // se a primeira página é vitrine ou sala de espera: sem o corte, quatro
                        // "Em manutenção" no topo empurravam consultas vendáveis para a página 2.
                        // `sortBy` do Laravel é estável (uasort no PHP 8), então dentro de cada faixa
                        // a ordem continua sendo a do catálogo (grupo por grupo, como o config declara).
                        // Exceção: no modo roadmap (`?roadmap=1`) quem pediu quer ver justamente o que
                        // vem por aí, então as `em_breve` sobem para o TOPO. Fora dele elas nem chegam
                        // aqui (o controller filtra) ou, se chegarem, ficam no fim com a manutenção.
                        $ordemEstado = [
                            'disponivel' => 0, 'orcamento' => 1, 'manutencao' => 2,
                            'em_breve' => ($mostrarRoadmap ?? false) ? -1 : 2, 'indisponivel' => 3,
                        ];
                        $fontesOrdenadas = collect($gruposFontes)
                            ->flatMap(fn (array $g, string $chave) => collect($g['fontes'])
                                ->map(fn (array $f) => $f + ['_grupo' => $chave, '_grupo_label' => $g['label']]))
                            ->sortBy(fn (array $f) => $ordemEstado[$f['estado'] ?? 'manutencao'] ?? 2)
                            ->values();
                        // Busca Processual Nacional (19/11/2026): card COMUM, selecionável como os demais.
                        // Entra no `fontes[]` com a chave da cota; o servidor a separa do lote comum e a
                        // dispara pelo motor próprio (`ConsultaController::executarFontes`), multi-tribunal
                        // com preço único por alvo. Não roda em monitoramento (não é fonte recorrente).
                        if (($fluxoPorAlvo ?? false) && ! ($modoMonitoramento ?? false) && ! empty($buscaNacional)) {
                            $fontesOrdenadas->prepend(($buscaNacional['estado'] ?? null) === 'restrita' ? $buscaNacional + [
                                'nome' => $buscaNacional['titulo'], '_grupo' => 'processual',
                                '_grupo_label' => $gruposFontes['processual']['label'] ?? 'Processos judiciais',
                            ] : [
                                'chave' => $buscaNacional['chave'],
                                'nome' => $buscaNacional['titulo'],
                                'descricao' => $buscaNacional['descricao'],
                                'estado' => 'disponivel',
                                'selecionavel' => true,
                                // Mesmo desenho das ordinárias da cota: preço de fora da cota riscado +
                                // "R$ 0,00 na cota". `data-preco` leva a tabela, como nas demais; quem
                                // fecha o valor é a cotação do servidor (`calcularCustoFontes`).
                                'preco' => (bool) $buscaNacional['incluso_no_plano']
                                    ? (float) ($buscaNacional['preco_tabela'] ?? $buscaNacional['preco'])
                                    : (float) $buscaNacional['preco'],
                                'preco_cheio' => null,
                                'incluso_no_plano' => false,
                                'incluso_na_cota' => (bool) $buscaNacional['incluso_no_plano'],
                                'cota' => $buscaNacional['cota'] ?? null,
                                'ordinaria' => true,
                                'sensivel' => true,
                                'tipos_pessoa' => ['PF', 'PJ'],
                                // Planejados VAZIO esconde o card: o JS lê `data-tipos-planejados='[]'`
                                // como "não atende tipo nenhum" (atualizarCompatibilidade).
                                'tipos_pessoa_planejados' => ['PF', 'PJ'],
                                'tipos_pessoa_em_manutencao' => [],
                                'documentos_aceitos_label' => 'CPF e CNPJ',
                                'requisitos_pf' => [],
                                'requisitos_alvo' => [],
                                'requisitos_pf_alternativos' => [],
                                'escopo_territorial' => [],
                                // Único chip: o botão do mapa de cobertura (`busca_nacional` em
                                // `$coberturaModais`). Contagem da MESMA composição que a busca roda.
                                'especificidades' => [[
                                    'nivel' => 'info',
                                    'peso' => \App\Services\Advocacia\CatalogoFontesAvulsas::PESO_NOTA,
                                    'rotulo' => 'Cobertura',
                                    'texto' => (function () {
                                        $t = app(\App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class)->montar()['tipos']['PJ'] ?? null;

                                        // Pesquisas ≠ tribunais (20/11/2026): "97 tribunais" eram 97 pesquisas em 58 tribunais.
                                        if (! $t) {
                                            return 'Tribunais pesquisados por estado.';
                                        }

                                        return $t['pesquisas'].' pesquisas'
                                            .(isset($t['tribunais']) ? ' em '.$t['tribunais'].' tribunais' : '')
                                            .', '.$t['estados'].' estados (CNPJ).';
                                    })(),
                                    'modal' => 'busca_nacional',
                                ]],
                                'esfera' => '',
                                // As pesquisas da busca saem por caminho próprio (medido em 19/11/2026 com
                                // `OrigemExecucao::de` em cada fonte de `fontesPara`): mesmo rodapé verde dos demais.
                                'origem_execucao' => [
                                    'tipo' => \App\Support\Consultas\OrigemExecucao::INTEGRACAO_DIRETA,
                                    'rotulo' => \App\Support\Consultas\OrigemExecucao::ROTULOS[\App\Support\Consultas\OrigemExecucao::INTEGRACAO_DIRETA],
                                    'texto' => 'Integração direta: a OficialData consulta os tribunais, sem intermediário.',
                                    'parcial' => false,
                                ],
                                '_grupo' => 'processual',
                                '_grupo_label' => $gruposFontes['processual']['label'] ?? 'Processos judiciais',
                            ]);
                        }
                    @endphp
                    <div id="fontes-grid" class="fontes-grid grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        @forelse($fontesOrdenadas as $fonte)
                                    @php $chaveGrupo = $fonte['_grupo']; $grupo = ['label' => $fonte['_grupo_label']]; @endphp
                                        @if(($fonte['estado'] ?? null) === 'restrita')
                                            <div class="fonte-opt odLinhaRestrita relative flex flex-col rounded-lg border px-3.5 py-3"
                                                 data-grupo="{{ $chaveGrupo }}" data-estado="restrita" data-esfera="{{ $fonte['esfera'] ?? '' }}"
                                                 data-busca="{{ $fonte['nome'] }} {{ $fonte['chave'] }}"
                                                 data-tipos-pessoa='@json($fonte['tipos_pessoa'] ?? ["PF", "PJ"])'
                                                 style="min-height:256px;padding:16px">
                                                <strong class="fonte-opt-nome">{{ $fonte['nome'] }}</strong>
                                                <span class="fonte-opt-descricao">{{ $fonte['descricao'] ?? '' }}</span>
                                                <div class="mt-auto"><x-acesso-restrito :nome="$fonte['nome']" :oferta="$fonte" /></div>
                                            </div>
                                            @continue
                                        @endif
                                        @php
                                            $documentosLabel = $fonte['documentos_aceitos_label'];
                                            $selecionavel = (bool) ($fonte['selecionavel'] ?? false);
                                            $orcamentoDisponivel = (bool) ($fonte['orcamento_disponivel'] ?? false);
                                            $tiposEmManutencao = (array) ($fonte['tipos_pessoa_em_manutencao'] ?? []);
                                        @endphp
                                        @php
                                            // Chips do card (linha única): manutenção por tipo + especificidades em
                                            // rótulo CURTO. Texto corrido dentro do card serrilhava a grade — a frase
                                            // inteira vive no `title` e no resultado. Ordem por PESO (não por ordem de
                                            // montagem): com UM slot, aparece o que muda a decisão de compra —
                                            // ação exigida > requisito de entrada > entrega não imediata > nota.
                                            $chips = [];
                                            foreach ($fonte['especificidades'] ?? [] as $esp) {
                                                $chips[] = [
                                                    'nivel' => $esp['nivel'] ?? 'info',
                                                    'peso' => (int) ($esp['peso'] ?? \App\Services\Advocacia\CatalogoFontesAvulsas::PESO_NOTA),
                                                    'rotulo' => $esp['rotulo'] ?? 'Observação',
                                                    'texto' => $esp['texto'] ?? '',
                                                    // Nome do painel que o chip abre no clique (cobertura que é lista).
                                                    // Sem repassar aqui, o chip cai no ramo de tooltip e o clique não faz nada.
                                                    'modal' => $esp['modal'] ?? '',
                                                ];
                                            }
                                            // Manutenção por tipo entra DEPOIS das especificidades: no empate de peso
                                            // (a ordem é estável) perde o slot para o requisito declarado da fonte.
                                            // A tarja de documentos do cabeçalho já mostra só os tipos que entram, e
                                            // "CPF indisponível" roubava a vaga de "Só MS, cível" e "Exige CIB".
                                            if ($selecionavel && $tiposEmManutencao !== []) {
                                                $tiposLabel = implode(' e ', array_map(fn ($tipo) => $tipo === 'PF' ? 'CPF' : 'CNPJ', $tiposEmManutencao));
                                                // `info`, não `atencao`: o âmbar é para o que EXIGE ação do usuário
                                                // (certificado, declaração LGPD). Aqui não há o que fazer.
                                                $chips[] = [
                                                    'nivel' => 'info',
                                                    'peso' => \App\Services\Advocacia\CatalogoFontesAvulsas::PESO_REQUISITO,
                                                    'rotulo' => $tiposLabel.' indisponível',
                                                    'texto' => 'Consulta indisponível para '.$tiposLabel.' no momento.',
                                                ];
                                            }
                                            // sortByDesc é estável (PHP 8): peso igual mantém a ordem declarada.
                                            $chips = collect($chips)->sortByDesc('peso')->values();
                                            // Desde 12/11/2026 a FACE do card não tem chip (desenho da vitrine de APIs): as
                                            // observações vão para o tooltip do nome, na MESMA ordem por peso — a que muda a
                                            // decisão de compra abre a lista. Só a cobertura que abre PAINEL continua clicável,
                                            // como ícone ao lado do estado: lista pesquisável não cabe num tooltip.
                                            $chipsPainel = $chips->filter(fn ($c) => isset($coberturaModais[$c['modal'] ?? '']))->values();
                                            $chipsComuns = $chips->reject(fn ($c) => isset($coberturaModais[$c['modal'] ?? '']))->values();
                                            // Tooltip do NOME (12/11/2026): o card ficou no desenho da vitrine de APIs
                                            // — marca, estado, categoria, nome, descrição, preço e origem —, e o que
                                            // saiu da face (documentos aceitos, observações, selo da Receita)
                                            // mora aqui, com a descrição inteira que o card corta em duas linhas.
                                            $cotaItem = $fonte['cota'] ?? $fonte['cota_cartorio'] ?? null;
                                            $seloCota = match (true) {
                                                ! empty($cotaItem['cheia']) => 'Excedente',
                                                ! empty($fonte['cartorio_na_localizacao']) && ! ($modoMonitoramento ?? false) => 'Na Localização',
                                                $cotaItem !== null => 'Na Cota',
                                                ! empty($fonte['incluso_no_plano']) => 'Incluso',
                                                $selecionavel && isset($fonte['preco']) && (float) $fonte['preco'] === 0.0
                                                    && empty($fonte['preco_sob_consulta']) && empty($fonte['solicita_orcamento']) => 'Grátis',
                                                default => 'À Parte',
                                            };
                                            // Cota e grátis vão no selo de consumo do rodapé, com o contador.
                                            $classificacaoVisivel = ! in_array($seloCota, ['Excedente', 'Na Cota', 'Grátis'], true);
                                            $tituloCota = $cotaItem['rotulo'] ?? match ($seloCota) {
                                                'Incluso' => 'Incluída no plano sem consumir cota',
                                                'Grátis' => 'Consulta gratuita',
                                                default => 'Consulta à parte, fora da cota',
                                            };
                                            $tooltipNome = collect([
                                                $fonte['descricao'] ?? null,
                                                'Aceita: '.$documentosLabel.'. '.$tituloCota,
                                                $chipsComuns->isNotEmpty()
                                                    ? "Observações:\n".$chipsComuns->map(fn ($c) => '· '.$c['rotulo'].($c['texto'] !== '' ? ' - '.$c['texto'] : ''))->implode("\n")
                                                    : null,
                                                ! empty($fonte['dados_receita']) ? 'Usa dados da Receita: '.$fonte['dados_receita']['texto'] : null,
                                                $selecionavel ? null : ($fonte['motivo_manutencao'] ?? null),
                                            ])->filter()->implode("\n\n");
                                            $origem = $fonte['origem_execucao'] ?? null;
                                            $origemExterna = ($origem['tipo'] ?? null) === \App\Support\Consultas\OrigemExecucao::FORNECEDOR_EXTERNO;
                                            // Ponto do rodapé, hex inline (regra do design system). Verde = caminho nosso
                                            // na origem, roxo = base nossa, âmbar = terceiro no meio.
                                            $corOrigem = [
                                                \App\Support\Consultas\OrigemExecucao::INTEGRACAO_DIRETA => '#10b981',
                                                \App\Support\Consultas\OrigemExecucao::BASE_PROPRIA => '#8b5cf6',
                                                \App\Support\Consultas\OrigemExecucao::FORNECEDOR_EXTERNO => '#f59e0b',
                                            ][$origem['tipo'] ?? ''] ?? '#9ca3af';
                                        @endphp
                                        {{-- 🔴 `min-height` 256px, e o número não é enfeite: o CONTEÚDO já deixa o card com
                                             227–229px em 1440 (medido em 158 cards). Piso abaixo disso não muda nada na tela —
                                             232px somou 3 a 5px em 146 deles e ninguém viu diferença (2026-09-17). Para o card
                                             ficar mais alto de verdade o piso tem de passar da altura do conteúdo com folga;
                                             o espaço extra cai entre a descrição e o rodapé, que é `mt-auto`. --}}
                                        {{-- Card do catálogo. Altura mínima com crescimento pelo conteúdo.
                                             A categoria não encolhe; a grade alinha os vizinhos.
                                             Nome e descrição mantêm o limite de duas linhas.
                                             Tudo que for cortado continua no tooltip (`data-tip`,
                                             desenhado pelo consulta-fontes.js — o `title` nativo não
                                             aparecia dentro do card). Delay maior que o dos badges: o
                                             card cobre a área toda e a caixa piscaria a cada
                                             movimento do mouse pela grade. --}}
                                        @php
                                            $estado = $fonte['estado'] ?? 'manutencao';
                                            $logoOrgao = $fonte['orgao_logo'] ?? null;
                                            $fundoLogoOrgao = $fonte['orgao_logo_fundo'] ?? '#ffffff';
                                            $nomeOrgao = $fonte['orgao_nome'] ?? null;
                                            $siglaOrgao = \App\Support\SiglaFonte::de($fonte['chave'], $fonte['nome']);
                                            $estadoCor = [
                                                'disponivel' => ['#ecfdf5', '#047857', '#a7f3d0'],
                                                'indisponivel' => ['#f3f4f6', '#4b5563', '#e5e7eb'],
                                                'manutencao' => ['#fffbeb', '#b45309', '#fde68a'],
                                                'em_breve' => ['var(--ui-tint-action-bg)', 'var(--ui-tint-action-text)', 'var(--ui-tint-action-border)'],
                                                'orcamento' => ['var(--ui-tint-action-bg)', 'var(--ui-tint-action-text)', 'var(--ui-tint-action-border)'],
                                            ][$estado] ?? ['#fffbeb', '#b45309', '#fde68a'];
                                            // Rótulo do canto superior direito: "Ativa"/"Pausada", como na vitrine de
                                            // APIs. Só o CARD troca a palavra — `ESTADO_LABEL` segue igual na landing e
                                            // nos PDFs. Sem depósito não é pausa da origem, e o card não pode dizer que é.
                                            $rotuloEstado = match (true) {
                                                $estado === 'disponivel' => 'Ativa',
                                                // RI Digital aberto pela tela própria, com preço no card (02/12/2026).
                                                $estado === 'orcamento' && isset($fonte['preco_taxa']) => 'Ativa',
                                                $estado === 'indisponivel' && ($fonte['motivo_manutencao'] ?? null) === \App\Support\Consultas\ExigeDeposito::MOTIVO => 'Requer depósito',
                                                $estado === 'indisponivel' => 'Pausada',
                                                default => $fonte['estado_label'] ?? 'Em manutenção',
                                            };
                                            $motivoEstado = $selecionavel ? null : ($fonte['motivo_manutencao'] ?? null);
                                        @endphp
                                        <label class="fonte-opt {{ $selecionavel ? 'fonte-opt--selecionavel border-gray-300 cursor-pointer' : ($orcamentoDisponivel ? 'border-gray-300' : 'border-gray-200 cursor-not-allowed bg-gray-50') }} relative flex flex-col overflow-hidden rounded-lg border px-3.5 py-3"
                                               style="--fonte-cor:{{ $corCategoria($chaveGrupo) }};min-height:256px;padding:16px"
                                               data-grupo="{{ $chaveGrupo }}"
                                               {{-- O índice é DOIS, não um. `data-busca` é o que IDENTIFICA a fonte — nome,
                                                    chave, órgão por extenso, UF de escopo e os sinônimos de
                                                    `advocacia.busca_sinonimos`. Nenhum deles é prosa: cada palavra ali está
                                                    porque alguém procuraria a fonte por ela ("receita federal", "meio
                                                    ambiente", "carro", "dinheiro esquecido", "MG"), e o nome do card costuma
                                                    trazer só a sigla que o órgão deu.

                                                    `data-busca-extra` é o que a fonte MENCIONA — descrição, categoria, esfera e
                                                    a lista de cobertura. Palavra de prosa casa com meio catálogo: "cadastro"
                                                    achava 21 fontes e 12 delas só porque a frase da descrição ou o rótulo da
                                                    categoria ("Pessoa física") tinham a palavra. O JS só desce para este
                                                    segundo índice quando o primeiro devolve ZERO, e avisa na tela que desceu —
                                                    ver `catalogo-fontes.js`. Assim "Piumhi" continua achando a CND Municipal
                                                    pela cobertura (~900 bytes de cidades num card), sem que a cobertura
                                                    concorra com o nome quando o nome já respondeu. --}}
                                               data-busca="{{ \Illuminate\Support\Str::ascii(mb_strtolower(collect([$fonte['nome'], $fonte['chave'], $fonte['orgao_nome'] ?? null, implode(' ', (array) (config('advocacia.catalogo_fontes.'.$fonte['chave'].'.uf_escopo') ?? [])), config('advocacia.busca_sinonimos.'.$fonte['chave'])])->filter()->implode(' '))) }}"
                                               data-busca-extra="{{ \Illuminate\Support\Str::ascii(mb_strtolower(collect([$fonte['descricao'] ?? null, $grupo['label'], $fonte['esfera_label'] ?? null, $coberturaBusca[$fonte['chave']] ?? null])->filter()->implode(' '))) }}"
                                               data-estado="{{ $estado }}"
                                               data-esfera="{{ $fonte['esfera'] ?? '' }}"
                                               {{-- Tipos de alvo a que a TELA oferece a fonte: a busca que acha o CPF
                                                    pelo nome não se oferece a alvo que já é um CPF (conversa 50, 26/11/2026). --}}
                                               data-tipos-pessoa='@json(\App\Support\Consultas\DescobreDocumento::tiposDeOferta($fonte['chave'], $fonte['tipos_pessoa']))'
                                               data-tipos-planejados='@json(\App\Support\Consultas\DescobreDocumento::tiposDeOferta($fonte['chave'], $fonte['tipos_pessoa_planejados']))'
                                               data-selecionavel-base="{{ $selecionavel ? '1' : '0' }}"
                                               data-documentos-label="{{ $documentosLabel }}">
                                            {{-- Card no desenho da vitrine de APIs (referência do Felipe, 12/11/2026): marca grande
                                                 à esquerda; à direita o ESTADO e, embaixo, o selo de fornecedor externo. Categoria,
                                                 nome com tooltip, descrição prévia; no rodapé o preço (riscado/cota, como sempre) e a
                                                 ORIGEM do dado. Classificação comercial visível; documentos aceitos e selo
                                                 da Receita continuam no tooltip do nome. --}}
                                            <span class="fonte-opt-topo" style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px">
                                                {{-- Marca institucional hospedada localmente. A placa de sigla fica atrás da imagem e
                                                     atende fontes multi-origem; se o asset não carregar, o card segue identificável. --}}
                                                <span class="fonte-opt-logo relative flex flex-shrink-0 items-center justify-center overflow-hidden border"
                                                      data-orgao-logo="{{ $logoOrgao ? 'institucional' : 'monograma' }}"
                                                      @if($nomeOrgao) title="{{ $nomeOrgao }}" aria-label="{{ $nomeOrgao }}" @else aria-hidden="true" @endif
                                                      style="width:56px;height:56px;border-radius:12px;background-color:{{ $logoOrgao ? $fundoLogoOrgao : $corCategoria($chaveGrupo) }};border-color:{{ $logoOrgao ? 'var(--ui-border-soft)' : 'rgba(0,0,0,0.22)' }};{{ $selecionavel || $orcamentoDisponivel ? '' : 'opacity:0.55;' }}">
                                                    <x-marca-fonte data-orgao-sigla :sigla="$siglaOrgao"
                                                                   :cor="$corCategoria($chaveGrupo)" :px="56" :raio="0"
                                                                   style="position:absolute;inset:0;width:100%;height:100%" />
                                                    @if($logoOrgao)
                                                        <img src="{{ asset(\App\Support\LogoMiniatura::caminho($logoOrgao)) }}" alt="" loading="lazy" decoding="async"
                                                             onerror="this.hidden=true"
                                                             class="relative z-10 h-full w-full object-contain"
                                                             style="padding:6px;background-color:{{ $fundoLogoOrgao }}">
                                                    @endif
                                                </span>
                                                <span style="display:flex;min-width:0;flex-direction:column;align-items:flex-end;gap:6px">
                                                    <span class="fonte-opt-selos">
                                                        @if($classificacaoVisivel)
                                                            <span class="fonte-opt-classificacao" style="background-color:var(--ui-surface-muted)"
                                                                  title="{{ $tituloCota }}">{{ $seloCota }}</span>
                                                        @endif
                                                        @if(\App\Support\Consultas\AcordoComercial::ehRepasse($fonte['chave']))
                                                            <span class="fonte-opt-repasse" style="background-color:var(--ui-surface-muted)">Emolumentos</span>
                                                        @endif
                                                        {{-- Cobertura que é LISTA (municípios, TRFs, cartórios) ou MAPA de UFs vira ícone ao lado
                                                             do estado: abre o painel pesquisável. `preventDefault` + `stopPropagation` são
                                                             obrigatórios — o botão vive dentro do <label> do checkbox e, sem eles, abrir a
                                                             lista marcaria a fonte. --}}
                                                        @if(! ($fonte['preco_sob_consulta'] ?? false) && ! isset($fonte['preco_taxa']))
                                                            @foreach($chipsPainel as $chip)
                                                                @php $painel = $coberturaModais[$chip['modal']]; @endphp
                                                                @php $ehMapa = ($painel['icone'] ?? null) === 'mapa'; @endphp
                                                                <button type="button" class="fonte-opt-cobertura-btn"
                                                                        onclick="event.preventDefault();event.stopPropagation();window.{{ $painel['fn'] }}&&window.{{ $painel['fn'] }}({{ isset($painel['arg']) ? "'".$painel['arg']."'" : '' }})"
                                                                        data-tip-titulo="{{ $painel['rotulo'] ?? $chip['rotulo'] }}"
                                                                        data-tip="{{ $chip['texto'] }} {{ $painel['dica'] }}"
                                                                        aria-label="{{ ($painel['rotulo'] ?? $chip['rotulo']).($ehMapa ? ': ver o mapa' : ': ver a lista') }}">
                                                                    @if($ehMapa)
                                                                        <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 20l-5.4 1.8a1 1 0 01-1.3-1V5.4a1 1 0 01.7-1L9 2.6m0 17.4l6-2.4m-6 2.4V2.6m6 15l5.4 1.8a1 1 0 001.3-1V3.6a1 1 0 00-.7-1L15 1.2m0 16.4V1.2m0 0L9 2.6"/></svg>
                                                                    @else
                                                                        <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01"/></svg>
                                                                    @endif
                                                                    <span class="fonte-opt-cobertura-rotulo" aria-hidden="true">{{ $ehMapa ? 'Mapa' : 'Lista' }}</span>
                                                                </button>
                                                            @endforeach
                                                            @if(($fonte['cobertura_uf'] ?? null) !== null)
                                                                @php
                                                                    $cob = $fonte['cobertura_uf'];
                                                                    // 🔴 Texto montado em PHP, não com `@if` dentro do atributo: `palavra@endif`
                                                                    // não é reconhecido pelo compilador do Blade e derruba a view inteira.
                                                                    $dicaMapa = $cob['disponivel'].($cob['disponivel'] === 1 ? ' estado atendido' : ' estados atendidos')
                                                                        .($cob['homologacao'] ? ', '.$cob['homologacao'].' em homologação' : '')
                                                                        .'. Clique para ver o mapa.';
                                                                @endphp
                                                                <button type="button" class="fonte-opt-cobertura-btn"
                                                                        onclick="event.preventDefault();event.stopPropagation();window.abrirMapaUf&&window.abrirMapaUf(@js($fonte['chave']))"
                                                                        data-tip-titulo="Disponibilidade por estado"
                                                                        data-tip="{{ $dicaMapa }}"
                                                                        aria-label="Ver o mapa de disponibilidade por estado">
                                                                    <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 20l-5.4 1.8a1 1 0 01-1.3-1V5.4a1 1 0 01.7-1L9 2.6m0 17.4l6-2.4m-6 2.4V2.6m6 15l5.4 1.8a1 1 0 001.3-1V3.6a1 1 0 00-.7-1L15 1.2m0 16.4V1.2m0 0L9 2.6"/></svg>
                                                                    <span class="fonte-opt-cobertura-rotulo" aria-hidden="true">Mapa</span>
                                                                </button>
                                                            @endif
                                                        @endif
                                                        {{-- Hex inline: Tailwind v4 compila cor em oklch e não renderiza em todo browser
                                                             (regra do design system). Fora do ar, o motivo vem no tooltip do próprio estado. --}}
                                                        <span class="fonte-opt-estado flex-shrink-0 whitespace-nowrap rounded-full border font-semibold"
                                                              @if($motivoEstado) data-tip-titulo="{{ $rotuloEstado }}" data-tip="{{ $motivoEstado }}" @endif
                                                              style="padding:2px 10px;background-color:{{ $estadoCor[0] }};color:{{ $estadoCor[1] }};border-color:{{ $estadoCor[2] }};font-size:14px;line-height:1.4">{{ $rotuloEstado }}</span>
                                                        {{-- Card marcado troca o estado por "Selecionada ✕" no MESMO lugar (hover: "Remover").
                                                             Troca por CSS, lendo `data-selecionada` do `pintarCards`. --}}
                                                        @if($selecionavel)
                                                            <span class="fonte-opt-selecionada" aria-hidden="true">
                                                                <span class="fonte-opt-selecionada-sim">Selecionada</span><span class="fonte-opt-selecionada-remover">Remover</span>
                                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
                                                            </span>
                                                        @endif
                                                    </span>
                                                    {{-- Selo de fornecedor externo: o MESMO texto do rodapé (`OrigemExecucao::de`). Tokens,
                                                         não hex: segue o tema sem regra em `dark-theme.css` (par medido no selo da Receita). --}}
                                                    @if($origemExterna)
                                                        <span class="fonte-opt-fornecedor flex flex-shrink-0 cursor-default items-center whitespace-nowrap border font-semibold"
                                                              data-tip-titulo="{{ $origem['rotulo'] }}" data-tip="{{ $origem['texto'] }}"
                                                              style="gap:6px;padding:2px 8px;border-radius:6px;background-color:var(--ui-surface-strong);color:var(--ui-text-soft);border-color:var(--ui-border);font-size:14px;line-height:1.4">
                                                            <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0"><path stroke-linecap="round" stroke-linejoin="round" d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 01-1 1H5a1 1 0 01-1-1V7a1 1 0 011-1h5"/></svg>
                                                            Fornecedor externo
                                                        </span>
                                                    @endif
                                                    {{-- ✓ de marcado: o JS (`pintarCards`) ainda o liga; o CSS do topo o esconde quando a
                                                         pílula "Selecionada" aparece. --}}
                                                    <span class="fonte-opt-marca hidden h-4 w-4 flex-shrink-0 items-center justify-center rounded-full"
                                                          style="background-color:var(--ui-action)" aria-hidden="true">
                                                        <svg class="h-2.5 w-2.5 text-white" fill="none" stroke="currentColor" stroke-width="3.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path></svg>
                                                    </span>
                                                    {{-- 🔴 O input CONTINUA no DOM: é ele que guarda a seleção
                                                         (`input[name="fontes[]"]:checked` alimenta preço, payload do
                                                         executar e gate da trilha) — some só da tela. Padrão
                                                         visually-hidden (clip), não `display:none` nem
                                                         `visibility:hidden`: assim segue focável pelo teclado e
                                                         anunciado por leitor de tela, com o `<label>` como rótulo. --}}
                                                    <input type="checkbox" name="fontes[]" value="{{ $fonte['chave'] }}" data-preco="{{ $fonte['preco'] }}" data-nome="{{ $fonte['nome'] }}"
                                                           data-tipos-pessoa='@json(\App\Support\Consultas\DescobreDocumento::tiposDeOferta($fonte['chave'], $fonte['tipos_pessoa']))' data-documentos-label="{{ $documentosLabel }}"
                                                           data-requisitos-pf='@json($fonte['requisitos_pf'])'
                                                           data-requisitos-alvo='@json($fonte['requisitos_alvo'])'
                                                           {{-- Grupos alternativos de documento de identidade (RG × CIN):
                                                                lista de listas — cada grupo é um ramo, satisfeito quando
                                                                TODOS os seus campos vêm preenchidos; a fonte libera com
                                                                PELO MENOS UM grupo completo. Espelha
                                                                `advocacia.requisitos_pf_alternativos` (mesma fonte do
                                                                backend), nunca inventar regra própria aqui. --}}
                                                           data-requisitos-pf-alternativos='@json($fonte['requisitos_pf_alternativos'] ?? [])'
                                                           {{-- Campos de "onde consultar" que esta fonte honra (UF, município).
                                                                Diferente de `requisitos-*`: NÃO travam o Executar — em branco
                                                                vale o cadastro do alvo, como sempre valeu. --}}
                                                           data-escopo-territorial='@json($fonte['escopo_territorial'] ?? [])'
                                                           data-municipio-obrigatorio='@json($fonte['municipio_obrigatorio'] ?? null)'
                                                           data-sensivel="{{ !empty($fonte['sensivel']) ? '1' : '0' }}"
                                                           {{-- PESQUISA processual ≠ CERTIDÃO. O grupo é a autoridade (config
                                                                advocacia.grupos.processual); a revisão da etapa 3 lê esta flag
                                                                para avisar ANTES de cobrar, que é o último momento em que o
                                                                usuário ainda pode desmarcar. --}}
                                                           data-pesquisa-processual="{{ $chaveGrupo === 'processual' ? '1' : '0' }}"
                                                           {{-- Preço de repasse: o `data-preco` é PISO, não valor final. --}}
                                                           data-preco-a-partir-de="{{ !empty($fonte['preco_a_partir_de']) ? '1' : '0' }}"
                                                           {{-- Cota do plano para a soma local (rodapé e etapa 2): eixo, o que sobra dele e
                                                                o peso. A tela aloca como a revisão (`FranquiaCota::alocar`). --}}
                                                           @if($cotaItem !== null)
                                                               data-cota-eixo="{{ $cotaItem['eixo'] }}" data-cota-restante="{{ $cotaItem['restante'] }}" data-cota-peso="{{ $cotaItem['peso'] }}"
                                                               data-cota-usado="{{ $cotaItem['usado'] }}" data-cota-limite="{{ $cotaItem['limite'] }}"
                                                               data-cota-rotulo="{{ $cotaItem['rotulo'] }}" data-cota-bloco="{{ $cotaItem['tamanho_bloco'] }}"
                                                               data-cota-cartorio="{{ (int) $cotaItem['cartorio'] }}" data-cota-diaria="{{ (int) $cotaItem['diaria'] }}"
                                                           @endif
                                                           {{ $selecionavel ? '' : 'disabled' }}
                                                           style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0">
                                                </span>
                                            </span>
                                            {{-- Categoria em caixa alta, como na vitrine de APIs. --}}
                                            <span class="fonte-opt-categoria font-semibold uppercase" style="display:block;margin-top:14px;flex-shrink:0;color:var(--ui-text-muted);font-size:14px;letter-spacing:0.04em;line-height:1.4;overflow-wrap:anywhere">{{ $grupo['label'] }}</span>
                                            {{-- Nome com tooltip: título = nome inteiro; corpo = descrição completa, documentos aceitos,
                                                 classificação, selo da Receita e, fora do ar, o motivo. Caixa de 2 linhas SEMPRE: alinha
                                                 descrição e rodapé entre cards vizinhos. Clamp INLINE: `line-clamp-*` perde pro `block`
                                                 na ordem do CSS buildado. --}}
                                            <span class="fonte-opt-nome block text-base font-semibold {{ $selecionavel || $orcamentoDisponivel ? 'text-gray-900' : 'text-gray-600' }} leading-tight"
                                                  data-tip-titulo="{{ $fonte['nome'] }}" data-tip="{{ $tooltipNome }}" data-tip-delay="300"
                                                  style="margin-top:6px;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;min-height:40px;flex-shrink:0">{{ $fonte['nome'] }}</span>
                                            @if($fonte['beta'] ?? false)
                                                <span class="fonte-opt-beta" style="align-self:flex-start;margin-top:4px;padding:1px 8px;border-radius:999px;font-size:12px;font-weight:600;line-height:20px;background-color:var(--ui-tint-action-bg);color:var(--ui-tint-action-text);border:1px solid var(--ui-tint-action-border)">Beta</span>
                                            @endif
                                            @if(!empty($fonte['descricao']))
                                                {{-- `flex-shrink:0` é o que impede o corte NO MEIO da
                                                     linha: como item de uma coluna flex de altura fixa,
                                                     a caixa era espremida abaixo da altura que o clamp
                                                     já tinha decidido mostrar, e o `overflow:hidden`
                                                     fatiava a última linha na horizontal. --}}
                                                <span class="fonte-opt-descricao text-sm leading-snug text-gray-500"
                                                      style="margin-top:10px;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;flex-shrink:0">{{ $fonte['descricao'] }}</span>
                                            @endif
                                            @if(!empty($fonte['cartorio_na_localizacao']) && !($modoMonitoramento ?? false))
                                                <span class="mt-1 text-sm leading-snug" style="color:var(--ui-text-muted);flex-shrink:0">Na cota de localização, só o emolumento do cartório.</span>
                                            @endif
                                            {{-- Cobertura desta consulta na seleção de alvos ("Roda em 8 de 11 alvos").
                                                 Só aparece quando a cobertura é PARCIAL — antes, a fonte que não servia
                                                 a todos os alvos era desmarcada em silêncio, e a única pista era um
                                                 aviso mandando o usuário separar os alvos na mão. Preenchida pelo
                                                 `atualizarCompatibilidade`; fica vazia no monitoramento, que não tem
                                                 seleção de alvos nesta etapa.
                                                 docs/plataforma/camada-consultas/aplicabilidade-por-alvo.md --}}
                                            <span class="fonte-opt-cobertura mt-1 hidden text-sm font-semibold leading-snug"
                                                  style="color:var(--ui-tint-amber-text);flex-shrink:0"></span>

                                            {{-- Espaço que cresce: o rodapé assenta no fundo do card e a régua fica alinhada entre os
                                                 vizinhos da linha, com pelo menos 16px depois da descrição. --}}
                                            <span aria-hidden="true" style="flex:1 0 16px"></span>
                                            {{-- Rodapé: preço à esquerda (riscado, "na cota", desconto — o mesmo `$precoLabel` de sempre)
                                                 e a ORIGEM do dado à direita: base própria, integração direta ou fornecedor externo
                                                 (`OrigemExecucao`). Sem espaço, a origem desce de linha e fica à direita. --}}
                                            <span class="fonte-opt-rodape flex flex-shrink-0 flex-wrap items-center justify-between border-t border-gray-100" style="column-gap:12px;row-gap:4px;padding-top:12px">
                                                <span style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;min-width:{{ ! empty($fonte['cota']) ? 'min-content' : '0' }}">
                                                <span class="fonte-opt-preco flex-shrink-0 text-sm leading-tight">
                                                    @if(isset($fonte['preco_taxa']))
                                                        {{-- RI Digital (02/12/2026): o NOSSO preço é a taxa; o valor do cartório vem depois do pedido.
                                                             Em breve leva "previsto"; aberto leva o botão para a tela própria. Detalhe no tooltip. --}}
                                                        @php $abertoNaTela = ($fonte['orcamento_disponivel'] ?? false) && ! ($modoMonitoramento ?? false); @endphp
                                                        <span class="cursor-default" style="display:flex;flex-direction:column;gap:2px" data-tip-titulo="{{ $fonte['estado'] === 'em_breve' ? 'Preço previsto' : 'Preço' }}" data-tip="{{ $fonte['preco_previsto'] }}">
                                                            <span>
                                                                @if($fonte['estado'] === 'em_breve')<span class="text-sm text-gray-500">previsto </span>@endif
                                                                <strong class="text-[15px] font-bold text-gray-900">{{ \App\Support\Dinheiro::brl((float) $fonte['preco_taxa']) }}</strong>
                                                                @if($fonte['preco_cartorio'])<span class="text-sm text-gray-500"> + cartório</span>@endif
                                                            </span>
                                                            @if($fonte['preco_cartorio'])<span class="text-sm text-gray-500" style="display:block;max-width:13rem;white-space:normal">valor do cartório informado após o pedido</span>@endif
                                                        </span>
                                                        @if($abertoNaTela)
                                                            <a href="{{ $fonte['orcamento_url'] }}" data-link class="tjgo-orcamento-link font-semibold underline" style="color:var(--ui-action);display:inline-flex;align-items:center;min-height:44px">Ver preço e pedir</a>
                                                        @endif
                                                    @elseif($fonte['preco_sob_consulta'] ?? false)
                                                        @if(($fonte['orcamento_disponivel'] ?? false) && ! ($modoMonitoramento ?? false))
                                                            <a href="{{ $fonte['orcamento_url'] ?? route('app.consulta.tjgo-assistidas', ['fonte' => $fonte['chave']]) }}" data-link class="tjgo-orcamento-link font-semibold underline" style="color:var(--ui-action);display:inline-flex;align-items:center;min-height:44px">Solicitar orçamento</a>
                                                        @else
                                                            <strong>Sob consulta</strong>
                                                        @endif
                                                    @elseif(! empty($fonte['cota_cartorio']) && ! ($modoMonitoramento ?? false))
                                                        <x-selo-consumo :cota="$fonte['cota_cartorio']" />
                                                    @elseif(! empty($fonte['cota']))
                                                        <x-consultas.contador-cota :cota="$fonte['cota']" />
                                                    @elseif($capFonte = $fonte['cap_gratuito'] ?? null)
                                                        {{-- Grátis do dia, contadas no servidor. Voltam amanhã; quem assina não tem limite. --}}
                                                        <x-selo-consumo tipo="gratis" :cota="['usado' => $capFonte['limite'] - $capFonte['restantes'], 'limite' => $capFonte['limite']]" />
                                                    @elseif($seloCota === 'Grátis')
                                                        <x-selo-consumo tipo="ilimitado" />
                                                    @else
                                                        @if(($fonte['cartorio_na_localizacao'] ?? false) && !($modoMonitoramento ?? false))
                                                            <span style="color:var(--ui-text-muted)">Preço avulso</span><br>
                                                        @endif
                                                        {!! $precoLabel($fonte['preco'], (bool) ($fonte['preco_a_partir_de'] ?? false), $fonte['preco_cheio'] ?? null, (float) ($fonte['desconto_plano_percentual'] ?? 0), (bool) ($fonte['incluso_no_plano'] ?? false)) !!}
                                                    @endif
                                                </span>
                                                </span>
                                                @if($origem)
                                                    <span class="fonte-opt-origem flex flex-shrink-0 cursor-default items-center whitespace-nowrap"
                                                          data-tip-titulo="{{ $origem['rotulo'] }}" data-tip="{{ $origem['texto'] }}"
                                                          style="gap:6px;margin-left:auto;font-size:14px;line-height:1.4;color:var(--ui-text-muted)">
                                                        <span aria-hidden="true" style="width:7px;height:7px;flex-shrink:0;border-radius:9999px;background-color:{{ $corOrigem }}"></span>{{ $origem['rotulo'] }}
                                                    </span>
                                                @endif
                                            </span>
                                        </label>
                        @empty
                            <p class="text-sm text-gray-500">Nenhuma consulta disponível no momento. Tente novamente mais tarde.</p>
                        @endforelse
                    </div>
                    <p id="consultas-filtro-vazio" class="hidden rounded-lg border border-dashed border-gray-300 px-4 py-8 text-center text-sm text-gray-500">
                        Nenhuma consulta corresponde aos filtros. <button type="button" class="consulta-filtro-limpar-inline font-semibold text-gray-700 underline hover:text-gray-900">Limpar filtros</button>
                    </p>
                    {{-- Paginação: 20 por página no desktop e 10 no celular. Existe porque o catálogo
                         são ~90 cards, e rolar 90 para achar um é pior que filtrar — mas o filtro só
                         ajuda quem já sabe o nome. Os números são desenhados pelo JS
                         (`renderPaginacao`), que é quem sabe quantos sobraram depois do filtro.
                         🔴 Consulta MARCADA continua marcada fora da página: a seleção é dos
                         checkboxes, não do que está pintado — trocar de página nunca desmarca. --}}
                    {{-- Anatomia da paginação segue o padrão do design system
                         (docs/plataforma/design-system/README.md § Paginação): container com régua,
                         info em 10px uppercase, botões 10px e o ativo no navy da ação (#1e4679) inline. --}}
                    <div id="catalogo-paginacao" class="mt-4 hidden flex-wrap items-center justify-between gap-2 border-t border-gray-300 px-0 py-3 sm:gap-3 sm:px-4">
                        <p id="catalogo-paginacao-info" class="w-full text-center text-sm text-gray-500 sm:w-auto sm:text-left" aria-live="polite"></p>
                        <div id="catalogo-paginacao-botoes" class="flex w-full items-center justify-between gap-1 sm:w-auto sm:justify-start"></div>
                    </div>
                </div>
                </div>
            </div>
            </div>
            @if($fluxoPorAlvo ?? false)</div>@endif
        </section>

{{-- ── CSS DOS CARDS DE KIT ──────────────────────────────────────────────────────────
     Vive aqui, e não numa classe utilitária, porque classe Tailwind NOVA só existe depois
     de `npm run build` — regra do design system, a mesma razão pela qual as cores saem em
     hex inline no resto desta tela (Tailwind v4 compila cor em oklch).

     A linguagem é a do card de fonte (`.fonte-opt`, em `fontes.blade.php`): trilho de cor
     no topo, sombra rasa, elevação no hover. O kit é a aba que vende o ticket maior e era
     a única grade chapada da etapa.

     Seleção: o JS (`marcarPlanoAtivo`) revela o `.plano-check` e pinta a bolinha. O `:has()`
     lê esse mesmo sinal — nada de classe de estado nova para o JS manter. Onde `:has()` não
     existir, sobra o `bg-gray-50` que o JS já aplicava: degrada para o que era antes. --}}

{{-- Mapa de disponibilidade por estado. Mora aqui, e não no painel de coberturas (que é carregado
     por rota separada), porque precisa de `$gruposFontes` — a tabela do mapa acompanha exatamente
     as fontes que a grade desenhou, e assim nunca carrega cobertura de card que o usuário não vê. --}}
@include('autenticado.consulta.partials._catalogo-mapa-uf')
