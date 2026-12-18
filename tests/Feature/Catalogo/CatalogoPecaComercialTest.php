<?php

use App\Services\Advocacia\CatalogoPecaComercial;

/**
 * A peça comercial é um RECORTE do catálogo de venda, não uma segunda lista.
 *
 * O risco que estes testes guardam é o de sempre que existem duas portas para o mesmo dado: a
 * peça impressa anunciar preço, estado ou cobertura que a vitrine não pratica. Por isso tudo aqui
 * confere o builder CONTRA `CatalogoFontesAvulsas::grupos()`, nunca contra número fixo — fonte
 * nova entra no catálogo e a peça acompanha sem editar teste.
 */
it('só publica fonte que está vendável agora', function () {
    $peca = app(CatalogoPecaComercial::class)->montar();

    $registry = app(\App\Services\Consultas\FonteRegistry::class);

    $vendaveis = collect(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn ($g) => $g['fontes'])
        ->where('estado', 'disponivel')
        // Vendável e divulgável são coisas diferentes: as do bot do Telegram e as de base privada
        // (bureau de crédito) vendem e não saem em peça. Ver os testes dedicados abaixo.
        ->reject(fn ($f) => $registry->get($f['chave'])?->provider() === 'skynet'
            || ! \App\Support\EsferaFonte::publicavel($f['chave']))
        ->pluck('chave')
        ->sort()
        ->values();

    $publicadas = collect($peca['grupos'])
        ->flatMap(fn ($g) => $g['fontes'])
        ->pluck('chave')
        ->sort()
        ->values();

    expect($publicadas->all())->toBe($vendaveis->all())
        ->and($peca['total'])->toBe($vendaveis->count());
});

it('não publica nenhuma fonte do bot do Telegram', function () {
    // 🔴 Decisão do Felipe, 2026-09-14: revenda de dado pessoal de terceiro (CPF por nome, titular
    // de telefone e de e-mail, ficha investigativa, veicular) não entra em peça que circula fora da
    // plataforma. Elas SEGUEM vendáveis na tela — o corte é de divulgação, não de venda, e é por
    // isso que este teste olha a peça e não o catálogo.
    //
    // O corte é por PROVEDOR para que fonte nova do mesmo bot nasça de fora sem ninguém lembrar de
    // editar lista nenhuma; é justamente isso que esta asserção trava.
    $registry = app(\App\Services\Consultas\FonteRegistry::class);
    $peca = app(CatalogoPecaComercial::class)->montar();

    $publicadas = collect($peca['grupos'])->flatMap(fn ($g) => $g['fontes'])->pluck('chave');

    $vazadas = $publicadas->filter(
        fn (string $chave) => $registry->get($chave)?->provider() === 'skynet'
    );

    expect($vazadas->values()->all())->toBe([], 'fonte do bot na peça: '.$vazadas->implode(', '));

    // E o corte precisa ter de fato mordido: se um dia o catálogo não tiver mais fonte `skynet`,
    // o teste acima passaria sozinho e pararia de provar qualquer coisa.
    $noCatalogo = collect(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn ($g) => $g['fontes'])
        ->filter(fn ($f) => $registry->get($f['chave'])?->provider() === 'skynet');

    expect($noCatalogo)->not->toBeEmpty('não há fonte `skynet` no catálogo — o teste virou tautologia');
});

it('não publica grupo vazio', function () {
    $peca = app(CatalogoPecaComercial::class)->montar();

    // Desde que as fontes a caminho entraram na lista, um grupo pode existir só com elas — o que
    // não pode é existir sem nenhuma das duas.
    foreach ($peca['grupos'] as $grupo) {
        expect(count($grupo['fontes']) + count($grupo['em_breve']))->toBeGreaterThan(0)
            ->and($grupo['label'])->not->toBeEmpty();
    }
});

