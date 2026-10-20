<?php

namespace App\Services\Rpa;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Autoriza UM ato pago no robô do ONR (emolumento: certidão, visualização, pesquisa prévia).
 *
 * 🔴🔴 Regra do Felipe (20/10/2026): robô nenhum gasta emolumento sem a chamada de um usuário ou a
 * aprovação dele. Naquele dia a suíte de testes protocolou 3 atos reais (R$ 177,04) porque bastava
 * ter o `RPA_TOKEN` para mandar o robô pagar. Agora o robô exige, ANTES de pagar, um arquivo de
 * autorização que só a produção escreve: ele mora em `storage/app/private/rpa/atos-autorizados/`,
 * no volume `app_storage`, que app, workers e scheduler montam e o container de testes NÃO monta.
 *
 * A produção só autoriza com um lote real no banco de produção, de um usuário existente, e fora das
 * origens internas — essas só com aprovação explícita (`php artisan onr:aprovar-ato {lote}`).
 * Origem nula passa: telas antigas e algumas atuais ainda abrem lote sem ela, e 24 pedidos legítimos
 * ao ONR vieram assim.
 */
class AutorizacaoAtoPago
{
    /** Lote destas origens é nosso, não de cliente: só paga com aprovação do Felipe. */
    public const ORIGENS_INTERNAS = ['smoke', 'teste', 'backfill', 'manual'];

    /** Validade do arquivo: cobre preparo + captcha + envio com folga, e não fica de pé para reuso. */
    private const VALIDADE_MINUTOS = 30;

    public static function diretorio(): string
    {
        return storage_path('app/private/rpa/atos-autorizados');
    }

    public static function chaveAprovacao(int $loteId): string
    {
        return 'onr:ato-aprovado:'.$loteId;
    }

    /**
     * @param  string  $rota  `certidao`, `vm`, `pnb-pagar` ou `pnb-pesquisa` — o robô confere a mesma.
     * @param  string  $chave  a chave que vai no corpo do ato (idempotência ou id da cobrança).
     */
    public function autorizar(string $rota, string $chave, ?int $loteId, ?float $valorMaximo): bool
    {
        $recusa = $this->motivoDeRecusa($chave, $loteId);
        if ($recusa !== null) {
            Log::warning('Ato pago no ONR NÃO autorizado', ['rota' => $rota, 'chave' => $chave, 'lote' => $loteId, 'motivo' => $recusa]);

            return false;
        }

        $lote = DB::table('consulta_lotes')->where('id', $loteId)->first(['id', 'user_id', 'origem']);
        File::ensureDirectoryExists(self::diretorio());
        $destino = self::diretorio().'/'.$chave.'.json';
        $tmp = $destino.'.tmp';
        File::put($tmp, (string) json_encode([
            'chave' => $chave,
            'rota' => $rota,
            'lote_id' => (int) $lote->id,
            'user_id' => (int) $lote->user_id,
            'origem' => $lote->origem,
            'valor_maximo' => $valorMaximo !== null ? round($valorMaximo, 2) : null,
            'criado_em' => now()->toIso8601String(),
            'expira_em' => now()->addMinutes(self::VALIDADE_MINUTOS)->toIso8601String(),
        ]));
        File::move($tmp, $destino);

        return true;
    }

    private function motivoDeRecusa(string $chave, ?int $loteId): ?string
    {
        if (! preg_match('/^[A-Za-z0-9-]{8,80}$/D', $chave)) {
            return 'chave inválida';
        }
        if ($loteId === null) {
            return 'ato sem lote';
        }

        $lote = DB::table('consulta_lotes')->where('id', $loteId)->first(['id', 'user_id', 'origem']);
        if ($lote === null) {
            return 'lote inexistente no banco de produção';
        }
        if (! DB::table('users')->where('id', $lote->user_id)->exists()) {
            return 'lote sem usuário';
        }
        if (in_array($lote->origem, self::ORIGENS_INTERNAS, true) && ! Cache::get(self::chaveAprovacao($loteId))) {
            return "lote de origem interna ({$lote->origem}) sem aprovação";
        }

        return null;
    }
}
