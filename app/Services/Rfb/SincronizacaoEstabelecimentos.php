<?php

namespace App\Services\Rfb;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Carga mensal dos contatos de Estabelecimentos, usando a mesma origem e ledger dos sócios. */
class SincronizacaoEstabelecimentos
{
    public function __construct(
        private readonly RepositorioDumpRfb $origem,
        private readonly ImportadorEstabelecimentos $importador,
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
        $this->validarCompetencia($competencia);

        if (! $forcar && $this->publicada() === $competencia) {
            throw new RuntimeException("Os contatos da competência {$competencia} já estão publicados. Use --forcar para refazer.");
        }

        $this->exigirDisco($log);
        $arquivos = $this->arquivosDaCompetencia($competencia);
        $carga = DB::connection('rfb')->table('rfb_carga')->insertGetId([
            'competencia' => $competencia,
            'tabela' => 'estabelecimentos_contatos_pendente',
            'iniciada_em' => now(),
            'arquivos' => count($arquivos),
        ]);
        $tabela = 'estabelecimentos_contatos_c'.$carga;
        DB::connection('rfb')->table('rfb_carga')->where('id', $carga)->update(['tabela' => $tabela]);

        try {
            $this->importador->criarTabela($tabela);
            $linhas = 0;
            $bytes = 0;

            foreach ($arquivos as $nome => $tamanho) {
                $destino = $this->diretorio().'/'.$nome;
                $log("baixando {$nome} (".$this->mb($tamanho).')');
                $bytes += $this->origem->baixar($competencia, $nome, $destino, $tamanho);

                $log("importando contatos de {$nome}");
                $importadas = $this->importador->importarZip($destino, $tabela);
                $linhas += $importadas;
                @unlink($destino);
                $log(sprintf(
                    '  %s: %s contatos (acumulado %s)',
                    $nome,
                    number_format($importadas, 0, ',', '.'),
                    number_format($linhas, 0, ',', '.'),
                ));
            }

            if ($linhas === 0) {
                throw new RuntimeException("A competência {$competencia} não produziu nenhum contato.");
            }

            $log('indexando contatos por CNPJ');
            $this->importador->indexar($tabela);
            $log('publicando view estabelecimentos_contatos');
            $this->publicar($tabela);
            $this->descartarSnapshotsOrfaos($tabela);

            DB::connection('rfb')->table('rfb_carga')->where('id', $carga)->update([
                'terminada_em' => now(),
                'bytes' => $bytes,
                'linhas' => $linhas,
            ]);
            Cache::forget('rfb:estabelecimentos-contatos:disponivel');

            return [
                'competencia' => $competencia,
                'tabela' => $tabela,
                'linhas' => $linhas,
                'bytes' => $bytes,
                'arquivos' => count($arquivos),
                'segundos' => round(microtime(true) - $inicio, 1),
            ];
        } catch (\Throwable $e) {
            if (isset($destino)) {
                @unlink($destino);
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

        if ($tabela === null) {
            return null;
        }

        return DB::connection('rfb')->table('rfb_carga')
            ->where('tabela', $tabela)
            ->whereNotNull('terminada_em')
            ->orderByDesc('id')
            ->value('competencia');
    }

    /** @return array<string,int> */
    private function arquivosDaCompetencia(string $competencia): array
    {
        $disponiveis = $this->origem->arquivos($competencia);
        $padrao = (string) config('rfb.estabelecimentos.padrao', 'Estabelecimentos%d.zip');
        $shards = (int) config('rfb.estabelecimentos.shards', 10);
        $saida = [];

        foreach (range(0, $shards - 1) as $indice) {
            $nome = sprintf($padrao, $indice);

            if (! isset($disponiveis[$nome])) {
                throw new RuntimeException("A competência {$competencia} não tem `{$nome}` — layout mudou?");
            }

            $saida[$nome] = $disponiveis[$nome];
        }

        return $saida;
    }

    private function publicar(string $tabela): void
    {
        DB::connection('rfb')->transaction(function () use ($tabela) {
            DB::connection('rfb')->statement(
                'create or replace view estabelecimentos_contatos as select * from "'.$tabela.'"',
            );
        });
    }

    private function tabelaPublicada(): ?string
    {
        $linha = DB::connection('rfb')->selectOne(<<<'SQL'
            select c.relname as tabela
            from pg_depend d
            join pg_rewrite r on r.oid = d.objid
            join pg_class v on v.oid = r.ev_class and v.relname = 'estabelecimentos_contatos'
            join pg_class c on c.oid = d.refobjid and c.relkind in ('r', 'u')
            where d.classid = 'pg_rewrite'::regclass and d.refclassid = 'pg_class'::regclass
            limit 1
        SQL);

        return $linha->tabela ?? null;
    }

    private function descartarSnapshotsOrfaos(string $publicada): void
    {
        $orfas = DB::connection('rfb')->select(<<<'SQL'
            select relname from pg_class
            where relkind in ('r', 'u')
              and relname ~ '^estabelecimentos_contatos_c[0-9]+$'
              and relname <> ?
        SQL, [$publicada]);

        foreach ($orfas as $orfa) {
            DB::connection('rfb')->statement('drop table if exists "'.$orfa->relname.'" cascade');
        }
    }

    private function exigirDisco(callable $log): void
    {
        $diretorio = $this->diretorio();

        if (! is_dir($diretorio) && ! mkdir($diretorio, 0775, true) && ! is_dir($diretorio)) {
            throw new RuntimeException("Não foi possível criar `{$diretorio}`.");
        }

        $livres = (int) floor((float) disk_free_space($diretorio) / 1e9);
        $minimo = (int) config('rfb.estabelecimentos.disco_livre_minimo_gb', 18);

        if ($livres < $minimo) {
            throw new RuntimeException("Disco livre insuficiente para contatos RFB: {$livres} GB, mínimo {$minimo} GB.");
        }

        $log("disco livre: {$livres} GB");
    }

    private function validarCompetencia(string $competencia): void
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $competencia)) {
            throw new RuntimeException("Competência inválida: `{$competencia}`. Formato AAAA-MM.");
        }
    }

    private function diretorio(): string
    {
        return rtrim((string) config('rfb.trabalho.diretorio', storage_path('app/rfb')), '/');
    }

    private function mb(int $bytes): string
    {
        return number_format($bytes / 1048576, 0, ',', '.').' MB';
    }
}
