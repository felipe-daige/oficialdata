<?php

namespace App\Services\Consultas\Anubis;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * O cookie que o Anubis entrega depois da prova — `techaro.lol-anubis-auth-*`, um JWT de 7 dias
 * preso a IP + UA (medido no TRT23 em 2026-10-16: `exp − iat` = 604.800 s).
 *
 * Mora no cache `database`, que app, worker e scheduler compartilham: o scheduler renova, quem
 * consulta lê. Assinatura do JWT não é nossa para validar — só lemos o `exp` para saber quando
 * renovar; quem diz se vale é a origem (desafio de novo = `invalidar()`).
 */
class PassaporteAnubis
{
    /** `"nome=valor"` pronto para o header `Cookie`, ou null se não há passaporte válido. */
    public function cookie(string $portal): ?string
    {
        $p = $this->ler($portal);

        return $p === null ? null : $p['nome'].'='.$p['valor'];
    }

    /** @return int o `exp` (unix) gravado */
    public function guardar(string $portal, string $nome, string $valor): int
    {
        $exp = self::expDoJwt($valor);
        $agora = now()->getTimestamp();

        if ($exp === null || $exp <= $agora) {
            throw new AnubisFalhou('O cookie do Anubis veio sem validade legível.');
        }

        Cache::put(self::chave($portal), [
            'nome' => $nome,
            'valor' => $valor,
            'exp' => $exp,
            'obtido_em' => $agora,
        ], $exp - $agora);

        return $exp;
    }

    public function invalidar(string $portal): void
    {
        Cache::forget(self::chave($portal));
    }

    public function expiraEm(string $portal): ?CarbonImmutable
    {
        $p = $this->ler($portal);

        return $p === null ? null : CarbonImmutable::createFromTimestamp($p['exp']);
    }

    /**
     * Sem passaporte → sim. Faltando menos de `renovar_ja_horas` → sim, a qualquer hora. Faltando
     * menos de `renovar_antes_horas` → só na madrugada de SP: a prova come CPU por ~5 min numa VPS
     * com teto de CPU, e de madrugada não disputa com cliente.
     */
    public function precisaRenovar(string $portal): bool
    {
        $exp = $this->expiraEm($portal);

        if ($exp === null) {
            return true;
        }

        $cfg = (array) config('consultas.providers.pje_consulta_api.anubis', []);
        $restante = $exp->getTimestamp() - now()->getTimestamp();

        if ($restante < (int) ($cfg['renovar_ja_horas'] ?? 12) * 3600) {
            return true;
        }

        if ($restante >= (int) ($cfg['renovar_antes_horas'] ?? 48) * 3600) {
            return false;
        }

        [$de, $ate] = (array) ($cfg['janela_madrugada'] ?? [2, 5]);
        $hora = now('America/Sao_Paulo')->hour;

        return $hora >= (int) $de && $hora <= (int) $ate;
    }

    public static function expDoJwt(string $jwt): ?int
    {
        $partes = explode('.', $jwt);

        if (count($partes) !== 3) {
            return null;
        }

        $payload = json_decode((string) base64_decode(strtr($partes[1], '-_', '+/')), true);
        $exp = is_array($payload) ? ($payload['exp'] ?? null) : null;

        return is_int($exp) ? $exp : null;
    }

    /** @return array{nome: string, valor: string, exp: int}|null */
    private function ler(string $portal): ?array
    {
        $p = Cache::get(self::chave($portal));

        if (! is_array($p) || (int) ($p['exp'] ?? 0) <= now()->getTimestamp()) {
            return null;
        }

        return ['nome' => (string) $p['nome'], 'valor' => (string) $p['valor'], 'exp' => (int) $p['exp']];
    }

    private static function chave(string $portal): string
    {
        return "pje_consulta_api:anubis:{$portal}";
    }
}
