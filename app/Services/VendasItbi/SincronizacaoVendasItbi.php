<?php

namespace App\Services\VendasItbi;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Carga das vendas de uma cidade no banco `rfb`, no desenho das listas públicas e no mesmo ledger
 * (`lista_publica_carga`): tabela nova por carga, view trocada no fim, e carga que falha deixa a anterior no ar.
 */
class SincronizacaoVendasItbi
{
    private const LOTE = 1000;

    public function __construct(private readonly OrigemVendasItbi $origem, private readonly LeitorVendasItbi $leitor) {}

    public static function view(string $cidade): string
    {
        return 'lista_itbi_'.$cidade;
    }

    /** @return array{sem_mudanca?: bool, versao: string, linhas?: int, segundos?: float} */
    public function executar(string $cidade, bool $forcar = false): array
    {
        $config = config("vendas_itbi.cidades.{$cidade}") ?? throw new RuntimeException("Cidade desconhecida: {$cidade}.");
        $t0 = microtime(true);
        $lista = 'itbi_'.$cidade;
        $view = self::view($cidade);
        $ledger = fn () => $this->db()->table('lista_publica_carga');
        $anterior = $ledger()->where('lista', $lista)->whereNotNull('terminada_em')->whereNull('erro')->orderByDesc('id')->first();
        $carga = $ledger()->insertGetId(['lista' => $lista, 'tabela' => 'pendente', 'iniciada_em' => now()]);
        $tabela = "{$view}_c{$carga}";
        $ledger()->where('id', $carga)->update(['tabela' => $tabela]);
        $diretorio = rtrim((string) config('vendas_itbi.diretorio'), '/')."/{$cidade}-".bin2hex(random_bytes(4));
        File::ensureDirectoryExists($diretorio);

        try {
            $arquivos = $this->origem->baixar($cidade, $diretorio);
            $hash = hash('sha256', implode('', array_map(fn ($a) => hash_file('sha256', $a), $arquivos)));
            if (! $forcar && $anterior?->hash === $hash && $this->db()->selectOne('select to_regclass(?) as r', [$view])->r !== null) {
                $ledger()->where('id', $carga)->delete();

                return ['sem_mudanca' => true, 'versao' => (string) $anterior->versao];
            }
            $bytes = array_sum(array_map('filesize', $arquivos));
            $this->db()->statement("create table \"{$tabela}\" (id bigserial primary key, data date not null, valor numeric(14,2) not null, area numeric(10,2) not null,
                cep varchar(8) not null, numero varchar(20) not null, logradouro text not null, bairro text not null)");
            $linhas = $this->importar($cidade, $arquivos, $tabela);
            if ($linhas < (int) $config['minimo']) {
                throw new RuntimeException("{$config['nome']} rendeu {$linhas} vendas, abaixo do mínimo de {$config['minimo']}: arquivo truncado ou formato novo?");
            }
            // Data futura é erro de digitação na guia: não pode virar a versão da base.
            $versao = (string) $this->db()->table($tabela)->where('data', '<=', now('America/Sao_Paulo')->toDateString())->max('data');
            if (! $forcar && $anterior !== null && $versao < $anterior->versao) {
                throw new RuntimeException("{$config['nome']} veio até {$versao}, mais antiga que a publicada ({$anterior->versao}).");
            }
            $this->db()->statement("create index on \"{$tabela}\" (cep, numero)");
            $this->db()->statement("analyze \"{$tabela}\"");
            $this->db()->statement("create or replace view \"{$view}\" as select * from \"{$tabela}\"");
            foreach ($this->db()->select('select tablename from pg_tables where schemaname = current_schema() and tablename like ?', [$view.'_c%']) as $t) {
                if ($t->tablename !== $tabela && preg_match('/^'.$view.'_c\d+$/', $t->tablename)) {
                    $this->db()->statement("drop table if exists \"{$t->tablename}\"");
                }
            }
            $ledger()->where('id', $carga)->update(['versao' => $versao, 'hash' => $hash, 'bytes' => $bytes, 'linhas' => $linhas, 'terminada_em' => now()]);

            return ['versao' => $versao, 'linhas' => $linhas, 'segundos' => round(microtime(true) - $t0, 1)];
        } catch (\Throwable $e) {
            $ledger()->where('id', $carga)->update(['terminada_em' => now(), 'erro' => mb_substr($e->getMessage(), 0, 2000)]);
            $this->db()->statement("drop table if exists \"{$tabela}\"");

            throw $e;
        } finally {
            File::deleteDirectory($diretorio);
        }
    }

    /** @param list<string> $arquivos */
    private function importar(string $cidade, array $arquivos, string $tabela): int
    {
        $total = 0;
        $lote = [];
        foreach ($this->leitor->linhas($cidade, $arquivos) as $linha) {
            $lote[] = $linha;
            if (count($lote) === self::LOTE) {
                $this->db()->table($tabela)->insert($lote);
                $total += self::LOTE;
                $lote = [];
            }
        }
        if ($lote !== []) {
            $this->db()->table($tabela)->insert($lote);
        }

        return $total + count($lote);
    }

    private function db(): Connection
    {
        return DB::connection('rfb');
    }
}
