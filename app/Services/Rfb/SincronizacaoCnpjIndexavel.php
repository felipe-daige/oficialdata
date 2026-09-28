<?php

namespace App\Services\Rfb;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Carga mensal da lista curada de CNPJs indexáveis (view `cnpj_indexavel`), que alimenta o sitemap
 * `/sitemap-empresas.xml`. Mesma origem, diretório, banco e ledger das outras cargas da RFB.
 *
 * Baixa `Empresas*.zip` (1,4 GB) e `Estabelecimentos*.zip` (5,3 GB), um arquivo por vez e apagando
 * cada um depois do COPY. As projeções transitórias somam ~1 GB e morrem no `consolidar()`; a view
 * só troca no fim, então o sitemap continua servindo a competência anterior durante toda a carga.
 */
class SincronizacaoCnpjIndexavel
{
    public const VIEW = 'cnpj_indexavel';

    public const CACHE_DISPONIVEL = 'rfb:cnpj-indexavel:disponivel';

    public function __construct(
        private readonly RepositorioDumpRfb $origem,
        private readonly ImportadorCnpjIndexavel $importador,
    ) {}

    /**
     * @param  callable(string):void|null  $log
     * @return array{competencia:string,tabela:string,linhas:int,bytes:int,arquivos:int,segundos:float}
     */
    public function executar(?string $competencia = null, ?callable $log = null, bool $forcar = false): array
    {
        $log ??= static fn (string $mensagem) => null;
        $inicio = microtime(true);
        $competencia ??= $this->origem->ultimaCompetencia();

        if (! preg_match('/^\d{4}-\d{2}$/', $competencia)) {
            throw new RuntimeException("Competência inválida: `{$competencia}`. Formato AAAA-MM.");
        }

        if (! $forcar && $this->publicada() === $competencia) {
            throw new RuntimeException("A lista indexável da competência {$competencia} já está publicada. Use --forcar para refazer.");
        }

        $this->exigirDisco($log);
        $disponiveis = $this->origem->arquivos($competencia);
        $empresas = $this->arquivos($disponiveis, $competencia, 'Empresas%d.zip');
        $estabelecimentos = $this->arquivos($disponiveis, $competencia, 'Estabelecimentos%d.zip');

        $carga = DB::connection('rfb')->table('rfb_carga')->insertGetId([
            'competencia' => $competencia,
            'tabela' => 'cnpj_indexavel_pendente',
            'iniciada_em' => now(),
            'arquivos' => count($empresas) + count($estabelecimentos),
        ]);
        $final = 'cnpj_indexavel_c'.$carga;
        $tabelaEmpresas = 'cnpj_indexavel_emp_c'.$carga;
        $tabelaMatrizes = 'cnpj_indexavel_mat_c'.$carga;
        DB::connection('rfb')->table('rfb_carga')->where('id', $carga)->update(['tabela' => $final]);

        try {
            $this->importador->criarTabelas($tabelaEmpresas, $tabelaMatrizes);
            $bytes = 0;

            foreach ($empresas as $nome => $tamanho) {
                $bytes += $this->baixarEImportar($competencia, $nome, $tamanho, $log,
                    fn (string $zip) => $this->importador->importarEmpresasZip($zip, $tabelaEmpresas), 'empresas elegíveis');
            }

            foreach ($estabelecimentos as $nome => $tamanho) {
                $bytes += $this->baixarEImportar($competencia, $nome, $tamanho, $log,
                    fn (string $zip) => $this->importador->importarEstabelecimentosZip($zip, $tabelaMatrizes), 'matrizes ativas');
            }

            $limite = (int) config('rfb.cnpj_indexavel.limite', 100000);
            $log("cruzando e ficando com as {$limite} maiores por capital social");
            $linhas = $this->importador->consolidar($tabelaEmpresas, $tabelaMatrizes, $final, $limite);

            if ($linhas === 0) {
                throw new RuntimeException("A competência {$competencia} não produziu nenhum CNPJ indexável.");
            }

            $log('publicando view '.self::VIEW);
            DB::connection('rfb')->statement('create or replace view '.self::VIEW.' as select * from "'.$final.'"');
            $this->descartarOrfas($final);

            DB::connection('rfb')->table('rfb_carga')->where('id', $carga)->update([
                'terminada_em' => now(),
                'bytes' => $bytes,
                'linhas' => $linhas,
            ]);
            Cache::forget(self::CACHE_DISPONIVEL);

            return [
                'competencia' => $competencia,
                'tabela' => $final,
                'linhas' => $linhas,
                'bytes' => $bytes,
                'arquivos' => count($empresas) + count($estabelecimentos),
                'segundos' => round(microtime(true) - $inicio, 1),
            ];
        } catch (\Throwable $e) {
            foreach ([$tabelaEmpresas, $tabelaMatrizes, $final] as $tabela) {
                DB::connection('rfb')->statement('drop table if exists "'.$tabela.'"');
            }

            DB::connection('rfb')->table('rfb_carga')->where('id', $carga)->update([
                'terminada_em' => now(),
                'erro' => mb_substr($e->getMessage(), 0, 2000),
            ]);

            throw $e;
        }
    }

