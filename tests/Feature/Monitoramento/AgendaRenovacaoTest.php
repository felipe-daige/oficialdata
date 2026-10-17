<?php

use App\Models\Certidao;
use App\Support\Monitoramento\AgendaRenovacao;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Certidão em memória: a agenda só lê tipo, emissão e validade. */
function raCertidao(string $tipo, string $emitida, string $valida): Certidao
{
    return new Certidao(['tipo' => $tipo, 'emitida_em' => $emitida, 'valida_ate' => $valida]);
}

function raAgora(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-10-14 13:00:00', 'UTC'); // quarta, 10:00 em SP
}

it('instantânea: 3 dias úteis antes, pulando feriado nacional, às 10h de SP', function () {
    // Vence segunda 23/11/2026. Sexta 20/11 é feriado (Consciência Negra): 19, 18, 17.
    $c = raCertidao('certidao_stj', '2026-05-27', '2026-11-23');

    expect(app(AgendaRenovacao::class)->proximaExecucao($c, raAgora())->toIso8601String())
        ->toBe('2026-11-17T13:00:00+00:00');
});

it('assíncrona (duas etapas): 8 dias úteis antes', function () {
    // Vence quinta 03/12/2026: 02, 01, 30/11, 27, 26, 25, 24, 23.
    $c = raCertidao('certidao_tjsp', '2026-06-06', '2026-12-03');

    expect(app(AgendaRenovacao::class)->proximaExecucao($c, raAgora())->toIso8601String())
        ->toBe('2026-11-23T13:00:00+00:00');
});

it('assíncrona por e-mail também conta 8', function () {
    expect(app(AgendaRenovacao::class)->antecedenciaDiasUteis('certidao_trf'))->toBe(8)
        ->and(app(AgendaRenovacao::class)->antecedenciaDiasUteis('certidao_stj'))->toBe(3);
});

it('override por fonte no config manda', function () {
    config()->set('certidoes.renovacao.antecedencia_por_fonte.certidao_stj', 5);

    expect(app(AgendaRenovacao::class)->antecedenciaDiasUteis('certidao_stj'))->toBe(5);
});

it('teto de 25% da validade segura a certidão curta', function () {
    // 30 dias de validade → teto 7 corridos → não antes de quinta 26/11 (8 úteis daria 23/11).
    $c = raCertidao('certidao_tjsp', '2026-11-03', '2026-12-03');

    expect(app(AgendaRenovacao::class)->proximaExecucao($c, raAgora())->toIso8601String())
        ->toBe('2026-11-26T13:00:00+00:00');
});

it('feriado móvel: Sexta-feira Santa de 2027 não conta', function () {
    // Vence terça 30/03/2027: 29, (26 é Sexta Santa), 25, 24.
    $c = raCertidao('certidao_stj', '2026-10-01', '2027-03-30');

    expect(app(AgendaRenovacao::class)->proximaExecucao($c, raAgora())->toIso8601String())
        ->toBe('2027-03-24T13:00:00+00:00');
});

it('data já passada cai no próximo horário útil, com 1 hora de folga', function () {
    // Vence quinta 15/10/2026; 3 úteis antes seria 09/10 (12/10 é feriado) — já passou.
    $c = raCertidao('certidao_stj', '2026-04-18', '2026-10-15');

    expect(app(AgendaRenovacao::class)->proximaExecucao($c, raAgora())->toIso8601String())
        ->toBe('2026-10-14T14:00:00+00:00');
});

it('data passada numa sexta à noite vai para segunda 9h', function () {
    $c = raCertidao('certidao_stj', '2026-04-18', '2026-10-15');
    $sextaNoite = CarbonImmutable::parse('2026-10-16 23:00:00', 'UTC'); // 20h em SP

    expect(app(AgendaRenovacao::class)->proximaExecucao($c, $sextaNoite)->toIso8601String())
        ->toBe('2026-10-19T12:00:00+00:00');
});

it('sem validade não agenda', function () {
    $c = new Certidao(['tipo' => 'certidao_stj', 'emitida_em' => '2026-10-01', 'valida_ate' => null]);

    expect(app(AgendaRenovacao::class)->proximaExecucao($c, raAgora()))->toBeNull();
});

it('próximo dia útil é amanhã 10h, ou segunda quando hoje é sexta', function () {
    $agenda = app(AgendaRenovacao::class);

    expect($agenda->proximoDiaUtil(raAgora())->toIso8601String())->toBe('2026-10-15T13:00:00+00:00')
        ->and($agenda->proximoDiaUtil(CarbonImmutable::parse('2026-10-16 15:00:00', 'UTC'))->toIso8601String())
        ->toBe('2026-10-19T13:00:00+00:00');
});

it('ciclo em dias = validade da certidão, 30 sem emissão', function () {
    expect(app(AgendaRenovacao::class)->cicloDias(raCertidao('certidao_stj', '2026-05-27', '2026-11-23')))->toBe(180)
        ->and(app(AgendaRenovacao::class)->cicloDias(new Certidao(['tipo' => 'x', 'valida_ate' => '2026-11-23'])))->toBe(30);
});

it('CRF regular só renova no primeiro dia útil depois do vencimento', function () {
    $c = raCertidao('crf_fgts', '2026-10-05', '2026-11-03');
    $c->status = 'Regular';
    expect(app(AgendaRenovacao::class)->proximaExecucao($c, raAgora())->toIso8601String())
        ->toBe('2026-11-04T13:00:00+00:00');
});

it('CRF que vence na véspera de feriado e fim de semana espera o próximo útil', function () {
    $c = raCertidao('crf_fgts', '2026-10-20', '2026-11-19');
    $c->status = 'Regular';
    expect(app(AgendaRenovacao::class)->proximaExecucao($c, raAgora())->toIso8601String())
        ->toBe('2026-11-23T13:00:00+00:00');
});
