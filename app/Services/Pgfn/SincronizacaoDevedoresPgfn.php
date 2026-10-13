<?php

namespace App\Services\Pgfn;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Carga trimestral da dívida ativa da União: baixa, importa, apura o diff, publica.
 *
 * Mesmo desenho do `SincronizacaoSocios` (leia o docblock de lá): snapshot com nome da CARGA
 * (`pgfn_inscricoes_c<id>`), view `pgfn_inscricoes` trocada em transação, snapshot velho só cai
 * depois da troca. A busca responde o trimestre anterior durante toda a carga.
 *
 * Os três zips entram no MESMO snapshot, um por vez, e cada zip é apagado assim que vira linha —
 * o maior tem 1,34 GB e o disco é o da produção.
 */
class SincronizacaoDevedoresPgfn
{
    public function __construct(
        private readonly OrigemDadosAbertosPgfn $origem,
        private readonly ImportadorInscricoesPgfn $importador,
    ) {}

    /**
     * @param  callable(string):void|null  $log
     * @param  list<string>|null  $sistemas  subconjunto de `pgfn.arquivos` (carga parcial não gera diff)
     * @return array{trimestre:string, tabela:string, linhas:int, descartadas:int, bytes:int, arquivos:int, entradas:?int, saidas:?int, segundos:float}
     */
    public function executar(?string $trimestre = null, ?callable $log = null, bool $forcar = false, ?array $sistemas = null): array
    {
        $log ??= fn (string $m) => null;
        $t0 = microtime(true);

        $trimestre ??= $this->origem->ultimoTrimestre();

        if ($trimestre === null || ! preg_match('/^\d{4}_trimestre_0[1-4]$/', $trimestre)) {
            throw new RuntimeException('Nenhum trimestre válido publicado pela PGFN'.($trimestre ? " (`{$trimestre}`)" : '').'.');
        }

        if (! $forcar && $this->publicado() === $trimestre) {
            throw new RuntimeException("O trimestre {$trimestre} já está publicado. Use --forcar para refazer.");
        }

        $this->exigirDisco($log);

        $arquivos = $this->arquivos($sistemas);
        $anterior = $this->tabelaPublicada();

        $carga = $this->db()->table('pgfn_carga')->insertGetId([
            'trimestre' => $trimestre,
            'tabela' => 'pgfn_inscricoes_pendente',
            'iniciada_em' => now(),
            'arquivos' => count($arquivos),
        ]);

        $tabela = 'pgfn_inscricoes_c'.$carga;
        $this->db()->table('pgfn_carga')->where('id', $carga)->update(['tabela' => $tabela]);

        try {
            $this->importador->criarTabela($tabela);

            $linhas = 0;
            $descartadas = 0;
            $bytes = 0;

            foreach ($arquivos as $sistema => $nome) {
                $destino = $this->diretorio().'/'.$nome;
                $log("baixando {$nome}");
                $bytes += $this->origem->baixar($trimestre, $nome, $destino);

                $log("importando {$nome} ({$sistema})");

                try {
                    $r = $this->importador->importarZip($destino, $tabela, $sistema);
                } finally {
                    @unlink($destino);
                }

                $linhas += $r['linhas'];
                $descartadas += $r['descartadas'];
                $log(sprintf('  %s: %s linhas, %s descartadas', $sistema, number_format($r['linhas'], 0, ',', '.'), number_format($r['descartadas'], 0, ',', '.')));
            }

            if ($linhas === 0) {
                throw new RuntimeException("O trimestre {$trimestre} não produziu nenhuma linha — origem vazia?");
            }

            $log('indexando');
            $this->importador->indexar($tabela);

            $eventos = ['entradas' => null, 'saidas' => null];
            $motivo = $this->porQueNaoDiferenciar($anterior, $trimestre, count($arquivos));

            if ($motivo === null) {
                $log("apurando entradas e saídas contra {$anterior}");
                $eventos = $this->apurarDiff($trimestre, $tabela, (string) $anterior);
            } else {
                $log("sem diff: {$motivo}");
            }

            $log('publicando view pgfn_inscricoes');
            $this->db()->transaction(fn () => $this->db()->statement(
                'create or replace view pgfn_inscricoes as select * from "'.$tabela.'"',
            ));

            foreach ($this->descartarOrfaos($tabela) as $orfa) {
                $log("descartado: {$orfa}");
            }

            $this->db()->table('pgfn_carga')->where('id', $carga)->update([
                'terminada_em' => now(),
                'bytes' => $bytes,
                'linhas' => $linhas,
                'descartadas' => $descartadas,
                'entradas' => $eventos['entradas'],
                'saidas' => $eventos['saidas'],
            ]);

            return [
                'trimestre' => $trimestre,
                'tabela' => $tabela,
                'linhas' => $linhas,
                'descartadas' => $descartadas,
                'bytes' => $bytes,
                'arquivos' => count($arquivos),
                'entradas' => $eventos['entradas'],
                'saidas' => $eventos['saidas'],
                'segundos' => round(microtime(true) - $t0, 1),
            ];
        } catch (\Throwable $e) {
            $this->db()->table('pgfn_carga')->where('id', $carga)->update([
                'terminada_em' => now(),
                'erro' => mb_substr($e->getMessage(), 0, 2000),
            ]);

            throw $e;
        }
    }

