<?php

namespace App\Services\Rfb;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Carga mensal do quadro societário da RFB, ponta a ponta: baixa, importa, apura o diff, publica.
 *
 * ## A troca é de view, e é atômica
 *
 * Cada competência vira uma tabela com nome próprio (`socios_202608`). A aplicação nunca fala com
 * ela: fala com a view `socios`. Publicar é um `create or replace view` dentro de transação —
 * ninguém vê tabela pela metade, e a busca continua respondendo a competência velha durante os
 * ~6 minutos de carga. A tabela antiga só cai depois que a view já aponta para a nova.
 *
 * ## O diff é o produto, não um detalhe
 *
 * O arquivo da RFB tem `data_entrada_sociedade` e **não tem data de saída** — quem sai some do mês
 * seguinte. Comparar snapshot novo com anterior é a única forma de datar a saída, e saída datada é
 * o que interessa numa execução: sócio que sai depois da citação é o padrão de fraude à execução
 * (art. 792 CPC). A resolução é mensal e o rótulo é honesto sobre isso — `competencia` é quando a
 * ausência foi detectada.
 *
 * Na primeira carga não há com o que comparar: `entradas`/`saidas` ficam `null` no ledger, e nenhum
 * evento é gravado. Gravar 28 milhões de "entradas" no mês zero seria ruído puro.
 */
class SincronizacaoSocios
{
    public function __construct(
        private readonly RepositorioDumpRfb $origem,
        private readonly ImportadorSocios $importador,
    ) {}

    /**
     * @param  callable(string):void|null  $log
     * @return array{competencia:string, tabela:string, linhas:int, bytes:int, arquivos:int, entradas:?int, saidas:?int, segundos:float}
     */
    public function executar(?string $competencia = null, ?callable $log = null, bool $forcar = false, ?array $shards = null): array
    {
        $log ??= fn (string $m) => null;
        $t0 = microtime(true);

        $competencia ??= $this->origem->ultimaCompetencia();
        $this->validarCompetencia($competencia);

        if (! $forcar && $this->publicada() === $competencia) {
            throw new RuntimeException("A competência {$competencia} já está publicada. Use --forcar para refazer.");
        }

        $this->exigirDisco($log);

        $arquivos = $this->arquivosDaCompetencia($competencia, $shards);
        $anterior = $this->tabelaPublicada();

        // A tabela leva o número da carga, não a competência: refazer um mês (`--forcar`) não pode
        // esbarrar no nome do snapshot que está no ar — foi assim que a primeira carga de 2026-07
        // morreu, tentando derrubar a tabela de baixo da view. Qual competência está publicada sai
        // do ledger, cruzado com a dependência real da view.
        $carga = DB::connection('rfb')->table('rfb_carga')->insertGetId([
            'competencia' => $competencia,
            'tabela' => 'socios_pendente',
            'iniciada_em' => now(),
            'arquivos' => count($arquivos),
        ]);

        $tabela = 'socios_c'.$carga;
        DB::connection('rfb')->table('rfb_carga')->where('id', $carga)->update(['tabela' => $tabela]);

        try {
            $this->importador->criarTabela($tabela);

            $linhas = 0;
            $bytes = 0;

            foreach ($arquivos as $nome => $tamanho) {
                $destino = $this->diretorio().'/'.$nome;
                $log("baixando {$nome} (".$this->mb($tamanho).')');
                $bytes += $this->origem->baixar($competencia, $nome, $destino, $tamanho);

                $log("importando {$nome}");
                $importadas = $this->importador->importarZip($destino, $tabela);
                $linhas += $importadas;

                // O zip morre assim que virou linha. Guardar os 10 significaria 686 MB parados num
                // disco que precisa caber dois snapshots ao mesmo tempo.
                @unlink($destino);
                $log(sprintf('  %s: %s linhas (acumulado %s)', $nome, number_format($importadas, 0, ',', '.'), number_format($linhas, 0, ',', '.')));
            }

            if ($linhas === 0) {
                throw new RuntimeException("A competência {$competencia} não produziu nenhuma linha — origem vazia?");
            }

            $log('indexando');
            $this->importador->indexar($tabela);

            $this->importarQualificacoes($competencia, $log);

            $eventos = ['entradas' => null, 'saidas' => null];
            $motivo = $this->porQueNaoDiferenciar($anterior, $competencia, count($arquivos));

            if ($motivo === null) {
                $log("apurando entradas e saídas contra {$anterior}");
                $eventos = $this->apurarDiff($competencia, $tabela, (string) $anterior);
            } else {
                $log("sem diff: {$motivo}");
            }

            $log('publicando view socios');
            $this->publicar($tabela);
            $descartadas = $this->descartarSnapshotsOrfaos($tabela);

            if ($descartadas !== []) {
                $log('descartado: '.implode(', ', $descartadas));
            }

            DB::connection('rfb')->table('rfb_carga')->where('id', $carga)->update([
                'terminada_em' => now(),
                'bytes' => $bytes,
                'linhas' => $linhas,
                'entradas' => $eventos['entradas'],
                'saidas' => $eventos['saidas'],
            ]);

            return [
                'competencia' => $competencia,
                'tabela' => $tabela,
                'linhas' => $linhas,
                'bytes' => $bytes,
                'arquivos' => count($arquivos),
                'entradas' => $eventos['entradas'],
                'saidas' => $eventos['saidas'],
                'segundos' => round(microtime(true) - $t0, 1),
            ];
        } catch (\Throwable $e) {
            DB::connection('rfb')->table('rfb_carga')->where('id', $carga)->update([
                'terminada_em' => now(),
                'erro' => mb_substr($e->getMessage(), 0, 2000),
            ]);

            throw $e;
        }
    }