    public function publicada(): ?string
    {
        $tabela = $this->tabelaPublicada();

        return $tabela === null ? null : DB::connection('rfb')->table('rfb_carga')
            ->where('tabela', $tabela)
            ->whereNotNull('terminada_em')
            ->orderByDesc('id')
            ->value('competencia');
    }

    public function tabelaPublicada(): ?string
    {
        $linha = DB::connection('rfb')->selectOne(<<<'SQL'
            select c.relname as tabela
            from pg_depend d
            join pg_rewrite r on r.oid = d.objid
            join pg_class v on v.oid = r.ev_class and v.relname = 'cnpj_indexavel'
            join pg_class c on c.oid = d.refobjid and c.relkind in ('r', 'u')
            where d.classid = 'pg_rewrite'::regclass and d.refclassid = 'pg_class'::regclass
            limit 1
        SQL);

        return $linha->tabela ?? null;
    }

    /** @param  callable(string):int  $importar */
    private function baixarEImportar(string $competencia, string $nome, int $tamanho, callable $log, callable $importar, string $rotulo): int
    {
        $destino = rtrim((string) config('rfb.trabalho.diretorio', storage_path('app/rfb')), '/').'/indexavel-'.$nome;

        try {
            $log("baixando {$nome} (".number_format($tamanho / 1048576, 0, ',', '.').' MB)');
            $bytes = $this->origem->baixar($competencia, $nome, $destino, $tamanho);
            $importadas = $importar($destino);
            $log(sprintf('  %s: %s %s', $nome, number_format($importadas, 0, ',', '.'), $rotulo));

            return $bytes;
        } finally {
            @unlink($destino);
        }
    }

    /**
     * @param  array<string,int>  $disponiveis
     * @return array<string,int>
     */
    private function arquivos(array $disponiveis, string $competencia, string $padrao): array
    {
        $saida = [];

        foreach (range(0, 9) as $indice) {
            $nome = sprintf($padrao, $indice);
            $saida[$nome] = $disponiveis[$nome]
                ?? throw new RuntimeException("A competência {$competencia} não tem `{$nome}` — layout mudou?");
        }

        return $saida;
    }

    private function descartarOrfas(string $publicada): void
    {
        $orfas = DB::connection('rfb')->select(<<<'SQL'
            select relname from pg_class
            where relkind in ('r', 'u')
              and relname ~ '^cnpj_indexavel_(emp_|mat_)?c[0-9]+$'
              and relname <> ?
        SQL, [$publicada]);

        foreach ($orfas as $orfa) {
            DB::connection('rfb')->statement('drop table if exists "'.$orfa->relname.'" cascade');
        }
    }

    private function exigirDisco(callable $log): void
    {
        $diretorio = rtrim((string) config('rfb.trabalho.diretorio', storage_path('app/rfb')), '/');

        if (! is_dir($diretorio) && ! mkdir($diretorio, 0775, true) && ! is_dir($diretorio)) {
            throw new RuntimeException("Não foi possível criar `{$diretorio}`.");
        }

        $livres = (int) floor((float) disk_free_space($diretorio) / 1e9);
        $minimo = (int) config('rfb.estabelecimentos.disco_livre_minimo_gb', 18);

        if ($livres < $minimo) {
            throw new RuntimeException("Disco livre insuficiente para a lista indexável: {$livres} GB, mínimo {$minimo} GB.");
        }

        $log("disco livre: {$livres} GB");
    }
}
