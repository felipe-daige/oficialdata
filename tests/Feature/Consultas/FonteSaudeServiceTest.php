<?php

use App\Models\IntegracaoStatus;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Saude\FonteSaudeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();

    IntegracaoStatus::create([
        'chave' => 'cnd_federal',
        'nome' => 'CND Federal',
        'grupo' => IntegracaoStatus::GRUPO_CONSULTAS,
        'ordem' => 1,
        'status' => IntegracaoStatus::STATUS_OPERACIONAL,
        'origem' => IntegracaoStatus::ORIGEM_AUTO,
    ]);
});

/** Falha NÃO faturada = culpa da origem (o provedor admite que não entregou). */
function falhaDeOrigem(int $codigo = 600): RespostaProvider
{
    return new RespostaProvider('retry', $codigo, [], 'origem instável', billable: false);
}

function statusDa(string $fonte = 'cnd_federal'): string
{
    return IntegracaoStatus::where('chave', $fonte)->value('status');
}

it('não mexe no status com uma falha isolada', function () {
    app(FonteSaudeService::class)->registrar('cnd_federal', falhaDeOrigem(), '11111111000191');

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('abre INDISPONIVEL com 3 alvos distintos na janela', function () {
    $saude = app(FonteSaudeService::class);

    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), $cnpj);
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);
});

it('não abre INDISPONIVEL com o MESMO alvo repetido — spam vale 1 voto', function () {
    $saude = app(FonteSaudeService::class);

    // 20 tentativas do mesmo CNPJ: sem o dedup por alvo, um único usuário insistindo no botão
    // derrubaria a fonte para a base inteira.
    for ($i = 0; $i < 20; $i++) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), '11111111000191');
    }

    expect(statusDa())->not->toBe(IntegracaoStatus::STATUS_FORA);
});

it('marca INSTAVEL com 3 falhas consecutivas no mesmo alvo (fonte de baixo tráfego)', function () {
    $saude = app(FonteSaudeService::class);

    for ($i = 0; $i < 3; $i++) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), '11111111000191');
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_DEGRADADO);
});

it('abre INDISPONIVEL com apenas 2 alvos quando o código é 615 (origem fora do ar)', function () {
    $saude = app(FonteSaudeService::class);

    $saude->registrar('cnd_federal', falhaDeOrigem(615), '11111111000191');
    $saude->registrar('cnd_federal', falhaDeOrigem(615), '22222222000191');

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);
});

it('abre INDISPONIVEL na primeira ocorrência de código permanente (603)', function () {
    app(FonteSaudeService::class)->registrar(
        'cnd_federal',
        new RespostaProvider('fatal', 603, [], 'não habilitado', billable: false),
        '11111111000191',
    );

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);
    expect(IntegracaoStatus::where('chave', 'cnd_federal')->value('motivo_auto'))
        ->toContain('permanente');
});

it('IGNORA falha faturada — a origem respondeu, o problema é do dado do alvo', function () {
    $saude = app(FonteSaudeService::class);

    // 608/606/619 são billable: alguém do outro lado respondeu recusando os dados.
    foreach ([['11111111000191', 608], ['22222222000191', 606], ['33333333000191', 619]] as [$cnpj, $codigo]) {
        $saude->registrar(
            'cnd_federal',
            new RespostaProvider('erro_participante', $codigo, [], 'dados do alvo', billable: true),
            $cnpj,
        );
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('trata 612 e 611 como resposta entregue, não como falha', function () {
    $saude = app(FonteSaudeService::class);

    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', new RespostaProvider('nao_encontrado', 612, [], null, billable: true), $cnpj);
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('ignora o guard de teste do provider (nenhuma chamada externa aconteceu)', function () {
    $saude = app(FonteSaudeService::class);

    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', new RespostaProvider('nao_aplicavel', 0, [], null), $cnpj);
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('fecha o breaker e reabre a fonte no primeiro sucesso', function () {
    $saude = app(FonteSaudeService::class);

    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), $cnpj);
    }
    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);

    $saude->registrar('cnd_federal', new RespostaProvider('sucesso', 200, [], null, billable: true), '44444444000191');

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('promove INSTAVEL para INDISPONIVEL quando um alvo diferente também falha', function () {
    $saude = app(FonteSaudeService::class);

    for ($i = 0; $i < 3; $i++) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), '11111111000191');
    }
    expect(statusDa())->toBe(IntegracaoStatus::STATUS_DEGRADADO);

    $saude->registrar('cnd_federal', falhaDeOrigem(), '22222222000191');
    $saude->registrar('cnd_federal', falhaDeOrigem(), '33333333000191');

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);
});

it('FECHA fonte que o admin deixou operacional à mão — vender origem morta é o pior desfecho', function () {
    IntegracaoStatus::where('chave', 'cnd_federal')->update([
        'status' => IntegracaoStatus::STATUS_OPERACIONAL,
        'origem' => IntegracaoStatus::ORIGEM_MANUAL,
    ]);

    $saude = app(FonteSaudeService::class);
    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), $cnpj);
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);
});

