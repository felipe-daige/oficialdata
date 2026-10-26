<?php

namespace App\Support\Monitoramento;

use App\Services\Monitoramento\PolosProcesso;
use App\Support\NomeParte;

/**
 * Os dois lados do processo no cabeçalho da ficha: uma coluna por polo, com o papel escrito
 * ("Embargante", não "embargte" nem um "×" solto), a parte principal, quantas mais estão daquele
 * lado e os advogados do lado com a OAB separada.
 *
 * A parte que está no cadastro do usuário vai na frente do seu lado: é o cliente dele.
 * O resto (todas as partes, MP, perito) continua no bloco Partes da lateral.
 *
 * Só exibição; a leitura dos polos é do {@see PolosProcesso}.
 */
final class PolosDoCabecalho
{
    private const MAX_ADVOGADOS = 2;

    /**
     * @param  list<array{papel:string,nome:string,advogados:list<string>,polo:?string,url?:?string}>  $partes
     * @return array{colunas: list<array{polo:string,rotulo:string,nome:string,url:?string,papel:string,outros:int,advogados:list<array{nome:string,inscricao:?string}>,advogados_extra:int}>, sem_polo: int}
     */
    public static function de(array $partes): array
    {
        $colunas = [];

        foreach (['ativo', 'passivo'] as $polo) {
            $doLado = array_values(array_filter($partes, fn (array $p) => ($p['polo'] ?? null) === $polo));
            if ($doLado === []) {
                continue;
            }

            $principal = $doLado[0];
            foreach ($doLado as $parte) {
                if (! empty($parte['url'])) {
                    $principal = $parte;
                    break;
                }
            }

            [$nome, $papelDoNome] = self::papelNoNome($principal['nome']);
            $rotulo = PolosProcesso::papelLegivel($principal['papel']);
            // O PJe só diz o polo; quando o papel vem no nome ("BUNGE S/A (EMBARGANTE)"), vale ele.
            if ($rotulo === null || str_starts_with($rotulo, 'polo ')) {
                $rotulo = $papelDoNome ?? $rotulo ?? 'polo '.$polo;
            }

            $advogados = [];
            foreach ($doLado as $parte) {
                foreach ($parte['advogados'] ?? [] as $bruto) {
                    $advogado = TextoProcessual::advogado($bruto);
                    $chave = NomeParte::normalizar($advogado['nome']);
                    if ($chave !== '' && ! isset($advogados[$chave])) {
                        $advogados[$chave] = $advogado;
                    }
                }
            }

            $colunas[] = [
                'polo' => $polo,
                'rotulo' => mb_strtoupper(mb_substr($rotulo, 0, 1)).mb_substr($rotulo, 1),
                'nome' => TextoProcessual::nome($nome),
                'url' => $principal['url'] ?? null,
                'papel' => (string) $principal['papel'],
                'outros' => count($doLado) - 1,
                'advogados' => array_slice(array_values($advogados), 0, self::MAX_ADVOGADOS),
                'advogados_extra' => max(0, count($advogados) - self::MAX_ADVOGADOS),
            ];
        }

        return [
            'colunas' => $colunas,
            'sem_polo' => count(array_filter($partes, fn (array $p) => ($p['polo'] ?? null) === null)),
        ];
    }

    /**
     * Papel escrito entre parênteses no fim do nome. Só sai do nome quando é papel do vocabulário:
     * "UNIAO FEDERAL (FAZENDA NACIONAL)" fica inteiro.
     *
     * @return array{0: string, 1: ?string}
     */
    private static function papelNoNome(string $nome): array
    {
        if (preg_match('/^(.*\S)\s*\(([^()]+(?:\([^()]*\))?)\)$/u', trim($nome), $m) === 1) {
            $legivel = PolosProcesso::papelLegivel($m[2]);
            if ($legivel !== null && ! str_starts_with($legivel, 'polo ')) {
                return [$m[1], $legivel];
            }
        }

        return [$nome, null];
    }
}
