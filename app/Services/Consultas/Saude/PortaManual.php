<?php

namespace App\Services\Consultas\Saude;

use Illuminate\Support\Facades\Cache;

/**
 * Último teste de porta MANUAL por fonte (botão "Verificar agora" das PJe TRT, 20/10/2026).
 *
 * Prova só que a entrada da API respondeu com a forma esperada — nunca consulta funcional. Por isso
 * o painel a lê como porta, e ela não entra em `fonte_chamadas`. O registro completo (resultado,
 * consumo e responsável) fica em `fonte_saude_eventos` e `provedor_custos`; aqui só o necessário
 * para a tela. Docs: docs/plataforma/camada-consultas/monitor-fontes-proprias.md.
 */
final class PortaManual
{
    public const PREFIXO = 'saude:porta-manual:';

    public const PORTA_OK = 'PORTA_OK';

    /**
     * @param  array{estado: string, http: int, bytes: int, via: string, custo: float, por: ?int}  $resultado
     * @return array<string, mixed>
     */
    public static function registrar(string $fonte, array $resultado): array
    {
        $agora = now()->utc()->toIso8601String();
        $registro = $resultado + ['em' => $agora, 'ok' => $resultado['estado'] === self::PORTA_OK];
        Cache::forever(self::PREFIXO.$fonte, $registro);
        if ($registro['ok']) {
            Cache::forever(self::PREFIXO.'ok:'.$fonte, $agora);
        }

        return $registro;
    }

    /** @return array{estado: string, em: string, ok: bool}|null */
    public static function ultimo(string $fonte): ?array
    {
        $valor = Cache::get(self::PREFIXO.$fonte);

        return is_array($valor) && is_string($valor['em'] ?? null) && strtotime($valor['em']) !== false
            && is_string($valor['estado'] ?? null) && is_bool($valor['ok'] ?? null) ? $valor : null;
    }

    public static function ultimoOk(string $fonte): ?string
    {
        $valor = Cache::get(self::PREFIXO.'ok:'.$fonte);

        return is_string($valor) && strtotime($valor) !== false ? $valor : null;
    }
}
