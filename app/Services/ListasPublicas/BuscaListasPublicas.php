<?php

namespace App\Services\ListasPublicas;

use Illuminate\Support\Facades\DB;

/**
 * Pesquisa nas listas públicas carregadas no banco `rfb` (views `lista_<lista>`).
 *
 * Por DOCUMENTO: igualdade dos dígitos (só a lista suja publica CPF/CNPJ).
 *
 * Por NOME: as palavras significativas ({@see NomeTokens}) de um lado contidas nas do outro, em
 * qualquer ordem. "Do alvo contidas no registro" pega "NICOLAS MADURO MOROS" na OFAC; "do registro
 * contidas no alvo" pega o nome curto da lista dentro do nome completo do cadastro, e por isso exige
 * ao menos duas palavras no registro (uma palavra só, como "SILVA", não acusa ninguém). Depois corta
 * pelo score mínimo e devolve um resultado por registro (o melhor entre nome e apelidos).
 *
 * Por CPF MASCARADO (PEP): os 6 dígitos do meio não identificam ninguém sozinhos, então só vale
 * junto com o nome.
 */
class BuscaListasPublicas
{
    public function disponivel(string $lista): bool
    {
        return DB::connection('rfb')->selectOne('select to_regclass(?) as r', [$this->view($lista)])->r !== null;
    }

    /** Versão da última carga boa (na PEP, a competência `AAAA-MM`); `null` se o histórico não tem. */
    public function versao(string $lista): ?string
    {
        return DB::connection('rfb')->table('lista_publica_carga')
            ->where('lista', $lista)->whereNotNull('terminada_em')->whereNull('erro')
            ->orderByDesc('id')->value('versao');
    }

    /** @return list<array<string,mixed>> `dados` de cada registro com este documento */
    public function porDocumento(string $lista, string $documento): array
    {
        $digitos = preg_replace('/\D/', '', $documento);

        if ($digitos === '') {
            return [];
        }

        return array_map(
            fn ($r) => json_decode($r->dados, true),
            DB::connection('rfb')->select(
                'select dados::text as dados from "'.$this->view($lista).'" where documento = ? order by id',
                [$digitos],
            ),
        );
    }

    /**
     * @return list<array{score:int, nome_casado:string, dados:array<string,mixed>}> do maior score ao menor
     */
    public function porNome(string $lista, string $nome): array
    {
        $alvo = NomeTokens::de($nome);

        if ($alvo === []) {
            return [];
        }

        $literal = NomeTokens::literal($alvo);
        $linhas = DB::connection('rfb')->select(
            'select origem_id, nome, tokens::text as tokens, dados::text as dados from "'.$this->view($lista).'"
             where tokens @> ?::text[] or (tokens <@ ?::text[] and cardinality(tokens) >= 2)
             limit '.max(1, (int) config('listas_publicas.busca.candidatos', 5000)),
            [$literal, $literal],
        );

        $minimo = (int) config('listas_publicas.busca.score_minimo', 50);
        $melhores = [];

        foreach ($linhas as $l) {
            $score = NomeTokens::score($alvo, $this->tokens($l->tokens));

            if ($score < $minimo) {
                continue;
            }

            if (! isset($melhores[$l->origem_id]) || $melhores[$l->origem_id]['score'] < $score) {
                $melhores[$l->origem_id] = [
                    'score' => $score,
                    'nome_casado' => (string) $l->nome,
                    'dados' => json_decode($l->dados, true),
                ];
            }
        }

        $resultado = array_values($melhores);
        usort($resultado, fn ($a, $b) => $b['score'] <=> $a['score']);

        return $resultado;
    }

    /** Os dígitos 4 a 9 de um CPF inteiro ou mascarado na mesma posição; `null` se não dá para procurar. */
    public function meioDoCpf(string $cpf): ?string
    {
        if (preg_match('/^\*{3}(\d{6})\*{2}$/', str_replace(['.', '-', ' '], '', $cpf), $m) === 1) {
            return $m[1];
        }
        $digitos = (string) preg_replace('/\D/', '', $cpf);

        return strlen($digitos) === 11 ? substr($digitos, 3, 6) : null;
    }

    /**
     * Para lista com CPF mascarado (`***.999.999-**`), onde o motor guarda só os dígitos 4 a 9.
     * `$cpf` é o CPF inteiro ou já mascarado na mesma posição (`***999999**`, como a Receita publica
     * o sócio). Exige os mesmos dígitos E o nome parecido, e tira quem já saiu da carência (dia de São Paulo;
     * sem data, fica). Não junta registros: cada função da pessoa volta separada.
     *
     * @return list<array{score:int, dados:array<string,mixed>}> do maior score ao menor
     */
    public function porCpfMascarado(string $lista, string $cpf, string $nome): array
    {
        $alvo = NomeTokens::de($nome);
        $meio = $this->meioDoCpf($cpf);

        if ($meio === null || $alvo === []) {
            return [];
        }

        $linhas = DB::connection('rfb')->select(
            'select tokens::text as tokens, dados::text as dados from "'.$this->view($lista).'" where documento = ? order by id',
            [$meio],
        );

        $minimo = (int) config('listas_publicas.busca.score_minimo', 50);
        $hoje = now('America/Sao_Paulo')->toDateString();
        $resultado = [];

        foreach ($linhas as $l) {
            $score = NomeTokens::score($alvo, $this->tokens($l->tokens));
            $dados = json_decode($l->dados, true);
            $fimCarencia = $dados['fim_carencia'] ?? null;

            if ($score < $minimo || ($fimCarencia !== null && $fimCarencia < $hoje)) {
                continue;
            }

            $resultado[] = ['score' => $score, 'dados' => $dados];
        }

        usort($resultado, fn ($a, $b) => $b['score'] <=> $a['score']);

        return $resultado;
    }

    /** @return list<string> palavras do `text[]` do Postgres lido como texto (`{A,B}`) */
    private function tokens(string $array): array
    {
        $tokens = array_values(array_filter(explode(',', trim($array, '{}')), fn ($t) => $t !== ''));

        return array_map(fn ($t) => trim($t, '"'), $tokens);
    }

    private function view(string $lista): string
    {
        if (! array_key_exists($lista, SincronizacaoListasPublicas::IMPORTADORES)) {
            throw new \InvalidArgumentException("Lista desconhecida: {$lista}.");
        }

        return 'lista_'.$lista;
    }
}
