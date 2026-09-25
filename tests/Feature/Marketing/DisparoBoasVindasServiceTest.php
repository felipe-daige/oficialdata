<?php

// tests/Feature/Marketing/DisparoBoasVindasServiceTest.php
//
// Montar o lote e ESPAÇAR. Quem decide se um envio pode sair agora é o job
// (`DisparoBoasVindasJobTest`); aqui se prova o que a tela promete: quem entra, quem fica de fora
// e por quê, e que os envios não saem em rajada.
use App\Jobs\EnviarBoasVindasLeadJob;
use App\Models\ContatoMarketing;
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Services\Marketing\DisparoBoasVindasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.evolution.instance' => 'Instancia Teste',
        'marketing.disparo.intervalo_min' => 20,
        'marketing.disparo.intervalo_max' => 60,
        'marketing.disparo.teto_lote' => 50,
    ]);

    $this->ator = User::factory()->create([
        'perfil' => User::PERFIL_MARKETING,
        'is_admin' => false,
        'name' => 'Rafael',
    ]);
});

function leadValido(string $nome = 'Joana', string $telefone = '(67) 99984-4366'): User
{
    return User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'name' => $nome,
        'sobrenome' => 'Prado',
        'telefone' => $telefone,
    ]);
}

it('monta o lote com o texto que cada pessoa vai receber, assinado por quem abordou', function () {
    // Nada de um texto só para todos: `MensagensMarketing` escolhe o modelo pelo cadastro, e é
    // ele que a tela mostra na confirmação. 47 mensagens idênticas é o padrão que a Meta marca.
    //
    // 🔴 `actingAs` não é cerimônia: `MensagensMarketing::agente()` lê o ATOR do contexto, que
    // existe na REQUISIÇÃO e não no worker. É por isso que o texto é resolvido aqui e viaja
    // pronto dentro do job — resolvê-lo lá assinaria toda boas-vindas do lote como "a equipe".
    $lead = leadValido('Joana');

    actingAs($this->ator);

    $plano = app(DisparoBoasVindasService::class)->preparar([$lead->id], $this->ator);

    expect($plano['enviaveis'])->toHaveCount(1);
    expect($plano['enviaveis'][0]['lead_id'])->toBe($lead->id);
    expect($plano['enviaveis'][0]['nome'])->toBe('Joana Prado');
    expect($plano['enviaveis'][0]['texto'])->toContain('Joana');
    // Assinada por quem está abordando — o ATOR, nunca o dono da conta.
    expect($plano['enviaveis'][0]['texto'])->toContain('Rafael');
});

it('deixa de fora quem não tem telefone, dizendo o motivo', function () {
    $sem = User::factory()->create([
        'is_admin' => false, 'perfil' => User::PERFIL_CLIENTE, 'name' => 'Sem', 'telefone' => '',
    ]);

    $plano = app(DisparoBoasVindasService::class)->preparar([$sem->id], $this->ator);

    expect($plano['enviaveis'])->toBe([]);
    expect($plano['pulados'])->toHaveCount(1);
    expect($plano['pulados'][0]['motivo'])->toBe('sem telefone');
});

it('deixa de fora telefone que não tem forma brasileira', function () {
    $torto = User::factory()->create([
        'is_admin' => false, 'perfil' => User::PERFIL_CLIENTE, 'name' => 'Torto', 'telefone' => '123',
    ]);

    $plano = app(DisparoBoasVindasService::class)->preparar([$torto->id], $this->ator);

    expect($plano['enviaveis'])->toBe([]);
    expect($plano['pulados'][0]['motivo'])->toBe('telefone fora de forma brasileira');
});

it('deixa de fora quem já foi abordado', function () {
    $lead = leadValido();
    ContatoMarketing::create([
        'user_id' => $lead->id, 'autor_id' => $this->ator->id,
        'canal' => 'whatsapp', 'resultado' => 'pendente', 'contatado_em' => now(),
    ]);

    $plano = app(DisparoBoasVindasService::class)->preparar([$lead->id], $this->ator);

    expect($plano['enviaveis'])->toBe([]);
    expect($plano['pulados'][0]['motivo'])->toBe('já abordado');
});

it('deixa de fora quem já está conversando', function () {
    $lead = leadValido();
    WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5567999844366@s.whatsapp.net',
        'lead_user_id' => $lead->id,
        'canal' => 'comercial', 'status' => 'aberta', 'nao_lidas' => 0,
    ]);

    $plano = app(DisparoBoasVindasService::class)->preparar([$lead->id], $this->ator);

    expect($plano['enviaveis'])->toBe([]);
    expect($plano['pulados'][0]['motivo'])->toBe('já tem conversa aberta');
});

