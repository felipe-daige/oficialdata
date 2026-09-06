<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\ResultadoDetalhePresenter;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Um produto, UM card — mesmo quando os dois caminhos rodaram.
 *
 * 🔴 O lote 573 (2026-09-04) mostrou DOIS cards de CND Federal ao mesmo cliente: o robô tentou
 * primeiro e devolveu "Sem emissão online" (INDETERMINADO), a fonte paga entregou depois a
 * "Positiva com efeitos de negativa" — e o presenter renderizou os dois blocos, porque o colapso
 * de caminho direto só existia no sentido *direta entregou → esconde a vendida*.
 *
 * A CND Federal é uma só. Quem paga não escolhe (nem sabe) a porta por onde ela saiu, e ver duas
 * respostas contraditórias com o mesmo nome é pior que ver a errada: não há como saber qual vale.
 */
function resultadoComOsDoisCaminhos(array $direta, array $vendida): ConsultaResultado
{
    $user = User::factory()->create();

    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'fontes_selecionadas' => ['cnd_federal'],
        'processado_em' => now(),
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(),
        'resultado_dados' => [
            'consultas_realizadas' => ['cnd_federal_direta', 'cnd_federal'],
            'cnd_federal_direta' => $direta,
            'cnd_federal' => $vendida,
        ],
    ]);
}

it('mostra um só card da CND Federal quando o robô falhou e a fonte paga entregou', function () {
    $resultado = resultadoComOsDoisCaminhos(
        direta: [
            'status' => 'INDETERMINADO',
            'mensagem' => 'A emissão direta na Receita não concluiu desta vez.',
        ],
        vendida: [
            'status' => 'Positiva com efeitos de negativa',
            'situacao' => 'Válida',
            'certidao_codigo' => '67E1.EEE9.503E.6FB1',
            'conseguiu_emitir' => true,
        ],
    );

    $blocos = app(ResultadoDetalhePresenter::class)->blocos($resultado, ['cnd_federal']);
    $chaves = array_column($blocos, 'chave');

    expect(array_count_values($chaves)['cnd_federal'] ?? 0)->toBe(1)
        ->and($chaves)->not->toContain('cnd_federal_direta');
});

it('mostra um só chip da CND Federal na fita quando os dois caminhos rodaram', function () {
    $resultado = resultadoComOsDoisCaminhos(
        direta: ['status' => 'INDETERMINADO', 'mensagem' => 'Sem emissão online.'],
        vendida: ['status' => 'Negativa', 'situacao' => 'Válida', 'conseguiu_emitir' => true],
    );

    $chips = app(ResultadoDetalhePresenter::class)->certidoes($resultado, ['cnd_federal']);
    $chaves = array_column($chips, 'chave');

    expect($chaves)->toContain('cnd_federal')
        ->and($chaves)->not->toContain('cnd_federal_direta');
});

it('mantém o card da via direta quando só ela rodou', function () {
    $user = User::factory()->create();

    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'fontes_selecionadas' => ['cnd_federal'],
        'processado_em' => now(),
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(),
        'resultado_dados' => [
            'consultas_realizadas' => ['cnd_federal_direta'],
            'cnd_federal_direta' => [
                'status' => 'Negativa', 'situacao' => 'Válida', 'conseguiu_emitir' => true,
            ],
        ],
    ]);

    $chaves = array_column(app(ResultadoDetalhePresenter::class)->blocos($resultado, ['cnd_federal']), 'chave');

    expect($chaves)->toContain('cnd_federal_direta')
        ->and($chaves)->not->toContain('cnd_federal');
});
