<?php

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Services\Consultas\FranquiaCota;
use App\Support\Consultas\EixoFranquia;

/*
 * 1 consulta da cota a cada 5 tribunais do mesmo alvo (Felipe, 16/12/2026; de 10/11 até ali, a busca
 * inteira gastava 1) —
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

test('a revisão do Comercial discrimina unidades por cota e agrupa os tribunais de cada documento', function () {
    $user = contaCotaBusca('corporativo');
    $celulas = [
        ...celulasCotaBusca('cliente:1', [...TRIBUNAIS_COTA_UNICA, 'investigativa_cpf', 'pesquisa_previa_bens']),
        ...celulasCotaBusca('cliente:2', [...TRIBUNAIS_COTA_UNICA, 'certidao_stj']),
    ];
    $unidades = cotaBusca()->unidadesPorEixo($user, $celulas);
    expect($unidades)->toEqual(['consultas' => 3, 'especiais' => 1, 'cartorio' => 1])
        ->and(FranquiaConsumoRegistro::count())->toBe(0);
    cotaBusca()->reservar($user, 0, $celulas);
    foreach ($unidades as $eixo => $quantidade) {
        expect((int) FranquiaConsumoRegistro::where('eixo', $eixo)->sum('unidades'))->toBe($quantidade);
    }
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

test('unidades conta a busca por bloco de tribunais', function () {
    expect(cotaBusca()->unidades(contaCotaBusca(), celulasCotaBusca('cliente:1', [...TRIBUNAIS_COTA_UNICA, 'certidao_stj'])))->toBe(2);
});

const DOZE_TRIBUNAIS = [
    'tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'tjal_esaj_primeiro_grau', 'tjal_esaj_segundo_grau', 'tjce_esaj_primeiro_grau',
    'tjac_esaj_primeiro_grau', 'tjam_esaj_primeiro_grau', 'tjms_esaj_primeiro_grau', 'tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau',
    'tjsc_eproc_primeiro_grau', 'tjsc_eproc_segundo_grau',
];

/** Deixa só N consultas livres na conta. */
function deixarLivres(User $user, int $livres): void
{
    FranquiaConsumoRegistro::create(['account_id' => Account::where('owner_user_id', $user->id)->value('id'),
        'eixo' => EixoFranquia::CONSULTAS, 'unidades' => cotaBusca()->restante($user, EixoFranquia::CONSULTAS) - $livres,
        'fonte_chave' => 'cadastro', 'alvo_chave' => 'cliente:99', 'created_at' => now()]);
}

function vivasDoAlvo(string $alvo = 'cliente:1'): int
{
    return (int) FranquiaConsumoRegistro::where('alvo_chave', $alvo)->whereNull('estornado_em')->sum('unidades');
}

test('cada 5 tribunais do mesmo alvo gastam 1', function (int $tribunais, int $unidades) {
    $user = contaCotaBusca();
    $antes = cotaBusca()->restante($user, EixoFranquia::CONSULTAS);
    $celulas = celulasCotaBusca('cliente:1', array_slice(DOZE_TRIBUNAIS, 0, $tribunais));

    expect(cotaBusca()->unidades($user, $celulas))->toBe($unidades);
    cotaBusca()->reservar($user, 0, $celulas);

    expect(vivasDoAlvo())->toBe($unidades)
        ->and(cotaBusca()->restante($user, EixoFranquia::CONSULTAS))->toBe($antes - $unidades);
})->with([[1, 1], [5, 1], [6, 2], [10, 2], [12, 3]]);

test('com 1 consulta livre, 12 tribunais cobrem o primeiro bloco e deixam 7 de fora', function () {
    $user = contaCotaBusca();
    deixarLivres($user, 1);
    $celulas = celulasCotaBusca('cliente:1', DOZE_TRIBUNAIS);

    $cobertas = cotaBusca()->alocar($user, $celulas);
    expect(array_values($cobertas))->toBe([...array_fill(0, 5, true), ...array_fill(0, 7, false)]);

    cotaBusca()->reservar($user, 0, array_values(array_filter($celulas, fn ($c) => $cobertas[$c['alvo'].'|'.$c['fonte']])));
    expect(vivasDoAlvo())->toBe(1)
        ->and(cotaBusca()->restante($user, EixoFranquia::CONSULTAS))->toBe(0);
});

test('estorno parcial deixa 1 unidade a cada 5 tribunais que entregaram', function (int $falharam, int $sobram) {
    $user = contaCotaBusca();
    $dez = array_slice(DOZE_TRIBUNAIS, 0, 10);
    cotaBusca()->reservar($user, 0, celulasCotaBusca('cliente:1', $dez));

    // Um estorno por fonte, na ordem em que os robôs caem.
    foreach (array_slice($dez, 0, $falharam) as $fonte) {
        cotaBusca()->estornarFontes(FranquiaConsumoRegistro::where('alvo_chave', 'cliente:1'), [$fonte]);
    }

    expect(vivasDoAlvo())->toBe($sobram);
})->with([[1, 2], [4, 2], [5, 1], [9, 1], [10, 0]]);

test('estorno alternado entre blocos também fecha a conta', function () {
    $user = contaCotaBusca();
    $dez = array_slice(DOZE_TRIBUNAIS, 0, 10);
    cotaBusca()->reservar($user, 0, celulasCotaBusca('cliente:1', $dez));

    cotaBusca()->estornarFontes(FranquiaConsumoRegistro::where('alvo_chave', 'cliente:1'), [$dez[1], $dez[2], $dez[3], $dez[6], $dez[7], $dez[8]]);

    expect(vivasDoAlvo())->toBe(1);
});

test('reserva anterior à regra (8 tribunais por 1 unidade) não ganha unidade no estorno', function () {
    $user = contaCotaBusca();
    $conta = Account::where('owner_user_id', $user->id)->value('id');
    foreach (array_slice(DOZE_TRIBUNAIS, 0, 8) as $i => $fonte) {
        FranquiaConsumoRegistro::create(['account_id' => $conta, 'eixo' => EixoFranquia::CONSULTAS, 'unidades' => $i === 0 ? 1 : 0,
            'fonte_chave' => $fonte, 'alvo_chave' => 'cliente:1', 'created_at' => now()]);
    }

    cotaBusca()->estornarFontes(FranquiaConsumoRegistro::where('alvo_chave', 'cliente:1'), [DOZE_TRIBUNAIS[0]]);

    expect(vivasDoAlvo())->toBe(1);
});

test('estorno de um alvo não mexe na busca de outro', function () {
    $user = contaCotaBusca();
    $seis = array_slice(DOZE_TRIBUNAIS, 0, 6);
    cotaBusca()->reservar($user, 0, [...celulasCotaBusca('cliente:1', $seis), ...celulasCotaBusca('cliente:2', $seis)]);

    cotaBusca()->estornarFontes(FranquiaConsumoRegistro::query(), []);
    cotaBusca()->estornarFontes(FranquiaConsumoRegistro::where('alvo_chave', 'cliente:1'), [$seis[0]]);

    expect(vivasDoAlvo('cliente:1'))->toBe(1)->and(vivasDoAlvo('cliente:2'))->toBe(2);
});
