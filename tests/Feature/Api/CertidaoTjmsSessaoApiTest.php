<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\Rpa\SessaoEprocGovbr;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

/*
 * Certidões do TJMS pela API (falência e inventários, 24/11/2026): dependem da sessão gov.br da casa.
 * Sessão viva aceita e cobra uma vez; sessão caída recusa na porta, sem lote e sem débito.
 */
uses(RefreshDatabase::class);

function contaApiTjmsSessao(string $slug): array
{
    $owner = User::factory()->create(['empresa' => 'Conta API TJMS']);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();
    App\Models\Cliente::create([
        'user_id' => $owner->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'nome' => 'Conta API TJMS', 'razao_social' => 'Conta API TJMS', 'is_empresa_propria' => true, 'ativo' => true,
    ]);
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'ERP', ['consultas:'.$slug])['texto'];
    app(SaldoService::class)->add($owner, 200.0, type: 'purchase', description: 'Teste');

    return [$owner, $texto];
}

beforeEach(function () {
    Bus::fake();
    config([
        'consultas.saude.ativo' => false,
        'consultas.fontes_pausadas' => [],
        'advocacia.email_solicitante' => 'certidoes@exemplo.test',
        'consultas.providers.eproc_certidoes.protocolo_direto' => true,
        'consultas.providers.eproc_certidoes.portais.tjms' => 'https://certidoes.tjms.jus.br',
    ]);
});

it('com a sessao viva aceita com 202 e cobra uma vez', function (string $slug, string $chave) {
    SessaoEprocGovbr::registrarViva('tjms', now()->addHours(2)->toIso8601String());
    [$owner, $texto] = contaApiTjmsSessao($slug);
    $antes = app(SaldoService::class)->getBalance($owner);

    $r = $this->withHeaders(['Authorization' => "Bearer {$texto}"])
        ->postJson("/v1/consultas/{$slug}", ['cpf_cnpj' => '11144477735', 'nome' => 'FULANO TESTE']);

    $r->assertStatus(202)->assertJsonPath('header.billable', true);
    expect(ConsultaLote::where('user_id', $owner->id)->sole()->fontes_selecionadas)->toBe([$chave])
        ->and(round($antes - app(SaldoService::class)->getBalance($owner), 2))->toBe((float) $r->json('header.price'));
})->with([
    'cível' => ['certidao-tjms-civel', 'certidao_tjms_direta'],
    'falência' => ['certidao-tjms-falencia', 'certidao_tjms_falencia'],
    'inventários' => ['certidao-tjms-inventarios', 'certidao_tjms_inventarios'],
]);

it('com a sessao caida recusa na porta, sem lote e sem debito', function (string $slug) {
    SessaoEprocGovbr::registrarCaida('tjms');
    [$owner, $texto] = contaApiTjmsSessao($slug);
    $antes = app(SaldoService::class)->getBalance($owner);

    $r = $this->withHeaders(['Authorization' => "Bearer {$texto}"])
        ->postJson("/v1/consultas/{$slug}", ['cpf_cnpj' => '11144477735', 'nome' => 'FULANO TESTE']);

    $r->assertOk()->assertJsonPath('code', 602)->assertJsonPath('header.billable', false);
    expect($r->getContent())->toContain('sess')
        ->and(ConsultaLote::where('user_id', $owner->id)->count())->toBe(0)
        ->and(app(SaldoService::class)->getBalance($owner))->toBe($antes);
})->with(['certidao-tjms-civel', 'certidao-tjms-falencia', 'certidao-tjms-inventarios']);

it('no teto diario do portal recusa na porta, sem lote e sem debito', function () {
    SessaoEprocGovbr::registrarViva('tjms', now()->addHours(2)->toIso8601String());
    config(['consultas.providers.eproc_certidoes.teto_diario.tjms' => 1]);
    App\Models\CertidaoPedido::create([
        'user_id' => User::factory()->create()->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => '63112970000107',
        'tipo' => 'certidao_tjms_direta', 'slug_obter' => 'eproc-certidoes/tjms/obter', 'estado' => 'baixada',
    ]);
    [$owner, $texto] = contaApiTjmsSessao('certidao-tjms-civel');
    $antes = app(SaldoService::class)->getBalance($owner);

    $r = $this->withHeaders(['Authorization' => "Bearer {$texto}"])
        ->postJson('/v1/consultas/certidao-tjms-civel', ['cpf_cnpj' => '11144477735', 'nome' => 'FULANO TESTE']);

    $r->assertOk()->assertJsonPath('code', 602)->assertJsonPath('header.billable', false);
    expect($r->getContent())->toContain('limite di')
        ->and(ConsultaLote::where('user_id', $owner->id)->count())->toBe(0)
        ->and(app(SaldoService::class)->getBalance($owner))->toBe($antes);
});
