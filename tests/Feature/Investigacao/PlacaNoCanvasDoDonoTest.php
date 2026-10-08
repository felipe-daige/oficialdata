<?php

use App\Models\BemEncontrado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Investigacao\GrafoService;
use App\Support\Bem;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Sobra do pacote D (2026-10-08): a placa consultada para OUTRO alvo aparece no canvas de quem a
 * base aponta como proprietário/possuidor. A aresta sai do CARRO para o dono — nunca do dono para
 * o carro, porque a consulta não partiu dele. docs/produtos/consulta-cnpj/titular-automatico.md
 */
function placaDoDonoParticipante(User $user, string $documento, string $nome): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => $documento, 'razao_social' => $nome,
    ]);
}

function placaDoDonoBem(User $user, Participante $alvo, array $detalhes): BemEncontrado
{
    return BemEncontrado::create([
        'user_id' => $user->id, 'participante_id' => $alvo->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE, 'alvo_documento' => (string) $alvo->documento,
        'tipo' => Bem::TIPO_VEICULO, 'identificador' => 'ABC1D23',
        'vinculo' => Bem::VINCULO_EX_PROPRIETARIO, 'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
        'fonte' => 'confirmacao_veicular', 'consultado_em' => now(), 'detalhes' => $detalhes,
    ]);
}

it('o canvas do proprietario mostra a placa consultada para outro alvo', function () {
    $user = User::factory()->create();
    $alvo = placaDoDonoParticipante($user, '11144477735', 'ALVO');
    placaDoDonoParticipante($user, '52998224725', 'MARIA DONA');
    placaDoDonoBem($user, $alvo, ['placa' => 'ABC1D23', 'proprietario_documento' => '529.982.247-25', 'proprietario_nome' => 'MARIA D']);

    $rede = app(GrafoService::class)->derivarLocal($user->id, '52998224725');

    $carro = collect($rede['nos'])->first(fn ($n) => ($n['bem']['tipo'] ?? null) === Bem::TIPO_VEICULO);
    expect($carro)->not->toBeNull()
        ->and($carro['bem']['placa'])->not->toBeNull();

    $dono = collect($rede['arestas'])->first(fn ($a) => $a['de'] === $carro['id'] && $a['para'] === 'pf_52998224725');
    expect($dono)->not->toBeNull()
        ->and($dono['vinculo'])->toBe(Bem::VINCULO_PROPRIETARIO);

    // Nada sai do dono para o carro: a consulta não partiu dele.
    expect(collect($rede['arestas'])->first(fn ($a) => $a['de'] === 'pf_52998224725' && $a['para'] === $carro['id']))->toBeNull();
});

it('o possuidor ve a placa como detentor', function () {
    $user = User::factory()->create();
    $alvo = placaDoDonoParticipante($user, '11144477735', 'ALVO');
    placaDoDonoBem($user, $alvo, ['placa' => 'ABC1D23', 'possuidor_documento' => '52998224725', 'possuidor_nome' => 'MARIA P']);

    $rede = app(GrafoService::class)->derivarLocal($user->id, '52998224725');

    $carro = collect($rede['nos'])->first(fn ($n) => ($n['bem']['tipo'] ?? null) === Bem::TIPO_VEICULO);
    expect($carro)->not->toBeNull();
    $aresta = collect($rede['arestas'])->first(fn ($a) => $a['de'] === $carro['id'] && $a['para'] === 'pf_52998224725');
    expect($aresta['vinculo'] ?? null)->toBe(Bem::VINCULO_DETENTOR);
});

it('placa de outra conta nao aparece no canvas do dono', function () {
    $outro = User::factory()->create();
    $alvo = placaDoDonoParticipante($outro, '11144477735', 'ALVO');
    placaDoDonoBem($outro, $alvo, ['placa' => 'ABC1D23', 'proprietario_documento' => '52998224725']);

    $user = User::factory()->create();
    placaDoDonoParticipante($user, '52998224725', 'MARIA');

    $rede = app(GrafoService::class)->derivarLocal($user->id, '52998224725');

    expect(collect($rede['nos'])->first(fn ($n) => ($n['bem']['tipo'] ?? null) === Bem::TIPO_VEICULO))->toBeNull();
});
