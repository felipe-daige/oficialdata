<?php

use App\Models\ProvedorSaldo;
use App\Models\User;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Provedores\SaldoProvedorService;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * 2026-09-25: o saldo do ONR chegou a R$ 51,30 com uma matrícula de Campo Grande custando R$ 21,92
 * de emolumento. Sem caixa, o pedido era cobrado do cliente e ficava represado esperando depósito —
 * o Felipe decidiu que a tela deve recusar ANTES do clique, sem explicar o motivo interno: só que há
 * um problema com o ONR e que ele deve falar com o suporte.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.registradores.login', 'conta@exemplo.com');
    config()->set('consultas.registradores.senha', 'segredo');

    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(23.08)
        ->shouldReceive('prazoTexto')->andReturn('4 HORA(S) ÚTIL(EIS)');
});

function marcoOnr(float $saldo): void
{
    ProvedorSaldo::create([
        'provedor' => SaldoProvedorService::RIDIGITAL, 'saldo_reais' => $saldo,
        'tipo' => 'conferencia', 'referencia_em' => now()->subMinute(),
    ]);
}

function alvoMatriculaCaixa(): array
{
    return [
        'tipo_pessoa' => 'PF', 'cpf' => '01540022838', 'documento' => '01540022838',
        'imovel_matricula' => '98244', 'imovel_cartorio' => '1',
        'imovel_municipio' => 'CAMPO GRANDE', 'imovel_uf' => 'MS',
    ];
}

it('recusa quando o caixa do ONR não cobre o emolumento', function () {
    marcoOnr(10.00);

    expect(app(CaixaOnr::class)->motivoSemCaixa(23.08))->toBe(CaixaOnr::MENSAGEM);
});

it('libera quando o caixa cobre, e quando o caixa é desconhecido', function () {
    expect(app(CaixaOnr::class)->motivoSemCaixa(23.08))->toBeNull();

    marcoOnr(51.30);
    expect(app(CaixaOnr::class)->motivoSemCaixa(23.08))->toBeNull();
});

it('a matrícula não é vendida sem caixa — a mensagem manda para o suporte', function () {
    marcoOnr(10.00);

    $motivo = (new RegistradoresMatriculaFonte)->motivoVendaBloqueada(alvoMatriculaCaixa());

    expect($motivo)->toContain('Operador Nacional do Registro Eletrônico de Imóveis')
        ->and($motivo)->toContain('suporte')
        // Nada de saldo, caixa ou valor: o motivo interno não vai para o cliente.
        ->and($motivo)->not->toContain('saldo');
});

it('a cotação da tela já devolve o bloqueio, antes do clique', function () {
    marcoOnr(10.00);

    $this->actingAs(User::factory()->create())
        ->getJson('/app/consulta/nova/fontes/preco-cartorio?uf=MS&municipio=CAMPO%20GRANDE&cartorio=1&fonte=registradores_matricula')
        ->assertStatus(422)
        ->assertJson(['success' => false, 'bloqueado' => true, 'error' => CaixaOnr::MENSAGEM]);
});
