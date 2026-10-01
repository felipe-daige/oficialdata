<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\FecharLoteService;
use App\Services\Consultas\FecharRetryService;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Cota da franquia (escada 2026-10): célula coberta sai a R$ 0, então quando ela falha o estorno
 * em dinheiro é zero e só a COTA tem o que devolver. O job lista as fontes estornáveis por alvo
 * (`consulta_estorno_fontes:*`), pela chave VENDIDA, e o fechamento marca `estornado_em`.
 */
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * @param  list<string>  $fontes
 * @return array{0: \App\Models\ConsultaLote, 1: Account, 2: int}
 */
function loteComReservaEstornoCota(array $fontes): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $conta = Account::firstOrCreate(['owner_user_id' => $userId], ['nome' => 'Conta '.$userId]);
    // Mesmo formato de `Matriz::chaveDe()` e do par `{alvoTipo}:{alvoId}` do job.
    $alvo = "participante:{$participanteId}";

    // O fechamento percorre os alvos pelas linhas de `consulta_resultados`; uma fonte entregue
    // mantém o lote fora do ramo de estorno total.
    app(PersistenciaCnpj::class)->gravar($loteId, 'participante', $participanteId, new ResultadoFonte('cadastro', ['razao_social' => 'X'], 'sucesso', 0));

    foreach ($fontes as $fonte) {
        FranquiaConsumoRegistro::create([
            'account_id' => $conta->id,
            'eixo' => 'certidoes',
            'unidades' => 1,
            'fonte_chave' => $fonte,
            'alvo_chave' => $alvo,
            'consulta_lote_id' => $loteId,
            'created_at' => now(),
        ]);
    }

    return [\App\Models\ConsultaLote::find($loteId), $conta, $participanteId];
}

test('fonte coberta que falhou volta para a cota ao fechar o lote', function () {
    [$lote, , $p] = loteComReservaEstornoCota(['certidao_stj', 'ceis']);
    Cache::put("consulta_estorno_fontes:{$lote->id}:participante:{$p}", ['certidao_stj'], 3600);
    Cache::put("consulta_estorno:{$lote->id}:participante:{$p}", 0.0, 3600);

    app(FecharLoteService::class)->fechar($lote->id);

    expect(FranquiaConsumoRegistro::where('fonte_chave', 'certidao_stj')->value('estornado_em'))->not->toBeNull()
        ->and(FranquiaConsumoRegistro::where('fonte_chave', 'ceis')->value('estornado_em'))->toBeNull();
});

test('fechar duas vezes não quebra nem duplica', function () {
    [$lote, , $p] = loteComReservaEstornoCota(['certidao_stj']);
    Cache::put("consulta_estorno_fontes:{$lote->id}:participante:{$p}", ['certidao_stj'], 3600);

    app(FecharLoteService::class)->fechar($lote->id);
    $primeiro = FranquiaConsumoRegistro::value('estornado_em');
    app(FecharLoteService::class)->fechar($lote->id);

    expect(FranquiaConsumoRegistro::whereNotNull('estornado_em')->count())->toBe(1)
        ->and(FranquiaConsumoRegistro::value('estornado_em')?->equalTo($primeiro))->toBeTrue();
});

test('lote que não entregou nada devolve toda a cota, mesmo sem cobrança em R$', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $conta = Account::firstOrCreate(['owner_user_id' => $userId], ['nome' => 'Conta '.$userId]);
    // Só o contexto do alvo: nenhuma fonte com `consultado_em` — o estado do lote #423.
    app(PersistenciaCnpj::class)->gravarContextoAlvo($loteId, 'participante', $participanteId, ['documento' => '19131243000197']);
    foreach (['certidao_stj', 'ceis'] as $fonte) {
        FranquiaConsumoRegistro::create([
            'account_id' => $conta->id, 'eixo' => 'certidoes', 'unidades' => 1, 'fonte_chave' => $fonte,
            'alvo_chave' => "participante:{$participanteId}", 'consulta_lote_id' => $loteId, 'created_at' => now(),
        ]);
    }

    app(FecharLoteService::class)->fechar($loteId);

    expect(FranquiaConsumoRegistro::whereNull('estornado_em')->count())->toBe(0);
});

test('reconsulta esquece a lista de fontes do alvo para não devolver a cota duas vezes', function () {
    [$lote, , $participanteId] = loteComReservaEstornoCota(['certidao_stj']);
    Cache::put("consulta_estorno_fontes:{$lote->id}:participante:{$participanteId}", ['certidao_stj'], 3600);
    Cache::put("consulta_retry_charge:{$lote->id}:participante:{$participanteId}", ['fontes' => ['certidao_stj' => 0.0]], 3600);

    app(FecharRetryService::class)->fechar($lote->id, [['alvo_tipo' => 'participante', 'alvo_id' => $participanteId, 'fonte' => 'certidao_stj']]);

    expect(Cache::has("consulta_estorno_fontes:{$lote->id}:participante:{$participanteId}"))->toBeFalse();
});

