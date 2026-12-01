<?php

namespace App\Services\Provedores;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Saldo REAL na IPRoyal, lido da API do painel (01/12/2026).
 *
 * 🔴 **Por que existe.** O cartão de `/app/admin/provedores` calculava a validade dos proxies pela
 * data do último pagamento REGISTRADO aqui (+30 dias). Ninguém registrou as renovações de outubro e
 * novembro, então o lembrete diário mandou "vencida, fontes fora do ar" por um mês, com o residencial
 * respondendo e o ISP renovado. E a data nem vale para o residencial: o tráfego dele não expira, o
 * que corta é o GB acabar (402).
 *
 * Três leituras, todas **só GET**. O mesmo token também compra proxy na API de revenda, e nada aqui
 * chama endpoint de escrita.
 *
 * Toda leitura é best-effort: sem token, com timeout ou resposta estranha, devolve `null` e o cartão
 * volta ao cálculo antigo (data + consumo medido). Cache curto (`provedores.iproyal.cache_minutos`)
 * para o painel e o lembrete das 09:05 não baterem na API a cada render. Falha não é cacheada: a
 * próxima leitura tenta de novo.
 *
 * Contrato: docs/plataforma/egresso-e-proxies.md, seção "Saldo real pela API da IPRoyal".
 */
class IproyalApi
{
    private const RESI = 'https://resi-api.iproyal.com/v1';

    private const PAINEL = 'https://apid.iproyal.com/v1/reseller';

    public function configurada(): bool
    {
        return $this->token() !== '';
    }

    /** Tráfego residencial RESTANTE, em GB (`/v1/me` → `available_traffic`). */
    public function trafegoResidencialGb(): ?float
    {
        $dados = $this->lerComCache('trafego', function () {
            $json = $this->get(self::RESI.'/me', ['Authorization' => 'Bearer '.$this->token()]);

            return is_array($json) && is_numeric($json['available_traffic'] ?? null)
                ? ['gb' => (float) $json['available_traffic']]
                : null;
        });

        return $dados['gb'] ?? null;
    }

    /** Saldo da carteira da conta, em US$ (`/reseller/balance`, corpo é um número solto). */
    public function saldoContaUsd(): ?float
    {
        $dados = $this->lerComCache('carteira', function () {
            $json = $this->get(self::PAINEL.'/balance', $this->cabecalhoPainel());

            return is_numeric($json) ? ['usd' => (float) $json] : null;
        });

        return $dados['usd'] ?? null;
    }

    /**
     * O pedido ISP ativo que vence por último: data de expiração e se a renovação automática está
     * ligada. `null` sem pedido confirmado ou sem leitura.
     *
     * @return array{expira: Carbon, renovacao_automatica: bool, pedido: int}|null
     */
    public function pedidoIsp(): ?array
    {
        $dados = $this->lerComCache('pedido_isp', function () {
            $json = $this->get(self::PAINEL.'/orders', $this->cabecalhoPainel(), [
                'product_id' => (int) config('provedores.iproyal.produto_isp_id', 9),
                'status' => 'confirmed',
                'page' => 1,
                'per_page' => 50,
            ]);

            if (! is_array($json) || ! is_array($json['data'] ?? null)) {
                return null;
            }

            $melhor = null;

            foreach ($json['data'] as $pedido) {
                $expira = $this->data($pedido['expire_date'] ?? null);

                if (($pedido['status'] ?? null) !== 'confirmed' || $expira === null) {
                    continue;
                }

                if ($melhor === null || $expira->gt(Carbon::parse($melhor['expira']))) {
                    $melhor = [
                        'expira' => $expira->toIso8601String(),
                        'renovacao_automatica' => (bool) ($pedido['auto_extend_settings']['is_enabled'] ?? false),
                        'pedido' => (int) ($pedido['id'] ?? 0),
                    ];
                }
            }

            return $melhor;
        });

        return $dados === null ? null : [
            'expira' => Carbon::parse($dados['expira']),
            'renovacao_automatica' => (bool) $dados['renovacao_automatica'],
            'pedido' => (int) $dados['pedido'],
        ];
    }

    /** Lê do cache; sem cache, consulta e guarda só o que deu certo. */
    private function lerComCache(string $chave, callable $ler): ?array
    {
        if (! $this->configurada()) {
            return null;
        }

        $cacheKey = "iproyal-api:{$chave}";
        $guardado = Cache::get($cacheKey);

        if (is_array($guardado)) {
            return $guardado;
        }

        $dados = $ler();

        if ($dados !== null) {
            Cache::put($cacheKey, $dados, now()->addMinutes(max(1, (int) config('provedores.iproyal.cache_minutos', 10))));
        }

        return $dados;
    }

    private function get(string $url, array $cabecalhos, array $query = []): mixed
    {
        try {
            $resp = Http::timeout(10)->acceptJson()->withHeaders($cabecalhos)->get($url, $query);

            if (! $resp->successful()) {
                Log::warning('iproyal-api: leitura recusada', ['url' => $url, 'status' => $resp->status()]);

                return null;
            }

            return $resp->json();
        } catch (\Throwable $e) {
            Log::warning('iproyal-api: leitura falhou', ['url' => $url, 'erro' => $e->getMessage()]);

            return null;
        }
    }

    /** `expire_date` vem como "2026-12-06 21:48:04" (UTC) ou "-" quando o produto não expira. */
    private function data(mixed $valor): ?Carbon
    {
        if (! is_string($valor) || ! preg_match('/^\d{4}-\d{2}-\d{2}/', $valor)) {
            return null;
        }

        try {
            return Carbon::parse($valor, 'UTC');
        } catch (\Throwable) {
            return null;
        }
    }

    private function cabecalhoPainel(): array
    {
        return ['X-Access-Token' => $this->token()];
    }

    private function token(): string
    {
        return trim((string) config('provedores.iproyal.token', ''));
    }
}
