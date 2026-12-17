<?php

// tests/Feature/Marketing/DisparoBoasVindasJobTest.php
//
// Os freios contra ban. 🔴 Eles moram NO JOB, não em quem despacha: são 3 workers, e teto
// aplicado pelo chamador é teto que 3 chamadores furam ao mesmo tempo — a mesma lição que o
// docblock do `EnviarPeloTelegramJob` já registra sobre a ponte do Telegram.
//
// O que cada freio protege:
//   janela  — madrugada é padrão de robô, e ainda irrita quem recebe
//   teto    — rajada num dia é o gatilho da Meta, não o total do mês
//   jitter  — cadência exata (sempre 30s) é assinatura de robô  (testado no Disparo…ServiceTest)
//   lock    — sem ele os 3 workers transformam o intervalo agendado em rajada
use App\Jobs\EnviarBoasVindasLeadJob;
use App\Models\ContatoMarketing;
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.evolution.base_url' => 'http://evolution-api:8080',
        'services.evolution.instance' => 'Instancia Teste',
        'services.evolution.api_key' => 'chave-de-teste',
        'marketing.disparo.teto_diario' => 50,
        'marketing.disparo.janela_inicio' => 8,
        'marketing.disparo.janela_fim' => 20,
    ]);

    $this->ator = User::factory()->create(['perfil' => User::PERFIL_MARKETING, 'is_admin' => false]);

    $this->lead = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'name' => 'Joana',
        'sobrenome' => 'Prado',
        'telefone' => '(67) 99123-4567',
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
});

/** 14h em São Paulo — no meio da janela, qualquer que seja o horário de verão do ano. */
function dentroDaJanela(): void
{
    Carbon::setTestNow(Carbon::parse('2026-10-05 14:00:00', 'America/Sao_Paulo')->utc());
}

function origemEnviaOk(): void
{
    Http::fake([
        '*/message/sendText/*' => Http::response(['key' => ['remoteJid' => '714477220011@lid', 'id' => 'MSG-L1']], 200),
    ]);
}

it('envia quando está dentro da janela e abaixo do teto', function () {
    dentroDaJanela();
    origemEnviaOk();

    (new EnviarBoasVindasLeadJob($this->lead->id, $this->ator->id, 'Olá, Joana!'))->handle();

    expect(WhatsappMensagem::count())->toBe(1);
    expect(ContatoMarketing::where('user_id', $this->lead->id)->count())->toBe(1);
});

it('não envia de madrugada — devolve para a fila em vez de disparar', function () {
    // 03h de São Paulo. Mensagem comercial nessa hora é o retrato do robô, e acorda o cliente.
    Carbon::setTestNow(Carbon::parse('2026-10-05 03:00:00', 'America/Sao_Paulo')->utc());
    Http::fake();

    $job = new EnviarBoasVindasLeadJob($this->lead->id, $this->ator->id, 'Olá, Joana!');
    $job->handle();

    Http::assertNothingSent();
    expect(WhatsappMensagem::count())->toBe(0);
    // Devolvido, não descartado: a abordagem acontece na próxima janela.
    expect($job->reagendadoPara)->not->toBeNull();
});

it('não envia depois do fim da janela', function () {
    Carbon::setTestNow(Carbon::parse('2026-10-05 21:30:00', 'America/Sao_Paulo')->utc());
    Http::fake();

    (new EnviarBoasVindasLeadJob($this->lead->id, $this->ator->id, 'Olá!'))->handle();

    Http::assertNothingSent();
});

it('para ao bater o teto do dia e adia o resto', function () {
    dentroDaJanela();
    Http::fake();

    config(['marketing.disparo.teto_diario' => 2]);

    // Duas abordagens JÁ registradas hoje: o teto conta primeiro contato por WhatsApp, que é
    // exatamente o que `contatos_marketing` guarda.
    foreach ([1, 2] as $i) {
        $outro = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE]);
        ContatoMarketing::create([
            'user_id' => $outro->id,
            'autor_id' => $this->ator->id,
            'canal' => 'whatsapp',
            'resultado' => 'pendente',
            'contatado_em' => now(),
        ]);
    }

    $job = new EnviarBoasVindasLeadJob($this->lead->id, $this->ator->id, 'Olá!');
    $job->handle();

    Http::assertNothingSent();
    expect($job->reagendadoPara)->not->toBeNull();
});

