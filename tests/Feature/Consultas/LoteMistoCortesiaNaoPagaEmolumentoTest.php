<?php

use App\Models\Account;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Consultas\Exceptions\SaldoInsuficiente;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Bus;

/*
 * Task 8: o débito do lote é AGREGADO. Lote misto (ordinária + emolumento de cartório) tem de
 * deixar a campanha cobrir só a parte ordinária; o emolumento sai do saldo próprio.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    Bus::fake();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    config()->set('consultas.registradores.login', 'teste@exemplo.com');
    config()->set('consultas.registradores.senha', 'senha-de-teste');
    config()->set('consultas.registradores.certificado_caminho', '');
    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_matricula']);
    $this->mock(CotacaoRiDigital::class, function ($mock) {
        $mock->shouldReceive('emolumento')->andReturn(23.36);
        $mock->shouldReceive('prazoTexto')->andReturn(null);
    });
});

function contaMistaComCampanha(float $proprio, float $campanha = 20.00): User
{
    $user = usuarioNoPlano('free');
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);
    $user = $user->fresh();
    $user->forceFill(['credits' => $proprio])->save();
    app(SaldoService::class)->concederCreditoCampanha($user->fresh(), $campanha, 'Campanha');

    return $user->fresh();
}

function matrizMista(User $user, array $fontes): \App\Services\Consultas\Aplicabilidade\Matriz
{
    $participante = Participante::create([
        'user_id' => $user->id, 'cliente_id' => donoTeste($user->id),
        'documento' => '19131243000197', 'razao_social' => 'ALVO MISTO',
    ]);
    $alvo = [
        'tipo' => 'participante', 'id' => $participante->id, 'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197', 'cnpj' => '19131243000197', 'razao_social' => 'ALVO MISTO',
        'user_id' => $user->id,
        'uf' => 'SP', 'imovel_uf' => 'SP', 'imovel_municipio' => 'São Paulo', 'imovel_cartorio' => '1', 'imovel_matricula' => '12345',
    ];

    return app(AplicabilidadeMatriz::class)->montar($fontes, [$alvo], Modo::EXECUCAO);
}

it('lote misto real: a campanha cobre so a ordinaria e o emolumento sai do saldo proprio', function () {
    $user = contaMistaComCampanha(200.00);
    $matriz = matrizMista($user, ['cnd_federal', 'registradores_matricula']);
    expect($matriz->fontesAplicaveis())->toContain('cnd_federal', 'registradores_matricula');

    $r = app(ExecutarLoteAvulsoService::class)->executar($user, $matriz, ['tab_id' => 'm1']);

    $precos = $r['precos_por_alvo'][array_key_first($r['precos_por_alvo'])]['precos'];
    $ordinaria = round((float) $precos['cnd_federal'], 2);
    $repasse = round((float) $precos['registradores_matricula'], 2);
    expect($ordinaria)->toBeGreaterThan(0.0)->and($repasse)->toBeGreaterThan(20.0);

    $fresh = $user->fresh();
    // Campanha perdeu SÓ a parte ordinária; o emolumento saiu do próprio.
    expect((float) $fresh->credito_campanha_restante)->toBe(round(20.00 - $ordinaria, 2))
        ->and((float) $fresh->credits)->toBe(round(220.00 - $ordinaria - $repasse, 2));
});

it('lote so de emolumento recusa com a razao certa quando o saldo e todo campanha', function () {
    // R$ 500 de campanha cobririam o total sozinhos, mas o emolumento exige saldo próprio.
    $user = contaMistaComCampanha(0.00, 500.00);
    $matriz = matrizMista($user, ['registradores_matricula']);

    try {
        app(ExecutarLoteAvulsoService::class)->executar($user, $matriz, ['tab_id' => 'm2']);
        $this->fail('devia recusar');
    } catch (SaldoInsuficiente $e) {
        expect($e->getMessage())->toContain('saldo próprio');
    }

    expect((float) $user->fresh()->credito_campanha_restante)->toBe(500.0)
        ->and((float) $user->fresh()->credits)->toBe(500.0);
});
