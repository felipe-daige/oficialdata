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

/**
 * Empurra os votos de ALVO para fora da janela de 10 min, mantendo o streak consecutivo.
 * É o estado real de uma fonte já `fora` cuja sonda volta a falhar minutos depois.
 */
function envelhecerVotos(string $fonte): void
{
    $chave = "fonte_saude:votos:{$fonte}";
    $votos = (array) Cache::get($chave, []);

    foreach ($votos as $k => $voto) {
        if (! str_starts_with((string) $k, '_')) {
            $votos[$k]['em'] = time() - 3000;
        }
    }

    Cache::put($chave, $votos, 3600);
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

/*
|--------------------------------------------------------------------------
| A origem respondeu — dito pelo provider, não deduzido do `billable`
|--------------------------------------------------------------------------
*/

it('IGNORA falha em que o PROVIDER afirma que a origem respondeu (robô próprio nunca é billable)', function () {
    $saude = app(FonteSaudeService::class);

    // `billable` é o sinal de "alguém respondeu" só para quem COMPRA a chamada. Robô nosso não
    // compra nada: `billable` é sempre `false`, então toda recusa por-alvo virava voto de queda.
    // Foi o incidente da CNDT em 2026-09-14 — 3 CNPJs com DV inválido tiraram a fonte da venda
    // para a base inteira em 3 segundos.
    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', new RespostaProvider(
            'fatal', 0, [], 'O CNPJ / CPF informado é inválido.',
            billable: false, origemRespondeu: true,
        ), $cnpj);
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('segue votando quando o provider NÃO afirma nada — o default não afrouxa o breaker', function () {
    $saude = app(FonteSaudeService::class);

    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), $cnpj);
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);
});

/*
|--------------------------------------------------------------------------
| Falha nunca MELHORA o status publicado
|--------------------------------------------------------------------------
*/

it('falha NUNCA melhora o status publicado — fonte fora não volta para degradado', function () {
    $saude = app(FonteSaudeService::class);

    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), $cnpj);
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);

    // Janela de "alvos distintos" já vazia (os votos envelheceram além dos 10 min), mas o streak
    // consecutivo segue de pé: `avaliar()` devolvia `degradado` e a fonte SUBIA de fora para
    // degradado por causa de uma FALHA. Cada volta disso rearmava o e-mail "fonte fora do ar" —
    // foram 4 avisos da CNDT em 2026-09-14. Só sucesso melhora status.
    envelhecerVotos('cnd_federal');

    $saude->registrar('cnd_federal', falhaDeOrigem(), '44444444000191');

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);
});

it('a sonda da pendência não ressuscita o e-mail — fonte fora segue fora sem nova transição', function () {
    $saude = app(FonteSaudeService::class);

    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), $cnpj);
    }

    $transicoes = fn () => App\Models\FonteSaudeEvento::where('chave', 'cnd_federal')
        ->where('tipo', App\Models\FonteSaudeEvento::TIPO_TRANSICAO)->count();

    $antes = $transicoes();

    // `PendenciaService::sondas()` só roda em fonte `fora` e rodizia um alvo por ciclo. Sem esta
    // trava, as sondas reabriam o breaker a cada volta e a fonte nunca voltava: reabrir exige
    // sucesso, e o único que tenta é justamente quem está sendo contado como queda.
    foreach (['55555555000191', '66666666000191', '77777777000191'] as $cnpj) {
        envelhecerVotos('cnd_federal');
        $saude->registrar('cnd_federal', falhaDeOrigem(), $cnpj);
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA)
        ->and($transicoes())->toBe($antes);
});

it('origem que respondeu recusando o ALVO não REABRE fonte fora — não é prova de entrega', function () {
    $saude = app(FonteSaudeService::class);

    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), $cnpj);
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);

    // O desfecho é NEUTRO nos dois sentidos. Se contasse como sucesso, a sonda rodiziando
    // documentos ruins devolveria à venda uma origem que está de pé e mesmo assim não emite nada —
    // e quem descobriria seria o cliente pagante. Quem reabre é entrega de verdade.
    $saude->registrar('cnd_federal', new RespostaProvider(
        'fatal', 0, [], 'O CNPJ / CPF informado é inválido.',
        billable: false, origemRespondeu: true,
    ), '44444444000191');

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);
});

