<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\TokenApiService;
use App\Services\SaldoService;
use App\Support\Api\FaixaPrecoApi;
use App\Support\Consultas\MargemOnrResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * CNDT pela API (2026-10-16) — primeira API de preço de tabela aberta depois do preço padrão de
 * R$ 0,30 por consulta (Felipe, 2026-10-16).
 *
 * 🔴 O acompanhamento entregava o bloco da TELA (`status` em texto, datas `d/m/Y`, `arquivo_rpa` e
 * `arquivo_path` com caminho do disco) enquanto a doc publicava o contrato v1 do
 * `CndtResultadoV1` (`classe`, `regular`, datas ISO). Quem integrasse pela doc lia `null` em tudo.
 */
function contaApiCndt(float $saldo = 50.0): array
{
    // Admin: a CNDT é só de teste interno desde 2026-10-16 (`somenteAdmin`).
    $owner = User::factory()->create(['empresa' => 'Conta API CNDT', 'is_admin' => true]);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();

    App\Models\Cliente::create([
        'user_id' => $owner->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11222333000181',
        'nome' => 'Conta API CNDT',
        'razao_social' => 'Conta API CNDT',
        'is_empresa_propria' => true,
        'ativo' => true,
    ]);
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'ERP', ['consultas:cndt'])['texto'];
    app(SaldoService::class)->add($owner, $saldo, type: 'purchase', description: 'Teste');

    return [$conta, $owner, $texto];
}

/** Bloco real da tela (lote 980, 2026-10-16), com caminhos fictícios. */
function blocoCndtTela(string $status = 'Positiva'): array
{
    return [
        'status' => $status,
        'mensagem' => 'Certidão Positiva de Débitos Trabalhistas.',
        'arquivo_rpa' => 'rpa/cndt/26427482000154-20261016-133719-x.pdf',
        'comprovante' => null,
        'arquivo_path' => 'comprovantes/1/2026/10/cndt__x.pdf',
        'emissao_data' => '16/10/2026',
        'data_validade' => '14/04/2027',
        'validador_url' => 'https://cndt-certidao.tst.jus.br/consultarCertidao',
        'certidao_codigo' => '87499298/2026',
        'conseguiu_emitir' => $status === 'Negativa',
        'comprovante_arquivo' => 'comprovantes/1/2026/10/cndt__x.pdf',
        'comprovante_arquivado_em' => '2026-10-16T13:37:19+00:00',
    ];
}

beforeEach(function () {
    Bus::fake();
    config()->set('consultas.cndt_provider', 'infosimples');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
});

it('a CNDT pela API debita a faixa do canal no aceite quando a cota acabou', function () {
    [, $owner, $texto] = contaApiCndt();
    $plano = $owner->subscription->plan;
    // A conta Profissional também tem franquia do dia. Simule a ausência de saldo nas duas cotas.
    $plano->update(['capabilities' => array_merge((array) $plano->capabilities, [
        'consultas_inclusas_mes' => 0, 'consultas_inclusas_dia' => 0,
    ])]);
    $antes = (float) app(SaldoService::class)->getBalance($owner);

    $r = $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => (string) Str::uuid()])
        ->postJson('/v1/consultas/cndt', ['cpf_cnpj' => '19131243000197']);

    // A faixa segue o provedor definido no beforeEach.
    $r->assertStatus(202)->assertJsonPath('header.price', FaixaPrecoApi::precoDe('cndt'));
    expect(round($antes - (float) app(SaldoService::class)->getBalance($owner->fresh()), 2))->toBe(FaixaPrecoApi::precoDe('cndt'))
        ->and(ConsultaLote::where('user_id', $owner->id)->firstOrFail()->fontes_selecionadas)->toContain('cndt');
});

