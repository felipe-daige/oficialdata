<?php

namespace App\Console\Commands;

use App\Models\Certidao;
use App\Models\CertidaoPedido;
use App\Models\ConsultaResultado;
use App\Services\Consultas\ComprovanteArquivador;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Backfill: reconverte pra PDF os comprovantes HTML JÁ arquivados (fontes tipo SEFAZ-SP/FGTS
 * entregam o site_receipt em HTML). A partir de 2026-07-26 novos comprovantes já salvam PDF
 * (ComprovanteArquivador::htmlParaPdf); este comando cobre o legado.
 *
 * Path-centrico: coleta os paths `.html` distintos referenciados em consulta_resultados
 * (resultado_dados[fonte].comprovante_arquivo), certidoes.arquivo_path e certidao_pedidos.arquivo_path,
 * reconverte o arquivo do disco, troca TODAS as referencias antigo->novo e so entao apaga o HTML.
 * Dry-run por padrao; --force aplica.
 */
class BackfillComprovantesHtmlPdf extends Command
{
    protected $signature = 'comprovantes:html-para-pdf {--force : Aplica as mudancas (sem isto, so simula)}';

    protected $description = 'Reconverte comprovantes HTML ja arquivados em PDF e atualiza as referencias';

    public function handle(ComprovanteArquivador $arquivador): int
    {
        $aplicar = (bool) $this->option('force');

        $paths = $this->coletarPathsHtml();
        if ($paths === []) {
            $this->info('Nenhum comprovante .html referenciado. Nada a fazer.');

            return self::SUCCESS;
        }

        $noDisco = array_values(array_filter($paths, fn ($p) => Storage::disk('local')->exists($p)));
        $sumidos = count($paths) - count($noDisco);

        $this->info(sprintf(
            '%d comprovante(s) .html referenciado(s) — %d no disco, %d sem arquivo (pulados).',
            count($paths),
            count($noDisco),
            $sumidos,
        ));

        if (! $aplicar) {
            $this->warn('DRY-RUN — nada gravado. Rode com --force para aplicar.');
            foreach ($noDisco as $p) {
                $this->line('  converteria: '.$p);
            }

            return self::SUCCESS;
        }

        // 1. Converte cada arquivo -> mapa antigo=>novo (so os que converteram).
        $mapa = [];
        $falhas = 0;
        $bar = $this->output->createProgressBar(count($noDisco));
        foreach ($noDisco as $antigo) {
            $novo = $arquivador->reconverterHtmlParaPdf($antigo);
            if ($novo !== null) {
                $mapa[$antigo] = $novo;
            } else {
                $falhas++;
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();

        if ($mapa === []) {
            $this->error(sprintf('Nenhuma conversao teve sucesso (%d falha[s]). Referencias intactas.', $falhas));

            return self::FAILURE;
        }

        // 2. Troca as referencias antigo->novo em todas as superficies.
        $refs = $this->atualizarReferencias($mapa);

        // 3. So agora apaga os HTML antigos que foram convertidos E re-referenciados.
        $apagados = 0;
        foreach ($mapa as $antigo => $novo) {
            if (Storage::disk('local')->delete($antigo)) {
                $apagados++;
            }
        }

        $this->info(sprintf(
            'OK: %d convertido(s), %d falha(s). Referencias: %d bloco(s) de resultado, %d certidao(oes), %d pedido(s). %d HTML antigo(s) apagado(s).',
            count($mapa),
            $falhas,
            $refs['resultados'],
            $refs['certidoes'],
            $refs['pedidos'],
            $apagados,
        ));

        return self::SUCCESS;
    }

    /**
     * Paths .html distintos referenciados nas tres superficies.
     *
     * @return array<int,string>
     */
    private function coletarPathsHtml(): array
    {
        $paths = [];

        foreach (ConsultaResultado::whereRaw('resultado_dados::text like ?', ['%.html%'])->cursor() as $resultado) {
            foreach ((array) $resultado->resultado_dados as $bloco) {
                if (is_array($bloco)) {
                    $p = (string) ($bloco['comprovante_arquivo'] ?? '');
                    if (str_ends_with($p, '.html')) {
                        $paths[$p] = true;
                    }
                }
            }
        }

        foreach (Certidao::where('arquivo_path', 'like', '%.html')->pluck('arquivo_path') as $p) {
            $paths[(string) $p] = true;
        }
        foreach (CertidaoPedido::where('arquivo_path', 'like', '%.html')->pluck('arquivo_path') as $p) {
            $paths[(string) $p] = true;
        }

        return array_keys($paths);
    }

    /**
     * Troca antigo->novo em resultado_dados (jsonb), certidoes.arquivo_path e
     * certidao_pedidos.arquivo_path.
     *
     * @param  array<string,string>  $mapa
     * @return array{resultados:int, certidoes:int, pedidos:int}
     */
    private function atualizarReferencias(array $mapa): array
    {
        $out = ['resultados' => 0, 'certidoes' => 0, 'pedidos' => 0];

        foreach (ConsultaResultado::whereRaw('resultado_dados::text like ?', ['%.html%'])->cursor() as $resultado) {
            $dados = (array) $resultado->resultado_dados;
            $mudou = false;
            foreach ($dados as $chave => $bloco) {
                if (is_array($bloco)) {
                    $atual = (string) ($bloco['comprovante_arquivo'] ?? '');
                    if ($atual !== '' && isset($mapa[$atual])) {
                        $dados[$chave]['comprovante_arquivo'] = $mapa[$atual];
                        $mudou = true;
                    }
                }
            }
            if ($mudou) {
                $resultado->resultado_dados = $dados;
                $resultado->save();
                $out['resultados']++;
            }
        }

        foreach ($mapa as $antigo => $novo) {
            $out['certidoes'] += Certidao::where('arquivo_path', $antigo)->update(['arquivo_path' => $novo]);
            $out['pedidos'] += CertidaoPedido::where('arquivo_path', $antigo)->update(['arquivo_path' => $novo]);
        }

        return $out;
    }
}