it('sucesso de verdade continua reabrindo a fonte', function () {
    $saude = app(FonteSaudeService::class);

    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), $cnpj);
    }

    $saude->registrar('cnd_federal', new RespostaProvider('sucesso', 200, ['ok' => true]), '44444444000191');

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('entrega com origemRespondeu=true REABRE a fonte (PDPJ, PJe, Projudi afirmam a flag no sucesso)', function (string $desfecho) {
    $saude = app(FonteSaudeService::class);

    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaDeOrigem(), $cnpj);
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);

    // A flag só deixa NEUTRA a recusa do alvo. Em 15/12/2026, 31 fontes de processos seguiam
    // `degradado` desde novembro respondendo normal (TJGO: 60 de 73 chamadas boas), porque o
    // provider marca a flag também na entrega e o sucesso era descartado como neutro.
    $saude->registrar('cnd_federal', new RespostaProvider(
        $desfecho, 200, ['data' => [[]]], null,
        billable: false, origemRespondeu: true,
    ), '44444444000191');

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
})->with(['sucesso', 'nao_encontrado', 'indeterminado']);

// ─────────────────────────────────────────────────────────────────────────────
// Alvo ruim não derruba fonte (2026-09-15)
//
// `cadastro` (minhareceita) ficou 31 h fora da venda porque 4 documentos inválidos voltaram `400`
// às 04:00 de 14/09. O caminho neutro já existia, mas dependia de o PROVIDER declarar
// `origemRespondeu` — e só 1 dos 9 providers que emitem `erro_participante` declarava.
// ─────────────────────────────────────────────────────────────────────────────

it('NÃO derruba a fonte quando o provider recusa o ALVO sem faturar', function () {
    $saude = app(FonteSaudeService::class);

    // Provider gratuito: `billable` é sempre false e `origemRespondeu` não é declarado. O status
    // já diz tudo — o defeito é do dado do alvo, não da origem.
    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar(
            'cnd_federal',
            new RespostaProvider('erro_participante', 400, [], 'CNPJ inválido', billable: false),
            $cnpj,
        );
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('recusa de ALVO também não REABRE uma fonte já fora', function () {
    $saude = app(FonteSaudeService::class);
    IntegracaoStatus::where('chave', 'cnd_federal')->update(['status' => IntegracaoStatus::STATUS_FORA]);
    Cache::forget(IntegracaoStatus::CACHE_KEY_ESTADOS);
    FonteSaudeService::esquecerMemo();

    $saude->registrar(
        'cnd_federal',
        new RespostaProvider('erro_participante', 400, [], 'CNPJ inválido', billable: false),
        '11111111000191',
    );

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);
});

// ─────────────────────────────────────────────────────────────────────────────
// Confirmar antes de alarmar
//
// Medido em 2026-09-15 sobre os 7 episódios de `fora` já fechados: 18 s, depois 19 min, 2,5 h, 3 h,
// 3,8 h, 4 h e 13 h. Nada nunca se curou entre 18 s e 19 min — o atraso de confirmação cai dentro
// de um buraco de 3 ordens de grandeza e separa "piscou" de "quebrou" sem ambiguidade.
// ─────────────────────────────────────────────────────────────────────────────

it('não avisa o admin no INSTANTE da queda — agenda a confirmação', function () {
    \Illuminate\Support\Facades\Notification::fake();
    \Illuminate\Support\Facades\Queue::fake();
    \App\Models\User::factory()->create(['is_admin' => true]);

    $saude = app(FonteSaudeService::class);
    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaDeOrigem(615), $cnpj);
    }

    \Illuminate\Support\Facades\Notification::assertNothingSent();
    \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\ConfirmarFonteForaJob::class);
});

it('avisa quando a confirmação encontra a fonte AINDA fora', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $admin = \App\Models\User::factory()->create(['is_admin' => true]);

    IntegracaoStatus::where('chave', 'cnd_federal')->update([
        'status' => IntegracaoStatus::STATUS_FORA,
        'motivo_auto' => '3 alvos distintos falharam em 10 min (códigos 615/615/615).',
    ]);

    (new \App\Jobs\ConfirmarFonteForaJob('cnd_federal', '3 alvos distintos falharam em 10 min (códigos 615/615/615).'))
        ->handle(app(FonteSaudeService::class));

    \Illuminate\Support\Facades\Notification::assertSentTo($admin, \App\Notifications\FonteIndisponivelAdmin::class);
});

