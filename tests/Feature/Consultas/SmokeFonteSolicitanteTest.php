<?php

use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\InfoSimplesProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

/**
 * 🔴 O smoke tem de montar o alvo como o JOB monta. A CEAT exige `cpf_solicitante` — o CPF de QUEM
 * PEDE, que o `ProcessarConsultaJob` injeta a partir de `users.cpf` do dono da conta —, e o smoke
 * não tinha como recebê-lo: `aplicavelPara()` recusava o alvo e nenhum TRT podia ser medido pela
 * via oficial. Foi a trava encontrada em 2026-09-11, antes de medir os 19 TRTs que faltavam.
 *
 * Por `--user`, e não por `--cpf-solicitante=<cpf>`: CPF digitado na linha de comando fica no
 * histórico do shell e nos logs de processo. O id do usuário não é dado pessoal, e é a mesma fonte
 * de verdade que o job lê.
 */
function fakeInfoSimplesCapturando(): object
{
    $fake = new class implements ConsultaProvider
    {
        public array $chamadas = [];

        public function nome(): string
        {
            return 'infosimples';
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = ['slug' => $slug, 'params' => $params];

            return new RespostaProvider('sucesso', 200, [
                'code' => 200,
                'header' => ['billable' => true, 'price' => '0.24'],
                'data' => [['nada_consta' => true]],
            ], null, billable: true, price: 0.24);
        }
    };

    app()->instance(InfoSimplesProvider::class, $fake);

    return $fake;
}

it('--user injeta o CPF do solicitante a partir do dono, como o job faz', function () {
    config()->set('consultas.ceat.trts_indisponiveis', []);
    $fake = fakeInfoSimplesCapturando();
    $dono = User::factory()->create(['cpf' => '11144477735']);

    Artisan::call('consulta:smoke-fonte', [
        'fonte' => 'ceat_trt',
        '--cnpj' => '19131243000197',
        '--nome' => 'ACME LTDA',
        '--uf' => 'MS',
        '--user' => $dono->id,
        '--force' => true,
    ]);

    expect($fake->chamadas)->toHaveCount(1)
        ->and($fake->chamadas[0]['slug'])->toBe('tribunal/trt24/ceat')
        ->and($fake->chamadas[0]['params']['cpf_solicitante'])->toBe('11144477735');
});

it('sem --user a CEAT segue recusada ANTES da chamada — o smoke não compra um 606', function () {
    config()->set('consultas.ceat.trts_indisponiveis', []);
    $fake = fakeInfoSimplesCapturando();

    Artisan::call('consulta:smoke-fonte', [
        'fonte' => 'ceat_trt',
        '--cnpj' => '19131243000197',
        '--nome' => 'ACME LTDA',
        '--uf' => 'MS',
        '--force' => true,
    ]);

    expect($fake->chamadas)->toBe([])
        ->and(Artisan::output())->toContain('CPF do solicitante');
});

it('--user também injeta o NOME do solicitante — o TRT18 exige nome_requerente', function () {
    config()->set('consultas.ceat.trts_indisponiveis', []);
    $fake = fakeInfoSimplesCapturando();
    $dono = User::factory()->create(['cpf' => '11144477735', 'name' => 'Fulano', 'sobrenome' => 'de Tal']);

    Artisan::call('consulta:smoke-fonte', [
        'fonte' => 'ceat_trt',
        '--cnpj' => '19131243000197',
        '--nome' => 'ACME LTDA',
        '--uf' => 'GO',
        '--user' => $dono->id,
        '--force' => true,
    ]);

    expect($fake->chamadas)->toHaveCount(1)
        ->and($fake->chamadas[0]['slug'])->toBe('tribunal/trt18/ceat')
        ->and($fake->chamadas[0]['params']['cpf_requerente'])->toBe('11144477735')
        ->and($fake->chamadas[0]['params']['nome_requerente'])->toBe('Fulano de Tal');
});