    /** Trimestre publicado hoje, ou null se a view ainda não existe. */
    public function publicado(): ?string
    {
        $tabela = $this->tabelaPublicada();

        if ($tabela === null) {
            return null;
        }

        return $this->db()->table('pgfn_carga')
            ->where('tabela', $tabela)
            ->whereNotNull('terminada_em')
            ->orderByDesc('id')
            ->value('trimestre');
    }

    /** Tabela por trás da view, lida da dependência real no catálogo (ver `SincronizacaoSocios`). */
    public function tabelaPublicada(): ?string
    {
        $linha = $this->db()->selectOne(<<<'SQL'
            select c.relname as tabela
            from pg_depend d
            join pg_rewrite r on r.oid = d.objid
            join pg_class v on v.oid = r.ev_class and v.relname = 'pgfn_inscricoes'
                and v.relnamespace = to_regnamespace(current_schema())
            join pg_class c on c.oid = d.refobjid and c.relkind in ('r', 'u')
            where d.classid = 'pg_rewrite'::regclass and d.refclassid = 'pg_class'::regclass
            limit 1
        SQL);

        return $linha->tabela ?? null;
    }

    /**
     * Só duas cargas COMPLETAS de trimestres DIFERENTES descrevem movimento — comparar com uma
     * parcial geraria milhões de "entradas" fantasma (a lição de 2026-08-18 no dump da RFB).
     */
    private function porQueNaoDiferenciar(?string $anterior, string $trimestre, int $arquivosAgora): ?string
    {
        $completa = count((array) config('pgfn.arquivos'));

        if ($anterior === null) {
            return 'primeira carga, não há trimestre anterior';
        }

        if ($arquivosAgora < $completa) {
            return "esta carga é parcial ({$arquivosAgora} de {$completa} arquivos)";
        }

        $carga = $this->db()->table('pgfn_carga')
            ->where('tabela', $anterior)
            ->whereNotNull('terminada_em')
            ->whereNull('erro')
            ->orderByDesc('id')
            ->first();

        if ($carga === null) {
            return "a carga que gerou `{$anterior}` não está no ledger";
        }

        if ((int) $carga->arquivos < $completa) {
            return 'a carga anterior era parcial';
        }

        if ($carga->trimestre === $trimestre) {
            return "o trimestre anterior é o mesmo ({$trimestre})";
        }

        return null;
    }

    /** @return array{entradas:int, saidas:int} */
    private function apurarDiff(string $trimestre, string $nova, string $antiga): array
    {
        $this->db()->statement("set work_mem = '".config('pgfn.trabalho.work_mem_diff', '256MB')."'");

        $sql = <<<'SQL'
            insert into pgfn_inscricao_evento (trimestre, tipo, sistema, doc, nome, inscricao, valor)
            select ?, ?, x.sistema, x.doc, x.nome, x.inscricao, x.valor
            from "%s" x
            left join "%s" y
              on  y.sistema   = x.sistema
              and y.inscricao = x.inscricao
              and y.doc       = x.doc
              and y.nome      = x.nome
            where y.inscricao is null
        SQL;

        $entradas = $this->db()->affectingStatement(sprintf($sql, $nova, $antiga), [$trimestre, 'E']);
        $saidas = $this->db()->affectingStatement(sprintf($sql, $antiga, $nova), [$trimestre, 'S']);

        $this->db()->statement('reset work_mem');

        return ['entradas' => $entradas, 'saidas' => $saidas];
    }

    /** @return list<string> */
    private function descartarOrfaos(string $publicada): array
    {
        $orfas = $this->db()->select(<<<'SQL'
            select relname from pg_class
            where relkind in ('r', 'u') and relname ~ '^pgfn_inscricoes_c[0-9]+$' and relname <> ?
              and relnamespace = to_regnamespace(current_schema())
        SQL, [$publicada]);

        $nomes = [];

        foreach ($orfas as $orfa) {
            $this->db()->statement('drop table if exists "'.$orfa->relname.'" cascade');
            $nomes[] = $orfa->relname;
        }

        return $nomes;
    }

    /** @return array<string,string> sistema => arquivo */
    private function arquivos(?array $sistemas): array
    {
        $todos = (array) config('pgfn.arquivos');

        if ($sistemas === null) {
            return $todos;
        }

        $desconhecidos = array_diff($sistemas, array_keys($todos));

        if ($desconhecidos !== []) {
            throw new RuntimeException('Sistema desconhecido: '.implode(', ', $desconhecidos).'. Use '.implode(', ', array_keys($todos)).'.');
        }

        return array_intersect_key($todos, array_flip($sistemas));
    }

    private function exigirDisco(callable $log): void
    {
        $dir = $this->diretorio();

        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $livreGb = (int) floor((float) disk_free_space($dir) / 1e9);
        $minimo = (int) config('pgfn.trabalho.disco_livre_minimo_gb', 16);

        if ($livreGb < $minimo) {
            throw new RuntimeException(
                "Disco livre insuficiente: {$livreGb} GB, mínimo {$minimo} GB. O snapshot novo convive com o velho até a troca.",
            );
        }

        $log("disco livre: {$livreGb} GB");
    }

    private function diretorio(): string
    {
        return rtrim((string) config('pgfn.trabalho.diretorio', storage_path('app/pgfn')), '/');
    }

    private function db(): \Illuminate\Database\Connection
    {
        return DB::connection('rfb');
    }
}
