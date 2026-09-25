<?php

use App\Models\ConsultaPendencia;
use App\Models\IntegracaoStatus;
use App\Models\User;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\Saude\PendenciaService;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    $this->user = User::factory()->create();
});

function resultado(string $status, ?bool $billable, ?int $codigo): ResultadoFonte
{
    return new ResultadoFonte('cnd_federal', [], $status, 1.0, null, $billable, $codigo);
}

it('falha NÃO faturada por origem é pendurável', function () {
    expect(resultado('retry', false, 615)->ehPenduravel())->toBeTrue();
    expect(resultado('retry', false, 605)->ehPenduravel())->toBeTrue();
    expect(resultado('retry', false, 613)->ehPenduravel())->toBeTrue();
});

it('nenhum código FATAL é pendurável — a classe inteira exige mão humana', function () {
    // 🔴 Revisto em 2026-09-14. A versão anterior deste teste afirmava que `fatal` + 604 PENDURA,
    // por usar `billable=false` como sinônimo de "culpa da origem". Não é: `billable` só separa
    // quem PAGOU a chamada. Conferido um a um contra a tabela de docs/provedores/infosimples/README.md
    // — 601 credencial, 602 slug, 603 autorização, 604 integração, 606/607 param nosso, 617
    // escalar ao prestador, 621 comprovante, 622 loop —, a coluna "Tratamento" de TODOS diz
    // "corrigir X" ou "não repetir". Nenhum vira `200` porque o relógio andou.
    //
    // Pendurar isso segurava o dinheiro do cliente por 63 h e, pior, dava à sonda um alvo eterno:
    // na CNDT (2026-09-14) foram 5 documentos de DV inválido rodiziando o dia inteiro, cada volta
    // derrubando a fonte para a base toda. Estornar na hora é o desfecho honesto.
    foreach ([601, 602, 603, 604, 606, 607, 617, 621, 622] as $codigo) {
        expect(resultado('fatal', false, $codigo)->ehPenduravel())
            ->toBeFalse("fatal {$codigo} não pode pendurar");
    }
});

it('falha FATURADA não é pendurável — a origem respondeu, o problema é do alvo', function () {
    foreach ([606, 607, 608, 619, 620] as $codigo) {
        expect(resultado('fatal', true, $codigo)->ehPenduravel())->toBeFalse();
    }
});

it('código permanente não é pendurável — não se cura por sonda', function () {
    expect(resultado('fatal', false, 602)->ehPenduravel())->toBeFalse();
    expect(resultado('fatal', false, 603)->ehPenduravel())->toBeFalse();
});

it('sucesso nunca é pendurável', function () {
    expect(resultado('sucesso', true, 200)->ehPenduravel())->toBeFalse();
    expect(resultado('nao_encontrado', true, 612)->ehPenduravel())->toBeFalse();
});

it('pendurar retém o valor sem estornar e agenda o primeiro reteste', function () {
    $saldoAntes = app(SaldoService::class)->getBalance($this->user);

    $p = app(PendenciaService::class)->pendurar(
        userId: $this->user->id, loteId: 1, fonte: 'cnd_federal',
        alvoTipo: 'participante', alvoId: 7, alvoDocumento: '11222333000181',
        valorRetido: 3.50, codigo: 615, mensagem: 'origem fora',
    );

    expect($p->status)->toBe(ConsultaPendencia::STATUS_AGUARDANDO)
        ->and((float) $p->valor_retido)->toBe(3.50)
        ->and($p->proximo_reteste_em)->not->toBeNull()
        ->and($p->expira_em)->not->toBeNull();

    // Retenção NÃO devolve dinheiro — é justamente o oposto do estorno.
    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes);
});

it('pendurar é idempotente por (lote, alvo, fonte) — retry do job não duplica retenção', function () {
    $servico = app(PendenciaService::class);

    foreach ([1, 2, 3] as $_) {
        $servico->pendurar(
            userId: $this->user->id, loteId: 1, fonte: 'cnd_federal',
            alvoTipo: 'participante', alvoId: 7, alvoDocumento: '11222333000181',
            valorRetido: 3.50, codigo: 615, mensagem: null,
        );
    }

    expect(ConsultaPendencia::count())->toBe(1)
        ->and((float) ConsultaPendencia::sum('valor_retido'))->toBe(3.50);
});

it('o teto de retenção é uniforme e vem da escada', function () {
    // 5+30+60+120+240+480+960+1920 = 3815 min ≈ 63,6 h
    expect(ConsultaPendencia::tetoMinutos())->toBe(3815);
});

