<?php

use App\Models\ConsultaLote;
use App\Models\Participante;
use App\Models\SaldoTransacao;
use App\Models\SubscriptionPlan;
use App\Services\Accounts\CotaMembroService;
use App\Services\Admin\TrilhaConsultasService;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Services\SaldoService;
use App\Support\AccountContext;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * 🔴 O débito da consulta acontece ANTES do lote existir (o lote é o comprovante do que foi
 * cobrado), então a linha do ledger nascia com `source_type` nulo — órfã. Duas coisas quebravam
 * em silêncio por causa disso:
 *
 *   1. a trilha do admin (`/app/admin/consultas`) descobre o EXECUTOR de um lote pelo ledger,
 *      e sem a amarra nenhum assento aparecia: a consulta ficava creditada só ao dono da conta,
 *      que talvez nem estivesse na frente do computador;
 *   2. o estorno herda o ator procurando o débito DE MESMA ORIGEM (`SaldoService`), e sem
 *      origem no débito ele caía com ator nulo — devolvendo dinheiro ao caixa sem devolver
 *      COTA a ninguém, de modo que o membro pagava pela fonte que caiu.
 *
 * Medido em produção em 2026-09-12: 11 consultas de 3 assentos (contas 35 e 37) invisíveis na
 * trilha, e o estorno do lote #570 com `actor_user_id` nulo.
 */
beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
    // Desde 16/12/2026 a cota especial do mês cobre a CNDT da revenda no Profissional, e o lote
    // sairia a R$ 0, sem linha no ledger. Estes testes são sobre o débito: a especial fica zerada.
    $plano = SubscriptionPlan::where('codigo', 'profissional')->firstOrFail();
    $plano->update(['capabilities' => array_merge((array) $plano->capabilities, ['especiais_inclusas_mes' => 0])]);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    Bus::fake();
});

/** Executa o lote avulso como se o ASSENTO tivesse apertado o botão na tela. */
function loteAvulsoDoAssento(App\Models\User $owner, App\Models\User $ator, App\Models\AccountMember $membro): ConsultaLote
{
    app()->instance(AccountContext::class, new AccountContext(
        $ator, $owner, $membro->account()->first(), $membro
    ));

    $participante = Participante::create([
        'user_id' => $owner->id,
        'cliente_id' => donoTeste($owner->id),
        'documento' => '19131243000197',
        'razao_social' => 'ALVO DO ASSENTO',
    ]);

    $alvo = [
        'tipo' => 'participante', 'id' => $participante->id, 'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197', 'cnpj' => '19131243000197',
    ];

    $matriz = app(AplicabilidadeMatriz::class)->montar(['cndt'], [$alvo], Modo::EXECUCAO);

    return app(ExecutarLoteAvulsoService::class)
        ->executar($owner, $matriz, ['tab_id' => 'tab-assento'])['lote'];
}

it('o débito da consulta à la carte nasce amarrado ao lote que ele pagou', function () {
    [$owner, $colaborador, $membro] = contaComColaborador();

    $lote = loteAvulsoDoAssento($owner, $colaborador, $membro);

    $debito = SaldoTransacao::where('type', 'consulta_lote')->sole();

    expect($debito->source_type)->toBe(ConsultaLote::class)
        ->and($debito->source_id)->toBe($lote->id)
        ->and($debito->actor_user_id)->toBe($colaborador->id);
});

it('o assento que pediu a consulta aparece na trilha do admin, e o filtro por ele acha o lote', function () {
    [$owner, $colaborador, $membro] = contaComColaborador();

    $lote = loteAvulsoDoAssento($owner, $colaborador, $membro);
    app()->forgetInstance(AccountContext::class);

    $trilha = app(TrilhaConsultasService::class);

    expect($trilha->usuariosDaTrilha()->pluck('id')->all())->toContain($colaborador->id)
        ->and($trilha->emAndamento(['user' => $colaborador->id])->pluck('id')->all())->toBe([$lote->id]);
});

it('o estorno de uma consulta paga pelo assento devolve a cota dele', function () {
    [$owner, $colaborador, $membro] = contaComColaborador();

    $lote = loteAvulsoDoAssento($owner, $colaborador, $membro);
    $cobrado = (float) $lote->creditos_cobrados;
    expect($cobrado)->toBeGreaterThan(0.0);

    app(CotaMembroService::class)->definir($membro->fresh(), 200.00, $owner);
    $membro->refresh();

    // Estorno no worker: SEM contexto de conta, como no `FecharLoteService`.
    app()->forgetInstance(AccountContext::class);
    app(SaldoService::class)->add($owner, $cobrado, 'consulta_refund', 'Fonte indisponível', $lote);

    expect(SaldoTransacao::where('type', 'consulta_refund')->value('actor_user_id'))->toBe($colaborador->id)
        ->and(app(CotaMembroService::class)->consumido($membro->fresh()))->toBe(0.0);
});