it('lista as fontes a caminho sem somá-las em nenhuma contagem', function () {
    $peca = app(CatalogoPecaComercial::class)->montar();

    $disponiveis = collect($peca['grupos'])->flatMap(fn ($g) => $g['fontes']);
    $aCaminho = collect($peca['grupos'])->flatMap(fn ($g) => $g['em_breve']);

    // Decisão do Felipe, 2026-09-14: "põe as que estão em manutenção na lista, inclusas elas".
    expect($aCaminho)->not->toBeEmpty('nenhuma fonte a caminho — o teste deixou de provar algo')
        ->and($peca['total_em_breve'])->toBe($aCaminho->count());

    // 🔴 Nenhuma delas pode estar à venda, e nenhuma pode vazar para o que a capa conta: "97 das
    // 148" incluiria no argumento comercial o que ainda não entrega.
    expect($aCaminho->pluck('estado')->unique()->values()->all())->not->toContain('disponivel')
        ->and($peca['total'])->toBe($disponiveis->count())
        ->and(collect($peca['esferas'])->sum('total'))->toBe($disponiveis->count())
        ->and(collect($peca['faixas'])->sum('total'))->toBe($disponiveis->count());

    // O corte do bot do Telegram vale também para a promessa.
    $registry = app(\App\Services\Consultas\FonteRegistry::class);
    expect($aCaminho->filter(fn ($f) => $registry->get($f['chave'])?->provider() === 'skynet'))->toBeEmpty();
});

it('reparte o total inteiro entre as esferas', function () {
    $peca = app(CatalogoPecaComercial::class)->montar();

    expect(collect($peca['esferas'])->sum('total'))->toBe($peca['total']);

    // Ordem decrescente: a capa desenha barra proporcional e uma barra fora de ordem
    // faria a maior aparecer no meio.
    $totais = collect($peca['esferas'])->pluck('total')->all();
    expect($totais)->toBe(collect($totais)->sortDesc()->values()->all());
});

it('elege como preço de manchete o valor mais frequente do catálogo', function () {
    $peca = app(CatalogoPecaComercial::class)->montar();

    $contagem = collect($peca['grupos'])
        ->flatMap(fn ($g) => $g['fontes'])
        ->reject(fn ($f) => $f['a_partir_de'])
        ->countBy(fn ($f) => number_format($f['preco'], 2, '.', ''));

    expect($peca['manchete']['total'])->toBe($contagem->max())
        ->and((string) number_format($peca['manchete']['preco'], 2, '.', ''))
        ->toBe((string) $contagem->search($contagem->max()));
});

it('marca como "a partir de" toda fonte de repasse, e só ela', function () {
    $registry = app(\App\Services\Consultas\FonteRegistry::class);
    $peca = app(CatalogoPecaComercial::class)->montar();

    foreach (collect($peca['grupos'])->flatMap(fn ($g) => $g['fontes']) as $fonte) {
        $instancia = $registry->get($fonte['chave']);
        $repasse = $instancia instanceof \App\Services\Consultas\Contracts\FontePrecoDinamico;

        expect($fonte['a_partir_de'])->toBe($repasse, "fonte {$fonte['chave']}");
    }
});

it('entrega toda fonte com nome e preço utilizáveis pela peça', function () {
    $peca = app(CatalogoPecaComercial::class)->montar();

    foreach (collect($peca['grupos'])->flatMap(fn ($g) => $g['fontes']) as $fonte) {
        expect($fonte['nome'])->not->toBeEmpty("fonte {$fonte['chave']} sem nome")
            ->and($fonte['preco'])->toBeGreaterThanOrEqual(0)
            // Sem marca a linha cai no monograma, e ele precisa de letra para desenhar.
            ->and($fonte['monograma'])->not->toBeEmpty();
    }
});

it('usa preço de TABELA — a peça não conhece comprador', function () {
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $peca = app(CatalogoPecaComercial::class)->montar();

    foreach (collect($peca['grupos'])->flatMap(fn ($g) => $g['fontes'])->take(25) as $fonte) {
        expect($fonte['preco'])->toBe($catalogo->precoDe($fonte['chave']), "fonte {$fonte['chave']}");
    }
});

