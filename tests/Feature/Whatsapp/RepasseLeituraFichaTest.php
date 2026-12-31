<?php

use App\Jobs\RepassarLeituraFichaJob;
use App\Models\Account;
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\Whatsapp\RepasseLeituraFicha;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/* Foto da matrícula pelo WhatsApp, repassada à Ficha (31/12/2026). Evolution e Ficha simuladas. */

/** @return array{0: Account, 1: string} */
function zapContaApi(): array
{
    $dono = User::factory()->create(['credits' => 0]);
    $conta = app(AccountService::class)->ensureForOwner($dono)->account;
    liberarApiTeste($dono);

    return [$conta->refresh(), app(TokenApiService::class)->emitir($conta, $dono, 'Ficha', ['consultas:todas'])['texto']];
}

beforeEach(function () {
    Cache::flush();
    Bus::fake([RepassarLeituraFichaJob::class]);
    config(['services.evolution' => ['base_url' => 'http://evo.teste', 'api_key' => 'k', 'instance' => 'teste-ficha', 'webhook_secret' => 'teste-ficha'] + (array) config('services.evolution'),
        'services.ficha_leitura_whatsapp' => ['ligado' => true, 'url' => 'https://ficha.teste/api/whatsapp/leitura', 'segredo' => 'segredo-teste']]);
    Http::preventStrayRequests();
    $this->conversa = WhatsappConversa::create(['instance' => 'teste-ficha', 'remote_jid' => '5511999999999@s.whatsapp.net', 'telefone_e164' => '11999999999', 'nao_lidas' => 0]);
    $this->n = 0;
    $this->chega = fn (array $message, bool $fromMe = false, ?string $id = null) => $this->postJson('/api/whatsapp/webhook/teste-ficha', [
        'event' => 'messages.upsert', 'instance' => 'teste-ficha',
        'data' => ['key' => ['id' => $id ?? 'zap-'.++$this->n, 'remoteJid' => '5511999999999@s.whatsapp.net', 'fromMe' => $fromMe], 'message' => $message],
    ])->assertOk();
    $this->foto = ['imageMessage' => ['mimetype' => 'image/jpeg', 'fileLength' => '2048']];
});

it('não repassa nada desligado nem antes da frase do link', function () {
    ($this->chega)(['conversation' => 'Oi, quanto custa a consulta?']);
    ($this->chega)($this->foto);
    ($this->chega)(['conversation' => 'sim']);
    ($this->chega)(['conversation' => 'Quero ler minha matrícula'], fromMe: true);
    config(['services.ficha_leitura_whatsapp.ligado' => false]);
    ($this->chega)(['conversation' => 'Quero ler minha matrícula']);

    Bus::assertNothingDispatched();
    expect(WhatsappMensagem::count())->toBe(5);
});

it('depois da frase repassa só foto, PDF e os comandos, uma vez cada, sem o telefone nem a conversa', function () {
    ($this->chega)(['conversation' => 'Quero ler minha matrícula!'], id: 'a');
    ($this->chega)(['conversation' => 'Quero ler minha matrícula!'], id: 'a');
    ($this->chega)(['conversation' => 'Sim.']);
    ($this->chega)($this->foto);
    ($this->chega)(['documentMessage' => ['mimetype' => 'application/pdf', 'fileLength' => ['low' => 4096], 'fileName' => 'm.pdf']]);
    ($this->chega)(['audioMessage' => ['mimetype' => 'audio/ogg']]);
    ($this->chega)(['conversation' => 'meu nome é Fulano e moro na rua tal']);

    $corpos = Bus::dispatched(RepassarLeituraFichaJob::class)->pluck('corpo');
    expect($corpos->map(fn ($c) => $c['tipo'].':'.($c['texto'] ?? $c['tamanho'] ?? ''))->all())
        ->toBe(['texto:iniciar', 'texto:sim', 'imagem:2048', 'pdf:4096', 'outro:'])
        ->and($corpos->pluck('contato')->unique()->all())->toBe([hash_hmac('sha256', '11999999999', 'segredo-teste')])
        ->and($corpos->toJson())->not->toContain('11999999999')->not->toContain('Fulano');
});

