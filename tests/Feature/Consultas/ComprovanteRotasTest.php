<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function resultadoParaPrevia(User $user, string $path, array $extra = []): ConsultaResultado
{
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'previa-'.uniqid()]);

    return ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['cnd_federal' => ['comprovante_arquivo' => $path] + $extra]]);
}

beforeEach(function () {
    Storage::fake('local');
});

it('prévia rasteriza só a primeira página e exige o dono em cada acesso', function () {
    $dono = User::factory()->create();
    $path = "comprovantes/{$dono->id}/previa.pdf";
    $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<html><body style="margin:0"><div style="height:900px;background:#ef2222">Primeira página</div><div style="page-break-before:always;height:900px;background:#2222ef">Segunda página</div></body></html>')->output();
    Storage::disk('local')->put($path, $pdf);
    $resultado = resultadoParaPrevia($dono, $path);
    $url = route('app.consulta.comprovante', [$resultado, 'cnd_federal']).'?miniatura=1';
    $response = $this->actingAs($dono)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $bytes = $response->getContent();
    $imagem = imagecreatefromstring($bytes);
    $pixel = imagecolorsforindex($imagem, imagecolorat($imagem, (int) (imagesx($imagem) / 2), (int) (imagesy($imagem) / 2)));
    expect(max(imagesx($imagem), imagesy($imagem)))->toBeLessThanOrEqual(640)
        ->and(strlen($bytes))->toBeLessThan(200000)
        ->and($pixel['red'])->toBeGreaterThan($pixel['blue'])
        ->and($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-store');
    imagedestroy($imagem);
    $this->actingAs($dono)->get($url)->assertOk();
    expect(Storage::disk('local')->get($path))->toBe($pdf);
    $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
    Storage::disk('local')->delete($path);
    $this->actingAs($dono)->get($url)->assertNotFound();
});

it('prévia nunca redireciona para a origem nem mostra arquivo de outra conta ou excluído', function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    $user = User::factory()->create();
    foreach (['comprovantes/999999/outro.pdf', "comprovantes/{$user->id}/../outro.pdf", "comprovantes/{$user->id}/ausente.pdf"] as $path) {
        $resultado = resultadoParaPrevia($user, $path, ['comprovante' => 'https://origem.example/documento.pdf']);
        $this->actingAs($user)->get(route('app.consulta.comprovante', [$resultado, 'cnd_federal']).'?miniatura=1')->assertNotFound();
    }
    $path = "comprovantes/{$user->id}/excluido.pdf";
    Storage::disk('local')->put($path, '%PDF');
    $resultado = resultadoParaPrevia($user, $path, ['comprovante_excluido_em' => now()->toIso8601String()]);
    $this->actingAs($user)->get(route('app.consulta.comprovante', [$resultado, 'cnd_federal']).'?miniatura=1')->assertNotFound();
    \Illuminate\Support\Facades\Http::assertNothingSent();
});

it('comprovante nosso (sintético) também tem prévia — é o papel que o botão abre', function () {
    $user = User::factory()->create();
    $path = "comprovantes/{$user->id}/sem-emissao.pdf";
    Storage::disk('local')->put($path, \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<html><body>Sem emissão</body></html>')->output());
    $resultado = resultadoParaPrevia($user, $path, ['comprovante_sintetico' => true]);

    $this->actingAs($user)->get(route('app.consulta.comprovante', [$resultado, 'cnd_federal']).'?miniatura=1')
        ->assertOk()->assertHeader('Content-Type', 'image/jpeg');
});

it('prévia aceita HTML arquivado sem recursos remotos e degrada para arquivo inválido', function () {
    $user = User::factory()->create();
    $path = "comprovantes/{$user->id}/origem.html";
    Storage::disk('local')->put($path, '<html><body>Certidão de exemplo<img src="https://origem.example/imagem.png"><script>alert(1)</script></body></html>');
    $resultado = resultadoParaPrevia($user, $path);
    $url = route('app.consulta.comprovante', [$resultado, 'cnd_federal']).'?miniatura=1';
    $this->actingAs($user)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    Storage::disk('local')->put($path, 'arquivo inválido');
    $this->actingAs($user)->get($url)->assertNotFound();
});

it('dono baixa comprovante de certidão e não-dono recebe 404', function () {
    $dono = User::factory()->create();
    $intruso = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $dono->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 2,
        'tab_id' => 'tab-rota',
    ]);
    $path = "comprovantes/{$dono->id}/2026/07/teste.pdf";
    Storage::disk('local')->put($path, '%PDF');
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'cnd_federal' => [
                'comprovante' => 'https://origem.example/cnd.pdf',
                'comprovante_arquivo' => $path,
            ],
        ],
    ]);
    $url = route('app.consulta.comprovante', [$resultado, 'cnd_federal']);

    $this->actingAs($dono)->get($url)
        ->assertOk()
        ->assertDownload('comprovante-cnd_federal.pdf');
    $this->actingAs($intruso)->get($url)->assertNotFound();
});

