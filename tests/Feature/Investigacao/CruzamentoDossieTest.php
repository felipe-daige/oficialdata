<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Investigacao\DossieDoNo;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function alvoComDuasFontesMesmoEndereco(): string
{
    $user = User::factory()->create();
    $documento = '12345678901';

    $cliente = Cliente::create([
        'user_id' => $user->id,
        'documento' => $documento,
        'nome' => 'Marcos Almeida',
    ]);

    $lote = ConsultaLote::create(['user_id' => $user->id, 'total_participantes' => 1]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'alvo_tipo' => 'cliente',
        'alvo_documento' => $documento,
        'tipo' => 'investigativa_cpf',
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(),
        'resultado_dados' => [
            'investigativa_cpf' => [
                'enderecos' => ['Rua Exemplo, 120 - Vitória/ES · CEP 29000-000'],
            ],
            'cadastro_quod' => [
                'registros' => [['tipo' => 'Endereço', 'contato' => 'Rua Exemplo, 120 · CEP 29000-000']],
            ],
        ],
    ]);

    return $documento;
}

it('inclui o cruzamento com corroboração no paraDocumento', function () {
    $documento = alvoComDuasFontesMesmoEndereco();
    $userId = User::first()->id;

    $dados = app(DossieDoNo::class)->paraDocumento($userId, $documento);

    expect($dados)->toHaveKey('cruzamento');
    $enderecos = array_values(array_filter($dados['cruzamento']['multi'], fn ($i) => $i['tipo'] === 'endereco'));
    expect($enderecos)->toHaveCount(1);
    expect($enderecos[0]['ocorrencias'])->toBe(2);
    expect($enderecos[0]['fontes'])->toContain('investigativa_cpf', 'cadastro_quod');
});

it('devolve cruzamento vazio quando o alvo não tem resultados', function () {
    $user = User::factory()->create();

    $dados = app(DossieDoNo::class)->paraDocumento($user->id, '98765432100');

    expect($dados['cruzamento'])->toBe(['multi' => [], 'identidade' => []]);
});