it('reagendar sobe a escada e estorna quando ela acaba', function () {
    $servico = app(PendenciaService::class);
    $saldoAntes = app(SaldoService::class)->getBalance($this->user);

    $p = $servico->pendurar(
        userId: $this->user->id, loteId: 1, fonte: 'cnd_federal',
        alvoTipo: 'participante', alvoId: 7, alvoDocumento: null,
        valorRetido: 2.00, codigo: 615, mensagem: null,
    );

    // 8 degraus na escada: o 8º reagendamento não tem próximo e vira falha conclusiva.
    for ($i = 0; $i < 8; $i++) {
        $servico->reagendar($p->fresh(), 615, 'ainda fora');
    }

    $p = $p->fresh();
    expect($p->status)->toBe(ConsultaPendencia::STATUS_ESTORNADA);
    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes + 2.00);
});

it('entregar mantém a cobrança — nenhum lançamento novo', function () {
    $servico = app(PendenciaService::class);
    $saldoAntes = app(SaldoService::class)->getBalance($this->user);

    $p = $servico->pendurar(
        userId: $this->user->id, loteId: 1, fonte: 'cnd_federal',
        alvoTipo: 'participante', alvoId: 7, alvoDocumento: null,
        valorRetido: 2.00, codigo: 615, mensagem: null,
    );
    $servico->marcarEntregue($p);

    expect($p->fresh()->status)->toBe(ConsultaPendencia::STATUS_ENTREGUE);
    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes);
});

it('estornar duas vezes não paga em dobro', function () {
    $servico = app(PendenciaService::class);
    $saldoAntes = app(SaldoService::class)->getBalance($this->user);

    $p = $servico->pendurar(
        userId: $this->user->id, loteId: 1, fonte: 'cnd_federal',
        alvoTipo: 'participante', alvoId: 7, alvoDocumento: null,
        valorRetido: 5.00, codigo: 615, mensagem: null,
    );

    $servico->estornar($p, 'primeira');
    $servico->estornar($p->fresh(), 'segunda');

    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes + 5.00);
});

it('fonte com breaker aberto sai da fila normal e vira UMA sonda', function () {
    IntegracaoStatus::create([
        'chave' => 'cnd_federal', 'nome' => 'CND Federal', 'grupo' => 'consultas',
        'familia' => 'fiscal', 'ordem' => 1, 'status' => IntegracaoStatus::STATUS_FORA,
        'origem' => IntegracaoStatus::ORIGEM_AUTO,
    ]);

    $servico = app(PendenciaService::class);
    // 5 pendências da MESMA fonte morta, todas vencidas.
    foreach (range(1, 5) as $i) {
        $p = $servico->pendurar(
            userId: $this->user->id, loteId: 1, fonte: 'cnd_federal',
            alvoTipo: 'participante', alvoId: $i, alvoDocumento: null,
            valorRetido: 1.00, codigo: 615, mensagem: null,
        );
        $p->update(['proximo_reteste_em' => now()->subMinute()]);
    }

    // Sem o congelamento, seriam 5 chamadas pagas por ciclo numa origem sabidamente fora.
    expect($servico->paraReprocessar())->toHaveCount(0);
    expect($servico->sondas())->toHaveCount(1);
});

it('fonte saudável reprocessa normalmente, uma escada por pendência', function () {
    IntegracaoStatus::create([
        'chave' => 'cnd_federal', 'nome' => 'CND Federal', 'grupo' => 'consultas',
        'familia' => 'fiscal', 'ordem' => 1, 'status' => IntegracaoStatus::STATUS_OPERACIONAL,
        'origem' => IntegracaoStatus::ORIGEM_AUTO,
    ]);

    $servico = app(PendenciaService::class);
    foreach (range(1, 3) as $i) {
        $p = $servico->pendurar(
            userId: $this->user->id, loteId: 1, fonte: 'cnd_federal',
            alvoTipo: 'participante', alvoId: $i, alvoDocumento: null,
            valorRetido: 1.00, codigo: 600, mensagem: null,
        );
        $p->update(['proximo_reteste_em' => now()->subMinute()]);
    }

    expect($servico->paraReprocessar())->toHaveCount(3);
    expect($servico->sondas())->toHaveCount(0);
});

it('pendência com reteste no futuro não é processada', function () {
    app(PendenciaService::class)->pendurar(
        userId: $this->user->id, loteId: 1, fonte: 'cnd_federal',
        alvoTipo: 'participante', alvoId: 7, alvoDocumento: null,
        valorRetido: 1.00, codigo: 600, mensagem: null,
    );

    expect(app(PendenciaService::class)->paraReprocessar())->toHaveCount(0);
});

