<?php

namespace App\Services\Advocacia;

use App\Support\Consultas\CustoFonte;
use App\Support\Consultas\Pergunta;
use App\Support\Documento;
use App\Support\Planos\EscadaPlanos;

/**
 * Resumo de uma pergunta para UM alvo: quais fontes marcadas rodam, quanto consome da cota,
 * o que sai por fora e o que fica de fora (e por quê).
 *
 * `CatalogoPerguntas` decide quais perguntas existem; aqui se decide quais fontes rodam para o
 * alvo. A regra de cota é só `EscadaPlanos::ordinaria()` e o preço é só `precoDe()`.
 */
final class ResumoPergunta
{
    /**
     * @param  list<string>  $marcadas  fontes marcadas pelo usuário (qualquer chave fora da pergunta é ignorada)
     * @param  array<string, mixed>  $alvo  `tipo_pessoa` (PF|PJ), `documento` e os campos de requisito
     * @return array{ordinarias:int, extras:list<array{fonte:string,preco:float}>, preco_extras:float, custo:float, fora:list<array{fonte:string,motivo:string}>, aplicaveis:list<string>}
     */
    public static function de(Pergunta $pergunta, array $marcadas, array $alvo, ?int $userId): array
    {
        $catalogo = app(CatalogoFontesAvulsas::class);
        $tipo = self::tipoDoAlvo($alvo);
        $alvo['tipo_pessoa'] = $tipo;
        $marcadas = array_values(array_unique($marcadas));
        $validas = array_values(array_intersect($marcadas, $pergunta->fontes));
        $bloqueadas = $catalogo->fontesComVendaBloqueada($validas, $alvo);
        $semPreco = $catalogo->fontesSemPrecoPara($validas, $alvo);

        $aplicaveis = [];
        $fora = [];
        foreach ($marcadas as $chave) {
            if (! in_array($chave, $pergunta->fontes, true)) {
                $fora[] = ['fonte' => $chave, 'motivo' => 'Não pertence a esta pergunta.'];

                continue;
            }
            $motivo = self::motivoDeFora($catalogo, $chave, $tipo, $alvo, $bloqueadas, $semPreco);
            if ($motivo !== null) {
                $fora[] = ['fonte' => $chave, 'motivo' => $motivo];

                continue;
            }
            $aplicaveis[] = $chave;
        }

        $ordinarias = 0;
        $extras = [];
        $custo = 0.0;
        foreach ($aplicaveis as $chave) {
            if (EscadaPlanos::ordinaria($chave)) {
                $ordinarias = 1;

                continue;
            }
            $extras[] = ['fonte' => $chave, 'preco' => (float) $catalogo->precoDe($chave, $alvo, $userId)];
            $custo += (float) (CustoFonte::de($chave) ?? 0.0);
        }

        return [
            'ordinarias' => $ordinarias,
            'extras' => $extras,
            'preco_extras' => round(array_sum(array_column($extras, 'preco')), 2),
            'custo' => round($custo, 2),
            'fora' => $fora,
            'aplicaveis' => $aplicaveis,
        ];
    }

    /** PF, PJ ou '' quando não dá para saber — e '' nunca serve a ninguém. */
    private static function tipoDoAlvo(array $alvo): string
    {
        $tipo = strtoupper((string) ($alvo['tipo_pessoa'] ?? ''));
        if ($tipo === 'PF' || $tipo === 'PJ') {
            return $tipo;
        }
        $doc = (string) ($alvo['documento'] ?? '');

        return Documento::ehCnpj($doc) ? 'PJ' : (Documento::ehCpf($doc) ? 'PF' : '');
    }

    private static function motivoDeFora(CatalogoFontesAvulsas $catalogo, string $chave, string $tipo, array $alvo, array $bloqueadas, array $semPreco): ?string
    {
        if ($tipo === '') {
            return 'Tipo do alvo (CPF ou CNPJ) desconhecido.';
        }
        if (! $catalogo->aceitaTipo($chave, $tipo)) {
            return $tipo === 'PF' ? 'Não atende CPF.' : 'Não atende CNPJ.';
        }
        if (CatalogoFontesAvulsas::emManutencao($chave) || in_array($chave, (array) config('consultas.fontes_pausadas', []), true)) {
            return 'Em manutenção.';
        }
        if (isset($bloqueadas[$chave])) {
            return 'Venda bloqueada: '.$bloqueadas[$chave];
        }
        if (isset($semPreco[$chave])) {
            return 'Sem preço para este alvo: '.$semPreco[$chave];
        }

        $exigidos = $catalogo->requisitosAlvoDe($chave);
        if ($tipo === 'PF') {
            $exigidos = array_merge($exigidos, $catalogo->requisitosPfDe($chave));
        }
        $rotulos = (array) config('advocacia.rotulos_campos', []);
        $faltam = [];
        foreach (array_unique($exigidos) as $campo) {
            if (blank($alvo[$campo] ?? null)) {
                $faltam[] = $rotulos[$campo] ?? $campo;
            }
        }

        return $faltam === [] ? null : 'Falta informar: '.implode(', ', $faltam).'.';
    }
}
