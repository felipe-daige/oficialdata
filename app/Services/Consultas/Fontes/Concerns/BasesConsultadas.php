<?php

namespace App\Services\Consultas\Fontes\Concerns;

/**
 * Certidão CONSOLIDADA: a origem devolve uma lista de BASES CONSULTADAS, não de apontamentos.
 * Cada item diz qual cadastro foi verificado e o que ele respondeu.
 *
 * Formato usado por `cgu/cnc-tipo1`, `cgu/cnc-tipo2` (campo `situacao`) e `tcu/consolidada-pj`
 * (campo `resultado_consulta`). Confundir isso com fonte de LISTA é o bug que fez o
 * `certidao_tcu` marcar como "Positiva" todo CNPJ consultado: as 4 bases limpas viravam
 * "4 registros" (achado em 2026-07-29, `docs/provedores/infosimples/README.md` §5.9).
 *
 * ## Classificação em TRÊS estados, com assimetria deliberada
 *
 * Só o que é reconhecidamente limpo conta como limpo. Texto que não bate com nenhum padrão
 * conhecido NÃO vira apontamento — vira `nao_classificada`, porque uma base que respondeu
 * "Indisponível" ou "Em manutenção" acusaria um alvo inocente. O pior caso passa a ser "não
 * conclui" em vez de "acusa quem está limpo", e nunca é "certifica sancionado como limpo".
 *
 * As bases não classificadas são preservadas no bloco para que a grafia real apareça em produção
 * sem custar chamada paga de descoberta.
 */
trait BasesConsultadas
{
    /** Único texto de "sem apontamento" observado (CGU e TCU). Ampliar SÓ com evidência real. */
    private const BASE_LIMPA = 'nada consta';

    /** Texto de apontamento. "consta" sozinho, já descartado o "nada consta" acima. */
    private const BASE_APONTAMENTO = 'consta';

    /** Teto de bases no bloco persistido — a origem devolve 2 a 5; é só guarda-corpo. */
    private const MAX_BASES = 20;

    /**
     * Separa as bases em limpas / com apontamento / não classificadas.
     *
     * @param  array<int,mixed>  $itens  a lista crua da origem
     * @param  string  $campoSituacao  `situacao` (CGU) ou `resultado_consulta` (TCU)
     * @param  list<string>  $campos  chaves a preservar de cada base
     * @return array{bases: list<array<string,mixed>>, apontamentos: list<string>, nao_classificadas: list<string>}
     */
    private function classificarBases(array $itens, string $campoSituacao, array $campos): array
    {
        $bases = [];
        $apontamentos = [];
        $naoClassificadas = [];

        foreach (array_filter($itens, 'is_array') as $item) {
            $base = array_filter(
                array_intersect_key($item, array_flip($campos)),
                fn ($valor) => $valor !== null && $valor !== '' && $valor !== [],
            );

            if ($base === []) {
                continue;
            }

            $bases[] = $base;
            $rotulo = $this->rotuloBase($base);

            match ($this->estadoDaBase($item[$campoSituacao] ?? null)) {
                'apontamento' => $apontamentos[] = $rotulo,
                'indefinido' => $naoClassificadas[] = $rotulo,
                default => null,
            };
        }

        return [
            'bases' => array_slice($bases, 0, self::MAX_BASES),
            'apontamentos' => $apontamentos,
            'nao_classificadas' => $naoClassificadas,
        ];
    }

    /** @return 'limpa'|'apontamento'|'indefinido' */
    private function estadoDaBase(mixed $situacao): string
    {
        if (! is_string($situacao) || trim($situacao) === '') {
            return 'indefinido';
        }

        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $situacao);
        $texto = mb_strtolower(trim($ascii !== false ? $ascii : $situacao));

        return match (true) {
            str_contains($texto, self::BASE_LIMPA) => 'limpa',
            str_contains($texto, self::BASE_APONTAMENTO) => 'apontamento',
            default => 'indefinido',
        };
    }

    /**
     * Veredito da certidão consolidada.
     *
     * A CERTIDÃO é a autoridade: quando a origem confirma que emitiu a negativa, uma base com
     * texto estranho não derruba o documento. O INDETERMINADO fica para quando não há emissão
     * confirmada — aí não há nada que sustente afirmar "Negativa".
     *
     * @param  bool|null  $conseguiuEmitir  null = a fonte não informa (não presumir emissão)
     */
    private function statusConsolidado(array $classificacao, ?bool $conseguiuEmitir): string
    {
        if ($classificacao['apontamentos'] !== []) {
            return 'Positiva';
        }

        if ($conseguiuEmitir === true) {
            return 'Negativa';
        }

        if ($conseguiuEmitir === false) {
            return 'INDETERMINADO';
        }

        // Fonte sem o campo de emissão (TCU): decide pelas bases. Alguma ilegível → não conclui.
        return $classificacao['nao_classificadas'] === [] && $classificacao['bases'] !== []
            ? 'Negativa'
            : 'INDETERMINADO';
    }

    /** Nome legível da base, para o usuário saber QUAL cadastro acusou. */
    private function rotuloBase(array $base): string
    {
        foreach (['nome', 'descricao', 'emissor'] as $campo) {
            $valor = trim((string) ($base[$campo] ?? ''));
            if ($valor !== '') {
                return $valor;
            }
        }

        return 'Base não identificada';
    }
}
