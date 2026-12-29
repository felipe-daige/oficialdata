<?php

namespace App\Services\ListasPublicas;

use App\Services\ListasPublicas\Importadores\ImportadorIcij;
use App\Services\ListasPublicas\Importadores\ImportadorLista;
use App\Services\ListasPublicas\Importadores\ImportadorOfac;
use App\Services\ListasPublicas\Importadores\ImportadorOnu;
use App\Services\ListasPublicas\Importadores\ImportadorPep;
use App\Services\ListasPublicas\Importadores\ImportadorTrabalhoEscravo;
use App\Services\ListasPublicas\Importadores\ImportadorUe;
use App\Services\ListasPublicas\Importadores\ImportadorUk;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Carga de uma lista pública no banco `rfb`, no mesmo desenho da PGFN e do dump da RFB.
 *
 * Cada carga escreve numa tabela NOVA (`lista_<lista>_c<id>`) e só no fim troca a view
 * `lista_<lista>` para ela, numa transação: a busca nunca vê lista pela metade, e carga que falha
 * deixa a anterior no ar. O ledger `lista_publica_carga` (migration do `rfb`) guarda o hash dos
 * arquivos; arquivo igual ao publicado não recarrega.
 */
class SincronizacaoListasPublicas
{
    public const IMPORTADORES = [
        'ofac' => ImportadorOfac::class,
        'onu' => ImportadorOnu::class,
        'icij' => ImportadorIcij::class,
        'mte_escravo' => ImportadorTrabalhoEscravo::class,
        'pep' => ImportadorPep::class,
        'ue' => ImportadorUe::class,
        'uk' => ImportadorUk::class,
    ];

    private const LOTE = 1000;

    public function __construct(private readonly OrigemListasPublicas $origem) {}

    /** @return array<string,mixed> */
    public function executar(string $lista, ?callable $log = null, bool $forcar = false): array
    {
        $log ??= fn (string $m) => null;
        $t0 = microtime(true);
        $importador = $this->importador($lista);
        $diretorio = rtrim((string) config('listas_publicas.trabalho.diretorio'), '/').'/'.$lista.'-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($diretorio);

        try {
            $anterior = $this->db()->table('lista_publica_carga')
                ->where('lista', $lista)->whereNotNull('terminada_em')->whereNull('erro')
                ->orderByDesc('id')->first();

            // A linha nasce antes do download, para a falha dele ou do zip também ficar no histórico.
            $carga = $this->db()->table('lista_publica_carga')->insertGetId([
                'lista' => $lista,
                'tabela' => 'pendente',
                'iniciada_em' => now(),
            ]);
            $tabela = "lista_{$lista}_c{$carga}";
            $this->db()->table('lista_publica_carga')->where('id', $carga)->update(['tabela' => $tabela]);

            try {
                $log("baixando {$lista}");
                $baixado = $this->origem->baixar($lista, $diretorio);
                $hash = hash('sha256', implode('', array_map(fn (string $p) => hash_file('sha256', $p), $baixado['arquivos'])));

                if (! $forcar && $anterior !== null && $anterior->hash === $hash && $this->disponivel($lista)) {
                    // Nada foi carregado: a linha sai, senão o painel mostraria uma carga sem fim.
                    $this->db()->table('lista_publica_carga')->where('id', $carga)->delete();
                    $log("{$lista}: arquivo igual ao publicado ({$anterior->versao}), nada a fazer");

                    return ['lista' => $lista, 'sem_mudanca' => true, 'versao' => $anterior->versao];
                }

                $versao = $importador->versao($baixado['arquivos']) ?? $baixado['modificado'] ?? now()->toDateString();
                $this->db()->table('lista_publica_carga')->where('id', $carga)->update([
                    'versao' => $versao,
                    'hash' => $hash,
                    'bytes' => $baixado['bytes'],
                ]);

                // A PEP recua de mês quando a origem recusa o atual: mês antigo não substitui o publicado.
                if ($lista === 'pep' && ! $forcar && $anterior !== null && $versao < $anterior->versao) {
                    throw new RuntimeException("A lista {$lista} veio na versão {$versao}, mais antiga que a publicada ({$anterior->versao}). Para trocar assim mesmo, use --forcar.");
                }

                $this->criarTabela($tabela);
                $log("importando {$lista} em {$tabela}");
                $linhas = $this->importar($importador, $baixado['arquivos'], $tabela);

                if ($linhas === 0) {
                    throw new RuntimeException("A lista {$lista} não rendeu nenhuma linha: origem vazia ou formato novo?");
                }

                // Arquivo truncado rende pouca linha sem dar erro: publicar apagaria o resto.
                $minimo = (int) config("listas_publicas.minimos.{$lista}", 1);
                if ($linhas < $minimo) {
                    throw new RuntimeException("A lista {$lista} rendeu {$linhas} linhas, abaixo do mínimo de {$minimo}: arquivo truncado?");
                }

                $log("indexando {$linhas} linhas");
                $this->indexar($tabela);

                $this->db()->transaction(fn () => $this->db()->statement(
                    'create or replace view "lista_'.$lista.'" as select * from "'.$tabela.'"',
                ));

                foreach ($this->orfas($lista, $tabela) as $orfa) {
                    $this->db()->statement('drop table if exists "'.$orfa.'"');
                    $log("descartada {$orfa}");
                }

                $this->db()->table('lista_publica_carga')->where('id', $carga)->update([
                    'terminada_em' => now(),
                    'linhas' => $linhas,
                ]);
            } catch (\Throwable $e) {
                $this->db()->table('lista_publica_carga')->where('id', $carga)->update([
                    'terminada_em' => now(),
                    'erro' => mb_substr($e->getMessage(), 0, 2000),
                ]);
                $this->db()->statement('drop table if exists "'.$tabela.'"');

                throw $e;
            }

            return [
                'lista' => $lista,
                'tabela' => $tabela,
                'versao' => $versao,
                'linhas' => $linhas,
                'bytes' => $baixado['bytes'],
                'segundos' => round(microtime(true) - $t0, 1),
            ];
        } finally {
            File::deleteDirectory($diretorio);
        }
    }