it('a sessão acaba em 24 horas', function () {
    ($this->chega)(['conversation' => 'quero ler minha matricula']);
    $this->travel(25)->hours();
    ($this->chega)($this->foto);

    Bus::assertDispatchedTimes(RepassarLeituraFichaJob::class, 1);
});

it('assina o corpo que envia', function () {
    Http::fake(['ficha.teste/*' => Http::response(['status' => 'ok'])]);
    (new RepassarLeituraFichaJob(1, ['mensagem' => 7, 'contato' => 'c', 'tipo' => 'pdf']))->handle();

    Http::assertSent(fn ($r) => $r->hasHeader('X-Ficha-Assinatura', hash_hmac('sha256', $r->header('X-Ficha-Hora')[0].'.'.$r->body(), 'segredo-teste'))
        && json_decode($r->body(), true)['mensagem'] === 7);
});

it('a Ficha baixa e responde só o que foi repassado a ela, uma vez por chave', function () {
    [$conta, $token] = zapContaApi();
    config(['api.relatorios.isentas' => [$conta->id], 'api.relatorios.contas' => [$conta->id], 'api.relatorios.marca_ficha' => [$conta->id]]);
    $enviadas = 0;
    Http::fake(function ($r) use (&$enviadas) {
        return match (true) {
            str_contains($r->url(), 'getBase64FromMediaMessage') => Http::response(['base64' => base64_encode('bytes-da-foto'), 'mimetype' => 'image/jpeg']),
            str_contains($r->url(), 'sendText') => tap(Http::response(['key' => ['id' => 'resp-'.++$enviadas, 'remoteJid' => $r['number']]]), fn () => expect($r['number'])->toBe('5511999999999@s.whatsapp.net')),
            default => null,
        };
    });
    ($this->chega)($this->foto); // Antes da frase: fora do alcance da Ficha.
    $fora = WhatsappMensagem::sole()->id;
    ($this->chega)(['conversation' => 'Quero ler minha matrícula']);
    ($this->chega)($this->foto);
    $id = WhatsappMensagem::max('id');
    $h = ['Authorization' => 'Bearer '.$token];

    $this->get("/v1/leitura-whatsapp/{$fora}/midia", $h)->assertNotFound();
    $this->postJson("/v1/leitura-whatsapp/{$fora}/resposta", ['texto' => 'x', 'chave' => 'k'], $h)->assertNotFound();
    expect($this->get("/v1/leitura-whatsapp/{$id}/midia", $h)->assertOk()->getContent())->toBe('bytes-da-foto');

    $this->postJson("/v1/leitura-whatsapp/{$id}/resposta", ['texto' => 'Recebi 1 página.', 'chave' => 'zap-1'], $h)->assertOk();
    $this->postJson("/v1/leitura-whatsapp/{$id}/resposta", ['texto' => 'Recebi 1 página.', 'chave' => 'zap-1', 'encerrar' => true], $h)->assertOk();
    expect($enviadas)->toBe(1)->and(WhatsappMensagem::where('from_me', true)->sole()->corpo)->toBe('Recebi 1 página.');

    ($this->chega)($this->foto); // Sessão encerrada pela Ficha.
    Bus::assertDispatchedTimes(RepassarLeituraFichaJob::class, 2);

    config(['api.relatorios.marca_ficha' => []]);
    $this->get("/v1/leitura-whatsapp/{$id}/midia", $h)->assertNotFound();
});

it('arquivo acima de 15 MB nem é baixado', function () {
    [$conta, $token] = zapContaApi();
    config(['api.relatorios.isentas' => [$conta->id], 'api.relatorios.contas' => [$conta->id], 'api.relatorios.marca_ficha' => [$conta->id]]);
    ($this->chega)(['conversation' => 'Quero ler minha matrícula']);
    ($this->chega)(['documentMessage' => ['mimetype' => 'application/pdf', 'fileLength' => (string) (16 * 1024 * 1024)]]);

    $this->get('/v1/leitura-whatsapp/'.WhatsappMensagem::max('id').'/midia', ['Authorization' => 'Bearer '.$token])->assertStatus(413);
    expect(RepasseLeituraFicha::ligado())->toBeTrue();
});
