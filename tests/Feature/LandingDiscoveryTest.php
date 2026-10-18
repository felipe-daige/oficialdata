<?php

use App\Support\Marca;

use function Pest\Laravel\get;

it('publica referência institucional com identidade estruturada conectada', function () {
    $response = get('/sobre')->assertOk()
        ->assertSee('O que é a OficialData?')
        ->assertSee('plataforma privada e independente')
        ->assertSee('href="'.Marca::url('/sobre').'"', false);

    preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $response->getContent(), $matches);
    $schemas = collect($matches[1])->map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR));
    $organization = $schemas->firstWhere('@type', 'Organization');
    $about = $schemas->firstWhere('@type', 'AboutPage');
    expect($organization['@id'])->toBe(Marca::url('/#organization'))
        ->and($about['mainEntity']['@id'])->toBe($organization['@id'])
        ->and($about['about']['publisher']['@id'])->toBe($organization['@id'])
        ->and($schemas->firstWhere('@type', 'BreadcrumbList')['itemListElement'])->toHaveCount(2);
});

it('descobre referência e catálogo pelo sitemap e pelo resumo textual', function () {
    get('/sitemap.xml')->assertOk()
        ->assertSee(Marca::url('/sobre').'</loc>', false)
        ->assertSee(Marca::url('/apis').'</loc>', false);

    config(['bonus_qualificacao.teto_atendimento' => 27, 'bonus_qualificacao.validade_dias' => 14]);
    get('/llms.txt')->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
        ->assertSee(Marca::url('/sobre'), false)
        ->assertSee(Marca::url('/consulta'), false)
        ->assertSee(Marca::url('/apis'), false)
        ->assertSee('trial do plano '.\App\Support\TrialOferta::plano().' de '.(int) config('trial.validade_dias').' dias', false)
        ->assertSee('nenhum saldo é concedido', false);
});

it('mantém a identidade do editor e o link institucional nos artigos', function () {
    $response = get('/conteudos/checklist-de-revisao-da-efd-antes-da-entrega')->assertOk()
        ->assertSee('href="/sobre"', false);
    preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $response->getContent(), $matches);
    $schemas = collect($matches[1])->map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR));
    $article = $schemas->firstWhere('@type', 'Article');
    expect($article['publisher']['@id'])->toBe(Marca::url('/#organization'))
        ->and($article['author']['url'])->toBe(Marca::url('/sobre'))
        ->and($schemas->where('@type', 'Organization'))->toHaveCount(1);
});

// Blade 12 tem a diretiva @context: a string '@context' dentro de {!! json_encode(...) !!} virava
// código PHP como CHAVE do JSON, que continuava decodificando — só o @context sumia, e com ele
// todo o JSON-LD do site deixava de valer para o Google. Nas views a chave se escreve '@@context'.
it('publica todo bloco JSON-LD com @context de schema.org', function (string $uri) {
    $html = get($uri)->assertOk()->getContent();
    preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $matches);

    expect($matches[1])->not->toBeEmpty();
    foreach ($matches[1] as $json) {
        $schema = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        expect($schema)->toHaveKey('@context', 'https://schema.org')
            ->and(array_filter(array_keys($schema), fn ($k) => str_contains((string) $k, '<?php')))->toBeEmpty();
    }
})->with(['/', '/sobre', '/precos', '/duvidas', '/solucoes/consultas', '/solucoes/advogados', '/conteudos', '/consulta']);

it('declara a grafia separada da marca como nome alternativo do site', function () {
    preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', get('/')->getContent(), $matches);
    $schemas = collect($matches[1])->map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR));

    expect($schemas->firstWhere('@type', 'WebSite')['alternateName'])->toContain('Oficial Data')
        ->and($schemas->firstWhere('@type', 'Organization')['alternateName'])->toContain('Oficial Data')
        ->and($schemas->firstWhere('@type', 'Organization')['sameAs'])->toContain('https://www.instagram.com/oficialdata.br');
    get('/')->assertSee('href="https://www.instagram.com/oficialdata.br"', false);
    get('/sobre')->assertSee('também aparece escrito como Oficial Data');
});

it('mantém catálogo público, sitemap, resumo para IAs e schema em acordo', function (string $slug) {
    $produto = \App\Support\Landing\FerramentasPublicas::all()[$slug];
    $url = Marca::url('/solucoes/'.$slug);
    $html = get('/solucoes/'.$slug)->assertOk()->assertSee($url, false)->getContent();
    get('/llms.txt')->assertOk()->assertSee($url, false)->assertSee($produto['nota'], false);
    get('/sitemap.xml')->assertOk()->assertSee($url.'</loc>', false);
    preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $matches);
    $schemas = collect($matches[1])->map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR));
    expect($schemas->firstWhere('@type', 'Service')['description'])->toContain($produto['nota'])
        ->and($schemas->firstWhere('@type', 'SoftwareApplication')['featureList'])->toContain($produto['nome'].': '.$produto['resumo'].' '.$produto['nota']);
})->with(\App\Support\Landing\FerramentasPublicas::SLUGS);

it('explica o acesso restrito dos novos relatórios e as tarefas já entregues', function () {
    get('/solucoes/relatorios')->assertOk()->assertSee('restritos ao administrador')->assertSee('sem contratação geral');
    get('/solucoes/escritorio')->assertOk()->assertSee('Tarefas e revisão')->assertSee('Chat e conversas da equipe');
    get('/')->assertOk()->assertDontSee('Expansão planejada: tarefas')->assertSee('href="'.route('solucoes.ferramenta', ['ferramenta' => 'relatorios']).'"', false);
});

it('oferece atalhos de equipe e filtra relatórios pela autorização do ator', function (bool $admin) {
    $user = new \App\Models\User;
    $user->is_admin = $admin;
    \Illuminate\Support\Facades\Auth::setUser($user);
    config(['relatorios.liberado_para' => 'admin']);
    $html = view('autenticado.dashboard.index', ['visao' => 'advogado', 'destinosInicio' => [
        ['href' => '/app/relatorios'], ['href' => '/app/mensagens'], ['href' => '/app/tarefas'],
    ]])->render();
    expect($html)->toContain('Mensagens da equipe', 'Tarefas e equipe');
    if ($admin) {
        expect($html)->toContain('href="/app/relatorios"');
    } else {
        expect($html)->not->toContain('href="/app/relatorios"');
    }
})->with([true, false]);

it('liga a etapa do dossiê à página própria de relatórios', function () {
    $url = route('solucoes.ferramenta', ['ferramenta' => 'relatorios']);
    $home = get('/')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$home);
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//*[@data-passo="4"]//a[@href="'.$url.'"]')->length)->toBe(1)
        ->and($xpath->query('//*[@data-passo="4"]//img')->length)->toBe(1);
    get('/solucoes/relatorios')->assertOk()->assertSee('PRÉVIA ILUSTRATIVA')->assertSee('ainda não estão liberados para contratação geral');
});
