<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\FecharLoteService;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function alvoComNaoAplicavelPersistido(string $vendida, string $real): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $conta = Account::firstOrCreate(['owner_user_id' => $userId], ['nome' => 'Conta sintética']);
    $persistencia = app(PersistenciaCnpj::class);
    $persistencia->gravar($loteId, 'participante', $participanteId,
        new ResultadoFonte('cadastro', ['razao_social' => 'Empresa sintética'], 'sucesso'));
    foreach ([$real, 'fgts'] as $fonte) {
        $persistencia->gravar($loteId, 'participante', $participanteId,
            new ResultadoFonte($fonte, [$fonte => ['status' => 'INDISPONIVEL']], 'nao_aplicavel'));
        FranquiaConsumoRegistro::create([
            'account_id' => $conta->id, 'eixo' => 'consultas', 'unidades' => 1,
            'fonte_chave' => $fonte === $real ? $vendida : $fonte,
            'alvo_chave' => 'participante:'.$participanteId, 'consulta_lote_id' => $loteId,
        ]);
    }

    return [$loteId, $participanteId, $userId];
}

function jobNaoAplicavelPersistido(array $ids, string $vendida, ?array $precos, bool $pendencia = false): ProcessarConsultaJob
{
    [$loteId, $participanteId, $userId] = $ids;

    return new ProcessarConsultaJob(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'retomada-sintetica', consultasIncluidas: [$vendida],
        alvo: ['cnpj' => '00000000000191', 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'], somenteFontes: [$vendida],
        precosVenda: $precos, retesteDePendencia: $pendencia,
    );
}

beforeEach(function () {
    Http::preventStrayRequests();
    config(['consultas.infosimples_ativo' => true, 'consultas.providers.infosimples.token' => 'fixture',
        'advocacia.fontes_publicas_liberadas' => ['certidao_stj_direta'],
        'consultas.fontes_pausadas' => [], 'advocacia.fontes_em_manutencao' => []]);
});

test('retomada conserva estorno e cota de indisponivel persistido sem devolver outra fonte do lote', function (string $vendida, string $real, float $preco) {
    $ids = alvoComNaoAplicavelPersistido($vendida, $real);
    [$loteId, $participanteId, $userId] = $ids;
    $precos = [$vendida => $preco, 'fgts' => 99.99];
    $saldo = app(SaldoService::class)->getBalance(User::findOrFail($userId));
    foreach ([1, 2] as $tentativa) {
        app()->call([jobNaoAplicavelPersistido($ids, $vendida, $precos), 'handle']);
        expect((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}"))->toBe($preco)
            ->and(Cache::get("consulta_estorno_fontes:{$loteId}:participante:{$participanteId}"))->toBe([$vendida]);
    }
    $fechar = app(FecharLoteService::class);
    $fechar->fechar($loteId);
    $fechar->fechar($loteId);
    // Entrega tardia do mesmo job depois do fechamento também não autoriza novo crédito.
    app()->call([jobNaoAplicavelPersistido($ids, $vendida, $precos), 'handle']);
    $fechar->fechar($loteId);
    expect(app(SaldoService::class)->getBalance(User::findOrFail($userId)))->toBe(round($saldo + $preco, 2))
        ->and(FranquiaConsumoRegistro::where('fonte_chave', $vendida)->value('estornado_em'))->not->toBeNull()
        ->and(FranquiaConsumoRegistro::where('fonte_chave', 'fgts')->value('estornado_em'))->toBeNull();
    Http::assertNothingSent();
})->with([
    'saldo' => ['cndt', 'cndt', 20.29],
    'cota com preco zero' => ['cndt', 'cndt', 0.0],
    'chave vendida e caminho proprio' => ['certidao_stj', 'certidao_stj_direta', 20.29],
]);

test('retomada nao apropria valores de pendencia ou de plano que debita somente o executado', function (bool $pendencia, ?array $precos) {
    $ids = alvoComNaoAplicavelPersistido('cndt', 'cndt');
    [$loteId, $participanteId] = $ids;
    app()->call([jobNaoAplicavelPersistido($ids, 'cndt', $precos, $pendencia), 'handle']);
    expect((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}"))->toBe(0.0)
        ->and(Cache::get("consulta_estorno_fontes:{$loteId}:participante:{$participanteId}"))->toBe([])
        ->and(FranquiaConsumoRegistro::whereNotNull('estornado_em')->exists())->toBeFalse();
    Http::assertNothingSent();
})->with([
    'pendencia' => [true, ['cndt' => 20.29]],
    'plano sem preco antecipado' => [false, null],
]);
