<?php

use App\Models\ConsentLog;
use App\Models\User;
use App\Services\Lgpd\ConsentLogService;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('renderiza o centro de privacidade para o usuário autenticado', function () {
    $user = User::factory()->create(['email' => 'contador@exemplo.com', 'credits' => 50]);

    actingAs($user)
        ->get('/app/perfil/privacidade')
        ->assertOk()
        ->assertSee('Privacidade')
        ->assertSee('contador@exemplo.com');
});

it('redireciona visitante não autenticado', function () {
    $this->get('/app/perfil/privacidade')->assertRedirect();
});

it('não manda o titular para a rota pública da política — a leitura é no leitor em modal', function () {
    // Antes o centro linkava /privacidade em aba nova. Rota fora de /app/ força full-load no
    // SPA, e a solução "abrir em aba" só disfarçava o problema: o titular saía do produto para
    // ler um documento do produto. O leitor em modal (x-legal-leitor) resolveu na origem.
    // Cobertura completa em tests/Feature/Lgpd/LeituraDocumentosLegaisTest.php.
    $user = User::factory()->create();

    $html = actingAs($user)->get('/app/perfil/privacidade')->assertOk()->getContent();

    // casa SÓ a URL pública exata (route('privacidade')), não o link de sidebar /app/perfil/privacidade
    $url = preg_quote(route('privacidade'), '/');

    expect($html)->not->toMatch('/<a[^>]*href="'.$url.'"/');
    expect($html)->toContain('data-legal-abrir="privacidade"');
});

it('revoga o consentimento de marketing', function () {
    $user = User::factory()->create(['marketing_opt_in' => true, 'marketing_opt_in_at' => now()]);

    actingAs($user)->post('/app/privacidade/marketing/revogar')->assertRedirect();

    expect($user->fresh()->marketing_opt_in)->toBeFalse();
});

it('concede de volta o consentimento de marketing revogado', function () {
    // Sem esta rota o consentimento era via de mão única: quem revogava não tinha como voltar
    // atrás dentro do produto (LGPD, art. 8º, §5º — consentimento é revogável E renovável).
    $user = User::factory()->create(['marketing_opt_in' => false, 'marketing_opt_in_at' => now()->subDay()]);

    actingAs($user)->post('/app/privacidade/marketing/conceder')->assertRedirect();

    expect($user->fresh()->marketing_opt_in)->toBeTrue();
    expect(ConsentLog::where('user_id', $user->id)
        ->where('tipo', ConsentLog::TIPO_MARKETING)
        ->where('acao', ConsentLog::ACAO_ACEITE)
        ->where('valor', true)
        ->exists())->toBeTrue();
});

it('emite o comprovante de consentimento em PDF', function () {
    $user = User::factory()->create(['email' => 'titular@exemplo.com']);
    (new ConsentLogService)->registrar($user->id, ConsentLog::TIPO_TERMOS, ConsentLog::ACAO_ACEITE,
        valor: true, versao: '1.0', ip: '203.0.113.9', userAgent: 'Mozilla/5.0 (Windows NT 10.0) Chrome/120');

    $response = actingAs($user)->get('/app/privacidade/exportar-pdf');

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
    expect($response->headers->get('content-disposition'))->toContain('attachment');
    expect($response->getContent())->toStartWith('%PDF');
});

it('emite o comprovante em PDF mesmo sem nenhum evento na trilha', function () {
    // Conta anterior à trilha: o PDF precisa sair explicando a ausência, não quebrar nem
    // sugerir que o titular nunca aceitou nada.
    $user = User::factory()->create();

    actingAs($user)->get('/app/privacidade/exportar-pdf')->assertOk();
});

it('exporta os dados do titular em JSON (DSAR)', function () {
    $user = User::factory()->create(['email' => 'titular@exemplo.com', 'empresa' => 'Escritorio XYZ']);

    $response = actingAs($user)->get('/app/privacidade/exportar');

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/json');
    expect($response->headers->get('content-disposition'))->toContain('attachment');
    $response->assertJsonPath('perfil.email', 'titular@exemplo.com')
        ->assertJsonPath('perfil.empresa', 'Escritorio XYZ');
});

it('registra o pedido de exclusão de conta (flag, sem apagar)', function () {
    $user = User::factory()->create();

    actingAs($user)->post('/app/privacidade/exclusao')->assertRedirect();

    $fresh = $user->fresh();
    expect($fresh->deletion_requested_at)->not->toBeNull();
    // não apaga a conta — o registro continua existente
    expect(User::find($user->id))->not->toBeNull();
});

it('cancela o pedido de exclusão de conta', function () {
    $user = User::factory()->create(['deletion_requested_at' => now()]);

    actingAs($user)->post('/app/privacidade/exclusao/cancelar')->assertRedirect();

    expect($user->fresh()->deletion_requested_at)->toBeNull();
});

it('não duplica o pedido de exclusão já existente', function () {
    $momento = now()->subDay();
    $user = User::factory()->create(['deletion_requested_at' => $momento]);

    actingAs($user)->post('/app/privacidade/exclusao')->assertRedirect();

    // mantém o timestamp original do primeiro pedido
    expect($user->fresh()->deletion_requested_at->timestamp)->toBe($momento->timestamp);
});
