<?php

// tests/Feature/Whatsapp/AvisoWhatsappTest.php
//
// Aviso de certidão pronta no WhatsApp do cliente, em paralelo ao e-mail (2026-10-08, lote 888).
use App\Jobs\EnviarAvisoWhatsappJob;
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use App\Notifications\CertidaoProntaNotification;
use App\Notifications\Channels\WhatsappChannel;
use App\Services\Whatsapp\AvisoWhatsappService;
use App\Services\Whatsapp\EnvioWhatsappException;
use App\Support\Whatsapp\AvisoWhatsapp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('falha ao enfileirar libera a deduplicação para nova tentativa', function () {
    $user = User::factory()->create(['telefone' => '67999710175', 'whatsapp_avisos' => true]);
    $n = avisoCertidao();
    \Illuminate\Support\Facades\Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Fila fora do ar'));
    (new WhatsappChannel)->send($user, $n);
    expect(Cache::has(WhatsappChannel::chaveDedup($n->toWhatsapp($user))))->toBeFalse();
});

it('falha definitiva libera deduplicação do WhatsApp', function () {
    $aviso = new AvisoWhatsapp('teste-falha', 'Certidão pronta');
    Cache::put(WhatsappChannel::chaveDedup($aviso), true, 600);
    (new EnviarAvisoWhatsappJob(1, '67999710175', $aviso))->failed(new RuntimeException('Evolution fora do ar'));
    expect(Cache::has(WhatsappChannel::chaveDedup($aviso)))->toBeFalse();
});

beforeEach(function () {
    // A certidão dos avisos é de cartório, e o PDF dela sai pela cópia sem o requerente (30/11/2026).
    // O assunto aqui é a mensagem; a cópia é provada em EntregaSemRequerenteTest. Esta devolve o mesmo PDF.
    app()->instance(\App\Services\Consultas\Cartorio\DocumentoSemRequerente::class, new class extends \App\Services\Consultas\Cartorio\DocumentoSemRequerente
    {
        public function gerar(string $original): ?string
        {
            $tmp = tempnam(sys_get_temp_dir(), 'copia-aviso-');
            copy($original, $tmp);

            return $tmp;
        }
    });
    config([
        'services.evolution.base_url' => 'http://evolution-api:8080',
        'services.evolution.instance' => 'Instancia Teste',
        'services.evolution.api_key' => 'chave-de-teste',
        'services.evolution.avisos_ativo' => true,
    ]);
    Cache::flush();
});

function avisoCertidao(?string $arquivo = null): CertidaoProntaNotification
{
    return new CertidaoProntaNotification(
        'registradores_certidao', '01540022838', 'Emitida', $arquivo, null, 888,
        ['razao_social' => 'LUCIA TESTE'], '2026-10-08T14:35:58+00:00', '2026-10-08T15:06:30+00:00',
    );
}

function avisoMidiaEmSequencia(): void
{
    Http::fake([
        '*/chat/whatsappNumbers/*' => Http::response([['exists' => true, 'jid' => '5567999710175@s.whatsapp.net']], 200),
        '*/message/sendMedia/*' => Http::sequence()
            ->push(['key' => ['remoteJid' => '5567999710175@s.whatsapp.net', 'id' => 'AV-IMG']], 200)
            ->push(['key' => ['remoteJid' => '5567999710175@s.whatsapp.net', 'id' => 'AV-PDF']], 200),
    ]);
}

function avisoOrigemAceita(bool $existe = true): void
{
    Http::fake([
        '*/chat/whatsappNumbers/*' => Http::response([['exists' => $existe, 'jid' => '5567999710175@s.whatsapp.net']], 200),
        '*/message/sendMedia/*' => Http::response(['key' => ['remoteJid' => '5567999710175@s.whatsapp.net', 'id' => 'AV-PDF']], 200),
        '*/message/sendText/*' => Http::response(['key' => ['remoteJid' => '5567999710175@s.whatsapp.net', 'id' => 'AV-TXT']], 200),
    ]);
}

it('a certidão pronta sai por e-mail E pelo WhatsApp', function () {
    $via = avisoCertidao()->via(User::factory()->make());

    expect($via)->toContain('mail')->toContain(WhatsappChannel::class);
});

it('o canal enfileira o envio para quem tem celular e não desligou', function () {
    Queue::fake();
    $user = User::factory()->create(['telefone' => '(67) 99971-0175', 'name' => 'Lucia']);

    (new WhatsappChannel)->send($user->fresh(), avisoCertidao());

    Queue::assertPushed(EnviarAvisoWhatsappJob::class, fn ($job) => $job->userId === $user->id
        && $job->telefone === '67999710175'
        && str_contains($job->aviso->texto, 'Olá, Lucia.'));
});

