<?php

namespace App\Support\Cartorio;

use App\Services\Cartorio\LeituraMatricula;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

final class EmissaoMatricula
{
    private const MESES = ['janeiro', 'fevereiro', 'marco', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    public static function texto(string $path): string
    {
        try {
            $processo = new Process(['pdftotext', '-layout', '-enc', 'UTF-8', $path, '-']);
            $processo->setTimeout(10)->run();

            return $processo->isSuccessful() ? trim($processo->getOutput(), " \n\r\t\f") : '';
        } catch (\Symfony\Component\Process\Exception\ExceptionInterface) {
            return '';
        }
    }

    public static function ultimoAto(array $leitura): ?string
    {
        $datas = [];
        foreach (['atos', 'cadeia', 'proprietarios_atuais', 'onus_vigentes', 'onus_cancelados'] as $grupo) {
            foreach ($leitura[$grupo] ?? [] as $ato) {
                foreach (['data', 'data_aquisicao', 'data_cancelamento', 'baixa_em'] as $campo) {
                    if ($data = LeituraMatricula::data($ato[$campo] ?? null)) {
                        $datas[] = $data->toDateString();
                    }
                }
            }
        }

        return $datas ? max($datas) : null;
    }

    /** @return array{emitido_em:?string,validade_dias:?int} */
    public static function extrair(string $texto, ?string $ultimoAto = null): array
    {
        // A conversão ASCII do texto inteiro apagaria as quebras que separam os atos da emissão.
        $linhas = array_map(fn ($linha) => Str::lower(Str::ascii($linha)), preg_split('/[\r\n\f]+/', $texto));
        $minimo = LeituraMatricula::data($ultimoAto)?->toDateString();
        $hoje = now('America/Sao_Paulo')->toDateString();
        $datas = [];
        foreach ($linhas as $linha) {
            if (preg_match('/^\s*(?:r|av|registro|averbacao)[.\s-]*\d/', $linha)) {
                continue;
            }
            preg_match_all('~(?:\bemitid[ao]\s+em\s+|^\s*[a-z][a-z \'-]+?\s*/\s*[a-z]{2}\s*,\s*)(\d{1,2})(?:/(\d{1,2})/|\s+de\s+([a-z]+)\s+de\s+)(\d{4})\b~', $linha, $matches, PREG_SET_ORDER);
            foreach ($matches as $m) {
                $mes = $m[2] !== '' ? (int) $m[2] : (array_flip(self::MESES)[$m[3]] ?? -1) + 1;
                $dia = LeituraMatricula::data(sprintf('%02d/%02d/%04d', $m[1], $mes, $m[4]))?->toDateString();
                if ($dia && $dia <= $hoje && $dia >= $minimo) {
                    $datas[] = $dia;
                }
            }
        }
        preg_match('/\bcertidao\s+valida\s+por\s+([1-9]\d{0,3})\s+dias?\b/', implode(' ', $linhas), $prazo);

        return ['emitido_em' => $datas ? max($datas) : null, 'validade_dias' => isset($prazo[1]) ? (int) $prazo[1] : null];
    }

    public static function doEscaneado(array $leituras, ?string $ultimoAto): array
    {
        $datas = $prazos = [];
        foreach ($leituras as $l) {
            $d = $l['documento'] ?? [];
            $literal = self::extrair((string) ($d['trecho'] ?? ''), $ultimoAto);
            $dia = LeituraMatricula::data($d['emitido_em'] ?? null)?->toDateString();
            $datas[] = $dia === $literal['emitido_em'] ? $dia : null;
            $prazos[] = (string) ($d['validade_dias'] ?? '') === (string) $literal['validade_dias'] ? $literal['validade_dias'] : null;
        }

        return ['emitido_em' => count(array_unique($datas)) === 1 ? $datas[0] : null, 'validade_dias' => count(array_unique($prazos)) === 1 ? $prazos[0] : null];
    }
}
