<?php

use App\Support\Landing\VerticaisSolucoes;
use App\Support\Marca;

use function Pest\Laravel\get;

it('apresenta o hub como mapa das três trilhas, não como página de produto fiscal', function () {
    get('/solucoes')
        ->assertOk()
        ->assertSee('Um documento entra. Uma', false)
        ->assertSee('Trilha fiscal')
        ->assertSee('Trilha pública')
        ->assertSee('Trilha processual')
        // Os capítulos longos passaram a viver nas páginas por vertical. Se voltarem para o hub,
        // as quatro páginas competem pela mesma busca — que é o motivo de o hub ter encolhido.
        ->assertDontSee('Clearance de documentos')
        ->assertDontSee('Quatro camadas para decidir')
        ->assertDontSee('Seis produtos. Um só radar fiscal.', false);
});

it('abre uma porta para cada vertical a partir do hub', function () {
    $response = get('/solucoes')->assertOk();

    foreach (VerticaisSolucoes::all() as $vertical) {
        $response->assertSee('href="/solucoes/'.$vertical['slug'].'"', false)
            ->assertSee($vertical['card_titulo']);
    }
});

it('usa o bônus de qualificação configurado no CTA da página', function () {
    config()->set('bonus_qualificacao.teto_atendimento', 27.50);
    config()->set('bonus_qualificacao.validade_dias', 45);

    get('/solucoes')
        ->assertOk()
        ->assertSee("até R$\u{A0}37,50 grátis")
        ->assertSee('por 45 dias');
});

it('anima as barras do radar operacional com preenchimento e varredura escalonados', function () {
    get('/solucoes')
        ->assertOk()
        ->assertSee('@keyframes sol-radar-fill', false)
        ->assertSee('.sol-radar-track i::after', false)
        ->assertSee('--delay: 0ms', false)
        ->assertSee('--delay: 260ms', false)
        ->assertSee('--delay: 520ms', false)
        ->assertSee('prefers-reduced-motion: reduce', false);
});

it('responde 404 em vertical fora do catálogo', function () {
    get('/solucoes/dentistas')->assertNotFound();
});

it('publica canonical e breadcrumb próprios em cada vertical', function () {
    foreach (VerticaisSolucoes::all() as $vertical) {
        get('/solucoes/'.$vertical['slug'])
            ->assertOk()
            ->assertSee(Marca::url().'/solucoes/'.$vertical['slug'], false)
            ->assertSee($vertical['seo_title'], false);
    }
});

it('mantém os capítulos fiscais na página de contadores', function () {
    get('/solucoes/contadores')
        ->assertOk()
        ->assertSee('Do arquivo bruto à', false)
        ->assertSee('EFD ICMS/IPI e PIS/COFINS')
        ->assertSee('XML de NF-e em massa')
        ->assertSee('Resumo Fiscal por competência')
        ->assertSee('Quatro camadas para decidir')
        ->assertSee('Score Fiscal')
        ->assertSee('Clearance de documentos')
        ->assertSee('Preparado para migrar sem perder o fio do crédito.', false)
        ->assertSee('crédito potencial, crédito aproveitável e valor estimado em risco', false)
        ->assertSee('não reduzem o valor estimado em R$ sem evidência oficial de recolhimento', false)
        ->assertSee('não apuração oficial nem garantia de aproveitamento', false);
});

it('mostra na página de advogados os preços que a cobrança realmente usa', function () {
    // A landing lê o MESMO config da cobrança: número de vitrine divergindo da fatura é promessa
    // quebrada na primeira conta. Valores propositalmente diferentes do default para provar que a
    // página não tem número hardcoded na copy.
    config()->set('monitoramento_processos.preco.por_varredura', 0.90);
    config()->set('monitoramento_processos.vigilancia_parte.habilitada', true);
    // A vigilância tem preço POR CADÊNCIA desde 2026-08-18: a manchete leva o piso (o número que
    // responde "quanto custa começar") e a copy diz o teto, senão "a partir de" viraria armadilha.
    config()->set('monitoramento_processos.vigilancia_parte.precos', [1 => 57.00, 30 => 9.00]);

    get('/solucoes/advogados')
        ->assertOk()
        ->assertSee("R$\u{A0}0,90", false)
        // 30 verificações × R$ 0,90 — a projeção também sai do config, não de copy fixa.
        ->assertSee("R$\u{A0}27,00 por mês", false)
        ->assertSee("R$\u{A0}9,00", false)
        ->assertSee("R$\u{A0}57,00", false)
        ->assertSee('por parte vigiada / mês, por tribunal e grau', false);
});

