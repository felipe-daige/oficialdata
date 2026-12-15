<?php

namespace App\Services\Consultas\Pdf;

use App\Services\Consultas\Dto\RespostaProvider;
use Illuminate\Support\Str;

/** Conferência do original antes de publicar veredito no canal estadual em manutenção. */
final class DocumentoEstadualApi
{
    public static function conferir(string $uf, string $pdf, string $documento, array $raw, int $http, float $gasto = 0.0): RespostaProvider
    {
        $texto = str_starts_with($pdf, '%PDF-') && strlen($pdf) <= 5 * 1024 * 1024
            ? TextoPdf::melhorEsforco($pdf, true) : '';
        $dados = self::conferirTexto($uf, $texto, $documento);
        if ($dados === null || empty($raw['certidao_codigo']) || empty($raw['data_emissao'])
            || empty($raw['data_validade']) || empty($raw['situacao'])) {
            return new RespostaProvider('retry', $http, [],
                'O PDF estadual não confere identidade, órgão ou campos do contrato medido. Confira o ato anterior; não repetimos a emissão.',
                billable: false, price: $gasto, origemRespondeu: true);
        }

        return new RespostaProvider('sucesso', $http, array_merge($raw, $dados),
            billable: false, price: $gasto, origemRespondeu: true);
    }

    public static function conferirTexto(string $uf, string $texto, string $documento): ?array
    {
        $t = strtoupper(preg_replace('/\s+/u', ' ', Str::ascii($texto)) ?? '');
        $orgao = match ($uf) {
            'GO' => str_contains($t, 'GOIAS') && str_contains($t, 'DIVIDA ATIVA'),
            'BA' => str_contains($t, 'BAHIA') && str_contains($t, 'DEBITOS TRIBUTARIOS'),
            'MS' => str_contains($t, 'MATO GROSSO DO SUL') && str_contains($t, 'CERTIDAO'),
            'MT' => str_contains($t, 'ESTADO DE MATO GROSSO') && ! str_contains($t, 'MATO GROSSO DO SUL')
                && str_contains($t, 'PROCURADORIA') && str_contains($t, 'CND'),
            'MA' => str_contains($t, 'MARANHAO') && str_contains($t, 'CERTIDAO NEGATIVA DE DEBITO'),
            default => false,
        };
        // O documento precisa estar associado ao rótulo de identificação, não solto no rodapé.
        $rotulo = strlen($documento) === 14 ? '(?:CPF\s*\/\s*CNPJ|CNPJ\s*\/\s*CPF|CNPJ)' : '(?:CPF\s*\/\s*CNPJ|CNPJ\s*\/\s*CPF|CPF)';
        preg_match_all('/'.$rotulo.'\s*:?\s*((?:[0-9][\s.\/\-]*){11,14})(?![0-9])/u', $t, $matches);
        $alvos = array_map(fn ($v) => preg_replace('/\D/', '', $v), $matches[1]);
        if ($uf === 'MT' && strlen($documento) === 14 && preg_match('/[A-Z]/', $documento)) {
            preg_match_all('/'.$rotulo.'\\s*:?\\s*([A-Z0-9]{2}\\.?[A-Z0-9]{3}\\.?[A-Z0-9]{3}\\/?[A-Z0-9]{4}-?\\d{2})(?![A-Z0-9])/', $t, $mt);
            $alvos = array_map(fn ($v) => preg_replace('/[^A-Z0-9]/', '', $v), $mt[1]);
        }
        // GO usa duas colunas: a extração intercala o nome genérico entre rótulo e CNPJ.
        if ($uf === 'GO' && preg_match('/CNPJ\s+VALIDA PARA O CNPJ INFORMADO NESTE DOCUMENTO\s+([0-9.\/\-]+)/', $t, $go)) {
            $alvos[] = preg_replace('/\D/', '', $go[1]);
        }
        if (! $orgao || ! in_array($documento, $alvos, true)) {
            return null;
        }

        $calculada = match ($uf) {
            'GO', 'BA' => true,
            'MS', 'MT' => ! preg_match('/VALIDA\s+AT[EA]\s*:?\s*\d{2}\/\d{2}\/\d{4}/', $t),
            'MA' => false,
        };

        return [
            'identidade_pdf_conferida' => true,
            'validade_calculada' => $calculada,
            'escopo' => match ($uf) {
                'GO' => 'debito_inscrito_divida_ativa_tipo_01_matriz_filiais',
                'BA' => 'tributos_estaduais_inclusive_divida_ativa',
                'MS' => 'creditos_tributarios_nao_tributarios_divida_ativa_obrigacoes_acessorias_cadastrais',
                'MT' => 'creditos_tributarios_nao_tributarios_sefaz_pge',
                'MA' => 'tributos_estaduais_administrados_sefaz_sem_presumir_divida_ativa_pge',
            },
        ];
    }
}
