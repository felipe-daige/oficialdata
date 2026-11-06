<?php

namespace App\Console\Commands;

use App\Services\Djen\DescobertaPorNomeDjen;
use Illuminate\Console\Command;

/**
 * Descobre processo pelo NOME da parte, no DJEN — a única descoberta sem login em tribunal que
 * fechou a consulta pública (ES, por exemplo).
 *
 * ⚠️ A saída traz `confianca` por processo, e ela existe porque a origem **não aceita documento**:
 * `homonimo_possivel` não pode ir para a carteira de ninguém sem conferência.
 */
class DjenDescobrirPorNomeCommand extends Command
{
    protected $signature = 'djen:descobrir-por-nome
        {nome : nome ou razão social da parte, como aparece na publicação}
        {--tribunal= : sigla do tribunal (ex.: TJES); vazio = Brasil}
        {--documento= : CPF/CNPJ do alvo, quando conhecido — reforça a identidade}
        {--dias=365 : janela de publicação}
        {--mostrar=20 : quantos processos listar}';

    protected $description = 'Lista processos em que um nome foi intimado no DJEN, com nível de confiança';

    public function handle(DescobertaPorNomeDjen $descoberta): int
    {
        $r = $descoberta->buscar(
            (string) $this->argument('nome'),
            trim((string) $this->option('tribunal')) ?: null,
            trim((string) $this->option('documento')) ?: null,
            (int) $this->option('dias'),
        );

        if ($r['indisponivel'] && $r['processos'] === []) {
            $this->error('O DJEN não respondeu. Nada foi concluído.');

            return self::FAILURE;
        }

        $this->info(sprintf('%d publicações no período · %d processos distintos%s',
            $r['total'], count($r['processos']), $r['indisponivel'] ? ' (leitura parcial)' : ''));

        $this->table(['Processo', 'Tribunal', 'Pubs', 'Última', 'Confiança', 'Classe'],
            collect($r['processos'])->take((int) $this->option('mostrar'))->map(fn ($p) => [
                $p['numero_cnj'], $p['tribunal'], $p['publicacoes'], $p['ultima_publicacao'],
                $p['confianca'], mb_substr((string) $p['classe'], 0, 30),
            ])->all());

        return self::SUCCESS;
    }
}
