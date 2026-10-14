<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\CertidaoPedido;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\CndtFonte;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * 🔴 Lote 944 (2026-10-14): a fonte paga estourou um `Error` NOSSO (método privado chamado pela
 * filha) e o cliente ficou com R$ 20,29 debitados, nenhum documento e nenhum estorno.
 *
 * `consultarFonte()` devolve `null` na exceção interna, e o `?->ehFalhaEstornavel()` virava `null` —
 * a fonte não entrava no estorno por fonte. A rede "nada entregue" do `FecharLoteService` também não
 * pegou, porque o cadastro grátis rodou no mesmo alvo e deixou o resultado com `consultado_em`.
 * Defeito nosso é `fatal` e estorna (Fase 6 do padrão da API); cobrar por ele é o pior desfecho.
 */
function registryComCndtQueEstoura(): void
{
    $estoura = new class extends CndtFonte
    {
        public function pronta(): bool
        {
            return true;
        }

        public function params(array $alvo): array
        {
            throw new Error('Call to private method X::y()');
        }
    };

    app()->instance(FonteRegistry::class, new FonteRegistry([$estoura]));
}

function rodarJobCndt(int $loteId, int $participanteId, int $userId): void
{
    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['cndt'],
        alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
        precosVenda: ['cndt' => 20.29],
    );
}

beforeEach(function () {
    Http::fake(['*' => Http::response('', 500)]);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
});

it('fonte paga que estoura erro NOSSO entra no estorno com o preço cobrado', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    registryComCndtQueEstoura();

    rodarJobCndt($loteId, $participanteId, $userId);

    expect((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}"))->toBe(20.29)
        ->and(Cache::get("consulta_estorno_fontes:{$loteId}:participante:{$participanteId}"))->toContain('cndt');
});

it('com pedido de cartório já aberto para a fonte, quem decide o dinheiro é o acompanhamento', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    registryComCndtQueEstoura();

    // Exceção DEPOIS do protocolo: a entrega pode chegar horas depois pelo acompanhamento, e
    // estornar aqui daria o documento de graça.
    CertidaoPedido::forceCreate([
        'user_id' => $userId,
        'consulta_lote_id' => $loteId,
        'tipo' => 'cndt',
        'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197',
        'slug_obter' => 'x/y',
        'estado' => 'aguardando',
        'participante_id' => $participanteId,
    ]);

    rodarJobCndt($loteId, $participanteId, $userId);

    expect((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}", 0))->toBe(0.0);
});
