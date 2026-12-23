<?php

namespace App\Jobs;

use App\Models\DossiePedido;
use App\Services\Investigacao\DossieCaso;
use App\Services\Investigacao\LeituraAssistida;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Monta o Dossiê do Caso fora da requisição, em uma ou duas passagens.
 *
 * Sem leitura com IA: monta, renderiza e grava o pacote. Com ela, a primeira passagem só pede o
 * texto à IA e para em `revisao`; a revisão devolve o pedido à fila e a segunda passagem
 * renderiza com o texto revisado. A IA que falha não derruba o pedido: ele segue sem a folha 4.
 *
 * 🔴 `tries = 1`: a cobrança é feita antes do despacho, e retry de trabalho pago é bug de
 * dinheiro. `timeout = 540`, abaixo dos 600 s do worker: duas tentativas de 180 s da IA e a
 * montagem cabem. O pior caso medido está em docs/plataforma/pdf.md ("Dossiê do Caso").
 */
class GerarDossieInvestigacaoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 540;

    public function __construct(public int $pedidoId) {}

    public function handle(DossieCaso $dossie, LeituraAssistida $leitura): void
    {
        $pedido = DossiePedido::with('investigacao')->find($this->pedidoId);
        if ($pedido === null || $pedido->status !== DossiePedido::STATUS_FILA || $pedido->investigacao === null) {
            return;
        }
        $pedido->update(['status' => DossiePedido::STATUS_PROCESSANDO, 'iniciado_em' => $pedido->iniciado_em ?? now()]);
        $opcoes = $pedido->opcoes ?? [];
        $dados = null;
        try {
            if (($opcoes['leitura'] ?? false) && ! array_key_exists('ia', $opcoes)) {
                $dados = $dossie->montar($pedido->investigacao);
                $texto = $leitura->ler($dados['fatos']);
                DossieCaso::limpar($dados);
                if ($texto !== null) {
                    $pedido->update(['status' => DossiePedido::STATUS_REVISAO, 'opcoes' => ['ia' => $texto, 'fatos' => $dados['fatos']] + $opcoes]);

                    return;
                }
                $opcoes['ia'] = null;
                $pedido->update(['opcoes' => $opcoes]);
            }
            $dados = $dossie->montar($pedido->investigacao, $opcoes['ia'] ?? null);
            $pdf = $dossie->pdf($dados);
            $nome = Str::slug('dossie-'.($pedido->investigacao->nome ?: $pedido->investigacao->alvo_documento).'-'.$pedido->investigacao->id).'-'.now()->format('Ymd-His');
            // Na raiz de Meus Arquivos do usuário: é de lá que a central lista, conta a cota e exclui.
            $path = "arquivos/{$pedido->user_id}/{$nome}.zip";
            $zip = tempnam(sys_get_temp_dir(), 'dossie-');
            try {
                $dossie->zip($dados, $pdf, $zip);
                $fluxo = fopen($zip, 'rb');
                Storage::disk('local')->put($path, $fluxo);
                is_resource($fluxo) && fclose($fluxo);
            } finally {
                @unlink($zip);
            }
            $pedido->update([
                'status' => DossiePedido::STATUS_PRONTO,
                'arquivo_path' => $path,
                'hash_doc' => $dados['hashDoc'],
                'paginas' => count($dados['paginas']) + array_sum(array_column($dados['arquivos'], 'paginas')),
                'bytes' => (int) Storage::disk('local')->size($path),
                'concluido_em' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Falha ao gerar o Dossiê do Caso', ['pedido' => $pedido->id, 'investigacao' => $pedido->investigacao_id, 'erro' => $e->getMessage()]);
            $this->marcarErro($pedido, $e->getMessage());
        } finally {
            if ($dados !== null) {
                DossieCaso::limpar($dados);
            }
        }
    }

    /** Erro fatal (memória, tempo) não passa pelo `catch`: sem isto o pedido ficaria aberto para sempre. */
    public function failed(\Throwable $e): void
    {
        $pedido = DossiePedido::find($this->pedidoId);
        if ($pedido !== null && $pedido->aberto()) {
            $this->marcarErro($pedido, $e->getMessage());
        }
    }

    private function marcarErro(DossiePedido $pedido, string $erro): void
    {
        // A mensagem crua pode trazer caminho do servidor; o usuário lê um resumo e o log guarda o resto.
        $pedido->update(['status' => DossiePedido::STATUS_ERRO, 'erro' => Str::limit($erro, 300), 'concluido_em' => now()]);
    }
}
