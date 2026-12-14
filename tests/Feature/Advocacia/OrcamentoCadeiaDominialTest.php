<?php

use App\Jobs\QuitarCadeiaDominialJob;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial;
use App\Services\Consultas\FonteRegistry;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    config(['consultas.registradores.cadeia_dominial.habilitado' => true]);
});

function cadeiaDono(float $saldo = 500.0, bool $deposito = true): User
{
    $u = User::factory()->create(['credits' => $saldo, 'cnpj' => '19131243000197', 'cpf' => null]);
    if ($deposito) {
        SaldoTransacao::create(['user_id' => $u->id, 'type' => 'purchase', 'amount' => $saldo, 'balance_after' => $saldo]);
    }

    return $u;
}

function cadeiaAlvo(array $mais = []): array
{
    return $mais + ['imovel_uf' => 'SP', 'imovel_municipio' => 'Taquaritinga', 'imovel_cartorio' => 1, 'imovel_matricula' => '1000'];
}

function cadeiaOrcada(User $u, float $emolumento = 153.96, ?Carbon $em = null): CertidaoPedido
{
    $s = app(OrcamentoCadeiaDominial::class);
    $p = $s->solicitar($u, cadeiaAlvo());
    $s->registrarProtocolo($p, 'P26110644881D');
    $s->registrarOrcamento($p, $emolumento, $em ?? now());

    return $p->fresh();
}

it('a fonte nasce fora do carrinho genérico e sem preço', function () {
    $f = app(FonteRegistry::class)->get('registradores_cadeia_dominial');
    expect($f)->not->toBeNull()
        ->and($f->aplicavelPara(cadeiaAlvo(['user_id' => 1])))->toBeFalse()
        ->and($f->precoPara(cadeiaAlvo()))->toBeNull()
        ->and($f->custoCreditos())->toBe(0.0);
});

it('solicitar cria lote a R$ 0, sem débito, e o reenvio devolve o aberto', function () {
    $u = cadeiaDono();
    $s = app(OrcamentoCadeiaDominial::class);
    $p = $s->solicitar($u, cadeiaAlvo());
    $lote = ConsultaLote::find($p->consulta_lote_id);

    expect($p->estado)->toBe('orcamento')
        ->and((float) $lote->creditos_cobrados)->toBe(0.0)
        ->and((float) $u->fresh()->credits)->toBe(500.0)
        ->and($lote->resultados()->first()->resultado_dados['registradores_cadeia_dominial']['status_consulta'])->toBe('AGUARDANDO_ORCAMENTO')
        ->and($s->solicitar($u, cadeiaAlvo(['imovel_matricula' => '01000']))->id)->toBe($p->id)
        ->and(CertidaoPedido::count())->toBe(1);
});

it('sem primeiro depósito ou com o portão desligado recusa sem criar nada', function () {
    config(['advocacia.fontes_exigem_deposito' => ['registradores_cadeia_dominial']]);
    $u = cadeiaDono(100.0, deposito: false);
    expect(fn () => app(OrcamentoCadeiaDominial::class)->solicitar($u, cadeiaAlvo()))->toThrow(ValidationException::class);
    config(['consultas.registradores.cadeia_dominial.habilitado' => false]);
    expect(fn () => app(OrcamentoCadeiaDominial::class)->solicitar(cadeiaDono(), cadeiaAlvo()))->toThrow(ValidationException::class)
        ->and(CertidaoPedido::count())->toBe(0)->and(ConsultaLote::count())->toBe(0);
});

it('orçamento grava valor, taxa, versão e vence 2 dias depois do orcado_em', function () {
    $t = now()->subHour()->startOfSecond();
    $p = cadeiaOrcada(cadeiaDono(), 153.96, $t);
    $o = $p->correlacao['orcamento'];

    expect($p->estado)->toBe('aguarda_aprovacao')
        ->and($o['emolumento'])->toBe(153.96)
        ->and($o['total'])->toBeGreaterThan(153.96)
        ->and(round($o['emolumento'] + $o['taxa'], 2))->toBe($o['total'])
        ->and(Carbon::parse($o['vence_em'])->equalTo($t->copy()->addDays(2)))->toBeTrue()
        ->and($o['versao'])->toMatch('/^[0-9a-f-]{36}$/');

    // Orçamento já lido não é sobrescrito.
    app(OrcamentoCadeiaDominial::class)->registrarOrcamento($p, 99.0, now());
    expect($p->fresh()->correlacao['orcamento']['versao'])->toBe($o['versao']);
});