it('não enfileira quando o cliente desligou, o canal está desligado ou o telefone é fixo', function () {
    Queue::fake();

    $desligou = User::factory()->create(['telefone' => '67999710175', 'whatsapp_avisos' => false]);
    (new WhatsappChannel)->send($desligou, avisoCertidao());

    $fixo = User::factory()->create(['telefone' => '6733334444']);
    (new WhatsappChannel)->send($fixo->fresh(), avisoCertidao());

    config(['services.evolution.avisos_ativo' => false]);
    $ok = User::factory()->create(['telefone' => '67999710175']);
    (new WhatsappChannel)->send($ok->fresh(), avisoCertidao());

    Queue::assertNothingPushed();
});

it('o mesmo aviso não sai duas vezes', function () {
    Queue::fake();
    $user = User::factory()->create(['telefone' => '67999710175'])->fresh();

    (new WhatsappChannel)->send($user, avisoCertidao('comprovantes/1/a.pdf'));
    (new WhatsappChannel)->send($user, avisoCertidao('comprovantes/1/a.pdf'));

    Queue::assertPushed(EnviarAvisoWhatsappJob::class, 1);
});

it('certidao com pdf sai numa mensagem so: o pdf com a legenda, sem imagem', function () {
    // 21/11/2026 (Felipe): imagem + PDF em duas mensagens embaralhava a conversa em rajada, porque o
    // PDF demorava a subir e o aviso seguinte chegava antes dele. Com PDF, só o documento.
    Storage::fake('local');
    Storage::disk('local')->put('comprovantes/1/cert.pdf', '%PDF-1.4 teste');
    avisoMidiaEmSequencia();
    $user = User::factory()->create(['telefone' => '67999710175', 'name' => 'Lucia']);

    $aviso = avisoCertidao('comprovantes/1/cert.pdf')->toWhatsapp($user);
    expect($aviso->imagem)->not->toBeNull();
    app(AvisoWhatsappService::class)->enviar($user, '67999710175', $aviso);

    $midias = collect(Http::recorded())->map(fn ($par) => $par[0])
        ->filter(fn ($r) => str_contains($r->url(), '/message/sendMedia/'))->values();
    expect($midias)->toHaveCount(1)
        ->and($midias[0]['mediatype'])->toBe('document')
        ->and($midias[0]['mimetype'])->toBe('application/pdf')
        ->and(base64_decode($midias[0]['media']))->toBe('%PDF-1.4 teste')
        ->and($midias[0]['caption'])->toContain('Sua certidão ficou pronta');

    $conversa = WhatsappConversa::sole();
    expect($conversa->remote_jid)->toBe('5567999710175@s.whatsapp.net')
        ->and(WhatsappMensagem::orderBy('id')->pluck('tipo')->all())->toBe(['document'])
        ->and(WhatsappMensagem::whereNotNull('enviada_por')->count())->toBe(0);
});

it('pdf que falha lanca para o job tentar de novo, sem imagem enviada antes', function () {
    Storage::fake('local');
    Storage::disk('local')->put('comprovantes/1/cert.pdf', '%PDF-1.4 teste');
    Http::fake([
        '*/chat/whatsappNumbers/*' => Http::response([['exists' => true, 'jid' => '5567999710175@s.whatsapp.net']], 200),
        '*/message/sendMedia/*' => Http::response(['erro' => 'fora'], 500),
    ]);
    $user = User::factory()->create(['telefone' => '67999710175']);

    expect(fn () => app(AvisoWhatsappService::class)->enviar($user, '67999710175', avisoCertidao('comprovantes/1/cert.pdf')->toWhatsapp($user)))
        ->toThrow(\App\Services\Whatsapp\EnvioWhatsappException::class);

    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/message/sendMedia/') && $r['mediatype'] === 'image');
    expect(WhatsappMensagem::count())->toBe(0);
});

it('sem PDF, manda a imagem do tipo com o link do resultado na legenda', function () {
    avisoOrigemAceita();
    $user = User::factory()->create(['telefone' => '67999710175']);

    app(AvisoWhatsappService::class)->enviar($user, '67999710175', avisoCertidao()->toWhatsapp($user));

    Http::assertSent(fn ($r) => str_contains($r->url(), '/message/sendMedia/') && $r['mediatype'] === 'image'
        && str_contains($r['caption'], '/app/consulta/lote/888'));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/message/sendText/'));
});