it('o comando estorna pendência expirada mesmo com a fonte ainda fora', function () {
    IntegracaoStatus::create([
        'chave' => 'cnd_federal', 'nome' => 'CND Federal', 'grupo' => 'consultas',
        'familia' => 'fiscal', 'ordem' => 1, 'status' => IntegracaoStatus::STATUS_FORA,
        'origem' => IntegracaoStatus::ORIGEM_AUTO,
    ]);

    $saldoAntes = app(SaldoService::class)->getBalance($this->user);

    $p = app(PendenciaService::class)->pendurar(
        userId: $this->user->id, loteId: 1, fonte: 'cnd_federal',
        alvoTipo: 'participante', alvoId: 7, alvoDocumento: null,
        valorRetido: 4.00, codigo: 615, mensagem: null,
    );
    // Sem isto, a sonda seguraria o dinheiro do cliente indefinidamente.
    $p->update(['expira_em' => now()->subHour(), 'proximo_reteste_em' => now()->subHour()]);

    $this->artisan('consultas:reprocessar-pendencias')->assertSuccessful();

    expect($p->fresh()->status)->toBe(ConsultaPendencia::STATUS_ESTORNADA);
    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes + 4.00);
});

it('tipo sem handler registrado estorna em vez de segurar o dinheiro', function () {
    $p = app(PendenciaService::class)->pendurar(
        userId: $this->user->id, loteId: 1, fonte: 'cnd_federal',
        alvoTipo: 'participante', alvoId: 7, alvoDocumento: null,
        valorRetido: 1.00, codigo: 600, mensagem: null,
        tipo: 'feature_inexistente',
    );
    $p->update(['proximo_reteste_em' => now()->subMinute()]);

    $this->artisan('consultas:reprocessar-pendencias')->assertSuccessful();

    expect($p->fresh()->status)->toBe(ConsultaPendencia::STATUS_ESTORNADA);
});

it('total retido soma só o que está aguardando', function () {
    $servico = app(PendenciaService::class);

    $a = $servico->pendurar($this->user->id, 1, 'cnd_federal', 'participante', 1, null, 2.00, 600, null);
    $b = $servico->pendurar($this->user->id, 1, 'cndt', 'participante', 1, null, 3.00, 600, null);
    $servico->marcarEntregue($a);

    expect($servico->totalRetido())->toBe(3.00);
});

it('não ressuscita pendência já encerrada — não retém valor liquidado duas vezes', function () {
    $servico = app(PendenciaService::class);

    $p = $servico->pendurar(
        userId: $this->user->id, loteId: 1, fonte: 'cnd_federal',
        alvoTipo: 'participante', alvoId: 7, alvoDocumento: null,
        valorRetido: 2.00, codigo: 615, mensagem: null,
    );
    $servico->marcarEntregue($p);

    // Job re-executado depois da entrega (worker morto/reprocessado).
    $servico->pendurar(
        userId: $this->user->id, loteId: 1, fonte: 'cnd_federal',
        alvoTipo: 'participante', alvoId: 7, alvoDocumento: null,
        valorRetido: 2.00, codigo: 615, mensagem: null,
    );

    expect($p->fresh()->status)->toBe(ConsultaPendencia::STATUS_ENTREGUE)
        ->and(ConsultaPendencia::count())->toBe(1);
});

it('a sonda tem teto por ciclo — provedor inteiro fora não vira dezenas de chamadas/min', function () {
    foreach (range(1, 30) as $i) {
        IntegracaoStatus::create([
            'chave' => "fonte_{$i}", 'nome' => "Fonte {$i}", 'grupo' => 'consultas',
            'familia' => 'fiscal', 'ordem' => $i, 'status' => IntegracaoStatus::STATUS_FORA,
            'origem' => IntegracaoStatus::ORIGEM_AUTO,
        ]);

        $p = app(PendenciaService::class)->pendurar(
            userId: $this->user->id, loteId: 1, fonte: "fonte_{$i}",
            alvoTipo: 'participante', alvoId: $i, alvoDocumento: null,
            valorRetido: 1.00, codigo: 615, mensagem: null,
        );
        $p->update(['proximo_reteste_em' => now()->subMinute()]);
    }

    expect(app(PendenciaService::class)->sondas())->toHaveCount(20);
});

/**
 * O último degrau (1920 min) somado ao atraso acumulado dos ciclos caía DEPOIS de `expira_em`, e o
 * `estornarExpiradas()` do comando roda antes do reteste: a 8ª tentativa nunca acontecia. O
 * reagendamento é travado um minuto antes do prazo.
 */
it('reagendar nunca marca o próximo reteste para depois do prazo', function () {
    $servico = app(PendenciaService::class);

    $p = $servico->pendurar(
        userId: $this->user->id, loteId: 1, fonte: 'cnd_federal',
        alvoTipo: 'participante', alvoId: 7, alvoDocumento: null,
        valorRetido: 2.00, codigo: 615, mensagem: null,
    );
    $p->update(['tentativas' => 6, 'expira_em' => now()->addMinutes(100)]);

    $servico->reagendar($p->fresh(), 615, 'ainda fora');

    $p = $p->fresh();
    expect($p->status)->toBe(ConsultaPendencia::STATUS_AGUARDANDO)
        ->and($p->proximo_reteste_em->lessThan($p->expira_em))->toBeTrue();
});
