<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Arquivos\ArquivoUsuarioService;
use App\Services\Consultas\ResultadoDetalhePresenter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * 🔴 O BCB só diz SE existem valores. Valor, banco e tipo ficam no SVR logado, que só o próprio
 * titular abre (gov.br prata/ouro + duas etapas; o manual do BCB veda terceiros). O caminho é o
 * titular salvar a tela e o usuário anexá-la ao resultado — lote 628, o primeiro positivo da base.
 */
beforeEach(function () {
    Storage::fake('local');
});

function resultadoBcb(User $user, bool $possui = true, string $tipoPessoa = 'PF'): ConsultaResultado
{
    $documento = $tipoPessoa === 'PF' ? '52998224725' : '19131243000197';

    $participante = Participante::firstOrCreate(
        ['user_id' => $user->id, 'documento' => $documento],
        ['cliente_id' => donoTeste($user->id), 'razao_social' => 'MARIA APARECIDA TESTE'],
    );

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => ['bcb_valores_receber'],
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 1.00, 'tab_id' => 't',
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => [
            '_alvo_contexto' => [
                'documento' => $documento, 'tipo_pessoa' => $tipoPessoa, 'nome' => 'Maria Aparecida Teste',
            ],
            'bcb_valores_receber' => [
                'status' => $possui ? 'Positiva' : 'Negativa',
                'possui_valores_receber' => $possui,
                'nada_consta' => ! $possui,
            ],
        ],
    ]);
}

function blocoBcbDe(ConsultaResultado $resultado): ?array
{
    return collect((new ResultadoDetalhePresenter)->blocos($resultado->fresh()))
        ->firstWhere('chave', 'bcb_valores_receber');
}

it('o card positivo ensina o caminho e traz a mensagem pronta para o titular', function () {
    $user = User::factory()->create();
    $resultado = resultadoBcb($user);

    $svr = blocoBcbDe($resultado)['svr'] ?? null;

    expect($svr)->not->toBeNull()
        ->and($svr['mensagem_cliente'])->toContain('Olá, Maria!')
        ->and($svr['mensagem_cliente'])->toContain('valoresareceber.bcb.gov.br')
        ->and($svr['mensagem_cliente'])->toContain('Meus valores a receber')
        // O BCB avisa que não pede senha nem manda link: a mensagem não pode parecer golpe.
        ->and($svr['mensagem_cliente'])->toContain('não precisa me passar senha')
        ->and($svr['upload_url'])->toBe(route('app.consulta.svr-tela.enviar', $resultado->id))
        ->and($svr['telas'])->toBe([]);
});

it('para CNPJ a mensagem pede o gov.br com a empresa vinculada', function () {
    $user = User::factory()->create();
    $svr = blocoBcbDe(resultadoBcb($user, true, 'PJ'))['svr'];

    expect($svr['mensagem_cliente'])->toContain('CNPJ vinculado')
        ->and($svr['mensagem_cliente'])->not->toContain('Olá, Maria!');
});

it('sem valores o card não oferece o caminho do SVR', function () {
    $user = User::factory()->create();

    expect(blocoBcbDe(resultadoBcb($user, false)))->not->toHaveKey('svr');
});

it('o dono anexa a tela do SVR e ela aparece no card', function () {
    $user = User::factory()->create();
    $resultado = resultadoBcb($user);

    $this->actingAs($user)
        ->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
            'arquivo' => UploadedFile::fake()->create('svr.pdf', 120, 'application/pdf'),
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('success', true);

    $telas = $resultado->fresh()->resultado_dados['bcb_valores_receber']['svr_telas'];

    expect($telas)->toHaveCount(1)
        ->and($telas[0]['arquivo'])->toStartWith("arquivos/{$user->id}/")
        ->and($telas[0]['nome_original'])->toBe('svr.pdf')
        ->and($telas[0]['enviado_por'])->toBe($user->id);

    Storage::disk('local')->assertExists($telas[0]['arquivo']);

    $card = blocoBcbDe($resultado)['svr']['telas'];

    expect($card)->toHaveCount(1)
        ->and($card[0]['url'])->toBe(route('app.consulta.svr-tela.baixar', [$resultado->id, 0]))
        ->and($card[0]['disponivel'])->toBeTrue();

    $this->actingAs($user)
        ->get(route('app.consulta.svr-tela.baixar', [$resultado->id, 0]))
        ->assertOk();
});

it('outra conta não anexa nem baixa a tela', function () {
    $dono = User::factory()->create();
    $intruso = User::factory()->create();
    $resultado = resultadoBcb($dono);

    $this->actingAs($dono)->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
        'arquivo' => UploadedFile::fake()->create('svr.pdf', 50, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertOk();

    $this->actingAs($intruso)->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
        'arquivo' => UploadedFile::fake()->create('svr.pdf', 50, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertNotFound();

    $this->actingAs($intruso)
        ->get(route('app.consulta.svr-tela.baixar', [$resultado->id, 0]))
        ->assertNotFound();
});

it('recusa anexo em resultado sem valores, formato fora da lista e a sexta tela', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('app.consulta.svr-tela.enviar', resultadoBcb($user, false)->id), [
        'arquivo' => UploadedFile::fake()->create('svr.pdf', 50, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    $resultado = resultadoBcb($user);

    $this->actingAs($user)->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
        'arquivo' => UploadedFile::fake()->create('svr.exe', 50, 'application/octet-stream'),
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    foreach (range(1, 5) as $i) {
        $this->actingAs($user)->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
            'arquivo' => UploadedFile::fake()->image("tela-{$i}.png"),
        ], ['Accept' => 'application/json'])->assertOk();
    }

    $this->actingAs($user)->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
        'arquivo' => UploadedFile::fake()->image('tela-6.png'),
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    expect($resultado->fresh()->resultado_dados['bcb_valores_receber']['svr_telas'])->toHaveCount(5);
});

it('a tela conta na cota de Meus Arquivos e é recusada quando não cabe', function () {
    $user = User::factory()->create();
    $resultado = resultadoBcb($user);

    $arquivos = Mockery::mock(ArquivoUsuarioService::class, [app(\App\Services\Entitlements\EntitlementService::class)])
        ->makePartial();
    $arquivos->shouldReceive('quotaBytes')->andReturn(1024);
    app()->instance(ArquivoUsuarioService::class, $arquivos);

    $this->actingAs($user)->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
        'arquivo' => UploadedFile::fake()->create('svr.pdf', 200, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    expect($resultado->fresh()->resultado_dados['bcb_valores_receber'])->not->toHaveKey('svr_telas');
});

it('tela apagada em Meus Arquivos deixa de ser oferecida como disponível', function () {
    $user = User::factory()->create();
    $resultado = resultadoBcb($user);

    $this->actingAs($user)->post(route('app.consulta.svr-tela.enviar', $resultado->id), [
        'arquivo' => UploadedFile::fake()->create('svr.pdf', 50, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertOk();

    Storage::disk('local')->delete($resultado->fresh()->resultado_dados['bcb_valores_receber']['svr_telas'][0]['arquivo']);

    expect(blocoBcbDe($resultado)['svr']['telas'][0]['disponivel'])->toBeFalse();

    $this->actingAs($user)
        ->get(route('app.consulta.svr-tela.baixar', [$resultado->id, 0]))
        ->assertNotFound();
});
