<?php

namespace App\Services\Rfb;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

/**
 * Lê um `Socios*.zip` da RFB e joga direto num `COPY` do Postgres.
 *
 * ## Layout, medido em 2026-08-18 no arquivo `Socios9.zip` da competência 2026-08
 *
 * `K3241.K03200Y9.D60808.SOCIOCSV`, 11 campos, separador `;`, tudo entre aspas, LATIN1:
 *
 * ```
 * "42858754";"2";"RODRIGO ...";"***342537**";"49";"20221213";"";"***000000**";"";"00";"5"
 *  cnpj_bas  ident  nome        cpf/cnpj      qualif  entrada  país  repr  repr  repr  faixa
 * ```
 *
 * Nas 2.019.150 linhas do shard: **zero** com contagem de aspas diferente de 22, zero com barra
 * invertida, zero com TAB, zero byte acima de 127. Por isso existe o caminho rápido (troca `";"`
 * por TAB e corta as aspas das pontas) — mas ele **testa** essas três condições linha a linha e cai
 * no `str_getcsv` quando alguma falha. Um shard limpo não prova nada sobre os outros nove.
 *
 * ## Por que tudo entra como texto
 *
 * `COPY` é tudo-ou-nada: uma linha com `faixa_etaria` vazia num `smallint` aborta 4 minutos de
 * carga com "invalid input syntax". Como a única coisa que se filtra em SQL é `doc_socio` (texto) e
 * `nome_socio` (texto), tipar o resto só compraria risco. Data e qualificação viram tipo na
 * apresentação, sobre as poucas linhas que a busca devolve.
 *
 * ## O que NÃO é importado
 *
 * `pais` e as três colunas de representante legal (`repr_*`) ficam de fora: são preenchidas em
 * fração residual das linhas, e nenhuma tela do produto as usa. Se um dia entrarem, entram aqui —
 * o transformador já separa os 11 campos.
 */
class ImportadorSocios
{
    /** Índice dos campos do CSV que são gravados, na ordem das colunas da tabela. */
    private const CAMPOS = [0, 1, 2, 3, 4, 5, 10];

    private const COLUNAS = <<<'SQL'
        cnpj_basico   char(8),
        ident_socio   char(1),
        nome_socio    text,
        doc_socio     varchar(14),
        qualificacao  char(2),
        data_entrada  char(8),
        faixa_etaria  char(1)
        SQL;

    /**
     * Cria a tabela do snapshot. `unlogged` de propósito: o conteúdo se rebaixa da origem pública
     * em minutos, e escrever 3 GB de WAL para um dado descartável é o que faria a carga mensal
     * derrubar a produção que divide este disco.
     */
    public function criarTabela(string $tabela): void
    {
        $this->conexao()->statement('drop table if exists '.$this->ident($tabela));
        $this->conexao()->statement('create unlogged table '.$this->ident($tabela).' ('.self::COLUNAS.')');
    }

