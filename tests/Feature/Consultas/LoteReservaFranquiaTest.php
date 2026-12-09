<?php

use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\FranquiaConsumoRegistro;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Matriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Bus;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    // Testa a MECÂNICA (débito, prévia, lote), não a tabela comercial: categorias fixas em R$ 1,00
    // para os números deste arquivo não dependerem do preço do Gratuito (decidido em 2026-10-06,
    // coberto por `EscadaPrecoFontePlanoTest`).
    config()->set('advocacia.preco_gratuito_por_categoria', ['investigacao' => 1.0, 'certidoes' => 1.0, 'processos' => 1.0, 'simples' => 1.0]);
    Bus::fake();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    config()->set('advocacia.fontes_publicas_liberadas', []);
    config()->set('consultas.fonte_etapa.certidao_stj', 'certidoes_judiciais');
    // Certidão de robô: é a que mora no eixo de certidões (decisão F5, 2026-09-30).
    config()->set('advocacia.custo_provedor.certidao_stj', 0.0);
});

test('lote dentro da cota não debita e grava a reserva', function () {
    $user = contaComCotasLoteReserva(consultas: 0, certidoes: 10);
    $saldoAntes = saldoDeLoteReserva($user);

    $r = app(ExecutarLoteAvulsoService::class)->executar($user, matrizLoteReserva($user, ['certidao_stj'], alvos: 2), ['tab_id' => 't1']);

    expect($r['custo_total'])->toBe(0.0)
        ->and(saldoDeLoteReserva($user))->toBe($saldoAntes)
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->count())->toBe(2);
});

test('lote que atravessa a cota cobra só o que passou', function () {
    $user = contaComCotasLoteReserva(consultas: 0, certidoes: 1);
    $precoFora = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe('certidao_stj', [], $user->id);

    $r = app(ExecutarLoteAvulsoService::class)->executar($user, matrizLoteReserva($user, ['certidao_stj'], alvos: 3), ['tab_id' => 't2']);

    expect($precoFora)->toBeGreaterThan(0.0)
        ->and($r['custo_total'])->toBe(round($precoFora * 2, 2))
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->count())->toBe(1);
});

test('a célula coberta vai ao job com preço zero, para o estorno em R$ devolver zero', function () {
    $user = contaComCotasLoteReserva(consultas: 0, certidoes: 1);

    app(ExecutarLoteAvulsoService::class)->executar($user, matrizLoteReserva($user, ['certidao_stj'], alvos: 2), ['tab_id' => 't4']);

    $precos = [];
    Bus::assertBatched(function ($batch) use (&$precos) {
        foreach ($batch->jobs as $job) {
            $precos[] = $job->precosVenda['certidao_stj'];
        }

        return true;
    });

    expect($precos[0])->toBe(0.0)
        ->and($precos[1])->toBeGreaterThan(0.0);
});

test('sem capability, o lote cobra tudo e não reserva nada', function () {
    // O Gratuito não tem cota; o Essencial passou a ter 15 ordinárias em 14/10/2026.
    $user = usuarioNoPlano('free');
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'C']);
    creditarLoteReserva($user->fresh(), 100);

    $r = app(ExecutarLoteAvulsoService::class)->executar($user->fresh(), matrizLoteReserva($user, ['certidao_stj'], alvos: 1), ['tab_id' => 't3']);

    expect($r['custo_total'])->toBeGreaterThan(0.0)
        ->and(FranquiaConsumoRegistro::count())->toBe(0);
});

test('lote que falha ao nascer devolve a cota que reservou', function () {
    $user = contaComCotasLoteReserva(consultas: 0, certidoes: 1);
    $matriz = matrizLoteReserva($user, ['certidao_stj'], alvos: 2);

    // Falha DEPOIS do débito e da reserva: o despacho do batch.
    Bus::shouldReceive('batch')->andThrow(new RuntimeException('fila fora do ar'));

    expect(fn () => app(ExecutarLoteAvulsoService::class)->executar($user, $matriz, ['tab_id' => 't5']))
        ->toThrow(RuntimeException::class, 'fila fora do ar');

    // Conta da escada roda o lote numa transação com a conta travada (`executar`): a falha
    // desfaz lote, débito e reserva juntos, e a cota volta inteira.
    expect(ConsultaLote::where('tab_id', 't5')->exists())->toBeFalse()
        ->and(FranquiaConsumoRegistro::count())->toBe(0)
        ->and(saldoDeLoteReserva($user))->toBe(100.0);
});

