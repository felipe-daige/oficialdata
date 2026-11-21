<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\ProvedorCusto;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * O download de documento de cartório pela API devolve uma CÓPIA sem a identificação do requerente
 * ({@see \App\Services\Consultas\Cartorio\DocumentoSemRequerente}), gerada por um script Python
 * que usa PyMuPDF. A imagem de produção tem a biblioteca; a imagem `oficialdata:dev-amd64` do
 * runner de teste, não — e sem ela a entrega falha FECHADA (422), que é o comportamento correto:
 * entregar o PDF da origem vazaria justamente o "SOLICITADO POR:" que a cópia existe para ocultar.
 *
 * Por isso a asserção do download é condicionada à biblioteca, em vez de ser reescrita para 422:
 * o que se quer provar aqui é a entrega, não a ausência dela.
 */
function runnerTemPyMuPdf(): bool
{
    exec('python3 -c "import fitz" 2>&1', $saida, $status);

    return $status === 0;
}

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    Notification::fake();
    Queue::fake();
    Bus::fake();
    config(['rpa.ativo' => true, 'rpa.token' => 'teste', 'rpa.onr.base_url' => 'http://rpa-onr:3000',
        'consultas.infosimples_ativo' => false, 'consultas.providers.infosimples.token' => '',
        'consultas.registradores.direta.protocolo.certidao' => true,
        'consultas.registradores.direta.certidao.somente_admin' => false,
        'consultas.registradores.direta.certidao.limite_pedidos' => -1,
        'advocacia.fontes_publicas_liberadas' => ['registradores_certidao_direta'],
        'advocacia.fontes_exigem_deposito' => [], 'advocacia.fontes_em_manutencao' => []]);
    $this->mock(CaixaOnr::class)->shouldReceive('motivoSemCaixa')->andReturnNull();
    $cotacao = $this->mock(CotacaoRiDigital::class);
    $cotacao->shouldReceive('municipios')->andReturn(['JARAGUÁ DO SUL']);
    $cotacao->shouldReceive('emolumento')->andReturn(34.65);
    $cotacao->shouldReceive('prazoTexto')->andReturn('4 HORA(S) ÚTIL(EIS)');
    $cotacao->shouldReceive('cotacao')->andReturn(['valor' => 34.65, 'prazo' => '4 HORA(S) ÚTIL(EIS)']);
    $this->owner = User::factory()->create(['is_admin' => true]);
    assinarPlanoTeste($this->owner);
    $this->conta = app(AccountService::class)->ensureForOwner($this->owner)->account;
    liberarApiTeste($this->owner);
    App\Models\Cliente::create(['user_id' => $this->owner->id, 'documento' => '11222333000181',
        'razao_social' => 'Empresa própria', 'is_empresa_propria' => true, 'ativo' => true]);
    app(SaldoService::class)->add($this->owner, 200, type: 'purchase', description: 'Teste isolado');
    $this->token = app(TokenApiService::class)->emitir($this->conta->refresh(), $this->owner, 'Inteiro teor',
        ['consultas:certidao-inteiro-teor'])['texto'];
    $this->headers = ['Authorization' => 'Bearer '.$this->token];
    $this->payload = ['cpf_cnpj' => '19131243000197', 'imovel_matricula' => '19097', 'imovel_cartorio' => 1,
        'imovel_municipio' => 'JARAGUÁ DO SUL', 'imovel_uf' => 'SC', 'imovel_finalidade' => 2];
});

