<?php

use App\Models\User;
use App\Notifications\JuntaSessaoCaiuAdmin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O keep-alive das juntas (`docker/rpa/ferramentas/govbr-manter.mjs`) relata aqui a cada ciclo, e o
 * Laravel é quem acorda o operador — pelo mesmo e-mail + Telegram dos outros avisos do RPA.
 *
 * 🔴 Por que existe (2026-09-24): a sessão do gov.br morre em ~90 min; o que segura as juntas é a
 * sessão da aplicação mantida viva. Quando ela cai de vez, só um login humano pelo VNC resolve, e
 * sem aviso ninguém fica sabendo até um cliente pedir certidão e não sair.
 */
beforeEach(function () {
    Cache::flush();
    Notification::fake();
    Storage::fake('local');
    config(['rpa.vigilancia.raiz_app' => Storage::disk('local')->path('raiz-app')]);
    config(['consultas.certificado_a1.caminho' => '', 'consultas.certificado_a1.senha' => '']);
    config(['rpa.token' => 'segredo-rpa']);
});

$relatar = function (array $alvos, string $token = 'segredo-rpa') {
    return test()->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/rpa/juntas/sessao', ['alvos' => $alvos]);
};

it('recusa relato sem o token do RPA', function () use ($relatar) {
    $relatar(['jucern' => ['estado' => 'CAIU']], 'errado')->assertStatus(401);
    config(['rpa.token' => '']);
    // Token vazio no config nunca autentica ninguém — nem quem mandar vazio.
    $relatar(['jucern' => ['estado' => 'CAIU']], '')->assertStatus(401);
    Notification::assertNothingSent();
});

it('recusa junta fora do catalogo e estado inventado', function () use ($relatar) {
    $relatar(['jucexx' => ['estado' => 'VIVO']])->assertStatus(422);
    $relatar(['jucern' => ['estado' => 'MAIS_OU_MENOS']])->assertStatus(422);
});

it('VIVO nao acorda ninguem', function () use ($relatar) {
    User::factory()->create(['is_admin' => true]);
    $relatar(['jucern' => ['estado' => 'VIVO'], 'jucemg' => ['estado' => 'VIVO', 'reentrou' => true]])->assertOk();
    Notification::assertNothingSent();
});

it('queda avisa os admins UMA vez por episodio, e volta a avisar depois de recuperar', function () use ($relatar) {
    $admin = User::factory()->create(['is_admin' => true]);
    User::factory()->create(['is_admin' => false]);

    $relatar(['jucern' => ['estado' => 'VIVO']]);
    $relatar(['jucern' => ['estado' => 'CAIU']])->assertOk();
    $relatar(['jucern' => ['estado' => 'CAIU']])->assertOk();

    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class, fn ($n) => $n->juntas === ['jucern'] && $n->motivo === 'caiu');
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);

    // Recuperou (login humano novo) e caiu de novo: é outro episódio, avisa de novo.
    $relatar(['jucern' => ['estado' => 'VIVO']]);
    $relatar(['jucern' => ['estado' => 'CAIU']]);
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class, fn ($n) => $n->motivo === 'recuperou');
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 3);
});

it('Chrome morto conta como queda — as sessoes morreram com ele', function () use ($relatar) {
    $admin = User::factory()->create(['is_admin' => true]);
    $relatar(['jucern' => ['estado' => 'SEM_CHROME'], 'jucep' => ['estado' => 'SEM_CHROME']]);
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class, fn ($n) => $n->juntas === ['jucern', 'jucep']);
});

it('WAF, erro de rede e leitura travada nao sao queda', function () use ($relatar) {
    User::factory()->create(['is_admin' => true]);
    $relatar(['jucern' => ['estado' => 'BLOQUEADO'], 'jucep' => ['estado' => 'ERRO_REDE']]);
    $relatar(['jucern' => ['estado' => 'TRAVADA']]);
    Notification::assertNothingSent();
});

it('o vigia avisa quando o keep-alive para de relatar', function () use ($relatar) {
    $admin = User::factory()->create(['is_admin' => true]);
    $relatar(['jucern' => ['estado' => 'VIVO']]);

    $this->artisan('rpa:juntas-vigiar')->assertExitCode(0);
    Notification::assertNothingSent();

    $this->travel(21)->minutes();
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);

    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class, fn ($n) => $n->motivo === 'silencio');
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);
});