test('CPF já pago na pré-consulta não disputa a cota e o abatimento guarda o valor real', function () {
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.skynet.comandos.cpf', true);
    config()->set('telegram.skynet.precos.cpf', 1.00);
    config()->set('advocacia.fontes_publicas_liberadas', ['investigativa_cpf']);

    $user = contaComCotasLoteReserva(consultas: 1000, certidoes: 0);
    $cpf = '52998224725';
    $participante = Participante::create([
        'user_id' => $user->id, 'cliente_id' => donoTeste($user->id), 'documento' => $cpf,
        'tipo_documento' => 'PF', 'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);
    $token = app(\App\Services\Consultas\PreconsultaCpfStore::class)->criar($user, $cpf, 't6', ['texto' => 'ficha']);
    $alvo = [
        'tipo' => 'participante', 'id' => $participante->id, 'tipo_pessoa' => 'PF',
        'documento' => $cpf, 'cpf' => $cpf, 'nome' => 'LUCIA ELIZABETE DEVECCHI',
        '_preconsulta_token' => $token,
    ];
    $matriz = app(AplicabilidadeMatriz::class)->montar(['investigativa_cpf'], [$alvo], Modo::EXECUCAO);

    $r = app(ExecutarLoteAvulsoService::class)->executar($user, $matriz, [
        'tab_id' => 't6', 'finalidade_sensivel' => 'Diligência patrimonial para exercício regular de direitos',
    ]);

    // Fonte sensível fica fora das duas cotas (F6); o recorte de célula >0 também a pouparia.
    expect(\App\Support\Consultas\EixoFranquia::de('investigativa_cpf'))->toBeNull()
        ->and(FranquiaConsumoRegistro::where('fonte_chave', 'investigativa_cpf')->count())->toBe(0)
        ->and($r['custo_total'])->toBe(0.0)
        ->and($r['precos_por_alvo']['participante:'.$participante->id]['abatimento_preconsulta_reais'])->toBe(1.0);
});

test('fonte de preço zero não consome cota', function () {
    $user = contaComCotasLoteReserva(consultas: 1000, certidoes: 10);

    $r = app(ExecutarLoteAvulsoService::class)->executar($user, matrizLoteReserva($user, ['cadastro', 'certidao_stj'], alvos: 1), ['tab_id' => 't7']);

    expect(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->pluck('fonte_chave')->all())
        ->toBe(['certidao_stj']);
});

test('🔴 canal API também gasta a cota: R$ 0 e uma reserva (16/10/2026, era F7)', function () {
    $user = contaComCotasLoteReserva(consultas: 0, certidoes: 10);

    $r = app(ExecutarLoteAvulsoService::class)->executar(
        $user,
        matrizLoteReserva($user, ['certidao_stj'], alvos: 1, canal: \App\Support\Consultas\MargemOnrResolver::CANAL_API),
        ['tab_id' => 't8', 'modo' => 'api'],
    );

    expect($r['custo_total'])->toBe(0.0)
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->count())->toBe(1);
});

test('aplicarFranquia: alvo fora da cota é poupado, os demais seguem cobertos', function () {
    $user = contaComCotasLoteReserva(consultas: 0, certidoes: 10);
    $precos = [
        'participante:1' => ['precos' => ['certidao_stj' => 0.8], 'total' => 0.8],
        'participante:2' => ['precos' => ['certidao_stj' => 0.8], 'total' => 0.8],
    ];

    $r = app(ExecutarLoteAvulsoService::class)->aplicarFranquia($user, $precos, ['participante:1']);

    expect($r['precos_por_alvo']['participante:1']['total'])->toBe(0.8)
        ->and($r['precos_por_alvo']['participante:2']['total'])->toBe(0.0)
        ->and($r['cobertas'])->toBe([['alvo' => 'participante:2', 'fonte' => 'certidao_stj']]);
});

/** Mesma montagem de `contaComCotasFranquiaCota` (helper Pest é global), com R$ 100 em caixa. */
function contaComCotasLoteReserva(int $consultas, int $certidoes): User
{
    $user = usuarioNoPlano('essencial');
    $plano = $user->subscription->plan;
    // Escada de ordinárias (09/10/2026): certidão gasta a MESMA cota das consultas, então as duas
    // quantidades do helper viram um balde só.
    // Cota diária (08/12/2026): o balde que o lote reserva é o do dia.
    $plano->update(['capabilities' => array_merge((array) $plano->capabilities, [
        'consultas_inclusas_dia' => $consultas + $certidoes,
        'consultas_inclusas_mes' => $consultas + $certidoes,
        'certidoes_inclusas_mes' => 0,
    ])]);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);
    creditarLoteReserva($user->fresh(), 100);

    return $user->fresh();
}

function creditarLoteReserva(User $user, float $valor): void
{
    app(SaldoService::class)->add($user, $valor, 'manual_add', 'Crédito de teste');
}

function saldoDeLoteReserva(User $user): float
{
    return (float) app(SaldoService::class)->getBalance($user->fresh());
}

/** @param list<string> $fontes */
function matrizLoteReserva(User $user, array $fontes, int $alvos, ?string $canal = null): Matriz
{
    $lista = [];
    for ($i = 0; $i < $alvos; $i++) {
        $cnpj = ['19131243000197', '11222333000181', '60701190000104', '33000167000101'][$i];
        $participante = Participante::create([
            'user_id' => $user->id,
            'cliente_id' => donoTeste($user->id),
            'documento' => $cnpj,
            'razao_social' => 'ALVO '.$i,
        ]);
        $lista[] = [
            'tipo' => 'participante', 'id' => $participante->id, 'tipo_pessoa' => 'PJ',
            'documento' => $cnpj, 'cnpj' => $cnpj, 'razao_social' => 'ALVO '.$i,
        ] + ($canal !== null ? ['canal' => $canal] : []);
    }

    return app(AplicabilidadeMatriz::class)->montar($fontes, $lista, Modo::EXECUCAO);
}