    /**
     * Tabela de domínio das qualificações — 1 KB, baixada junto e substituída inteira.
     *
     * Falha aqui não derruba a carga: 28 milhões de linhas de sócio valem muito mais do que a
     * tradução de "49" para "Sócio-Administrador", e a busca sabe cair para o código cru.
     */
    private function importarQualificacoes(string $competencia, callable $log): void
    {
        $destino = $this->diretorio().'/Qualificacoes.zip';

        try {
            $this->origem->baixar($competencia, 'Qualificacoes.zip', $destino);
            $total = $this->importador->importarQualificacoes($destino);
            $log("qualificações: {$total} códigos");
        } catch (\Throwable $e) {
            $log('qualificações: falhou ('.$e->getMessage().') — segue sem tradução de cargo');
        } finally {
            @unlink($destino);
        }
    }

    /** Competência publicada hoje, ou null se a view ainda não existe. */
    public function publicada(): ?string
    {
        $tabela = $this->tabelaPublicada();

        if ($tabela === null) {
            return null;
        }

        $carga = DB::connection('rfb')->table('rfb_carga')
            ->where('tabela', $tabela)
            ->whereNotNull('terminada_em')
            ->orderByDesc('id')
            ->first();

        return $carga->competencia ?? null;
    }

    /**
     * Derruba todo snapshot que não é o publicado.
     *
     * Carga que morre no meio (rede, disco, deploy) deixa uma tabela de alguns GB para trás, e num
     * disco compartilhado com a produção isso se acumula até doer. A limpeza acontece depois da
     * troca da view — nunca antes, porque até lá o snapshot velho ainda é o que responde.
     *
     * @return list<string>
     */
    private function descartarSnapshotsOrfaos(string $publicada): array
    {
        $orfas = DB::connection('rfb')->select(<<<'SQL'
            select relname from pg_class
            where relkind in ('r', 'u') and relname ~ '^socios_(c[0-9]+|[0-9]{6})$' and relname <> ?
        SQL, [$publicada]);

        $nomes = [];

        foreach ($orfas as $orfa) {
            DB::connection('rfb')->statement('drop table if exists "'.$orfa->relname.'" cascade');
            $nomes[] = $orfa->relname;
        }

        return $nomes;
    }

    /**
     * Tabela por trás da view `socios`.
     *
     * Sai da dependência registrada no catálogo, não do nome: view e tabela podem ter sido
     * renomeadas na mão, e o que manda é o que o Postgres realmente resolve.
     */
    private function tabelaPublicada(): ?string
    {
        $linha = DB::connection('rfb')->selectOne(<<<'SQL'
            select c.relname as tabela
            from pg_depend d
            join pg_rewrite r on r.oid = d.objid
            join pg_class v on v.oid = r.ev_class and v.relname = 'socios'
            join pg_class c on c.oid = d.refobjid and c.relkind in ('r', 'u')
            where d.classid = 'pg_rewrite'::regclass and d.refclassid = 'pg_class'::regclass
            limit 1
        SQL);

        return $linha->tabela ?? null;
    }

