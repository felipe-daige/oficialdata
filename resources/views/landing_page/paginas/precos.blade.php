@php
    $pricingData = $pricingData ?? [];
    // copy sedutora 2026-10 (task-8): a vitrine de cards vende só os 4 tiers pagos — o Gratuito
    // continua existindo no sistema (seeder, cobrança, cadastro), só sai do cartão e da matriz
    // comparativa pública. "Comece grátis" permanece no CTA e no bônus, não num card. Filtrado
    // aqui (não no controller) porque as duas coleções já chegam prontas do controller e esta view
    // é quem decide o que vira cartão.
    $subscriptionPlans = collect($subscriptionPlans ?? [])->reject(fn ($plano) => $plano->codigo === 'free')->values();
    $matrizColunas = collect($matrizColunas ?? [])->reject(fn ($col, $codigo) => $codigo === 'free')->all();
    $clearancePricing = $clearancePricing ?? ['batch_basic' => 1.00, 'search' => 1.00, 'search_enabled' => false, 'full_enabled' => false];
    $minimumDeposit = (float) ($pricingData['minimum_deposit'] ?? 100);

    // Bônus de qualificação (2026-09-30): o cadastro não concede trial. Teto = formulário +
    // atendimento; prazo = validade do saldo promocional. Ver docs/produtos/bonus-qualificacao.md.
    $trialBalance = \App\Support\TrialOferta::maximo();
    $bonusFormulario = (float) config('bonus_qualificacao.valor_formulario');
    $trialDays = (int) config('bonus_qualificacao.validade_dias');
    $firstPaidPlan = $subscriptionPlans->first(fn ($plan) => $plan->codigo !== 'free' && $plan->codigo !== 'enterprise');
    // "menos de R$ X por dia" (copy sedutora 2026-10, task-8): arredonda PARA CIMA no centavo de
    // exibição — a linha nunca promete um valor menor do que o real. 47/30 = 1,566... exibe
    // "menos de R$ 1,60", nunca o chão exato "menos de R$ 1,57".
    $precoDiaHeroArredondado = $firstPaidPlan
        ? ceil(($firstPaidPlan->preco_mensal_centavos / 100 / 30) * 10) / 10
        : 0;
    $totalFontes = \App\Support\Landing\ResumoFontesPublicas::totalDisponivel();
    $totalGruposFontes = \App\Support\Landing\ResumoFontesPublicas::totalGrupos();
    // O catálogo com PREÇO POR FONTE já existe e é público: é o mesmo modal da `/consulta`
    // (`ResumoFontesPublicas::catalogoPublico()` + `partials/modal-catalogo`). A página de preço
    // reusa, não recria — duas listas de fonte divergiriam no primeiro slug novo.
    $catalogoFontes = \App\Support\Landing\ResumoFontesPublicas::catalogoPublico();
    $catalogoFontesPj = count(\App\Support\Landing\ResumoFontesPublicas::catalogoPublico('PJ'));
    $catalogoFontesPf = count(\App\Support\Landing\ResumoFontesPublicas::catalogoPublico('PF'));
    // Kits = preço REAL de `consulta_kits` (o mesmo `resumoKit` do admin e da tela autenticada).
    // A escada por CNPJ é kit de sistema desde a migração à la carte — por isso a seção
    // "03 — Consultas por CNPJ", que lia `monitoramento_planos`, foi apagada em 2026-08-19:
    // anunciava R$ 3/4/5 enquanto a cobrança praticava R$ 1/3/5.
    $kitsPublicos = \App\Support\Landing\ResumoFontesPublicas::kitsPublicos();
    // Piso REAL do catálogo (fonte grátis não conta como "a partir de"): é a única âncora de preço
    // honesta para o hero — a menor linha que a cobrança pratica hoje.
    $menorPrecoFonte = (float) (collect($catalogoFontes)->where('preco', '>', 0)->min('preco') ?? 0);
    // Preço ÚNICO por verificação desde 2026-08-18 — a escada de volume (R$ 15 → R$ 12) não
    // existe mais. Lê do mesmo config que a cobrança usa: número de landing divergindo da fatura
    // é promessa quebrada na primeira conta.
    $precoVerificacao = (float) config('monitoramento_processos.preco.por_varredura', \App\Models\Processo::PRECO_VARREDURA);
    $verificacoesMes = \App\Services\Monitoramento\PrecoMonitoramento::DIAS_DO_MES;
    $vigilanciaLigada = (bool) config('monitoramento_processos.vigilancia_parte.habilitada');
    // A vigilância tem PREÇO POR CADÊNCIA desde 2026-08-18 (R$ 7 diário … R$ 1 mensal). A manchete
    // usa o piso — é o número que responde "quanto custa começar" — e a linha de baixo diz o teto,
    // senão "a partir de" vira armadilha na hora de contratar o ritmo que o cliente quer.
    $precosVigilancia = app(\App\Services\Monitoramento\VigilanciaPartes::class)->cadencias();
    $precoVigilancia = $precosVigilancia ? min(array_column($precosVigilancia, 'preco')) : 0.0;
    $precoVigilanciaDiario = $precosVigilancia ? max(array_column($precosVigilancia, 'preco')) : 0.0;
    // Degrau por plano da linha diária (R$ 5 do `escritorio` para cima). Sai do mesmo config da cobrança.
    $precoVigilanciaEquipe = (float) config('monitoramento_processos.vigilancia_parte.precos_por_plano.escritorio.1', $precoVigilanciaDiario);

    // Escada 2026-10 (docs/comercial/precos-planos/escada-2026-10.md §5): o advogado vem primeiro
    // na vitrine; imobiliária e contador entram depois, na mesma escada. Sem `enterprise` — ele
    // saiu da vitrine e virou só o plano do trial.
    $planDescriptions = [
        'free' => 'Para conhecer a plataforma e consultar quando precisar, pagando só o que usar.',
        'essencial' => 'Para o advogado autônomo que quer as intimações da OAB e as certidões do mês no mesmo lugar.',
        'profissional' => 'Para quem atende vários clientes por mês e precisa de certidões, consultas e integração por API.',
        'escritorio' => 'Para escritórios com equipe: mais OABs, mais processos de terceiros e cota maior de certidões.',
        'corporativo' => 'Para operações grandes, jurídicas, imobiliárias ou contábeis, com o nosso time por perto.',
    ];
    // Degrau da vigilância diária por plano: o rótulo é o NOME do plano `escritorio` no banco,
    // nunca um literal (o nome antigo do degrau saiu da escada em 2026-10).
    $planoVigilanciaNome = $subscriptionPlans->firstWhere('codigo', 'escritorio')?->nome ?? 'Escritório';
@endphp