it('sem keep-alive ligado nunca, o vigia fica quieto', function () {
    User::factory()->create(['is_admin' => true]);
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(0);
    Notification::assertNothingSent();
});

it('o aviso diz o que fazer, no e-mail e no Telegram', function () {
    $n = new JuntaSessaoCaiuAdmin(['jucern', 'jucemg'], 'caiu');
    $mail = $n->toMail(new User);
    $telegram = (string) $n->toTelegram(new User);

    expect($mail->subject)->toContain('JUCERN')->toContain('JUCEMG');
    expect(implode(' ', $mail->introLines))->toContain('login-humano-vnc.sh');
    expect($telegram)->toContain('JUCERN')->toContain('login');
});

it('o CCC é vigiado pelo atendente: processo parado avisa o admin com o passo do atendente', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $admin = \App\Models\User::factory()->create(['is_admin' => true]);
    // Desde 19/11/2026 o CCC é o atendente do `rpa-1`, que reabre a própria sessão; o sinal `ccc` do keep-alive
    // deixou de existir (06/12/2026) e não é mais vigiado.
    Cache::forever('rpa:juntas:estado:ccc_atendente', ['estado' => 'PROCESSO_PARADO', 'em' => now()->toIso8601String()]);

    $problemas = app(\App\Services\Rpa\JuntasSessaoVigia::class)->verificar();

    expect($problemas['ccc_atendente'] ?? null)->toBe('processo_parado');
    \Illuminate\Support\Facades\Notification::assertSentTo($admin, \App\Notifications\JuntaSessaoCaiuAdmin::class,
        fn ($n) => str_contains($n->toMail($admin)->render(), 'ccc-atendente.sh'));
});

it('alvos que o keep-alive deixou de manter de propósito não acusam silêncio nem avisam (06/12/2026)', function () {
    Notification::fake();
    User::factory()->create(['is_admin' => true]);
    foreach (['jucees', 'jucese', 'jucemg', 'ccc', 'pdpjprocessos'] as $alvo) {
        Cache::forever('rpa:juntas:estado:'.$alvo, ['estado' => 'VIVO', 'em' => now()->subDays(30)->toIso8601String()]);
    }

    $problemas = app(\App\Services\Rpa\JuntasSessaoVigia::class)->verificar();

    expect($problemas)->not->toHaveKeys(['jucees', 'jucese', 'jucemg', 'ccc'])
        ->and($problemas['pdpjprocessos'] ?? null)->toBe('silencio');
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);
});

it('inclui os dois servicos PDPJ sem criar resultado comercial', function () use ($relatar) {
    $admin = User::factory()->create(['is_admin' => true]);
    $relatar(['pdpjprocessos' => ['estado' => 'VIVO'], 'pdpjseeu' => ['estado' => 'CAIU']])->assertOk();
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class,
        fn ($n) => $n->juntas === ['pdpjseeu'] && $n->motivo === 'caiu');
});

it('o sinal de uma fonte nao esconde o silencio nem a recuperacao da outra', function () use ($relatar) {
    $admin = User::factory()->create(['is_admin' => true]);
    $relatar(['pdpjprocessos' => ['estado' => 'VIVO'], 'pdpjseeu' => ['estado' => 'VIVO']]);
    $this->travel(21)->minutes();
    $relatar(['pdpjprocessos' => ['estado' => 'VIVO']]);
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class,
        fn ($n) => $n->juntas === ['pdpjseeu'] && $n->motivo === 'silencio');
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);
    $relatar(['pdpjseeu' => ['estado' => 'VIVO']]);
    $relatar(['pdpjseeu' => ['estado' => 'VIVO']]);
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class,
        fn ($n) => $n->juntas === ['pdpjseeu'] && $n->motivo === 'recuperou');
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 2);
});

