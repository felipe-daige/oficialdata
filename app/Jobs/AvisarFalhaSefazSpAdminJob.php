<?php

namespace App\Jobs;

use App\Services\Whatsapp\EvolutionWhatsappService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

/**
 * Aviso no WhatsApp administrativo quando a CND estadual de SP pelo SIDEB próprio para de sair
 * (Felipe, 09/12/2026). Três motivos, cada um com no máximo um aviso por hora:
 *
 * - `RELOGIN_FALHOU`: o login automático no gov.br (e-CNPJ + 2Captcha) foi recusado ou barrado pelo freio.
 * - `INALCANCAVEL`: o atendente 3018 no `rpa-1` não respondeu.
 * - `TRAVA`: há um ato a conferir; o mesmo documento fica bloqueado até alguém liberar.
 * - `CPEN_PRIMEIRA` (21/12/2026): aviso ÚNICO no primeiro pedido real de positiva com efeito de
 *   negativa, a espécie que travou o SP em 15/12 e cujo download do PDF só foi provado em teste.
 *
 * Mesmo número do resumo diário e dos pedidos de trial (`trial.aviso_admin_whatsapp`).
 */
class AvisarFalhaSefazSpAdminJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const MOTIVOS = ['RELOGIN_FALHOU', 'INALCANCAVEL', 'TRAVA'];

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public string $motivo, public ?string $detalhe = null) {}

    public const CPEN_PRIMEIRA = 'CPEN_PRIMEIRA';

    /** Uma vez só (o cache guarda a marca por anos): pede a conferência humana do 1º caso real. */
    public static function primeiraCpen(string $desfecho): bool
    {
        if (! Cache::add('aviso:sefaz-sp:cpen-primeira', true, now()->addYears(5))) {
            return false;
        }
        self::dispatch(self::CPEN_PRIMEIRA, mb_substr($desfecho, 0, 160));

        return true;
    }

    /** Um aviso por motivo por hora: instabilidade que dura a manhã não vira uma mensagem por pedido. */
    public static function avisar(string $motivo, ?string $detalhe = null): bool
    {
        if (! in_array($motivo, self::MOTIVOS, true) || ! Cache::add('aviso:sefaz-sp:'.$motivo, true, 3600)) {
            return false;
        }
        self::dispatch($motivo, $detalhe !== null ? mb_substr($detalhe, 0, 160) : null);

        return true;
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(EvolutionWhatsappService $whatsapp): void
    {
        $telefone = (string) config('trial.aviso_admin_whatsapp');
        if ($telefone === '') {
            throw new \RuntimeException('Destino do aviso administrativo não configurado.');
        }
        $whatsapp->enviarTexto($telefone, self::texto($this->motivo, $this->detalhe));
    }

    public static function texto(string $motivo, ?string $detalhe = null): string
    {
        if ($motivo === self::CPEN_PRIMEIRA) {
            return 'CND estadual SP: chegou o primeiro pedido real com certidão positiva com efeito de negativa.'
                .($detalhe ? "\nDesfecho: ".$detalhe : '')
                ."\nConfira na consulta se o PDF e o vencimento saíram certos. Este aviso não se repete.";
        }
        $linha = match ($motivo) {
            'RELOGIN_FALHOU' => 'CND estadual SP: o login automático no gov.br falhou.',
            'INALCANCAVEL' => 'CND estadual SP: o robô de SP (atendente 3018) não respondeu.',
            'TRAVA' => 'CND estadual SP: há um ato a conferir. O mesmo documento fica bloqueado até a conferência.',
            default => 'CND estadual SP: falha no robô próprio.',
        };

        return $linha
            .($detalhe ? "\nMotivo: ".$detalhe : '')
            .($motivo === 'TRAVA'
                ? "\nO pedido afetado é estornado e aguarda conferência manual."
                : "\nPedidos de SP voltam para nova tentativa, sem cobrança.")
            ."\nPróximo aviso deste tipo em no mínimo 1 hora.";
    }
}
