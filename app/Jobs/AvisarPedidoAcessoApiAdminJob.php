<?php

namespace App\Jobs;

use App\Models\Account;
use App\Services\Whatsapp\EvolutionWhatsappService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso ao WhatsApp administrativo de que uma conta pediu a liberação da API (mesmo destino e mesmo
 * molde do pedido de trial, `AvisarPedidoTrialAdminJob`). Nada é liberado aqui: quem abre a porta é o
 * admin, na ficha do usuário.
 */
class AvisarPedidoAcessoApiAdminJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 90;

    public int $uniqueFor = 3600;

    public function __construct(public int $accountId) {}

    public function uniqueId(): string
    {
        return 'pedido-api:'.$this->accountId;
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(EvolutionWhatsappService $whatsapp): void
    {
        $conta = Account::with('owner')->find($this->accountId);
        if (! $conta || ! $conta->owner || $conta->api_pedida_em === null || $conta->api_liberada_em !== null) {
            return;
        }

        $telefone = (string) config('trial.aviso_admin_whatsapp');
        if ($telefone === '') {
            throw new \RuntimeException('Destino do aviso de pedido de API não configurado.');
        }

        $dono = $conta->owner;
        $texto = 'Pedido de liberação da API: '.$dono->name.'.'
            ."\nE-mail: ".$dono->email
            ."\nTelefone: ".($dono->telefone ?: 'não informado')
            ."\nConta #".$conta->id.'. Liberar em: '.url('/app/admin/usuarios/'.$dono->id).' (bloco Acesso à API).'
            ."\nNada foi liberado automaticamente.";

        $whatsapp->enviarTexto($telefone, $texto);
    }
}
