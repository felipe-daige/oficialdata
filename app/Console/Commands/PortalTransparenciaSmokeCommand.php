<?php

namespace App\Console\Commands;

use App\Services\Consultas\PortalTransparencia\EndpointCgu;
use App\Services\Consultas\Providers\PortalTransparenciaProvider;
use Illuminate\Console\Command;

/**
 * Recon do provider nativo do Portal da Transparência — delega ao {@see PortalTransparenciaProvider}
 * real e imprime o envelope traduzido, sem tocar em saldo nem em banco.
 *
 * A chamada à API da CGU é REAL, mas GRATUITA (custo R$ 0). Usa `PORTAL_TRANSPARENCIA_API_KEY` do
 * `.env`. Rodar só com documento conhecido, anotando o resultado em
 * `docs/provedores/cgu/portal-transparencia-smokes.md`.
 */
class PortalTransparenciaSmokeCommand extends Command
{
    protected $signature = 'portal-transparencia:smoke {slug : ceis|cnep|cepim|leniencia (ou o slug InfoSimples completo)} {documento : CPF (11) ou CNPJ (14), só números}';

    protected $description = 'Recon gratuito: chama o provider nativo do Portal da Transparência sem cobrar saldo nem persistir.';

    public function handle(): int
    {
        $this->warn('Smoke: NÃO cobra saldo, NÃO persiste. Chama a API oficial da CGU direto (custo R$ 0).');

        $slug = (string) $this->argument('slug');
        if (! str_contains($slug, '/')) {
            $slug = 'portal-transparencia/'.$slug;
        }

        if (EndpointCgu::deSlug($slug) === null) {
            $this->error("slug desconhecido: {$slug} (use ceis|cnep|cepim|leniencia)");

            return self::FAILURE;
        }

        $doc = preg_replace('/\D/', '', (string) $this->argument('documento'));
        if (strlen($doc) !== 11 && strlen($doc) !== 14) {
            $this->error('documento deve ter 11 (CPF) ou 14 (CNPJ) dígitos.');

            return self::FAILURE;
        }

        $t0 = microtime(true);
        $resp = app(PortalTransparenciaProvider::class)->consultar($slug, ['documento' => $doc]);
        $dt = round(microtime(true) - $t0, 1);

        $this->line("status: {$resp->status}  http: {$resp->httpCode}  billable: ".var_export($resp->billable, true)
            .'  price: '.var_export($resp->price, true)."  ({$dt}s)");

        if ($resp->mensagem) {
            $this->line('mensagem: '.$resp->mensagem);
        }

        $this->line('data_count: '.($resp->raw['data_count'] ?? '—')
            .'  relacao_completa: '.var_export($resp->raw['_relacao_completa'] ?? null, true)
            .'  nome: '.($resp->raw['nome'] ?? '—'));

        foreach (array_slice($resp->raw['data'] ?? [], 0, 5) as $i => $r) {
            $this->line("  [$i] ".json_encode($r, JSON_UNESCAPED_UNICODE));
        }

        return in_array($resp->status, ['retry', 'fatal'], true) ? self::FAILURE : self::SUCCESS;
    }
}
