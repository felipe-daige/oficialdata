<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

function exportPlano(): MonitoramentoPlano
{
    return MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail();
}

function exportLote(User $user, array $overrides = []): ConsultaLote
{
    return ConsultaLote::create(array_merge([
        'user_id' => $user->id,
        'plano_id' => exportPlano()->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-export-'.uniqid(),
        'processado_em' => now(),
    ], $overrides));
}

function exportResultadoParticipante(ConsultaLote $lote, User $user, string $documento = '12345678000199'): void
{
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => $documento,
        'razao_social' => 'Fornecedor Export',
        'uf' => 'SP',
        'crt' => '3',
    ]);

    $lote->participantes()->attach([$participante->id]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['situacao_cadastral' => 'ATIVA'],
        'consultado_em' => now(),
    ]);
}

it('baixa PDF de lote com resultados', function () {
    $user = User::factory()->create();
    $lote = exportLote($user);
    exportResultadoParticipante($lote, $user);

    $resp = actingAs($user)->get("/app/consulta/lote/{$lote->id}/baixar?formato=pdf");

    $resp->assertOk();
    expect($resp->headers->get('content-type'))->toContain('application/pdf');
    expect($resp->headers->get('content-disposition'))->toContain('attachment');
});

it('com a senha marcada, o PDF do lote abre só com o documento da empresa própria', function () {
    $user = User::factory()->create();
    $lote = exportLote($user);
    exportResultadoParticipante($lote, $user); // a empresa própria nasce com 00000000000191
    $arquivo = tempnam(sys_get_temp_dir(), 'lote-senha');

    try {
        file_put_contents($arquivo, actingAs($user)->get("/app/consulta/lote/{$lote->id}/baixar?formato=pdf&senha=1")->assertOk()->getContent());
        expect((new Symfony\Component\Process\Process(['pdfinfo', $arquivo]))->run())->not->toBe(0);
        expect((new Symfony\Component\Process\Process(['pdfinfo', '-upw', '00000000000191', $arquivo]))->mustRun()->getOutput())
            ->toMatch('/^Encrypted:\s+yes/m');

        file_put_contents($arquivo, actingAs($user)->get("/app/consulta/lote/{$lote->id}/baixar?formato=pdf")->assertOk()->getContent());
        expect((new Symfony\Component\Process\Process(['pdfinfo', $arquivo]))->mustRun()->getOutput())->toMatch('/^Encrypted:\s+no/m');
    } finally {
        @unlink($arquivo);
    }
});

it('lote grande vai para a fila com aviso, não agenda de novo enquanto monta e entrega o arquivo pronto', function () {
    \Illuminate\Support\Facades\Bus::fake();
    \Illuminate\Support\Facades\Storage::fake('local');
    $user = User::factory()->create();
    donoTeste($user->id); // empresa própria com documento: a senha existe
    $lote = exportLote($user);
    foreach (range(1, 11) as $i) {
        ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_SUCESSO,
            'alvo_documento' => sprintf('%08d000191', $i), 'resultado_dados' => ['razao_social' => "EMPRESA {$i}"], 'consultado_em' => now()]);
    }
    $url = "/app/consulta/lote/{$lote->id}/baixar?formato=pdf";

    actingAs($user)->get($url)->assertStatus(202)->assertSee('data-aviso-download', false)->assertSee('Meus Arquivos');
    \Illuminate\Support\Facades\Bus::assertChained([\Illuminate\Queue\CallQueuedClosure::class, \Illuminate\Queue\CallQueuedClosure::class]);
    expect($lote->fresh()->resultado_resumo['relatorio']['status'])->toBe('gerando');

    actingAs($user)->get($url)->assertStatus(202);
    \Illuminate\Support\Facades\Bus::assertDispatchedTimes(\Illuminate\Queue\CallQueuedClosure::class, 1);

    \Illuminate\Support\Facades\Storage::disk('local')->put($caminho = "arquivos/{$user->id}/resultado-lote-{$lote->id}.zip", 'PK');
    $lote->update(['resultado_resumo' => ['relatorio' => ['status' => 'pronto', 'caminho' => $caminho, 'versao' => \App\Support\Pdf\Resultado::versao($lote)]]]);
    expect(actingAs($user)->get($url)->assertOk()->headers->get('content-disposition'))->toContain('resultado-lote-');

    // O arquivo pronto sem senha não serve a quem pediu com senha: monta outro.
    actingAs($user)->get($url.'&senha=1')->assertStatus(202);
    \Illuminate\Support\Facades\Bus::assertDispatchedTimes(\Illuminate\Queue\CallQueuedClosure::class, 2);
});

it('nao retorna pagina de erro ao baixar lote finalizado sem resultados', function () {
    $user = User::factory()->create();
    $lote = exportLote($user); // finalizado, zero resultados

    actingAs($user)
        ->get("/app/consulta/lote/{$lote->id}/baixar?formato=pdf")
        ->assertRedirect('/app/consulta/historico');
});

it('exporta resultado de escopo CLIENTE (participante nulo) sem corromper o arquivo', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'documento' => '97551165000193',
        'razao_social' => 'Cliente Export Ltda',
        'uf' => 'MS',
    ]);

    $lote = exportLote($user);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => null,
        'cliente_id' => $cliente->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'razao_social' => 'Cliente Export Ltda',
        ],
        'consultado_em' => now(),
    ]);

    $resp = actingAs($user)->get("/app/consulta/lote/{$lote->id}/baixar?formato=pdf");

    $resp->assertOk();
    expect($resp->headers->get('content-type'))->toContain('application/pdf');
});

it('historico oferece so PDF para lote com resultados', function () {
    $user = User::factory()->create();
    $lote = exportLote($user);
    exportResultadoParticipante($lote, $user);

    actingAs($user)
        ->get('/app/consulta/historico')
        ->assertOk()
        ->assertSee("/app/consulta/lote/{$lote->id}/baixar?formato=pdf", false)
        ->assertDontSee("/app/consulta/lote/{$lote->id}/baixar?formato=csv", false)
        ->assertDontSee("/app/consulta/lote/{$lote->id}/baixar?formato=xlsx", false);
});

it('historico nao mostra link de exportacao para lote finalizado sem resultados', function () {
    $user = User::factory()->create();
    $lote = exportLote($user); // sem resultados

    actingAs($user)
        ->get('/app/consulta/historico')
        ->assertOk()
        ->assertDontSee("/app/consulta/lote/{$lote->id}/baixar?formato=pdf", false);
});

it('modal de exportacao da tela do lote oferece so PDF', function () {
    $lote = exportLote(User::factory()->create());
    exportResultadoParticipante($lote, $lote->user);

    $this->actingAs($lote->user)
        ->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertSee('Gerar relatório')
        ->assertDontSee('export-preset-lote', false)
        ->assertSee('formato=pdf', false)
        ->assertDontSee('formato=xlsx', false)
        ->assertDontSee('formato=csv', false);
});
