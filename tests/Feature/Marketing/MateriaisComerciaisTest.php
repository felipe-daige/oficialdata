<?php

use App\Models\User;
use App\Support\AdminNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\actingAs;

/*
 * PDFs comerciais (Felipe, 2026-10-27): proposta comercial, Guia das APIs e catálogo gerados no
 * servidor, num lugar só para admin e marketing abrirem, baixarem e gerarem sem terminal. Desde
 * 28/11/2026 a proposta comercial (planos + Guia das APIs) é o PDF canônico de venda; portfólio,
 * propostas por cliente e guia de cartório viraram versões anteriores.
 * A raiz é configurável para o teste NUNCA tocar o storage real.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->raiz = sys_get_temp_dir().'/materiais-'.uniqid();
    config()->set('marketing.materiais.raiz', $this->raiz);
    // Dois de cada material: o atual (27/10) e uma versão anterior com data de arquivo mais velha.
    $pdf = function (string $relativo, string $quando) {
        File::ensureDirectoryExists(dirname($this->raiz.'/'.$relativo));
        File::put($this->raiz.'/'.$relativo, '%PDF-'.$relativo);
        touch($this->raiz.'/'.$relativo, strtotime($quando));
    };
    $pdf('propostas-api/Proposta-API-gustavo-oliveira-2026-10-27.pdf', '2026-10-27 19:00');
    $pdf('catalogo/catalogo-consultas-20261019.pdf', '2026-10-19 10:00');
    $pdf('catalogo/catalogo-consultas-20261027.pdf', '2026-10-27 20:00');
    $pdf('catalogo/sem-preco/catalogo-consultas-20261027.pdf', '2026-10-27 20:01');
    $pdf('portfolio-comercial/20261021/GERAL__SEM-FONTES-PRIVADAS__Portfolio-OficialData__2026-10-21.pdf', '2026-10-21 02:00');
    $pdf('portfolio-comercial/20261027/GERAL__SEM-FONTES-PRIVADAS__Portfolio-OficialData__2026-10-27.pdf', '2026-10-27 22:00');
    File::put($this->raiz.'/propostas-api/anotacao.txt', 'não é PDF');
    File::put($this->raiz.'/segredo.pdf', '%PDF-fora-das-pastas');

    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->marketing = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_MARKETING]);
    $this->cliente = User::factory()->create(['is_admin' => false]);
});

afterEach(function () {
    File::deleteDirectory($this->raiz);
});

it('admin e marketing veem os PDFs por pasta; o resto fica de fora', function (string $quem) {
    actingAs($this->{$quem})->get('/app/marketing/materiais')
        ->assertOk()
        ->assertSee('Proposta comercial')
        ->assertSee('Gerar de novo')
        ->assertSee('Catálogo de consultas, com preço')
        ->assertDontSee('anotacao.txt')
        ->assertDontSee('segredo.pdf');
})->with(['admin', 'marketing']);

it('cliente comum não entra', function () {
    actingAs($this->cliente)->get('/app/marketing/materiais')->assertForbidden();
    actingAs($this->cliente)->get('/app/marketing/materiais/baixar?arquivo=propostas-api/Proposta-API-gustavo-oliveira-2026-10-27.pdf')->assertForbidden();
});

it('abre no navegador e baixa como anexo', function () {
    $abrir = actingAs($this->marketing)->get('/app/marketing/materiais/abrir?arquivo=propostas-api/Proposta-API-gustavo-oliveira-2026-10-27.pdf')->assertOk();
    expect($abrir->headers->get('content-type'))->toBe('application/pdf')
        ->and($abrir->headers->get('content-disposition'))->toContain('inline');

    $baixar = actingAs($this->marketing)->get('/app/marketing/materiais/baixar?arquivo=portfolio-comercial/20261021/GERAL__SEM-FONTES-PRIVADAS__Portfolio-OficialData__2026-10-21.pdf')->assertOk();
    expect($baixar->headers->get('content-disposition'))->toContain('attachment')->toContain('GERAL__SEM-FONTES-PRIVADAS');
});

it('recusa caminho fora das pastas, subida de diretório e arquivo que não é PDF', function (string $arquivo) {
    actingAs($this->admin)->get('/app/marketing/materiais/baixar?arquivo='.urlencode($arquivo))->assertNotFound();
})->with([
    'fora das pastas' => 'segredo.pdf',
    'subida' => 'propostas-api/../segredo.pdf',
    'absoluto' => '/etc/passwd',
    'não é PDF' => 'propostas-api/anotacao.txt',
    'inexistente' => 'propostas-api/nada.pdf',
    'vazio' => '',
]);

it('gera a proposta comercial e os guias com e sem preço pela tela, sem terminal', function (string $versao, string $padrao, string $material) {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);

    actingAs($this->marketing)->post('/app/marketing/materiais/gerar', ['versao' => $versao])
        ->assertRedirect('/app/marketing/materiais')
        ->assertSessionHas('material_gerado');

    $gerados = File::glob($this->raiz.'/propostas-api/'.$padrao);
    expect($gerados)->toHaveCount(1)
        ->and(substr(File::get($gerados[0]), 0, 4))->toBe('%PDF')
        ->and(File::exists($gerados[0].'.tmp'))->toBeFalse()
        ->and(app(App\Services\Marketing\MateriaisComerciais::class)->atuais()[$material]['arquivo']['caminho'])
        ->toBe('propostas-api/'.basename($gerados[0]));
})->with([
    'proposta geral' => ['proposta', 'Proposta-Comercial-OficialData-2*.pdf', 'proposta_comercial'],
    'guia com preço' => ['guia_com_preco', 'Guia-APIs-2*.pdf', 'guia_apis_com_preco'],
    'guia sem preço' => ['guia_sem_preco', 'Guia-APIs-sem-precos-*.pdf', 'guia_apis_sem_preco'],
]);

it('recusa versão desconhecida', function () {
    actingAs($this->admin)->post('/app/marketing/materiais/gerar', ['versao' => 'cliente'])
        ->assertSessionHasErrors(['versao']);
});

it('só admin exclui', function () {
    $arquivo = 'propostas-api/Proposta-API-gustavo-oliveira-2026-10-27.pdf';

    actingAs($this->marketing)->delete('/app/marketing/materiais?arquivo='.urlencode($arquivo))->assertForbidden();
    expect(File::exists($this->raiz.'/'.$arquivo))->toBeTrue();

    actingAs($this->admin)->delete('/app/marketing/materiais?arquivo='.urlencode($arquivo))->assertRedirect('/app/marketing/materiais');
    expect(File::exists($this->raiz.'/'.$arquivo))->toBeFalse();
});

it('a aba aparece na Comunicação de admin e marketing', function () {
    expect(AdminNav::gruposPara($this->marketing)['mensageria']['filhos'])->toHaveKey('materiais')
        ->and(AdminNav::gruposPara($this->admin)['mensageria']['filhos'])->toHaveKey('materiais')
        ->and(AdminNav::gruposPara($this->cliente))->toBe([]);
});

it('a Central do admin tem o atalho para os PDFs', function () {
    actingAs($this->admin)->get('/app/admin/central')
        ->assertOk()
        ->assertSee('href="/app/marketing/materiais"', false);
});

it('mostra só a versão atual de cada material; as outras ficam em versões anteriores', function () {
    $materiais = app(App\Services\Marketing\MateriaisComerciais::class);
    $atuais = collect($materiais->atuais())->mapWithKeys(fn ($m, $chave) => [$chave => $m['arquivo']['caminho'] ?? null]);

    expect($atuais['catalogo_com_preco'])->toBe('catalogo/catalogo-consultas-20261027.pdf')
        ->and($atuais['catalogo_sem_preco'])->toBe('catalogo/sem-preco/catalogo-consultas-20261027.pdf')
        ->and($atuais['proposta_comercial'])->toBeNull()
        ->and($atuais->keys()->all())->not->toContain('portfolio_geral');

    $anteriores = collect($materiais->anteriores())->flatMap(fn ($g) => $g['arquivos'])->pluck('caminho');
    // O portfólio saiu dos materiais atuais em 28/11/2026: as edições dele descem para as anteriores.
    expect($anteriores->sort()->values()->all())->toBe([
        'catalogo/catalogo-consultas-20261019.pdf',
        'portfolio-comercial/20261021/GERAL__SEM-FONTES-PRIVADAS__Portfolio-OficialData__2026-10-21.pdf',
        'portfolio-comercial/20261027/GERAL__SEM-FONTES-PRIVADAS__Portfolio-OficialData__2026-10-27.pdf',
        'propostas-api/Proposta-API-gustavo-oliveira-2026-10-27.pdf',
    ]);

    actingAs($this->admin)->get('/app/marketing/materiais')->assertOk()
        ->assertSeeInOrder(['Proposta comercial', 'Catálogo de consultas, com preço', 'Versões anteriores', 'catalogo-consultas-20261019.pdf']);
});

it('baixa o material atual com nome legível e o antigo com o nome dele', function () {
    $catalogo = actingAs($this->marketing)->get('/app/marketing/materiais/baixar?arquivo=catalogo/catalogo-consultas-20261027.pdf')->assertOk();
    expect($catalogo->headers->get('content-disposition'))->toContain('Catalogo de Consultas OficialData - 27-10-2026.pdf');

    $proposta = actingAs($this->marketing)->get('/app/marketing/materiais/baixar?arquivo=propostas-api/Proposta-API-gustavo-oliveira-2026-10-27.pdf')->assertOk();
    expect($proposta->headers->get('content-disposition'))->toContain('Proposta-API-gustavo-oliveira-2026-10-27.pdf');
});

/*
 * Vídeo de anúncio (Felipe, 18/11/2026): o vídeo final da campanha mora na mesma tela, ao lado dos
 * PDFs. Só `.mp4` e só na pasta `videos/` — a pasta dos PDFs continua recusando qualquer outra coisa.
 */
