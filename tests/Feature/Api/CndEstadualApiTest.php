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
        $candidato = collect($batch->jobs)->first(fn ($j) => $j instanceof ProcessarConsultaJob && $j->loteId === $loteId);
        if ($candidato !== null) {
            $job = $candidato;
        }

        return $candidato !== null;
    });
    app(Illuminate\Pipeline\Pipeline::class)->send($job)->through($job->middleware())
        ->then(fn ($j) => app()->call([$j, 'handle']));
    app(FecharLoteService::class)->fechar($loteId);
}

/** Só o container de teste admite a spec: não altera gate/configuração de produção. */
function admitirIntegradorEstadualNoTeste(string $uf): void
{
    app()->bind(App\Services\Api\EspecificacaoCndEstadual::class, fn () => new class(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)) extends App\Services\Api\EspecificacaoCndEstadual
    {
        public function integravel(): bool
        {
            return true;
        }
    });
    app()->instance(CatalogoApisProprias::class, new CatalogoApisProprias);
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_'.strtolower($uf)]);
    config()->set('rpa.sefaz_ap.base_url', 'http://rpa-ap.test');
    $sessao = Mockery::mock(App\Services\Consultas\SefazMg\SefazMgSessao::class);
    $sessao->shouldReceive('temCertificado')->andReturn(true);
    $sessao->shouldReceive('token')->withNoArgs()->andReturn('token-local');
    app()->instance(App\Services\Consultas\SefazMg\SefazMgSessao::class, $sessao);
}

