<?php

namespace App\Services\Rpa;

use App\Jobs\AvisarPortaAdminJob;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Sessão do ONR caída, no WhatsApp do admin (Felipe, 13/12/2026).
 *
 * A sessão vem de login HUMANO com o e-CNPJ (Lacuna Web PKI, que o robô não tem) e é mantida pelo
 * `rpa:sessao-manter`. Caiu em 10/12/2026 às 20:01 e só o e-mail e o Telegram da queda de juntas
 * avisaram, misturados aos avisos das juntas comerciais; três dias depois o que chegava no WhatsApp era
 * "recarregue o ONR", porque a prévia lia saldo ilegível como falta de crédito. Sem sessão, todo produto
 * do ONR para: este aviso diz isso e diz como religar, a cada 3 h enquanto durar.
 */
class OnrSessaoAviso
{
    private const CHAVE = 'onr:sessao:aviso-whatsapp';

    private const REPETIR_HORAS = 3;

    public function caiu(): void
    {
        // Sem nó do ONR configurado (desenvolvimento) não há sessão a cobrar.
        if (trim((string) config('rpa.onr.base_url', '')) === '') {
            return;
        }
        if (! Cache::add(self::CHAVE, 1, now()->addHours(self::REPETIR_HORAS))) {
            return;
        }
        $desde = ((array) Cache::get('rpa:juntas:estado:onr', []))['falha_desde'] ?? null;
        $quando = $desde ? Carbon::parse($desde)->timezone('America/Sao_Paulo')->format('d/m H:i') : 'agora';

        $this->admin("URGENTE: a sessão do ONR caiu (desde {$quando}). Matrícula, inteiro teor, certidões, cadeia dominial e "
            ."pesquisas do ONR estão parados até ela voltar.\n\n"
            .'Para religar: entrar em ridigital.org.br/Acesso.aspx com o e-CNPJ (Entrar com certificado Digital), '
            .'copiar o cabeçalho Cookie (F12, aba Network) e rodar php artisan rpa:sessao-importar.');
    }

    public function voltou(): void
    {
        if (Cache::pull(self::CHAVE) !== null) {
            $this->admin('A sessão do ONR voltou. Os pedidos do ONR seguem sozinhos.');
        }
    }

    private function admin(string $texto): void
    {
        Log::critical($texto);
        try {
            AvisarPortaAdminJob::dispatch($texto);
        } catch (\Throwable) {
            // o log crítico já registrou
        }
    }
}