it('?preview=1 serve o comprovante local inline para o modal (PDF e HTML sandboxado)', function () {
    $dono = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $dono->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 2,
        'tab_id' => 'tab-preview',
    ]);
    $pdfPath = "comprovantes/{$dono->id}/2026/07/cnd.pdf";
    $htmlPath = "comprovantes/{$dono->id}/2026/07/sintegra.html";
    Storage::disk('local')->put($pdfPath, '%PDF');
    Storage::disk('local')->put($htmlPath, '<html>ok</html>');
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'cnd_federal' => ['comprovante_arquivo' => $pdfPath],
            'sintegra' => ['comprovante_arquivo' => $htmlPath],
        ],
    ]);

    // PDF inline: Content-Type de visualização, sem attachment.
    $pdf = $this->actingAs($dono)
        ->get(route('app.consulta.comprovante', [$resultado, 'cnd_federal']).'?preview=1');
    $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect((string) $pdf->headers->get('Content-Disposition'))->toStartWith('inline');

    // HTML de terceiro: inline + CSP sandbox (sem script/cookies/same-origin).
    $html = $this->actingAs($dono)
        ->get(route('app.consulta.comprovante', [$resultado, 'sintegra']).'?preview=1');
    $html->assertOk()->assertHeader('Content-Security-Policy', 'sandbox');
    expect((string) $html->headers->get('Content-Disposition'))->toStartWith('inline');

    // 🔴 O preview responde por FAIXA (`Range`), e não como stream. O visualizador de PDF do
    // iOS pede o arquivo em pedaços; com `StreamedResponse` (sempre 200, sem `Accept-Ranges`)
    // o comprovante abria EM BRANCO no iPhone. `206` + `Accept-Ranges` é o contrato do fix.
    $pdf->assertHeader('Accept-Ranges', 'bytes');
    $this->actingAs($dono)
        ->get(
            route('app.consulta.comprovante', [$resultado, 'cnd_federal']).'?preview=1',
            ['Range' => 'bytes=0-1'],
        )
        ->assertStatus(206)
        ->assertHeader('Content-Range', 'bytes 0-1/4');

    // Sem o parâmetro, o contrato de download permanece.
    $this->actingAs($dono)
        ->get(route('app.consulta.comprovante', [$resultado, 'cnd_federal']))
        ->assertOk()
        ->assertDownload('comprovante-cnd_federal.pdf');
});

it('arquivo local ausente redireciona para a URL original da certidão', function () {
    $dono = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $dono->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 2,
        'tab_id' => 'tab-fallback',
    ]);
    $original = 'https://origem.example/cnd.pdf';
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'cnd_federal' => [
                'comprovante' => $original,
                'comprovante_arquivo' => "comprovantes/{$dono->id}/ausente.pdf",
            ],
        ],
    ]);

    $this->actingAs($dono)
        ->get(route('app.consulta.comprovante', [$resultado, 'cnd_federal']))
        ->assertRedirect($original);
});

it('baixa a composição da conta e mantém o original acessível se a composição for excluída', function () {
    $dono = User::factory()->create();
    $original = "comprovantes/{$dono->id}/2026/12/original.pdf";
    $comAnexo = "comprovantes/{$dono->id}/2026/12/consulta.pdf";
    Storage::disk('local')->put($original, '%PDF-1.4 original');
    Storage::disk('local')->put($comAnexo, '%PDF-1.4 consulta com anexo');
    $resultado = resultadoParaPrevia($dono, $original, ['comprovante_consulta_arquivo' => $comAnexo]);
    $url = route('app.consulta.comprovante', [$resultado, 'cnd_federal']);
    $this->mock(\App\Support\Pdf\Comprovante::class)->shouldNotReceive('gerar');
    expect($this->actingAs($dono)->get($url)->assertOk()->streamedContent())->toBe('%PDF-1.4 consulta com anexo');

    $central = app(\App\Services\Arquivos\ArquivoUsuarioService::class);
    $item = $central->listar($dono)->keyBy('path')[$comAnexo];
    expect($item['origem_lote_id'])->toBe($resultado->consulta_lote_id);
    expect($central->excluir($dono, $item['id'], $dono))->toBeTrue();
    expect($resultado->fresh()->resultado_dados['cnd_federal'])->not->toHaveKey('comprovante_consulta_arquivo');
    expect($this->actingAs($dono)->get($url)->assertOk()->streamedContent())->toBe('%PDF-1.4 original');
});

it('ignora o caminho da composição de outra conta', function () {
    $user = User::factory()->create();
    $original = "comprovantes/{$user->id}/original.pdf";
    $outra = 'comprovantes/999999/consulta.pdf';
    Storage::disk('local')->put($original, '%PDF-da-conta');
    Storage::disk('local')->put($outra, '%PDF-de-outro');
    $resultado = resultadoParaPrevia($user, $original, ['comprovante_consulta_arquivo' => $outra]);
    $download = $this->actingAs($user)->get(route('app.consulta.comprovante', [$resultado, 'cnd_federal']));
    expect($download->assertOk()->streamedContent())->toBe('%PDF-da-conta');
});
