<?php

namespace App\Services\Admin;

use App\Models\FonteSaudeEvento;
use App\Models\IntegracaoStatus;
use App\Services\Consultas\Saude\FonteSaudeService;

/**
 * Escrita administrativa no estado de saúde de uma integração.
 *
 * Extraído de `AdminIntegracaoController` quando a tela de Integrações foi fundida com a de Fontes:
 * duas telas escreviam a MESMA linha, e manter a regra do breaker (o que é decisão humana, o que
 * o automático pode sobrescrever, quando os votos são zerados) copiada nos dois controllers era
 * garantia de divergirem.
 *
 * Regra do console: toda escrita daqui é decisão HUMANA (`origem = manual`) — é o que impede o
 * breaker de reabrir sozinho uma fonte que o operador fechou por motivo que a máquina não conhece.
 * Ver `IntegracaoStatus::aceitaEscritaAutomatica` para a precedência completa.
 */
class IntegracaoStatusEditor
{
    public function __construct(private FonteSaudeService $saude) {}

    /**
     * Define status/mensagem e, opcionalmente, fixa (pin) a linha por N minutos.
     *
     * O pin trava o breaker nas DUAS direções; sem ele, fechar à mão impede a reabertura
     * automática, mas o automático ainda pode fechar uma linha deixada operacional.
     */
    public function definir(
        IntegracaoStatus $integracao,
        string $status,
        ?string $mensagem,
        int $fixarMinutos,
        int $adminId,
    ): void {
        $anterior = $integracao->status;

        $integracao->update([
            'status' => $status,
            'mensagem' => $mensagem,
            'atualizado_por' => $adminId,
            'origem' => IntegracaoStatus::ORIGEM_MANUAL,
            'motivo_auto' => null,
            'fixado_ate' => $fixarMinutos > 0 ? now()->addMinutes($fixarMinutos) : null,
        ]);

        FonteSaudeEvento::create([
            'chave' => $integracao->chave,
            'tipo' => FonteSaudeEvento::TIPO_TRANSICAO,
            'status_de' => $anterior,
            'status_para' => $integracao->status,
            'motivo' => 'Definido pelo admin'.($fixarMinutos > 0 ? " (fixado por {$fixarMinutos} min)" : ''),
        ]);
    }

    /**
     * Devolve a fonte ao breaker: reabre, solta o pin e ZERA os votos acumulados.
     *
     * Zerar é essencial — sem isso a fonte reabriria e o breaker a fecharia de novo no próximo tick
     * com os votos velhos, e o admin ficaria brigando com a máquina.
     */
    public function automatizar(IntegracaoStatus $integracao, int $adminId): void
    {
        $anterior = $integracao->status;

        $integracao->update([
            'status' => IntegracaoStatus::STATUS_OPERACIONAL,
            'origem' => IntegracaoStatus::ORIGEM_AUTO,
            'motivo_auto' => null,
            'fixado_ate' => null,
            'atualizado_por' => $adminId,
        ]);

        $this->saude->zerarVotos($integracao->chave);

        // Quem reabriu à mão já sabe que a fonte voltou — o e-mail de retorno seria a notícia
        // chegando depois do fato para a pessoa que causou o fato. Largar a marca aqui também
        // impede que ela fique pendurada e dispare o "voltou" numa recuperação futura que não tem
        // relação nenhuma com esta.
        \Illuminate\Support\Facades\Cache::forget($this->saude->chaveAlertado($integracao->chave));

        FonteSaudeEvento::create([
            'chave' => $integracao->chave,
            'tipo' => FonteSaudeEvento::TIPO_TRANSICAO,
            'status_de' => $anterior,
            'status_para' => IntegracaoStatus::STATUS_OPERACIONAL,
            'motivo' => 'Reaberta pelo admin e devolvida ao controle automático (votos zerados).',
        ]);
    }

    /**
     * Salva (ou limpa) os limiares desta fonte. Vazio = usar o global — é assim que o admin desfaz
     * uma calibração sem precisar lembrar qual era o número padrão.
     *
     * @param  array<string, int|string|null>  $valores
     */
    public function limiares(IntegracaoStatus $integracao, array $valores): void
    {
        $limiares = array_filter($valores, fn ($v) => $v !== null && $v !== '');

        $integracao->update([
            'limiares' => $limiares === [] ? null : array_map('intval', $limiares),
        ]);
    }
}