it('esconde a vigilância da parte quando a venda está desligada', function () {
    config()->set('monitoramento_processos.vigilancia_parte.habilitada', false);

    get('/solucoes/advogados')
        ->assertOk()
        ->assertSee('por verificação de processo', false)
        ->assertDontSee('por parte vigiada / mês, por tribunal e grau', false);
});

it('descreve o contencioso na página de advogados sem prometer o que não existe', function () {
    get('/solucoes/advogados')
        ->assertOk()
        ->assertSee('A ação nova aparece', false)
        ->assertSee('Busca por CPF ou CNPJ')
        ->assertSee('A descoberta é caução, não uma segunda receita.', false)
        ->assertSee('Agenda de prazos')
        ->assertSee('Atualização de débito judicial')
        ->assertSee('Custo de processo')
        // Honorários tem slot desabilitado no produto e nenhum motor: docs/produtos/calculos/README.md.
        ->assertDontSee('Cálculo de honorários', false);
});

it('vende imobiliária pelo dossiê da pessoa e pelo fluxo registral já operacional', function () {
    get('/solucoes/imobiliarias')
        ->assertOk()
        ->assertSee('Due diligence do vendedor')
        ->assertSee('Vendedor pessoa jurídica', false)
        ->assertSee('Vendedor pessoa física', false)
        ->assertSee('Fraude à execução é o achado que derruba o negócio.', false)
        ->assertSee('Cartório e visualização da matrícula', false)
        ->assertSee('Certidão de inteiro teor', false)
        ->assertSee('RI Digital/ONR', false)
        ->assertSee('preço confirmado por cartório', false)
        ->assertSee('IPTU continua fora deste fluxo', false)
        ->assertDontSee('não estão integrados', false);
});

it('liga o CTA de cada vertical à persona correspondente do cadastro', function () {
    foreach (VerticaisSolucoes::all() as $vertical) {
        get('/solucoes/'.$vertical['slug'])
            ->assertOk()
            ->assertSee('persona='.$vertical['persona'], false);
    }
});

/**
 * Prime o cache de `ResumoFontesPublicas` e devolve o MESMO snapshot que a página vai renderizar.
 *
 * Sem isso o teste comparava a página (que lê o array cacheado) com uma leitura nova do
 * `CatalogoFontesAvulsas` — e as duas podem discordar dentro da mesma execução, porque a
 * disponibilidade depende do breaker, que vive fora do processo. O teste ficava vermelho por
 * corrida, não por regressão.
 */
function snapshotFontes(): array
{
    cache()->forget('landing_resumo_fontes_v2');

    return App\Support\Landing\ResumoFontesPublicas::porGrupo();
}

it('publica o catálogo de fontes inteiro nas quatro páginas', function () {
    $grupos = snapshotFontes();
    $vendaveis = collect($grupos)->flatMap(fn (array $g) => $g['nomes']);

    expect($vendaveis)->not->toBeEmpty();

    foreach (['/solucoes', '/solucoes/contadores', '/solucoes/advogados', '/solucoes/imobiliarias'] as $url) {
        $response = get($url)->assertOk();

        // A seção é a MESMA nas quatro: filtrar por vertical esconderia o tamanho do catálogo,
        // que é justamente o argumento. O que muda entre páginas é só a ordem dos grupos.
        foreach ($vendaveis as $nome) {
            $response->assertSee($nome, false);
        }
    }
});

it('só entrega para a landing as fontes vendáveis agora', function () {
    // Invariante da FONTE de dados, não da página: o partial itera exatamente o que este método
    // devolve. Testar via HTML só reintroduziria a corrida com o cache — a página lê o array
    // cacheado e uma releitura fresca do catálogo pode discordar dentro da mesma execução.
    $grupos = snapshotFontes();

    $publicados = collect($grupos)->flatMap(fn (array $g) => $g['nomes']);
    $estados = collect(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $g) => $g['fontes'])
        ->mapWithKeys(fn (array $f) => [$f['nome'] => $f['estado']]);

    expect($publicados)->not->toBeEmpty();

    foreach ($publicados as $nome) {
        expect($estados[$nome] ?? 'disponivel')->toBe('disponivel', "fonte publicada sem estar vendável: $nome");
    }

    foreach ($grupos as $chave => $grupo) {
        expect($grupo['disponiveis'])->toBeLessThanOrEqual($grupo['total'], "contagem incoerente no grupo $chave");
    }
});

