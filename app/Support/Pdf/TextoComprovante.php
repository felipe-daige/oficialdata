<?php

namespace App\Support\Pdf;

use App\Support\Documento;
use App\Support\Reports\ValorMonetarioPdf;
use Illuminate\Support\Str;

final class TextoComprovante
{
    public static function nome(string $nome): string
    {
        $nome = trim($nome);
        if ($nome !== mb_strtoupper($nome)) {
            return $nome;
        }

        return preg_replace_callback('/[\pL.]+/u', static function ($m) {
            $palavra = $m[0];

            return match (rtrim($palavra, '.')) {
                'S.A', 'SA', 'LTDA', 'EIRELI', 'ME', 'EPP', 'MEI', 'SPE' => $palavra,
                'DE', 'DA', 'DAS', 'DO', 'DOS', 'E' => mb_strtolower($palavra),
                default => mb_convert_case($palavra, MB_CASE_TITLE, 'UTF-8'),
            };
        }, $nome);
    }

    /** Data de um fato civil. Diferentemente dos instantes de consulta, não muda de fuso. */
    public static function data(mixed $valor): ?string
    {
        $texto = trim((string) $valor);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $texto, $m)) {
            [$ano, $mes, $dia] = [$m[1], $m[2], $m[3]];
        } elseif (preg_match('/^(\d{2})[\/.-](\d{2})[\/.-](\d{4})/', $texto, $m)) {
            [$ano, $mes, $dia] = [$m[3], $m[2], $m[1]];
        } else {
            return null;
        }

        return checkdate((int) $mes, (int) $dia, (int) $ano) ? "$dia/$mes/$ano" : null;
    }

    public static function ordemData(mixed $valor): string
    {
        return implode('', array_reverse(explode('/', self::data($valor) ?? '')));
    }

    public static function reais(mixed $valor): ?string
    {
        if (blank($valor)) {
            return null;
        }
        if (preg_match('/^(?:R\$\s*)?-\s*(?:R\$\s*)?([\d.,]+)$/uD', trim((string) $valor), $m)) {
            $positivo = ValorMonetarioPdf::formatar($m[1]);
            if (str_starts_with($positivo, 'R$ ')) {
                return 'R$ -'.substr($positivo, 3);
            }
        }

        return ValorMonetarioPdf::formatar($valor);
    }

    public static function centavos(mixed $valor): ?int
    {
        $texto = self::reais($valor);
        if (! $texto || ! preg_match('/^R\$ (-?[\d.]+),(\d{2})$/', $texto, $m)) {
            return null;
        }

        return (int) str_replace('.', '', $m[1].$m[2]);
    }

    public static function valor(string $chave, mixed $valor): string
    {
        if (is_array($valor)) {
            return implode(', ', array_filter(array_map(static fn ($v) => self::valor($chave, $v), $valor), 'filled'));
        }
        if (is_bool($valor)) {
            return $valor ? 'Sim' : 'Não';
        }
        $texto = trim(str_replace([' · ', ' — '], ', ', (string) $valor));
        if ($texto === '') {
            return '';
        }
        $chave = Str::slug($chave, '_');
        if (preg_match('/(^|_)(cpf|cnpj|documento)($|_)/', $chave) && (Documento::ehCpf($texto) || Documento::ehCnpj($texto))) {
            return Documento::formatar($texto);
        }
        if (preg_match('/^(valor($|_)|total$|capital_social|fipe$|multas$)/', $chave)) {
            return self::reais($texto) ?? '';
        }
        if (preg_match('/^(nome|razao_social|titular|proprietario|socio|cartorio|parte_consultada)/', $chave)) {
            return self::nome($texto);
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto)) {
            return self::data($texto) ?? $texto;
        }

        return $texto;
    }
}
