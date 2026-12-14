<?php

use App\Models\FichaPedido;
use App\Models\User;
use App\Notifications\Ficha\ResumoAdminFichaNotification;
use App\Services\Ficha\AdminFontesFicha;
use App\Services\Ficha\CompradorFicha;
use App\Services\Ficha\Motor\MotorRelatorios;
use App\Services\Ficha\PedidoFichaService;
use App\Support\Ficha\DocumentosFicha;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'app.papel' => 'ficha', 'app.ficha_compra' => true, 'app.ficha_motor.url' => 'https://motor.example/',
        'app.ficha_motor.token' => 'credencial-ficha-teste', 'cache.stores.file.driver' => 'array',
    ]);
    $this->travelTo(CarbonImmutable::parse('2026-12-14 15:00:00', 'UTC'));
    Http::preventStrayRequests();
    Notification::fake();
    $this->mock(MotorRelatorios::class);
    $this->host = 'https://fichadoimovel.com.br';
    $this->admin = User::factory()->create(['origem_cadastro' => CompradorFicha::ORIGEM, 'is_admin' => true, 'credits' => 0]);
});

/** Resposta da API com todo produto da Ficha operacional, salvo os ajustes. */
function saudeFontesFicha(array $produtos = [], array $fontes = []): array
{
    $base = collect(AdminFontesFicha::RELATORIOS)->values()
        ->merge(['documento:matricula', 'documento:inteiro-teor', 'documento:cadeia', 'documento:certidao:registradores_certidao_onus',
            'documento:certidao:registradores_certidao_propriedade', 'documento:certidao:registradores_certidao_pacto'])
        ->mapWithKeys(fn ($chave) => [$chave => ['chave' => $chave, 'status' => 'operacional', 'fora_para' => [],
            'fontes' => ['registradores_matricula'], 'essenciais' => ['registradores_matricula'],
            'essenciais_por_pessoa' => ['PF' => ['registradores_matricula'], 'PJ' => ['registradores_matricula']]]]);
    foreach ($produtos as $chave => $campos) {
        $base[$chave] = array_replace($base[$chave], $campos);
    }
    $listaFontes = collect(['registradores_matricula' => 'Matrícula (ONR)', 'cnd_federal' => 'CND Federal', 'protestos' => 'Protestos'])
        ->map(fn ($nome, $chave) => ['chave' => $chave, 'nome' => $nome, 'status' => 'operacional', 'mensagem' => null,
            'desde' => null, 'previsao' => null, 'ultimas_24h' => ['total' => 4, 'ok' => 4, 'falhas' => 0], 'tempo_mediano_s' => 95.0]);
    foreach ($fontes as $chave => $campos) {
        $listaFontes[$chave] = array_replace($listaFontes[$chave], $campos);
    }

    return ['data' => ['gerado_em' => '2026-12-14T14:59:00Z', 'produtos' => $base->values()->all(), 'fontes' => $listaFontes->values()->all()]];
}

it('fecha a tela de fontes para quem não é admin da Ficha', function () {
    Http::fake(['https://motor.example/v1/relatorios/saude' => Http::response(saudeFontesFicha())]);
    $url = $this->host.'/app/admin/fontes';

    $this->get($url)->assertRedirect($this->host.'/entrar');
    $comum = User::factory()->create(['origem_cadastro' => CompradorFicha::ORIGEM]);
    $this->actingAs($comum)->get($url)->assertNotFound();
    config(['app.papel' => 'oficialdata']);
    $this->actingAs($this->admin)->get($url)->assertNotFound();
});

it('ordena por gravidade, diz para quem não sai e conta os pedidos parados', function () {
    Http::fake(['https://motor.example/v1/relatorios/saude' => Http::response(saudeFontesFicha([
        'relatorio-imovel:escritura' => ['status' => 'degradado', 'fora_para' => ['PJ'], 'fontes' => ['registradores_matricula', 'cnd_federal']],
        'relatorio-imovel:compra' => ['status' => 'fora', 'fora_para' => ['PF', 'PJ']],
    ], [
        'cnd_federal' => ['status' => 'fora', 'mensagem' => 'Sem saldo no fornecedor.', 'desde' => '2026-12-02T13:00:00Z'],
    ]))]);
    FichaPedido::create(['user_id' => $this->admin->id, 'token' => Str::random(40), 'produto' => 'posso-comprar',
        'status' => FichaPedido::ATENCAO, 'valor' => 129, 'emolumento' => 20, 'pago_em' => now()->subHour(), 'dados' => [],
        'motivo_atencao' => 'teste']);

    $html = $this->actingAs($this->admin)->get($this->host.'/app/admin/fontes')->assertOk()->getContent();

    expect(strpos($html, 'Posso comprar?'))->toBeLessThan(strpos($html, 'Kit da escritura'))
        ->and($html)->toContain('Não sai para empresa (CNPJ).')
        ->and($html)->toContain('1 pedido parado')
        ->and($html)->toContain('CND Federal')
        ->and($html)->toContain('Sem saldo no fornecedor.')
        ->and($html)->toContain('02/12 10:00')
        // Só as fontes com problema por padrão; a matrícula operacional aparece com "Mostrar todas".
        ->and(substr_count($html, 'Matrícula (ONR)'))->toBe(0);
    $todas = $this->get($this->host.'/app/admin/fontes?todas=1')->assertOk()->getContent();
    expect($todas)->toContain('Matrícula (ONR)')->toContain('1 min 35 s');
});