// Taxa própria da cadeia (Felipe, 26/11/2026): 1,5× o inteiro teor. Gratuito 59,90 + execução
// (R$ 0,48); nos degraus a execução é nossa: Essencial 14,90, Profissional 9,90, Escritório em
// diante 7,90. Orçamento real de Taquaritinga: R$ 153,96.
it('orçamento usa a taxa própria da cadeia, não a do inteiro teor', function () {
    $p = cadeiaOrcada(cadeiaDono());
    expect($p->correlacao['orcamento']['taxa'])->toBe(60.38)
        ->and($p->correlacao['orcamento']['total'])->toBe(214.34);
});

it('cadeia cobra a taxa do degrau do plano, na tela e na API', function (string $codigo, float $total) {
    $u = usuarioNoPlano($codigo);
    foreach ([[], ['canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API]] as $canal) {
        expect(\App\Support\Consultas\PrecoOnr::detalhar(\App\Support\Consultas\PrecoOnr::CADEIA, 153.96, 0.48, ['user_id' => $u->id] + $canal)['total'])
            ->toBe($total);
    }
})->with([
    'Gratuito 59,90 + execução' => ['free', 214.34],
    'Essencial 14,90' => ['essencial', 168.86],
    'Profissional 9,90' => ['profissional', 163.86],
    'Escritório 7,90' => ['escritorio', 161.86],
    'Comercial 4,90 (degrau próprio, 08/12/2026)' => ['corporativo', 158.86],
]);

it('aprovar duas vezes debita uma vez só e despacha uma quitação', function () {
    $u = cadeiaDono();
    $p = cadeiaOrcada($u);
    $o = $p->correlacao['orcamento'];
    $s = app(OrcamentoCadeiaDominial::class);
    $s->aprovar($p, $u, $o['versao']);
    $s->aprovar($p->fresh(), $u, $o['versao']);

    expect(SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_lote')->count())->toBe(1)
        ->and(round((float) $u->fresh()->credits, 2))->toBe(round(500 - $o['total'], 2))
        ->and($p->fresh()->estado)->toBe('quitando')
        ->and((float) ConsultaLote::find($p->consulta_lote_id)->creditos_cobrados)->toBe($o['total']);
    Queue::assertPushed(QuitarCadeiaDominialJob::class, 1);
});

it('versão velha, prazo vencido, outra conta, saldo curto ou só de campanha não debitam', function () {
    $s = app(OrcamentoCadeiaDominial::class);

    $u = cadeiaDono();
    $p = cadeiaOrcada($u);
    expect(fn () => $s->aprovar($p, $u, '00000000-0000-0000-0000-000000000000'))->toThrow(ValidationException::class);

    $u2 = cadeiaDono();
    $vencido = cadeiaOrcada($u2, em: now()->subDays(3));
    expect(fn () => $s->aprovar($vencido, $u2, $vencido->correlacao['orcamento']['versao']))->toThrow(ValidationException::class);

    $outra = cadeiaDono();
    expect(fn () => $s->aprovar($p, $outra, $p->correlacao['orcamento']['versao']))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

    $curto = cadeiaDono(50.0);
    $pc = cadeiaOrcada($curto);
    expect(fn () => $s->aprovar($pc, $curto, $pc->correlacao['orcamento']['versao']))->toThrow(ValidationException::class);

    $campanha = cadeiaDono(0.0, deposito: false);
    app(\App\Services\SaldoService::class)->concederCreditoCampanha($campanha, 500.0, 'campanha sintética');
    SaldoTransacao::create(['user_id' => $campanha->id, 'type' => 'purchase', 'amount' => 1, 'balance_after' => 501]);
    $pcamp = cadeiaOrcada($campanha);
    expect(fn () => $s->aprovar($pcamp, $campanha, $pcamp->correlacao['orcamento']['versao']))->toThrow(ValidationException::class);

    expect(SaldoTransacao::where('type', 'consulta_lote')->count())->toBe(0);
    Queue::assertNotPushed(QuitarCadeiaDominialJob::class);
});

it('cancelar antes de aprovar encerra a R$ 0; depois de aprovar recusa', function () {
    $s = app(OrcamentoCadeiaDominial::class);
    $u = cadeiaDono();
    $p = cadeiaOrcada($u);
    $s->cancelar($p, $u);
    expect($p->fresh()->estado)->toBe('cancelado');

    $u2 = cadeiaDono();
    $p2 = cadeiaOrcada($u2);
    $s->aprovar($p2, $u2, $p2->correlacao['orcamento']['versao']);
    expect(fn () => $s->cancelar($p2->fresh(), $u2))->toThrow(ValidationException::class);
});

it('expirar só encerra orçamento vencido e não aprovado', function () {
    $s = app(OrcamentoCadeiaDominial::class);
    $vigente = cadeiaOrcada(cadeiaDono());
    $s->expirar($vigente);
    expect($vigente->fresh()->estado)->toBe('aguarda_aprovacao');

    $vencido = cadeiaOrcada(cadeiaDono(), em: now()->subDays(3));
    $s->expirar($vencido);
    expect($vencido->fresh()->estado)->toBe('cancelado');
});

// Lote #1269 (Limeira, 06/12/2026, o primeiro pedido real): nascia `processando` e a expiração de 20 min o
// fechava como `erro`, com o pedido vivo esperando o cartório.
it('o lote nasce concluído, com a marca da fonte, e a expiração de lotes travados não o toca', function () {
    $p = app(OrcamentoCadeiaDominial::class)->solicitar(cadeiaDono(), cadeiaAlvo());
    $lote = ConsultaLote::findOrFail($p->consulta_lote_id);
    expect($lote->status)->toBe(ConsultaLote::STATUS_CONCLUIDO)->and($lote->processado_em)->not->toBeNull()
        ->and($lote->resultados()->first()->resultado_dados['_fontes_meta']['registradores_cadeia_dominial']['status'])->toBe('sucesso');

    $this->travel(2)->hours();
    $this->artisan('consultas:expirar-travados')->assertSuccessful();
    expect($lote->fresh()->status)->toBe(ConsultaLote::STATUS_CONCLUIDO)->and($lote->fresh()->error_code)->toBeNull();
});

// Pedido #181: o robô levou dias para achar o pedido. Orçamento lido tarde não nasce vencido.
it('orçamento lido com atraso ganha 24 h, sem passar do cancelamento da ONR', function () {
    $this->freezeTime();
    $tarde = cadeiaOrcada(cadeiaDono(), 153.96, now()->subHours(50));
    expect(Carbon::parse($tarde->correlacao['orcamento']['vence_em'])->equalTo(now()->subHours(50)->addDays(3)->subHours(2)->startOfSecond()))->toBeTrue();

    $ontem = cadeiaOrcada(cadeiaDono(), 153.96, now()->subDay());
    expect(Carbon::parse($ontem->correlacao['orcamento']['vence_em'])->diffInMinutes(now()->addDay()))->toBeLessThan(1);

    $velho = cadeiaOrcada(cadeiaDono(), 153.96, now()->subDays(4));
    expect(Carbon::parse($velho->correlacao['orcamento']['vence_em'])->isPast())->toBeTrue();
});

it('a trilha do admin mostra a cadeia em orçamento, com o valor e o prazo', function () {
    $p = cadeiaOrcada(cadeiaDono(), 153.96);
    $trilha = app(\App\Services\Admin\TrilhaConsultasService::class);
    $linha = $trilha->linhasDosLotes([], [$p->consulta_lote_id])->first();
    $cabecalho = $trilha->lotes(['lote' => $p->consulta_lote_id])->first();

    expect($linha)->not->toBeNull()
        ->and($linha->fonte_chave)->toBe('registradores_cadeia_dominial')
        ->and($linha->status)->toBe('em_orcamento')
        ->and($linha->detalhe)->toContain('P26110644881D')->toContain(\App\Support\Dinheiro::brl(153.96))->toContain('aprovar até')
        ->and($cabecalho->status_label)->toBe('Orçamento recebido, aguarda aprovação');

    app(OrcamentoCadeiaDominial::class)->expirar($p->fresh(), 'O cartório cancelou o pedido. Nada foi cobrado.');
    expect($trilha->linhasDosLotes([], [$p->consulta_lote_id])->first()->status)->toBe('cancelado');
});
