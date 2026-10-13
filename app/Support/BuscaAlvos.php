<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Busca do seletor "Quem consultar" (etapa 2 da consulta nova) — participantes e clientes.
 *
 * O filtro antigo casava a FRASE INTEIRA contra cada coluna (`ILIKE %frase%`) e por isso perdia
 * o jeito real de digitar: "silva joao" não achava "JOAO DA SILVA", "agricase ltda" não achava
 * "AGRICASE EQUIPAMENTOS AGRICOLAS LTDA", e errar uma letra devolvia lista vazia.
 *
 * Duas passadas:
 *  1. exata — TODO termo digitado precisa bater em ALGUMA coluna (AND entre termos, OR entre
 *     colunas); em paralelo, os dígitos da busca inteira casam contra o documento;
 *  2. aproximada — só quando a exata não achou NADA: `word_similarity` (pg_trgm) cobre o erro
 *     de digitação. Fica na segunda passada de propósito: como OR permanente ela empurraria
 *     dezenas de quase-parecidos para dentro de toda busca certa.
 */
final class BuscaAlvos
{
    /** Colunas de nome das listas /app/clientes e /app/participantes (cadastro, sem município). */
    public const COLUNAS_LISTA_CLIENTE = ['razao_social', 'nome', 'nome_fantasia'];

    public const COLUNAS_LISTA_PARTICIPANTE = ['razao_social', 'nome_fantasia'];

    /** Mínimo de dígitos para tratar a busca como documento (evita "%1%" pegando tudo). */
    private const MIN_DIGITOS = 3;

    /** Mínimo de letras para tentar aproximação — termo curto se parece com meio mundo. */
    private const MIN_APROXIMADA = 4;

    /**
     * Corte do `word_similarity`. Baixo de propósito (0.45): só roda quando a busca exata
     * devolveu zero, então recall vale mais que precisão — e a ordenação põe o mais parecido
     * no topo. Medido na base real: pega "inpaza"→INPASA, "elisete"→ELIZETE, "comerico"→COMERCIO.
     */
    private const CORTE_APROXIMADA = 0.45;

    /** Memo por request: `CREATE EXTENSION` é decisão de migration, não de consulta. */
    private static ?bool $trigrama = null;

