<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\FecharLoteService;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function contaApiEstadual(bool $admin = true): array
{
    $owner = User::factory()->create(['is_admin' => $admin, 'empresa' => 'Integração estadual']);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    Cliente::create(['user_id' => $owner->id, 'tipo_pessoa' => 'PJ', 'documento' => '63112970000107',
        'razao_social' => 'OficialData', 'nome' => 'OficialData', 'is_empresa_propria' => true, 'ativo' => true]);
    $token = app(TokenApiService::class)->emitir($conta->refresh(), $owner, 'Integração', ['consultas:todas'])['texto'];
    app(SaldoService::class)->add($owner, 30, type: 'purchase', description: 'Teste');

    return [$owner, $token];
}

function executarJobEstadualApi(int $loteId): void
{
    $job = null;
    Bus::assertBatched(function ($batch) use ($loteId, &$job) {
        $job = collect($batch->jobs)->first(fn ($j) => $j instanceof ProcessarConsultaJob && $j->loteId === $loteId);

        return $job !== null;
    });
    app(Illuminate\Pipeline\Pipeline::class)->send($job)->through($job->middleware())
        ->then(fn ($j) => app()->call([$j, 'handle']));
    app(FecharLoteService::class)->fechar($loteId);
}

beforeEach(function () {
    Bus::fake();
    Storage::fake('local');
    app()->instance(App\Services\Api\IntencaoCndEstadual::class,
        new App\Services\Api\IntencaoCndEstadual(Storage::disk('local')->path('intencoes-cnd-api')));
    Http::preventStrayRequests();
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_pb']);
    config()->set('rpa.sefaz_pb.base_url', 'http://rpa-pb.test');
    config()->set('rpa.token', 'token-local');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-pago-nunca-usado');
});

it('mantém API comercial fechada para cliente e preço público indefinido', function () {
    [, $token] = contaApiEstadual(false);
    $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'PB'])->assertNotFound();
    $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'PB'])->assertNotFound();
    expect(app(CatalogoApisProprias::class)->porSlug('cnd-estadual')->integravel())->toBeFalse()
        ->and(array_filter(app(CatalogoApisProprias::class)->porSlug('cnd-estadual')->precos(), fn ($p) => $p !== null))->toBe([])
        ->and(ConsultaLote::count())->toBe(0);
    Http::assertNothingSent();
});

it('orçamento recusa UF fechada desconhecida ausente alvo não homologado e PE sem revenda', function (string $uf, string $doc) {
    [$owner, $token] = contaApiEstadual();
    if ($uf === 'PB' && $doc === '63112970000107') {
        config()->set('advocacia.fontes_publicas_liberadas', []);
    }
    $saldo = app(SaldoService::class)->getBalance($owner);
    $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', ['cpf_cnpj' => $doc, 'uf' => $uf])
        ->assertOk()->assertJsonPath('data.0.disponivel', false);
    $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => $doc, 'uf' => $uf])
        ->assertOk()->assertJsonPath('code', 602)->assertJsonPath('header.billable', false);
    expect(ConsultaLote::count())->toBe(0)->and(app(SaldoService::class)->getBalance($owner))->toBe($saldo);
    Http::assertNothingSent();
})->with([['PB', '63112970000107'], ['AC', '63112970000107'], ['', '63112970000107'],
    ['SP', '63112970000107'], ['PE', '63112970000107'], ['PB', '19131243000197'],
    ['AP', '63112970000107'], ['GO', '63112970000107'], ['BA', '63112970000107'],
    ['MS', '63112970000107'], ['MT', '63112970000107'], ['MA', '63112970000107'],
    ['MG', '63112970000107'], ['RS', '63112970000107']]);

it('orça RS liberado sem depender de token ou disponibilidade da revenda', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_rs']);
    config()->set('consultas.infosimples_ativo', false);
    config()->set('consultas.providers.infosimples.token', '');
    [, $token] = contaApiEstadual();
    $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'RS'])
        ->assertOk()->assertJsonPath('data.0.disponivel', true);
    Http::assertNothingSent();
});