it('lista o vídeo de anúncio como material atual, com prévia, e o anterior em versões anteriores', function () {
    File::ensureDirectoryExists($this->raiz.'/videos/anuncio-reels');
    File::put($this->raiz.'/videos/anuncio-reels/oficialdata-anuncio-reels-20261110.mp4', 'mp4-antigo');
    touch($this->raiz.'/videos/anuncio-reels/oficialdata-anuncio-reels-20261110.mp4', strtotime('2026-11-10 10:00'));
    File::put($this->raiz.'/videos/anuncio-reels/oficialdata-anuncio-reels-20261118.mp4', 'mp4-atual');
    touch($this->raiz.'/videos/anuncio-reels/oficialdata-anuncio-reels-20261118.mp4', strtotime('2026-11-18 00:30'));

    $materiais = app(App\Services\Marketing\MateriaisComerciais::class);
    expect($materiais->atuais()['video_anuncio']['arquivo']['caminho'])->toBe('videos/anuncio-reels/oficialdata-anuncio-reels-20261118.mp4')
        ->and($materiais->atuais()['video_anuncio']['arquivo']['tipo'])->toBe('video');

    actingAs($this->marketing)->get('/app/marketing/materiais')->assertOk()
        ->assertSee('Vídeo de anúncio')
        ->assertSee('<video', false)
        ->assertSee('src="/app/marketing/materiais/abrir?arquivo='.urlencode('videos/anuncio-reels/oficialdata-anuncio-reels-20261118.mp4').'"', false)
        ->assertSeeInOrder(['Versões anteriores', 'oficialdata-anuncio-reels-20261110.mp4']);
});

