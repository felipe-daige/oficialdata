<?php

namespace App\Services\Analista;

use App\Models\EventoUso;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Grava um evento de uso. NUNCA lança: telemetria que derruba a requisição do cliente é pior que
 * telemetria ausente. Se a escrita falhar, avisa no log e devolve o evento sem persistir.
 *
 * 🔴 O contexto nunca recebe documento do alvo. Quem chama passa chaves de fonte, contagens e
 * valores; como defesa, chaves sabidamente de documento são descartadas aqui também.
 */
class RegistrarEventoUso
{
    /** Chaves que carregam identificação de alvo e jamais entram no contexto. */
    private const CHAVES_PROIBIDAS = ['documento', 'cpf', 'cnpj', 'dados_pf', 'cpf_cnpj'];

    /**
     * @param  array<string, mixed>  $dados  vira `contexto`; `tela` e `duracao_ms` saem para colunas
     */
    public function registrar(
        ?User $user,
        string $tipo,
        array $dados = [],
        ?string $visitanteId = null,
        ?string $sessaoId = null,
    ): EventoUso {
        // Tudo dentro do try, inclusive montar o modelo: um `tela` que chegue como array estoura
        // na conversão para string, e a garantia de "nunca lança" vale para todo chamador.
        try {
            $tela = isset($dados['tela']) ? mb_substr((string) $dados['tela'], 0, 120) : null;
            $duracao = isset($dados['duracao_ms']) ? (int) $dados['duracao_ms'] : null;
            unset($dados['tela'], $dados['duracao_ms']);

            $evento = new EventoUso([
                'user_id' => $user?->id,
                'visitante_id' => $visitanteId !== null ? mb_substr($visitanteId, 0, 36) : null,
                'sessao_id' => $sessaoId !== null ? mb_substr($sessaoId, 0, 64) : null,
                'tipo' => mb_substr($tipo, 0, 40),
                'tela' => $tela,
                'duracao_ms' => $duracao,
                'contexto' => $dados === [] ? null : $this->limpar($dados),
                'criado_em' => now(),
            ]);
            $evento->save();
        } catch (Throwable $e) {
            Log::warning('Evento de uso não gravado', ['tipo' => $tipo, 'erro' => $e->getMessage()]);
            $evento ??= new EventoUso(['tipo' => mb_substr($tipo, 0, 40)]);
        }

        return $evento;
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function limpar(array $dados): array
    {
        foreach ($dados as $chave => $valor) {
            if (is_string($chave) && in_array(strtolower($chave), self::CHAVES_PROIBIDAS, true)) {
                unset($dados[$chave]);
            } elseif (is_array($valor)) {
                $dados[$chave] = $this->limpar($valor);
            }
        }

        return $dados;
    }
}