it('API e sistema entregam PDF pelo motor próprio para admin e usuário comum', function (bool $viaApi, bool $admin) {
    $this->owner->update(['is_admin' => $admin]);
    $protocolo = 'P26101712345D';
    $codigo = 'GP4MD-3MDPV-HEDY6-L6XHN';
    $pdf = pdfComValidador($codigo);
    $arquivo = "rpa/ridigital/certidao/{$protocolo}/Certidao01.pdf";
    Storage::disk('local')->put($arquivo, $pdf);
    Http::fake(function ($r) use ($protocolo, $codigo, $pdf, $arquivo) {
        if (str_ends_with($r->url(), '/onr/certidao/preparar')) {
            return Http::response(['estado' => 'SUCESSO', 'pedido_permitido' => true, 'emolumento' => 34.65,
                'saldo' => 100, 'cns' => '107920', 'credito_disponivel' => true]);
        }
        if (str_ends_with($r->url(), '/onr/certidao/pedido')) {
            expect(CertidaoPedido::sole()->correlacao['chave_idempotencia'])->toBe($r['chave_idempotencia']);

            return Http::response(['estado' => 'PROTOCOLADO', 'protocolo' => $protocolo, 'emolumento_debitado' => 34.65]);
        }
        if (str_ends_with($r->url(), '/onr/certidao/listagem')) {
            return Http::response(['estado' => 'SUCESSO', 'pedidos' => [['numero_pedido' => $protocolo,
                'itens' => [['anexo_id' => 'Certidao01']]]]]);
        }
        if (str_ends_with($r->url(), '/onr/certidao/documento')) {
            return Http::response(['estado' => 'SUCESSO', 'arquivo' => $arquivo, 'sha256' => hash('sha256', $pdf),
                'prova' => ['achado' => true, 'tipo' => 'validador_onr', 'codigo' => $codigo]]);
        }
        if (str_contains($r->url(), 'minhareceita.org')) {
            return Http::response(['cnpj' => '19131243000197', 'razao_social' => 'Consulente',
                'uf' => 'SC', 'municipio' => 'JARAGUÁ DO SUL', 'descricao_situacao_cadastral' => 'ATIVA']);
        }

        return Http::response([], 404);
    });
    $saldo = app(SaldoService::class)->getBalance($this->owner);
    if ($viaApi) {
        $aceite = $this->withHeaders($this->headers)->postJson('/v1/consultas/certidao-inteiro-teor', $this->payload);
        $aceite->assertStatus(202);
        $preco = (float) $aceite->json('header.price');
        Auth::forgetGuards();
        $this->withHeaders($this->headers)->getJson($aceite->json('data.0.consultar_em'))
            ->assertStatus(202)->assertJsonPath('data.0.protocolo', $aceite->json('data.0.protocolo'));
    } else {
        $participante = App\Models\Participante::create(['user_id' => $this->owner->id,
            'cliente_id' => $this->owner->empresaPropria()->id, 'documento' => '19131243000197',
            'razao_social' => 'Consulente', 'tipo_documento' => 'PJ']);
        $aceite = $this->actingAs($this->owner)->postJson('/app/consulta/nova/fontes/executar',
            ['participante_ids' => [$participante->id], 'fontes' => ['registradores_certidao'],
                'dados_pf' => [['tipo' => 'participante', 'id' => $participante->id]
                    + array_map('strval', $this->payload)], 'tab_id' => 'inteiro-teor-web']);
        $aceite->assertOk()->assertJsonPath('success', true);
        $preco = (float) $aceite->json('valor_cobrado_reais');
    }
    $lote = ConsultaLote::where('user_id', $this->owner->id)->sole();
    expect(ConsultaLote::where('user_id', $this->owner->id)->count())->toBe(1)
        ->and(round($saldo - app(SaldoService::class)->getBalance($this->owner), 2))->toBe($preco);
    $job = null;
    Bus::assertBatched(function ($batch) use (&$job) {
        $job = collect($batch->jobs)->first(fn ($j) => $j instanceof ProcessarConsultaJob);

        return $job !== null;
    });
    app(Illuminate\Pipeline\Pipeline::class)->send($job)->through($job->middleware())
        ->then(fn ($j) => app()->call([$j, 'handle']));
    $this->assertSame(1, CertidaoPedido::count(), json_encode(['job' => $job->consultasIncluidas,
        'somente' => $job->somenteFontes, 'resultados' => ConsultaResultado::where('consulta_lote_id', $lote->id)->get()->toArray(),
        'http' => Http::recorded()->map(fn ($par) => $par[0]->url())->all()]));
    $pedido = CertidaoPedido::sole();
    $confirmadoEm = $pedido->correlacao['certidao_protocolo_confirmado_em'];
    expect($pedido->correlacao['numero_pedido'])->toBe($protocolo)
        ->and($pedido->estado)->toBe(CertidaoPedido::SOLICITADA)
        ->and(ProvedorCusto::where('provedor', 'ridigital')->count())->toBe(1);
    $lote->update(['status' => 'concluido', 'processado_em' => now()]);
    if ($viaApi) {
        Auth::forgetGuards();
        $this->withHeaders($this->headers)->getJson('/v1/consultas/'.$lote->id.'/documento')->assertStatus(202);
    }
    $this->travel(90)->seconds();
    $pedido->update(['proxima_verificacao_em' => now()->subMinute()]);
    app(CertidaoPedidoService::class)->verificar($pedido->refresh());
    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and(Storage::disk('local')->get($pedido->arquivo_path))->toBe($pdf)
        ->and($pedido->correlacao['certidao_protocolo_confirmado_em'])->toBe($confirmadoEm)
        ->and($pedido->correlacao['medicao_entrega']['segundos_desde_protocolo_confirmado'])->toBeGreaterThanOrEqual(90)
        ->and($pedido->correlacao['medicao_entrega']['intervalo_conferencia_segundos'])->toBe(30)
        ->and(ConsultaResultado::where('consulta_lote_id', $lote->id)->sole()->resultado_dados['registradores_certidao']['status_consulta'])->toBe('SUCESSO');
    if ($viaApi) {
        Auth::forgetGuards();
        $this->withHeaders($this->headers)->getJson('/v1/consultas/'.$lote->id)->assertOk()
            ->assertJsonPath('data.0.medicao_entrega.intervalo_conferencia_segundos', 30)
            ->assertJsonPath('data.0.medicao_entrega.pdf_validado_em', $pedido->correlacao['medicao_entrega']['pdf_validado_em']);
        Auth::forgetGuards();
        if (runnerTemPyMuPdf()) {
            $download = $this->withHeaders($this->headers)->get('/v1/consultas/'.$lote->id.'/documento');
            $download->assertOk()->assertHeader('content-type', 'application/pdf');
        }
    }
    expect(ProvedorCusto::where('provedor', 'ridigital')->count())->toBe(1)
        ->and(round($saldo - app(SaldoService::class)->getBalance($this->owner), 2))->toBe($preco);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples') || ($viaApi && str_contains($r->url(), 'minhareceita')));
    expect(Http::recorded(fn ($r) => str_ends_with($r->url(), '/onr/certidao/pedido'))->count())->toBe(1);
})->with([
    'API, usuário comum' => [true, false],
    'sistema, usuário comum' => [false, false],
    'API, admin' => [true, true],
    'sistema, admin' => [false, true],
]);

