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
 */
class BuscaListasPublicas
{
    public function disponivel(string $lista): bool
    {
        return DB::connection('rfb')->selectOne('select to_regclass(?) as r', [$this->view($lista)])->r !== null;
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
            $tokens = array_values(array_filter(explode(',', trim((string) $l->tokens, '{}')), fn ($t) => $t !== ''));
            $score = NomeTokens::score($alvo, array_map(fn ($t) => trim($t, '"'), $tokens));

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

    private function view(string $lista): string
    {
        if (! array_key_exists($lista, SincronizacaoListasPublicas::IMPORTADORES)) {
            throw new \InvalidArgumentException("Lista desconhecida: {$lista}.");
        }

        return 'lista_'.$lista;
    }
}