it('atravessa orçamento aceite fila parser arquivo acompanhamento e download para os dois alvos', function () {
    [$owner, $token] = contaApiEstadual();
    $pdfs = ['63112970000107' => file_get_contents(base_path('tests/Fixtures/SefazPb/regular-original.pdf')),
        '44230464000160' => file_get_contents(base_path('tests/Fixtures/SefazPb/regular-brasil-salomao.pdf'))];
    Http::fake(['rpa-pb.test/sefaz-pb/certidao' => function ($r) use ($pdfs) {
        expect(Str::isUuid($r['pedido_id']))->toBeTrue();
        $pdf = $pdfs[$r['documento']];

        return Http::response(['estado' => 'SUCESSO', 'posts_atf' => 1, 'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)]);
    }]);
    $protocolos = [];
    foreach ($pdfs as $doc => $pdf) {
        Auth::forgetGuards();
        $payload = ['cpf_cnpj' => (string) $doc, 'uf' => 'PB'];
        $orcamento = $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', $payload)->assertOk()
            ->assertJsonPath('data.0.disponivel', true);
        Http::assertSentCount(count($protocolos));
        $key = (string) Str::uuid();
        $aceite = $this->withToken($token)->withHeader('Idempotency-Key', $key)
            ->postJson('/v1/consultas/cnd-estadual', $payload)->assertStatus(202);
        $id = (int) $aceite->json('data.0.protocolo');
        $protocolos[] = $id;
        expect((float) $aceite->json('header.price'))->toBe((float) $orcamento->json('data.0.preco.total'));
        $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertStatus(202);
        executarJobEstadualApi($id);
        Auth::forgetGuards();
        $status = $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()->assertJsonPath('code', 200)
            ->assertJsonPath('data.0.versao', 'v1')->assertJsonPath('data.0.uf', 'PB')
            ->assertJsonPath('data.0.situacao_origem', 'REGULAR')->assertJsonPath('data.0.validade_calculada', true);
        expect($status->json('data.0.mensagem'))->toContain('licitação')->toContain('cartão CPF/CNPJ');
        foreach (app(CatalogoApisProprias::class)->porSlug('cnd-estadual')->camposResposta() as $campo) {
            expect(array_key_exists($campo['caminho'], $status->json('data.0')))->toBeTrue($campo['caminho']);
        }
        $bloco = ConsultaResultado::where('consulta_lote_id', $id)->sole()->resultado_dados['cnd_estadual'];
        expect($bloco)->not->toHaveKey('comprovante_bytes_base64')
            ->and(Storage::disk('local')->get($bloco['comprovante_arquivo']))->toBe($pdf);
        $download = $this->withToken($token)->get($status->json('data.0.documento_url'))->assertOk()->assertDownload();
        expect($download->streamedContent())->toBe($pdf);
        $this->withToken($token)->withHeader('Idempotency-Key', $key)->postJson('/v1/consultas/cnd-estadual', $payload)
            ->assertStatus(202)->assertJsonPath('data.0.protocolo', (string) $id);
        Http::assertSentCount(count($protocolos));
    }
    expect(count(array_unique($protocolos)))->toBe(2)->and(ConsultaLote::where('user_id', $owner->id)->count())->toBe(2);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples'));
    [, $outroToken] = contaApiEstadual();
    Auth::forgetGuards();
    $this->withToken($outroToken)->getJson('/v1/consultas/'.$protocolos[0])->assertNotFound();
    $this->withToken($outroToken)->getJson('/v1/consultas/'.$protocolos[0].'/documento')->assertNotFound();
});

it('gate fechado depois do aceite não chama revenda e devolve o valor', function () {
    [$owner, $token] = contaApiEstadual();
    $saldo = app(SaldoService::class)->getBalance($owner);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'PB'])->assertStatus(202);
    config()->set('advocacia.fontes_publicas_liberadas', []);
    executarJobEstadualApi((int) $r->json('data.0.protocolo'));
    expect(app(SaldoService::class)->getBalance($owner->fresh()))->toBe($saldo);
    Http::assertNothingSent();
});

