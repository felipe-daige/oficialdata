<?php

use App\Models\ConsultaLote;
use App\Models\Participante;
use App\Models\SaldoTransacao;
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

    app(CotaMembroService::class)->definir($membro->fresh(), 200.00, $owner);
    $membro->refresh();

    // Estorno no worker: SEM contexto de conta, como no `FecharLoteService`.
    app()->forgetInstance(AccountContext::class);
    app(SaldoService::class)->add($owner, $cobrado, 'consulta_refund', 'Fonte indisponível', $lote);

    expect(SaldoTransacao::where('type', 'consulta_refund')->value('actor_user_id'))->toBe($colaborador->id)
        ->and(app(CotaMembroService::class)->consumido($membro->fresh()))->toBe(0.0);
});

it('o débito do clearance em lote também nasce amarrado ao lote', function () {
    [$owner, $colaborador, $membro] = contaComColaborador();
    app()->instance(AccountContext::class, new AccountContext(
        $colaborador, $owner, $membro->account()->first(), $membro
    ));

    $cliente = App\Models\Cliente::create([
        'user_id' => $owner->id, 'tipo_pessoa' => 'PJ', 'documento' => '00000000000191',
        'razao_social' => 'Empresa Propria', 'is_empresa_propria' => true,
    ]);
    $importacao = App\Models\EfdImportacao::create([
        'user_id' => $owner->id, 'cliente_id' => $cliente->id,
        'tipo_efd' => 'EFD ICMS/IPI', 'status' => 'concluido',
    ]);
    $nota = App\Models\EfdNota::create([
        'user_id' => $owner->id, 'cliente_id' => $cliente->id, 'importacao_id' => $importacao->id,
        'chave_acesso' => '35240413305697000150550000000404041953940992', 'modelo' => '55',
        'numero' => 40404, 'serie' => '0', 'data_emissao' => '2026-01-15',
        'tipo_operacao' => 'entrada', 'valor_total' => 1000.00, 'valor_desconto' => 0,
        'origem_arquivo' => 'fiscal', 'metadados' => [],
    ]);

    $resultado = app(App\Services\Clearance\ClearanceLoteService::class)
        ->iniciar([$nota->id], [$nota->id => 'efd'], 'basico', $owner->id, 'tab-clearance');

    $debito = SaldoTransacao::where('type', 'clearance_lote')->sole();

    expect($debito->source_type)->toBe(ConsultaLote::class)
        ->and($debito->source_id)->toBe($resultado['consulta_lote_id'])
        ->and($debito->actor_user_id)->toBe($colaborador->id);
});
