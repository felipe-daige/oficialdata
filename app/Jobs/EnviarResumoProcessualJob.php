<?php

namespace App\Jobs;

use App\Models\ProcessoAvisoEntrega;
use App\Notifications\ResumoAvisosProcessuaisNotification;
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

/** Um resumo por usuário/canal/janela/cliente; cada componente conserva sua entrega. */
class EnviarResumoProcessualJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** @param list<int> $entregaIds */
    public function __construct(public array $entregaIds) {}

    public function handle(AvisoWhatsappService $whatsapp, ValidarEntregaProcessual $validar, ContextoAvisoProcessual $contexto): void
    {
        $entregas = DB::transaction(function () {
            $linhas = ProcessoAvisoEntrega::with('evento.processo')->whereIn('id', $this->entregaIds)
                ->orderBy('id')->lockForUpdate()->get();
            $linhas = $linhas->filter(fn ($l) => $l->estado === 'enfileirado');
            $identidades = $linhas->map(fn ($l) => implode(':', [
                $l->user_id, $l->canal, $l->frequencia, $l->grupo_chave,
                $l->evento?->processo?->user_id,
            ]))->unique();
            if ($identidades->count() > 1) {
                ProcessoAvisoEntrega::whereIn('id', $linhas->pluck('id'))
                    ->update(['estado' => 'indisponivel', 'erro' => 'Grupo de entrega inconsistente']);

                return collect();
            }
            foreach ($linhas as $linha) {
                $linha->update(['estado' => 'processando', 'tentativas' => $linha->tentativas + 1]);
            }

            return $linhas;
        });
        if ($entregas->isEmpty()) {
            return;
        }
        $entregas->load('evento.processo');
        $validas = collect();
        foreach ($entregas as $entrega) {
            $resultado = $validar->verificar($entrega);
            if ($resultado['estado']) {
                $entrega->update(['estado' => $resultado['estado'], 'erro' => $resultado['motivo']]);
            } else {
                $validas->push($entrega);
            }
        }
        if ($validas->isEmpty()) {
            return;
        }
        $primeira = $validas->first();
        $primeiraValidacao = $validar->verificar($primeira);
        $usuario = $primeiraValidacao['usuario'];
        $linhas = [];
        $contextos = [];
        $porCliente = $validas->groupBy(fn ($e) => $e->evento->processo->cliente_id ?: 'sem-cliente');
        foreach ($porCliente as $grupo) {
            $primeiroContexto = $contexto->de($grupo->first());
            $linhas[] = 'Cliente: '.$primeiroContexto['cliente'];
            foreach ($grupo as $entrega) {
                $item = $contexto->de($entrega);
                $contextos[] = $item;
                $linhas[] = $item['numero'].' · '.$item['categoria'].' · '.$item['ato']
                    .' · ato em '.$item['data'].' · '.$item['origem'];
            }
        }
        try {
            if ($primeira->canal === 'email') {
                Notification::sendNow($usuario, new ResumoAvisosProcessuaisNotification(
                    $linhas, url('/app/processos'), $validas->count()));
                $this->marcar($validas, 'aceito');

                return;
            }
            $texto = MensagemWhatsappProcessual::resumo($contextos, url('/app/processos'));
            $aviso = new AvisoWhatsapp('processo:resumo:'.implode('-', $this->entregaIds), $texto, imagem: ImagemAviso::RESUMO_PROCESSOS);
            $resultado = $whatsapp->enviar($usuario, $primeiraValidacao['telefone'], $aviso);
            $this->marcar($validas, $resultado ? 'aceito' : 'indeterminado',
                $resultado ? null : 'Transporte sem confirmação inequívoca');
        } catch (\Throwable $e) {
            $this->marcar($validas, 'indeterminado', 'Falha ou resultado ambíguo do transporte');
            Log::warning('Resumo processual sem confirmação', ['ids' => $this->entregaIds, 'erro' => $e->getMessage()]);
        }
    }

    private function marcar($entregas, string $estado, ?string $erro = null): void
    {
        ProcessoAvisoEntrega::whereIn('id', $entregas->pluck('id'))->update([
            'estado' => $estado, 'erro' => $erro, 'aceito_em' => $estado === 'aceito' ? now() : null,
        ]);
    }
}