it('falha tecnica persistente avisa sem chamar WAF ou contrato desconhecido de sessao expirada', function () use ($relatar) {
    $admin = User::factory()->create(['is_admin' => true]);
    $relatar(['pdpjprocessos' => ['estado' => 'BLOQUEADO']]);
    $this->travel(19)->minutes();
    $relatar(['pdpjprocessos' => ['estado' => 'ERRO_REDE']]);
    Notification::assertNothingSent();
    $this->travel(2)->minutes();
    $relatar(['pdpjprocessos' => ['estado' => 'INDEFINIDO']]);
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class, fn ($n) => $n->motivo === 'falha_tecnica');
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);
    expect((string) (new JuntaSessaoCaiuAdmin(['pdpjprocessos'], 'falha_tecnica'))->toMail($admin)->render())
        ->toContain('resposta não reconhecida')->not->toContain('Precisa de login humano');
});

it('falhas prolongadas recebem lembrete uma vez por dia e nao somem em sete dias', function () use ($relatar) {
    // Era a cada 6 h até 2026-10-20: 12 sessões paradas viravam 12 avisos por ciclo e o do TJTO se perdeu.
    $admin = User::factory()->create(['is_admin' => true]);
    $relatar(['jucern' => ['estado' => 'VIVO']]);
    $this->travel(21)->minutes();
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    $this->travel(1439)->minutes();
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);
    $this->travel(1)->minutes();
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 2);
    $this->travel(8)->days();
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 3);
    expect(Cache::get('rpa:juntas:estado:jucern')['estado'])->toBe('VIVO');
});

it('inscricao inicial que nunca termina tambem fica em silencio', function () use ($relatar) {
    User::factory()->create(['is_admin' => true]);
    $relatar(['pdpjprocessos' => ['estado' => 'INICIANDO']]);
    $this->travel(21)->minutes();
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);
});

it('inspecao sem aviso nao envia nem consome deduplicacao', function () use ($relatar) {
    User::factory()->create(['is_admin' => true]);
    $relatar(['pdpjprocessos' => ['estado' => 'VIVO']]);
    $this->travel(21)->minutes();
    $this->artisan('rpa:juntas-vigiar --sem-aviso')->assertExitCode(1);
    Notification::assertNothingSent();
    expect(Cache::has('rpa:juntas:incidente:pdpjprocessos'))->toBeFalse();
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);
});

it('sem destinatario nao consome aviso e tenta novamente quando um admin existe', function () use ($relatar) {
    $relatar(['jucep' => ['estado' => 'CAIU']]);
    expect(Cache::has('rpa:juntas:incidente:jucep'))->toBeFalse();
    User::factory()->create(['is_admin' => true]);
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);
});

it('falha ao enfileirar nao consome deduplicacao e a proxima verificacao tenta de novo', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('fila simulada indisponivel'));
    $vigia = app(\App\Services\Rpa\JuntasSessaoVigia::class);
    $vigia->registrar(['jucep' => ['estado' => 'CAIU']]);
    expect(Cache::has('rpa:juntas:incidente:jucep'))->toBeFalse();
    Notification::fake();
    $vigia->verificar();
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class, fn ($n) => $n->motivo === 'caiu');
});

it('reconstroi silencio pelo espelho persistente mesmo com todo o cache perdido', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    Storage::disk('local')->put('rpa/govbr-manter/status.json', json_encode([
        'pdpjprocessos' => ['estado' => 'VIVO', 'ultimaLeitura' => now()->subDays(9)->toIso8601String()],
    ]));
    $this->artisan('rpa:juntas-vigiar --sem-aviso')->assertExitCode(1);
    expect(Cache::has('rpa:juntas:estado:pdpjprocessos'))->toBeFalse();
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class,
        fn ($n) => $n->juntas === ['pdpjprocessos'] && $n->motivo === 'silencio');
    expect(Cache::has('rpa:juntas:estado:pdpjprocessos'))->toBeTrue();
});

it('vigia os batimentos existentes sem confundir processo vivo com sessao viva', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    Storage::disk('local')->put('rpa/ccc/status.json', json_encode(['ts' => now()->toIso8601String(), 'sessao' => 'EXPIRADA']));
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(0);
    Notification::assertNothingSent(); // mede só o processo; sessão tem alvo próprio
    $this->travel(2)->minutes();
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class,
        fn ($n) => $n->juntas === ['ccc_atendente'] && $n->motivo === 'processo_parado');
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);
    Storage::disk('local')->put('rpa/ccc/status.json', json_encode(['ts' => now()->toIso8601String()]));
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(0);
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class, fn ($n) => $n->motivo === 'recuperou');
});

