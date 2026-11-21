<?php

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Services\Consultas\FranquiaCota;
use App\Support\Consultas\EixoFranquia;

/*
 * 1 busca = 1 da cota (Felipe, 10/11/2026) —
 * docs/produtos/monitoramento-processos/preco-unico-busca-processual.md.
 */

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

const TRIBUNAIS_COTA_UNICA = ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'tjmg_eproc_primeiro_grau'];

beforeEach(function () {
    config()->set('advocacia.busca_processual.preco_unico', true);
});

function contaCotaBusca(string $codigo = 'escritorio'): User
{
    $user = usuarioNoPlano($codigo);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta de teste']);

    return $user->fresh();
}

/** @return list<array{alvo: string, fonte: string}> */
function celulasCotaBusca(string $alvo, array $fontes): array
{
    return array_map(fn (string $f) => ['alvo' => $alvo, 'fonte' => $f], $fontes);
}

function cotaBusca(): FranquiaCota
{
    return app(FranquiaCota::class);
}

test('busca de 3 tribunais gasta 1 da cota', function () {
    $user = contaCotaBusca();
    $antes = cotaBusca()->restante($user, EixoFranquia::CONSULTAS);
    $celulas = celulasCotaBusca('cliente:1', TRIBUNAIS_COTA_UNICA);

    expect($antes)->toBeGreaterThan(1)
        ->and(array_values(cotaBusca()->alocar($user, $celulas)))->toBe([true, true, true]);

    cotaBusca()->reservar($user, 0, $celulas);

    expect(FranquiaConsumoRegistro::count())->toBe(3)
        ->and((int) FranquiaConsumoRegistro::sum('unidades'))->toBe(1)
        ->and(cotaBusca()->restante($user, EixoFranquia::CONSULTAS))->toBe($antes - 1);
});

test('dois alvos gastam 2', function () {
    $user = contaCotaBusca();
    $celulas = [...celulasCotaBusca('cliente:1', TRIBUNAIS_COTA_UNICA), ...celulasCotaBusca('cliente:2', TRIBUNAIS_COTA_UNICA)];

    cotaBusca()->reservar($user, 0, $celulas);

    expect((int) FranquiaConsumoRegistro::sum('unidades'))->toBe(2);
});

test('cota parcial: o grupo entra inteiro ou fica inteiro de fora', function () {
    $user = contaCotaBusca();
    $restante = cotaBusca()->restante($user, EixoFranquia::CONSULTAS);
    FranquiaConsumoRegistro::create(['account_id' => Account::where('owner_user_id', $user->id)->value('id'),
        'eixo' => EixoFranquia::CONSULTAS, 'unidades' => $restante - 1, 'fonte_chave' => 'cadastro', 'alvo_chave' => 'cliente:9', 'created_at' => now()]);

    $cobertas = cotaBusca()->alocar($user, [...celulasCotaBusca('cliente:1', TRIBUNAIS_COTA_UNICA), ...celulasCotaBusca('cliente:2', TRIBUNAIS_COTA_UNICA)]);

    foreach (TRIBUNAIS_COTA_UNICA as $fonte) {
        expect($cobertas['cliente:1|'.$fonte])->toBeTrue()
            ->and($cobertas['cliente:2|'.$fonte])->toBeFalse();
    }
});

test('tribunais e uma certidão do mesmo alvo gastam 2', function () {
    $user = contaCotaBusca();
    expect(EixoFranquia::de('certidao_stj', true))->toBe(EixoFranquia::CONSULTAS);

    cotaBusca()->reservar($user, 0, celulasCotaBusca('cliente:1', [...TRIBUNAIS_COTA_UNICA, 'certidao_stj']));

    expect((int) FranquiaConsumoRegistro::sum('unidades'))->toBe(2);
});

test('estorno de um tribunal não devolve a unidade enquanto outro do grupo entregou', function () {
    $user = contaCotaBusca();
    $antes = cotaBusca()->restante($user, EixoFranquia::CONSULTAS);
    cotaBusca()->reservar($user, 0, celulasCotaBusca('cliente:1', TRIBUNAIS_COTA_UNICA));
    $comUnidade = FranquiaConsumoRegistro::where('unidades', 1)->value('fonte_chave');

    cotaBusca()->estornarFontes(FranquiaConsumoRegistro::where('alvo_chave', 'cliente:1'), [$comUnidade]);

    expect(cotaBusca()->restante($user, EixoFranquia::CONSULTAS))->toBe($antes - 1)
        ->and(FranquiaConsumoRegistro::where('fonte_chave', $comUnidade)->value('estornado_em'))->not->toBeNull()
        ->and((int) FranquiaConsumoRegistro::whereNull('estornado_em')->sum('unidades'))->toBe(1);
});

test('estorno do grupo inteiro devolve a unidade', function () {
    $user = contaCotaBusca();
    $antes = cotaBusca()->restante($user, EixoFranquia::CONSULTAS);
    cotaBusca()->reservar($user, 0, celulasCotaBusca('cliente:1', TRIBUNAIS_COTA_UNICA));

    cotaBusca()->estornarFontes(FranquiaConsumoRegistro::where('alvo_chave', 'cliente:1'), TRIBUNAIS_COTA_UNICA);

    expect(cotaBusca()->restante($user, EixoFranquia::CONSULTAS))->toBe($antes);
});

test('sem a flag cada tribunal gasta 1', function () {
    config()->set('advocacia.busca_processual.preco_unico', false);
    $user = contaCotaBusca();

    cotaBusca()->reservar($user, 0, celulasCotaBusca('cliente:1', TRIBUNAIS_COTA_UNICA));

    expect((int) FranquiaConsumoRegistro::sum('unidades'))->toBe(3);
});

test('unidades conta a busca como 1', function () {
    expect(cotaBusca()->unidades(contaCotaBusca(), celulasCotaBusca('cliente:1', [...TRIBUNAIS_COTA_UNICA, 'certidao_stj'])))->toBe(2);
});