it('NÃO reabre fonte que o admin fechou à mão, mesmo com sucesso', function () {
    IntegracaoStatus::where('chave', 'cnd_federal')->update([
        'status' => IntegracaoStatus::STATUS_MANUTENCAO,
        'origem' => IntegracaoStatus::ORIGEM_MANUAL,
    ]);

    app(FonteSaudeService::class)->registrar(
        'cnd_federal',
        new RespostaProvider('sucesso', 200, [], null, billable: true),
        '11111111000191',
    );

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_MANUTENCAO);
});

it('NÃO sobrescreve linha fixada pelo admin enquanto o pin estiver válido', function () {
    IntegracaoStatus::where('chave', 'cnd_federal')->update([
        'origem' => IntegracaoStatus::ORIGEM_AUTO,
        'fixado_ate' => now()->addHour(),
    ]);

    $saude = app(FonteSaudeService::class);
    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), $cnpj);
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('volta a escrever quando o pin expira', function () {
    IntegracaoStatus::where('chave', 'cnd_federal')->update([
        'origem' => IntegracaoStatus::ORIGEM_AUTO,
        'fixado_ate' => now()->subMinute(),
    ]);

    $saude = app(FonteSaudeService::class);
    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), $cnpj);
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);
});

it('coloca o par (fonte, alvo) em cooldown após falhar', function () {
    $saude = app(FonteSaudeService::class);

    expect($saude->emCooldown('cnd_federal', '11111111000191'))->toBeFalse();

    $saude->registrar('cnd_federal', falhaDeOrigem(), '11111111000191');

    expect($saude->emCooldown('cnd_federal', '11111111000191'))->toBeTrue();
    // Cooldown é por PAR: outro alvo na mesma fonte segue liberado.
    expect($saude->emCooldown('cnd_federal', '22222222000191'))->toBeFalse();
});

it('desligado por config, não registra nem bloqueia', function () {
    config()->set('consultas.saude.ativo', false);

    $saude = app(FonteSaudeService::class);
    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), $cnpj);
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
    expect($saude->disponivel('cnd_federal'))->toBeTrue();
});

it('fonte sem linha cadastrada é ignorada em silêncio e segue disponível', function () {
    $saude = app(FonteSaudeService::class);

    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('fonte_inexistente', falhaDeOrigem(), $cnpj);
    }

    expect($saude->disponivel('fonte_inexistente'))->toBeTrue();
});

it('breaker aberto torna a fonte indisponível no registry (não roda, não cobra)', function () {
    $registry = app(FonteRegistry::class);
    expect($registry->indisponivel('cnd_federal'))->toBeFalse();

    $saude = app(FonteSaudeService::class);
    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), $cnpj);
    }

    expect($registry->indisponivel('cnd_federal'))->toBeTrue();
});

it('INSTAVEL continua vendendo — só INDISPONIVEL bloqueia', function () {
    $saude = app(FonteSaudeService::class);

    for ($i = 0; $i < 3; $i++) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), '11111111000191');
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_DEGRADADO);
    expect($saude->disponivel('cnd_federal'))->toBeTrue();
    expect(app(FonteRegistry::class)->indisponivel('cnd_federal'))->toBeFalse();
});

it('manutenção definida pelo admin bloqueia a venda', function () {
    IntegracaoStatus::where('chave', 'cnd_federal')->update([
        'status' => IntegracaoStatus::STATUS_MANUTENCAO,
        'origem' => IntegracaoStatus::ORIGEM_MANUAL,
    ]);

    expect(app(FonteSaudeService::class)->disponivel('cnd_federal'))->toBeFalse();
});

it('usa os rótulos suaves na tela', function () {
    $linha = IntegracaoStatus::where('chave', 'cnd_federal')->first();

    $linha->status = IntegracaoStatus::STATUS_DEGRADADO;
    expect($linha->label)->toBe('Instável no momento');

    $linha->status = IntegracaoStatus::STATUS_FORA;
    expect($linha->label)->toBe('Indisponível no momento');
});

it('falha na telemetria NUNCA derruba a consulta paga', function () {
    // Simula banco/trilha indisponível durante o registro. Se a exceção subisse, o job marcaria
    // 'interno', o resultado viraria null e `ehFalhaEstornavel()` nem rodaria: o cliente pagaria
    // a chamada InfoSimples, não receberia o dado e não seria estornado.
    \Illuminate\Support\Facades\Schema::drop('fonte_saude_eventos');

    $saude = app(FonteSaudeService::class);

    expect(fn () => $saude->registrar('cnd_federal', falhaDeOrigem(), '11111111000191'))
        ->not->toThrow(\Throwable::class);
});

