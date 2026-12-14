<?php

namespace App\Jobs;

use App\Models\DossiePedido;
use App\Services\Investigacao\DossieExport;
use App\Services\Investigacao\DossiePacote;
use App\Support\LimiteMemoria;
use App\Support\PdfReport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Monta o dossiê fora da requisição.
 *
 * 🔴 **Por que fila.** Medido no caso 20: 9 s sem imagens, e o mesmo dossiê com fachadas levou
 * 10 s só baixando foto (§6.1 da prospecção). Requisição HTTP não renderiza 39 páginas — e o
 * usuário fica olhando um spinner que o proxy pode cortar antes do fim.
 *
 * 🔴 **`tries = 1`.** Este job COBRA. Retry automático de trabalho pago é bug de dinheiro: a
 * cobrança acontece no controller, antes do despacho, e uma segunda execução entregaria o mesmo
 * arquivo já pago ou, pior, cobraria de novo se a lógica mudasse de lugar. Falhou, o pedido conta
 * o motivo e o usuário decide se pede outro.
 *
 * ⚠️ **O `memory_limit` é subido AQUI, e é metade da razão de a fila existir.** O pico medido é de
 * 130 MB sem imagens; com fachadas embutidas passa de 200 MB. Afrouxar o limite do container
 * inteiro para atender ao dossiê deixaria qualquer vazamento de qualquer outro caminho crescer
 * junto — o teto largo tem de valer só para este trabalho.
 */
class GerarDossieInvestigacaoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public int $pedidoId) {}

    public function handle(DossieExport $export, DossiePacote $pacote): void
    {
        $pedido = DossiePedido::with(['investigacao', 'user'])->find($this->pedidoId);

        if ($pedido === null || ! $pedido->aberto()) {
            return;
        }

        LimiteMemoria::garantir('768M');

        $pedido->update(['status' => DossiePedido::STATUS_PROCESSANDO, 'iniciado_em' => now()]);

        try {
            $opcoes = $pedido->opcoes ?? [];

            $dados = $export->montar(
                $pedido->investigacao,
                comImagens: (bool) ($opcoes['imagens'] ?? false),
                comLeitura: (bool) ($opcoes['leitura'] ?? false),
            );

            $pdf = PdfReport::render('reports.dossie-investigacao.relatorio', $dados)->output();

            // 🔴 O arquivo mora na raiz de Meus Arquivos do usuário: é de lá que a central lista,
            // conta cota e permite excluir. Um diretório próprio exigiria ensinar as três coisas
            // ao `ArquivoUsuarioService` para ganhar só um rótulo diferente.
            $nome = Str::slug('dossie-'.($pedido->investigacao->nome ?: $pedido->investigacao->alvo_documento).'-'.$pedido->investigacao->id)
                .'-'.now()->format('Ymd-His');

            $path = "arquivos/{$pedido->user_id}/{$nome}.".(($opcoes['zip'] ?? true) ? 'zip' : 'pdf');

            if ($opcoes['zip'] ?? true) {
                $temporario = $pacote->gerar($dados, $pdf, storage_path('app/temp/'.$nome.'.zip'));
                Storage::disk('local')->put($path, (string) file_get_contents($temporario));
                @unlink($temporario);
            } else {
                Storage::disk('local')->put($path, $pdf);
            }

            $pedido->update([
                'status' => DossiePedido::STATUS_PRONTO,
                'arquivo_path' => $path,
                'hash_doc' => $dados['hashDoc'] ?? null,
                'paginas' => preg_match_all('#/Type\s*/Page[^s]#', $pdf) ?: null,
                'bytes' => (int) Storage::disk('local')->size($path),
                'concluido_em' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Falha ao gerar dossiê de investigação', [
                'pedido' => $pedido->id,
                'investigacao' => $pedido->investigacao_id,
                'erro' => $e->getMessage(),
            ]);

            $this->marcarErro($pedido, $e->getMessage());
        }
    }

    /**
     * ⚠️ Memória exaurida é erro FATAL e não passa pelo `catch` acima — o worker morre e o pedido
     * ficaria "processando" para sempre, com o usuário esperando uma tela que nunca muda. Este
     * gancho é o que fecha a linha quando o processo cai por qualquer motivo.
     */
    public function failed(\Throwable $e): void
    {
        $pedido = DossiePedido::find($this->pedidoId);

        if ($pedido !== null && $pedido->aberto()) {
            $this->marcarErro($pedido, $e->getMessage());
        }
    }

    private function marcarErro(DossiePedido $pedido, string $erro): void
    {
        $pedido->update([
            'status' => DossiePedido::STATUS_ERRO,
            // A mensagem crua pode carregar caminho de servidor; o usuário lê um resumo e o log
            // guarda o resto.
            'erro' => Str::limit($erro, 300),
            'concluido_em' => now(),
        ]);
    }
}