it('arquivo de batimento removido depois de observado pede intervencao', function () {
    User::factory()->create(['is_admin' => true]);
    Storage::disk('local')->put('rpa/mte/status.json', json_encode(['ts' => now()->toIso8601String()]));
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(0);
    Storage::disk('local')->delete('rpa/mte/status.json');
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);
});

it('SIGEF usa milissegundos e cada atendente tem seu prazo', function () {
    User::factory()->create(['is_admin' => true]);
    Storage::disk('local')->put('raiz-app/rpa/sigef/fila/status.json', json_encode(['ts' => now()->getTimestampMs()]));
    Storage::disk('local')->put('rpa/tjto/status.json', json_encode(['ts' => now()->toIso8601String(), 'graus' => ['1' => true, '2' => true]]));
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(0);
    $this->travel(46)->seconds();
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    $n = Notification::sent(User::where('is_admin', true)->first(), JuntaSessaoCaiuAdmin::class)->first();
    expect($n->juntas)->toBe(['sigef_atendente']);
});

it('batimento malformado nao passa como processo saudavel', function () {
    User::factory()->create(['is_admin' => true]);
    Storage::disk('local')->put('rpa/eproc-transporte/status.json', '{malformado');
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);
});

it('batimento do TJTO e acesso do primeiro grau nao escondem falha do segundo', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    Storage::disk('local')->put('rpa/tjto/status.json', json_encode(['ts' => now()->toIso8601String(), 'graus' => ['1' => true, '2' => false]]));
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(0);
    $this->travel(21)->minutes();
    Storage::disk('local')->put('rpa/tjto/status.json', json_encode(['ts' => now()->toIso8601String(), 'graus' => ['1' => true, '2' => false]]));
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class,
        fn ($n) => $n->juntas === ['tjto_2g'] && $n->motivo === 'falha_tecnica');
});

it('certificado vencido ou proximo do vencimento avisa e a troca valida recupera', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    config(['consultas.certificado_a1.caminho' => 'certificados/teste.pfx', 'consultas.certificado_a1.senha' => 'teste']);
    Storage::disk('local')->put('certificados/teste.pfx', 'PFX simulado');
    // Validade por RODADA, não fila de retornos: a porta de venda também lê o certificado na mesma
    // execução do comando, e uma fila `once()` entregava o "a vencer" à porta.
    $validade = now()->subDay();
    $leitor = Mockery::mock(\App\Services\Clearance\CertificadoDigitalService::class);
    $leitor->shouldReceive('validadeDoPfx')->andReturnUsing(function () use (&$validade) {
        return $validade;
    });
    app()->instance(\App\Services\Clearance\CertificadoDigitalService::class, $leitor);
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    $validade = now()->addDays(10);
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    $validade = now()->addYear();
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(0);
    foreach (['certificado_vencido', 'certificado_a_vencer', 'recuperou'] as $motivo) {
        Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class,
            fn ($n) => $n->juntas === ['certificado_a1'] && $n->motivo === $motivo);
    }
});

it('certificado configurado mas ilegivel nunca e sinal verde', function () {
    User::factory()->create(['is_admin' => true]);
    config(['consultas.certificado_a1.caminho' => 'arquivo-ausente.pfx', 'consultas.certificado_a1.senha' => 'teste']);
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);
});

it('mantencao ONR e eproc respeita cadencia propria e nao inscreve sessao inexistente', function () {
    User::factory()->create(['is_admin' => true]);
    $vigia = app(\App\Services\Rpa\JuntasSessaoVigia::class);
    $vigia->registrarManutencao('eproc_tjms', null);
    expect(Cache::has('rpa:juntas:estado:eproc_tjms'))->toBeFalse();
    $vigia->registrarManutencao('onr', 'VIVO');
    $vigia->registrarManutencao('eproc_tjsp', 'VIVO');
    $this->travel(34)->minutes();
    expect($vigia->verificar(false))->toBe([]);
    $this->travel(2)->minutes();
    expect($vigia->verificar(false))->toBe(['eproc_tjsp' => 'silencio']);
    $vigia->registrarManutencao('eproc_tjsp', 'VIVO');
    $this->travel(45)->minutes();
    expect($vigia->verificar(false)['onr'])->toBe('silencio');
});

