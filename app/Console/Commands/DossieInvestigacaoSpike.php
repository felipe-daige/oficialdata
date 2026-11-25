<?php

namespace App\Console\Commands;

use App\Models\Investigacao;
use App\Services\Investigacao\DossieExport;
use App\Support\PdfReport;
use Illuminate\Console\Command;

/**
 * SPIKE DE MEDIÇÃO — renderiza o dossiê exportável e mede tempo, memória, páginas e bytes.
 *
 * Responde a decisão 5 de `docs/produtos/investigacao/dossie-exportavel-prospeccao.md`:
 * dompdf primeiro (medindo), Chromium só se o número mandar.
 */
class DossieInvestigacaoSpike extends Command
{
    protected $signature = 'dossie:spike
        {investigacao : id da investigação}
        {--imagens : baixa satélite/fachada e embute como data URI}
        {--leitura : pede a leitura assistida (Gemini) sobre o payload já montado}
        {--zip : empacota PDF + anexos originais + manifesto SHA-256}
        {--repetir=1 : repete as fichas N vezes (carga sintética)}
        {--out= : caminho do PDF de saída}';

    protected $description = 'Spike: mede o custo de gerar o dossiê exportável de uma investigação';

    public function handle(DossieExport $export): int
    {
        $investigacao = Investigacao::with('user')->find((int) $this->argument('investigacao'));

        if ($investigacao === null) {
            $this->error('Investigação não encontrada.');

            return self::FAILURE;
        }

        $t0 = microtime(true);
        \DB::enableQueryLog();
        $dados = $export->montar($investigacao, (bool) $this->option('imagens'), (bool) $this->option('leitura'));
        $queries = count(\DB::getQueryLog());
        \DB::disableQueryLog();
        $msDados = (microtime(true) - $t0) * 1000;

        $repetir = max(1, (int) $this->option('repetir'));
        if ($repetir > 1) {
            $base = $dados['fichas'];
            for ($i = 1; $i < $repetir; $i++) {
                $dados['fichas'] = array_merge($dados['fichas'], $base);
            }
            $dados['totais']['documentos'] = count($dados['fichas']);
        }

        $t1 = microtime(true);
        $pdf = PdfReport::render('reports.dossie-investigacao.relatorio', $dados);
        $bytes = $pdf->output();
        $msRender = (microtime(true) - $t1) * 1000;

        $destino = $this->option('out') ?: storage_path('app/dossie-spike-'.$investigacao->id.($this->option('imagens') ? '-img' : '').'.pdf');
        file_put_contents($destino, $bytes);

        $paginas = preg_match_all('#/Type\s*/Page[^s]#', $bytes);
        $imagens = 0;
        foreach ($dados['fichas'] as $ficha) {
            $imagens += count(array_filter(['s' => $ficha['imagens']['satelite'] ?? null, 'f' => $ficha['imagens']['fachada'] ?? null]));
        }

        $zip = null;

        if ($this->option('zip')) {
            $t2 = microtime(true);
            $zip = app(\App\Services\Investigacao\DossiePacote::class)->gerar($dados, $bytes);
            $msZip = (microtime(true) - $t2) * 1000;
        }

        $anexos = $dados['anexos'] ?? [];
        $ausentes = count(array_filter($anexos, fn ($a) => ! $a['existe']));

        $this->table(['medida', 'valor'], [
            ['investigação', $investigacao->id.' - '.$investigacao->alvo_documento],
            ['anexos (ausentes)', count($anexos).' ('.$ausentes.')'],
            ['eventos na cronologia', count($dados['cronologia'] ?? [])],
            ['fichas', count($dados['fichas'])],
            ['nós no quadro', count($dados['rede']['nos'] ?? [])],
            ['bens / processos / consultas', $dados['totais']['bens'].' / '.$dados['totais']['processos'].' / '.$dados['totais']['consultas']],
            ['imagens embutidas', $imagens],
            ['queries (montagem)', $queries],
            ['tempo montagem', round($msDados).' ms'],
            ['tempo render dompdf', round($msRender).' ms'],
            ['tempo total', round($msDados + $msRender).' ms'],
            ['pico de memória', round(memory_get_peak_usage(true) / 1048576, 1).' MB'],
            ['páginas', $paginas],
            ['tamanho', round(strlen($bytes) / 1024, 1).' KB'],
            ['arquivo', $destino],
            ...($zip === null ? [] : [
                ['tempo zip', round($msZip ?? 0).' ms'],
                ['pacote', $zip.' ('.round(filesize($zip) / 1024, 1).' KB)'],
            ]),
        ]);

        return self::SUCCESS;
    }
}
