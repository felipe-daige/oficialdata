<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Relatorios\PedidoRelatorioImovel;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * Conta isenta (Ficha do Imóvel, decisão do Felipe em 03/12/2026): o relatório abre sem débito e
 * nenhum estorno credita a conta, porque ela não pagou nada. O valor devolvido fica registrado: é por
 * ele que a Ficha sabe quanto devolver ao cliente dela. Sem chamada paga: catálogo falso e
 * matrícula do acervo (sem cartório).
 */

function isentoCatalogo(): void
{
    $cat = Mockery::mock(App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $cat->shouldReceive('chavesDisponiveis')->andReturn(['cnd_federal', 'cndt', 'protestos_resumo', 'pesquisa_previa_bens']);
    $cat->shouldReceive('aceitaTipo')->andReturn(true);
    $cat->shouldReceive('fonteDe')->andReturn(null);
    app()->instance(App\Services\Advocacia\CatalogoFontesAvulsas::class, $cat);
}

function isentoAcervo(User $dono): ConsultaResultado
{
    $path = "comprovantes/{$dono->id}/2026/12/Registradores Matricula 555__".uniqid().'.pdf';
    Storage::disk('local')->put($path, '%PDF-1.4 matrícula '.uniqid());
    $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'is-'.uniqid()]);

    return ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['registradores_matricula' => ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $path,
            'matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS']],
        'consultado_em' => now()]);
}

function isentoR2(User $dono, bool $isento = true, ?string $referencia = null): RelatorioPedido
{
    return app(PedidoRelatorioImovel::class)->abrir($dono, $dono, [
        'vendedores' => [['documento' => '52998224725', 'nome' => 'MARIA DA SILVA']], 'aceite' => 1,
        'acervo_resultado_id' => isentoAcervo($dono)->id,
    ], $isento, $referencia);
}

beforeEach(function () {
    Storage::fake('local');
    Bus::fake([GerarRelatorioJob::class]);
    config()->set('relatorios.imovel.liberado_para', 'todos');
    config()->set('relatorios.liberado_para', 'todos');
    config()->set('relatorios.bens.liberado_para', 'todos');
    isentoCatalogo();
});

it('isento abre o R2 sem saldo e sem débito, com o preço guardado', function () {
    $dono = User::factory()->create(['credits' => 0]);

    $p = isentoR2($dono);

    expect((float) $p->preco_cobrado)->toBe(129.0)
        ->and($p->isento())->toBeTrue()
        ->and($p->saldo_transacao_id)->toBeNull()
        ->and(app(SaldoService::class)->getBalance($dono->fresh()))->toEqual(0.0);
    Bus::assertDispatchedTimes(GerarRelatorioJob::class, 1);
});

it('isento que falha não credita nada, mas registra quanto foi devolvido', function () {
    $dono = User::factory()->create(['credits' => 0]);
    $p = isentoR2($dono);

    app(PedidoRelatorioImovel::class)->estornarParcial($p, 'iptu', 10.0, 'IPTU não saiu');
    expect($p->fresh()->devolvido())->toBe(10.0);

    app(RelatorioPedidoService::class)->estornarTotal($p->fresh(), 'falhou');
    expect($p->fresh()->devolvido())->toBe(129.0)
        ->and(app(SaldoService::class)->getBalance($dono->fresh()))->toEqual(0.0);
});

it('a compensação por bloco ausente também não credita a conta isenta', function () {
    $dono = User::factory()->create(['credits' => 0]);
    RelatorioPedidoService::devolver(isentoR2($dono), 25.0, 'Compensação');
    expect(app(SaldoService::class)->getBalance($dono->fresh()))->toEqual(0.0);

    // Ponto único: quem credita relatório por fora dele volta a pagar a conta isenta. Fora da regra: a
    // busca de CPF da tela (devolve o débito dela) e o dossiê judicial; a API não vende nenhum dos dois.
    $porFora = collect(glob(app_path('Services/Relatorios/*.php')))
        ->filter(fn ($f) => preg_match('/(saldo|SaldoService::class\))->add\(/', file_get_contents($f)) === 1)->map(fn ($f) => basename($f))->values()->all();
    expect($porFora)->toBe(['DescobrirAlvoRelatorio.php', 'MontarDossieJudicial.php', 'RelatorioPedidoService.php']);
});

it('com referência, dois pedidos do mesmo imóvel na conta parceira são dois relatórios; a mesma referência é o mesmo', function () {
    $dono = User::factory()->create(['credits' => 0]);

    $a = isentoR2($dono, true, 'ficha-1');
    $b = isentoR2($dono, true, 'ficha-2');
    $a->update(['status' => RelatorioPedido::STATUS_PRONTO]);

    expect($b->id)->not->toBe($a->id)
        ->and(isentoR2($dono, true, 'ficha-1')->id)->toBe($a->id)
        ->and(isentoR2($dono, true, 'ficha-2')->id)->toBe($b->id);

    $bens = fn (string $ref) => app(RelatorioPedidoService::class)->abrir($dono, $dono, ['tipo' => 'bens', 'tipo_pessoa' => 'PJ',
        'documento' => '00000000000191', 'ufs' => [], 'finalidade' => 'Execução judicial'], true, $ref);
    expect($bens('ficha-4')->id)->not->toBe($bens('ficha-3')->id)->and($bens('ficha-3')->id)->toBe($bens('ficha-3')->id);
});

it('isento abre o R3 sem débito', function () {
    $dono = User::factory()->create(['credits' => 0]);

    $p = app(RelatorioPedidoService::class)->abrir($dono, $dono, ['tipo' => 'bens', 'tipo_pessoa' => 'PJ', 'documento' => '00000000000191',
        'ufs' => [], 'finalidade' => 'Execução judicial'], true);
    app(RelatorioPedidoService::class)->estornarTotal($p, 'falhou');

    expect((float) $p->preco_cobrado)->toBeGreaterThan(0.0)->and($p->isento())->toBeTrue()
        ->and(app(SaldoService::class)->getBalance($dono->fresh()))->toEqual(0.0);
});

it('conta comum continua sendo cobrada e estornada como antes', function () {
    $dono = User::factory()->create(['credits' => 500]);
    $p = isentoR2($dono, false);

    expect((float) $p->preco_cobrado)->toBe(129.0)->and($p->isento())->toBeFalse()
        ->and(app(SaldoService::class)->getBalance($dono->fresh()))->toEqual(371.0);

    app(RelatorioPedidoService::class)->estornarTotal($p, 'falhou');
    expect(app(SaldoService::class)->getBalance($dono->fresh()))->toEqual(500.0);
});