it('CALA quando a fonte voltou antes da confirmação — foi só uma piscada', function () {
    \Illuminate\Support\Facades\Notification::fake();
    \App\Models\User::factory()->create(['is_admin' => true]);

    // A linha está operacional: a fonte caiu e voltou dentro do atraso (o caso do `bcb_valores_receber`,
    // 18 s no ar de novo, que gerou e-mail sem nada a fazer).
    (new \App\Jobs\ConfirmarFonteForaJob('cnd_federal', '3 alvos distintos falharam em 10 min.'))
        ->handle(app(FonteSaudeService::class));

    \Illuminate\Support\Facades\Notification::assertNothingSent();
});

it('avisa NA HORA quando o código é permanente — não se cura por espera', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $admin = \App\Models\User::factory()->create(['is_admin' => true]);

    app(FonteSaudeService::class)->registrar(
        'cnd_federal',
        new RespostaProvider('fatal', 603, [], 'não habilitado', billable: false),
        '11111111000191',
    );

    \Illuminate\Support\Facades\Notification::assertSentTo($admin, \App\Notifications\FonteIndisponivelAdmin::class);
});

// ─────────────────────────────────────────────────────────────────────────────
// Fechar o ciclo
// ─────────────────────────────────────────────────────────────────────────────

it('avisa que a fonte VOLTOU, se a saída chegou a ser anunciada', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $admin = \App\Models\User::factory()->create(['is_admin' => true]);

    IntegracaoStatus::where('chave', 'cnd_federal')->update(['status' => IntegracaoStatus::STATUS_FORA]);
    Cache::forget(IntegracaoStatus::CACHE_KEY_ESTADOS);
    FonteSaudeService::esquecerMemo();
    Cache::put('fonte_saude:alertado:cnd_federal', now()->subHours(3)->toIso8601String(), 86400);

    app(FonteSaudeService::class)->registrar('cnd_federal', new RespostaProvider('sucesso', 200, [], null, billable: true), '11111111000191');

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
    \Illuminate\Support\Facades\Notification::assertSentTo($admin, \App\Notifications\FonteVoltouAdmin::class);
});

it('NÃO avisa o retorno de uma queda que nunca foi anunciada', function () {
    \Illuminate\Support\Facades\Notification::fake();
    \App\Models\User::factory()->create(['is_admin' => true]);

    IntegracaoStatus::where('chave', 'cnd_federal')->update(['status' => IntegracaoStatus::STATUS_FORA]);
    Cache::forget(IntegracaoStatus::CACHE_KEY_ESTADOS);
    FonteSaudeService::esquecerMemo();

    app(FonteSaudeService::class)->registrar('cnd_federal', new RespostaProvider('sucesso', 200, [], null, billable: true), '11111111000191');

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
    \Illuminate\Support\Facades\Notification::assertNotSentTo(
        \App\Models\User::where('is_admin', true)->get(),
        \App\Notifications\FonteVoltouAdmin::class,
    );
});

// ─────────────────────────────────────────────────────────────────────────────
// Evidência expira — fonte não fica presa em `fora` para sempre
//
// `cadastro` provou o buraco: quem reabre é o primeiro sucesso, mas estando `fora` ninguém chama.
// Sem pendência a retestar, a fonte ficava presa indefinidamente (31 h, e contando).
// ─────────────────────────────────────────────────────────────────────────────

function derrubarPorVoto(string $fonte = 'cnd_federal', ?string $motivo = null, int $minutosAtras = 600): void
{
    IntegracaoStatus::where('chave', $fonte)->update([
        'status' => IntegracaoStatus::STATUS_FORA,
        'origem' => IntegracaoStatus::ORIGEM_AUTO,
        'motivo_auto' => $motivo ?? '3 alvos distintos falharam em 10 min (códigos 400/400/400).',
        'detectado_em' => now()->subMinutes($minutosAtras),
    ]);

    Cache::forget(IntegracaoStatus::CACHE_KEY_ESTADOS);
    FonteSaudeService::esquecerMemo();
}

