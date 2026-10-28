<?php

namespace App\Services\Pgfn;

use App\Services\Rfb\NomeCanonico;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Support\Cpf;
use Illuminate\Support\Facades\DB;

/**
 * Busca na base local da dívida ativa da União (view `pgfn_inscricoes`, banco `rfb`).
 *
 * - **CNPJ**: chave exata — a PGFN publica o CNPJ inteiro.
 * - **CPF**: vem mascarado na origem (6 dígitos do meio), então casa por **máscara + nome
 *   canônico**. Sem nome não consulta (`nome_obrigatorio`). Medido em 2026-09-25 no arquivo
 *   inteiro: só pela máscara, 97,2% das máscaras têm mais de um nome; com o nome, o empate é da
 *   ordem de dezenas em 6,8 mi pessoas.
 * - **Empate** (mesma máscara + mesmo nome em UFs diferentes = homônimo provável): a UF do alvo
 *   desempata; sem ela, `ambiguo` — nunca "consta".
 *
 * Retrato TRIMESTRAL: serve para achar dívida, não para provar regularidade (quem prova é a CND).
 */
class DevedoresPgfn
{
    public function __construct(private readonly SincronizacaoDevedoresPgfn $sincronizacao) {}

    public function disponivel(): bool
    {
        $forcado = config('pgfn.disponivel_forcado');

        if ($forcado !== null) {
            return (bool) $forcado;
        }

        // 🔴 Tabela publicada E com linha. O snapshot é `unlogged` e crash do Postgres o trunca sem
        // apagar o registro da carga nem a view: em 2026-10-24 isso aconteceu, e a fonte passaria a
        // dizer "não consta na dívida ativa" sobre base vazia — e cobrar pelo nada consta. Ver o
        // docblock de `App\Services\Rfb\ParticipacaoSocietaria::disponivel()`.
        try {
            return $this->sincronizacao->tabelaPublicada() !== null
                && (bool) (DB::connection('rfb')
                    ->selectOne('select exists(select 1 from pgfn_inscricoes) as tem')
                    ->tem ?? false);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array{status:string, posicao?:?string, trimestre?:?string, inscricoes?:list<array<string,mixed>>, ufs?:list<string>}
     */
    public function buscar(string $documento, ?string $nome = null, ?string $uf = null): array
    {
        $digitos = preg_replace('/\D/', '', $documento);
        $nome = NomeCanonico::normalizar((string) $nome);
        $uf = strtoupper(trim((string) $uf));

        if (strlen((string) $digitos) === 14) {
            $chave = $digitos;
            $pf = false;
        } elseif (strlen((string) $digitos) === 11 && Cpf::valido($digitos)) {
            if ($nome === '') {
                return ['status' => 'nome_obrigatorio'];
            }

            $chave = ParticipacaoSocietaria::mascara($digitos);
            $pf = true;
        } else {
            return ['status' => 'documento_invalido'];
        }

        if (! $this->disponivel()) {
            return ['status' => 'base_indisponivel'];
        }

        $trimestre = $this->sincronizacao->publicado();

        $base = ['trimestre' => $trimestre, 'posicao' => self::posicao($trimestre)];
        $casamento = ['casamento' => $pf ? 'exato' : 'documento'];

        $query = DB::connection('rfb')->table('pgfn_inscricoes')->where('doc', $chave);

        if ($pf) {
            $nomeOrigem = $this->resolverNome($chave, $nome);

            if ($nomeOrigem === null) {
                return ['status' => 'nada_consta'] + $base;
            }

            if (is_array($nomeOrigem)) {
                return ['status' => 'ambiguo', 'ufs' => [], 'nomes' => $nomeOrigem] + $base;
            }

            $casamento = ['casamento' => $nomeOrigem === $nome ? 'exato' : 'aproximado', 'nome_origem' => $nomeOrigem];
            $query->where('nome', $nomeOrigem);
        }

        $linhas = $query->orderBy('sistema')->orderBy('inscricao')->get()->map(fn ($l) => [
            'sistema' => trim((string) $l->sistema),
            'tipo_devedor' => $l->tipo_devedor,
            'nome' => $l->nome,
            'uf' => $l->uf !== null ? trim((string) $l->uf) : null,
            'unidade' => $l->unidade,
            'inscricao' => $l->inscricao,
            'tipo_situacao' => $l->tipo_situacao,
            'situacao' => $l->situacao,
            'receita' => $l->receita,
            'data_inscricao' => $l->data_inscricao,
            'ajuizado' => $l->ajuizado === null ? null : $l->ajuizado === 'S',
            'valor' => $l->valor === null ? null : (float) $l->valor,
        ]);

        if ($linhas->isEmpty()) {
            return ['status' => 'nada_consta'] + $base;
        }

        $ufs = $linhas->pluck('uf')->filter()->unique()->sort()->values()->all();

        if ($pf && count($ufs) > 1) {
            if ($uf !== '' && in_array($uf, $ufs, true)) {
                $linhas = $linhas->where('uf', $uf)->values();
            } else {
                return ['status' => 'ambiguo', 'ufs' => $ufs] + $base;
            }
        }

        return ['status' => 'encontrado', 'ufs' => $ufs, 'inscricoes' => $linhas->all()] + $casamento + $base;
    }

    /**
     * Qual nome da ORIGEM corresponde ao nome do cadastro, dentro da máscara do CPF.
     *
     * Exato primeiro. Senão, aproximado — porque o cadastro do cliente erra o nome e o casamento
     * exato vira falso "nada consta" (medido em 2026-09-25: "Werley Santos Maia" para o CPF de
     * WESLEY DOS SANTOS MAIA; "José Antonio" para JOSE ANTONIO FAGUNDES). A aproximação só vale com
     * **um único** candidato compatível entre os nomes daquela máscara (~7 a 25 pessoas), e nunca
     * com nome de uma palavra só.
     *
     * @return string|list<string>|null nome da origem · candidatos empatados · nenhum
     */
    private function resolverNome(string $mascara, string $nome): string|array|null
    {
        $candidatos = DB::connection('rfb')->table('pgfn_inscricoes')
            ->where('doc', $mascara)->distinct()->pluck('nome')->all();

        if (in_array($nome, $candidatos, true)) {
            return $nome;
        }

        $tokens = self::tokens($nome);

        if (count($tokens) < 2) {
            return null;
        }

        $compativeis = array_values(array_filter($candidatos, fn ($c) => self::compativel($tokens, self::tokens((string) $c))));

        return match (count($compativeis)) {
            0 => null,
            1 => $compativeis[0],
            default => $compativeis,
        };
    }

    /**
     * Todo token do cadastro tem par na origem (igual, ou a 1 letra de distância em palavra de 4+
     * letras), e o PRIMEIRO nome casa com o primeiro nome. A origem pode ter tokens a mais ("DOS",
     * o sobrenome que o cadastro omitiu); o cadastro não pode ter token que a origem não tenha.
     *
     * @param  list<string>  $cadastro
     * @param  list<string>  $origem
     */
    private static function compativel(array $cadastro, array $origem): bool
    {
        if ($origem === [] || ! self::parecido($cadastro[0], $origem[0])) {
            return false;
        }

        foreach ($cadastro as $token) {
            $achou = false;

            foreach ($origem as $outro) {
                if (self::parecido($token, $outro)) {
                    $achou = true;
                    break;
                }
            }

            if (! $achou) {
                return false;
            }
        }

        return true;
    }

    private static function parecido(string $a, string $b): bool
    {
        return $a === $b || (min(strlen($a), strlen($b)) >= 4 && levenshtein($a, $b) <= 1);
    }

    /** @return list<string> tokens do nome canônico, sem partículas (DE, DA, DOS...) */
    private static function tokens(string $nome): array
    {
        $particulas = ['DE', 'DA', 'DO', 'DAS', 'DOS', 'E'];

        return array_values(array_filter(
            explode(' ', NomeCanonico::normalizar($nome)),
            fn ($t) => $t !== '' && ! in_array($t, $particulas, true),
        ));
    }

    /** `2026_trimestre_02` → `06/2026` (mês de fechamento do trimestre). */
    public static function posicao(?string $trimestre): ?string
    {
        if ($trimestre === null || ! preg_match('/^(\d{4})_trimestre_0([1-4])$/', $trimestre, $m)) {
            return null;
        }

        return sprintf('%02d/%s', (int) $m[2] * 3, $m[1]);
    }
}
