<?php

use App\Models\ConsentLog;
use App\Models\User;
use App\Support\DocumentoLegal;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/**
 * Leitura e aceite dos documentos legais DENTRO do produto (leitor em modal).
 * `/termos` e `/privacidade` continuam existindo, mas só como superfície pública.
 */
it('serve o texto do documento legal sem exigir sessão', function () {
    // O formulário de criação de conta precisa mostrar o texto ANTES de existir titular.
    $resposta = get('/legal/termos/conteudo')->assertOk();

    $resposta->assertJsonPath('slug', 'termos')
        ->assertJsonPath('versao', config('legal.terms_version'))
        ->assertJsonPath('titulo', 'Termos de Uso');

    expect($resposta->json('html'))->toContain('1. Aceite');
});

it('serve o texto da política de privacidade', function () {
    get('/legal/privacidade/conteudo')
        ->assertOk()
        ->assertJsonPath('slug', 'privacidade')
        ->assertJsonPath('versao', config('legal.privacy_version'));
});

it('404 em documento legal inexistente', function () {
    get('/legal/contrato/conteudo')->assertNotFound();
});

it('a página pública e o leitor em modal servem o MESMO texto', function () {
    // Regressão que o parcial único previne: o texto era copiado na blade da landing, então
    // editar um lado deixava o outro com cláusula antiga — e a trilha carimbava a mesma versão.
    $html = get('/legal/privacidade/conteudo')->assertOk()->json('html');
    $publica = get('/privacidade')->assertOk()->getContent();

    expect($publica)->toContain('7. Registro do consentimento');
    expect($html)->toContain('7. Registro do consentimento');
});

it('registra o aceite de um documento e carimba a versão vigente', function () {
    $user = User::factory()->create([
        'terms_version' => '0.9',
        'privacy_version' => config('legal.privacy_version'),
    ]);

    actingAs($user)->post('/app/legal/termos/aceitar')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('pendentes', []);

    $fresh = $user->fresh();
    expect($fresh->terms_version)->toBe(config('legal.terms_version'));
    expect($fresh->terms_accepted_at)->not->toBeNull();

    $evento = ConsentLog::where('user_id', $user->id)
        ->where('tipo', ConsentLog::TIPO_TERMOS)
        ->where('acao', ConsentLog::ACAO_ACEITE)
        ->latest('created_at')->first();

    expect($evento)->not->toBeNull();
    expect($evento->versao)->toBe(config('legal.terms_version'));
});

it('aceitar um documento não quita o outro', function () {
    // Cada documento tem sua coluna e sua linha na trilha; aceite em bloco esconderia
    // qual texto o titular realmente leu.
    $user = User::factory()->create(['terms_version' => '0.9', 'privacy_version' => '0.9']);

    actingAs($user)->post('/app/legal/termos/aceitar')
        ->assertOk()
        ->assertJsonPath('pendentes', ['privacidade']);

    expect($user->fresh()->privacy_version)->toBe('0.9');
});

it('exige sessão para aceitar', function () {
    post('/app/legal/termos/aceitar')->assertRedirect();
});

it('recusa aceite de documento inexistente', function () {
    $user = User::factory()->create();

    actingAs($user)->post('/app/legal/contrato/aceitar')->assertNotFound();
});

it('o centro de privacidade lê os documentos no modal, sem link para a rota pública', function () {
    // Regressão anterior: o link apontava para /privacidade (rota fora de /app/), o SPA fazia
    // full-load e o titular caía na landing. Agora não existe link de saída — existe o leitor.
    $user = User::factory()->create();

    $html = actingAs($user)->get('/app/perfil/privacidade')->assertOk()->getContent();

    $urlPublica = preg_quote(route('privacidade'), '/');
    expect($html)->not->toMatch('/<a[^>]*href="'.$urlPublica.'"/');
    expect($html)->toContain('data-legal-abrir="privacidade"');
    expect($html)->toContain('data-legal-abrir="termos"');
});

it('o formulário de criação de conta abre os documentos no leitor, não em outra página', function () {
    $html = get('/cadastro')->assertOk()->getContent();

    expect($html)->toContain('data-legal-abrir="termos"');
    expect($html)->toContain('data-legal-abrir="privacidade"');

    // Dentro do FORMULÁRIO não pode sobrar link de saída — sair da tela perdia tudo o que o
    // visitante já tinha digitado. (O rodapé público do layout segue linkando /termos, e deve.)
    preg_match('/<form id="signup-form".*?<\/form>/s', $html, $formulario);
    expect($formulario)->not->toBeEmpty();
    expect($formulario[0])->not->toMatch('/<a[^>]*href="'.preg_quote(route('termos'), '/').'"/');
});

it('desatualizados() aponta só o documento cuja versão mudou', function () {
    $user = User::factory()->create([
        'terms_version' => config('legal.terms_version'),
        'privacy_version' => '0.1',
    ]);

    expect(DocumentoLegal::desatualizados($user))->toBe(['privacidade']);
    expect(DocumentoLegal::emDia($user, DocumentoLegal::TERMOS))->toBeTrue();
});
