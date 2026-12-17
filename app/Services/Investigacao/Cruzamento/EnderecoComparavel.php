<?php

namespace App\Services\Investigacao\Cruzamento;

use Illuminate\Support\Str;

/**
 * Um endereço lido em partes (rua, número, complemento, cidade, UF, CEP) para decidir se duas
 * fontes falam do MESMO lugar, mesmo escrito de jeitos diferentes.
 *
 * As duas grafias que o "Endereço mais provável" precisa casar (17/12/2026):
 *   - busca de localização: "RUA X, 696 -  - CENTRO, CIDADE-MS 79950000"
 *   - bureau de crédito:     "RUA X, 1014 - AP 13B - JARDIM PAULISTA - SAO PAULO/SP - CEP 01409-000"
 *
 * 🔴 CEP sozinho não prova nada: cidade pequena tem um CEP só para a cidade inteira (79950000),
 * então "mesmo CEP + mesmo número" juntaria ruas diferentes. Quem decide é rua + número, com a
 * cidade conferida quando os dois lados a trazem.
 */
final class EnderecoComparavel
{
    /** Tipo de logradouro e título: caem antes de comparar o nome da rua. */
    private const PALAVRAS_SOLTAS = [
        'R', 'RUA', 'AV', 'AVN', 'AVENIDA', 'AL', 'ALAMEDA', 'TV', 'TRAV', 'TRAVESSA', 'EST', 'ESTR', 'ESTRADA',
        'ROD', 'RODOVIA', 'PC', 'PCA', 'PRACA', 'LG', 'LARGO', 'VL', 'VILA', 'VIELA', 'BC', 'BECO', 'PQ', 'PARQUE',
        'DR', 'DOUTOR', 'DRA', 'DOUTORA', 'SEN', 'SENADOR', 'DEP', 'DEPUTADO', 'GOV', 'GOVERNADOR', 'PRES',
        'PRESIDENTE', 'PROF', 'PROFESSOR', 'PROFA', 'PROFESSORA', 'CEL', 'CORONEL', 'GAL', 'GEN', 'GENERAL',
        'MAJ', 'MAJOR', 'CAP', 'CAPITAO', 'TEN', 'TENENTE', 'MAL', 'MARECHAL', 'ENG', 'ENGENHEIRO', 'PE', 'PADRE',
        'STO', 'SANTO', 'STA', 'SANTA', 'SAO', 'DOM', 'DE', 'DA', 'DO', 'DAS', 'DOS', 'E',
    ];

    /** Complemento que distingue unidades no mesmo número (apartamento, bloco, sala...). */
    private const COMPLEMENTO = '/\b(AP|APT|APTO|APARTAMENTO|BL|BLOCO|CS|CASA|SL|SALA|LJ|LOJA|CJ|CONJ|CONJUNTO|LT|LOTE|QD|QUADRA)\b\.?\s*([A-Z]?\d+[A-Z]?)/';

    private function __construct(
        public readonly string $rua,
        public readonly string $numero,
        public readonly string $complemento,
        public readonly string $cidade,
        public readonly string $uf,
        public readonly string $cep,
        public readonly string $texto,
    ) {}

