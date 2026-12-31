<?php

namespace App\Jobs;

use App\Models\TrialQualificacao;
use App\Services\Whatsapp\EvolutionWhatsappService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class AvisarPedidoTrialAdminJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 90;

    public int $uniqueFor = 3600;

    public function __construct(public int $qualificacaoId) {}

    public function uniqueId(): string
    {
        return 'pedido-trial:'.$this->qualificacaoId;
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(EvolutionWhatsappService $whatsapp): void
    {
        $pedido = TrialQualificacao::with('user')->find($this->qualificacaoId);
        if (! $pedido || ! $pedido->user || data_get($pedido->respostas, '_aviso_admin_em')) {
            return;
        }
        $telefone = (string) config('trial.aviso_admin_whatsapp');
        if ($telefone === '') {
            throw new \RuntimeException('Destino do aviso de trial não configurado.');
        }
        $texto = 'Novo pedido de trial do '.\App\Support\TrialOferta::plano().': '.$pedido->user->name.'.'
            ."\nE-mail: ".$pedido->user->email
            ."\nTelefone: ".($pedido->user->telefone ?: 'não informado')
            ."\nAprovar ou negar: ".route('app.admin.index', ['fila' => 'qualificacoes', 'detalhes' => 1, 'pedido' => $pedido->id])
            ."\nTrial de ".config('trial.validade_dias').' dias. Nenhum saldo ou trial foi liberado automaticamente.';
        $whatsapp->enviarTexto($telefone, $texto);
        $pedido->respostas = array_replace((array) $pedido->respostas, ['_aviso_admin_em' => now()->toIso8601String()]);
        $pedido->save();
    }
}
