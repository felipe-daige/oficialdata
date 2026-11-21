<?php

namespace App\Services\Assistente;

use App\Models\AssistenteConversa;
use App\Models\AssistenteMensagem;
use App\Models\User;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Provedores\RegistroCustoProvedor;
use App\Support\Assistente\CustoModelo;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mede o turno do assistente: tokens, custo estimado, modelo, rodadas e duração vão para a mensagem
 * `assistente` que encerrou o turno (é o que a transcrição admin mostra) e o custo vai para o ledger
 * `provedor_custos` (origem `assistente`, fonte `assistente`), onde o gasto de provedor da plataforma
 * inteira já é somado. NUNCA lança: medição que derruba turno é pior que medição ausente.
 *
 * Roda também no turno que falhou: tokens consumidos antes da falha foram faturados.
 */
class RegistrarUsoTurno
{
    /** @param  array{tokens_entrada: int, tokens_saida: int, rodadas: int, modelo: string}  $uso */
    public function registrar(AssistenteConversa $conversa, int $ultimoIdAntes, array $uso, int $duracaoMs, ?User $dono): void
    {
        if ($uso['rodadas'] <= 0) {
            return; // nenhuma chamada ao modelo: nada gasto, nada a medir
        }
        $custo = CustoModelo::reais($uso['modelo'], $uso['tokens_entrada'], $uso['tokens_saida']);

        try {
            AssistenteMensagem::where('conversa_id', $conversa->id)->where('id', '>', $ultimoIdAntes)
                ->where('papel', 'assistente')->orderByDesc('id')->limit(1)
                ->update([
                    'tokens_entrada' => $uso['tokens_entrada'],
                    'tokens_saida' => $uso['tokens_saida'],
                    'custo_reais' => $custo,
                    'modelo' => mb_substr($uso['modelo'], 0, 60),
                    'rodadas' => $uso['rodadas'],
                    'duracao_ms' => $duracaoMs,
                ]);
        } catch (Throwable $e) {
            Log::warning('Assistente IA: medição do turno não gravada', ['conversa_id' => $conversa->id, 'classe' => $e::class]);
        }

        if ($custo === null || $custo <= 0) {
            return;
        }
        try {
            $registro = app(RegistroCustoProvedor::class);
            $registro->contexto('assistente', null, $dono?->ownedAccount?->id);
            $registro->fonte('assistente');
            $registro->registrar('openai', 'responses/'.$uso['modelo'], 'assistente',
                new RespostaProvider(status: 'sucesso', httpCode: 200, raw: [], billable: true, price: round($custo, 4)));
        } catch (Throwable $e) {
            Log::warning('Assistente IA: custo do turno não foi para o ledger', ['conversa_id' => $conversa->id, 'erro' => $e->getMessage()]);
        } finally {
            app(RegistroCustoProvedor::class)->esquecerContexto();
        }
    }
}
