<?php

namespace App\Support;

use App\Support\Publico\ConsultaPretendida;

/**
 * Campo único da tela inicial (entrega 2 da navegação, 10/12/2026): reconhece pelo formato o que
 * foi digitado e devolve a entrada de Consultas já preenchida. Nunca devolve erro: o que não se
 * reconhece abre Consultas com o texto no campo de busca, e a tela de lá valida.
 *
 * - CPF ou CNPJ válido (inclusive CNPJ alfanumérico) → `?documento=`
 * - placa (antiga ou Mercosul) → `?entrada=placa&placa=`; a trava da placa (FonteSensivel)
 *   continua na tela de Consultas, que mostra o chip trancado para quem não tem a fonte
 * - matrícula (prefixo "matrícula"/"mat."/"CNM", CNM de 16 dígitos ou número curto) → `?matricula=`
 * - qualquer outra coisa → `?busca=`
 */
final class BuscaInicio
{
    private const ENTRADA = '/app/consultas';

    /** Número solto até 8 dígitos (com ou sem pontos) lê como matrícula; 11 e 14 são documento. */
    private const MATRICULA_CURTA = '/^\d{1,3}(?:\.?\d{3}){0,2}$/';

    private const PLACA = '/^[A-Z]{3}\d[A-Z0-9]\d{2}$/';

    public static function destino(?string $termo): string
    {
        $termo = trim(mb_substr((string) $termo, 0, 120));
        if ($termo === '') {
            return self::ENTRADA;
        }

        $documento = Documento::normalizar($termo);
        if (preg_match('/^[\d.\-\/\sA-Za-z]+$/', $termo) && ConsultaPretendida::documentoAceito($documento)
            && strlen(preg_replace('/[^A-Za-z0-9]/', '', $termo) ?? '') === strlen($documento)) {
            return ConsultaPretendida::destinoPara($documento);
        }

        $placa = strtoupper(preg_replace('/[\s\-]/', '', $termo) ?? '');
        if (preg_match(self::PLACA, $placa)) {
            return self::ENTRADA.'?'.http_build_query(['entrada' => 'placa', 'placa' => $placa]);
        }

        if (ConsultaPretendida::pareceMatricula($termo) || preg_match(self::MATRICULA_CURTA, $termo)) {
            $matricula = ConsultaPretendida::normalizarMatricula($termo);
            if ($matricula !== null) {
                return ConsultaPretendida::destinoParaMatricula($matricula);
            }
        }

        return self::ENTRADA.'?'.http_build_query(['busca' => $termo]);
    }
}