it('reparte o total inteiro entre as faixas de preço', function () {
    $peca = app(CatalogoPecaComercial::class)->montar();

    // Mesma disciplina das esferas: a folha do índice afirma "121 fontes" no topo e soma os três
    // degraus embaixo. Se os números não fecharem, o leitor pega a peça mentindo sozinha.
    expect(collect($peca['faixas'])->sum('total'))->toBe($peca['total']);

    // Os dois primeiros degraus saem dos MENORES preços distintos do catálogo, nesta ordem.
    $fixos = collect($peca['grupos'])
        ->flatMap(fn ($g) => $g['fontes'])
        ->reject(fn ($f) => $f['a_partir_de'])
        ->pluck('preco')
        ->unique()
        ->sort()
        ->values();

    expect($peca['faixas'][0]['label'])->toBe('R$ '.number_format($fixos[0], 2, ',', '.'))
        ->and($peca['faixas'][1]['label'])->toBe('R$ '.number_format($fixos[1], 2, ',', '.'));

    // Fonte de repasse nunca vira degrau fechado: o emolumento varia por UF, e anunciá-lo como
    // preço cravado é a promessa que o cartório do Rio desmente.
    $repasse = collect($peca['grupos'])->flatMap(fn ($g) => $g['fontes'])->where('a_partir_de', true);
    expect($repasse)->not->toBeEmpty()
        ->and($peca['faixas'][2]['total'])->toBeGreaterThanOrEqual($repasse->count());
});

it('lê a oferta do CTA da config do trial, nunca de texto escrito no desenho', function () {
    config()->set('trial.validade_dias', 11);
    config()->set('trial.aprovacao_manual', true);

    $peca = app(CatalogoPecaComercial::class)->montar();

    // O CTA circula por e-mail muito depois de a peça ser gerada. Número escrito no Blade vira
    // promessa vencida no dia em que o trial mudar — é o mesmo princípio da manchete.
    // 🔴 Desde 2026-09-30 o trial NÃO concede saldo: a oferta não tem campo de saldo para o
    // desenho prometer. O plano do trial muda com o tempo (Comercial em 13/10/2026, Escritório desde
    // 09/12/2026): o nome vem de `TrialOferta::plano()`, lido de `trial.plano_manual_codigo`, e o
    // teste confere contra ele, sem o nome escrito aqui.
    expect($peca['oferta'])->not->toHaveKey('saldo')
        ->and($peca['oferta']['dias'])->toBe(11)
        ->and($peca['oferta']['plano'])->toBe(\App\Support\TrialOferta::plano())
        ->and($peca['oferta']['aprovacao_manual'])->toBeTrue();

    $html = view('reports.catalogo-comercial', ['peca' => $peca])->render();

    expect($html)->toContain('11 dias do '.\App\Support\TrialOferta::plano())
        ->and($html)->not->toMatch('/R\$\s*\d+[^<]*de saldo|saldo de R\$|ganhe saldo/iu');
});

it('não publica base privada — score, Quod e renda ficam fora da peça', function () {
    // Decisão do Felipe, 2026-10-13: o catálogo que circula fora da plataforma lista só fonte de
    // origem OFICIAL. Quem diz o que é base privada é `EsferaFonte` (esfera `privada`), a mesma
    // régua das páginas públicas — e não o provedor: protestos e CADIN nacional saem pela Sollos,
    // mas a origem deles é cartório e PGFN, e por isso FICAM.
    $peca = app(CatalogoPecaComercial::class)->montar();

    $publicadas = collect($peca['grupos'])
        ->flatMap(fn ($g) => array_merge($g['fontes'], $g['em_breve']))
        ->pluck('chave');

    $vazadas = $publicadas->reject(fn (string $chave) => \App\Support\EsferaFonte::publicavel($chave));

    expect($vazadas->values()->all())->toBe([], 'base privada na peça: '.$vazadas->implode(', '))
        ->and($publicadas)->toContain('protestos');

    $noCatalogo = collect(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn ($g) => $g['fontes'])
        ->reject(fn ($f) => \App\Support\EsferaFonte::publicavel($f['chave']));

    expect($noCatalogo)->not->toBeEmpty('nenhuma base privada no catálogo — o teste virou tautologia');
});

