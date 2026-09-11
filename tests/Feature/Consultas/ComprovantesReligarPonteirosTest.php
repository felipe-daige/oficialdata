<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

// Nome próprio de propósito: helper de teste é função GLOBAL, e `loteComResultado` já existe no
// `ConsultaLoteResultadoEmFocoTest` — duas declarações iguais derrubam a suíte INTEIRA no boot.
function resultadoComComprovante(User $user, array $dados): ConsultaResultado
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => $dados,
    ]);
}

beforeEach(function () {
    Storage::fake('local');
});

it('devolve o ponteiro gravado na chave errada', function () {
    $user = User::factory()->create();
    $path = "comprovantes/{$user->id}/2026/09/CND Federal 15820606817__01M1R488A3V8A020F3HB8GBDKH.pdf";
    Storage::disk('local')->put($path, '%PDF-1.7');

    $res = resultadoComComprovante($user, ['cnd_federal' => [
        'status' => 'Negativa',
        'path' => $path,
        'arquivado_em' => '2026-09-05T06:31:48+00:00',
        'comprovante' => 'https://infosimples.example/expira-em-7-dias.pdf',
    ]]);

    $this->artisan('comprovantes:religar-ponteiros', ['--user' => $user->id, '--aplicar' => true])
        ->assertSuccessful();

    $bloco = ConsultaResultado::find($res->id)->resultado_dados['cnd_federal'];
    expect($bloco['comprovante_arquivo'])->toBe($path)
        ->and($bloco['comprovante_arquivado_em'])->toBe('2026-09-05T06:31:48+00:00')
        ->and($bloco)->not->toHaveKey('path');
});

it('devolve o ponteiro quando só sobrou a URL da central', function () {
    $user = User::factory()->create();
    $path = "comprovantes/{$user->id}/2026/08/Certidao Tjsp Civel 63112970000107__01M18ESDW3JSHEBWTT6HP447ZQ.pdf";
    Storage::disk('local')->put($path, '%PDF-1.7');
    $id = rtrim(strtr(base64_encode($path), '+/', '-_'), '=');

    $res = resultadoComComprovante($user, ['certidao_tjsp_civel' => [
        'status' => 'Negativa',
        'comprovante' => route('app.arquivos.download', ['arquivo' => $id]),
    ]]);

    $this->artisan('comprovantes:religar-ponteiros', ['--user' => $user->id, '--aplicar' => true])
        ->assertSuccessful();

    expect(ConsultaResultado::find($res->id)->resultado_dados['certidao_tjsp_civel']['comprovante_arquivo'])->toBe($path);
});

it('religa o jogo da passada anterior como versão anterior', function () {
    $user = User::factory()->create();
    $base = "comprovantes/{$user->id}/2026/09/";
    foreach (['Tjsp A__01AAAAAAAAAAAAAAAAAAAAAAAA.pdf', 'Tjsp A__01BBBBBBBBBBBBBBBBBBBBBBBB.pdf',
        'Tjsp A pagina 1__01AAAAAAAAAAAAAAAAAAAAAAAA.html', 'Tjsp A pagina 1__01BBBBBBBBBBBBBBBBBBBBBBBB.html'] as $nome) {
        Storage::disk('local')->put($base.$nome, 'x');
    }

    $res = resultadoComComprovante($user, ['tjsp_esaj_primeiro_grau' => [
        'status' => 'Negativa',
        'comprovante_arquivo' => $base.'Tjsp A__01BBBBBBBBBBBBBBBBBBBBBBBB.pdf',
        'origem_paginas' => [['arquivo' => $base.'Tjsp A pagina 1__01BBBBBBBBBBBBBBBBBBBBBBBB.html']],
    ]]);

    $this->artisan('comprovantes:religar-ponteiros', ['--user' => $user->id, '--aplicar' => true])
        ->assertSuccessful();

    $anteriores = ConsultaResultado::find($res->id)->resultado_dados['tjsp_esaj_primeiro_grau']['comprovantes_anteriores'];
    expect($anteriores)->toContain($base.'Tjsp A__01AAAAAAAAAAAAAAAAAAAAAAAA.pdf')
        ->and($anteriores)->toContain($base.'Tjsp A pagina 1__01AAAAAAAAAAAAAAAAAAAAAAAA.html')
        ->and($anteriores)->not->toContain($base.'Tjsp A__01BBBBBBBBBBBBBBBBBBBBBBBB.pdf');
});

it('não chuta a consulta de origem quando o rótulo casa com dois blocos', function () {
    $user = User::factory()->create();
    $base = "comprovantes/{$user->id}/2026/09/";
    foreach (['Tjsp A__01AAAAAAAAAAAAAAAAAAAAAAAA.pdf', 'Tjsp A__01BBBBBBBBBBBBBBBBBBBBBBBB.pdf',
        'Tjsp A__01CCCCCCCCCCCCCCCCCCCCCCCC.pdf'] as $nome) {
        Storage::disk('local')->put($base.$nome, 'x');
    }

    $um = resultadoComComprovante($user, ['tjsp_esaj_primeiro_grau' => ['status' => 'Negativa',
        'comprovante_arquivo' => $base.'Tjsp A__01BBBBBBBBBBBBBBBBBBBBBBBB.pdf']]);
    $dois = resultadoComComprovante($user, ['tjsp_esaj_primeiro_grau' => ['status' => 'Negativa',
        'comprovante_arquivo' => $base.'Tjsp A__01CCCCCCCCCCCCCCCCCCCCCCCC.pdf']]);

    $this->artisan('comprovantes:religar-ponteiros', ['--user' => $user->id, '--aplicar' => true])
        ->assertSuccessful();

    foreach ([$um, $dois] as $res) {
        expect(ConsultaResultado::find($res->id)->resultado_dados['tjsp_esaj_primeiro_grau'])
            ->not->toHaveKey('comprovantes_anteriores');
    }
});

it('o ensaio não grava nada', function () {
    $user = User::factory()->create();
    $path = "comprovantes/{$user->id}/2026/09/CND Federal 15820606817__01M1R488A3V8A020F3HB8GBDKH.pdf";
    Storage::disk('local')->put($path, '%PDF-1.7');

    $res = resultadoComComprovante($user, ['cnd_federal' => ['status' => 'Negativa', 'path' => $path]]);

    $this->artisan('comprovantes:religar-ponteiros', ['--user' => $user->id])->assertSuccessful();

    $bloco = ConsultaResultado::find($res->id)->resultado_dados['cnd_federal'];
    expect($bloco)->not->toHaveKey('comprovante_arquivo')->and($bloco['path'])->toBe($path);
});