    public function disponivel(string $lista): bool
    {
        $this->importador($lista);

        return $this->db()->selectOne('select to_regclass(?) as r', ['lista_'.$lista])->r !== null;
    }

    private function importador(string $lista): ImportadorLista
    {
        $classe = self::IMPORTADORES[$lista] ?? throw new RuntimeException("Lista desconhecida: {$lista}.");

        return app($classe);
    }

    private function criarTabela(string $tabela): void
    {
        $this->db()->statement('drop table if exists "'.$tabela.'"');
        $this->db()->statement(<<<SQL
            create table "{$tabela}" (
                id bigserial primary key,
                origem_id text not null,
                nome text not null,
                documento varchar(14),
                tokens text[] not null,
                dados jsonb not null
            )
        SQL);
    }

    /** @param array<string,string> $arquivos */
    private function importar(ImportadorLista $importador, array $arquivos, string $tabela): int
    {
        $total = 0;
        $lote = [];

        foreach ($importador->linhas($arquivos) as $linha) {
            $documento = $linha['documento'] !== null ? preg_replace('/\D/', '', (string) $linha['documento']) : null;
            $tokens = NomeTokens::de($linha['nome']);

            // Sem palavra pesquisável e sem documento, a linha nunca seria achada.
            if ($tokens === [] && ($documento === null || $documento === '')) {
                continue;
            }

            $lote[] = [
                'origem_id' => $linha['origem_id'],
                'nome' => $linha['nome'],
                'documento' => $documento ?: null,
                'tokens' => NomeTokens::literal($tokens),
                'dados' => json_encode($linha['dados'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            ];

            if (count($lote) >= self::LOTE) {
                $this->db()->table($tabela)->insert($lote);
                $total += count($lote);
                $lote = [];
            }
        }

        if ($lote !== []) {
            $this->db()->table($tabela)->insert($lote);
            $total += count($lote);
        }

        return $total;
    }

    private function indexar(string $tabela): void
    {
        $this->db()->statement('create index on "'.$tabela.'" using gin (tokens)');
        $this->db()->statement('create index on "'.$tabela.'" (documento) where documento is not null');
        $this->db()->statement('create index on "'.$tabela.'" (origem_id)');
        $this->db()->statement('analyze "'.$tabela.'"');
    }

    /** @return list<string> tabelas da lista que não são a publicada */
    private function orfas(string $lista, string $publicada): array
    {
        return array_values(array_filter(
            array_map(fn ($r) => $r->tablename, $this->db()->select(
                'select tablename from pg_tables where schemaname = current_schema() and tablename like ?',
                ['lista_'.$lista.'_c%'],
            )),
            fn (string $t) => $t !== $publicada && preg_match('/^lista_'.preg_quote($lista, '/').'_c\d+$/', $t),
        ));
    }

    private function db(): Connection
    {
        return DB::connection('rfb');
    }
}
