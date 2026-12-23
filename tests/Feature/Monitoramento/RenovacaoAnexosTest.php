<?php

use App\Models\Alerta;
use App\Models\User;
use App\Notifications\MonitoramentoDigestNotification;
use App\Support\Monitoramento\AnexosCertidoes;
use App\Support\Reports\AnexosPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    Notification::fake();
});

function ranAlerta(User $user, string $evento = 'apontamento_novo', string $status = 'Positiva', string $arquivo = 'positiva.pdf'): Alerta
{
    $path = "comprovantes/{$user->id}/2026/10/{$arquivo}";
    Storage::disk('local')->put($path, Pdf::loadHTML('<h1>Certidao da fonte</h1><p>'.$arquivo.'</p>')->output());

    return (new Alerta)->forceFill([
        'id' => random_int(1, 100000), 'user_id' => $user->id, 'tipo' => 'certidao_renovada',
        'titulo' => 'CNDT de ACME', 'descricao' => 'Resultado atualizado.', 'severidade' => 'alta',
        'detalhes' => ['evento' => $evento, 'certidao_status' => $status, 'arquivo_path' => $path,
            'certidao_nome' => 'CNDT', 'alvo_nome' => 'ACME LTDA', 'mensagem' => 'Resultado: '.$status.'.'],
    ]);
}

it('anexa o PDF exato da fonte no email e no WhatsApp quando há apontamento', function (string $evento) {
    $u = User::factory()->create();
    $a = ranAlerta($u, $evento);
    $n = new MonitoramentoDigestNotification([$a]);
    $mail = $n->toMail($u);
    $whats = $n->toWhatsapp($u);
    expect($mail->rawAttachments)->toHaveCount(1)
        ->and($mail->rawAttachments[0]['data'])->toBe(Storage::disk('local')->get($a->detalhes['arquivo_path']))
        ->and($whats->arquivoPath)->toBe($a->detalhes['arquivo_path'])
        ->and($whats->nomeArquivo)->toEndWith('.pdf')
        ->and($whats->texto)->toContain('Comprovante da fonte em anexo.');
})->with(['emitida', 'apontamento_novo', 'apontamento', 'renovada']);

it('regularização também envia o PDF, renovação negativa sem mudança não envia', function () {
    $u = User::factory()->create();
    $regularizou = new MonitoramentoDigestNotification([ranAlerta($u, 'regularizada', 'Negativa')]);
    expect($regularizou->toMail($u)->rawAttachments)->toHaveCount(1);
    $normal = new MonitoramentoDigestNotification([ranAlerta($u, 'renovada', 'Negativa')]);
    expect($normal->toMail($u)->rawAttachments)->toHaveCount(0)
        ->and($normal->toWhatsapp($u)->arquivoPath)->toBeNull();
});

it('vários PDFs viram um pacote identificado e igual nos dois canais sem alterar os originais', function () {
    $u = User::factory()->create();
    $a = ranAlerta($u);
    $b = ranAlerta($u, 'regularizada', 'Negativa', 'regularizada.pdf');
    $original = Storage::disk('local')->get($a->detalhes['arquivo_path']);
    $n = new MonitoramentoDigestNotification([$a, $b]);
    $mail = $n->toMail($u);
    $whats = $n->toWhatsapp($u);
    expect($mail->rawAttachments)->toHaveCount(1)
        ->and($whats->arquivoPath)->not->toBeNull()
        ->and($mail->rawAttachments[0]['data'])->toBe(Storage::disk('local')->get($whats->arquivoPath))
        ->and(AnexosPdf::contar($mail->rawAttachments[0]['data']))->toBe(3)
        ->and(Storage::disk('local')->get($a->detalhes['arquivo_path']))->toBe($original)
        ->and($whats->texto)->toContain('2 comprovantes da fonte em um PDF anexo.');
    // A capa sai da base nova e o rodapé dela conta as páginas dos documentos anexados.
    $capa = (new Symfony\Component\Process\Process(['pdftotext', '-l', '1', '-raw', '-', '-']))
        ->setInput($mail->rawAttachments[0]['data'])->mustRun()->getOutput();
    expect($capa)->toContain('Comprovantes de Certidões', 'ACME LTDA', 'CNDT', 'Positiva', 'Negativa', 'Página 1 de 3');
});

it('não duplica um mesmo arquivo dentro do pacote', function () {
    $u = User::factory()->create();
    $a = ranAlerta($u);
    $n = new MonitoramentoDigestNotification([$a, $a]);
    expect($n->toWhatsapp($u)->arquivoPath)->toBe($a->detalhes['arquivo_path']);
});

it('arquivo removido, inválido, de outra conta ou caminho inseguro não derruba o aviso', function (string $caso) {
    $u = User::factory()->create();
    $a = ranAlerta($u);
    $d = $a->detalhes;
    match ($caso) {
        'removido' => Storage::disk('local')->delete($d['arquivo_path']),
        'invalido' => Storage::disk('local')->put($d['arquivo_path'], 'nao e PDF'),
        'outra_conta' => $d['arquivo_path'] = 'comprovantes/999999/arquivo.pdf',
        'traversal' => $d['arquivo_path'] = "comprovantes/{$u->id}/../999999/arquivo.pdf",
    };
    $a->detalhes = $d;
    $n = new MonitoramentoDigestNotification([$a]);
    expect($n->toMail($u)->rawAttachments)->toHaveCount(0)
        ->and($n->toWhatsapp($u)->arquivoPath)->toBeNull()
        ->and($n->toWhatsapp($u)->texto)->not->toContain('em anexo');
})->with(['removido', 'invalido', 'outra_conta', 'traversal']);

