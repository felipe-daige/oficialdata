<?php

namespace App\Jobs;

use App\Models\ConsultaResultado;
use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Tjba\ConferenciaDocumentoTjba;
use App\Services\Rpa\RpaClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Busca o PDF OFICIAL de uma certidão do TJBA que não veio junto do veredito.
 *
 * O caminho normal é o documento sair NA MESMA hora (`TjbaCertidoesProvider::documentoOficial`,
 * orçamento de 20 s). Quando não sai — robô ocupado, origem lenta, positiva grande —, o resultado é
 * entregue com o veredito e o card mostra o botão "a caminho", opaco; este job é quem o acende.
 * Mesmo molde do `ImprimirComprovantePesquisaPreviaJob`.
 *
 * 🔴 **Retry aqui é SEGURO, e por isso insiste por horas.** A certidão já foi emitida e o cliente já
 * foi cobrado: isto é só LER um documento que existe no portal, de graça, repetível durante os 30
 * dias de validade. Não há dinheiro nem protocolo em jogo — ao contrário das fontes que protocolam,
 * onde retry é bug de dinheiro.
 *
 * 🔴 **O PDF é CONFERIDO antes de ser anexado** (`ConferenciaDocumentoTjba`): número, documento,
 * natureza e veredito. Se contradisser a API, NADA é anexado, o bloco vira INDETERMINADO e o admin
 * recebe uma pendência — o cliente já viu um veredito, e alguém tem de olhar.
 */
class BaixarDocumentoTjbaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 6;

    /** Uma positiva grande leva ~18 s no robô; a folga cobre fila e origem lenta. */
    public int $timeout = 240;

    /** ~1h40 de insistência: a pendura típica da origem é uma janela, não um sorteio. */
    public array $backoff = [30, 120, 600, 1800, 3600];

    public function __construct(
        public int $loteId,
        public string $alvoTipo,
        public int $alvoId,
        public int $userId,
        public string $chave,
    ) {}

    public function handle(RpaClient $rpa, ConferenciaDocumentoTjba $conferencia, ComprovanteArquivador $arquivador): void
    {
        $resultado = $this->resultado();

        if ($resultado === null) {
            // Despachado de dentro do motor, antes de a linha fechar: volta à fila em vez de perder.
            $this->release(15);

            return;
        }

        $bloco = (array) (((array) $resultado->resultado_dados)[$this->chave] ?? []);

        // Outra tentativa (ou o caminho síncrono) já resolveu.
        if (empty($bloco['comprovante_pendente'])) {
            return;
        }

        $esperado = (array) ($bloco['documento_tribunal'] ?? []);

        if (blank($esperado['numero'] ?? null) || blank($esperado['instancia'] ?? null)) {
            $this->encerrar('A consulta não guardou o número da certidão, e sem ele o documento não é localizável.');

            return;
        }

        $r = $rpa->tjbaDocumento(
            (string) $esperado['instancia'],
            (string) $esperado['documento'],
            (string) $esperado['numero'],
            (int) config('consultas.providers.tjba_certidoes.documento_prazo_job_s', 200),
        );

        if (($r['estado'] ?? null) !== 'SUCESSO' || blank($r['arquivo'] ?? null)) {
            // Exceção de propósito: é ela que aciona o `backoff`. O `failed()` fecha a conta.
            throw new RuntimeException('TJBA: o PDF oficial ainda não saiu — '.($r['codigo'] ?? '').' '.($r['mensagem'] ?? ''));
        }

        $motivo = $conferencia->conferir($r['texto'] ?? null, $esperado);

        if ($motivo !== null) {
            $this->divergente($motivo, $esperado);

            return;
        }

        $adotado = $arquivador->adotarArquivoDoRpa($this->userId, $this->chave, (string) $r['arquivo']);

        if ($adotado === null || blank($adotado['path'] ?? null)) {
            throw new RuntimeException('TJBA: o PDF oficial saiu mas não foi adotado do volume.');
        }

        $this->gravar(function (array $bloco) use ($adotado): array {
            $bloco['arquivo_path'] = $adotado['path'];
            $bloco['comprovante_arquivo'] = $adotado['path'];
            $bloco['comprovante_arquivado_em'] = $adotado['arquivado_em'] ?? null;
            unset($bloco['comprovante_pendente'], $bloco['documento_tribunal'], $bloco['comprovante_sintetico']);

            return $bloco;
        });

        Log::info('tjba: PDF oficial anexado depois do veredito', [
            'lote' => $this->loteId, 'fonte' => $this->chave, 'path' => $adotado['path'],
        ]);
    }

    /** Esgotou as tentativas: o botão deixa de prometer e diz o que fazer. */
    public function failed(Throwable $e): void
    {
        $this->encerrar('O portal do TJBA não entregou o PDF depois de várias tentativas. A certidão existe e vale: '
            .'o número está acima, e o documento pode ser obtido pelo "Consultar Certidão" do portal do tribunal.');

        $this->pendenciaAdmin('Não saiu depois de todas as tentativas: '.$e->getMessage());
    }

    private function divergente(string $motivo, array $esperado): void
    {
        $this->gravar(function (array $bloco) use ($motivo): array {
            $bloco['status'] = 'INDETERMINADO';
            $bloco['status_consulta'] = 'INDETERMINADO';
            $bloco['mensagem'] = 'O TJBA emitiu a certidão, mas o documento oficial não confere com a resposta do '
                .'tribunal: '.$motivo.' Por isso o resultado não é apresentado como veredito.';
            $bloco['comprovante_indisponivel'] = 'O documento oficial não conferiu com a resposta do tribunal e não foi anexado.';
            unset($bloco['comprovante_pendente'], $bloco['nada_consta']);

            return $bloco;
        });

        Log::warning('tjba: PDF oficial DIVERGE da API — nada anexado', [
            'lote' => $this->loteId, 'fonte' => $this->chave, 'motivo' => $motivo,
        ]);

        $this->pendenciaAdmin("O PDF oficial contradiz a API ({$motivo}). O cliente já tinha visto um veredito, "
            ."agora rebaixado para INDETERMINADO. Certidão {$esperado['numero']}.");
    }

    private function encerrar(string $mensagem): void
    {
        $this->gravar(function (array $bloco) use ($mensagem): array {
            unset($bloco['comprovante_pendente']);
            $bloco['comprovante_indisponivel'] = $mensagem;

            return $bloco;
        });
    }

    /**
     * Relê ANTES de gravar: outras fontes do mesmo lote escrevem no `resultado_dados` enquanto este
     * job espera, e gravar a cópia antiga apagaria o trabalho delas.
     */
    private function gravar(callable $mudanca): void
    {
        $resultado = $this->resultado();

        if ($resultado === null) {
            return;
        }

        $dados = (array) $resultado->resultado_dados;
        $dados[$this->chave] = $mudanca((array) ($dados[$this->chave] ?? []));
        $resultado->resultado_dados = $dados;
        $resultado->save();
    }

    private function resultado(): ?ConsultaResultado
    {
        $escopo = $this->alvoTipo === 'cliente' ? 'cliente_id' : 'participante_id';

        return ConsultaResultado::where('consulta_lote_id', $this->loteId)
            ->where($escopo, $this->alvoId)
            ->first();
    }

    /** Uma por (lote, alvo, fonte): a trava `chave` impede a mesma falha de abrir duas. */
    private function pendenciaAdmin(string $nota): void
    {
        DB::table('admin_pendencias')->insertOrIgnore([
            'chave' => "tjba-documento:{$this->loteId}:{$this->alvoTipo}:{$this->alvoId}:{$this->chave}",
            'titulo' => "TJBA — PDF oficial não anexado (lote {$this->loteId}, {$this->chave})",
            'nota' => $nota,
            'lembrar_em' => now('America/Sao_Paulo')->toDateString(),
            'status' => 'aberta',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