it('o teto conta o dia de São Paulo, não o dia UTC', function () {
    // 🔴 22h em São Paulo é 01h do dia SEGUINTE em UTC. Contando por dia UTC, as abordagens da
    // noite cairiam no dia seguinte e o teto zeraria às 21h — a regra do CLAUDE.md sobre janela
    // operacional. (Às 22h a janela já fechou, então aqui o que se mede é a CONTAGEM: uma
    // abordagem feita às 19h de SP tem de continuar contando às 22h de SP.)
    config(['marketing.disparo.janela_fim' => 23]);

    Carbon::setTestNow(Carbon::parse('2026-10-05 19:00:00', 'America/Sao_Paulo')->utc());
    ContatoMarketing::create([
        'user_id' => User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE])->id,
        'autor_id' => $this->ator->id,
        'canal' => 'whatsapp',
        'resultado' => 'pendente',
        'contatado_em' => now(),
    ]);

    Carbon::setTestNow(Carbon::parse('2026-10-05 22:00:00', 'America/Sao_Paulo')->utc());
    config(['marketing.disparo.teto_diario' => 1]);
    Http::fake();

    $job = new EnviarBoasVindasLeadJob($this->lead->id, $this->ator->id, 'Olá!');
    $job->handle();

    // Se contasse por dia UTC, a abordagem das 19h estaria "ontem" e este envio passaria.
    Http::assertNothingSent();
});

it('não manda duas vezes para quem já foi abordado', function () {
    // Corrida: dois lotes agendados para o mesmo lead, ou o job reentrando. O registro de
    // abordagem é o que decide, e ele é criado pelo `IniciarConversaService`.
    dentroDaJanela();
    Http::fake();

    ContatoMarketing::create([
        'user_id' => $this->lead->id,
        'autor_id' => $this->ator->id,
        'canal' => 'whatsapp',
        'resultado' => 'pendente',
        'contatado_em' => now()->subDay(),
    ]);

    $job = new EnviarBoasVindasLeadJob($this->lead->id, $this->ator->id, 'Olá!');
    $job->handle();

    Http::assertNothingSent();
    // Descartado, não adiado: esta pessoa já foi abordada e não deve voltar para a fila.
    expect($job->reagendadoPara)->toBeNull();
});

it('não manda boas-vindas para quem já está conversando', function () {
    // O lead escreveu primeiro. Um texto de primeiro contato no meio de uma conversa em
    // andamento é pior que não mandar nada.
    dentroDaJanela();
    Http::fake();

    WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5567991234567@s.whatsapp.net',
        'telefone_e164' => '67991234567',
        'lead_user_id' => $this->lead->id,
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 1,
    ]);

    (new EnviarBoasVindasLeadJob($this->lead->id, $this->ator->id, 'Olá!'))->handle();

    Http::assertNothingSent();
});

it('conta nova no mesmo telefone não recebe outra boas-vindas', function (string $telefone) {
    // 🔴 Bug de 2026-12-16: a mesma pessoa abriu três contas (708, 712, 740) com um número só e
    // recebeu três vezes a mesma mensagem. Os dois descartes olhavam o `user_id`, e conta nova tem
    // id novo. Quem recebe a mensagem é o NÚMERO, então é por ele que se pergunta.
    dentroDaJanela();
    // Mesmo número, então mesmo jid; id de mensagem novo a cada envio, como a origem faz.
    Http::fake([
        '*/message/sendText/*' => Http::sequence()
            ->push(['key' => ['remoteJid' => '714477220011@lid', 'id' => 'MSG-L1']], 200)
            ->push(['key' => ['remoteJid' => '714477220011@lid', 'id' => 'MSG-L2']], 200),
    ]);

    (new EnviarBoasVindasLeadJob($this->lead->id, $this->ator->id, 'Olá, Joana!'))->handle();
    expect(WhatsappMensagem::count())->toBe(1);

    $contaNova = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'telefone' => $telefone,
    ]);

    $job = new EnviarBoasVindasLeadJob($contaNova->id, $this->ator->id, 'Olá, Joana!');
    $job->handle();

    Http::assertSentCount(1);
    expect(WhatsappMensagem::count())->toBe(1);
    // Descartado, não adiado; e a conversa continua na conta que já estava vinculada.
    expect($job->reagendadoPara)->toBeNull();
    expect(WhatsappConversa::sole()->lead_user_id)->toBe($this->lead->id);
})->with([
    'mesma grafia' => '(67) 99123-4567',
    'só dígitos' => '67991234567',
    'sem o nono dígito' => '(67) 9123-4567',
]);