@push('structured-data')
@include('landing_page.partials.breadcrumb-schema', [
    'trail' => [
        ['name' => 'Início', 'url' => url('/')],
        ['name' => 'Preços', 'url' => url('/precos')],
    ],
])
<script type="application/ld+json">
{!! json_encode([
    '@@context' => 'https://schema.org',
    '@type' => 'Product',
    'name' => \App\Support\Marca::nome().' — Consultas e monitoramento contínuo',
    'description' => 'Monitoramento de processos ilimitado pela sua OAB, certidões de tribunais e consultas num lugar só, para operações jurídicas, imobiliárias e contábeis.',
    'brand' => ['@type' => 'Brand', 'name' => \App\Support\Marca::nome()],
    // Todos os tiers entram: desde 2026-08-17 o tier de topo tem preço de tabela e deixou de
    // ser "sob consulta", então não há mais oferta sem preço para esconder do schema.
    'offers' => $subscriptionPlans
        ->map(fn ($plan) => [
            '@type' => 'Offer',
            'name' => 'Plano '.$plan->nome,
            'price' => number_format($plan->preco_mensal_centavos / 100, 2, '.', ''),
            'priceCurrency' => 'BRL',
            'availability' => 'https://schema.org/InStock',
            'url' => route('signup'),
        ])->values()->all(),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
</script>
@endpush

<style>
    .pricing-page {
        --pricing-ink: #0b1424;
        --pricing-navy: #10233f;
        --pricing-blue: #1e4fa0;
        --pricing-sky: #dcecff;
        --pricing-paper: #f7f4ed;
        --pricing-line: #dfe5ec;
        --pricing-muted: #5f6b7a;
        --pricing-yellow: #facc15;
        background: #ffffff;
        color: #111827;
        overflow: hidden;
    }
    .pricing-page *, .pricing-page *::before, .pricing-page *::after { box-sizing: border-box; }
    .pricing-shell { width: min(100% - 2rem, 80rem); margin-inline: auto; }
    .pricing-serif {
        font-family: 'Fraunces', Georgia, 'Times New Roman', serif;
        font-optical-sizing: auto;
        letter-spacing: -0.025em;
    }
    .pricing-kicker {
        display: inline-flex;
        align-items: center;
        gap: .65rem;
        font-family: ui-monospace, 'SF Mono', Menlo, Consolas, monospace;
        font-size: 0.875rem;
        font-weight: 700;
        letter-spacing: .2em;
        line-height: 1.2;
        text-transform: uppercase;
        color: #728095;
    }
    .pricing-kicker::before { content: ''; width: 1.7rem; height: 1px; background: currentColor; opacity: .5; }
    .pricing-kicker--light { color: rgba(255,255,255,.64); }
    .pricing-heading {
        margin-top: .9rem;
        font-family: 'Fraunces', Georgia, serif;
        font-size: clamp(2rem, 4vw, 3.55rem);
        font-weight: 600;
        line-height: 1.04;
        letter-spacing: -.035em;
        color: var(--pricing-ink);
    }
    .pricing-lead { margin-top: 1rem; max-width: 44rem; font-size: 1rem; line-height: 1.75; color: var(--pricing-muted); }

    .pricing-hero {
        position: relative;
        isolation: isolate;
        /* Altura e respiro do topo são compartilhados com .sol-hero (/solucoes) — manter em sincronia. */
        display: flex;
        align-items: center;
        min-height: clamp(30rem, 62vw, 42rem);
        padding: clamp(3.5rem, 7vw, 5.5rem) 0 clamp(3.25rem, 6vw, 5rem);
        background:
            radial-gradient(circle at 84% 16%, rgba(57, 118, 198, .24), transparent 29rem),
            linear-gradient(145deg, #081322 0%, #10233f 60%, #0d1c32 100%);
    }
    .pricing-hero::before {
        content: '';
        position: absolute;
        inset: 0;
        z-index: -1;
        background-image:
            linear-gradient(to right, rgba(148,197,255,.055) 1px, transparent 1px),
            linear-gradient(to bottom, rgba(148,197,255,.055) 1px, transparent 1px);
        background-size: 46px 46px;
        -webkit-mask-image: radial-gradient(100% 100% at 70% 20%, #000 10%, transparent 75%);
        mask-image: radial-gradient(100% 100% at 70% 20%, #000 10%, transparent 75%);
    }
    .pricing-hero-grid { display: grid; grid-template-columns: minmax(0, 1.05fr) minmax(23rem, .8fr); gap: clamp(2.5rem, 7vw, 6rem); align-items: center; }
    /* Escada 2026-10: a manchete virou frase (processos, certidões e consultas), não slogan de
       três palavras — o corpo desceu para caber em até 4 linhas no desktop. */
    .pricing-hero h1 { margin-top: 1.15rem; max-width: 48rem; font-size: clamp(2.3rem, 4.6vw, 4.1rem); font-weight: 600; line-height: .97; color: #fff; }
    .pricing-hero h1 em { color: #fde68a; font-style: normal; }
    .pricing-hero-claim { margin-top: 1.1rem; max-width: 42rem; font-size: clamp(1.15rem, 1.9vw, 1.5rem); font-weight: 650; line-height: 1.35; color: #fde68a; }
    /* Linha de confiança (copy sedutora 2026-10, task-8): logo abaixo do sub, antes do corpo —
       verde (mesmo tom do "Sem cartão" do ledger) para ler como garantia, não como o resto do
       parágrafo descritivo. */
    .pricing-hero-trust { margin-top: .85rem; max-width: 42rem; font-size: 1rem; font-weight: 650; line-height: 1.5; color: #bbf7d0; }
    .pricing-hero-copy { margin-top: .85rem; max-width: 42rem; font-size: clamp(1rem, 1.45vw, 1.16rem); line-height: 1.75; color: rgba(255,255,255,.72); }
    .pricing-hero-actions { display: flex; flex-wrap: wrap; gap: .8rem; margin-top: 1.8rem; }
    .pricing-secondary-btn {
        display: inline-flex; align-items: center; justify-content: center; gap: .5rem; min-height: 48px;
        padding: .875rem 1.3rem; border: 1px solid rgba(255,255,255,.26); border-radius: 8px;
        color: #fff; font-size: .94rem; font-weight: 650; text-decoration: none; transition: .18s ease;
    }
    .pricing-secondary-btn:hover { background: rgba(255,255,255,.08); border-color: rgba(255,255,255,.5); }
    .pricing-hero-facts { display: flex; flex-wrap: wrap; gap: .7rem 1.3rem; margin-top: 1.65rem; }
    .pricing-hero-fact { display: inline-flex; align-items: center; gap: .45rem; font-size: 0.875rem; color: rgba(255,255,255,.68); }
    .pricing-hero-fact svg { width: 1rem; height: 1rem; color: #fde68a; flex: 0 0 auto; }

    .pricing-ledger {
        position: relative;
        border: 1px solid rgba(255,255,255,.15);
        border-radius: 1.35rem;
        padding: 1.15rem;
        background: rgba(7,17,31,.62);
        box-shadow: 0 35px 80px -36px rgba(0,0,0,.7);
        backdrop-filter: blur(14px);
    }
    .pricing-ledger::after { content: ''; position: absolute; right: -1.5rem; bottom: -1.5rem; width: 6rem; height: 6rem; border: 1px solid rgba(253,230,138,.18); border-radius: 50%; pointer-events: none; }
    .pricing-ledger-top { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .25rem .25rem 1rem; }
    .pricing-ledger-label { font-family: ui-monospace, monospace; font-size: 0.875rem; letter-spacing: .16em; text-transform: uppercase; color: rgba(255,255,255,.48); }
    .pricing-live { display: inline-flex; align-items: center; gap: .4rem; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #bbf7d0; }
    .pricing-live::before { content: ''; width: .45rem; height: .45rem; border-radius: 50%; background: #34d399; box-shadow: 0 0 0 4px rgba(52,211,153,.12); animation: pricing-live-pulse 2.6s ease-in-out infinite; }
    @keyframes pricing-live-pulse { 0%, 100% { box-shadow: 0 0 0 4px rgba(52,211,153,.12); } 50% { box-shadow: 0 0 0 7px rgba(52,211,153,.04); } }
    .pricing-balance-card { border-radius: 1rem; padding: 1.15rem 1.25rem; color: var(--pricing-ink); background: linear-gradient(145deg, #fffef8, #f7edcf); }
    .pricing-balance-head { display: flex; align-items: center; justify-content: space-between; gap: .75rem; }
    .pricing-balance-card small { display: block; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 750; letter-spacing: .12em; text-transform: uppercase; color: #7b7361; }
    .pricing-balance-chip { flex: 0 0 auto; border: 1px solid rgba(11,20,36,.16); border-radius: 999px; padding: .22rem .5rem; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: #6b6252; background: rgba(255,255,255,.55); }
    .pricing-balance-value { margin-top: .5rem; font-family: 'Fraunces', Georgia, serif; font-size: clamp(2.35rem, 4.4vw, 3.25rem); font-weight: 650; line-height: 1; letter-spacing: -.04em; }
    .pricing-balance-note { margin-top: .55rem; font-size: 0.875rem; line-height: 1.45; color: #6b6252; }

    /* "O bônus cobre": a barra proporcional SAIU em 2026-08-19. O `--fill` era relativo ao kit que
       rende mais alvos, então a barra mais longa e mais verde era sempre a do kit MAIS BARATO — o
       olho lia ranking de qualidade onde havia só ranking de preço, e o shimmer infinito insistia
       nisso. No lugar entra o dado que faltava: quantas fontes cada kit executa. */
    .pricing-runs { margin-top: .6rem; border: 1px solid rgba(255,255,255,.09); border-radius: .85rem; padding: .8rem .9rem; background: rgba(255,255,255,.045); }
    .pricing-runs-head { display: flex; align-items: baseline; justify-content: space-between; gap: .75rem; padding-bottom: .4rem; border-bottom: 1px solid rgba(255,255,255,.08); }
    .pricing-runs-head span { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: rgba(255,255,255,.5); }
    .pricing-runs-head em { font-family: ui-monospace, monospace; font-size: 0.875rem; font-style: normal; letter-spacing: .06em; text-transform: uppercase; color: rgba(255,255,255,.32); }
    .pricing-run { display: grid; grid-template-columns: minmax(0,1fr) auto; gap: .1rem .8rem; align-items: center; padding: .5rem 0; }
    .pricing-run + .pricing-run { border-top: 1px solid rgba(255,255,255,.06); }
    .pricing-run-name { grid-column: 1; font-size: 0.875rem; font-weight: 650; color: #fff; }
    /* Inline, não flex: com `gap` o número e a palavra ("2" / "fontes") ficavam separados pelo
       mesmo respiro dos separadores e liam como duas colunas. */
    .pricing-run-meta { grid-column: 1; font-family: ui-monospace, monospace; font-size: 0.875rem; line-height: 1.5; letter-spacing: .02em; color: rgba(255,255,255,.42); }
    .pricing-run-meta b { font-weight: 700; color: rgba(255,255,255,.68); }
    .pricing-run-meta i { font-style: normal; padding: 0 .25rem; opacity: .4; }
    /* O número dos alvos ocupa as duas linhas do item: é a resposta da coluna e precisa ficar
       alinhado ao bloco inteiro, não à primeira linha dele. */
    .pricing-run-count { grid-column: 2; grid-row: 1 / span 2; display: flex; align-items: baseline; gap: .25rem; font-family: ui-monospace, monospace; font-weight: 700; white-space: nowrap; color: #a7f3d0; }
    .pricing-run-count b { font-size: 1.05rem; line-height: 1; letter-spacing: -.02em; }
    .pricing-run-count small { font-size: 0.875rem; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: rgba(167,243,208,.62); }

    /* Os quatro números de referência ganharam um rótulo próprio em 2026-08-19. Sem ele, "Recarga
       mínima R$ 100" era o maior número de um cartão chamado "Bônus de boas-vindas" — a mesma
       confusão que a pergunta 01 do FAQ desta página existe para desfazer. Agora o bloco diz que
       são preços de DEPOIS. */
    .pricing-ledger-band { display: flex; align-items: baseline; justify-content: space-between; gap: .75rem; margin-top: .85rem; padding-top: .7rem; border-top: 1px solid rgba(255,255,255,.09); }
    .pricing-ledger-band span { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: rgba(255,255,255,.5); }
    .pricing-ledger-band em { font-family: ui-monospace, monospace; font-size: 0.875rem; font-style: normal; letter-spacing: .06em; text-transform: uppercase; color: rgba(255,255,255,.32); }

    /* 2×2, não 4 linhas: são quatro fatos curtos e empilhá-los somava ~190px ao painel — o hero
       passava dos 900px de viewport e a coluna da direita ficava 150px mais alta que a esquerda. */
    .pricing-ledger-rows { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: .4rem; margin-top: .55rem; }
    .pricing-ledger-row { display: flex; flex-direction: column; gap: .15rem; border: 1px solid rgba(255,255,255,.09); border-radius: .7rem; padding: .55rem .7rem; background: rgba(255,255,255,.045); }
    .pricing-ledger-row span { font-size: 0.875rem; line-height: 1.3; color: rgba(255,255,255,.5); }
    .pricing-ledger-row strong { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; color: #fff; }
    .pricing-ledger-foot { margin-top: .7rem; padding-top: .65rem; border-top: 1px dashed rgba(255,255,255,.12); font-family: ui-monospace, monospace; font-size: 0.875rem; line-height: 1.5; letter-spacing: .04em; text-transform: uppercase; color: rgba(255,255,255,.38); }
    @media (prefers-reduced-motion: reduce) { .pricing-live::before { animation: none; } }

    .pricing-paths { position: relative; z-index: 2; margin-top: -1.9rem; }
    .pricing-paths-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); border: 1px solid var(--pricing-line); border-radius: 1.1rem; background: #fff; box-shadow: 0 22px 60px -38px rgba(15,35,65,.45); overflow: hidden; }
    .pricing-path { display: grid; grid-template-columns: auto 1fr; gap: 1rem; padding: 1.35rem 1.5rem; }
    .pricing-path + .pricing-path { border-left: 1px solid var(--pricing-line); }
    .pricing-path-icon { display: grid; place-items: center; width: 2.65rem; height: 2.65rem; border-radius: .75rem; background: #edf4fd; color: var(--pricing-blue); }
    .pricing-path-icon svg { width: 1.25rem; height: 1.25rem; }
    .pricing-path h2 { font-size: .93rem; font-weight: 750; color: var(--pricing-ink); }
    .pricing-path p { margin-top: .25rem; font-size: 0.875rem; line-height: 1.55; color: #667085; }

    .pricing-section { padding: clamp(4.5rem, 8vw, 7.5rem) 0; }
    .pricing-section--soft { background: #f6f8fb; }
    .pricing-section-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 2rem; margin-bottom: 2.1rem; }
    .pricing-section-head .pricing-lead { margin-bottom: .2rem; }
    .pricing-cycle {
        display: inline-flex; flex: 0 0 auto; gap: .25rem; padding: .3rem; border: 1px solid #d9e0e9;
        border-radius: .75rem; background: #fff; box-shadow: 0 10px 30px -22px rgba(15,35,65,.4);
    }
    .pricing-cycle button { min-height: 42px; border: 0; border-radius: .55rem; padding: .6rem .9rem; background: transparent; color: #667085; font-size: 0.875rem; font-weight: 750; cursor: pointer; }
    .pricing-cycle button[aria-pressed="true"] { background: var(--pricing-ink); color: #fff; box-shadow: 0 8px 18px -12px rgba(11,20,36,.8); }
    .pricing-cycle em { margin-left: .25rem; color: #047857; font-size: 0.875rem; font-style: normal; }
    .pricing-cycle button[aria-pressed="true"] em { color: #a7f3d0; }

    /* copy sedutora 2026-10 (task-8): 4 cards numa linha só no desktop (Essencial → Comercial) —
       o Gratuito saiu do cartão (segue existindo no sistema; "Comece grátis" mora no CTA e no
       bônus, não num tier anunciado ao lado dos pagos). Abaixo de 1180px vira 2×2, e 1 coluna nos
       breakpoints de baixo. */
    .pricing-plans { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .7rem; align-items: stretch; }
    .pricing-plan { position: relative; display: flex; min-width: 0; flex-direction: column; border: 1px solid #dce2ea; border-radius: 1rem; background: #fff; overflow: hidden; transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease; }
    .pricing-plan:hover { transform: translateY(-3px); border-color: #b8c6d8; box-shadow: 0 22px 45px -33px rgba(15,35,65,.55); }
    .pricing-plan--featured { border-color: var(--pricing-ink); box-shadow: 0 24px 55px -34px rgba(15,35,65,.52); }
    .pricing-plan-band { min-height: 1.6rem; padding: .42rem .8rem; background: #eef3f8; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 750; letter-spacing: .13em; text-align: center; text-transform: uppercase; color: #728095; }
    .pricing-plan--featured .pricing-plan-band { background: var(--pricing-ink); color: #fde68a; }
    .pricing-plan-body { display: flex; flex: 1; flex-direction: column; padding: 1.2rem 1.05rem 1.05rem; }
    .pricing-plan-name { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 750; letter-spacing: .15em; text-transform: uppercase; color: #6b7280; }
    .pricing-plan-price { min-height: 4.7rem; margin-top: .7rem; }
    .pricing-plan-price strong { display: block; font-family: 'Fraunces', Georgia, serif; font-size: clamp(1.75rem, 2.5vw, 2.25rem); font-weight: 650; line-height: 1; letter-spacing: -.035em; color: var(--pricing-ink); }
    .pricing-plan-price strong span { font-family: 'Instrument Sans', system-ui, sans-serif; font-size: 0.875rem; font-weight: 650; letter-spacing: 0; color: #7b8491; }
    .pricing-plan-price small { display: block; margin-top: .45rem; font-size: 0.875rem; line-height: 1.35; color: #7b8491; }
    .pricing-plan-description { min-height: 5.2rem; margin-top: .75rem; font-size: 0.875rem; line-height: 1.55; color: #5f6b7a; }
    .pricing-plan-value { margin-top: .7rem; border-radius: .5rem; padding: .5rem .6rem; background: #ecfdf5; font-size: 0.875rem; font-weight: 650; line-height: 1.4; color: #065f46; }
    .pricing-plan-price small.pricing-plan-perday { margin-top: .35rem; font-weight: 700; color: #1e4fa0; }
    .pricing-plan-sub { display: block; margin-top: .1rem; font-size: 0.875rem; color: #7b8491; }
    .pricing-plan-features strong { font-weight: 750; color: var(--pricing-ink); }
    .pricing-soon { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem 1.2rem; margin-top: 1.4rem; border: 1px dashed #cbd5e1; border-radius: 1rem; padding: 1rem 1.25rem; background: #fff; }
    .pricing-soon-badge { display: inline-block; border-radius: .35rem; padding: .2rem .5rem; font-size: 0.875rem; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; }
    .pricing-soon h3 { font-size: .95rem; font-weight: 750; color: var(--pricing-ink); }
    .pricing-soon ul { display: flex; flex-wrap: wrap; gap: .4rem 1.2rem; margin: 0; padding: 0; list-style: none; }
    .pricing-soon li { font-size: 0.875rem; color: #3f4a59; }
    .pricing-soon li::before { content: '·'; margin-right: .45rem; color: #94a3b8; }
    .pricing-plan-divider { height: 1px; margin: 1rem 0; background: #e7ebf0; }
    .pricing-plan-features { display: grid; gap: .65rem; margin: 0; padding: 0; list-style: none; }
    .pricing-plan-features li { display: grid; grid-template-columns: auto 1fr; gap: .5rem; align-items: start; font-size: 0.875rem; line-height: 1.4; color: #3f4a59; }
    .pricing-plan-features svg { width: .9rem; height: .9rem; margin-top: .05rem; color: #047857; }
    .pricing-plan-action { margin-top: auto; padding-top: 1.2rem; }
    .pricing-plan-note { margin-top: .6rem; font-size: 0.875rem; line-height: 1.5; color: #6b7280; }
    .pricing-plan-note a { color: var(--pricing-blue); text-decoration: underline; }
    .pricing-plan-btn { display: inline-flex; width: 100%; min-height: 42px; align-items: center; justify-content: center; border: 1px solid #cfd7e2; border-radius: .55rem; padding: .65rem .75rem; color: #1f2937; font-size: 0.875rem; font-weight: 750; text-decoration: none; transition: .16s ease; }
    .pricing-plan-btn:hover { border-color: var(--pricing-blue); color: var(--pricing-blue); background: #f4f8fd; }
    .pricing-plan--featured .pricing-plan-btn { border-color: var(--pricing-yellow); background: var(--pricing-yellow); color: var(--pricing-ink); }
    .pricing-plan--featured .pricing-plan-btn:hover { border-color: #eab308; background: #eab308; }
    .pricing-plans-note { display: flex; align-items: flex-start; gap: .55rem; margin-top: 1rem; font-size: 0.875rem; line-height: 1.55; color: #6b7280; }
    .pricing-plans-note svg { width: 1rem; height: 1rem; margin-top: .1rem; color: var(--pricing-blue); flex: 0 0 auto; }

    /* "Por que trocar" (copy sedutora 2026-10, task-8): bloco curto entre os cards e a tabela —
       padding modesto de propósito, não é mais uma `.pricing-section` cheia. */
    .pricing-switch { padding: 2.75rem 0; background: #fff; }
    .pricing-switch-grid { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 1rem; }
    .pricing-switch-item { border: 1px solid var(--pricing-line); border-radius: .9rem; padding: 1.15rem 1.3rem; background: #fff; }
    .pricing-switch-item h3 { font-family: 'Fraunces', Georgia, serif; font-size: 1.1rem; font-weight: 650; letter-spacing: -.015em; color: var(--pricing-ink); }
    .pricing-switch-item p { margin-top: .4rem; font-size: 0.875rem; line-height: 1.55; color: #5f6b7a; }

    /* ── Matriz comparativa (mesmos dados da tela de planos autenticada, via App\Support\Planos\MatrizPlanos) */
    .pricing-matrix-scroll {
        overflow-x: auto; border: 1px solid var(--pricing-line); border-radius: 1rem; background: #fff;
        -webkit-overflow-scrolling: touch;
    }
    .pricing-matrix-scroll:focus-visible { outline: 2px solid var(--pricing-blue); outline-offset: 2px; }
    .pricing-matrix { width: 100%; border-collapse: collapse; font-size: 0.875rem; }
    .pricing-matrix-caption { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

    /* A coluna do recurso é a âncora da leitura: ela fica, as colunas de plano correm por baixo. */
    .pricing-matrix-corner,
    .pricing-matrix-rowhead {
        position: sticky; left: 0; z-index: 2; background: #fff; text-align: left; font-weight: 400;
        min-width: 13.5rem; padding: .6rem 1rem; color: #3f4b5c;
    }
    .pricing-matrix-corner { z-index: 3; border-bottom: 1px solid var(--pricing-line); font-size: 0.875rem; font-weight: 750; text-transform: uppercase; letter-spacing: .09em; color: #93a0b1; }
    .pricing-matrix-rowhead span { border-bottom: 1px dotted transparent; }
    .pricing-matrix-rowhead span[title] { border-bottom-color: #c9d3e0; cursor: help; }

    .pricing-matrix-plan {
        min-width: 8.5rem; padding: .85rem .75rem .9rem; border-bottom: 1px solid var(--pricing-line);
        border-left: 1px solid #eef2f7; text-align: center; vertical-align: bottom;
    }
    .pricing-matrix-plan.is-destaque,
    .pricing-matrix-cell.is-destaque { background: #f5f9fd; }

    /* Altura fixa: o nome do plano cai na mesma linha nas seis colunas, com ou sem selo. E MAIOR
       que o selo — do tamanho dele, o selo encosta no nome logo abaixo. */
    .pricing-matrix-flagline { display: block; height: 1.35rem; margin-bottom: .45rem; }
    .pricing-matrix-flag { display: inline-block; padding: .16rem .42rem; border-radius: .3rem; font-size: 0.875rem; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; color: #fff; }
    .pricing-matrix-flag.is-recomendado { background: #1e4679; }
    .pricing-matrix-flag.is-custo { background: #0f766e; }
    /* Selo do plano AO CUSTO. Slate, e não o navy do `is-recomendado` nem o teal do
       `is-custo`: aqueles dois são opinião comercial ("compre este"), este é um fato de
       cobrança. Cor repetida faria os três lerem como a mesma categoria de aviso. */
    .pricing-matrix-flag.is-ao-custo { background: #1e293b; }
    .pricing-matrix-plan-name { display: block; font-size: 0.875rem; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; color: var(--pricing-ink); }
    .pricing-matrix-plan-price { display: block; margin-top: .18rem; font-size: .92rem; font-weight: 800; color: var(--pricing-ink); white-space: nowrap; }
    .pricing-matrix-plan-price small { font-size: 0.875rem; font-weight: 600; color: #8a94a4; }

    .pricing-matrix-grouprow th { padding: 0; background: #f6f8fb; border-top: 1px solid var(--pricing-line); border-bottom: 1px solid var(--pricing-line); text-align: left; }
    .pricing-matrix-group { position: sticky; left: 0; display: block; width: fit-content; padding: .45rem 1rem; font-size: 0.875rem; font-weight: 800; text-transform: uppercase; letter-spacing: .1em; color: #7b8798; }

    .pricing-matrix tbody tr:not(.pricing-matrix-grouprow) { border-bottom: 1px solid #f1f4f8; }
    .pricing-matrix-cell { padding: .55rem .75rem; border-left: 1px solid #f1f4f8; text-align: center; color: #26313f; }
    .pricing-matrix-check { display: inline-block; width: .95rem; height: .95rem; color: #047857; }
    .pricing-matrix-no { color: #c6cedb; }

    .pricing-matrix-all { margin-top: 1.25rem; border: 1px solid var(--pricing-line); border-radius: 1rem; background: #fff; padding: 1.1rem 1.35rem 1.25rem; }
    .pricing-matrix-all-title { display: block; margin-bottom: .7rem; font-size: 0.875rem; font-weight: 800; text-transform: uppercase; letter-spacing: .1em; color: #7b8798; }
    .pricing-matrix-all ul { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem 1.5rem; }
    .pricing-matrix-all li { display: flex; align-items: flex-start; gap: .5rem; font-size: 0.875rem; line-height: 1.5; color: #3f4b5c; }
    .pricing-matrix-all svg { width: .95rem; height: .95rem; margin-top: .16rem; color: #047857; flex: 0 0 auto; }
    .pricing-matrix-hint { display: none; align-items: center; gap: .4rem; margin-bottom: .6rem; font-size: 0.875rem; color: #7b8798; }
    .pricing-matrix-hint svg { width: .9rem; height: .9rem; flex: 0 0 auto; }

    .pricing-products { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; }
    .pricing-product { position: relative; display: flex; flex-direction: column; min-height: 25rem; border: 1px solid var(--pricing-line); border-radius: 1rem; padding: 1.35rem; background: #fff; overflow: hidden; }
    .pricing-product::before { content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 3px; background: #ccd6e3; }
    .pricing-product--sources::before { background: #2563eb; }
    .pricing-product--process::before { background: #7c3aed; }
    .pricing-product--watch::before { background: #d97706; }
    .pricing-product--registry::before { background: #0f766e; }
    .pricing-product-index { display: flex; align-items: center; justify-content: space-between; gap: 1rem; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #8993a1; }
    .pricing-product-status { display: inline-flex; align-items: center; gap: .35rem; letter-spacing: .08em; color: #047857; }
    .pricing-product-status::before { content: ''; width: .38rem; height: .38rem; border-radius: 50%; background: #10b981; }
    .pricing-product h3 { margin-top: 1.1rem; font-family: 'Fraunces', Georgia, serif; font-size: 1.55rem; font-weight: 650; letter-spacing: -.02em; color: var(--pricing-ink); }
    .pricing-product-price { margin-top: .55rem; font-family: 'Fraunces', Georgia, serif; font-size: 2rem; font-weight: 650; line-height: 1; letter-spacing: -.03em; color: var(--pricing-ink); }
    .pricing-product-price span { font-family: 'Instrument Sans', system-ui, sans-serif; font-size: 0.875rem; font-weight: 650; letter-spacing: 0; color: #7b8491; }
    .pricing-product-description { margin-top: .8rem; font-size: 0.875rem; line-height: 1.55; color: #667085; }
    .pricing-product ul { display: grid; gap: .65rem; margin: 1.1rem 0 0; padding: 1.05rem 0 0; border-top: 1px dashed #dce2ea; list-style: none; }
    .pricing-product li { display: grid; grid-template-columns: auto 1fr; gap: .5rem; font-size: 0.875rem; line-height: 1.4; color: #344054; }
    .pricing-product li svg { width: .9rem; height: .9rem; margin-top: .05rem; color: #047857; }
    .pricing-product-lock { margin-top: auto; padding-top: 1.1rem; font-size: 0.875rem; line-height: 1.45; color: #7b8491; }

    /* Kits: cartão MENOR que o de produto de propósito — são 12 e o olho compara preço, não copy. */
    .pricing-kits { margin-top: 1.6rem; border-top: 1px solid var(--pricing-line); padding-top: 1.6rem; }
    .pricing-kits-head h3 { font-family: 'Fraunces', Georgia, serif; font-size: clamp(1.25rem,2vw,1.6rem); font-weight: 650; line-height: 1.15; color: var(--pricing-ink); }
    .pricing-kits-head p { margin-top: .5rem; max-width: 56ch; font-size: 0.875rem; line-height: 1.6; color: #667085; }
    .pricing-kits-grid { display: grid; grid-template-columns: repeat(4, minmax(0,1fr)); gap: .75rem; margin-top: 1.1rem; }
    .pricing-kit { display: flex; flex-direction: column; border: 1px solid var(--pricing-line); border-radius: .9rem; padding: 1rem; background: #fff; }
    .pricing-kit--sistema { border-color: #c9d8ea; background: #f7faff; }
    .pricing-kit-top { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
    .pricing-kit-tag { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: #8a94a3; }
    .pricing-kit-count { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; color: #5d6875; }
    .pricing-kit h4 { margin-top: .55rem; font-size: 0.875rem; font-weight: 750; line-height: 1.25; color: var(--pricing-ink); }
    .pricing-kit-price { margin-top: .45rem; font-family: 'Fraunces', Georgia, serif; font-size: 1.35rem; font-weight: 650; line-height: 1; color: var(--pricing-ink); }
    .pricing-kit-price span { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #8a94a3; }
    .pricing-kit-anchor { margin-top: .3rem; font-size: 0.875rem; color: #047857; }
    .pricing-kit-desc { margin-top: .5rem; font-size: 0.875rem; line-height: 1.5; color: #667085; }
    .pricing-kit-fontes { margin-top: auto; padding-top: .7rem; font-size: 0.875rem; line-height: 1.45; color: #94a0ae; }
    .pricing-kits-foot { margin-top: 1rem; font-size: 0.875rem; color: #667085; }
    /* Abre o modal do catálogo — é botão porque não navega. Herda o tamanho do rodapé do
       cartão para não virar um segundo peso visual dentro dele. */
    .pricing-catalogo-link { font: inherit; color: var(--pricing-blue); font-weight: 700; background: none; border: 0; padding: 0; cursor: pointer; text-align: left; }
    .pricing-catalogo-link:hover { text-decoration: underline; }


    .pricing-documents { display: grid; grid-template-columns: minmax(0,.8fr) repeat(2,minmax(0,1fr)); gap: 1rem; align-items: stretch; }
    .pricing-documents-intro { display: flex; flex-direction: column; justify-content: space-between; border-radius: 1rem; padding: 1.5rem; color: #fff; background: var(--pricing-ink); }
    .pricing-documents-intro p { margin-top: .8rem; font-size: 0.875rem; line-height: 1.65; color: rgba(255,255,255,.64); }
    .pricing-document-code { margin-top: 2rem; font-family: ui-monospace, monospace; font-size: 0.875rem; letter-spacing: .14em; text-transform: uppercase; color: #fde68a; }
    .pricing-document-card { display: flex; flex-direction: column; border: 1px solid var(--pricing-line); border-radius: 1rem; padding: 1.45rem; background: #fff; }
    .pricing-document-top { display: flex; align-items: center; justify-content: space-between; gap: .8rem; }
    .pricing-document-top span:first-child { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #7b8491; }
    .pricing-availability { display: inline-flex; align-items: center; gap: .35rem; border-radius: 999px; padding: .3rem .5rem; font-size: 0.875rem; font-weight: 750; text-transform: uppercase; color: #047857; background: #ecfdf5; }
    .pricing-availability::before { content: ''; width: .38rem; height: .38rem; border-radius: 50%; background: currentColor; }
    .pricing-availability--limited { color: #92400e; background: #fffbeb; }
    .pricing-document-card h3 { margin-top: 1.15rem; font-family: 'Fraunces', Georgia, serif; font-size: 1.5rem; font-weight: 650; color: var(--pricing-ink); }
    .pricing-document-price { margin-top: .55rem; font-family: 'Fraunces', Georgia, serif; font-size: 2rem; font-weight: 650; line-height: 1; color: var(--pricing-ink); }
    .pricing-document-price span { font-family: 'Instrument Sans', system-ui, sans-serif; font-size: 0.875rem; font-weight: 650; color: #7b8491; }
    .pricing-document-card p { margin-top: .8rem; font-size: 0.875rem; line-height: 1.6; color: #667085; }
    .pricing-document-card ul { display: grid; gap: .55rem; margin: 1rem 0 0; padding: 1rem 0 0; border-top: 1px dashed #dce2ea; list-style: none; }
    .pricing-document-card li { display: grid; grid-template-columns: auto 1fr; gap: .5rem; font-size: 0.875rem; line-height: 1.4; color: #344054; }
    .pricing-document-card li::before { content: '✓'; color: #047857; font-weight: 800; }

    .pricing-wallet { position: relative; background: var(--pricing-paper); }
    .pricing-wallet-grid { display: grid; grid-template-columns: minmax(0,.85fr) minmax(0,1.15fr); gap: clamp(2rem, 7vw, 6rem); align-items: center; }
    .pricing-wallet-proof { margin-top: 1.3rem; display: grid; gap: .7rem; }
    .pricing-wallet-proof li { display: grid; grid-template-columns: auto 1fr; gap: .65rem; align-items: start; font-size: 0.875rem; line-height: 1.5; color: #485465; }
    .pricing-wallet-proof svg { width: 1.05rem; height: 1.05rem; margin-top: .1rem; color: #047857; }
    .pricing-wallet-card { border: 1px solid #d6d1c5; border-radius: 1.2rem; padding: 1rem; background: rgba(255,255,255,.68); box-shadow: 0 28px 60px -40px rgba(45,38,25,.45); }
    .pricing-wallet-custom { border-radius: .9rem; padding: 1.4rem; color: #fff; background: var(--pricing-ink); }
    .pricing-wallet-custom small { font-family: ui-monospace, monospace; font-size: 0.875rem; letter-spacing: .15em; text-transform: uppercase; color: rgba(255,255,255,.52); }
    .pricing-wallet-custom strong { display: block; margin-top: .55rem; font-family: 'Fraunces', Georgia, serif; font-size: 2rem; font-weight: 650; color: #fde68a; }
    .pricing-wallet-custom p { margin-top: .45rem; font-size: 0.875rem; line-height: 1.5; color: rgba(255,255,255,.65); }
    .pricing-wallet-meta { margin-top: .9rem; display: grid; gap: .1rem; }
    .pricing-wallet-meta li { display: grid; grid-template-columns: minmax(0,.8fr) minmax(0,1.2fr); gap: 1rem; padding: .6rem .4rem; border-top: 1px solid #e6e1d6; }
    .pricing-wallet-meta li:first-child { border-top: 0; }
    .pricing-wallet-meta span { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .13em; text-transform: uppercase; color: #8993a1; }
    .pricing-wallet-meta strong { font-size: 0.875rem; font-weight: 600; color: var(--pricing-ink); }

    .pricing-faq-grid { display: grid; grid-template-columns: minmax(0,.72fr) minmax(0,1.28fr); gap: clamp(2.5rem, 7vw, 6rem); align-items: start; }
    .pricing-faq-help { margin-top: 1.5rem; border-left: 2px solid #dce5ef; padding-left: 1rem; font-size: 0.875rem; line-height: 1.6; color: #667085; }
    .pricing-faq-help a { color: var(--pricing-blue); font-weight: 700; text-decoration: none; }
    .pricing-faq-item { border: 1px solid var(--pricing-line); border-radius: .85rem; background: #fff; transition: .18s ease; }
    .pricing-faq-item + .pricing-faq-item { margin-top: .7rem; }
    .pricing-faq-item[open] { border-color: #b8cce4; box-shadow: 0 16px 35px -28px rgba(15,35,65,.5); }
    .pricing-faq-item summary { display: grid; grid-template-columns: auto 1fr auto; gap: .8rem; align-items: center; padding: 1rem 1.1rem; cursor: pointer; list-style: none; }
    .pricing-faq-item summary::-webkit-details-marker { display: none; }
    .pricing-faq-num { font-family: ui-monospace, monospace; font-size: 0.875rem; color: #94a3b8; }
    .pricing-faq-question { font-size: 0.875rem; font-weight: 750; color: #202938; }
    .pricing-faq-plus { display: grid; place-items: center; width: 1.6rem; height: 1.6rem; border: 1px solid #dfe5ec; border-radius: 50%; color: #64748b; transition: .2s ease; }
    .pricing-faq-plus::before { content: '+'; font-size: 1rem; line-height: 1; }
    .pricing-faq-item[open] .pricing-faq-plus { rotate: 45deg; background: var(--pricing-blue); border-color: var(--pricing-blue); color: #fff; }
    .pricing-faq-answer { padding: 0 1.1rem 1.1rem 3rem; font-size: 0.875rem; line-height: 1.7; color: #5f6b7a; }

    .pricing-final { position: relative; padding: clamp(4rem, 8vw, 6.5rem) 0; background: var(--pricing-ink); overflow: hidden; }
    .pricing-final::before { content: ''; position: absolute; inset: 0; background-image: linear-gradient(to right,rgba(148,197,255,.05) 1px,transparent 1px),linear-gradient(to bottom,rgba(148,197,255,.05) 1px,transparent 1px); background-size: 46px 46px; -webkit-mask-image: radial-gradient(circle at center,#000,transparent 72%); mask-image: radial-gradient(circle at center,#000,transparent 72%); }
    .pricing-final-inner { position: relative; text-align: center; }
    .pricing-final h2 { max-width: 50rem; margin: 1rem auto 0; font-family: 'Fraunces', Georgia, serif; font-size: clamp(2.2rem,5vw,4rem); font-weight: 600; line-height: 1.05; letter-spacing: -.035em; color: #fff; }
    .pricing-final p { max-width: 38rem; margin: 1rem auto 0; font-size: .95rem; line-height: 1.7; color: rgba(255,255,255,.68); }
    .pricing-final-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: .8rem; margin-top: 1.6rem; }

    @media (max-width: 1180px) {
        .pricing-plans { grid-template-columns: repeat(2,minmax(0,1fr)); }
        .pricing-products { grid-template-columns: repeat(2,minmax(0,1fr)); }
        .pricing-kits-grid { grid-template-columns: repeat(2,minmax(0,1fr)); }
    }
    @media (max-width: 900px) {
        .pricing-plans { grid-template-columns: repeat(2,minmax(0,1fr)); }
        .pricing-switch-grid { grid-template-columns: 1fr; }
        .pricing-hero-grid, .pricing-wallet-grid, .pricing-faq-grid { grid-template-columns: 1fr; }
        .pricing-hero-grid { gap: 2.5rem; }
        .pricing-ledger { max-width: 34rem; }
        .pricing-section-head { display: grid; }
        .pricing-cycle { justify-self: start; }
        .pricing-sources { grid-template-columns: 1fr; }
        .pricing-documents { grid-template-columns: 1fr 1fr; }
        .pricing-documents-intro { grid-column: 1 / -1; }
        .pricing-matrix-all ul { grid-template-columns: 1fr 1fr; }
    }
    @media (max-width: 680px) {
        /* A matriz não vira card no celular: comparar tiers É ler na horizontal, e empilhar
           devolveria as seis listas de bullets que a tabela existe para substituir. Ela rola, com
           a coluna do recurso ancorada — o que muda é a largura das colunas, para caber mais de um
           plano na tela de uma vez. */
        .pricing-matrix { font-size: 0.875rem; }
        .pricing-matrix-corner,
        .pricing-matrix-rowhead { min-width: 10.5rem; padding: .55rem .7rem; }
        .pricing-matrix-plan { min-width: 7rem; padding: .7rem .5rem .75rem; }
        .pricing-matrix-cell { padding: .5rem; }
        .pricing-matrix-all ul { grid-template-columns: 1fr; }
        .pricing-matrix-hint { display: flex; }
        .pricing-shell { width: min(100% - 1.25rem, 80rem); }
        .pricing-hero { padding-top: 3.5rem; }
        .pricing-hero h1 { font-size: clamp(2.1rem,9vw,2.8rem); }
        .pricing-plans { grid-template-columns: 1fr; }
        .pricing-hero-copy { font-size: .96rem; line-height: 1.65; }
        .pricing-hero-actions { display: grid; grid-template-columns: 1fr; }
        .pricing-hero-actions > * { width: 100%; }
        .pricing-hero-facts { display: grid; gap: .65rem; }
        .pricing-ledger { padding: .75rem; border-radius: 1rem; }
        .pricing-balance-card { padding: 1.15rem; }
        .pricing-ledger-row { padding: .75rem; }
        .pricing-paths { margin-top: -1.25rem; }
        .pricing-paths-grid { grid-template-columns: 1fr; }
        .pricing-path + .pricing-path { border-left: 0; border-top: 1px solid var(--pricing-line); }
        .pricing-path { padding: 1.1rem; }
        .pricing-section { padding: 4.25rem 0; }
        .pricing-section-head { margin-bottom: 1.5rem; }
        .pricing-heading { font-size: 2.25rem; }
        .pricing-cycle { width: 100%; }
        .pricing-cycle button { flex: 1; padding-inline: .45rem; }
        .pricing-plans, .pricing-products { grid-template-columns: 1fr; }
        .pricing-plan { border-radius: .9rem; }
        .pricing-plan-body { padding: 1.25rem; }
        .pricing-plan-price { min-height: auto; }
        .pricing-plan-description { min-height: auto; }
        .pricing-plan-features { grid-template-columns: 1fr; }
        .pricing-product { min-height: auto; padding: 1.25rem; }
        .pricing-kits-grid { grid-template-columns: 1fr; }
        .pricing-product-lock { margin-top: 1rem; }
        .pricing-documents { grid-template-columns: 1fr; }
        .pricing-documents-intro { grid-column: auto; }
        .pricing-faq-answer { padding-left: 1.1rem; }
        .pricing-final-actions { display: grid; grid-template-columns: 1fr; }
        .pricing-final-actions > * { width: 100%; }
    }
    @media (prefers-reduced-motion: reduce) {
        .pricing-page *, .pricing-page *::before, .pricing-page *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; }
    }
</style>

<div class="pricing-page">
    {{-- Hero da escada 2026-10 (spec §5.1). Antes (2026-08-19) a manchete vendia o preço por
         consulta; agora vende o plano — processos, certidões e consultas num lugar só — e o
         advogado vem primeiro (ordem das verticais: advocacia, imobiliária, contabilidade). O
         "a partir de" é o preço do primeiro plano pago no banco, nunca um literal. --}}
    <section class="pricing-hero" aria-labelledby="pricing-title">
        <div class="pricing-shell pricing-hero-grid">
            <div>
                <span class="pricing-kicker pricing-kicker--light">Planos para advogados, imobiliárias e contadores</span>
                <h1 id="pricing-title" class="pricing-serif">Todos os processos da sua OAB, vigiados todo dia. Sem limite.</h1>
                @if($firstPaidPlan)
                    <p class="pricing-hero-claim">Intimações no dia em que saem, certidões de tribunais e consultas num lugar só. A partir de R$ {{ number_format($firstPaidPlan->preco_mensal_centavos / 100, 0, ',', '.') }} por mês, menos de R$ {{ number_format($precoDiaHeroArredondado, 2, ',', '.') }} por dia.</p>
                @endif
                <p class="pricing-hero-trust">Comece grátis. Sem cartão. Cancele quando quiser, sem fidelidade no mensal.</p>
                <p class="pricing-hero-copy">
                    Os planos trazem cota mensal de certidões de tribunais, consultas e processos de terceiros. A mesma escada atende imobiliárias e escritórios contábeis, e quem prefere não assinar paga só o que usar.
                </p>
                <div class="pricing-hero-actions">
                    <a href="{{ route('signup') }}" class="btn-cta">Criar conta e ganhar até @brl($trialBalance)</a>
                    @if($catalogoFontes)
                        <button type="button" data-abrir="modal-catalogo" data-filtro="" class="pricing-secondary-btn">
                            Ver o catálogo com preço
                            <svg width="17" height="17" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                        </button>
                    @endif
                </div>
                <div class="pricing-hero-facts" aria-label="Condições para começar">
                    <span class="pricing-hero-fact"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg> Sem cartão no cadastro</span>
                    <span class="pricing-hero-fact"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg> Bônus válido por {{ $trialDays }} dias</span>
                    <span class="pricing-hero-fact"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg> Saldo comprado não expira</span>
                </div>
            </div>

            @php
                // O que o bônus compra, medido nos KITS que a plataforma cobra hoje (`consulta_kits`
                // via `resumoKit`). Antes esta conta usava a escada morta; kit pago mais barato
                // primeiro, no máximo 3 linhas — a régua é para dar noção, não para listar catálogo.
                // Escada de sistema primeiro (Validação → Licitação → Compliance): três degraus do
                // mesmo público leem como régua; misturar kit de imobiliária aqui vira lista solta.
                // O filtro por `alvos >= 1` é a trava: kit mais caro que o bônus renderia a linha
                // "0 alvos", que anuncia o contrário do que o cartão vende.
                $bonusKits = collect($kitsPublicos)
                    ->where('preco_total', '>', 0)
                    ->sortBy(fn (array $kit) => [$kit['sistema'] ? 0 : 1, $kit['preco_total']])
                    ->map(fn (array $kit) => $kit + ['alvos' => (int) floor($trialBalance / $kit['preco_total'])])
                    ->filter(fn (array $kit) => $kit['alvos'] >= 1)
                    ->take(3)
                    ->values();
            @endphp

            <aside class="pricing-ledger" aria-label="O que o bônus de boas-vindas faz">
                <div class="pricing-ledger-top">
                    <span class="pricing-ledger-label">Bônus de boas-vindas</span>
                    <span class="pricing-live">Sem cartão</span>
                </div>

                <div class="pricing-balance-card">
                    <div class="pricing-balance-head">
                        <small>@brl($bonusFormulario) ao responder algumas perguntas, o restante depois de uma conversa com a gente</small>
                        <span class="pricing-balance-chip">{{ $trialDays }} dias</span>
                    </div>
                    <div class="pricing-balance-value">até @brl($trialBalance)</div>
                    <p class="pricing-balance-note">É saldo de verdade: debita por consulta executada, no mesmo preço de quem paga.</p>
                </div>

                @if($bonusKits->isNotEmpty())
                    <div class="pricing-runs">
                        <div class="pricing-runs-head">
                            <span>Dá para consultar</span>
                            <em>alvos com o bônus</em>
                        </div>
                        @foreach($bonusKits as $kit)
                            <div class="pricing-run">
                                <span class="pricing-run-name">{{ $kit['nome'] }}</span>
                                <span class="pricing-run-meta"><b>{{ $kit['total_fontes'] }}</b> {{ $kit['total_fontes'] === 1 ? 'fonte' : 'fontes' }}<i>·</i>@brl($kit['preco_total']) por alvo</span>
                                <span class="pricing-run-count"><b>{{ $kit['alvos'] }}</b><small>alvos</small></span>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="pricing-ledger-band">
                    <span>Depois do bônus</span>
                    <em>se você continuar</em>
                </div>

                <div class="pricing-ledger-rows">
                    <div class="pricing-ledger-row">
                        <span>Verificação de processo</span>
                        <strong>@brl($precoVerificacao)</strong>
                    </div>
                    <div class="pricing-ledger-row">
                        <span>Documento fiscal</span>
                        <strong>{{ \App\Support\Dinheiro::brl($clearancePricing['batch_basic']) }}</strong>
                    </div>
                    <div class="pricing-ledger-row">
                        <span>Assinatura</span>
                        <strong>{{ $firstPaidPlan ? 'desde R$ '.number_format($firstPaidPlan->preco_mensal_centavos / 100, 0, ',', '.').'/mês' : 'consulte' }}</strong>
                    </div>
                    <div class="pricing-ledger-row">
                        <span>Recarga mínima paga</span>
                        <strong>R$ {{ number_format($minimumDeposit, 0, ',', '.') }}</strong>
                    </div>
                </div>

                <p class="pricing-ledger-foot">Nenhum preço aqui é escrito à mão: sai do catálogo que o motor cobra.</p>
            </aside>
        </div>
    </section>

    <div class="pricing-paths" aria-label="Formas de usar a OficialData">
        <div class="pricing-shell pricing-paths-grid">
            <article class="pricing-path">
                <span class="pricing-path-icon"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 6h16M4 12h16M4 18h7"/></svg></span>
                <div><h2>Plano para a rotina</h2><p>Monitoramento pela OAB, cota mensal de certidões, consultas e processos de terceiros, usuários e armazenamento.</p></div>
            </article>
            <article class="pricing-path">
                <span class="pricing-path-icon"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8c-2.2 0-4 .9-4 2s1.8 2 4 2 4 .9 4 2-1.8 2-4 2m0-8V6m0 10v2M5 5h14v14H5z"/></svg></span>
                <div><h2>Saldo para consultar</h2><p>Sem conversão em créditos: o valor em reais é debitado apenas quando a consulta é executada.</p></div>
            </article>
            <article class="pricing-path">
                <span class="pricing-path-icon"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2a2 2 0 0 1-.6 1.4L4 17h5m6 0a3 3 0 0 1-6 0h6Z"/></svg></span>
                <div><h2>Mensalidade para monitorar</h2><p>Processos, partes e outros acompanhamentos têm preço próprio, exibido antes de ativar.</p></div>
            </article>
        </div>
    </div>

    <section id="planos" class="pricing-section pricing-section--soft" aria-labelledby="planos-title">
        <div class="pricing-shell">
            <header class="pricing-section-head">
                <div>
                    <span class="pricing-kicker">01 — Planos de assinatura</span>
                    <h2 id="planos-title" class="pricing-heading">Um plano para cada tamanho de escritório.</h2>
                    <p class="pricing-lead">Todo plano pago monitora os processos da sua OAB sem limite de processos e traz cota mensal de certidões de tribunais, consultas e processos de terceiros. Integração por API a partir do Pro.</p>
                </div>
                <div class="pricing-cycle" role="group" aria-label="Ciclo de cobrança">
                    <button type="button" data-billing-cycle="monthly" aria-pressed="true">Mensal</button>
                    <button type="button" data-billing-cycle="annual" aria-pressed="false">Anual <em>economize</em></button>
                </div>
            </header>

            {{-- copy sedutora 2026-10 (task-8): só os 4 tiers pagos (Essencial → Comercial) viram
                 card — o Gratuito segue existindo no sistema, só não é mais um tier anunciado ao
                 lado dos pagos ($subscriptionPlans já chega sem 'free', filtrado no topo da view).
                 Ordem fixa de linhas por card: OAB · intimações · certidões · consultas ·
                 processos de terceiros · cálculos · usuários, e o Comercial acrescenta reuniões e
                 "sob demanda". Cada número sai das capabilities do plano
                 (`SubscriptionPlan::allActive()`), nunca de literal: o seeder é a fonte, e um card
                 que diverge da cota real é propaganda enganosa. "Ilimitado" só aparece junto da
                 OAB, dos cálculos, e dos usuários e reuniões do Comercial (CDC art. 37) —
                 processos de terceiros têm número. O preço da consulta extra e o peso das fontes
                 caras ficam FORA do card (§5.4): aparecem na tela da fonte, antes do clique.
                 Checkout fechado enquanto o preapproval do Mercado Pago não sincroniza: todo botão
                 leva ao cadastro. --}}
            <div class="pricing-plans">
                @foreach($subscriptionPlans as $plan)
                    @php
                        $caps = $plan->capabilities ?? [];
                        $isFeatured = $plan->codigo === \App\Support\Planos\MatrizPlanos::CODIGO_RECOMENDADO;
                        $monthlyPrice = $plan->preco_mensal_centavos / 100;
                        $annualPrice = $plan->preco_anual_centavos / 100;
                        $annualMonthlyEquivalent = $annualPrice > 0 ? $annualPrice / 12 : 0;
                        $fmtN = fn ($n) => number_format((int) $n, 0, ',', '.');

                        $oabs = (int) ($caps['oabs_monitoradas'] ?? 0);
                        $certidoes = (int) ($caps['certidoes_inclusas_mes'] ?? 0);
                        $consultas = (int) ($caps['consultas_inclusas_mes'] ?? 0);
                        $processos = (int) ($caps['processos_monitorados_inclusos'] ?? 0);
                        $usuarios = (int) $plan->assentos_inclusos;
                        $usuariosLabel = $usuarios >= 9999
                            ? 'Usuários ilimitados'
                            : $fmtN($usuarios).' '.($usuarios === 1 ? 'usuário' : 'usuários');

                        // Preço por dia (gancho 5): só no plano em destaque, mês de 30 dias.
                        $porDia = fn (float $mensal) => 'R$ '.number_format($mensal / 30, 2, ',', '.').' por dia';

                        $bandas = [
                            'essencial' => 'Para começar',
                            'profissional' => 'Mais escolhido',
                            'escritorio' => 'Para escritórios',
                            'corporativo' => 'Para operação grande',
                        ];

                        $itens = [
                            ['Monitoramento de processos ilimitado pela sua OAB', $fmtN($oabs).' '.($oabs === 1 ? 'OAB' : 'OABs')],
                            'Intimações no dia em que saem',
                            '<strong>'.$fmtN($certidoes).' certidões de tribunais por mês</strong>',
                            $fmtN($consultas).' consultas por mês',
                            $fmtN($processos).' processos de terceiros',
                            'Cálculos judiciais ilimitados',
                            $usuariosLabel,
                        ];
                        if ($caps['reunioes'] ?? false) {
                            $itens[] = 'Reuniões ilimitadas com o nosso time';
                            $itens[] = 'Funcionalidades sob demanda, sujeitas a análise e prazo';
                        }
                    @endphp
                    <article class="pricing-plan {{ $isFeatured ? 'pricing-plan--featured' : '' }}">
                        {{-- Selo com cor inline (Design System): o do Pro é o "Mais escolhido". --}}
                        <div class="pricing-plan-band" @if($isFeatured) style="background-color: #0b1424; color: #fde68a;" @endif>{{ $bandas[$plan->codigo] ?? 'Plano '.$plan->ordem }}</div>
                        <div class="pricing-plan-body">
                            <span class="pricing-plan-name">{{ $plan->nome }}</span>
                            <div class="pricing-plan-price">
                                <strong data-plan-price data-monthly="{{ number_format($monthlyPrice, 2, '.', '') }}" data-annual-monthly="{{ number_format($annualMonthlyEquivalent, 2, '.', '') }}">R$&nbsp;{{ number_format($monthlyPrice, 0, ',', '.') }} <span>/mês</span></strong>
                                @if($isFeatured)
                                    <small class="pricing-plan-perday" data-plan-billing-note data-monthly-note="{{ $porDia($monthlyPrice) }}" data-annual-note="{{ $porDia($annualMonthlyEquivalent) }}">{{ $porDia($monthlyPrice) }}</small>
                                @endif
                                <small data-plan-billing-note data-monthly-note="cobrança mensal" data-annual-note="R$ {{ number_format($annualPrice, 0, ',', '.') }} cobrados ao ano">cobrança mensal</small>
                            </div>
                            <p class="pricing-plan-description">{{ $planDescriptions[$plan->codigo] ?? 'Plano OficialData para organizar e acompanhar sua operação.' }}</p>
                            <p class="pricing-plan-value">Leva {{ \App\Support\Planos\ValorAvulsoEquivalente::rotulo($plan) }} em certidões e consultas por R$&nbsp;{{ number_format($monthlyPrice, 0, ',', '.') }}</p>
                            <div class="pricing-plan-divider"></div>
                            <ul class="pricing-plan-features">
                                @foreach($itens as $item)
                                    <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg>
                                        @if(is_array($item))
                                            <span>{{ $item[0] }}<small class="pricing-plan-sub">{{ $item[1] }}</small></span>
                                        @else
                                            <span>{!! $item !!}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                            <div class="pricing-plan-action">
                                <a href="{{ route('signup') }}" class="pricing-plan-btn">Começar grátis</a>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
            <p class="pricing-plans-note"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.3 3.9L2.8 17a2 2 0 001.7 3h15a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg><span>A cota é mensal. O que passar dela é cobrado do saldo em reais, com o preço mostrado antes de você confirmar. Saldo comprado separadamente não expira.</span></p>

            {{-- "Em breve" vende o futuro sem prometer data (spec §5.2, gancho 8): bloco próprio,
                 nunca dentro da lista de recursos entregues dos cards. --}}
            <aside class="pricing-soon" aria-labelledby="pricing-soon-title">
                <span class="pricing-soon-badge" style="background-color: #fef3c7; color: #92400e;">Em breve</span>
                <h3 id="pricing-soon-title">O que estamos construindo</h3>
                <ul>
                    <li>IA jurídica</li>
                    <li>Modelos de petição</li>
                    <li>Assistente de WhatsApp com domínio próprio</li>
                </ul>
            </aside>
        </div>
    </section>

    {{-- "Por que trocar" (copy sedutora 2026-10, task-8): curto, 3 fatos do produto, entre os
         cards e a tabela comparativa — sem kicker numerado nem heading grande, no mesmo registro
         do bloco de 3 cards logo após o hero (`.pricing-paths`). --}}
    <section class="pricing-switch" aria-label="Por que trocar para a OficialData">
        <div class="pricing-shell pricing-switch-grid">
            <article class="pricing-switch-item">
                <h3>Sua OAB inteira em um só painel</h3>
                <p>Todos os tribunais, intimações no dia.</p>
            </article>
            <article class="pricing-switch-item">
                <h3>Certidões que saem sozinhas</h3>
                <p>Certidões de tribunais pelos nossos robôs, inclusas no plano.</p>
            </article>
            <article class="pricing-switch-item">
                <h3>Cálculos sem limite</h3>
                <p>Atualização judicial e custo do processo em todos os planos pagos.</p>
            </article>
        </div>
    </section>

    {{-- Comparativo: a MESMA matriz de /app/planos, montada por App\Support\Planos\MatrizPlanos.
         Os cards acima vendem cada tier isolado; quem está decidindo entre dois vizinhos precisa
         ler na horizontal — é a pergunta "o que eu ganho subindo de R$ 299 para R$ 799?", e ela
         não se responde comparando duas listas de bullets em colunas diferentes. --}}
    <section id="precos-comparativo" class="pricing-section pricing-section--soft" aria-labelledby="comparativo-title">
        <div class="pricing-shell">
            <header class="pricing-section-head">
                <div>
                    <span class="pricing-kicker">02 — Comparativo</span>
                    <h2 id="comparativo-title" class="pricing-heading">O que muda de um plano para o outro.</h2>
                    <p class="pricing-lead">Só o que varia entre os tiers. O que vale para todos está na faixa abaixo da tabela.</p>
                </div>
            </header>

            {{-- Na tela estreita só os dois primeiros planos cabem, e nada na tabela avisa que há
                 mais dois à direita — sem a dica o visitante lê "Essencial e Pro" e conclui que são
                 esses os planos. Escondida no desktop, onde as quatro colunas já estão à vista. --}}
            <p class="pricing-matrix-hint" aria-hidden="true">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 12h16m0 0l-5-5m5 5l-5 5"/></svg>
                Arraste a tabela para ver os outros planos
            </p>

            {{-- `tabindex` + `role="region"`: com rolagem horizontal, quem navega por teclado precisa
                 conseguir focar o contêiner para rolá-lo. --}}
            <div class="pricing-matrix-scroll" tabindex="0" role="region" aria-labelledby="comparativo-title">
                <table class="pricing-matrix">
                    <caption class="pricing-matrix-caption">Comparativo de recursos por plano de assinatura</caption>
                    <thead>
                        <tr>
                            <th scope="col" class="pricing-matrix-corner">Recurso</th>
                            @foreach($matrizColunas as $codigo => $col)
                                <th scope="col" class="pricing-matrix-plan {{ $col['is_recomendado'] || $col['is_melhor_custo'] ? 'is-destaque' : '' }}">
                                    {{-- Caixa de altura fixa para o nome do plano cair na mesma linha nas
                                         seis colunas, com ou sem selo — e MAIOR que o selo, senão ele
                                         encosta no nome logo abaixo. --}}
                                    <span class="pricing-matrix-flagline">
                                        @if($col['is_recomendado'])
                                            <span class="pricing-matrix-flag is-recomendado">Recomendado</span>
                                        @elseif($col['is_melhor_custo'])
                                            <span class="pricing-matrix-flag is-custo">Melhor custo</span>
                                        @elseif($col['is_ao_custo'])
                                            <span class="pricing-matrix-flag is-ao-custo">Consultas ao custo</span>
                                        @endif
                                    </span>
                                    <span class="pricing-matrix-plan-name">{{ $col['nome'] }}</span>
                                    <span class="pricing-matrix-plan-price">
                                        @if($col['is_free'])
                                            Grátis
                                        @else
                                            R$&nbsp;{{ number_format($col['preco_mes'], 0, ',', '.') }}<small>/mês</small>
                                        @endif
                                    </span>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($matrizGrupos as $grupo => $linhas)
                            <tr class="pricing-matrix-grouprow">
                                {{-- O rótulo vive num `sticky` interno porque a célula com colspan começa
                                     na borda esquerda da TABELA, que sai de vista ao rolar na horizontal —
                                     sem isso a faixa vira uma barra cinza sem texto. --}}
                                <th scope="colgroup" colspan="{{ count($matrizColunas) + 1 }}">
                                    {{-- Escada 2026-10: "Equipe" foi nome de plano da escada velha; na vitrine
                                         pública o grupo se chama "Usuários", a palavra dos cards. --}}
                                    <span class="pricing-matrix-group">{{ $grupo === 'Equipe' ? 'Usuários' : $grupo }}</span>
                                </th>
                            </tr>
                            @foreach($linhas as [$chave, $rotulo, $ajuda])
                                <tr>
                                    <th scope="row" class="pricing-matrix-rowhead">
                                        <span @if($ajuda) title="{{ $ajuda }}" @endif>{{ $rotulo }}</span>
                                    </th>
                                    @foreach($matrizColunas as $codigo => $col)
                                        @php $valor = $col['valores'][$chave]; @endphp
                                        <td class="pricing-matrix-cell {{ $col['is_recomendado'] || $col['is_melhor_custo'] ? 'is-destaque' : '' }}">
                                            @if($valor === true)
                                                <svg class="pricing-matrix-check" fill="none" stroke="currentColor" viewBox="0 0 24 24" role="img" aria-label="Incluído"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            @elseif($valor === false)
                                                <span class="pricing-matrix-no" role="img" aria-label="Não incluído">—</span>
                                            @else
                                                {{ $valor }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="pricing-matrix-all">
                <span class="pricing-matrix-all-title">Incluído em todos os planos</span>
                <ul>
                    @foreach($matrizInclusoEmTodos as $item)
                        <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg><span>{{ $item }}</span></li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>

    {{-- A âncora `precos-consumo` continua sendo esta seção: era a escada por CNPJ (morta em
         2026-08-19) e agora é o consumo inteiro — fonte, kit, monitoramento e cartório. Link
         externo apontando pra cá não pode virar 404 de âncora. --}}
    <section id="precos-consumo" class="pricing-section pricing-section--soft" aria-labelledby="outras-operacoes-title">
        <div class="pricing-shell">
            <header class="pricing-section-head">
                <div>
                    <span class="pricing-kicker">03 — Consultas, processos e imóveis</span>
                    <h2 id="outras-operacoes-title" class="pricing-heading">Fora da cota, você paga por consulta.</h2>
                    <p class="pricing-lead">Cada fonte tem preço próprio; os kits são atalhos com o conjunto pronto. Você vê o total antes de executar e ativa monitoramentos separadamente.</p>
                </div>
            </header>

            <div class="pricing-products">
                <article class="pricing-product pricing-product--sources">
                    <div class="pricing-product-index"><span>01 / 04</span><span class="pricing-product-status">Catálogo vivo</span></div>
                    <h3>Fontes à la carte</h3>
                    <p class="pricing-product-price">{{ number_format($totalFontes, 0, ',', '.') }} <span>fontes disponíveis</span></p>
                    <p class="pricing-product-description">Selecione fontes fiscais, processuais, trabalhistas, de sanções, patrimônio e outros grupos conforme a finalidade do dossiê.</p>
                    <ul>
                        <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg><span>{{ $totalGruposFontes }} grupos de informação</span></li>
                        <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg><span>Preço individual por fonte</span></li>
                        <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg><span>Total confirmado antes da execução</span></li>
                    </ul>
                    <p class="pricing-product-lock">
                        @if($catalogoFontes)
                            <button type="button" data-abrir="modal-catalogo" data-filtro="" class="pricing-catalogo-link">Ver o catálogo com o preço de cada fonte ({{ count($catalogoFontes) }}) →</button>
                        @else
                            <a href="{{ route('solucoes.vertical', ['vertical' => 'advogados']) }}#fontes">Ver como funciona a seleção de fontes →</a>
                        @endif
                    </p>
                </article>

                <article class="pricing-product pricing-product--process">
                    <div class="pricing-product-index"><span>02 / 04</span><span class="pricing-product-status">Recorrente</span></div>
                    <h3>Monitoramento processual</h3>
                    <p class="pricing-product-price">@brl($precoVerificacao) <span>/ verificação de processo</span></p>
                    <p class="pricing-product-description">Acompanhe movimentações, linha do tempo, alertas e prazos dos processos selecionados.</p>
                    <ul>
                        <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg><span>Verificando todo dia, cerca de @brl($precoVerificacao * $verificacoesMes) por mês</span></li>
                        <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg><span>Processo parado é verificado menos vezes e custa menos</span></li>
                        <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg><span>Cancelamento do acompanhamento pela plataforma</span></li>
                    </ul>
                    <p class="pricing-product-lock"><a href="{{ route('solucoes.vertical', ['vertical' => 'advogados']) }}#monitoramento">Entender o monitoramento →</a></p>
                </article>

                <article class="pricing-product pricing-product--watch">
                    <div class="pricing-product-index"><span>03 / 04</span><span class="pricing-product-status">{{ $vigilanciaLigada ? 'Disponível' : 'Catálogo' }}</span></div>
                    <h3>{{ $vigilanciaLigada ? 'Vigilância da parte' : 'Certidões e validade' }}</h3>
                    @if($vigilanciaLigada)
                        <p class="pricing-product-price">@brl($precoVigilancia) <span>/ parte, tribunal e grau por mês</span></p>
                        <p class="pricing-product-description">Detecte ação nova contra CPF ou CNPJ nos tribunais e graus escolhidos, antes de depender da citação. Você escolhe a frequência: @brl($precoVigilancia) verificando 1x por mês, @brl($precoVigilanciaDiario) verificando todo dia útil — @brl($precoVigilanciaEquipe) a partir do plano {{ $planoVigilanciaNome }}. Fim de semana e feriado não são verificados: o tribunal não distribui e o Diário não publica.</p>
                    @else
                        <p class="pricing-product-price">Por fonte <span>/ emissão</span></p>
                        <p class="pricing-product-description">Emita somente as certidões necessárias para o caso e acompanhe a validade quando o documento oficial informa esse prazo.</p>
                    @endif
                    <ul>
                        <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg><span>Escopo e cobertura declarados antes de ativar</span></li>
                        <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg><span>Histórico ligado à pessoa e ao cliente</span></li>
                        <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg><span>Alertas entram na mesma central</span></li>
                    </ul>
                    <p class="pricing-product-lock">A disponibilidade segue o estado operacional da fonte.</p>
                </article>

                <article class="pricing-product pricing-product--registry">
                    <div class="pricing-product-index"><span>04 / 04</span><span class="pricing-product-status">Cotação dinâmica</span></div>
                    <h3>Matrícula e inteiro teor</h3>
                    <p class="pricing-product-price">Por cartório <span>/ documento</span></p>
                    <p class="pricing-product-description">Visualização de matrícula e certidão de inteiro teor pelo RI Digital/ONR, conforme o serviço atendido naquele registro.</p>
                    <ul>
                        <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg><span>Emolumento e margem no preço final</span></li>
                        <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg><span>Valor confirmado antes do protocolo</span></li>
                        <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg><span>Sem pedido quando não é possível cotar</span></li>
                    </ul>
                    <p class="pricing-product-lock"><a href="{{ route('solucoes.vertical', ['vertical' => 'imobiliarias']) }}#imovel">Ver o fluxo imobiliário →</a></p>
                </article>
            </div>

            @if($kitsPublicos)
                {{-- Kits = os presets globais de `consulta_kits`, com o preço que a cobrança pratica
                     (`resumoKit`). A escada do contador (Gratuito · Validação · Licitação ·
                     Compliance) vive aqui como kit de sistema: é a MESMA linha do banco que o app
                     cobra, e foi o que permitiu apagar a seção "Consultas por CNPJ", que anunciava
                     preço de `monitoramento_planos` divergente do catálogo. --}}
                <div class="pricing-kits">
                    <div class="pricing-kits-head">
                        <h3>Kits prontos, quando o conjunto já é conhecido</h3>
                        <p>Mesma cobrança da seleção manual, com o conjunto montado — e desconto onde o kit tem desconto. O preço é por alvo consultado.</p>
                    </div>

                    <div class="pricing-kits-grid">
                        @foreach($kitsPublicos as $kit)
                            <article class="pricing-kit {{ $kit['sistema'] ? 'pricing-kit--sistema' : '' }}">
                                <div class="pricing-kit-top">
                                    <span class="pricing-kit-tag">{{ $kit['sistema'] ? 'Escada do contador' : 'Kit' }}</span>
                                    <span class="pricing-kit-count">{{ $kit['total_fontes'] }} {{ $kit['total_fontes'] === 1 ? 'fonte' : 'fontes' }}</span>
                                </div>
                                <h4>{{ $kit['nome'] }}</h4>
                                <p class="pricing-kit-price">
                                    @if($kit['preco_total'] > 0)
                                        @brl($kit['preco_total']) <span>/ alvo</span>
                                    @else
                                        Grátis <span>/ alvo</span>
                                    @endif
                                </p>
                                @if($kit['tem_desconto'])
                                    <p class="pricing-kit-anchor">Avulso sairia @brl($kit['preco_bruto'])</p>
                                @endif
                                @if($kit['descricao'])
                                    <p class="pricing-kit-desc">{{ $kit['descricao'] }}</p>
                                @endif
                                <p class="pricing-kit-fontes">{{ implode(' · ', $kit['fontes']) }}</p>
                            </article>
                        @endforeach
                    </div>

                    @if($catalogoFontes)
                        <p class="pricing-kits-foot">
                            Qualquer fonte também pode ser consultada sozinha —
                            <button type="button" data-abrir="modal-catalogo" data-filtro="" class="pricing-catalogo-link">ver as {{ count($catalogoFontes) }} fontes com preço</button>.
                        </p>
                    @endif
                </div>
            @endif
        </div>
    </section>

    <section id="clearance" class="pricing-section pricing-section--soft" aria-labelledby="clearance-title">
        <div class="pricing-shell">
            <header class="pricing-section-head">
                <div>
                    <span class="pricing-kicker">04 — Documentos fiscais</span>
                    <h2 id="clearance-title" class="pricing-heading">Clearance para conferir o documento, não só o CNPJ.</h2>
                    <p class="pricing-lead">Valide NF-e e CT-e do acervo ou consulte uma chave diretamente na SEFAZ. Mesma consulta oficial, mesmo preço por documento — muda só por onde você entra.</p>
                </div>
            </header>
            <div class="pricing-documents">
                <div class="pricing-documents-intro">
                    <div>
                        <span class="pricing-kicker pricing-kicker--light">Declared × official</span>
                        <p>O Clearance cruza o que foi declarado nas importações com o snapshot oficial do documento e centraliza os sinais de divergência.</p>
                    </div>
                    <span class="pricing-document-code">NF-e 55/65 · CT-e 57</span>
                </div>
                <article class="pricing-document-card">
                    <div class="pricing-document-top"><span>Acervo OficialData</span><span class="pricing-availability">Operacional</span></div>
                    <h3>Clearance do acervo</h3>
                    <p class="pricing-document-price">R$&nbsp;{{ number_format($clearancePricing['batch_basic'], 2, ',', '.') }} <span>/ documento</span></p>
                    <p>Para notas que já chegaram por SPED ou XML e precisam de conferência operacional.</p>
                    <ul><li>Status e snapshot SEFAZ</li><li>Validação contábil local</li><li>Processamento individual ou em lote</li></ul>
                </article>
                <article class="pricing-document-card">
                    <div class="pricing-document-top">
                        <span>Chave de acesso</span>
                        <span class="pricing-availability {{ empty($clearancePricing['search_enabled']) ? 'pricing-availability--limited' : '' }}">{{ !empty($clearancePricing['search_enabled']) ? 'Operacional' : 'Disponibilidade controlada' }}</span>
                    </div>
                    <h3>Busca avulsa</h3>
                    <p class="pricing-document-price">R$&nbsp;{{ number_format($clearancePricing['search'], 2, ',', '.') }} <span>/ documento</span></p>
                    <p>Consulta direta pela chave, sem precisar importar o documento antes.</p>
                    <ul><li>NF-e, NFC-e e CT-e</li><li>Consulta oficial por chave</li><li>Reconsulta somente com confirmação</li></ul>
                </article>
            </div>
        </div>
    </section>

    <section id="saldo-avulso" class="pricing-section pricing-wallet" aria-labelledby="saldo-title">
        <div class="pricing-shell pricing-wallet-grid">
            <div>
                <span class="pricing-kicker">05 — Saldo avulso</span>
                <h2 id="saldo-title" class="pricing-heading">Use sem assinatura. Complemente sem trocar de plano.</h2>
                <p class="pricing-lead">A recarga é opcional e só acontece quando você decide pagar. O saldo comprado fica na conta para usar no seu ritmo.</p>
                <ul class="pricing-wallet-proof">
                    <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg><span><strong>Recarga mínima de R$&nbsp;{{ number_format($minimumDeposit, 0, ',', '.') }}</strong> — diferente do bônus gratuito de até @brl($trialBalance).</span></li>
                    <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg><span>Não existe pacote fechado: você informa qualquer valor acima do mínimo e paga só isso.</span></li>
                    <li><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M5 13l4 4L19 7"/></svg><span>Não há conversão confusa: os preços e o saldo são sempre apresentados em reais.</span></li>
                </ul>
            </div>
            <div class="pricing-wallet-card">
                <div class="pricing-wallet-custom">
                    <small>Valor personalizado</small>
                    <strong>A partir de R$&nbsp;{{ number_format($minimumDeposit, 0, ',', '.') }}</strong>
                    <p>Escolha o valor no checkout. Saldo comprado sem prazo de expiração.</p>
                </div>
                <ul class="pricing-wallet-meta">
                    <li><span>Como se paga</span><strong>Cartão ou Pix, pelo Mercado Pago</strong></li>
                    <li><span>Quando entra</span><strong>Assim que o pagamento é confirmado</strong></li>
                    <li><span>Recompra automática</span><strong>Opcional, no valor que você definir</strong></li>
                </ul>
            </div>
        </div>
    </section>

    <section class="pricing-section" aria-labelledby="faq-pricing-title">
        <div class="pricing-shell pricing-faq-grid">
            <div>
                <span class="pricing-kicker">06 — Sem letras miúdas</span>
                <h2 id="faq-pricing-title" class="pricing-heading">O essencial antes de decidir.</h2>
                <p class="pricing-lead">Planos e saldo avulso podem coexistir. Você escolhe a estrutura que faz sentido agora.</p>
                <p class="pricing-faq-help">Ainda ficou alguma dúvida? <a href="{{ route('agendar') }}">Converse com um especialista →</a></p>
            </div>
            <div>
                <details class="pricing-faq-item" open>
                    <summary><span class="pricing-faq-num">01</span><span class="pricing-faq-question">Eu ganho até @brl($trialBalance) ou preciso pagar R$&nbsp;{{ number_format($minimumDeposit, 0, ',', '.') }} para começar?</span><span class="pricing-faq-plus" aria-hidden="true"></span></summary>
                    <div class="pricing-faq-answer">A conta é grátis e sem cartão. Você ganha @brl($bonusFormulario) ao responder algumas perguntas e até @brl($trialBalance) no total depois de uma conversa rápida com a gente. Os R$&nbsp;{{ number_format($minimumDeposit, 0, ',', '.') }} são apenas o mínimo de uma recarga paga, caso você decida adicionar saldo depois.</div>
                </details>
                <details class="pricing-faq-item">
                    <summary><span class="pricing-faq-num">02</span><span class="pricing-faq-question">Preciso assinar um plano para fazer consultas?</span><span class="pricing-faq-plus" aria-hidden="true"></span></summary>
                    <div class="pricing-faq-answer">Não. Você pode permanecer no Gratuito e usar saldo avulso. Os planos pagos fazem sentido para quem acompanha processos todo mês: trazem o monitoramento pela OAB, cota mensal de certidões, consultas e processos de terceiros, e mais usuários.</div>
                </details>
                <details class="pricing-faq-item">
                    <summary><span class="pricing-faq-num">03</span><span class="pricing-faq-question">O saldo expira?</span><span class="pricing-faq-plus" aria-hidden="true"></span></summary>
                    <div class="pricing-faq-answer">O saldo comprado separadamente não expira. O bônus gratuito é promocional e vale por {{ $trialDays }} dias. A cota do plano é mensal: certidões, consultas e processos de terceiros contam dentro do mês.</div>
                </details>
                <details class="pricing-faq-item">
                    <summary><span class="pricing-faq-num">04</span><span class="pricing-faq-question">Qual é a vantagem do ciclo anual?</span><span class="pricing-faq-plus" aria-hidden="true"></span></summary>
                    <div class="pricing-faq-answer">O seletor acima mostra o valor mensal equivalente e o total cobrado no ano para cada plano. Assim você compara a condição anual vigente com a cobrança mês a mês antes de escolher.</div>
                </details>
                <details class="pricing-faq-item">
                    <summary><span class="pricing-faq-num">05</span><span class="pricing-faq-question">Posso mudar de plano depois?</span><span class="pricing-faq-plus" aria-hidden="true"></span></summary>
                    <div class="pricing-faq-answer">Sim. A área autenticada permite upgrade, downgrade e cancelamento. Seus dados e histórico permanecem na conta; os usuários, recursos e a cota do novo plano passam a valer na troca.</div>
                </details>
            </div>
        </div>
    </section>

    <section class="pricing-final" aria-labelledby="pricing-final-title">
        <div class="pricing-shell pricing-final-inner">
            <span class="pricing-kicker pricing-kicker--light">Seu primeiro dossiê começa aqui</span>
            <h2 id="pricing-final-title">Teste a OficialData com até @brl($trialBalance). Sem pagar para descobrir se faz sentido.</h2>
            <p>Crie a conta, responda algumas perguntas e use o bônus por {{ $trialDays }} dias. Plano ou recarga só entram quando você decidir avançar.</p>
            <div class="pricing-final-actions">
                <a href="{{ route('signup') }}" class="btn-cta">Criar conta grátis</a>
                <a href="{{ route('agendar') }}" class="pricing-secondary-btn">Falar com especialista</a>
            </div>
        </div>
    </section>
</div>

@if($catalogoFontes)
    @include('landing_page.partials.modal-catalogo', [
        'id' => 'modal-catalogo',
        'fontes' => $catalogoFontes,
        'totalPj' => $catalogoFontesPj,
        'totalPf' => $catalogoFontesPf,
    ])
@endif
