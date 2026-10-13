<?php

use App\Models\ProvedorSaldo;
use App\Models\User;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Provedores\SaldoProvedorService;
use App\Services\Rpa\RpaClient;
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

/** O que o portal do ONR responde ao ser lido — `null` = não respondeu (robô ocupado, sessão caída). */
function portalOnrCaixa(?float $saldo): void
{
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldReceive('saldo')->andReturn($saldo === null
        ? ['estado' => 'FALHA']
        : ['estado' => 'SUCESSO', 'saldo' => $saldo]);
    app()->instance(RpaClient::class, $rpa);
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
    portalOnrCaixa(10.00);

    expect(app(CaixaOnr::class)->motivoSemCaixa(23.08))->toBe(CaixaOnr::MENSAGEM);
});

it('libera quando o caixa cobre, e quando o caixa é desconhecido', function () {
    expect(app(CaixaOnr::class)->motivoSemCaixa(23.08))->toBeNull();

    marcoOnr(51.30);
    expect(app(CaixaOnr::class)->motivoSemCaixa(23.08))->toBeNull();
});

it('a matrícula não é vendida sem caixa — a mensagem manda para o suporte', function () {
    marcoOnr(10.00);
    portalOnrCaixa(10.00);

    $motivo = (new RegistradoresMatriculaFonte)->motivoVendaBloqueada(alvoMatriculaCaixa());

    expect($motivo)->toContain('Operador Nacional do Registro Eletrônico de Imóveis')
        ->and($motivo)->toContain('suporte')
        // Nada de saldo, caixa ou valor: o motivo interno não vai para o cliente.
        ->and($motivo)->not->toContain('saldo');
});

it('a cotação da tela já devolve o bloqueio, antes do clique', function () {
    marcoOnr(10.00);
    portalOnrCaixa(10.00);

    $this->actingAs(User::factory()->create())
        ->getJson('/app/consulta/nova/fontes/preco-cartorio?uf=MS&municipio=CAMPO%20GRANDE&cartorio=1&fonte=registradores_matricula')
        ->assertStatus(422)
        ->assertJson(['success' => false, 'bloqueado' => true, 'error' => CaixaOnr::MENSAGEM]);
});

it('o bloqueio da cotação vem estruturado, com o botão para o suporte', function () {
    marcoOnr(10.00);
    portalOnrCaixa(10.00);

    $aviso = $this->actingAs(User::factory()->create())
        ->getJson('/app/consulta/nova/fontes/preco-cartorio?uf=MS&municipio=CAMPO%20GRANDE&cartorio=1&fonte=registradores_matricula')
        ->assertStatus(422)
        ->json('aviso');

    expect($aviso['titulo'])->toBe('Consulta de cartório indisponível')
        ->and($aviso['texto'])->toContain('Operador Nacional do Registro Eletrônico de Imóveis')
        ->and($aviso['texto'])->not->toContain('saldo')
        ->and($aviso['acao_label'])->toBe('Falar com o suporte')
        ->and($aviso['acao_url'])->toStartWith((string) config('support.whatsapp_url'))
        ->and(urldecode($aviso['acao_url']))->toContain('ONR');
});

/*
 * 2026-10-08: o derivado marcava R$ −3,51 — depósito de R$ 100 na conta PJ nunca registrado como
 * marco, e o emolumento de um pedido da conta pessoal descontado do caixa da PJ — com R$ 104,11 de
 * verdade na conta. A tela recusou duas Pesquisas Prévias de SP de um cliente pagante.
 */
it('estimativa abaixo do emolumento não recusa sozinha: o portal confirma e libera', function () {
    marcoOnr(-3.51);
    portalOnrCaixa(104.11);

    expect(app(CaixaOnr::class)->motivoSemCaixa(7.62))->toBeNull()
        ->and((new PesquisaPreviaBensFonte)->motivoVendaBloqueada([
            'tipo_pessoa' => 'PJ', 'documento' => '17644084000107', 'uf' => 'SP',
        ]))->toBeNull();
});

it('portal sem resposta não vira recusa — sem saber, não se nega venda', function () {
    marcoOnr(-3.51);
    portalOnrCaixa(null);

    expect(app(CaixaOnr::class)->motivoSemCaixa(7.62))->toBeNull();
});

it('a confirmação no portal tem prazo curto — não pendura a tela atrás de um pagamento', function () {
    marcoOnr(-3.51);

    // A leitura entra na MESMA fila por conta do robô: atrás de um pagamento (até 240 s), o prazo
    // padrão de 180 s deixaria a cotação girando por minutos.
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldReceive('saldo')->once()
        ->withArgs(fn (?int $timeout = null) => $timeout !== null && $timeout <= 15)
        ->andReturn(['estado' => 'SUCESSO', 'saldo' => 104.11]);
    app()->instance(RpaClient::class, $rpa);

    expect(app(CaixaOnr::class)->motivoSemCaixa(7.62))->toBeNull();
});