it('sucesso em fonte já operacional não consulta o banco (caminho quente)', function () {
    $saude = app(FonteSaudeService::class);
    $sucesso = new RespostaProvider('sucesso', 200, [], null, billable: true);

    // Aquece o memo e zera o contador.
    $saude->registrar('cnd_federal', $sucesso, '11111111000191');

    \Illuminate\Support\Facades\DB::enableQueryLog();
    \Illuminate\Support\Facades\DB::flushQueryLog();

    foreach (range(1, 10) as $i) {
        $saude->registrar('cnd_federal', $sucesso, "1111111100019{$i}");
    }

    // Sem o curto-circuito seriam 10 SELECTs em integracao_statuses só para concluir "nada mudou".
    $selects = collect(\Illuminate\Support\Facades\DB::getQueryLog())
        ->filter(fn ($q) => str_contains($q['query'], 'integracao_statuses'));

    expect($selects)->toBeEmpty();
});

it('não polui a trilha com transição que não mudou o status', function () {
    // Visto no smoke real de 2026-08-05: linha `manual` operacional volta ao controle automático
    // sem mudar de estado, e gravava "operacional->operacional" na trilha que o operador lê.
    IntegracaoStatus::where('chave', 'cnd_federal')->update([
        'status' => IntegracaoStatus::STATUS_OPERACIONAL,
        'origem' => IntegracaoStatus::ORIGEM_MANUAL,
    ]);

    app(FonteSaudeService::class)->registrar(
        'cnd_federal',
        new RespostaProvider('sucesso', 200, [], null, billable: true),
        '11111111000191',
    );

    expect(\App\Models\FonteSaudeEvento::transicoes()->count())->toBe(0);
    // Mas a linha PASSOU a ser gerida pelo automático.
    expect(IntegracaoStatus::where('chave', 'cnd_federal')->value('origem'))
        ->toBe(IntegracaoStatus::ORIGEM_AUTO);
});

it('avisa o ADMIN quando a fonte sai da venda', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $admin = \App\Models\User::factory()->create(['is_admin' => true]);
    \App\Models\User::factory()->create(['is_admin' => false]);

    $saude = app(FonteSaudeService::class);
    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaDeOrigem(615), $cnpj);
    }

    \Illuminate\Support\Facades\Notification::assertSentTo(
        $admin,
        \App\Notifications\FonteIndisponivelAdmin::class,
    );
});

it('NÃO avisa por instabilidade — degradado continua vendendo', function () {
    \Illuminate\Support\Facades\Notification::fake();
    \App\Models\User::factory()->create(['is_admin' => true]);

    $saude = app(FonteSaudeService::class);
    // 3 falhas no MESMO alvo = degradado, não fora.
    for ($i = 0; $i < 3; $i++) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), '11111111000191');
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_DEGRADADO);
    \Illuminate\Support\Facades\Notification::assertNothingSent();
});

it('não repete o aviso na janela de throttle — origem que oscila vira ruído', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $admin = \App\Models\User::factory()->create(['is_admin' => true]);
    $saude = app(FonteSaudeService::class);

    foreach ([1, 2] as $rodada) {
        $saude->zerarVotos('cnd_federal');
        IntegracaoStatus::where('chave', 'cnd_federal')->update(['status' => IntegracaoStatus::STATUS_OPERACIONAL]);
        Cache::forget(IntegracaoStatus::CACHE_KEY_ESTADOS);

        foreach (["1111111100019{$rodada}", "2222222200019{$rodada}", "3333333300019{$rodada}"] as $cnpj) {
            $saude->registrar('cnd_federal', falhaDeOrigem(615), $cnpj);
        }
    }

    \Illuminate\Support\Facades\Notification::assertSentToTimes($admin, \App\Notifications\FonteIndisponivelAdmin::class, 1);
});

it('falha no aviso ao admin não derruba a consulta paga', function () {
    \App\Models\User::factory()->create(['is_admin' => true]);
    // Sem tabela de trilha, o registro inteiro (incluindo o aviso) tem de degradar em silêncio.
    \Illuminate\Support\Facades\Schema::drop('fonte_saude_eventos');

    $saude = app(FonteSaudeService::class);

    expect(function () use ($saude) {
        foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
            $saude->registrar('cnd_federal', falhaDeOrigem(615), $cnpj);
        }
    })->not->toThrow(\Throwable::class);
});