it('não anexa documentos de alertas pertencentes a outro usuário', function () {
    $u = User::factory()->create();
    $outro = User::factory()->create();
    $n = new MonitoramentoDigestNotification([ranAlerta($outro)]);
    expect($n->toMail($u)->rawAttachments)->toHaveCount(0)
        ->and($n->toWhatsapp($u)->arquivoPath)->toBeNull();
});

it('pacote acima do teto degrada para links sem enviar arquivo parcial', function () {
    $u = User::factory()->create();
    $a = ranAlerta($u);
    $path = $a->detalhes['arquivo_path'];
    Storage::disk('local')->put($path, Storage::disk('local')->get($path).str_repeat(' ', AnexosCertidoes::MAX_BYTES));
    $n = new MonitoramentoDigestNotification([$a]);
    expect($n->toMail($u)->rawAttachments)->toHaveCount(0)
        ->and($n->toWhatsapp($u)->arquivoPath)->toBeNull();
});

it('snapshot do evento preserva o PDF mesmo depois de outra consulta atualizar a certidão', function () {
    config(['consultas.infosimples_ativo' => true, 'consultas.providers.infosimples.token' => 'teste']);
    $u = User::factory()->create();
    $clienteId = donoTeste($u->id);
    $p = \App\Models\Participante::create([
        'user_id' => $u->id, 'cliente_id' => $clienteId, 'documento' => '11222333000181', 'razao_social' => 'ACME',
    ]);
    $l = \App\Models\ConsultaLote::create([
        'user_id' => $u->id, 'status' => 'concluido', 'origem' => 'renovacao_certidao', 'total_participantes' => 1,
    ]);
    $pdf = ranAlerta($u)->detalhes['arquivo_path'];
    $c = app(\App\Services\Consultas\CertidaoRegistro::class)->registrar('cndt', [
        'status' => 'Positiva', 'comprovante_arquivo' => $pdf, 'data_validade' => now()->addMonths(6)->format('d/m/Y'),
    ], $u->id, 'participante', $p->id, $p->documento, $l->id);
    $a = Alerta::where('tipo', 'certidao_renovada')->sole();
    expect($a->detalhes['arquivo_path'])->toBe($pdf);
    $c->update(['arquivo_path' => "comprovantes/{$u->id}/outra.pdf", 'status' => 'Negativa']);
    $n = unserialize(serialize(new MonitoramentoDigestNotification([$a])));
    expect($n->toWhatsapp($u)->arquivoPath)->toBe($pdf);
});

it('WhatsApp envia o comprovante como documento com o resumo na legenda, sem imagem', function () {
    config(['services.evolution.base_url' => 'http://evolution-api:8080', 'services.evolution.instance' => 'teste', 'services.evolution.api_key' => 'teste']);
    $u = User::factory()->create(['telefone' => '67999710175']);
    $a = ranAlerta($u);
    Http::fake([
        '*/chat/whatsappNumbers/*' => Http::response([['exists' => true, 'jid' => '55679999710175@s.whatsapp.net']]),
        '*/message/sendMedia/*' => Http::response(['key' => ['remoteJid' => '55679999710175@s.whatsapp.net', 'id' => 'teste-anexo']]),
    ]);
    $aviso = (new MonitoramentoDigestNotification([$a]))->toWhatsapp($u);
    app(\App\Services\Whatsapp\AvisoWhatsappService::class)->enviar($u, '67999710175', $aviso);
    // 21/11/2026: com PDF, uma mensagem só (o documento com a legenda); a imagem não vai.
    Http::assertSent(fn ($r) => str_contains($r->url(), '/message/sendMedia/')
        && $r['mimetype'] === 'application/pdf'
        && base64_decode($r['media']) === Storage::disk('local')->get($a->detalhes['arquivo_path'])
        && str_contains($r['caption'], 'Novo apontamento'));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/message/sendMedia/') && $r['mediatype'] === 'image');
});

it('symlink com prefixo da conta não permite anexar documento de outra conta', function () {
    $u = User::factory()->create();
    $outro = User::factory()->create();
    $a = ranAlerta($u);
    $b = ranAlerta($outro);
    $disk = Storage::disk('local');
    $path = "comprovantes/{$u->id}/atalho.pdf";
    symlink($disk->path($b->detalhes['arquivo_path']), $disk->path($path));
    $a->detalhes = array_merge($a->detalhes, ['arquivo_path' => $path]);
    expect((new MonitoramentoDigestNotification([$a]))->toWhatsapp($u)->arquivoPath)->toBeNull();
});

it('falha ao montar o pacote mantém o resumo sem anunciar anexo', function () {
    $u = User::factory()->create();
    $a = ranAlerta($u);
    $b = ranAlerta($u, 'regularizada', 'Negativa', 'segunda.pdf');
    Illuminate\Support\Facades\View::composer('pdf.comprovante.pacote', fn () => throw new RuntimeException('Renderizador indisponível'));
    $n = new MonitoramentoDigestNotification([$a, $b]);
    expect($n->toMail($u)->rawAttachments)->toHaveCount(0)
        ->and($n->toWhatsapp($u)->arquivoPath)->toBeNull()
        ->and($n->toWhatsapp($u)->texto)->not->toContain('em anexo');
});