it('CNDT sem chave cria nova consulta com protocolo e débito próprios para os mesmos dados', function () {
    [, $owner, $texto] = contaApiCndt();
    $saldo = app(SaldoService::class)->getBalance($owner);
    $payload = ['cpf_cnpj' => '19131243000197'];
    $primeira = $this->withHeader('Authorization', 'Bearer '.$texto)->postJson('/v1/consultas/cndt', $payload)->assertStatus(202);
    Auth::forgetGuards();
    $segunda = $this->postJson('/v1/consultas/cndt', $payload)->assertStatus(202)->assertHeaderMissing('Idempotent-Replayed');
    expect($segunda->json('data.0.protocolo'))->not->toBe($primeira->json('data.0.protocolo'))
        ->and(ConsultaLote::where('user_id', $owner->id)->count())->toBe(2)
        ->and(round($saldo - app(SaldoService::class)->getBalance($owner), 2))
        ->toBe(round((float) $primeira->json('header.price') + (float) $segunda->json('header.price'), 2));
});

it('o acompanhamento entrega o contrato v1 publicado, sem caminho de disco', function (string $status, string $classe, bool $regular) {
    [, $owner, $texto] = contaApiCndt();
    $r = $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => (string) Str::uuid()])
        ->postJson('/v1/consultas/cndt', ['cpf_cnpj' => '19131243000197', 'documento_oficial' => true])->assertStatus(202);
    $lote = ConsultaLote::findOrFail((int) $r->json('data.0.protocolo'));
    $lote->update(['status' => ConsultaLote::STATUS_CONCLUIDO]);
    Http::preventStrayRequests();
    $disco = Storage::fake('local');
    $bloco = blocoCndtTela($status);
    $bloco['arquivo_path'] = $bloco['comprovante_arquivo'] = "comprovantes/{$owner->id}/cndt.pdf";
    $bloco['comprovante_consulta_arquivo'] = "comprovantes/{$owner->id}/com-abertura.pdf";
    $original = "%PDF-1.4\nDocumento do órgão {$classe}\n%%EOF";
    $disco->put($bloco['comprovante_arquivo'], $original);
    $disco->put($bloco['comprovante_consulta_arquivo'], "%PDF-1.4\nComprovante de Consulta\n%%EOF");
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => Participante::where('user_id', $owner->id)->value('id'),
        'status' => 'sucesso',
        'resultado_dados' => ['cndt' => $bloco],
        'consultado_em' => now(),
    ]);
    Auth::forgetGuards();

    $resposta = $this->withHeader('Authorization', "Bearer {$texto}")->getJson('/v1/consultas/'.$lote->id)->assertOk();

    $resposta->assertJsonPath('data.0.versao', 'v1')
        ->assertJsonPath('data.0.classe', $classe)
        ->assertJsonPath('data.0.regular', $regular)
        ->assertJsonPath('data.0.emissao_data', '2026-10-16')
        ->assertJsonPath('data.0.data_validade', '2027-04-14')
        ->assertJsonPath('data.0.certidao_codigo', '87499298/2026')
        ->assertJsonPath('data.0.documento_url', url("/v1/consultas/{$lote->id}/documento"));
    expect($resposta->json('data.0'))->not->toHaveKeys(['arquivo_rpa', 'arquivo_path', 'comprovante_arquivo', 'comprovante_consulta_arquivo', 'arquivo_comprovante', 'cndt']);

    Auth::forgetGuards();
    $arquivo = $this->withHeader('Authorization', "Bearer {$texto}")->get("/v1/consultas/{$lote->id}/documento");
    $arquivo->assertOk()->assertDownload();
    expect($arquivo->streamedContent())->toBe($original);
    Http::assertNothingSent();

    // Contrato publicado = contrato entregue: todo campo da doc existe na resposta.
    foreach (app(CatalogoApisProprias::class)->porSlug('cndt')->camposResposta() as $campo) {
        expect(array_key_exists($campo['caminho'], (array) $resposta->json('data.0')))->toBeTrue($campo['caminho']);
    }
})->with([
    'positiva' => ['Positiva', 'POSITIVA', false],
    'positiva com efeitos de negativa' => ['Positiva com Efeitos de Negativa', 'POSITIVA_COM_EFEITO_NEGATIVA', true],
    'negativa' => ['Negativa', 'NEGATIVA', true],
]);