    public static function de(AtomoFonte $atomo): ?self
    {
        $texto = self::limpar($atomo->valor);
        if ($texto === '') {
            return null;
        }

        $cep = self::digitos((string) ($atomo->dados['cep'] ?? ''));
        if (preg_match_all('/(\d{5})-?(\d{3})/', $texto, $m) && $m[0] !== []) {
            $cep = $cep !== '' ? $cep : $m[1][count($m[0]) - 1].$m[2][count($m[0]) - 1];
            $texto = str_replace(end($m[0]), ' ', $texto);
        }
        $resto = trim((string) preg_replace(['/\bCEP\b/', '/\s+/'], [' ', ' '], $texto), ' -,/');

        $cidade = self::limpar((string) ($atomo->dados['cidade'] ?? ''));
        $uf = '';
        if (preg_match('/([A-Z][A-Z \'.]*?)\s*[\/-]\s*([A-Z]{2})\s*$/', $resto, $m)) {
            $cidade = $cidade !== '' ? $cidade : trim($m[1]);
            $uf = $m[2];
            $resto = trim(substr($resto, 0, -strlen($m[0])), ' -,/');
        }

        // "RUA X, 696 -  - CENTRO": separadores vazios viram um só, e o hífen dentro de nome
        // ("EMBU-GUACU") fica, porque não tem espaço em volta.
        $resto = (string) preg_replace('/(?:\s*-\s*){2,}/', ' - ', $resto);
        $partes = array_values(array_filter(array_map('trim', preg_split('/\s+-\s+/', $resto) ?: []), fn ($p) => $p !== ''));
        $primeira = $partes[0] ?? '';

        $numero = self::digitos((string) ($atomo->dados['numero'] ?? ''));
        $rua = $primeira;
        if (preg_match('/^(.*?)[,\s]+(\d+)\s*[A-Z]?$/', $primeira, $m)) {
            $rua = $m[1];
            $numero = $numero !== '' ? $numero : $m[2];
        } elseif ($numero === '' && isset($partes[1]) && preg_match('/^(\d+)\b/', $partes[1], $m)) {
            // "AVENIDA TESTE - 1501 APARTAMENTO 12": o número veio depois do hífen.
            $numero = $m[1];
        }

        $complemento = '';
        $fonteComplemento = self::limpar((string) ($atomo->dados['complemento'] ?? '')).' '.implode(' ', array_slice($partes, 1));
        if (preg_match(self::COMPLEMENTO, $fonteComplemento, $m)) {
            $complemento = self::tipoComplemento($m[1]).ltrim($m[2], '0');
        }

        return new self(
            rua: self::nucleoDaRua($rua),
            numero: ltrim($numero, '0'),
            complemento: $complemento,
            cidade: str_replace(' ', '', $cidade),
            uf: $uf,
            cep: $cep,
            texto: $texto,
        );
    }

    /** Mesmo lugar: mesma rua e número, cidade igual quando as duas trazem, e unidade compatível. */
    public function mesmoLugar(self $outro): bool
    {
        if ($this->numero === '' || $outro->numero === '' || $this->rua === '' || $outro->rua === '') {
            return $this->texto === $outro->texto;
        }
        if ($this->numero !== $outro->numero) {
            return false;
        }
        if ($this->cidade !== '' && $outro->cidade !== '' && $this->cidade !== $outro->cidade) {
            return false;
        }
        if ($this->uf !== '' && $outro->uf !== '' && $this->uf !== $outro->uf) {
            return false;
        }
        if ($this->complemento !== '' && $outro->complemento !== '' && $this->complemento !== $outro->complemento) {
            return false;
        }

        return self::ruaParecida($this->rua, $outro->rua);
    }

    private static function ruaParecida(string $a, string $b): bool
    {
        if ($a === $b || str_contains($a, $b) || str_contains($b, $a)) {
            return true;
        }
        $ta = explode(' ', $a);
        $tb = explode(' ', $b);
        $ua = end($ta);
        $ub = end($tb);
        // Um erro de digitação na palavra que nomeia a rua ("EXEMPLLO" x "EXEMPLO"), só em nome
        // comprido: em nome curto uma letra já é outra rua ("LIMA" x "LIMO").
        $tolerancia = min(strlen($ua), strlen($ub)) >= 6 ? 1 : 0;

        return levenshtein($ua, $ub) <= $tolerancia
            && (count($ta) === 1 || count($tb) === 1 || levenshtein($ta[0], $tb[0]) <= $tolerancia);
    }

    private static function nucleoDaRua(string $rua): string
    {
        $tokens = array_filter(
            preg_split('/[^A-Z0-9]+/', $rua) ?: [],
            fn ($t) => $t !== '' && ! in_array($t, self::PALAVRAS_SOLTAS, true),
        );

        return implode(' ', $tokens);
    }

    private static function tipoComplemento(string $tipo): string
    {
        return match ($tipo) {
            'AP', 'APT', 'APTO', 'APARTAMENTO' => 'AP',
            'BL', 'BLOCO' => 'BL',
            'CS', 'CASA' => 'CS',
            'SL', 'SALA' => 'SL',
            'LJ', 'LOJA' => 'LJ',
            'CJ', 'CONJ', 'CONJUNTO' => 'CJ',
            'LT', 'LOTE' => 'LT',
            default => 'QD',
        };
    }

    private static function limpar(string $v): string
    {
        $v = Str::upper(Str::ascii($v));

        return trim((string) preg_replace('/\s+/', ' ', $v));
    }

    private static function digitos(string $v): string
    {
        return (string) preg_replace('/\D/', '', $v);
    }
}