it('ONR com leitura falha nao e confundido com jar ausente e nao pede novo login', function () {
    User::factory()->create(['is_admin' => true]);
    config(['rpa.base_url' => 'http://rpa.test', 'rpa.onr.base_url' => 'http://rpa.test']);
    \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['estado' => 'FALHA', 'codigo' => 'RPA_INALCANCAVEL'], 503)]);
    $this->artisan('rpa:sessao-manter')->expectsOutputToContain('jar preservados')->assertFailed();
    expect(Cache::get('rpa:juntas:estado:onr')['estado'])->toBe('INDEFINIDO');
    Notification::assertNothingSent();
});

it('sessao ONR realmente expirada gera aviso e manutencao bem sucedida recupera', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    config(['rpa.base_url' => 'http://rpa.test', 'rpa.onr.base_url' => 'http://rpa.test']);
    \Illuminate\Support\Facades\Http::fake([
        'rpa.test/onr/sessao' => \Illuminate\Support\Facades\Http::response(['estado' => 'SUCESSO', 'sessao' => ['existe' => true]]),
        'rpa.test/onr/sessao/manter' => \Illuminate\Support\Facades\Http::sequence()
            ->push(['estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA'], 401)
            ->push(['estado' => 'SUCESSO', 'sessao' => ['expiraEm' => now()->addHours(4)->toIso8601String()]]),
    ]);
    $this->artisan('rpa:sessao-manter')->assertFailed();
    $this->artisan('rpa:sessao-manter')->assertSuccessful();
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class, fn ($n) => $n->juntas === ['onr'] && $n->motivo === 'caiu');
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class, fn ($n) => $n->juntas === ['onr'] && $n->motivo === 'recuperou');
});

it('leitor de validade abre PFX gerado sem extrair chave para disco', function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048]);
    $csr = openssl_csr_new(['commonName' => 'Certificado de teste'], $key);
    $cert = openssl_csr_sign($csr, null, $key, 30);
    openssl_pkcs12_export($cert, $pfx, $key, 'teste');
    $fim = app(\App\Services\Clearance\CertificadoDigitalService::class)->validadeDoPfx($pfx, 'teste');
    expect($fim)->not->toBeNull()->and($fim->greaterThan(now()->addDays(29)))->toBeTrue();
});

function fonteMteVigiada(): \App\Models\IntegracaoStatus
{
    config(['advocacia.fontes_publicas_liberadas' => ['mte_certidao_debitos_direta']]);

    return \App\Models\IntegracaoStatus::create([
        'chave' => 'mte_certidao_debitos', 'nome' => 'MTE', 'grupo' => 'consultas',
        'status' => 'operacional', 'origem' => 'auto',
    ]);
}

it('vigia retira MTE da venda por processo parado e so reabre com todas as dependencias vivas', function () {
    $linha = fonteMteVigiada();
    $vigia = app(\App\Services\Rpa\JuntasSessaoVigia::class);
    Storage::disk('local')->put('rpa/mte/status.json', json_encode(['ts' => now()->subMinutes(3)->toIso8601String()]));
    $vigia->registrar(['mte' => ['estado' => 'VIVO']]);
    expect($linha->fresh()->status)->toBe('fora')
        ->and($linha->fresh()->motivo_auto)->toStartWith('Sessão: ');
    $this->travel(121)->minutes();
    app(\App\Services\Consultas\Saude\FonteSaudeService::class)->expirarEvidencia();
    expect($linha->fresh()->status)->toBe('fora');
    // Desde 19/10 o keep-alive mora no atendente: a sessão que ELE confere é o sinal `mte`.
    Storage::disk('local')->put('rpa/mte/status.json', json_encode(['ts' => now()->toIso8601String(), 'sessao' => 'VIVA']));
    $vigia->verificar();
    expect($linha->fresh()->status)->toBe('operacional');
});