it('número sem WhatsApp é pulado, sem envio e sem erro', function () {
    avisoOrigemAceita(existe: false);
    $user = User::factory()->create(['telefone' => '67999710175']);

    $r = app(AvisoWhatsappService::class)->enviar($user, '67999710175', avisoCertidao()->toWhatsapp($user));

    expect($r)->toBeNull()->and(WhatsappConversa::count())->toBe(0);
    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/message/'));
});

it('falha da Evolution vira exceção para o job tentar de novo', function () {
    Http::fake([
        '*/chat/whatsappNumbers/*' => Http::response([['exists' => true]], 200),
        '*/message/sendText/*' => Http::response('fora', 500),
    ]);
    $user = User::factory()->create(['telefone' => '67999710175']);

    expect(fn () => app(AvisoWhatsappService::class)->enviar($user, '67999710175', new AvisoWhatsapp('k', 'oi')))
        ->toThrow(EnvioWhatsappException::class);
    expect((new EnviarAvisoWhatsappJob(1, 'x', new AvisoWhatsapp('k', 'oi')))->tries)->toBe(3);
});

it('o cliente desliga os avisos em /app/configuracoes', function () {
    $user = User::factory()->create();
    expect($user->fresh()->whatsapp_avisos)->toBeTrue();

    actingAs($user)
        ->patchJson('/app/configuracoes/notificacoes', ['campo' => 'whatsapp_avisos', 'valor' => false])
        ->assertOk();

    expect($user->fresh()->whatsapp_avisos)->toBeFalse();
});

// --- Imagem por tipo (18/11/2026): PDF > imagem > texto, sempre uma mensagem só (com PDF, sem imagem desde 21/11).

function enviarAvisoImagem(AvisoWhatsapp $aviso): ?WhatsappMensagem
{
    $user = User::factory()->create(['telefone' => '67999710175']);

    return app(AvisoWhatsappService::class)->enviar($user, '67999710175', $aviso);
}

it('aviso com imagem sai como image com legenda', function () {
    avisoOrigemAceita();

    $msg = enviarAvisoImagem(new AvisoWhatsapp('img-1', 'Legenda do aviso', imagem: \App\Support\Whatsapp\ImagemAviso::MOVIMENTACAO));

    Http::assertSent(fn ($r) => str_contains($r->url(), '/message/sendMedia/')
        && $r['mediatype'] === 'image' && $r['caption'] === 'Legenda do aviso' && $r['fileName'] === 'movimentacao.jpg');
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/message/sendText/'));
    expect($msg->tipo)->toBe('image')->and($msg->corpo)->toBe('Legenda do aviso');
});

it('sem imagem disponivel, o pdf leva a legenda como antes', function () {
    avisoOrigemAceita();
    Storage::disk('local')->put('comprovantes/t/ok.pdf', '%PDF-1.4 teste');

    enviarAvisoImagem(new AvisoWhatsapp('img-2', 'Certidão', 'comprovantes/t/ok.pdf', 'ok.pdf', 'inexistente'));

    Http::assertSent(fn ($r) => str_contains($r->url(), '/message/sendMedia/') && $r['mediatype'] === 'document' && $r['caption'] === 'Certidão');
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/message/sendMedia/') && $r['mediatype'] === 'image');
});

it('pdf acima do teto cai na imagem', function () {
    avisoOrigemAceita();
    Storage::disk('local')->put('comprovantes/t/grande.pdf', str_repeat('x', AvisoWhatsappService::ANEXO_MAX_BYTES + 1));

    enviarAvisoImagem(new AvisoWhatsapp('img-3', 'Certidão', 'comprovantes/t/grande.pdf', 'g.pdf', \App\Support\Whatsapp\ImagemAviso::CERTIDAO_PRONTA));

    Http::assertSent(fn ($r) => str_contains($r->url(), '/message/sendMedia/') && $r['mediatype'] === 'image'
        && $r['fileName'] === 'certidao-pronta.jpg');
});

it('imagem ausente cai no texto', function () {
    avisoOrigemAceita();

    $msg = enviarAvisoImagem(new AvisoWhatsapp('img-4', 'Só texto', imagem: 'inexistente'));

    Http::assertSent(fn ($r) => str_contains($r->url(), '/message/sendText/'));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/message/sendMedia/'));
    expect($msg->tipo)->toBe('text');
});