it('devolve à venda a fonte fora sem sinal novo além da janela', function () {
    derrubarPorVoto();

    expect(app(FonteSaudeService::class)->expirarEvidencia())->toBe(1);
    expect(statusDa())->toBe(IntegracaoStatus::STATUS_DEGRADADO);
});

it('não expira fonte cuja evidência ainda é recente', function () {
    derrubarPorVoto(minutosAtras: 5);

    expect(app(FonteSaudeService::class)->expirarEvidencia())->toBe(0);
    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);
});

it('NUNCA expira queda por código permanente — ela é verdadeira', function () {
    derrubarPorVoto(motivo: 'Código 603 (permanente): endpoint indisponível na conta do provedor.');

    expect(app(FonteSaudeService::class)->expirarEvidencia())->toBe(0);
    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);
});

it('NUNCA expira queda declarada pelo canário — forma quebrada não melhora sozinha', function () {
    derrubarPorVoto(motivo: FonteSaudeService::MOTIVO_CANARIO.'FORMA_INESPERADA');

    expect(app(FonteSaudeService::class)->expirarEvidencia())->toBe(0);
    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);
});

it('NUNCA expira queda por mensalidade vencida — o plano não se paga sozinho', function () {
    derrubarPorVoto(motivo: FonteSaudeService::MOTIVO_MENSALIDADE.'plano expirou');

    expect(app(FonteSaudeService::class)->expirarEvidencia())->toBe(0);
    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);
});

it('não toca em linha sob decisão do admin', function () {
    derrubarPorVoto();
    IntegracaoStatus::where('chave', 'cnd_federal')->update(['origem' => IntegracaoStatus::ORIGEM_MANUAL]);
    Cache::forget(IntegracaoStatus::CACHE_KEY_ESTADOS);
    FonteSaudeService::esquecerMemo();

    expect(app(FonteSaudeService::class)->expirarEvidencia())->toBe(0);
    expect(statusDa())->toBe(IntegracaoStatus::STATUS_FORA);
});

// ─────────────────────────────────────────────────────────────────────────────
// Pedido ACEITO não é desfecho (2026-10-20)
//
// A Pesquisa Prévia só enfileira no `consultar()` e devolve `retry`/`202` ("pedido aceito, o
// resultado chega depois"). Esse 202 entrava como voto de queda: cada corrida de 3 pedidos em
// 60 min publicava `degradado`, e como a entrega chega por outro caminho, nenhum sucesso vinha
// reabrir — `pesquisa_previa_bens` ficou degradada de 09/10 a 20/10 com o pedido #29 respondido.
// ─────────────────────────────────────────────────────────────────────────────

it('NÃO derruba a fonte com pedidos ACEITOS (202) — o desfecho ainda não existe', function () {
    $saude = app(FonteSaudeService::class);

    foreach (['11111111000191', '22222222000191', '33333333000191', '11111111000191'] as $cnpj) {
        $saude->registrar('cnd_federal', new RespostaProvider(
            'retry', 202, ['pedido_id' => 1], 'Pedido aceito e na fila do ONR.', billable: false,
        ), $cnpj);
    }

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_OPERACIONAL)
        ->and(Cache::get('fonte_saude:votos:cnd_federal', []))->toBe([]);
});

it('pedido ACEITO também não REABRE fonte degradada — não é prova de entrega', function () {
    $saude = app(FonteSaudeService::class);
    IntegracaoStatus::where('chave', 'cnd_federal')->update(['status' => IntegracaoStatus::STATUS_DEGRADADO]);
    Cache::forget(IntegracaoStatus::CACHE_KEY_ESTADOS);
    FonteSaudeService::esquecerMemo();

    $saude->registrar('cnd_federal', new RespostaProvider(
        'retry', 202, ['pedido_id' => 1], 'Pedido aceito e na fila do ONR.', billable: false,
    ), '11111111000191');

    expect(statusDa())->toBe(IntegracaoStatus::STATUS_DEGRADADO);
});
