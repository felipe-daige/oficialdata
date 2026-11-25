<?php

namespace App\Console\Commands;

use App\Models\ConsultaResultado;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Cartorio\LeituraMatriculaService;
use Illuminate\Console\Command;

/**
 * Smoke da leitura da matrícula (docs/produtos/leitura-matricula.md §7): roda o serviço sobre um
 * PDF JÁ arquivado, **sem cobrar e sem gravar**, e imprime tempo, tokens, custo e quantos campos a
 * trava derrubou. O único gasto é o Gemini — nenhum cartório é chamado.
 */
class MatriculaLerSmokeCommand extends Command
{
    protected $signature = 'matricula:ler-smoke
        {consulta_resultado_id : resultado com matrícula/certidão arquivada}
        {--json : imprime a leitura inteira}
        {--modelo= : mede outro modelo (gemini-* ou gpt-*), só nesta execução}
        {--bruto : imprime também a resposta do modelo antes das travas}
        {--esforco= : esforço de raciocínio da OpenAI (low|medium|high), só nesta execução}';

    protected $description = 'Lê uma matrícula arquivada com IA, sem cobrar nem gravar, e mede custo e tempo';

    public function handle(LeituraMatricula $leitor): int
    {
        $resultado = ConsultaResultado::find((int) $this->argument('consulta_resultado_id'));
        $documento = $resultado !== null ? LeituraMatriculaService::documentoDoResultado($resultado) : null;

        if ($documento === null) {
            $this->error('Resultado sem matrícula/certidão arquivada.');

            return self::FAILURE;
        }

        $this->line("Arquivo: {$documento['path']} ({$documento['fonte']})");

        if ($this->option('esforco')) {
            config()->set('cartorio.leitura_matricula.esforco', (string) $this->option('esforco'));
        }
        // Smoke também gasta crédito de verdade: entra no ledger como `smoke`, sem conta.
        $saida = $leitor->comModelo($this->option('modelo'))->paraConta(null, 'smoke')->ler($documento['path']);
        $m = $saida['medicao'];
        $leitura = $saida['leitura'] ?? [];
        $cfg = (array) config('cartorio.leitura_matricula');

        $this->table(['Medida', 'Valor'], [
            ['Status', $saida['status'].($saida['motivo'] ? ' - '.$saida['motivo'] : '')],
            ['Modelo', $m['modelo'] ?? '-'],
            ['Páginas / bytes', ($m['paginas'] ?? '?').' / '.number_format((int) ($m['bytes'] ?? 0), 0, ',', '.')],
            ['Tempo (s)', $m['segundos'] ?? 0],
            ['Tokens entrada / saída', ($m['tokens_entrada'] ?? 0).' / '.($m['tokens_saida'] ?? 0)],
            ['Custo (R$)', number_format((float) ($m['custo_reais'] ?? 0), 4, ',', '.')],
            ['Campos derrubados pela trava', $saida['recusados']],
            ['Itens descartados (sem ato ou sem transmissão)', $m['sem_ato'] ?? 0],
            ['Donos atuais / cadeia / ônus vigentes / cancelados', count($leitura['proprietarios_atuais'] ?? []).' / '.count($leitura['cadeia'] ?? []).' / '.count($leitura['onus_vigentes'] ?? []).' / '.count($leitura['onus_cancelados'] ?? [])],
            ['Alertas', $leitura ? implode(' · ', array_column($leitor->alertas($leitura), 'codigo')) ?: 'nenhum' : '-'],
        ]);

        if ((float) ($m['custo_reais'] ?? 0) > (float) $cfg['meta_custo_reais'] || (float) ($m['segundos'] ?? 0) > (float) $cfg['meta_segundos']) {
            $this->warn('Acima da meta (R$ '.$cfg['meta_custo_reais'].' / '.$cfg['meta_segundos'].' s): rever o modelo antes de publicar.');
        }

        if ($this->option('bruto')) {
            $this->line('BRUTO '.json_encode($m['bruto'] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        if ($this->option('json')) {
            $this->line(json_encode($leitura, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        return self::SUCCESS;
    }
}