    /**
     * Quebra a busca em termos pesquisáveis (espaço, vírgula, ponto-e-vírgula).
     *
     * @return array<int,string>
     */
    public static function termos(?string $busca): array
    {
        $partes = preg_split('/[\s,;]+/u', trim((string) $busca), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // Limite defensivo: colar um parágrafo inteiro não vira 200 cláusulas de SQL.
        return array_slice($partes, 0, 8);
    }

    /** Só os dígitos: "05.444.853/0013-70" e "05444853001370" são a mesma busca. */
    public static function digitos(?string $busca): string
    {
        return preg_replace('/\D/', '', (string) $busca) ?? '';
    }

    /**
     * Passada exata (documento OR todos-os-termos-em-alguma-coluna).
     *
     * @param  \Illuminate\Database\Eloquent\Builder<*>|\Illuminate\Database\Query\Builder  $query
     * @param  array<int,string>  $colunas  colunas de texto pesquisáveis
     */
    public static function aplicar($query, ?string $busca, array $colunas, string $colunaDocumento = 'documento'): void
    {
        $termos = self::termos($busca);
        $colunas = self::colunasValidas($colunas);

        if ($termos === [] || $colunas === []) {
            return;
        }

        $digitos = self::digitos($busca);

        $query->where(function ($externo) use ($termos, $colunas, $colunaDocumento, $digitos) {
            // Via documento: qualquer posição — raiz do CNPJ, final do CPF, com ou sem máscara.
            if (strlen($digitos) >= self::MIN_DIGITOS) {
                $externo->orWhere($colunaDocumento, 'LIKE', '%'.$digitos.'%');
            }

            // Via texto: cada termo em qualquer coluna, todos precisam aparecer.
            $externo->orWhere(function ($texto) use ($termos, $colunas) {
                foreach ($termos as $termo) {
                    $texto->where(function ($umTermo) use ($termo, $colunas) {
                        foreach ($colunas as $coluna) {
                            $umTermo->orWhereRaw(
                                "unaccent({$coluna}) ILIKE unaccent(?)",
                                ['%'.self::escaparLike($termo).'%']
                            );
                        }
                    });
                }
            });
        });
    }

    /**
     * Passada aproximada — chame só depois da exata voltar vazia.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<*>|\Illuminate\Database\Query\Builder  $query
     * @param  array<int,string>  $colunas
     */
    public static function aplicarAproximada($query, ?string $busca, array $colunas): void
    {
        $termos = array_values(array_filter(self::termos($busca), self::eAproximavel(...)));
        $colunas = self::colunasValidas($colunas);

        if ($termos === [] || $colunas === [] || ! self::trigramaDisponivel()) {
            return;
        }

        $query->where(function ($externo) use ($termos, $colunas) {
            foreach ($termos as $termo) {
                $externo->where(function ($umTermo) use ($termo, $colunas) {
                    foreach ($colunas as $coluna) {
                        $umTermo->orWhereRaw(
                            "word_similarity(unaccent(lower(?)), unaccent(lower({$coluna}))) >= ?",
                            [$termo, self::CORTE_APROXIMADA]
                        );
                    }
                });
            }
        });

    }

    /**
     * Ordena a passada aproximada pelo mais parecido. Separado do filtro de propósito: a
     * contagem CNPJ×CPF clona a query e agrega, e agregação com ORDER BY por coluna solta
     * é erro de GROUP BY no Postgres.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<*>|\Illuminate\Database\Query\Builder  $query
     * @param  array<int,string>  $colunas
     */
    public static function ordenarPorAproximacao($query, ?string $busca, array $colunas): void
    {
        $termos = array_values(array_filter(self::termos($busca), self::eAproximavel(...)));
        $colunas = self::colunasValidas($colunas);

        if ($termos === [] || $colunas === [] || ! self::trigramaDisponivel()) {
            return;
        }

        // Numa lista de "quis dizer…", ordem alfabética é ruído. `strict_word_similarity` manda
        // porque respeita fronteira de palavra: para "agricaze", ele separa AGRICASE (0.50) de
        // AGRICAMPO (0.46), que o `word_similarity` empata em 0.67.
        $expressao = fn (string $funcao) => 'GREATEST('.implode(', ', array_map(
            fn (string $c) => "{$funcao}(unaccent(lower(?)), unaccent(lower(coalesce({$c}, ''))))",
            $colunas
        )).')';

        $bind = array_fill(0, count($colunas), $termos[0]);

        $query->orderByRaw(
            $expressao('strict_word_similarity').' DESC, '.$expressao('word_similarity').' DESC',
            array_merge($bind, $bind)
        );
    }

    /** Vale a pena tentar aproximação? (texto, não documento, e comprido o bastante) */
    public static function podeAproximar(?string $busca): bool
    {
        if (! self::trigramaDisponivel()) {
            return false;
        }

        // Documento errado é erro de dígito, não de grafia: parecido aqui devolveria o CNPJ do
        // vizinho, e alvo trocado é consulta cobrada no alvo errado.
        if (strlen(self::digitos($busca)) >= self::MIN_DIGITOS) {
            return false;
        }

        foreach (self::termos($busca) as $termo) {
            if (self::eAproximavel($termo)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ordena por qualidade do casamento ANTES da ordenação de negócio.
     *
     * Sem isso o melhor resultado some: a lista sai ordenada por valor movimentado, e quem
     * digita o nome exato de um fornecedor pequeno o vê na posição 40 — na prática, não achou.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<*>|\Illuminate\Database\Query\Builder  $query
     * @param  array<int,string>  $colunas
     */
    public static function ordenarPorRelevancia($query, ?string $busca, array $colunas, string $colunaDocumento = 'documento'): void
    {
        $termo = trim((string) $busca);
        $colunas = self::colunasValidas($colunas);

        if ($termo === '' || $colunas === []) {
            return;
        }

        $digitos = self::digitos($busca);
        $escapado = self::escaparLike($termo);

        $casos = [];
        $bind = [];

        // 0 documento exato · 1 nome exato · 2 começa com · 3 contém a frase · 4 o resto.
        if (strlen($digitos) >= self::MIN_DIGITOS) {
            $casos[] = "WHEN {$colunaDocumento} = ? THEN 0";
            $bind[] = $digitos;
        }

        foreach ([['', 1], ['%', 2]] as [$sufixo, $peso]) {
            foreach ($colunas as $coluna) {
                $casos[] = "WHEN unaccent({$coluna}) ILIKE unaccent(?) THEN {$peso}";
                $bind[] = $escapado.$sufixo;
            }
        }

        foreach ($colunas as $coluna) {
            $casos[] = "WHEN unaccent({$coluna}) ILIKE unaccent(?) THEN 3";
            $bind[] = '%'.$escapado.'%';
        }

        $query->orderByRaw('CASE '.implode(' ', $casos).' ELSE 4 END', $bind);
    }

    /**
     * Busca completa de uma LISTA (/app/clientes, /app/participantes): exata, aproximada se a
     * exata não achar ninguém, e ordem por relevância à frente da ordem escolhida na tela.
     *
     * Chamar DEPOIS dos demais filtros — a decisão de cair na aproximada olha o resultado já
     * filtrado — e ANTES da ordenação de negócio, que vira desempate.
     *
     * @template TQuery of \Illuminate\Database\Eloquent\Builder<*>|\Illuminate\Database\Query\Builder
     *
     * @param  TQuery  $query
     * @param  array<int,string>  $colunas
     * @return TQuery a query a seguir usando (a aproximada é outro objeto)
     */
    public static function filtrarLista($query, ?string $busca, array $colunas, string $colunaDocumento = 'documento')
    {
        if (self::termos($busca) === []) {
            return $query;
        }

        $semBusca = clone $query;
        self::aplicar($query, $busca, $colunas, $colunaDocumento);

        if (self::podeAproximar($busca) && ! (clone $query)->exists()) {
            self::aplicarAproximada($semBusca, $busca, $colunas);
            self::ordenarPorAproximacao($semBusca, $busca, $colunas);

            return $semBusca;
        }

        self::ordenarPorRelevancia($query, $busca, $colunas, $colunaDocumento);

        return $query;
    }

    /** `_` e `%` digitados são literais, não curinga. */
    private static function escaparLike(string $valor): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $valor);
    }

    private static function eAproximavel(string $termo): bool
    {
        return mb_strlen($termo) >= self::MIN_APROXIMADA
            && preg_match('/\p{L}/u', $termo) === 1;
    }

    /** `word_similarity` só existe com pg_trgm — sem a extensão, fica só a busca exata. */
    public static function trigramaDisponivel(): bool
    {
        if (self::$trigrama !== null) {
            return self::$trigrama;
        }

        try {
            self::$trigrama = DB::selectOne("SELECT 1 FROM pg_extension WHERE extname = 'pg_trgm'") !== null;
        } catch (\Throwable) {
            self::$trigrama = false;
        }

        return self::$trigrama;
    }

    /**
     * Nome de coluna entra em SQL cru: só identificador simples passa.
     *
     * @param  array<int,mixed>  $colunas
     * @return array<int,string>
     */
    private static function colunasValidas(array $colunas): array
    {
        return array_values(array_filter(
            $colunas,
            fn ($c) => is_string($c) && preg_match('/^[a-z_][a-z0-9_]*$/', $c) === 1
        ));
    }
}