it('abre o vídeo no navegador e baixa com nome legível', function () {
    File::ensureDirectoryExists($this->raiz.'/videos/anuncio-reels');
    File::put($this->raiz.'/videos/anuncio-reels/oficialdata-anuncio-reels-20261118.mp4', 'mp4-atual');
    touch($this->raiz.'/videos/anuncio-reels/oficialdata-anuncio-reels-20261118.mp4', strtotime('2026-11-18 12:00'));
    $q = urlencode('videos/anuncio-reels/oficialdata-anuncio-reels-20261118.mp4');

    $abrir = actingAs($this->marketing)->get('/app/marketing/materiais/abrir?arquivo='.$q)->assertOk();
    expect($abrir->headers->get('content-type'))->toBe('video/mp4')
        ->and($abrir->headers->get('content-disposition'))->toContain('inline');

    $baixar = actingAs($this->marketing)->get('/app/marketing/materiais/baixar?arquivo='.$q)->assertOk();
    expect($baixar->headers->get('content-type'))->toBe('video/mp4')
        ->and($baixar->headers->get('content-disposition'))->toContain('Video OficialData - anuncio Reels - 18-11-2026.mp4');
});

it('recusa mp4 fora da pasta de vídeos e PDF dentro dela', function (string $arquivo) {
    File::ensureDirectoryExists($this->raiz.'/videos');
    File::put($this->raiz.'/propostas-api/intruso.mp4', 'x');
    File::put($this->raiz.'/videos/intruso.pdf', '%PDF-x');

    actingAs($this->admin)->get('/app/marketing/materiais/abrir?arquivo='.urlencode($arquivo))->assertNotFound();
})->with([
    'mp4 na pasta de PDFs' => 'propostas-api/intruso.mp4',
    'pdf na pasta de vídeos' => 'videos/intruso.pdf',
]);

