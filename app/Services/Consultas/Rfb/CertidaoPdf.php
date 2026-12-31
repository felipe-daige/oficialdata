<?php

namespace App\Services\Consultas\Rfb;

/**
 * O que o texto do PDF oficial da Receita diz quando a resposta da origem não disse.
 *
 * A emissão nova (`POST api/Emissao`) devolve o PDF sem tipo, número nem validade (medido em 22/12/2026);
 * o robô reconsulta para pegá-los, e este leitor é a rede quando a reconsulta falha. Sem ele a fonte
 * assumiria "Negativa", e uma "Positiva com efeitos de negativa" sairia como certidão limpa.
 * Texto medido no PDF real: "CERTIDÃO NEGATIVA DE DÉBITOS RELATIVOS AOS TRIBUTOS FEDERAIS...",
 * "Válida até 28/02/2027.", "Código de controle da certidão: BD31.E220.FC38.D92C".
 */
final class CertidaoPdf
{
    /** @return array{tipo: ?string, codigo: ?string, validade: ?string} */
    public static function ler(string $texto): array
    {
        $t = (string) preg_replace('/\s+/u', ' ', mb_strtoupper($texto, 'UTF-8'));

        $tipo = match (true) {
            str_contains($t, 'CERTIDÃO POSITIVA COM EFEITOS DE NEGATIVA') => 'Positiva com efeitos de negativa',
            str_contains($t, 'CERTIDÃO NEGATIVA') => 'Negativa',
            str_contains($t, 'CERTIDÃO POSITIVA') => 'Positiva',
            default => null,
        };

        $codigo = preg_match('/C[ÓO]DIGO DE CONTROLE DA CERTID[ÃA]O:\s*([0-9A-F]{4}(?:\.[0-9A-F]{4}){3})/u', $t, $m) ? $m[1] : null;
        $validade = preg_match('/V[ÁA]LIDA AT[ÉE]\s+(\d{2})\/(\d{2})\/(\d{4})/u', $t, $v) ? "{$v[3]}-{$v[2]}-{$v[1]}" : null;

        return ['tipo' => $tipo, 'codigo' => $codigo, 'validade' => $validade];
    }
}
