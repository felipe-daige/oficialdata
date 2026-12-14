<?php

namespace App\Services\Consultas\SefazTo;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * SEFAZ-TO: certidão negativa em PDF oficial (com.cnd.arecrpcnd), medida em 10/12/2026 no CNPJ da casa.
 * Só a negativa do próprio alvo vira dado; qualquer outro texto devolve null (retry sem veredito).
 *
 * O número fica entre "Número da Certidão" e "Validador" em qualquer ordem de extração; a origem grafa
 * "NÁO CONSTA" e o histórico cobre a dívida ativa estadual. Validade: 30 dias da emissão (texto da certidão).
 */
class CertidaoToDocumento
{
    private const MESES = ['janeiro', 'fevereiro', 'marco', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    public static function deTexto(string $texto, string $documento): ?array
    {
        $t = preg_replace('/\s+/u', ' ', Str::ascii($texto)) ?? '';
        $pessoa = strlen($documento) === 14 ? 'JURIDICA' : 'FISICA';
        if (! preg_match('/^(\d{11}|\d{14})$/', $documento)
            || ! preg_match('/CERTIDAO NEGATIVA DE DEBITO - PESSOA '.$pessoa.'/i', $t)
            || ! preg_match('/NAO CONSTA DEBITO/i', $t)
            || preg_match('/CERTIDAO POSITIVA/i', $t)
            || ! preg_match('/Numero da Certidao(.{0,400}?)Validador/i', $t, $bloco)
            || ! preg_match('/\b(\d{6,10})\b/', $bloco[1], $numero)
            || ! preg_match('/\b(\d{24,40})\b/', $t, $validador)
            || ! preg_match('/\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}|\d{3}\.\d{3}\.\d{3}-\d{2}/', $t, $doc)
            || preg_replace('/\D/', '', $doc[0]) !== $documento
            || ! preg_match('/trinta dias contado da data da sua emissao/i', $t)
            || ! preg_match('/Data Emissao:\s*[A-Za-z-]+,\s*(\d{1,2}) de ([A-Za-z]+) de (\d{4}) - (\d{2})h (\d{2})m (\d{2})s/i', $t, $e)) {
            return null;
        }
        $mes = array_search(strtolower($e[2]), self::MESES, true);
        if ($mes === false) {
            return null;
        }
        $original = sprintf('%02d/%02d/%04d %s:%s:%s', (int) $e[1], $mes + 1, (int) $e[3], $e[4], $e[5], $e[6]);
        try {
            $emissao = Carbon::createFromFormat('!d/m/Y H:i:s', $original, 'America/Araguaina');
            if ($emissao->format('d/m/Y H:i:s') !== $original) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return [
            'documento' => $documento, 'situacao' => 'NEGATIVA',
            'certidao_codigo' => $numero[1], 'codigo_validador' => $validador[1],
            'data_emissao' => $emissao->toDateString(), 'data_validade' => $emissao->copy()->addDays(30)->toDateString(),
            'data_emissao_origem_original' => $original, 'prazo_validade_dias' => 30, 'validade_calculada' => true,
            'escopo' => 'debitos_inscritos_em_divida_ativa_estadual',
            'observacao_origem' => 'PDF oficial da SEFAZ-TO, preservado. A certidão vale trinta dias da emissão e confere débitos inscritos em dívida ativa estadual.',
        ];
    }
}