    /**
     * Por que este par de snapshots NÃO pode ser comparado — null quando pode.
     *
     * 🔴 Comparar carga completa com carga parcial gera lixo em escala: um `--shard=9` publicado e
     * uma carga cheia depois produziriam 26 milhões de "entradas" fantasma, que é exatamente o que
     * aconteceu na primeira tentativa de 2026-08-18. Só duas cargas COMPLETAS, de competências
     * DIFERENTES, descrevem movimento de verdade.
     */
    private function porQueNaoDiferenciar(?string $anterior, string $competencia, int $arquivosAgora): ?string
    {
        $completa = (int) config('rfb.arquivos.shards', 10);

        if ($anterior === null) {
            return 'primeira carga, não há competência anterior';
        }

        if ($arquivosAgora < $completa) {
            return 'esta carga é parcial ('.$arquivosAgora." de {$completa} arquivos)";
        }

        $carga = DB::connection('rfb')->table('rfb_carga')
            ->where('tabela', $anterior)
            ->whereNotNull('terminada_em')
            ->whereNull('erro')
            ->orderByDesc('id')
            ->first();

        if ($carga === null) {
            return "a carga que gerou `{$anterior}` não está no ledger";
        }

        if ((int) $carga->arquivos < $completa) {
            return "a carga anterior era parcial ({$carga->arquivos} de {$completa} arquivos)";
        }

        if ($carga->competencia === $competencia) {
            return "a competência anterior é a mesma ({$competencia})";
        }

        return null;
    }

    /** @return array{entradas:int, saidas:int} */
    private function apurarDiff(string $competencia, string $nova, string $antiga): array
    {
        $conexao = DB::connection('rfb');
        $conexao->statement("set work_mem = '".config('rfb.trabalho.work_mem_diff', '256MB')."'");

        $sql = <<<'SQL'
            insert into rfb_socio_evento
                (competencia, tipo, cnpj_basico, doc_socio, nome_socio, qualificacao, data_entrada)
            select ?, ?, x.cnpj_basico, x.doc_socio, x.nome_socio, x.qualificacao, x.data_entrada
            from "%s" x
            left join "%s" y
              on  y.cnpj_basico = x.cnpj_basico
              and y.doc_socio   = x.doc_socio
              and y.nome_socio  = x.nome_socio
            where y.cnpj_basico is null
        SQL;

        $entradas = $conexao->affectingStatement(sprintf($sql, $nova, $antiga), [$competencia, 'E']);
        $saidas = $conexao->affectingStatement(sprintf($sql, $antiga, $nova), [$competencia, 'S']);

        $conexao->statement('reset work_mem');

        return ['entradas' => $entradas, 'saidas' => $saidas];
    }

    private function publicar(string $tabela): void
    {
        DB::connection('rfb')->transaction(function () use ($tabela) {
            DB::connection('rfb')->statement('create or replace view socios as select * from "'.$tabela.'"');
        });
    }

    /** @return array<string,int> */
    private function arquivosDaCompetencia(string $competencia, ?array $shards): array
    {
        $disponiveis = $this->origem->arquivos($competencia);
        $padrao = (string) config('rfb.arquivos.padrao', 'Socios%d.zip');
        $indices = $shards ?? range(0, (int) config('rfb.arquivos.shards', 10) - 1);
        $saida = [];

        foreach ($indices as $i) {
            $nome = sprintf($padrao, $i);

            if (! isset($disponiveis[$nome])) {
                throw new RuntimeException("A competência {$competencia} não tem `{$nome}` — layout mudou?");
            }

            $saida[$nome] = $disponiveis[$nome];
        }

        return $saida;
    }

    private function exigirDisco(callable $log): void
    {
        $dir = $this->diretorio();

        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $livreGb = (int) floor((float) disk_free_space($dir) / 1e9);
        $minimo = (int) config('rfb.trabalho.disco_livre_minimo_gb', 12);

        if ($livreGb < $minimo) {
            throw new RuntimeException(
                "Disco livre insuficiente: {$livreGb} GB, mínimo {$minimo} GB. ".
                'A carga cria o snapshot novo antes de derrubar o velho, e encher o disco derruba o Postgres da produção junto.',
            );
        }

        $log("disco livre: {$livreGb} GB");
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