it('telefone diferente continua recebendo a boas-vindas', function () {
    dentroDaJanela();
    Http::fake([
        '*/message/sendText/*' => Http::sequence()
            ->push(['key' => ['remoteJid' => '714477220011@lid', 'id' => 'MSG-L1']], 200)
            ->push(['key' => ['remoteJid' => '714477220022@lid', 'id' => 'MSG-L2']], 200),
    ]);

    $outro = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'telefone' => '(67) 99888-7766',
    ]);

    (new EnviarBoasVindasLeadJob($this->lead->id, $this->ator->id, 'Olá!'))->handle();
    (new EnviarBoasVindasLeadJob($outro->id, $this->ator->id, 'Olá!'))->handle();

    expect(WhatsappMensagem::count())->toBe(2);
});

it('falha de um lead não derruba os outros nem repete o envio', function () {
    // Número sem WhatsApp no meio do lote. O job termina sem exceção (senão o Bus::batch
    // cancelaria o resto) e NÃO reagenda — retentar às cegas é o que duplica mensagem e é o
    // sinal de spam que limita a conta.
    dentroDaJanela();
    Http::fake([
        '*/message/sendText/*' => Http::response([
            'response' => ['message' => [['exists' => false, 'number' => '5567991234567']]],
        ], 400),
    ]);

    $job = new EnviarBoasVindasLeadJob($this->lead->id, $this->ator->id, 'Olá!');
    $job->handle();

    expect(WhatsappMensagem::count())->toBe(0);
    expect(ContatoMarketing::count())->toBe(0);
    expect($job->reagendadoPara)->toBeNull();
});

it('serializa os envios com lock, para 3 workers não virarem rajada', function () {
    // 🔴 `delay()` agenda, não serializa: fila atrasada faz os 3 workers pegarem envios no mesmo
    // segundo e o intervalo comprado vira rajada. O lock é o que segura isso — e ele é por
    // INSTÂNCIA do WhatsApp, que é o recurso de verdade.
    $job = new EnviarBoasVindasLeadJob($this->lead->id, $this->ator->id, 'Olá!');

    $lock = collect($job->middleware())
        ->first(fn ($m) => $m instanceof \Illuminate\Queue\Middleware\WithoutOverlapping);

    expect($lock)->not->toBeNull();
});

it('fora da janela adia para o INÍCIO da próxima, com atraso positivo', function () {
    // 🔴 Bug de 2026-09-28: lote disparado às 05:51 de SP. `$espera->diffInSeconds(now())` no
    // Carbon 3 é ASSINADO — dava -7740, e `release(-7740)` devolvia o job na hora. Três voltas em
    // segundos, `MaxAttemptsExceeded`, e nenhuma boas-vindas saiu. O teste antigo só olhava
    // `reagendadoPara`, que estava certo; o que ia para a fila era o número errado.
    Carbon::setTestNow(Carbon::parse('2026-10-05 05:51:00', 'America/Sao_Paulo')->utc());
    Http::fake();

    $job = (new EnviarBoasVindasLeadJob($this->lead->id, $this->ator->id, 'Olá!'))->withFakeQueueInteractions();
    $job->handle();

    // 05:51 → 08:00 = 2h09min.
    $job->assertReleased(delay: 7740);
});

it('esperar a janela ou o lock não mata o job — o limite é de tempo, não de voltas', function () {
    // `$tries` conta TODO `release()`, inclusive o da janela e o do `WithoutOverlapping`: um lote
    // de 50 às 08:00 queimava as 3 tentativas só esperando a vez. O que limita é o prazo e o
    // número de EXCEÇÕES de verdade.
    $job = new EnviarBoasVindasLeadJob($this->lead->id, $this->ator->id, 'Olá!');

    expect(property_exists($job, 'tries') ? $job->tries : null)->toBeNull();
    expect($job->maxExceptions)->toBe(3);
    expect($job->retryUntil()->greaterThan(now()->addDay()))->toBeTrue();
});
