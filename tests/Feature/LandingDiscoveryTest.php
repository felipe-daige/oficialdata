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
})->with(['/', '/sobre', '/precos', '/solucoes/imoveis', '/advocacia', '/imobiliarias', '/consulta']);

it('declara a grafia separada da marca como nome alternativo do site', function () {
    preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', get('/')->getContent(), $matches);
    $schemas = collect($matches[1])->map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR));

    expect($schemas->firstWhere('@type', 'WebSite')['alternateName'])->toContain('Oficial Data')
        ->and($schemas->firstWhere('@type', 'Organization')['alternateName'])->toContain('Oficial Data');
    get('/sobre')->assertSee('também aparece escrito como Oficial Data');
});

// Só a vitrine do cartório tem página própria desde 10/12/2026.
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
})->with(['imoveis']);

it('explica o acesso restrito dos novos relatórios e as tarefas já entregues', function () {
    // As páginas de relatórios e de escritório viraram 301 (10/12/2026); o aviso segue no resumo para IAs.
    get('/llms.txt')->assertOk()->assertSee('restritos ao administrador')->assertSee('sem contratação geral')
        ->assertSee('Tarefas, revisão de entregas, conversas e chat interno da equipe já estão implementados');
    get('/')->assertOk()->assertDontSee('Expansão planejada: tarefas');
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