it('sessao MTE expirada no batimento do atendente derruba a venda e acusa queda', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $linha = fonteMteVigiada();
    $vigia = app(\App\Services\Rpa\JuntasSessaoVigia::class);
    Storage::disk('local')->put('rpa/mte/status.json', json_encode(['ts' => now()->toIso8601String(), 'sessao' => 'VIVA']));
    $vigia->verificar();
    expect($linha->fresh()->status)->toBe('operacional');

    Storage::disk('local')->put('rpa/mte/status.json', json_encode(['ts' => now()->toIso8601String(), 'sessao' => 'EXPIRADA']));
    $vigia->verificar();
    expect($linha->fresh()->status)->toBe('fora');
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class, fn ($n) => in_array('mte', $n->juntas, true));
});

it('vigia nao interfere na revenda nem na inspecao sem aviso', function () {
    $linha = fonteMteVigiada();
    Cache::forever('rpa:juntas:estado:mte', ['estado' => 'CAIU', 'em' => now()->toIso8601String()]);
    $vigia = app(\App\Services\Rpa\JuntasSessaoVigia::class);
    $vigia->verificar(false);
    expect($linha->fresh()->status)->toBe('operacional');
    config(['advocacia.fontes_publicas_liberadas' => []]);
    $vigia->verificar();
    expect($linha->fresh()->status)->toBe('operacional');
});

it('recuperacao da sessao nao reabre queda por voto pago ou decisao manual', function () {
    $linha = fonteMteVigiada();
    $vigia = app(\App\Services\Rpa\JuntasSessaoVigia::class);
    Storage::disk('local')->put('rpa/mte/status.json', json_encode(['ts' => now()->toIso8601String(), 'sessao' => 'VIVA']));
    foreach (['auto', 'manual'] as $origem) {
        $linha->update(['status' => 'fora', 'origem' => $origem, 'motivo_auto' => '3 alvos distintos']);
        $vigia->registrar(['mte' => ['estado' => 'CAIU']]);
        $vigia->registrar(['mte' => ['estado' => 'VIVO']]);
        expect($linha->fresh()->status)->toBe('fora')
            ->and($linha->fresh()->motivo_auto)->toBe('3 alvos distintos');
    }
});

it('batimento vivo com sessao MTE expirada nao permite venda', function () {
    $linha = fonteMteVigiada();
    Storage::disk('local')->put('rpa/mte/status.json', json_encode(['ts' => now()->toIso8601String(), 'sessao' => 'EXPIRADA']));
    app(\App\Services\Rpa\JuntasSessaoVigia::class)->registrar(['mte' => ['estado' => 'VIVO']]);
    expect($linha->fresh()->status)->toBe('fora');
});

it('vigia bloqueia a chave comercial de cada caminho proprio selecionado', function ($fonte, $cfg, $alvo) {
    config($cfg);
    config(['advocacia.fontes_publicas_liberadas' => [$fonte]]);
    $linha = \App\Models\IntegracaoStatus::create([
        'chave' => $fonte, 'nome' => $fonte, 'grupo' => 'consultas', 'status' => 'operacional', 'origem' => 'auto',
    ]);
    Cache::forever('rpa:juntas:estado:'.$alvo, ['estado' => 'PROCESSO_PARADO', 'em' => now()->toIso8601String()]);
    app(\App\Services\Rpa\JuntasSessaoVigia::class)->verificar();
    expect($linha->fresh()->status)->toBe('fora');
})->with([
    'ccc' => ['ccc_ie', [], 'ccc_atendente'],
    'sigef parcelas' => ['sigef_parcelas', ['sigef.provider' => 'rpa_sigef_parcelas', 'sigef.habilitado' => true], 'sigef_atendente'],
    'sigef detalhes' => ['sigef_detalhes_parcela', ['sigef.detalhes.provider' => 'rpa_sigef_detalhes', 'sigef.detalhes.habilitado' => true], 'sigef_atendente'],
    'tjto primeiro' => ['tjto_eproc_primeiro_grau', [], 'tjto_1g'],
    'tjto segundo' => ['tjto_eproc_segundo_grau', [], 'tjto_2g'],
    'eproc honesto' => ['trf6_eproc_segundo_grau', ['consultas.providers.eproc.portais.trf6.segundo-grau.habilitado' => true], 'eproc_transporte'],
]);