    /** @return int linhas importadas */
    public function importarZip(string $caminhoZip, string $tabela): int
    {
        $zip = new ZipArchive;

        if ($zip->open($caminhoZip) !== true) {
            throw new RuntimeException("Não abriu o zip `{$caminhoZip}` — download truncado?");
        }

        $nome = $zip->getNameIndex(0);

        if ($nome === false) {
            throw new RuntimeException("O zip `{$caminhoZip}` está vazio.");
        }

        $stream = $zip->getStream($nome);

        if ($stream === false) {
            throw new RuntimeException("Não abriu a entrada `{$nome}` de `{$caminhoZip}`.");
        }

        $pdo = $this->conexao()->getPdo();
        $lote = max(1000, (int) config('rfb.trabalho.lote', 50000));
        $buffer = [];
        $linhas = 0;

        while (($linha = fgets($stream)) !== false) {
            $linha = rtrim($linha, "\r\n");

            if ($linha === '') {
                continue;
            }

            $buffer[] = $this->transformar($linha);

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
     * Tabela de domínio das qualificações, do `Qualificacoes.zip` da própria competência.
     *
     * Substituição inteira dentro de transação: são ~60 linhas, e deixar a tabela vazia por um
     * instante faria a busca do mesmo instante renderizar código cru no lugar do cargo.
     */
    public function importarQualificacoes(string $caminhoZip): int
    {
        $zip = new ZipArchive;

        if ($zip->open($caminhoZip) !== true) {
            throw new RuntimeException("Não abriu o zip `{$caminhoZip}`.");
        }

        $stream = $zip->getStream((string) $zip->getNameIndex(0));
        $linhas = [];

        while (($linha = fgets($stream)) !== false) {
            // Escape '' pelo mesmo motivo do ImportadorEstabelecimentos: barra invertida colada
            // na aspa de fechamento escaparia a aspa, fundiria campos e deslocaria os índices.
            $campos = str_getcsv(rtrim($linha, "\r\n"), ';', '"', '');

            if (count($campos) < 2 || trim((string) $campos[0]) === '') {
                continue;
            }

            $linhas[] = [
                'codigo' => str_pad(trim((string) $campos[0]), 2, '0', STR_PAD_LEFT),
                // Aqui NÃO se normaliza como nome: "Sócio-Administrador" é rótulo de tela, e
                // achatar acento e caixa deixaria a descrição feia sem ganho nenhum — nada casa
                // por igualdade contra esta coluna.
                'descricao' => $this->utf8((string) $campos[1]),
            ];
        }

        fclose($stream);
        $zip->close();

        $this->conexao()->transaction(function () use ($linhas) {
            $this->conexao()->table('rfb_qualificacao')->delete();
            $this->conexao()->table('rfb_qualificacao')->insert($linhas);
        });

        return count($linhas);
    }

    /**
     * O índice sai depois da última carga, nunca antes: construir de uma vez custa segundos, e
     * manter atualizado durante 28 milhões de inserções custa minutos.
     *
     * Só `doc_socio` ganha índice. `cnpj_basico` não ganha porque a pergunta inversa ("quem são os
     * sócios desta empresa") já é respondida de graça pela minhareceita, com o QSA atual — o dump
     * existe para o caminho que ela não faz.
     */
    public function indexar(string $tabela): void
    {
        $this->conexao()->statement(
            'create index '.$this->ident('ix_'.$tabela.'_doc').' on '.$this->ident($tabela).' (doc_socio)',
        );
        $this->conexao()->statement('analyze '.$this->ident($tabela));
    }

    /**
     * Uma linha do CSV vira uma linha do formato texto do `COPY`: campos separados por TAB, só os
     * sete que interessam, com o nome já normalizado.
     */
    private function transformar(string $linha): string
    {
        $rapido = substr_count($linha, '"') === 22
            && ! str_contains($linha, '\\')
            && ! str_contains($linha, "\t")
            && str_starts_with($linha, '"')
            && str_ends_with($linha, '"');

        // 🔴 Escape '' — SEM caractere de escape. O caminho rápido acima já desvia toda linha com
        // barra invertida para cá, então é exatamente aqui que o defeito mordia: com `'\\'`, uma
        // barra colada na aspa de fechamento (`"MARTACENIA\"`) escapa a aspa, funde dois campos e
        // desloca todos os índices seguintes. Diferente dos estabelecimentos — que morrem no guard
        // de 28 campos —, aqui não há guard de contagem: a linha entrava com nome e documento
        // TROCADOS, calada. Ver o comentário longo em `ImportadorEstabelecimentos::transformarLinha`.
        $campos = $rapido
            ? explode('";"', substr($linha, 1, -1))
            : array_map(fn ($c) => (string) $c, str_getcsv($linha, ';', '"', ''));

        $saida = [];

        foreach (self::CAMPOS as $i) {
            $valor = $campos[$i] ?? '';
            $saida[] = $i === 2 ? $this->normalizarNome($valor) : $this->escapar($valor);
        }

        return implode("\t", $saida);
    }

    /**
     * Nome canônico: MAIÚSCULA, sem acento, sem espaço dobrado.
     *
     * A busca casa nome por igualdade exata (é o que sobra quando o CPF vem mascarado), então os
     * dois lados precisam da mesma forma. Normalizar na escrita, e não na leitura, é o que permite
     * o índice: `where nome_socio = ?` usa índice, `where normaliza(nome_socio) = ?` não.
     */
    private function normalizarNome(string $nome): string
    {
        return $this->escapar(NomeCanonico::normalizar($nome));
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
