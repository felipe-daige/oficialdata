<?php

namespace App\Services\Rfb;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

/**
 * Monta a lista curada de CNPJs que o sitemap oferece ao buscador (`/consulta/{cnpj}`).
 *
 * São 60 milhões de CNPJs possíveis e o sitemap aguenta oferecer uma fração pequena — o critério é
 * a empresa que alguém tende a procurar pelo nome: matriz ATIVA, porte "demais" (nem ME nem EPP),
 * natureza que não é pessoa física, ordenada por capital social. Nada disso existia no banco `rfb`:
 * `Empresas*.zip` (porte, capital, natureza) ficava fora da carga, e de `Estabelecimentos*.zip` só
 * entravam contatos.
 *
 * Três tabelas por carga: duas projeções transitórias (empresas elegíveis e matrizes ativas, que
 * morrem no fim) e a lista final, pequena, que a view `cnpj_indexavel` publica.
 */
class ImportadorCnpjIndexavel
{
    /** Porte `05` = DEMAIS. `01` é ME, `03` é EPP, `00` não informado. */
    private const PORTE_DEMAIS = '05';

    /** Empresário (Individual): a razão social é o nome da pessoa. */
    private const NATUREZA_EMPRESARIO_INDIVIDUAL = '2135';

    public function __construct(private readonly ImportadorEstabelecimentos $estabelecimentos) {}

    public function criarTabelas(string $empresas, string $matrizes): void
    {
        $this->conexao()->statement('drop table if exists '.$this->ident($empresas));
        $this->conexao()->statement('drop table if exists '.$this->ident($matrizes));
        $this->conexao()->statement('create unlogged table '.$this->ident($empresas).' (basico char(8), capital numeric(18,2))');
        $this->conexao()->statement('create unlogged table '.$this->ident($matrizes).' (cnpj char(14), basico char(8), uf char(2))');
    }

    public function importarEmpresasZip(string $caminhoZip, string $tabela): int
    {
        return $this->importarZip($caminhoZip, $tabela, fn (string $linha) => $this->transformarEmpresa($linha));
    }

    public function importarEstabelecimentosZip(string $caminhoZip, string $tabela): int
    {
        return $this->importarZip($caminhoZip, $tabela, fn (string $linha) => $this->transformarEstabelecimento($linha));
    }

    /**
     * Cruza as duas projeções, fica com as `$limite` maiores por capital e apaga as transitórias.
     *
     * @return int linhas da lista final
     */
    public function consolidar(string $empresas, string $matrizes, string $final, int $limite): int
    {
        $db = $this->conexao();
        $db->statement('drop table if exists '.$this->ident($final));
        // Desempate por CNPJ: capital repetido é comum (R$ 1.000.000,00), e sem ordem total a
        // posição de uma empresa mudaria a cada carga sem nada ter mudado nela.
        // 🔴 Esta é a ÚNICA tabela LOGGED da carga, e as transitórias acima seguem `unlogged` de
        // propósito. São 100 mil linhas (alguns MB de WAL, não os 3 GB de sócios/contatos) e é o
        // que o Googlebot lê: em 2026-10-24 uma parada suja do Postgres truncou as unlogged, o
        // `/sitemap-empresas.xml` passou a devolver índice vazio e as duas URLs já enviadas ao
        // Search Console viraram 404 — sem erro em log nenhum, porque a leitura degrada para
        // "lista vazia" de propósito. Refazer custa ~7 GB de download da Receita.
        $db->statement(
            'create table '.$this->ident($final).' as '
            .'select m.cnpj, row_number() over (order by e.capital desc, m.cnpj) as posicao, e.capital, m.uf '
            .'from '.$this->ident($matrizes).' m join '.$this->ident($empresas).' e on e.basico = m.basico '
            .'order by e.capital desc, m.cnpj limit '.max(1, $limite),
        );
        $db->statement('create unique index '.$this->ident('ux_'.$final.'_cnpj').' on '.$this->ident($final).' (cnpj)');
        $db->statement('create unique index '.$this->ident('ux_'.$final.'_posicao').' on '.$this->ident($final).' (posicao)');
        $db->statement('analyze '.$this->ident($final));
        $db->statement('drop table if exists '.$this->ident($empresas));
        $db->statement('drop table if exists '.$this->ident($matrizes));

        return (int) $db->table($final)->count();
    }

