<?php

namespace App\Jobs;

use App\Models\ProcessoAvisoEntrega;
use App\Notifications\AvisoProcessualNotification;
use App\Services\Monitoramento\ContextoAvisoProcessual;
use App\Services\Monitoramento\ValidarEntregaProcessual;
use App\Services\Whatsapp\AvisoWhatsappService;
use App\Support\Monitoramento\MensagemWhatsappProcessual;
use App\Support\Whatsapp\AvisoWhatsapp;
use App\Support\Whatsapp\ImagemAviso;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/** Uma tentativa externa por entrega. Resultado ambíguo não ganha retry automático. */
class EnviarAvisoProcessualJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $entregaId) {}

    public function handle(AvisoWhatsappService $whatsapp, ValidarEntregaProcessual $validar, ContextoAvisoProcessual $contexto): void
    {
        $entrega = DB::transaction(function () {
            $linha = ProcessoAvisoEntrega::query()->lockForUpdate()->find($this->entregaId);
            if (! $linha || $linha->estado !== 'enfileirado') {
                return null;
            }
            $linha->update(['estado' => 'processando', 'tentativas' => $linha->tentativas + 1]);

            return $linha;
        });
        if (! $entrega) {
            return;
        }

        try {
            $entrega->load('evento.processo');
            $processo = $entrega->evento?->processo;
            $validacao = $validar->verificar($entrega);
            if ($validacao['estado']) {
                $entrega->update(['estado' => $validacao['estado'], 'erro' => $validacao['motivo']]);

                return;
            }
            $usuario = $validacao['usuario'];

            $dados = $contexto->de($entrega);
            if ($entrega->canal === 'email') {
                Notification::sendNow($usuario, new AvisoProcessualNotification(
                    $dados['numero'], $dados['categoria'], $dados['url'], $dados['data'],
                    $dados['ato'], $dados['cliente'], $dados['origem']));
                $entrega->update(['estado' => 'aceito', 'aceito_em' => now()]);

                return;
            }
            if ($entrega->canal === 'whatsapp') {
                $aviso = new AvisoWhatsapp('processo:entrega:'.$entrega->id,
                    MensagemWhatsappProcessual::aviso($dados), imagem: ImagemAviso::MOVIMENTACAO);
                $resultado = $whatsapp->enviar($usuario, $validacao['telefone'], $aviso);
                $entrega->update(['estado' => $resultado ? 'aceito' : 'indeterminado',
                    'aceito_em' => $resultado ? now() : null,
                    'erro' => $resultado ? null : 'Transporte sem confirmação inequívoca']);
            }
        } catch (\Throwable $e) {
            $entrega->update(['estado' => 'indeterminado', 'erro' => 'Falha ou resultado ambíguo do transporte']);
            Log::warning('Aviso processual sem confirmação', ['entrega_id' => $entrega->id, 'erro' => $e->getMessage()]);
        }
    }
}