/** Transporte local: MG usa um PDF de fixture; não é prova de emissão MG. */
function origemEstadualLocal(string $uf, string $resultado = 'sucesso'): string
{
    $pdf = file_get_contents(base_path(match ($uf) {
        'AP' => 'tests/Fixtures/SefazAp/negativa-original.pdf',
        'PB' => 'tests/Fixtures/SefazPb/regular-original.pdf',
        default => 'tests/Fixtures/SefazRs/negativa.pdf',
    }));
    if ($uf === 'MG') {
        Http::fake(['cdt.fazenda.mg.gov.br/api/consultar/cnpj/*' => match ($resultado) {
            'restrita' => Http::response(['message' => 'Erro de permissão'], 403),
            'falha' => Http::response('manutenção', 503),
            default => Http::response(['situacao' => 'Negativa', 'identificacao' => '63112970000107',
                'codigoAutenticidade' => 'controle-local-mg', 'dataEmissao' => '02/11/2026',
                'dataValidade' => '31/01/2027', 'certidao' => ['conteudo' => base64_encode($pdf)]]),
        }]);
    } elseif ($uf === 'RS') {
        Http::fake([
            'api2.sefaz.rs.gov.br/captcha/api/altcha/challenge' => Http::response([
                'algorithm' => 'SHA-256', 'salt' => 'local', 'challenge' => hash('sha256', 'local0'),
                'signature' => 'local', 'maxnumber' => 1,
            ]),
            'www.sefaz.rs.gov.br/sat/CertidaoSitFiscalSolic_result.aspx' => match ($resultado) {
                'restrita' => Http::response(file_get_contents(base_path('tests/Fixtures/SefazRs/restrita-ao-sujeito.html'))),
                'falha' => Http::response('manutenção', 503),
                default => Http::response($pdf, 200, ['Content-Type' => 'application/pdf']),
            },
        ]);
    } else {
        Http::fake(['rpa-'.strtolower($uf).'.test/sefaz-'.strtolower($uf).'/certidao' => Http::response(
            $resultado === 'falha' ? ['estado' => 'FALHA', 'codigo' => 'RESULTADO_INDETERMINADO_SEM_REPETICAO']
                : ['estado' => 'SUCESSO', 'origem_http' => 200, 'posts_atf' => 1,
                    'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)])]);
    }

    return $pdf;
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

it('integrador comum atravessa orçamento débito fila arquivo download e isolamento em admissão local', function (string $uf) {
    admitirIntegradorEstadualNoTeste($uf);
    $pdf = origemEstadualLocal($uf);
    [$owner, $token] = contaApiEstadual(false);
    expect((bool) $owner->is_admin)->toBeFalse();
    $saldo = app(SaldoService::class)->getBalance($owner);
    $payload = ['cpf_cnpj' => '63112970000107', 'uf' => $uf];
    $orc = $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', $payload)->assertOk()
        ->assertJsonPath('data.0.disponivel', true);
    $preco = (float) $orc->json('data.0.preco.total');
    expect($preco)->toBeGreaterThan(0)->and(app(SaldoService::class)->getBalance($owner))->toBe($saldo);
    Http::assertNothingSent();
    $key = (string) Str::uuid();
    $r = $this->withToken($token)->withHeader('Idempotency-Key', $key)
        ->postJson('/v1/consultas/cnd-estadual', $payload)->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    expect((float) $r->json('header.price'))->toBe($preco)
        ->and(round($saldo - app(SaldoService::class)->getBalance($owner), 2))->toBe($preco);
    $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertStatus(202);
    executarJobEstadualApi($id);
    Auth::forgetGuards();
    $status = $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()
        ->assertJsonPath('code', 200)->assertJsonPath('data.0.uf', $uf);
    if ($uf === 'AP') {
        $status->assertJsonPath('data.0.validade_calculada', true)
            ->assertJsonPath('data.0.situacao_origem', 'NEGATIVA')
            ->assertJsonPath('data.0.escopo', 'tributos_estaduais_e_divida_ativa_sefaz_pge_sate');
    }
    $download = $this->withToken($token)->get($status->json('data.0.documento_url'))->assertOk()->assertDownload();
    expect(hash('sha256', $download->streamedContent()))->toBe(hash('sha256', $pdf));
    $enviadas = count(Http::recorded());
    $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', $payload)
        ->assertStatus(202)->assertJsonPath('data.0.protocolo', (string) $id);
    $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '44230464000160', 'uf' => $uf])->assertStatus(422);
    expect(count(Http::recorded()))->toBe($enviadas)
        ->and(round($saldo - app(SaldoService::class)->getBalance($owner->fresh()), 2))->toBe($preco);
    [, $outro] = contaApiEstadual(false);
    Auth::forgetGuards();
    $this->withToken($outro)->getJson('/v1/consultas/'.$id)->assertNotFound();
    $this->withToken($outro)->getJson('/v1/consultas/'.$id.'/documento')->assertNotFound();
    // Tokens novos recebem consultas:todas; simular token legado com escopo restrito.
    $legado = app(TokenApiService::class)->emitir($owner->ownedAccount()->first(), $owner, 'Escopo legado');
    $legado['token']->forceFill(['abilities' => ['consultas:processos-tjgo']])->save();
    Auth::forgetGuards();
    $this->withToken($legado['texto'])->getJson('/v1/consultas/'.$id.'/documento')->assertForbidden();
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples'));
})->with(['MG', 'RS', 'AP', 'PB']);

it('integrador comum recebe falha sem PDF com estorno e sem repetição automática', function (string $uf) {
    admitirIntegradorEstadualNoTeste($uf);
    origemEstadualLocal($uf, 'falha');
    [$owner, $token] = contaApiEstadual(false);
    $saldo = app(SaldoService::class)->getBalance($owner);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => $uf])->assertStatus(202);
    expect(app(SaldoService::class)->getBalance($owner))->toBeLessThan($saldo);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    expect(app(SaldoService::class)->getBalance($owner->fresh()))->toBe($saldo)
        ->and(App\Models\ConsultaPendencia::where('fonte', 'cnd_estadual')->count())->toBe(0);
    $quantidade = count(Http::recorded());
    executarJobEstadualApi($id);
    expect(count(Http::recorded()))->toBe($quantidade);
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()->assertJsonPath('header.billable', false);
    $this->withToken($token)->getJson('/v1/consultas/'.$id.'/documento')->assertOk()->assertJsonPath('code', 602);
})->with(['MG', 'RS', 'AP', 'PB']);

it('restrição MG RS permanece resposta cobrada sem PDF e não vira negativa', function (string $uf) {
    admitirIntegradorEstadualNoTeste($uf);
    origemEstadualLocal($uf, 'restrita');
    [$owner, $token] = contaApiEstadual(false);
    $saldo = app(SaldoService::class)->getBalance($owner);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => $uf])->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    $preco = (float) $r->json('header.price');
    executarJobEstadualApi($id);
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()->assertJsonPath('code', 200)
        ->assertJsonPath('data.0.status', App\Support\CertidaoBadge::STATUS_RESTRITA_CONTRIBUINTE)
        ->assertJsonPath('data.0.documento_url', null)->assertJsonPath('header.billable', true);
    expect(round($saldo - app(SaldoService::class)->getBalance($owner->fresh()), 2))->toBe($preco);
    $this->withToken($token)->getJson('/v1/consultas/'.$id.'/documento')->assertOk()->assertJsonPath('code', 602);
    Http::assertSentCount($uf === 'MG' ? 1 : 2);
})->with(['MG', 'RS']);