it('com a API fora mostra o aviso e a última leitura boa, sem quebrar', function () {
    Http::fakeSequence('https://motor.example/v1/relatorios/saude')
        ->push(saudeFontesFicha(['relatorio-imovel:compra' => ['status' => 'fora']]))
        ->push([], 500)
        ->pushFailedConnection();

    $this->actingAs($this->admin)->get($this->host.'/app/admin/fontes')->assertOk();
    Cache::store('file')->forget(AdminFontesFicha::CACHE);
    $this->travel(2)->minutes();

    $this->get($this->host.'/app/admin/fontes')->assertOk()
        ->assertSee('Não deu para ler a saúde das fontes agora.')
        ->assertSee('A API respondeu HTTP 500.')
        ->assertSee('Posso comprar?');

    Cache::store('file')->flush();
    $this->get($this->host.'/app/admin/fontes')->assertOk()->assertSee('A API não respondeu em até 3 segundos.');
});

it('acende a faixa no Hoje e o ponto do menu só com produto fora', function () {
    Http::fake(['https://motor.example/v1/relatorios/saude' => Http::sequence()
        ->push(saudeFontesFicha(['relatorio-imovel:escritura' => ['status' => 'degradado', 'fora_para' => ['PJ']]]))
        ->push(saudeFontesFicha(['relatorio-imovel:escritura' => ['status' => 'fora', 'fora_para' => ['PF', 'PJ']]]))]);

    $this->actingAs($this->admin)->get($this->host.'/app/admin')->assertOk()
        ->assertDontSee('com fonte fora: pedidos podem atrasar')->assertDontSee('produto com fonte fora');

    Cache::store('file')->forget(AdminFontesFicha::CACHE);
    $this->get($this->host.'/app/admin')->assertOk()
        ->assertSee('Kit da escritura com fonte fora: pedidos podem atrasar.')
        ->assertSee('produto com fonte fora');
});

it('cobre todo produto à venda da Ficha no mapa para a API', function () {
    $chavesApi = [...array_values(AdminFontesFicha::RELATORIOS), 'documento:cadeia', 'documento:certidao:registradores_certidao_onus',
        'documento:certidao:registradores_certidao_propriedade', 'documento:certidao:registradores_certidao_pacto',
        'documento:certidao:registradores_certidao_vintenaria',
        ...array_map(fn ($p) => 'documento:'.substr($p, strlen(DocumentosFicha::PREFIXO)), DocumentosFicha::produtos())];

    expect(array_keys(AdminFontesFicha::RELATORIOS))->toEqualCanonicalizing(array_keys(PedidoFichaService::PRODUTOS));
    foreach (AdminFontesFicha::produtosFicha() as $produto) {
        expect(AdminFontesFicha::produtosApi($produto, $chavesApi))->not->toBeEmpty("{$produto} sem produto na API");
    }
    expect(AdminFontesFicha::produtosApi('documento-outras-certidoes', $chavesApi))->toEqualCanonicalizing([
        'documento:certidao:registradores_certidao_pacto', 'documento:certidao:registradores_certidao_vintenaria']);
    expect(AdminFontesFicha::produtosApi('documento-quem-foi-dono', $chavesApi))->toBe(['documento:cadeia']);
});

it('o resumo diário conta produto com fonte fora como movimento', function () {
    Http::fake(['https://motor.example/v1/relatorios/saude' => Http::response(saudeFontesFicha([
        'relatorio-imovel:vigia' => ['status' => 'fora', 'fora_para' => ['PF', 'PJ']]]))]);

    $this->artisan('ficha:resumo-admin')->assertSuccessful();

    Notification::assertSentTo($this->admin, ResumoAdminFichaNotification::class, function ($n) {
        $linhas = $n->toMail($this->admin)->viewData['linhas'];

        return $n->fontesFora === 1 && $linhas['Produtos com fonte fora'] === 1;
    });
});
