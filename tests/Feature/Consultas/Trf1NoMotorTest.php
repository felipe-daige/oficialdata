<?php

use App\Jobs\ProcessarConsultaJob;
use App\Jobs\VarrerProcessosJob;
use App\Models\ConsultaResultado;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Monitoramento\VarreduraProcessos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * O TRF1 pela PLATAFORMA, não pela fonte isolada: `ProcessarConsultaJob` (consulta da tela) e
 * `VarreduraProcessos` (monitoramento por número), com o provider real e respostas no envelope da
 * API JSON da consulta pública 2.x (medido em 13/11/2026). Prova as costuras que a unidade não vê:
 * o bloco do card, os processos gravados no grau certo e as movimentações com a data certa.
 */
require_once __DIR__.'/../../Unit/Advocacia/Apoio/trf1Api.php';

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['trf1_pje_primeiro_grau', 'trf1_pje_segundo_grau']);
    config()->set('consultas.providers.trf1_pje.habilitado', true);
    config()->set('consultas.providers.trf1_pje.pausa_retentativa_ms', 0);
    Http::preventStrayRequests();
});

function rodarTrf1NoMotor(array $fontes = ['trf1_pje_primeiro_grau', 'trf1_pje_segundo_grau']): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: $fontes,
        alvo: ['cnpj' => '19131243000197', 'documento' => '19131243000197', 'tipo_pessoa' => 'PJ', 'razao_social' => 'PART', 'uf' => 'MT'],
        etapas: ['Preparando consulta', 'Processos'],
    );

    return [(array) (ConsultaResultado::where('consulta_lote_id', $loteId)->first()?->resultado_dados ?? []), $userId];
}

it('busca por CNPJ pelo motor: um card por grau, e o processo gravado no grau da instância mais recente', function () {
    Http::fake([
        TRF1_API_1G => Http::response(trf1ApiRelacao(1, 2, false, 'Conclusos (01/01/2025 10:00:00)')),
        TRF1_API_2G => Http::response(trf1ApiRelacao(2, 3, false, 'Conclusos (03/08/2026 09:00:00)')),  // o 2 subiu em recurso
    ]);

    [$dados, $userId] = rodarTrf1NoMotor();
    [$g1, $g2] = [$dados['trf1_pje_primeiro_grau'] ?? [], $dados['trf1_pje_segundo_grau'] ?? []];

    expect($g1['status'] ?? null)->toBe('Positiva')->and($g1['total_registros'])->toBe(2)
        ->and(array_unique(array_column($g1['registros'], 'instancia')))->toBe(['1º grau'])
        ->and($g2['status'] ?? null)->toBe('Positiva')->and($g2['total_registros'])->toBe(2)
        ->and(array_unique(array_column($g2['registros'], 'instancia')))->toBe(['2º grau'])
        ->and($g1['registros'][0]['partes'])->toStartWith('Ativo: AUTOR ');

    $p = Processo::where('user_id', $userId)->where('numero_cnj', '00000020020254013600')->firstOrFail();
    expect(Processo::where('user_id', $userId)->count())->toBe(3)
        ->and($p->grau)->toBe(2)
        // 🔴 03/08 é 3 de agosto: no formato americano viraria 8 de março.
        ->and(ProcessoMovimentacao::where('processo_id', $p->id)->pluck('data')->map(fn ($d) => substr((string) $d, 0, 10))->all())
        ->toContain('2026-08-03');
});

it('um grau fora não vira Negativa: ele cai em erro e o outro entrega o que achou', function () {
    Http::fake([TRF1_API_1G => Http::response('erro', 502), TRF1_API_2G => Http::response(trf1ApiRelacao(1, 3))]);

    [$dados, $userId] = rodarTrf1NoMotor();

    expect($dados['trf1_pje_primeiro_grau']['status'] ?? null)->not->toBe('Negativa')
        ->and($dados['_fontes_erro'] ?? [])->toHaveKey('trf1_pje_primeiro_grau')
        ->and($dados['trf1_pje_segundo_grau']['status'] ?? null)->toBe('Positiva');
});

it('vazio confirmado pela origem: Negativa no grau que respondeu', function () {
    Http::fake([TRF1_API_1G => Http::response(trf1ApiRelacao(0, -1)), TRF1_API_2G => Http::response(trf1ApiRelacao(0, -1))]);

    $dados = rodarTrf1NoMotor()[0];

    expect($dados['trf1_pje_primeiro_grau']['status'] ?? null)->toBe('Negativa')->and($dados['trf1_pje_segundo_grau']['status'] ?? null)->toBe('Negativa');
});

it('monitoramento por número: a varredura acha o TRF1, abre a ficha e grava grau, fonte e movimentações', function () {
    gratuitoPorVerificacao();
    Bus::fake([VarrerProcessosJob::class]);
    $user = User::factory()->create();
    donoTeste($user->id);
    $n = '1004895-11.2026.4.01.0000';
    Http::fake([TRF1_API_2G => Http::response(trf1ApiProcesso($n)), TRF1_API_1G => Http::response(trf1ApiRelacao(0, -1))] + trf1ApiFicha($n));
    $p = Processo::create(['user_id' => $user->id, 'numero_cnj' => '10048951120264010000', 'tribunal' => '4.01', 'monitorado' => true]);

    $r = app(VarreduraProcessos::class)->executar(collect([$p]));
    $p->refresh();

    // Uma chamada por grau: a fonte do grau e a irmã do outro grau (`acompanharOutroGrau`).
    expect($r['chamadas'])->toBe(2)
        ->and($p->fonte_chave)->toBe('trf1_pje_segundo_grau')->and($p->grau)->toBe(2)
        ->and($p->classe)->toBe('AGRAVO DE INSTRUMENTO (202)')
        ->and(ProcessoMovimentacao::where('processo_id', $p->id)->count())->toBe(21)
        // A trilha começa em 06/04/2026 17:00 (dia ≤ 12: no formato americano seria 4 de junho).
        ->and(ProcessoMovimentacao::where('processo_id', $p->id)->whereDate('data', '2026-04-06')->exists())->toBeTrue()
        ->and(ProcessoMovimentacao::where('processo_id', $p->id)->whereDate('data', '2026-06-04')->exists())->toBeFalse();
});