it('usuário comum emite dois pedidos distintos pela API após o fim do piloto', function () {
    $this->owner->update(['is_admin' => false]);
    Http::fake(function ($r) {
        if (str_ends_with($r->url(), '/onr/certidao/preparar')) {
            return Http::response(['estado' => 'SUCESSO', 'pedido_permitido' => true, 'emolumento' => 34.65,
                'saldo' => 200, 'cns' => '107920', 'credito_disponivel' => true]);
        }
        if (str_ends_with($r->url(), '/onr/certidao/pedido')) {
            return Http::response(['estado' => 'PROTOCOLADO',
                'protocolo' => $r['matricula'] === '19097' ? 'P26101712345D' : 'P26101712346D',
                'emolumento_debitado' => 34.65]);
        }

        return Http::response([], 404);
    });
    $saldo = app(SaldoService::class)->getBalance($this->owner);
    $cobrado = 0;
    foreach (['19097', '19098'] as $matricula) {
        Auth::forgetGuards();
        $aceite = $this->withHeaders($this->headers)->postJson('/v1/consultas/certidao-inteiro-teor',
            array_replace($this->payload, ['imovel_matricula' => $matricula]));
        $aceite->assertStatus(202);
        $cobrado += (float) $aceite->json('header.price');
        $loteId = (int) $aceite->json('data.0.protocolo');
        $job = null;
        Bus::assertBatched(function ($batch) use ($loteId, &$job) {
            $encontrado = collect($batch->jobs)->first(fn ($j) => $j instanceof ProcessarConsultaJob && $j->loteId === $loteId);
            if ($encontrado !== null) {
                $job = $encontrado;
            }

            return $encontrado !== null;
        });
        app(Illuminate\Pipeline\Pipeline::class)->send($job)->through($job->middleware())
            ->then(fn ($j) => app()->call([$j, 'handle']));
        expect(CertidaoPedido::where('consulta_lote_id', $loteId)->sole()->estado)->toBe(CertidaoPedido::SOLICITADA);
    }
    expect(CertidaoPedido::count())->toBe(2)
        ->and(ProvedorCusto::where('provedor', 'ridigital')->count())->toBe(2)
        ->and(round($saldo - app(SaldoService::class)->getBalance($this->owner), 2))->toBe(round($cobrado, 2));
    expect(Http::recorded(fn ($r) => str_ends_with($r->url(), '/onr/certidao/pedido'))->count())->toBe(2);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples'));
});
