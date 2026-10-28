<?php

namespace App\Services\Pgfn;

use App\Services\Rfb\NomeCanonico;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

/**
 * Lê um zip dos dados abertos da PGFN e joga direto num `COPY` do Postgres, no banco `rfb`.
 *
 * ## Layout, medido em 2026-09-25 na posição 06/2026
 *
 * CSV `;`, LATIN1, cabeçalho na 1ª linha, **sem aspas**. Os três sistemas têm cabeçalhos
 * DIFERENTES, por isso tudo aqui é lido pelo NOME da coluna, nunca pela posição:
 *
 * | Sistema | Zip | Diferença |
 * |---|---|---|
 * | `SIDA` | `Dados_abertos_Nao_Previdenciario.zip` (6 CSVs, 45,5 mi linhas) | receita em `RECEITA_PRINCIPAL` |
 * | `PREV` | `Dados_abertos_Previdenciario.zip` | receita em `TIPO_CREDITO` |
 * | `FGTS` | `Dados_abertos_FGTS.zip` | 15 colunas (+ `ENTIDADE_RESPONSAVEL`, `UNIDADE_INSCRICAO`) |
 *
 * `CPF_CNPJ` vem formatado. CNPJ sai inteiro; **CPF sai mascarado** como `XXX273.578XX` (os 6 do
 * meio) — aqui vira `***273578**`, a mesma forma do dump da RFB, e o casamento de PF é máscara +
 * nome canônico. Uma inscrição com corresponsável gera UMA LINHA POR DEVEDOR, com o mesmo número.
 *
 * ## Por que o `COPY` recebe texto já canônico
 *
 * `COPY` é tudo-ou-nada: uma data `01/01/1000` ou um valor `abc` abortaria minutos de carga. Data
 * e valor são validados AQUI e viram `\N` quando não batem — nunca um número inventado.
 */
class ImportadorInscricoesPgfn
{
    /** Colunas lógicas → nomes aceitos no cabeçalho da origem (o primeiro que existir vence). */
    private const CAMPOS = [
        'doc' => ['CPF_CNPJ'],
        'tipo_pessoa' => ['TIPO_PESSOA'],
        'tipo_devedor' => ['TIPO_DEVEDOR'],
        'nome' => ['NOME_DEVEDOR'],
        'uf' => ['UF_DEVEDOR'],
        'unidade' => ['UNIDADE_RESPONSAVEL'],
        'inscricao' => ['NUMERO_INSCRICAO'],
        'tipo_situacao' => ['TIPO_SITUACAO_INSCRICAO'],
        'situacao' => ['SITUACAO_INSCRICAO'],
        'receita' => ['RECEITA_PRINCIPAL', 'TIPO_CREDITO'],
        'data_inscricao' => ['DATA_INSCRICAO'],
        'ajuizado' => ['INDICADOR_AJUIZADO'],
        'valor' => ['VALOR_CONSOLIDADO'],
    ];

    private const COLUNAS = <<<'SQL'
        sistema        char(4),
        doc            varchar(14),
        tipo_pessoa    char(1),
        tipo_devedor   text,
        nome           text,
        uf             char(2),
        unidade        text,
        inscricao      text,
        tipo_situacao  text,
        situacao       text,
        receita        text,
        data_inscricao date,
        ajuizado       char(1),
        valor          numeric(18,2)
        SQL;

    /**
     * LOGGED pelo mesmo motivo do `ImportadorSocios::criarTabela()` — ver o incidente lá. São 9 GB
     * de WAL por carga, mas a carga é TRIMESTRAL, e uma base de dívida ativa vazia que se declara
     * pronta responde "não consta" sobre devedor que consta.
     */
    public function criarTabela(string $tabela): void
    {
        $this->conexao()->statement('drop table if exists '.$this->ident($tabela));
        $this->conexao()->statement('create table '.$this->ident($tabela).' ('.self::COLUNAS.')');
    }

    /**
     * Importa TODAS as entradas CSV do zip (o SIDA vem em 6, o FGTS em 7).
     *
     * @return array{linhas:int, descartadas:int}
     */
    public function importarZip(string $caminhoZip, string $tabela, string $sistema): array
    {
        $zip = new ZipArchive;

        if ($zip->open($caminhoZip) !== true) {
            throw new RuntimeException("Não abriu o zip `{$caminhoZip}` — download truncado?");
        }

        $pdo = $this->conexao()->getPdo();
        $lote = max(1000, (int) config('pgfn.trabalho.lote', 50000));
        $linhas = 0;
        $descartadas = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nome = (string) $zip->getNameIndex($i);

            if (! str_ends_with(strtolower($nome), '.csv')) {
                continue;
            }

            $stream = $zip->getStream($nome);

            if ($stream === false) {
                throw new RuntimeException("Não abriu a entrada `{$nome}` de `{$caminhoZip}`.");
            }

            $cabecalho = $this->mapearCabecalho((string) fgets($stream));
            $buffer = [];

            while (($linha = fgets($stream)) !== false) {
                $saida = $this->transformarLinha($cabecalho, $linha, $sistema);

                if ($saida === null) {
                    if (trim($linha) !== '') {
                        $descartadas++;
                    }

                    continue;
                }

                $buffer[] = $saida;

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
        }

        $zip->close();

        return ['linhas' => $linhas, 'descartadas' => $descartadas];
    }