it('o piso de R$ 0,30 vale para quem recebe a fonte de graça ou ao custo na tela', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    foreach (['free', 'escritorio', 'enterprise'] as $codigo) {
        $user = usuarioNoPlano($codigo);

        expect($catalogo->precificar(['cndt'], $user->id, ['canal' => MargemOnrResolver::CANAL_API])['total'])
            ->toBeGreaterThanOrEqual(0.30, "cndt no plano {$codigo}");
    }
});

/*
 * 🔴 Era "a CNDT, só admin, não publica preço na vitrine", e a regra que ele testava continua de pé:
 * `EspecificacaoApiBase::precos()` devolve `null` enquanto `integravel()` é falso, para a página
 * escrever "Preço a definir" em vez de anunciar número de porta fechada. O que mudou é que a CNDT
 * ABRIU (10/11/2026), então ela passou para o outro lado da mesma regra — e o exemplo de porta
 * fechada virou uma UF da CND estadual de gate fechado, que é onde a regra ainda morde.
 */
it('a CNDT, aberta, publica a faixa própria; porta fechada segue sem preço', function () {
    // Exemplo de porta fechada: fecha o gate do MA só aqui (MA abriu em 09/12/2026), sem depender do config.
    config()->set('advocacia.fontes_publicas_liberadas', array_values(array_diff((array) config('advocacia.fontes_publicas_liberadas'), ['cnd_estadual_direta_ma'])));
    app()->forgetInstance(\App\Services\Api\CatalogoApisProprias::class);
    config(['consultas.cndt_provider' => 'rpa_cndt', 'rpa.sefaz_pi.base_url' => 'http://rpa-pi.test:3032']);
    $catalogo = app(CatalogoApisProprias::class);

    expect($catalogo->porSlug('cndt')->precos())->toBe(['BR' => (float) config('api.faixa_propria_avulsa')])
        ->and($catalogo->porSlug('cnd-estadual-pi')->precos())->toBe(['PI' => (float) config('api.faixa_propria_avulsa')])
        ->and($catalogo->porSlug('cnd-estadual-ma')->precos())->toBe(['MA' => null]);
});

/*
 * Cota pela API (Felipe, 2026-10-16): o assinante não paga a consulta enquanto tem cota — ela já
 * pagou a operação. Acabou a cota, R$ 0,30. Sem plano, R$ 0,30 desde a primeira.
 */
it('assinante com cota sobrando não paga a CNDT pela API e gasta 1 da cota', function () {
    // Robô próprio (produção): custo R$ 0, por isso a CNDT é consulta ORDINÁRIA e entra na cota.
    // Pela InfoSimples (R$ 0,24) ela ficaria fora — `EscadaPlanos::ordinaria`.
    config()->set('consultas.cndt_provider', 'rpa_cndt');
    [, $owner, $texto] = contaApiCndt();
    $antes = (float) app(SaldoService::class)->getBalance($owner);

    $r = $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => (string) Str::uuid()])
        ->postJson('/v1/consultas/cndt', ['cpf_cnpj' => '19131243000197'])
        ->assertStatus(202)
        ->assertJsonPath('header.price', 0.0);

    expect((float) app(SaldoService::class)->getBalance($owner->fresh()))->toBe($antes)
        ->and(App\Models\FranquiaConsumoRegistro::where('consulta_lote_id', (int) $r->json('data.0.protocolo'))->sum('unidades'))->toBe(1);
});

it('conta sem plano, liberada à mão, usa a API e paga a faixa do canal', function () {
    $owner = User::factory()->create(['empresa' => 'Integrador sem plano', 'is_admin' => true]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();
    App\Models\Cliente::create([
        'user_id' => $owner->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'nome' => 'Integrador', 'razao_social' => 'Integrador', 'is_empresa_propria' => true, 'ativo' => true,
    ]);
    app(SaldoService::class)->add($owner, 10, type: 'purchase', description: 'Teste');
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'ERP', ['consultas:cndt'])['texto'];

    $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => (string) Str::uuid()])
        ->postJson('/v1/consultas/cndt', ['cpf_cnpj' => '19131243000197'])
        ->assertStatus(202)
        ->assertJsonPath('header.price', FaixaPrecoApi::precoDe('cndt'));
});
