<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AssistenteConversa;
use App\Services\Assistente\AcessoAssistente;
use App\Services\Assistente\CanalTurno;
use Illuminate\Http\Request;

/**
 * SSE de um turno do assistente. Só lê o `CanalTurno` (o job escreve); reconectar com `?offset=N`
 * devolve apenas o texto posterior a N. Eventos: `texto`, `etapa`, `fim`, `erro`.
 */
class AssistenteStreamController extends Controller
{
    private const ROTULOS = [
        'contexto_conta' => 'Lendo o resumo da conta',
        'buscar_processos' => 'Buscando processos',
        'calcular_custo' => 'Calculando o custo',
        'processos_movimentados' => 'Conferindo movimentações dos processos',
        'abrir_tela' => 'Montando o atalho para a tela',
        'catalogo_fontes' => 'Lendo o catálogo de fontes',
        'buscar_alvo' => 'Procurando o alvo no acervo',
        'preparar_consulta' => 'Conferindo o pedido de consulta',
        'pastas_processos' => 'Lendo as pastas de processos',
        'organizar_pastas' => 'Montando a mudança nas pastas',
    ];

    public function __invoke(Request $request, int $conversa, string $turno)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        $ator = $request->attributes->get('account_context')?->actor() ?? $request->user();
        // Conversa de outro ator, encerrada ou inexistente: 403, nunca 404 (não revela o id).
        abort_unless(AssistenteConversa::doAtor($ator->id)->whereNull('encerrada_em')->whereKey($conversa)->exists(), 403);

        $offset = max(0, (int) $request->query('offset', 0));
        $canal = new CanalTurno($conversa, $turno);
        $intervalo = max(1, (int) config('assistente.stream_intervalo_ms', 400)) * 1000;
        $limite = microtime(true) + (float) config('assistente.stream_segundos', 300);
        // O laço segura a requisição por minutos: soltar o lock de sessão para não travar o resto da tela.
        if ($request->hasSession()) {
            $request->session()->save();
        }

        return response()->stream(function () use ($canal, $offset, $intervalo, $limite) {
            @ini_set('output_buffering', 'Off');
            @ini_set('zlib.output_compression', 'Off');
            echo str_repeat(' ', 2048)."\n: assistente\nretry: 2000\n\n";
            $this->descarregar();
            $etapasEnviadas = 0;
            do {
                // Canal ausente = turno inexistente ou expirado (cache limpo, TTL): termina em vez de girar até o teto.
                if (! $canal->existe()) {
                    $this->evento('erro', ['mensagem' => 'Este turno expirou ou não existe mais. Envie a mensagem de novo.']);

                    return;
                }
                $e = $canal->ler($offset);
                if ($e['texto'] !== '') {
                    $offset = $e['offset'];
                    $this->evento('texto', ['offset' => $offset, 'pedaco' => $e['texto']]);
                }
                foreach (array_slice($e['etapas'], $etapasEnviadas, null, true) as $i => $etapa) {
                    $chave = (string) ($etapa['ferramenta'] ?? '');
                    $this->evento('etapa', ['indice' => $i, 'chave' => $chave, 'estado' => (string) ($etapa['status'] ?? ''),
                        'rotulo' => self::ROTULOS[$chave] ?? 'Consultando ferramenta']);
                }
                $etapasEnviadas = count($e['etapas']);
                if ($e['encerrado']) {
                    if ($e['erro'] !== null) {
                        $this->evento('erro', ['mensagem' => $e['erro']]);
                    } else {
                        $r = $canal->resultado() ?? [];
                        $this->evento('fim', ['mensagem' => (string) ($r['mensagem'] ?? ''), 'resultados' => $r['resultados'] ?? [],
                            'incompleta' => (bool) ($r['incompleta'] ?? false)]);
                    }

                    return;
                }
                // Comentário SSE a cada volta: sem escrita o PHP não percebe o cliente que foi embora.
                echo ": hb\n\n";
                $this->descarregar();
                usleep($intervalo);
            } while (microtime(true) < $limite && ! connection_aborted());
        }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache, no-store', 'X-Accel-Buffering' => 'no']);
    }

    private function evento(string $nome, array $dados): void
    {
        echo "event: {$nome}\ndata: ".json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n";
        $this->descarregar();
    }

    private function descarregar(): void
    {
        if (ob_get_level() > 0) {
            @ob_flush();
        }
        flush();
    }
}