    /**
     * Um índice só, `(doc, nome)`: PJ busca por `doc =` (prefixo do índice) e PF por
     * `doc = máscara and nome = canônico`. Construído depois da carga — é o que custa segundos
     * em vez de minutos.
     */
    public function indexar(string $tabela): void
    {
        $this->conexao()->statement(
            'create index '.$this->ident('ix_'.$tabela.'_doc_nome').' on '.$this->ident($tabela).' (doc, nome)',
        );
        $this->conexao()->statement('analyze '.$this->ident($tabela));
    }

    /**
     * Cabeçalho → mapa `coluna lógica => índice`, mais o total de campos esperado por linha.
     *
     * @return array{indices: array<string,int>, total: int}
     */
    public function mapearCabecalho(string $linha): array
    {
        $nomes = array_map(fn ($n) => strtoupper(trim($n)), explode(';', rtrim($this->utf8($linha), "\r\n")));
        $posicao = array_flip($nomes);
        $indices = [];

        foreach (self::CAMPOS as $logico => $aceitos) {
            foreach ($aceitos as $aceito) {
                if (isset($posicao[$aceito])) {
                    $indices[$logico] = $posicao[$aceito];
                    break;
                }
            }

            if (! isset($indices[$logico])) {
                throw new RuntimeException(
                    'O cabeçalho da PGFN não tem '.implode('/', $aceitos).' — layout mudou? Cabeçalho: '.implode(';', $nomes),
                );
            }
        }

        return ['indices' => $indices, 'total' => count($nomes)];
    }

    /**
     * Uma linha do CSV vira uma linha do formato texto do `COPY`, na ordem de `COLUNAS`.
     *
     * Linha com contagem de campos diferente do cabeçalho é DESCARTADA (null) em vez de entrar
     * com colunas deslocadas — o nome de um devedor no lugar do valor seria pior que a ausência.
     *
     * @param  array{indices: array<string,int>, total: int}  $cabecalho
     */
    public function transformarLinha(array $cabecalho, string $linha, string $sistema): ?string
    {
        $linha = rtrim($linha, "\r\n");

        if ($linha === '') {
            return null;
        }

        $campos = explode(';', $this->utf8($linha));

        if (count($campos) !== $cabecalho['total']) {
            return null;
        }

        $v = fn (string $logico) => trim($campos[$cabecalho['indices'][$logico]]);
        $doc = $this->documento($v('doc'));

        if ($doc === null) {
            return null;
        }

        $saida = [
            $sistema,
            $doc,
            str_contains(strtolower($v('tipo_pessoa')), 'jur') ? 'J' : 'F',
            strtoupper(NomeCanonico::normalizar($v('tipo_devedor'))),
            NomeCanonico::normalizar($v('nome')),
            substr(strtoupper($v('uf')), 0, 2),
            $v('unidade'),
            $v('inscricao'),
            $v('tipo_situacao'),
            $v('situacao'),
            $v('receita'),
            $this->data($v('data_inscricao')),
            match (strtoupper($v('ajuizado'))) {
                'SIM' => 'S',
                'NAO', 'NÃO' => 'N',
                default => '\\N',
            },
            $this->valor($v('valor')),
        ];

        return implode("\t", array_map(fn ($c) => $c === '\\N' ? $c : $this->escapar($c), $saida));
    }

    /** CNPJ formatado → 14 dígitos; CPF `XXX273.578XX` → `***273578**`; o resto → null. */
    private function documento(string $bruto): ?string
    {
        if (preg_match('/^X{3}(\d{3})\.(\d{3})X{2}$/i', $bruto, $m)) {
            return '***'.$m[1].$m[2].'**';
        }

        $digitos = preg_replace('/\D/', '', $bruto);

        return strlen((string) $digitos) === 14 ? $digitos : null;
    }

    private function data(string $bruta): string
    {
        if (! preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $bruta, $m) || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return '\\N';
        }

        return "{$m[3]}-{$m[2]}-{$m[1]}";
    }

    private function valor(string $bruto): string
    {
        if (! preg_match('/^-?\d*\.?\d+$/', $bruto)) {
            return '\\N';
        }

        return number_format((float) $bruto, 2, '.', '');
    }

    private function utf8(string $valor): string
    {
        return preg_match('//u', $valor) ? $valor : mb_convert_encoding($valor, 'UTF-8', 'ISO-8859-1');
    }

    private function escapar(string $valor): string
    {
        if (! preg_match('/[\\\\\t\r\n]/', $valor)) {
            return $valor;
        }

        return str_replace(['\\', "\t", "\n", "\r"], ['\\\\', '\\t', '\\n', '\\r'], $valor);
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