/*
 * Proposta comercial (28/11/2026): o PDF canônico de venda, geral e Brasil Salomão, e o Guia das APIs
 * com e sem preço. Portfólio, proposta da API e guia de cartório descem para
 * "Versões anteriores".
 */
it('publica a proposta comercial e os guias com e sem preço e rebaixa os materiais antigos', function () {
    $arquivos = [
        'propostas-api/Proposta-API-comercial-2026-11-01.pdf' => '2026-11-01 10:00',
        'propostas-api/Guia-Cartorio-API-2026-11-25.pdf' => '2026-11-25 10:00',
        'propostas-api/Guia-APIs-2026-11-28.pdf' => '2026-11-28 10:00',
        'propostas-api/Guia-APIs-sem-precos-2026-11-28.pdf' => '2026-11-28 10:01',
        'propostas-api/Proposta-Comercial-OficialData-2026-11-28.pdf' => '2026-11-28 11:00',
        'propostas-api/Proposta-Comercial-OficialData-Brasil-Salomao-2026-11-28.pdf' => '2026-11-28 11:01',
    ];
    foreach ($arquivos as $arquivo => $quando) {
        File::put($this->raiz.'/'.$arquivo, '%PDF-x');
        touch($this->raiz.'/'.$arquivo, strtotime($quando));
    }

    $materiais = app(App\Services\Marketing\MateriaisComerciais::class);
    expect($materiais->atuais()['proposta_comercial']['arquivo']['caminho'])->toBe('propostas-api/Proposta-Comercial-OficialData-2026-11-28.pdf')
        ->and($materiais->atuais()['proposta_comercial_bs']['arquivo']['caminho'])->toBe('propostas-api/Proposta-Comercial-OficialData-Brasil-Salomao-2026-11-28.pdf')
        ->and($materiais->atuais()['guia_apis_com_preco']['arquivo']['caminho'])->toBe('propostas-api/Guia-APIs-2026-11-28.pdf')
        ->and($materiais->atuais()['guia_apis_sem_preco']['arquivo']['caminho'])->toBe('propostas-api/Guia-APIs-sem-precos-2026-11-28.pdf')
        ->and(array_keys($materiais->atuais()))->not->toContain('guia_apis', 'proposta_api', 'guia_cartorio', 'portfolio_geral');
    $anteriores = collect($materiais->anteriores())->flatMap(fn ($grupo) => $grupo['arquivos'])->pluck('caminho');
    expect($anteriores)->toContain('propostas-api/Proposta-API-comercial-2026-11-01.pdf', 'propostas-api/Guia-Cartorio-API-2026-11-25.pdf')
        ->not->toContain('propostas-api/Guia-APIs-2026-11-28.pdf', 'propostas-api/Proposta-Comercial-OficialData-2026-11-28.pdf');

    actingAs($this->marketing)->get('/app/marketing/materiais')->assertOk()
        ->assertSeeInOrder(['Materiais atuais', 'Proposta comercial', 'Proposta comercial: Brasil Salomão', 'Guia das APIs, com preço', 'Guia das APIs, sem preço']);
    $download = actingAs($this->marketing)->get('/app/marketing/materiais/baixar?arquivo='.urlencode('propostas-api/Proposta-Comercial-OficialData-2026-11-28.pdf'))->assertOk();
    expect($download->headers->get('content-disposition'))->toContain('Proposta comercial OficialData - 28-11-2026.pdf');
});

/** Com preço de um dia e sem preço de outro listavam APIs diferentes (Felipe, 08/12/2026): sai o par. */
it('gerar um dos guias grava o par com e sem preço do mesmo momento', function (string $versao) {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);

    actingAs($this->marketing)->post('/app/marketing/materiais/gerar', ['versao' => $versao])->assertRedirect('/app/marketing/materiais');

    $atuais = app(App\Services\Marketing\MateriaisComerciais::class)->atuais();
    expect($atuais['guia_apis_com_preco']['arquivo']['caminho'])->toBe('propostas-api/'.App\Services\Api\GuiaApisPdf::arquivo(true))
        ->and($atuais['guia_apis_sem_preco']['arquivo']['caminho'])->toBe('propostas-api/'.App\Services\Api\GuiaApisPdf::arquivo(false));
})->with(['guia_com_preco', 'guia_sem_preco']);