it('declara na página quantas fontes ainda estão em integração', function () {
    $grupos = snapshotFontes();
    $totalCatalogo = array_sum(array_column($grupos, 'total'));
    $totalDisponivel = array_sum(array_column($grupos, 'disponiveis'));
    $emIntegracao = array_sum(array_column($grupos, 'total')) - array_sum(array_column($grupos, 'disponiveis'));

    expect(App\Support\Landing\ResumoFontesPublicas::totalCatalogo())->toBe($totalCatalogo);

    $response = get('/solucoes')
        ->assertOk()
        ->assertSee($totalCatalogo.' fontes mapeadas no catálogo', false)
        ->assertSee((string) $totalDisponivel, false);

    // O total do catálogo continua sendo dito — o que some da lista é a promessa, não o número.
    if ($emIntegracao > 0) {
        $response->assertSee('fontes já estão mapeadas e entram conforme a origem oficial libera', false);
    }
});

it('marca as fontes que exigem finalidade declarada', function () {
    $sensiveis = collect(snapshotFontes())
        ->flatMap(fn (array $g) => $g['fontes'])
        ->where('sensivel', true);

    $response = get('/solucoes')
        ->assertOk()
        // A nota de rodapé explica o selo e não depende de haver fonte sensível vendável agora.
        ->assertSee('trata dado pessoal e exige declaração de propósito antes da consulta', false);

    if ($sensiveis->isNotEmpty()) {
        $response->assertSee('Exige finalidade declarada (LGPD)', false)
            ->assertSee($sensiveis->first()['nome'], false);
    }
});

it('abre o catálogo pelos grupos em destaque, sem quebrar a ordem', function () {
    // Não dá para fixar o RÓTULO do primeiro grupo: quais fontes estão vendáveis muda por
    // ambiente (env de fontes liberadas, breaker, `fonte_precos`), e um grupo sem nenhuma
    // disponível não é renderizado. O invariante que interessa é a ORDEM: nenhum grupo comum
    // pode aparecer antes de um grupo em destaque.
    foreach (['/solucoes', '/solucoes/contadores', '/solucoes/advogados', '/solucoes/imobiliarias'] as $url) {
        preg_match_all('/<div class="sol-fontes-row ([^"]*)"/', get($url)->assertOk()->getContent(), $m);

        expect($m[1])->not->toBeEmpty("nenhum grupo de fontes renderizado em $url");

        $emDestaque = array_map(fn (string $classes) => str_contains($classes, 'sol-fontes-row--destaque'), $m[1]);
        $primeiroComum = array_search(false, $emDestaque, true);

        if ($primeiroComum !== false) {
            expect(array_slice($emDestaque, $primeiroComum))->each->toBeFalse();
        }
    }
});

it('nunca abre o hub pelo grupo de fontes sensíveis', function () {
    preg_match('/sol-fontes-row-label">\s*<h3>([^<]+)<\/h3>/', get('/solucoes')->getContent(), $m);

    // "Pessoa física" concentra antecedentes e mandado de prisão. É a primeira ordem do
    // config/advocacia.grupos, e sem destaque explícito o hub abriria por ela.
    expect($m[1] ?? '')->not->toBe('Pessoa física');
});

it('anuncia as páginas por vertical no sitemap', function () {
    cache()->forget('sitemap_xml_conteudos_v4');

    $response = get('/sitemap.xml')->assertOk();

    foreach (VerticaisSolucoes::SLUGS as $slug) {
        $response->assertSee(Marca::url().'/solucoes/'.$slug, false);
    }
});

it('leva a persona escolhida na landing para o formulário de cadastro', function () {
    get('/cadastro?persona=imobiliaria')
        ->assertOk()
        ->assertSee('value="imobiliaria" checked', false);

    // Valor fora de User::PERSONAS não pode marcar nada além do default.
    get('/cadastro?persona=hacker')
        ->assertOk()
        ->assertSee('value="empresa" checked', false);
});