it('sem preço, a peça não imprime valor nenhum', function () {
    // Versão para prospecção em que a conversa é sobre O QUE consultamos, não sobre quanto custa
    // (2026-10-13). Qualquer "R$" que sobre no papel desmente a escolha.
    $peca = app(CatalogoPecaComercial::class)->montar(comPreco: false);

    expect($peca['com_preco'])->toBeFalse()
        ->and($peca['orgaos'])->toBeGreaterThan(0);

    $html = view('reports.catalogo-comercial', ['peca' => $peca])->render();

    expect($html)->not->toContain('R$')
        ->and($html)->not->toContain('por consulta')
        ->and($html)->not->toContain('Quanto custa');
});

it('com preço continua imprimindo o preço de tabela', function () {
    $peca = app(CatalogoPecaComercial::class)->montar();

    expect($peca['com_preco'])->toBeTrue();

    $html = view('reports.catalogo-comercial', ['peca' => $peca])->render();

    expect($html)->toContain('R$')
        ->and($html)->toContain('Quanto custa a consulta');
});

/**
 * Mapa chave da fonte → slug da API, só das APIs que um cliente consegue chamar hoje. Derivado do
 * catálogo da API, nunca de lista fixa: API que abre ou fecha muda a peça sem editar teste.
 *
 * @return array<string, string>
 */
function apisAbertasNaPeca(): array
{
    // Uma chave de fonte pode ter várias specs (a CND estadual tem a unificada e uma por UF): o slug
    // é o da spec CANÔNICA da chave (`canonicas()`), nunca a última do laço.
    $apis = app(\App\Services\Api\CatalogoApisProprias::class);
    $publicas = $apis->publicas();

    return collect($apis->canonicas())
        ->filter(fn ($spec) => $spec->integravel() && isset($publicas[$spec->slug()]))
        ->map(fn ($spec) => $spec->slug())
        ->all();
}

it('marca com o slug da API só as fontes cuja API está aberta a cliente', function () {
    // Até 27/10/2026 a peça dizia "as mesmas fontes por API" e imprimia a chave interna como se
    // fosse o identificador da chamada — com 6 APIs abertas de mais de 200 fontes.
    $abertas = apisAbertasNaPeca();
    expect($abertas)->not->toBeEmpty('nenhuma API aberta no ambiente — o teste virou tautologia');

    $peca = app(CatalogoPecaComercial::class)->montar();
    $linhas = collect($peca['grupos'])->flatMap(fn ($g) => [...$g['fontes'], ...$g['em_breve']]);

    $marcadas = $linhas->filter(fn ($f) => $f['api_slug'] !== null)->mapWithKeys(fn ($f) => [$f['chave'] => $f['api_slug']]);
    $esperadas = collect($abertas)->only($linhas->pluck('chave')->all());

    expect($marcadas->sortKeys()->all())->toBe($esperadas->sortKeys()->all())
        ->and($peca['total_api'])->toBe(
            collect($peca['grupos'])->flatMap(fn ($g) => $g['fontes'])->whereNotNull('api_slug')->count()
        );
});

it('não promete API para o catálogo inteiro', function () {
    $peca = app(CatalogoPecaComercial::class)->montar();
    $html = view('reports.catalogo-comercial', ['peca' => $peca])->render();

    $comApi = collect($peca['grupos'])->flatMap(fn ($g) => [...$g['fontes'], ...$g['em_breve']])->whereNotNull('api_slug');
    $semApi = collect($peca['grupos'])->flatMap(fn ($g) => $g['fontes'])->whereNull('api_slug')->first();

    expect($html)->not->toContain('As mesmas fontes por API')
        ->and($html)->not->toContain('mesmo nome que o seu sistema chama por token')
        ->and(substr_count($html, 'class="linha__slug'))->toBe($comApi->count())
        ->and($html)->toContain($comApi->first()['api_slug'])
        ->and($html)->not->toContain('>'.$semApi['chave'].'<');
});