it('publica datas ISO estritas das UFs legadas sem alterar arquivos ou inventar datas', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('cnd-estadual');
    foreach ([['30/10/2026', '2026-10-30'], ['2026-11-02', '2026-11-02'],
        ['31/02/2026', null], ['12/31/2026', null], ['', null], [null, null]] as [$data, $esperada]) {
        $r = $spec->projetarResposta(['emissao_data' => $data, 'data_validade' => $data]);
        expect($r['emissao_data'])->toBe($esperada)->and($r['data_validade'])->toBe($esperada);
    }
});

it('RS em processamento pela API executa uma vez devolve saldo e não cria retentativa', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_rs']);
    config()->set('consultas.providers.sefaz_rs.tentativas_processamento', 4);
    $salt = 'fixture-local';
    Http::fake([
        'api2.sefaz.rs.gov.br/captcha/api/altcha/challenge' => Http::response([
            'algorithm' => 'SHA-256', 'salt' => $salt, 'challenge' => hash('sha256', $salt.'0'),
            'signature' => 'assinatura-local', 'maxnumber' => 1,
        ]),
        'www.sefaz.rs.gov.br/sat/CertidaoSitFiscalSolic_result.aspx' => Http::response(
            file_get_contents(base_path('tests/Fixtures/SefazRs/em-processamento.html'))),
    ]);
    [$owner, $token] = contaApiEstadual();
    $saldo = app(SaldoService::class)->getBalance($owner);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'RS'])->assertStatus(202);
    executarJobEstadualApi((int) $r->json('data.0.protocolo'));
    Http::assertSentCount(2);
    expect(app(SaldoService::class)->getBalance($owner->fresh()))->toBe($saldo)
        ->and(App\Models\ConsultaPendencia::where('fonte', 'cnd_estadual')->count())->toBe(0);
});

it('reserva privada impede entregar o mesmo job API novamente mesmo sem cache de resposta', function () {
    Http::fake(['rpa-pb.test/sefaz-pb/certidao' => Http::response(['estado' => 'FALHA', 'codigo' => 'RESULTADO_INDETERMINADO_SEM_REPETICAO'])]);
    [, $token] = contaApiEstadual();
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'PB'])->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    // Nova entrega do mesmo job, inclusive attempts=1, não pode depender do cache de sucesso.
    executarJobEstadualApi($id);
    Http::assertSentCount(1);
    expect(Storage::disk('local')->allFiles('intencoes-cnd-api'))->toHaveCount(1);
});

it('MG pela API não renova e repete a consulta emissora após 401', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_mg']);
    $sessao = Mockery::mock(App\Services\Consultas\SefazMg\SefazMgSessao::class);
    $sessao->shouldReceive('temCertificado')->andReturn(true);
    $sessao->shouldReceive('token')->withNoArgs()->once()->andReturn('token-local');
    app()->instance(App\Services\Consultas\SefazMg\SefazMgSessao::class, $sessao);
    Http::fake(['cdt.fazenda.mg.gov.br/api/consultar/cnpj/63112970000107' => Http::response(['message' => 'Não autorizado'], 401)]);
    [$owner, $token] = contaApiEstadual();
    $saldo = app(SaldoService::class)->getBalance($owner);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'MG'])->assertStatus(202);
    executarJobEstadualApi((int) $r->json('data.0.protocolo'));
    Http::assertSentCount(1);
    expect(app(SaldoService::class)->getBalance($owner->fresh()))->toBe($saldo)
        ->and(App\Models\ConsultaPendencia::where('fonte', 'cnd_estadual')->count())->toBe(0);
});
