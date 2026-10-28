<?php

namespace App\Services\Rfb;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

/**
 * Projeta os contatos de `Estabelecimentos*.zip` para um snapshot compacto no banco `rfb`.
 *
 * O CSV oficial possui 30 campos. Guardamos somente a chave completa do estabelecimento e os
 * contatos (campos 21–24 e 27). Linhas sem telefone e sem e-mail são descartadas durante o stream,
 * antes do COPY, para não duplicar dezenas de milhões de endereços que a ficha cadastral gratuita
 * já fornece.
 */
class ImportadorEstabelecimentos
{
    private const COLUNAS = <<<'SQL'
        cnpj        char(14),
        telefone_1 varchar(20),
        telefone_2 varchar(20),
        email       text
        SQL;

    /** LOGGED pelo mesmo motivo do `ImportadorSocios::criarTabela()` — ver o incidente lá. */
    public function criarTabela(string $tabela): void
    {
        $this->conexao()->statement('drop table if exists '.$this->ident($tabela));
        $this->conexao()->statement('create table '.$this->ident($tabela).' ('.self::COLUNAS.')');
    }

    /** @return int número de linhas com contato importadas */
    public function importarZip(string $caminhoZip, string $tabela): int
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

        foreach ($this->recomporRegistros($linhasFisicas) as $registro) {
            $projetada = $this->transformarLinha($registro);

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

    /**
     * @param  iterable<string>  $linhasFisicas
     * @return \Generator<int,string>
     */
    public function recomporRegistros(iterable $linhasFisicas): \Generator
    {
        $registro = '';

        foreach ($linhasFisicas as $linha) {
            $registro .= $linha;

            // Há campos textuais com quebra de linha real dentro das aspas. `fgets()` enxerga
            // duas linhas físicas, mas o CSV possui um único registro. A paridade das aspas é a
            // fronteira segura: aspas escapadas (`""`) acrescentam duas e não alteram a conta.
            if (substr_count($registro, '"') % 2 !== 0) {
                continue;
            }

            yield rtrim($registro, "\r\n");
            $registro = '';
        }

        if (trim($registro) !== '') {
            throw new RuntimeException('O CSV terminou no meio de um registro citado.');
        }
    }

    public function indexar(string $tabela): void
    {
        $this->conexao()->statement(
            'create unique index '.$this->ident('ux_'.$tabela.'_cnpj').' on '.$this->ident($tabela).' (cnpj)',
        );
        $this->conexao()->statement('analyze '.$this->ident($tabela));
    }

    /**
     * Uma linha LATIN1 do layout oficial vira uma linha textual do COPY, ou null quando não há
     * contato. Público para permitir teste do contrato sem abrir um ZIP de vários gigabytes.
     */
    public function transformarLinha(string $linha): ?string
    {
        if ($linha === '') {
            return null;
        }

        // 🔴 O 4º argumento é '' — SEM caractere de escape —, e isso não é preferência de estilo.
        //
        // Com `'\\'` (o default histórico do PHP), uma barra invertida imediatamente antes da aspa
        // de fechamento escapa essa aspa: o campo não fecha e engole o delimitador seguinte. O
        // registro perde campos e TODOS os índices posteriores andam — o e-mail do campo 27 vira o
        // 26, os telefones dos 21–24 viram outra coisa. Medido no dump 2026-08: 4 linhas em 1,34
        // milhão do `Estabelecimentos1.zip`, e UMA delas cai abaixo de 28 campos e ABORTA a carga
        // inteira. Foi o que matou as cargas 5 e 6 em 2026-08-24, com 60 milhões de linhas
        // descartadas por causa de endereços como `"RUA MARTACENIA\"`.
        //
        // O CSV da RFB não usa escape nenhum: aspa literal dentro de campo viria duplicada (`""`),
        // que é o padrão RFC 4180 e o `str_getcsv` trata sozinho. Declarar um escape só cria
        // sequências venenosas que a origem nunca quis emitir.
        $campos = array_map(
            static fn ($campo) => (string) $campo,
            str_getcsv($linha, ';', '"', ''),
        );

        if (count($campos) < 28) {
            throw new RuntimeException('Linha de Estabelecimentos com menos de 28 campos — layout mudou?');
        }

        // 🔴 `[^0-9A-Z]`, NÃO `\D`: o CNPJ agora é ALFANUMÉRICO.
        //
        // Pela IN RFB 2.229/2024, em vigor desde julho de 2026, a raiz (8) e a ordem (4) aceitam
        // LETRAS; só os dois dígitos verificadores continuam numéricos. O dump 2026-08 já traz
        // esses registros — o primeiro é uma agência do Banco do Brasil aberta em 31/07/2026:
        //
        //     "00000000";"E08G";"12"   →  raiz 00000000 · ordem E08G · DV 12
        //
        // Com `\D` a ordem `E08G` virava `08`, o documento saía com 12 caracteres e a exceção
        // abaixo abortava a carga inteira. Foi o que matou as cargas 6 e 7 no `Estabelecimentos5.zip`
        // — 1 registro em 4.753.435, depois de 39,7 milhões de contatos já importados.
        //
        // A coluna é `char(14)`, então o alfanumérico cabe sem migration. O `strtoupper` normaliza
        // a caixa: a origem publica em maiúscula, e um dia que publique minúscula o mesmo documento
        // viraria duas chaves diferentes no índice único.
        //
        // A regra canônica do alfabeto é `App\Support\Cnpj::normalizar()` — e é ela que o LEITOR
        // (`ContatoEstabelecimento::buscarMuitos`) usa para montar o `whereIn`. Aqui ela está
        // repetida à mão de propósito: este bloco roda uma vez por linha em ~66 milhões, e uma
        // chamada estática por linha não se paga. 🔴 Mudou o alfabeto lá, mude aqui — as duas
        // pontas TÊM de casar, senão o dump grava uma chave que a consulta não acha.
        $cnpj = strtoupper(($campos[0] ?? '').($campos[1] ?? '').($campos[2] ?? ''));
        $cnpj = preg_replace('/[^0-9A-Z]/', '', $cnpj) ?? '';

        if (strlen($cnpj) !== 14) {
            throw new RuntimeException('Linha de Estabelecimentos sem CNPJ completo válido.');
        }

        $telefone1 = $this->telefone($campos[21] ?? '', $campos[22] ?? '');
        $telefone2 = $this->telefone($campos[23] ?? '', $campos[24] ?? '');
        $email = mb_strtolower(trim($this->utf8($campos[27] ?? '')));
        $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';

        if ($telefone1 === '' && $telefone2 === '' && $email === '') {
            return null;
        }

        return implode("\t", [
            $cnpj,
            $telefone1 !== '' ? $telefone1 : '\\N',
            $telefone2 !== '' ? $telefone2 : '\\N',
            $email !== '' ? $this->escapar($email) : '\\N',
        ]);
    }

    private function telefone(string $ddd, string $numero): string
    {
        $valor = preg_replace('/\D/', '', $ddd.$numero) ?? '';

        return in_array(strlen($valor), [10, 11], true) ? $valor : '';
    }

    private function utf8(string $valor): string
    {
        return preg_match('//u', $valor) ? $valor : mb_convert_encoding($valor, 'UTF-8', 'ISO-8859-1');
    }

    private function escapar(string $valor): string
    {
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
