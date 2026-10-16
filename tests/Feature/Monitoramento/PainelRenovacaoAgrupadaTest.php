<?php

use App\Models\Certidao;
use App\Models\MonitoramentoAssinatura;
use App\Models\Participante;
use App\Models\User;
use App\Support\Monitoramento\RenovacaoCertidao;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

/*
 * Renovações de certidão do MESMO alvo saem numa ficha só do painel, uma linha por certidão.
 * Cada renovação é uma assinatura: uma ficha por assinatura repetia a empresa três vezes, com o
 * mesmo texto genérico e "1 item" em cada.
 * docs/produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('certidoes.renovacao.habilitada', true);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
});

function praAlvo(User $user, string $doc = '11222333000181', string $nome = 'ACME LTDA'): Participante
{
    return Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => $doc, 'uf' => 'SP', 'razao_social' => $nome]);
}

function praLigar(User $user, Participante $p, string $tipo, string $status, string $valida): MonitoramentoAssinatura
{
    $c = Certidao::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $p->documento, 'tipo' => $tipo, 'status' => $status,
        'emitida_em' => now()->subDays(5)->toDateString(), 'valida_ate' => $valida,
    ]);

    return app(RenovacaoCertidao::class)->ligar($c);
}

/** Acompanhar até emitir: a origem não emitiu, não há certidão em mãos. */
function praSemEmissao(User $user, Participante $p): MonitoramentoAssinatura
{
    return MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'fontes' => ['cnd_federal'],
        'modo' => MonitoramentoAssinatura::MODO_VENCIMENTO, 'status' => 'ativo',
        'frequencia_dias' => 30, 'proxima_execucao_em' => now()->addDays(30),
    ]);
}

/** Fichas da carteira — o atributo também aparece nos seletores do JS da página. */
function praFichas(string $html): int
{
    return preg_match_all('/<article[^>]*\sdata-mon-item[\s>]/', $html);
}

/** @return array{0: MonitoramentoAssinatura, 1: MonitoramentoAssinatura, 2: MonitoramentoAssinatura} */
function praTres(User $user, Participante $p): array
{
    return [
        praLigar($user, $p, 'certidao_stj', 'Negativa', now()->addMonths(2)->toDateString()),
        praLigar($user, $p, 'certidao_trf', 'Positiva', now()->addMonths(5)->toDateString()),
        praSemEmissao($user, $p),
    ];
}

it('três renovações da mesma empresa saem numa ficha só, uma linha por certidão', function () {
    $user = User::factory()->create();
    [$stj, $trf, $cnd] = praTres($user, praAlvo($user));

    $html = actingAs($user)->get('/app/monitoramento')->assertOk()->getContent();

    expect(praFichas($html))->toBe(1)
        ->and(substr_count($html, 'data-renovacao-item='))->toBe(3)
        ->and($html)->toContain('data-renovacao-item="'.$stj->id.'"')
        ->toContain('data-renovacao-item="'.$trf->id.'"')
        ->toContain('data-renovacao-item="'.$cnd->id.'"')
        ->toContain('3 certidões');
});

it('cada linha diz o que fazemos com aquela certidão', function () {
    $user = User::factory()->create();
    praTres($user, praAlvo($user));

    $html = actingAs($user)->get('/app/monitoramento')->assertOk()->getContent();

    expect($html)->toContain('Renova antes de vencer')
        ->toContain('Acompanha até regularizar')
        ->toContain('Tenta emitir de novo')
        // O texto que explicava os três casos de uma vez, repetido em cada ficha, sai.
        ->not->toContain('Com apontamento, consultamos a cada')
        // "Primeira leitura" e "comparar" são do monitoramento por frequência.
        ->not->toContain('A primeira leitura criará a referência');
});

it('empresas diferentes continuam em fichas diferentes', function () {
    $user = User::factory()->create();
    praLigar($user, praAlvo($user), 'certidao_stj', 'Negativa', now()->addMonths(2)->toDateString());
    praLigar($user, praAlvo($user, '33000167000101', 'BETA SA'), 'certidao_stj', 'Negativa', now()->addMonths(2)->toDateString());

    $html = actingAs($user)->get('/app/monitoramento')->assertOk()->getContent();

    expect(praFichas($html))->toBe(2)
        ->and(substr_count($html, 'data-renovacao-item='))->toBe(2);
});

it('monitoramento por frequência da mesma empresa fica na ficha dele', function () {
    $user = User::factory()->create();
    $p = praAlvo($user);
    praTres($user, $p);
    MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'fontes' => ['cnd_federal'],
        'status' => 'ativo', 'frequencia' => 'mensal', 'frequencia_dias' => 30, 'proxima_execucao_em' => now()->addDays(3),
    ]);

    $html = actingAs($user)->get('/app/monitoramento')->assertOk()->getContent();

    expect(praFichas($html))->toBe(2)
        ->and(substr_count($html, 'data-renovacao-item='))->toBe(3);
});

it('cada linha tem as próprias ações, e a ficha desliga todas de uma vez', function () {
    $user = User::factory()->create();
    [$stj, $trf, $cnd] = praTres($user, praAlvo($user));

    $html = actingAs($user)->get('/app/monitoramento')->assertOk()->getContent();

    foreach ([$stj, $trf, $cnd] as $a) {
        expect($html)->toContain(route('app.monitoramento.assinatura.cancelar', ['id' => $a->id]))
            ->toContain(route('app.monitoramento.assinatura.pausar', ['id' => $a->id]));
    }
    expect($html)->toContain('Desligar todas')->toContain('Pausar todas');
});

it('linha pausada diz o motivo e oferece reativar; a ficha segue ativa pelas outras', function () {
    $user = User::factory()->create();
    [$stj] = praTres($user, praAlvo($user));
    $stj->update(['status' => 'pausado', 'pausada_motivo' => 'falhas']);

    $html = actingAs($user)->get('/app/monitoramento')->assertOk()->getContent();

    expect($html)->toContain(route('app.monitoramento.assinatura.reativar', ['id' => $stj->id]))
        ->toContain('Pausada após falhas seguidas')
        ->toContain('data-mon-estado="ativo"');
});

it('o topo conta empresas acompanhadas, não assinaturas', function () {
    $user = User::factory()->create();
    praTres($user, praAlvo($user));

    $html = actingAs($user)->get('/app/monitoramento')->assertOk()->getContent();

    expect($html)->toMatch('#Acompanhados</span>\s*<span[^>]*>1</span>#')
        ->toMatch('#Em funcionamento</span>\s*<span[^>]*>1</span>#');
});
