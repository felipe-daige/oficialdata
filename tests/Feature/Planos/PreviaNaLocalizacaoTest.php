<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\FranquiaConsumoRegistro;
use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Services\Consultas\FecharLoteService;
use App\Services\Consultas\FranquiaCota;
use App\Services\Rpa\EntregaPesquisaPrevia;
use App\Services\SaldoService;
use App\Support\Consultas\ChavesEstornoLote;
use App\Support\Consultas\ExigeDeposito;
use App\Support\Consultas\PrecoOnr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Bus::fake();
    Notification::fake();
    config(['rpa.ativo' => true, 'rpa.token' => 'apenas-teste']);
    $this->mock(CaixaOnr::class)->shouldReceive('motivoSemCaixa')->andReturn(null);
    $this->freezeTime();
});

function contaPreviaLocalizacao(string $codigo = 'investigacao_50'): User
{
    $user = usuarioNoPlano($codigo);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);
    app(SaldoService::class)->add($user->fresh(), 100, 'manual_add', 'Saldo de teste');

    return $user->fresh();
}

function ocuparLocalizacoes(User $user, int $unidades): void
{
    FranquiaConsumoRegistro::create([
        'account_id' => $user->ownedAccount->id, 'eixo' => 'localizacao', 'unidades' => $unidades,
        'fonte_chave' => 'investigativa_cpf', 'alvo_chave' => 'PF:outras-localizacoes', 'created_at' => now(),
    ]);
}

function pedidoPreviaLocalizacao(User $user, string $tab = 'previa-sp'): array
{
    $id = \App\Models\Participante::create([
        'user_id' => $user->id, 'cliente_id' => donoTeste($user->id), 'documento' => $tab === 'previa-excedente' ? '33000167000101' : '19131243000197',
        'razao_social' => 'ALVO DE TESTE', 'uf' => 'SP',
    ])->id;

    return ['fontes' => ['pesquisa_previa_bens'], 'participante_ids' => [$id], 'tab_id' => $tab];
}

it('cobra só o emolumento e consome uma localização na tela sem exigir depósito prévio', function (string $plano, int $limite) {
    $user = contaPreviaLocalizacao($plano);
    $payload = pedidoPreviaLocalizacao($user);
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', $payload)->assertOk();
    $lote = ConsultaLote::where('tab_id', $payload['tab_id'])->sole();
    $consumo = FranquiaConsumoRegistro::where('consulta_lote_id', $lote->id)->sole();

    expect([
        ExigeDeposito::bloqueada('pesquisa_previa_bens', $user->id),
        PrecoOnr::taxaNaCota('pesquisa_previa_bens', $user),
        (float) $lote->creditos_cobrados,
        (float) $user->fresh()->credits,
        $consumo->eixo,
        $consumo->unidades,
        app(FranquiaCota::class)->restante($user, 'localizacao'),
    ])->toBe([false, 0.0, 7.62, 92.38, 'localizacao', 1, $limite - 1]);
    Bus::assertBatched(fn ($batch) => $batch->jobs->contains(fn ($job) => $job instanceof ProcessarConsultaJob
        && $job->precosVenda['pesquisa_previa_bens'] === 7.62
        && $job->alvo['_cota_onr_taxa']['pesquisa_previa_bens'] === 0.0));
})->with([['investigacao_50', 5], ['investigacao_100', 15], ['investigacao_ilimitado', 50]]);

it('cobra o preço avulso pela sexta localização sem reservar localização', function () {
    $user = contaPreviaLocalizacao();
    ocuparLocalizacoes($user, 5);
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', pedidoPreviaLocalizacao($user))->assertOk();
    $lote = ConsultaLote::where('tab_id', 'previa-sp')->sole();

    expect([(float) $lote->creditos_cobrados, FranquiaConsumoRegistro::where('consulta_lote_id', $lote->id)->where('eixo', 'localizacao')->count()])
        ->toBe([37.52, 0]);
});

