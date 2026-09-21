<?php

namespace App\Services\Consultas\Tjrs;

/**
 * O `<select id="estadoCivil">` de `www.tjrs.jus.br/proc/alvara/` fala por CÓDIGO, não por palavra.
 *
 * 🔴 O estado civil vai IMPRESSO na certidão ("FELIPE …, Brasileiro, Solteiro, RG …"), então
 * chutar um default seria escrever uma afirmação falsa num documento oficial. Quando o cadastro não
 * tem o dado, o campo não é enviado: o tribunal emite assim mesmo (medido em 2026-09-21) e o
 * documento sai com a lacuna em branco — que é honesto, e diferente de dizer "Solteiro".
 */
final class EstadoCivilTjrs
{
    /** Opções exatas do formulário, medidas em 2026-09-21. */
    private const CODIGOS = [
        'SOLTEIRO' => '1',
        'CASADO' => '2',
        'VIUVO' => '3',
        'SEPARADO' => '4',
        'DIVORCIADO' => '5',
        'OUTROS' => '6',
        'DESQUITADO' => '7',
        'UNIAO ESTAVEL' => '8',
        'COMPANHEIRO' => '9',
        'SEP CONSENSUALMENTE' => '10',
        'SEPARADO CONSENSUALMENTE' => '10',
        'SEP JUDICIALMENTE' => '11',
        'SEPARADO JUDICIALMENTE' => '11',
    ];

    /** O código do formulário, ou `''` quando não dá para afirmar (o campo então não é enviado). */
    public static function codigo(string $texto): string
    {
        $normalizado = self::normalizar($texto);

        if ($normalizado === '') {
            return '';
        }

        // O feminino do cadastro ("Solteira", "Casada", "Divorciada") é o mesmo estado civil.
        foreach ([$normalizado, preg_replace('/A$/', 'O', $normalizado)] as $tentativa) {
            if (isset(self::CODIGOS[$tentativa])) {
                return self::CODIGOS[$tentativa];
            }
        }

        return '';
    }

    private static function normalizar(string $texto): string
    {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', trim($texto));

        return strtoupper((string) preg_replace('/\s+/', ' ', $ascii === false ? trim($texto) : $ascii));
    }
}