    /**
     * `EMPRECSV`, 7 campos: raiz; razão social; natureza; qualificação do responsável; capital
     * (`1234,56`); porte; ente federativo. Público para testar o contrato sem ZIP.
     */
    public function transformarEmpresa(string $linha): ?string
    {
        $campos = $this->campos($linha);

        if (count($campos) < 7) {
            throw new RuntimeException('Linha de Empresas com menos de 7 campos — layout mudou?');
        }

        $natureza = trim($campos[2]);

        if (trim($campos[5]) !== self::PORTE_DEMAIS
            || $natureza === self::NATUREZA_EMPRESARIO_INDIVIDUAL
            || str_starts_with($natureza, '4')) {
            return null;
        }

        $basico = $this->raiz($campos[0]);
        $capital = str_replace(['.', ','], ['', '.'], trim($campos[4]));

        if (strlen($basico) !== 8 || ! is_numeric($capital)) {
            return null;
        }

        return $basico."\t".$capital;
    }

    /**
     * Mesmo layout de 30 campos do importador de contatos: `[3]` matriz/filial (`1` = matriz),
     * `[5]` situação (`02` = ativa), `[19]` UF.
     */
    public function transformarEstabelecimento(string $linha): ?string
    {
        $campos = $this->campos($linha);

        if (count($campos) < 28) {
            throw new RuntimeException('Linha de Estabelecimentos com menos de 28 campos — layout mudou?');
        }

        if (trim($campos[3]) !== '1' || trim($campos[5]) !== '02') {
            return null;
        }

        // Alfabeto do CNPJ alfanumérico (IN RFB 2.229/2024) — mesma regra, e o mesmo motivo de
        // estar repetida à mão, do `ImportadorEstabelecimentos::transformarLinha`.
        $cnpj = preg_replace('/[^0-9A-Z]/', '', strtoupper($campos[0].$campos[1].$campos[2])) ?? '';

        if (strlen($cnpj) !== 14) {
            throw new RuntimeException('Linha de Estabelecimentos sem CNPJ completo válido.');
        }

        $uf = strtoupper(trim($campos[19]));

        return $cnpj."\t".substr($cnpj, 0, 8)."\t".(preg_match('/^[A-Z]{2}$/', $uf) ? $uf : '\\N');
    }

    /** @param  callable(string):?string  $transformar */
    private function importarZip(string $caminhoZip, string $tabela, callable $transformar): int
    {
        $zip = new ZipArchive;

        if ($zip->open($caminhoZip) !== true) {
            throw new RuntimeException("Não abriu o zip `{$caminhoZip}` — download truncado?");
        }

        $nome = $zip->getNameIndex(0);
        $stream = $nome === false ? false : $zip->getStream($nome);

        if ($stream === false) {
            $zip->close();

            throw new RuntimeException("O zip `{$caminhoZip}` não contém um CSV legível.");
        }

        $pdo = $this->conexao()->getPdo();
        $lote = max(1000, (int) config('rfb.trabalho.lote', 50000));
        $buffer = [];
        $linhas = 0;

        $linhasFisicas = (static function () use ($stream): \Generator {
            while (($linha = fgets($stream)) !== false) {
                yield $linha;
            }
        })();

        foreach ($this->estabelecimentos->recomporRegistros($linhasFisicas) as $registro) {
            $projetada = $transformar($registro);

            if ($projetada === null) {
                continue;
            }

            $buffer[] = $projetada;

            if (count($buffer) >= $lote) {
                $pdo->pgsqlCopyFromArray($tabela, $buffer, "\t", '\\\\N', null);
                $linhas += count($buffer);
                $buffer = [];
            }
        }

        if ($buffer !== []) {
            $pdo->pgsqlCopyFromArray($tabela, $buffer, "\t", '\\\\N', null);
            $linhas += count($buffer);
        }

        fclose($stream);
        $zip->close();

        return $linhas;
    }

    /** @return list<string> */
    private function campos(string $linha): array
    {
        // Sem caractere de escape (4º argumento ''): ver o 🔴 do `ImportadorEstabelecimentos`.
        return array_map(static fn ($campo) => (string) $campo, str_getcsv($linha, ';', '"', ''));
    }

    private function raiz(string $valor): string
    {
        return preg_replace('/[^0-9A-Z]/', '', strtoupper($valor)) ?? '';
    }

    private function conexao(): \Illuminate\Database\Connection
    {
        return DB::connection('rfb');
    }

    private function ident(string $nome): string
    {
        if (! preg_match('/^[a-z0-9_]+$/', $nome)) {
            throw new RuntimeException("Nome de objeto inválido: `{$nome}`.");
        }

        return '"'.$nome.'"';
    }
}
