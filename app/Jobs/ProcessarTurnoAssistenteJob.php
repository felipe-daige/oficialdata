<?php

namespace App\Jobs;

use App\Models\AssistenteConversa;
use App\Models\User;
use App\Services\Assistente\AcessoAssistente;
use App\Services\Assistente\CanalTurno;
use App\Services\Assistente\ClassificarTurno;
use App\Services\Assistente\ContextoTurno;
use App\Services\Assistente\ConversaAssistente;
use App\Services\Assistente\HistoricoConversa;
use App\Services\Assistente\PoliticaUso;
use App\Services\Assistente\RegistrarPedido;
use App\Services\Assistente\RegistrarUsoTurno;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Um turno do assistente fora da requisição. `tries = 1` é deliberado: turno repetido duplicaria
 * texto para o usuário. Nada de sessão no payload: a confirmação de prévia deriva da conversa.
 */
class ProcessarTurnoAssistenteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    /** Rede de segurança por fora: `assistente.segundos_max` + margem (definido no construtor, a partir da config). */
    public int $timeout = 150;

    public function __construct(
        public int $conversaId,
        public int $atorId,
        public string $turnoId,
        public string $mensagem,
    ) {
        $this->onQueue('assistente');
        // O orçamento do turno manda; cada chamada ao provedor recebe só o que sobra dele; o job morre 60 s depois.
        $this->timeout = (int) config('assistente.segundos_max', 90) + 60;
    }

    public function handle(ConversaAssistente $assistente, HistoricoConversa $historico): void
    {
        $canal = new CanalTurno($this->conversaId, $this->turnoId);
        $conversa = null;
        $antes = 0;
        $ultimoIdAntes = 0;
        $dono = null;
        $inicio = hrtime(true);
        try {
            $ator = User::find($this->atorId);
            $conversa = AssistenteConversa::doAtor($this->atorId)->whereNull('encerrada_em')->find($this->conversaId);
            $dono = $conversa ? User::find($conversa->user_id) : null;
            // Impersonação é barrada ao despachar; no job nunca há sessão de impersonação.
            if (! $conversa || ! AcessoAssistente::permitidoPara($ator, $dono, false)) {
                $canal->falhar('Acesso negado ao assistente.');

                return;
            }
            $antes = $conversa->mensagens()->count();
            $ultimoIdAntes = (int) $conversa->mensagens()->max('id');
            $resultado = $assistente->responder(
                new ContextoTurno($ator, $dono, $conversa, $canal), $this->mensagem);
            $canal->encerrar($resultado);
            $this->medirTurno($assistente, $conversa, $ultimoIdAntes, $inicio, $dono);
            // Corpus de pedidos: depois de encerrar o canal, para o navegador nunca esperar por ele. Não lança.
            $this->registrarCorpus($conversa, $resultado, $inicio);
        } catch (Throwable $e) {
            if (! $e instanceof HttpException && ! $e instanceof HttpResponseException) {
                // A mensagem de uma QueryException leva o SQL com os bindings (texto digitado, sem máscara):
                // nunca vai ao log. As demais vão truncadas.
                Log::error('Assistente IA: turno falhou', ['conversa_id' => $this->conversaId, 'classe' => $e::class,
                    'erro' => $e instanceof QueryException ? null : mb_substr($e->getMessage(), 0, 200)]);
            }
            $motivo = $e instanceof HttpException && $e->getMessage() !== ''
                ? $e->getMessage() : 'O assistente não concluiu o turno. Tente novamente.';
            if ($conversa) {
                $this->guardarParcial($conversa, $antes, $canal, $historico, $motivo);
            }
            $canal->falhar($motivo);
            if ($conversa) {
                // Depois do `guardarParcial`: a mensagem incompleta já existe e recebe os tokens gastos até a falha.
                $this->medirTurno($assistente, $conversa, $ultimoIdAntes, $inicio, $dono);
                $this->registrarCorpus($conversa, null, $inicio);
            }
        } finally {
            // Turno acabou (bem ou mal): libera a vaga "em voo" da conta.
            app(PoliticaUso::class)->fecharTurno($this->turnoId);
        }
    }

    /**
     * Nada gravado pelo turno: guarda o que o usuário viu (texto parcial incluído), marcado incompleto,
     * para a próxima mensagem não perder o contexto. Não lança.
     */
    private function guardarParcial(AssistenteConversa $conversa, ?int $antes, CanalTurno $canal, HistoricoConversa $historico, string $motivo): void
    {
        try {
            // `$antes` nulo (vindo de `failed()`, onde a contagem inicial se perdeu): o canal ainda aberto é a prova.
            if ($antes !== null && $conversa->mensagens()->count() !== $antes) {
                return;
            }
            $parcial = $canal->ler(0)['texto'];
            $historico->registrarUsuario($conversa, $this->mensagem);
            $historico->registrarAssistente($conversa, $parcial !== '' ? $parcial : $motivo, [], true);
        } catch (Throwable $e) {
            Log::warning('Assistente IA: histórico do turno incompleto não gravado', ['conversa_id' => $conversa->id, 'classe' => $e::class]);
        }
    }

    /** Tokens, custo e duração do turno (RegistrarUsoTurno não lança). */
    private function medirTurno(ConversaAssistente $assistente, AssistenteConversa $conversa, int $ultimoIdAntes, int $inicio, ?User $dono): void
    {
        app(RegistrarUsoTurno::class)->registrar($conversa, $ultimoIdAntes, $assistente->uso(),
            (int) ((hrtime(true) - $inicio) / 1_000_000), $dono);
    }

    /** O corpus nunca derruba o turno: nada aqui pode chegar ao `catch` do handle. */
    private function registrarCorpus(AssistenteConversa $conversa, ?array $resultado, int $inicio): void
    {
        try {
            app(RegistrarPedido::class)->registrar($conversa, $this->mensagem,
                ClassificarTurno::dados($resultado, (int) ((hrtime(true) - $inicio) / 1_000_000)));
        } catch (Throwable $e) {
            Log::warning('Corpus de pedidos do assistente falhou', ['conversa_id' => $conversa->id, 'erro' => $e->getMessage()]);
        }
    }

    /** Timeout ou worker morto: o `catch` do handle não roda, mas o navegador não pode ficar esperando. */
    public function failed(Throwable $e): void
    {
        app(PoliticaUso::class)->fecharTurno($this->turnoId);
        $canal = new CanalTurno($this->conversaId, $this->turnoId);
        if (! $canal->ler(0)['encerrado']) {
            $motivo = 'O assistente não concluiu o turno. Tente novamente.';
            $conversa = AssistenteConversa::doAtor($this->atorId)->whereNull('encerrada_em')->find($this->conversaId);
            if ($conversa) {
                $this->guardarParcial($conversa, null, $canal, app(HistoricoConversa::class), $motivo);
            }
            $canal->falhar($motivo);
        }
    }
}
