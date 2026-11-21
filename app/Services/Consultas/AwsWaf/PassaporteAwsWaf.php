<?php

namespace App\Services\Consultas\AwsWaf;

use Illuminate\Support\Facades\Cache;

/**
 * O `aws-waf-token` de um portal `pje-consulta-api` E a sessão residencial em que ele nasceu.
 *
 * 🔴 Os dois andam juntos porque o token é preso ao IP de saída (medido no TRT12 em 13/11/2026: o
 * mesmo token passa na sessão em que nasceu e leva `403` em qualquer outra, inclusive direto). Quem
 * consulta usa `sessao` no `Egresso::para()` e `token` no `Cookie`.
 *
 * Mora no cache `database`, que app e workers compartilham. A validade é NOSSA, não do token (o
 * cookie diz ~4 dias): é a da sessão pegajosa do IPRoyal (`lifetime-30m`), com folga — passado
 * disso o IP troca e o token morre junto. `403` no meio do caminho também invalida.
 *
 * Contrato: docs/provedores/trt12/README.md.
 */
class PassaporteAwsWaf
{
    public function __construct(private readonly RenovadorAwsWaf $renovador) {}

    /**
     * Passaporte válido, renovando se faltar. Lock por portal: dez consultas simultâneas abrem UM
     * Chrome, não dez — o nó roda um por vez e a VPS tem teto de CPU.
     *
     * @return array{token: string, sessao: string}
     *
     * @throws AwsWafFalhou
     */
    public function obter(string $portal): array
    {
        if (($p = $this->ler($portal)) !== null) {
            return $p;
        }

        // Falha não recuperável (CAPTCHA de imagem) fica lembrada por um tempo: sem isto, cada
        // consulta abriria um Chrome para ouvir o mesmo "não".
        if (($veto = Cache::get(self::chaveVeto($portal))) !== null) {
            throw new AwsWafFalhou((string) $veto, 'CAPTCHA_VISIVEL', false);
        }

        return Cache::lock(self::chave($portal).':lock', 120)->block(100, function () use ($portal) {
            if (($p = $this->ler($portal)) !== null) {
                return $p;
            }

            try {
                $novo = $this->renovador->renovar($portal);
            } catch (AwsWafFalhou $e) {
                if (! $e->recuperavel) {
                    Cache::put(self::chaveVeto($portal), $e->getMessage(), now()->addMinutes((int) config('consultas.providers.pje_consulta_api.aws_waf.veto_min', 60)));
                }

                throw $e;
            }

            Cache::put(self::chave($portal), $novo + ['obtido_em' => now()->getTimestamp()],
                now()->addMinutes((int) config('consultas.providers.pje_consulta_api.aws_waf.validade_min', 20)));

            return $novo;
        });
    }

    public function invalidar(string $portal): void
    {
        Cache::forget(self::chave($portal));
    }

    /** @return array{token: string, sessao: string}|null */
    public function ler(string $portal): ?array
    {
        $p = Cache::get(self::chave($portal));

        if (! is_array($p) || ($p['token'] ?? '') === '' || ($p['sessao'] ?? '') === '') {
            return null;
        }

        return ['token' => (string) $p['token'], 'sessao' => (string) $p['sessao']];
    }

    private static function chave(string $portal): string
    {
        return "pje_consulta_api:aws_waf:{$portal}";
    }

    private static function chaveVeto(string $portal): string
    {
        return "pje_consulta_api:aws_waf:{$portal}:veto";
    }
}