it('vigia nao bloqueia SIGEF quando o provider selecionado e a revenda', function () {
    config(['sigef.provider' => 'infosimples', 'sigef.detalhes.provider' => 'infosimples']);
    $linha = \App\Models\IntegracaoStatus::create([
        'chave' => 'sigef_parcelas', 'nome' => 'SIGEF', 'grupo' => 'consultas', 'status' => 'operacional', 'origem' => 'auto',
    ]);
    Cache::forever('rpa:juntas:estado:sigef_atendente', ['estado' => 'PROCESSO_PARADO', 'em' => now()->toIso8601String()]);
    app(\App\Services\Rpa\JuntasSessaoVigia::class)->verificar();
    expect($linha->fresh()->status)->toBe('operacional');
});

/*
 * Hora exata da queda (frente de sessões logadas, 2026-10-19): o atendente TJTO parou às 09:32 de
 * 17/10 e o vigia só sabia a hora em que PERCEBEU. O estado guarda o último sinal bom, o incidente
 * guarda desde quando, e a recuperação guarda quanto tempo ficou fora.
 */
it('guarda o ultimo sinal bom e nao o move enquanto o alvo esta caido', function () use ($relatar) {
    User::factory()->create(['is_admin' => true]);
    $relatar(['jucern' => ['estado' => 'VIVO']]);
    $vivo = Cache::get('rpa:juntas:estado:jucern')['vivo_em'];
    $this->travel(7)->minutes();
    $relatar(['jucern' => ['estado' => 'CAIU']]);

    expect($vivo)->not->toBeNull()
        ->and(Cache::get('rpa:juntas:estado:jucern')['vivo_em'])->toBe($vivo)
        ->and(Cache::get('rpa:juntas:incidente:jucern')['desde'])->toBe($vivo);
});

it('recuperacao grava a ultima queda com a duracao', function () use ($relatar) {
    User::factory()->create(['is_admin' => true]);
    $relatar(['jucern' => ['estado' => 'VIVO']]);
    $relatar(['jucern' => ['estado' => 'CAIU']]);
    $this->travel(42)->minutes();
    $relatar(['jucern' => ['estado' => 'VIVO']]);

    $queda = Cache::get('rpa:juntas:ultima_queda:jucern');
    expect($queda['motivo'])->toBe('caiu')
        ->and($queda['minutos'])->toBe(42)
        ->and($queda['ate'])->not->toBeNull();
});

it('batimento de processo parado usa o ultimo ts como sinal bom', function () {
    $antes = now()->subMinutes(30)->startOfSecond();
    Storage::disk('local')->put('rpa/eproc-transporte/status.json', json_encode(['ts' => $antes->toIso8601String()]));
    Cache::forever('rpa:juntas:estado:eproc_transporte', ['estado' => 'VIVO', 'em' => $antes->toIso8601String(), 'vivo_em' => $antes->toIso8601String()]);

    $estado = app(\App\Services\Rpa\JuntasSessaoVigia::class)->estados()['eproc_transporte'];
    expect($estado['estado'])->toBe('PROCESSO_PARADO')
        ->and(strtotime($estado['vivo_em']))->toBe($antes->getTimestamp());
});

it('mapaVenda liga TJTO aos sinais do atendente e do grau', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['tjto_eproc_primeiro_grau']]);
    $mapa = app(\App\Services\Rpa\JuntasSessaoVigia::class)->mapaVenda();

    expect($mapa['tjto_eproc_primeiro_grau'])->toBe(['tjto_atendente', 'tjto_1g'])
        ->and($mapa['ccc_ie'])->toBe(['ccc_atendente'])
        ->and($mapa)->not->toHaveKey('tjto_eproc_segundo_grau');
});

it('estados nao inscreve alvo que nunca relatou', function () use ($relatar) {
    $relatar(['jucern' => ['estado' => 'VIVO']]);
    $estados = app(\App\Services\Rpa\JuntasSessaoVigia::class)->estados();

    expect($estados)->toHaveKey('jucern')->not->toHaveKey('jucetins');
});