describe('job pelo caminho direto', function () {
    beforeEach(function () {
        Storage::fake('local');
        config()->set('consultas.infosimples_ativo', true);
        config()->set('consultas.providers.infosimples.token', 'tok');
        config()->set('consultas.providers.stj_certidoes.pausa_ms', 0);
        config()->set('consultas.retry.auto.max_tentativas', 0);
        config()->set('consultas.retry.auto.por_fonte', []);
        config()->set('advocacia.fontes_pf_liberadas', ['certidao_stj']);
        config()->set('advocacia.fontes_publicas_liberadas', ['certidao_stj_direta']);
    });

    function rodarStjDiretaCoberta(int $loteId, int $participanteId, int $userId): void
    {
        ProcessarConsultaJob::dispatchSync(
            loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
            tabId: 'tab-test', consultasIncluidas: ['certidao_stj'],
            alvo: ['cnpj' => '63112970000107', 'documento' => '63112970000107'],
            etapas: ['Preparando consulta', 'Certidões'],
            precosVenda: ['certidao_stj' => 0.0],
        );
    }

    test('vendida certidao_stj, falhou como direta: a cota da chave VENDIDA volta', function () {
        [$loteId, $participanteId, $userId] = montarLoteParticipante();
        $conta = Account::firstOrCreate(['owner_user_id' => $userId], ['nome' => 'Conta '.$userId]);
        FranquiaConsumoRegistro::create([
            'account_id' => $conta->id, 'eixo' => 'certidoes', 'unidades' => 1, 'fonte_chave' => 'certidao_stj',
            'alvo_chave' => "participante:{$participanteId}", 'consulta_lote_id' => $loteId, 'created_at' => now(),
        ]);

        // HTML com recado da origem = `fatal`: estorna na hora, nunca pendura.
        Http::fake([
            'processo.stj.jus.br/*' => Http::sequence()
                ->push('<html>form</html>')
                ->push('<html><input type="hidden" id="idMensagem_1" value="CPF/CNPJ inexistente"></html>'),
            'api.infosimples.com/*' => Http::response(['code' => 500], 500),
        ]);

        rodarStjDiretaCoberta($loteId, $participanteId, $userId);

        expect(Cache::get("consulta_estorno_fontes:{$loteId}:participante:{$participanteId}"))->toBe(['certidao_stj']);

        app(FecharLoteService::class)->fechar($loteId);

        expect(FranquiaConsumoRegistro::value('estornado_em'))->not->toBeNull();
    });

    test('fonte PENDURADA segura a cota, como segura o dinheiro', function () {
        [$loteId, $participanteId, $userId] = montarLoteParticipante();

        // Pela revenda: `600` não faturado = `retry` com código → sem auto-retry, vira pendência.
        config()->set('advocacia.fontes_publicas_liberadas', []);
        Http::fake([
            'api.infosimples.com/*' => Http::response([
                'code' => 600, 'code_message' => 'Erro inesperado',
                'header' => ['billable' => false, 'price' => '0.00'],
                'errors' => ['instável'], 'data' => [],
            ], 200),
        ]);

        rodarStjDiretaCoberta($loteId, $participanteId, $userId);

        expect(\App\Models\ConsultaPendencia::where('referencia_id', $loteId)->count())->toBe(1)
            ->and(Cache::get("consulta_estorno_fontes:{$loteId}:participante:{$participanteId}"))->toBe([]);
    });
});

test('🔴 pendência expirada de célula coberta devolve a cota, pela chave VENDIDA (#9)', function () {
    [$lote, , $p] = loteComReservaEstornoCota(['certidao_stj', 'ceis']);

    // O job pendurou pelo caminho direto; a pendência guarda a chave do produto, mas o estorno
    // tem de achar a reserva mesmo se vier a chave da direta.
    $pendencia = app(\App\Services\Consultas\Saude\PendenciaService::class)->pendurar(
        userId: $lote->user_id, loteId: $lote->id, fonte: 'certidao_stj_direta',
        alvoTipo: 'participante', alvoId: $p, alvoDocumento: null,
        valorRetido: 0.0, codigo: 615, mensagem: null,
    );
    $pendencia->forceFill(['fonte' => 'certidao_stj_direta'])->save();

    app(\App\Services\Consultas\Saude\PendenciaService::class)->estornar($pendencia->fresh(), 'prazo vencido');

    expect(FranquiaConsumoRegistro::where('fonte_chave', 'certidao_stj')->value('estornado_em'))->not->toBeNull()
        ->and(FranquiaConsumoRegistro::where('fonte_chave', 'ceis')->value('estornado_em'))->toBeNull();
});
