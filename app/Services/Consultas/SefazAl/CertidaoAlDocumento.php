<?php

namespace App\Services\Consultas\SefazAl;

use Illuminate\Support\Str;

/** Família negativa medida em AL; não amplia o escopo para PGE/dívida ativa. */
final class CertidaoAlDocumento
{
    public static function deTexto(string $texto, string $documento): ?array
    {
        $t = preg_replace('/\s+/u', ' ', Str::ascii($texto)) ?? '';
        if (! preg_match('/^(\d{11}|\d{14})$/', $documento)
            || ! str_contains($t, 'CERTIDAO NEGATIVA DE DEBITOS DE TRIBUTOS ESTADUAIS')
            || ! str_contains($t, 'Estado de Alagoas') || ! str_contains($t, 'Secretaria de Estado da Fazenda')
            || ! str_contains($t, 'constatamos nao existir') || ! str_contains($t, 'todos os estabelecimentos')
            || ! str_contains($t, 'natureza tributaria e descumprimento de obrigacoes acessorias')
            || ! preg_match('/\b(?:CNPJ|CPF):\s*(\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}|\d{3}\.\d{3}\.\d{3}-\d{2})/i', $t, $alvo)
            || preg_replace('/\D/', '', $alvo[1]) !== $documento
            || ! preg_match('/Codigo de controle da certidao:\s*([A-F0-9]{4}(?:-[A-F0-9]{4}){3})/i', $t, $codigo)
            || ! preg_match('/Emitida as \d{2}:\d{2}:\d{2} do dia (\d{2}\/\d{2}\/\d{4})/', $t, $emissao)
            || ! preg_match('/Valida ate (\d{2}\/\d{2}\/\d{4})/', $t, $validade)) {
            return null;
        }
        $data = static function (string $s): ?string {
            $d = \DateTimeImmutable::createFromFormat('!d/m/Y', $s);

            return $d && $d->format('d/m/Y') === $s ? $d->format('Y-m-d') : null;
        };
        $inicio = $data($emissao[1]);
        $fim = $data($validade[1]);
        if ($inicio === null || $fim === null || $fim < $inicio) {
            return null;
        }

        return ['documento' => $documento, 'tipo_consulta' => strlen($documento) === 11 ? 'cpf' : 'cnpj', 'situacao' => 'NEGATIVA', 'certidao_codigo' => strtoupper($codigo[1]),
            'data_emissao' => $inicio, 'data_validade' => $fim, 'validade_calculada' => false,
            'escopo' => 'sefaz_al_debitos_tributarios_e_obrigacoes_acessorias_todos_estabelecimentos'];
    }
}