it('MTE sem conexao ao Chrome e sem_chrome, nao sessao viva', function () {
    Storage::disk('local')->put('rpa/mte/status.json', json_encode(['ts' => now()->toIso8601String(), 'sessao' => 'SEM_CONEXAO', 'atendidos' => 0]));
    Cache::forever('rpa:juntas:estado:mte', ['estado' => 'VIVO', 'em' => now()->toIso8601String()]);
    Cache::forever('rpa:juntas:estado:mte_atendente', ['estado' => 'VIVO', 'em' => now()->toIso8601String()]);

    $problemas = app(\App\Services\Rpa\JuntasSessaoVigia::class)->verificar(false);
    expect($problemas['mte'] ?? null)->toBe('sem_chrome')
        ->and($problemas)->not->toHaveKey('mte_atendente');
});

it('estado VIVO gravado antes do vivo_em usa o proprio relato como ultimo sinal bom', function () {
    // CCC parou em 17/10 com o último relato VIVO, anterior ao campo: o painel mostrava "caiu —".
    Cache::forever('rpa:juntas:estado:ccc', ['estado' => 'VIVO', 'em' => '2026-10-17T12:29:30+00:00', 'falha_desde' => null]);

    expect(app(\App\Services\Rpa\JuntasSessaoVigia::class)->estados()['ccc']['vivo_em'])->toBe('2026-10-17T12:29:30+00:00');
});

/*
 * Alerta acionável (2026-10-20): o aviso do TJTO saiu desde 17/10 e ninguém agiu — vinha junto com
 * outros 11 iguais, a cada 6 h, sem hora da queda nem comando. Agora diz o último sinal bom e o passo
 * do catálogo, e sessões relembram 1× por dia.
 */
it('aviso de queda diz o ultimo sinal bom em horario de Sao Paulo e o passo do catalogo', function () {
    Cache::forever('rpa:juntas:estado:tjto_atendente', ['estado' => 'PROCESSO_PARADO', 'em' => '2026-10-17T12:32:35+00:00', 'vivo_em' => '2026-10-17T12:32:35+00:00']);
    $html = (new JuntaSessaoCaiuAdmin(['tjto_atendente'], 'processo_parado'))->toMail(new User)->render();

    expect((string) $html)->toContain('17/10 09:32')->toContain('tjto-atendente.sh')->toContain('/app/admin/fontes?ver=inventario');
});

it('aviso de recuperacao diz quanto tempo ficou fora', function () {
    Cache::forever('rpa:juntas:ultima_queda:pdpjprocessos', ['desde' => '2026-10-17T12:00:00+00:00', 'ate' => '2026-10-17T12:42:00+00:00', 'motivo' => 'caiu', 'minutos' => 42]);
    $html = (new JuntaSessaoCaiuAdmin(['pdpjprocessos'], 'recuperou'))->toMail(new User)->render();

    expect((string) $html)->toContain('42 min');
});

it('sessao caida relembra uma vez por dia, nao a cada 6 h', function () use ($relatar) {
    User::factory()->create(['is_admin' => true]);
    $relatar(['jucern' => ['estado' => 'VIVO']]);
    $relatar(['jucern' => ['estado' => 'CAIU']]);
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);

    $this->travel(361)->minutes();
    $relatar(['jucern' => ['estado' => 'CAIU']]);
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);

    $this->travel(1080)->minutes();
    $relatar(['jucern' => ['estado' => 'CAIU']]);
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 2);
});

it('o saldo do 2Captcha, lido de hora em hora, não acusa silêncio entre uma leitura e outra (07/12/2026)', function () {
    Storage::disk('local')->put('rpa/solver/status.json', json_encode(['ts' => now()->subMinutes(50)->toIso8601String(), 'ok' => true, 'saldo' => 12.5]));
    expect(app(\App\Services\Rpa\JuntasSessaoVigia::class)->verificar(false))->not->toHaveKey('solver_2captcha');

    Storage::disk('local')->put('rpa/solver/status.json', json_encode(['ts' => now()->subMinutes(150)->toIso8601String(), 'ok' => true, 'saldo' => 12.5]));
    expect(app(\App\Services\Rpa\JuntasSessaoVigia::class)->verificar(false)['solver_2captcha'] ?? null)->toBe('processo_parado');
});
