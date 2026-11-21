<?php

namespace App\Support\Consultas;

/**
 * Consulta em que o alvo do lote NÃO é o assunto: quem pede informa um telefone, uma placa, um
 * e-mail ou um nome, e a resposta fala de OUTRA pessoa. A lista é a de
 * `dados_receita.alvo_nao_e_assunto`, a mesma que faz o motor dispensar a consulta cadastral.
 *
 * Serve a duas leituras: o relatório abre pelo TERMO pesquisado (e não por quem pediu), e o bloco
 * cadastral do solicitante — gravado em lotes anteriores à dispensa de 06/11/2026 — não aparece.
 */
final class BuscaReversa
{
    /** chave da fonte → [campo do `_alvo_contexto`, rótulo da busca] */
    private const ARGUMENTOS = [
        'confirmacao_veicular' => ['placa', 'PLACA'],
        'titular_telefone' => ['telefone', 'TELEFONE'],
        'titular_email' => ['email', 'E-MAIL'],
        'busca_cpf_por_nome' => ['nome_busca', 'NOME'],
    ];

    /** Toda fonte comprada é endereçada por argumento, nunca pelo cadastro do alvo. */
    public static function semAssuntoCadastral(?array $fontes): bool
    {
        $fontes = array_values(array_filter(array_map('strval', (array) $fontes)));

        return $fontes !== [] && array_diff($fontes, (array) config('dados_receita.alvo_nao_e_assunto', [])) === [];
    }

    /**
     * O que foi pesquisado, quando o lote inteiro é uma busca por telefone, placa, e-mail ou nome.
     *
     * @return array{tipo: string, termo: string, achado: ?string}|null
     */
    public static function de(?array $fontes, array $dados): ?array
    {
        $fontes = array_values(array_filter(array_map('strval', (array) $fontes)));
        if ($fontes === [] || array_diff($fontes, array_keys(self::ARGUMENTOS)) !== []) {
            return null;
        }

        $tipos = [];
        $termos = [];
        $achados = [];
        foreach ($fontes as $chave) {
            [$campo, $rotulo] = self::ARGUMENTOS[$chave];
            $resposta = is_array($dados[$chave] ?? null) ? $dados[$chave] : [];
            $termo = trim((string) ($dados['_alvo_contexto'][$campo] ?? $resposta[$campo] ?? ''));
            if ($termo === '') {
                continue;
            }
            $tipos[] = $rotulo;
            $termos[] = match ($campo) {
                'telefone' => self::telefone($termo),
                'email' => mb_strtolower($termo),
                default => mb_strtoupper($termo),
            };
            $achados[] = self::achado($chave, $resposta);
        }
        if ($termos === []) {
            return null;
        }

        return [
            'tipo' => implode(' E ', array_unique($tipos)),
            'termo' => implode(' · ', array_unique($termos)),
            'achado' => implode(' · ', array_filter(array_unique($achados))) ?: null,
        ];
    }

    /** Quem a busca revelou, em uma linha; nulo quando não achou ninguém. */
    private static function achado(string $chave, array $resposta): ?string
    {
        if (! empty($resposta['nada_consta'])) {
            return null;
        }

        return match ($chave) {
            'titular_telefone' => filled($resposta['titular_nome'] ?? null) ? (string) $resposta['titular_nome'] : null,
            'confirmacao_veicular' => filled($resposta['proprietario_nome'] ?? null) ? (string) $resposta['proprietario_nome'] : null,
            'busca_cpf_por_nome' => ($n = count((array) ($resposta['candidatos'] ?? []))) > 0
                ? $n.' '.($n === 1 ? 'CPF encontrado' : 'CPFs encontrados') : null,
            default => null,
        };
    }

    private static function telefone(string $bruto): string
    {
        $digitos = preg_replace('/\D/', '', $bruto);

        return match (strlen($digitos)) {
            11 => sprintf('(%s) %s-%s', substr($digitos, 0, 2), substr($digitos, 2, 5), substr($digitos, 7)),
            10 => sprintf('(%s) %s-%s', substr($digitos, 0, 2), substr($digitos, 2, 4), substr($digitos, 6)),
            default => $bruto,
        };
    }
}