it('lote local de vinte intenções AP PB respeita cinco em voo e devolve pressão sem débito extra', function (string $uf) {
    admitirIntegradorEstadualNoTeste($uf);
    origemEstadualLocal($uf);
    config()->set('api.em_voo.por_conta', 5);
    config()->set('api.em_voo.global', 15);
    [$owner, $token] = contaApiEstadual(false);
    $saldo = app(SaldoService::class)->getBalance($owner);
    $payload = ['cpf_cnpj' => '63112970000107', 'uf' => $uf];
    $orc = $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', $payload)->assertOk();
    $preco = (float) $orc->json('data.0.preco.total');
    $protocolos = [];
    for ($onda = 0; $onda < 4; $onda++) {
        $ondaIds = [];
        for ($i = 0; $i < 5; $i++) {
            Auth::forgetGuards();
            $r = $this->withToken($token)->withHeader('Idempotency-Key', (string) Str::uuid())
                ->postJson('/v1/consultas/cnd-estadual', $payload)->assertStatus(202);
            $ondaIds[] = (int) $r->json('data.0.protocolo');
        }
        $antesRecusa = app(SaldoService::class)->getBalance($owner->fresh());
        $adiada = (string) Str::uuid();
        $this->withToken($token)->withHeader('Idempotency-Key', $adiada)
            ->postJson('/v1/consultas/cnd-estadual', $payload)->assertStatus(429)
            ->assertHeader('Retry-After', '30')->assertJsonPath('header.billable', false);
        expect(app(SaldoService::class)->getBalance($owner->fresh()))->toBe($antesRecusa);
        foreach ($ondaIds as $id) {
            executarJobEstadualApi($id);
            Auth::forgetGuards();
            $status = $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()->assertJsonPath('code', 200);
            $this->withToken($token)->get($status->json('data.0.documento_url'))->assertOk()->assertDownload();
        }
        $protocolos = [...$protocolos, ...$ondaIds];
        // Avança relógio virtual: polling/download também gastam o balde de requisições.
        $this->travel(61)->seconds();
    }
    expect(array_unique($protocolos))->toHaveCount(20)
        ->and(ConsultaLote::where('user_id', $owner->id)->count())->toBe(20)
        ->and(round($saldo - app(SaldoService::class)->getBalance($owner->fresh()), 2))->toBe(round(20 * $preco, 2));
    Http::assertSentCount(20);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples'));
    $this->travelBack();
})->with(['AP', 'PB']);

it('integrador recebe pressão de sessenta requisições por token sem emitir ou cobrar', function () {
    admitirIntegradorEstadualNoTeste('PB');
    config()->set('api.rate_limit.por_minuto', 60);
    [, $token] = contaApiEstadual(false);
    $body = ['cpf_cnpj' => '63112970000107', 'uf' => 'PB'];
    for ($i = 0; $i < 60; $i++) {
        $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', $body)->assertOk();
    }
    $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', $body)
        ->assertStatus(429)->assertHeader('Retry-After')->assertJsonPath('header.billable', false);
    $this->travel(61)->seconds();
    $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', $body)->assertOk();
    $this->travelBack();
    expect(ConsultaLote::count())->toBe(0);
    Http::assertNothingSent();
});