it('legenda longa e cortada no limite do whatsapp', function () {
    avisoOrigemAceita();

    enviarAvisoImagem(new AvisoWhatsapp('img-5', str_repeat('a', 1500), imagem: \App\Support\Whatsapp\ImagemAviso::RESUMO_PROCESSOS));

    Http::assertSent(fn ($r) => str_contains($r->url(), '/message/sendMedia/')
        && mb_strlen($r['caption']) <= AvisoWhatsappService::LEGENDA_MAX && str_ends_with($r['caption'], '...'));
});

it('as imagens moram em binary_files, pasta montada tambem nos workers', function () {
    // 18/11/2026: em public/images elas só existiam no app; o worker, que envia de verdade,
    // não via a pasta e todo aviso saía sem imagem.
    expect(\App\Support\Whatsapp\ImagemAviso::caminho(\App\Support\Whatsapp\ImagemAviso::MOVIMENTACAO))
        ->toBe(public_path('binary_files/whatsapp/movimentacao.jpg'));
});

it('imagem recusada pela origem cai no texto, sem perder o aviso', function () {
    Http::fake([
        '*/chat/whatsappNumbers/*' => Http::response([['exists' => true, 'jid' => '5567999710175@s.whatsapp.net']], 200),
        '*/message/sendMedia/*' => Http::response(['erro' => 'Bad Request'], 400),
        '*/message/sendText/*' => Http::response(['key' => ['remoteJid' => '5567999710175@s.whatsapp.net', 'id' => 'AV-TXT']], 200),
    ]);

    $msg = enviarAvisoImagem(new AvisoWhatsapp('img-6', 'Legenda', imagem: \App\Support\Whatsapp\ImagemAviso::MOVIMENTACAO));

    Http::assertSent(fn ($r) => str_contains($r->url(), '/message/sendText/') && $r['text'] === 'Legenda');
    expect($msg->tipo)->toBe('text');
});

it('legenda longa corta blocos inteiros e mantem o link no fim', function () {
    avisoOrigemAceita();
    $blocos = array_map(fn ($i) => "*Ato {$i}*\n*Processo:* 5001619-10.2026.8.13.0460\n*Data:* 09/11/2026".str_repeat(' x', 40), range(1, 12));
    $texto = "12 novidades em 1 processo\n\n".implode("\n\n", $blocos)."\n\nVer todos no OficialData:\nhttps://x/app/processos";

    enviarAvisoImagem(new AvisoWhatsapp('img-7', $texto, imagem: \App\Support\Whatsapp\ImagemAviso::RESUMO_PROCESSOS));

    Http::assertSent(function ($r) {
        if (! str_contains($r->url(), '/message/sendMedia/')) {
            return false;
        }
        $c = $r['caption'];

        return mb_strlen($c) <= AvisoWhatsappService::LEGENDA_MAX
            && str_ends_with($c, "Ver todos no OficialData:\nhttps://x/app/processos")
            && str_starts_with($c, "12 novidades em 1 processo\n\n*Ato 1*")
            && str_contains($c, 'Mais itens no OficialData')
            && ! str_contains($c, '*Ato 12*');
    });
    expect(WhatsappMensagem::sole()->corpo)->toBe(collect(Http::recorded())->map(fn ($p) => $p[0])
        ->first(fn ($r) => str_contains($r->url(), '/message/sendMedia/'))['caption']);
});

it('nenhum aviso ao cliente sai com travessao, nem vindo do nome da fonte', function () {
    avisoOrigemAceita();

    enviarAvisoImagem(new AvisoWhatsapp('img-8', "*Certidão Cível — 1º grau, PF (TJGO)*\n*Resultado:* Negativa", imagem: 'inexistente'));

    Http::assertSent(fn ($r) => str_contains($r->url(), '/message/sendText/')
        && $r['text'] === "*Certidão Cível - 1º grau, PF (TJGO)*\n*Resultado:* Negativa");
});

it('nome do pdf tambem sai sem travessao', function () {
    avisoMidiaEmSequencia();
    Storage::disk('local')->put('comprovantes/t/c.pdf', '%PDF-1.4 teste');

    enviarAvisoImagem(new AvisoWhatsapp('img-9', 'Certidão', 'comprovantes/t/c.pdf', 'Certidão Cível — SAJ (TJSP).pdf', \App\Support\Whatsapp\ImagemAviso::CERTIDAO_PRONTA));

    Http::assertSent(fn ($r) => str_contains($r->url(), '/message/sendMedia/') && $r['mediatype'] === 'document'
        && $r['fileName'] === 'Certidão Cível - SAJ (TJSP).pdf');
});