it('estorna o emolumento e a localização uma vez', function (bool $tardio) {
    $user = contaPreviaLocalizacao();
    $payload = pedidoPreviaLocalizacao($user);
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', $payload)->assertOk();
    $lote = ConsultaLote::where('tab_id', 'previa-sp')->sole();
    $alvoId = $payload['participante_ids'][0];
    $linha = ConsultaResultado::updateOrCreate(['consulta_lote_id' => $lote->id, 'participante_id' => $alvoId], [
        'status' => 'sucesso', 'consultado_em' => now(),
        'resultado_dados' => ['pesquisa_previa_bens' => ['preco_cobrado' => (float) $lote->creditos_cobrados]],
    ]);
    if ($tardio) {
        $pedido = PesquisaPreviaPedido::create([
            'user_id' => $user->id, 'conta' => 'principal', 'documento' => '19131243000197', 'uf' => 'SP',
            'valor_orcado' => 7.62, 'estado' => PesquisaPreviaPedido::FALHA, 'idempotency_key' => 'previa-falha',
        ]);
        $entrega = app(EntregaPesquisaPrevia::class);
        $entrega->processar($pedido, $linha);
        $entrega->processar($pedido, $linha->fresh());
    } else {
        Cache::put(ChavesEstornoLote::valor($lote->id, 'participante', $alvoId), (float) $lote->creditos_cobrados);
        Cache::put(ChavesEstornoLote::fontes($lote->id, 'participante', $alvoId), ['pesquisa_previa_bens']);
        app(FecharLoteService::class)->fechar($lote->id);
        app(FecharLoteService::class)->fechar($lote->id);
    }

    expect([(float) $user->fresh()->credits, app(FranquiaCota::class)->restante($user, 'localizacao')])->toBe([100.0, 5]);
})->with(['falha no lote' => [false], 'falha após acompanhar' => [true]]);

it('cobra visualização e inteiro teor pelo preço do Gratuito fora da localização', function (string $plano, string $fonte, float $esperado) {
    $user = contaPreviaLocalizacao($plano);
    $this->mock(CotacaoRiDigital::class)->shouldReceive('emolumento')->andReturn(50.0);
    app(CotacaoRiDigital::class)->shouldReceive('prazoTexto')->andReturn(null);
    $alvo = ['imovel_uf' => 'SP', 'imovel_municipio' => 'São Paulo', 'imovel_cartorio' => '1', 'imovel_matricula' => '12345'];
    $situacao = app(FranquiaCota::class)->situacao($user, $fonte);
    $preco = app(CatalogoFontesAvulsas::class)->precoDe($fonte, $alvo, $user->id);

    expect([$situacao['eixo'], $preco])->toBe([null, $esperado]);
})->with(['investigacao_50', 'investigacao_100', 'investigacao_ilimitado'])
    ->with([['registradores_matricula', 80.38], ['registradores_certidao', 90.38]]);

it('preserva eixo e cobrança da prévia nos degraus da escada', function (string $plano, ?string $eixo, float $valor) {
    $user = contaPreviaLocalizacao($plano);
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', pedidoPreviaLocalizacao($user))->assertOk();
    $lote = ConsultaLote::where('tab_id', 'previa-sp')->sole();
    $situacao = app(FranquiaCota::class)->situacao($user, 'pesquisa_previa_bens');

    expect([$situacao['eixo'], (float) $lote->creditos_cobrados])->toBe([$eixo, $valor]);
})->with([['essencial', null, 13.62], ['profissional', null, 11.62], ['escritorio', 'cartorio', 7.62]]);

it('a 50ª prévia cobra só emolumento e a 51ª cobra a taxa avulsa do Investigação 50', function () {
    $user = contaPreviaLocalizacao('investigacao_ilimitado');
    ocuparLocalizacoes($user, 49);
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', pedidoPreviaLocalizacao($user))
        ->assertOk()->assertJsonPath('valor_cobrado_reais', 7.62);
    $this->postJson('/app/consulta/nova/fontes/executar', pedidoPreviaLocalizacao($user, 'previa-excedente'))
        ->assertOk()->assertJsonPath('valor_cobrado_reais', 37.52);

    $excedente = ConsultaLote::where('tab_id', 'previa-excedente')->sole();
    expect((float) $user->fresh()->credits)->toBe(54.86)
        ->and(app(FranquiaCota::class)->restante($user, 'localizacao'))->toBe(0)
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $excedente->id)->where('eixo', 'localizacao')->exists())->toBeFalse();
});

it('mantém a condição do canal API fora da localização', function () {
    $user = contaPreviaLocalizacao();
    $alvo = ['canal' => 'api', 'uf' => 'SP', 'documento' => '19131243000197'];
    $preco = app(CatalogoFontesAvulsas::class)->precificar(['pesquisa_previa_bens'], $user->id, $alvo);
    $resultado = app(ExecutarLoteAvulsoService::class)->aplicarFranquia($user, ['alvo' => $preco], alvos: ['alvo' => $alvo]);

    expect([$resultado['cobertas'], $resultado['precos_por_alvo']['alvo']['total']])->toBe([[], $preco['total']]);
});