it('ignora id que não é lead do marketing', function () {
    // 🔴 Mesma fronteira de `MarketingClientesService::somenteClientes()`. Sem isto, mandar o id
    // de um operador no corpo do POST faria o painel abordar a conta de quem opera.
    $operador = User::factory()->create(['is_admin' => true]);

    $plano = app(DisparoBoasVindasService::class)->preparar([$operador->id], $this->ator);

    expect($plano['enviaveis'])->toBe([]);
    expect($plano['pulados'])->toBe([]);
});

it('agenda um envio por lead, nunca todos de uma vez', function () {
    Queue::fake();

    $leads = collect(range(1, 5))->map(fn ($i) => leadValido('Lead'.$i, '(67) 9998'.$i.'-4366'));

    app(DisparoBoasVindasService::class)->disparar($leads->pluck('id')->all(), $this->ator);

    Queue::assertPushed(EnviarBoasVindasLeadJob::class, 5);
});

it('espaça os envios com intervalo dentro da faixa configurada', function () {
    // 🔴 Nem rajada nem cadência exata. Intervalo fixo (sempre 30s) é assinatura de robô tanto
    // quanto mandar tudo junto — por isso a asserção é de FAIXA, e a de baixo cobra variação.
    Queue::fake();

    $leads = collect(range(1, 6))->map(fn ($i) => leadValido('Lead'.$i, '(67) 9998'.$i.'-4366'));

    app(DisparoBoasVindasService::class)->disparar($leads->pluck('id')->all(), $this->ator);

    $atrasos = collect(Queue::pushed(EnviarBoasVindasLeadJob::class))
        ->map(fn ($job) => (int) $job->delay)
        ->sort()
        ->values();

    expect($atrasos->first())->toBe(0); // o primeiro sai na hora

    $atrasos->sliding(2)->each(function ($par) {
        $gap = $par->last() - $par->first();
        expect($gap)->toBeGreaterThanOrEqual(20);
        expect($gap)->toBeLessThanOrEqual(60);
    });
});

it('o intervalo varia entre um envio e outro', function () {
    // Prova que é jitter e não um passo fixo: com 12 envios, um passo constante daria 1 valor
    // distinto. (Falha uma vez em ~4 bilhões por acaso — 41 sorteios idênticos.)
    Queue::fake();

    $leads = collect(range(1, 12))->map(fn ($i) => leadValido('Lead'.$i, '(67) 9'.str_pad((string) $i, 4, '0', STR_PAD_LEFT).'-4366'));

    app(DisparoBoasVindasService::class)->disparar($leads->pluck('id')->all(), $this->ator);

    $gaps = collect(Queue::pushed(EnviarBoasVindasLeadJob::class))
        ->map(fn ($job) => (int) $job->delay)
        ->sort()
        ->values()
        ->sliding(2)
        ->map(fn ($par) => $par->last() - $par->first())
        ->unique();

    expect($gaps->count())->toBeGreaterThan(1);
});

it('não agenda nada para quem foi pulado', function () {
    Queue::fake();

    $bom = leadValido('Bom');
    $semTelefone = User::factory()->create([
        'is_admin' => false, 'perfil' => User::PERFIL_CLIENTE, 'telefone' => '',
    ]);

    app(DisparoBoasVindasService::class)->disparar([$bom->id, $semTelefone->id], $this->ator);

    Queue::assertPushed(EnviarBoasVindasLeadJob::class, 1);
});

it('corta o lote no teto configurado', function () {
    // Freio de futuro: hoje são ~1,4 cadastros por dia, mas um lote de mil por engano não pode
    // depender de alguém lembrar de não clicar.
    Queue::fake();
    config(['marketing.disparo.teto_lote' => 3]);

    $leads = collect(range(1, 6))->map(fn ($i) => leadValido('Lead'.$i, '(67) 9998'.$i.'-4366'));

    $plano = app(DisparoBoasVindasService::class)->disparar($leads->pluck('id')->all(), $this->ator);

    Queue::assertPushed(EnviarBoasVindasLeadJob::class, 3);
    expect($plano['agendados'])->toBe(3);
});

it('o texto agendado é o do próprio lead, não um genérico', function () {
    Queue::fake();

    $joana = leadValido('Joana', '(67) 99984-4366');

    app(DisparoBoasVindasService::class)->disparar([$joana->id], $this->ator);

    Queue::assertPushed(EnviarBoasVindasLeadJob::class, function ($job) use ($joana) {
        return $job->leadId === $joana->id && str_contains($job->texto, 'Joana');
    });
});
