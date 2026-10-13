<?php

namespace App\Services\Consultas\Dto;

/** Ficha comprovada do UUID solicitado. O DTO é a fronteira antes do normalizador legado. */
final readonly class SigefDetalhesResultadoV1
{
    private function __construct(
        public string $codigoParcela,
        public bool $ausente,
        public array $informacoesParcela,
        public array $registro,
        public array $areaGeorreferenciada,
        public array $detentores,
        public string $arquivoComprovante,
    ) {}

    public static function uuidValido(mixed $codigo): bool
    {
        return is_string($codigo) && preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $codigo) === 1;
    }

    public static function deRpa(array $r, string $codigo): ?self
    {
        $arquivo = $r['arquivo'] ?? null;
        if (! self::uuidValido($codigo) || ($r['codigo_parcela_consultado'] ?? null) !== strtolower($codigo)
            || ! is_string($arquivo) || ! preg_match('#^rpa/sigef/[a-zA-Z0-9-]+\.pdf$#D', $arquivo)) {
            return null;
        }
        if (($r['estado'] ?? null) === 'VAZIO') {
            return ($r['ausencia_explicita'] ?? null) === true
                && ($r['mensagem'] ?? null) === 'Não foram encontradas parcelas.'
                && empty($r['informacoes_parcela']) && empty($r['registro'])
                && empty($r['area_georreferenciada']) && empty($r['identificacao_detentor'])
                ? new self(strtolower($codigo), true, [], [], [], [], $arquivo) : null;
        }
        if (($r['estado'] ?? null) !== 'SUCESSO'
            || ($r['secoes_lidas'] ?? null) !== ['Informações da parcela', 'Informações da Área Georreferenciada',
                'Identificação do(a) detentor(a)', 'Informações de Registro']) {
            return null;
        }
        $p = self::bloco($r['informacoes_parcela'] ?? null, ['codigo', 'denominacao', 'area', 'situacao', 'responsavel_tecnico'],
            ['data_entrada', 'documento_rt', 'mensagem']);
        $a = self::bloco($r['area_georreferenciada'] ?? null, ['denominacao', 'situacao', 'natureza'], ['codigo_imovel', 'numero_parcelas']);
        $registro = self::bloco($r['registro'] ?? null, [], ['cartorio', 'municipio_uf', 'cns', 'matricula', 'situacao']);
        $detentores = $r['identificacao_detentor'] ?? null;
        if ($p === null || $a === null || $registro === null || ! array_filter($registro)
            || $p['codigo'] !== strtolower($codigo) || ! preg_match('/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d+)?$/D', $p['area'])
            || (float) str_replace(',', '.', str_replace('.', '', $p['area'])) <= 0
            || preg_match('/\(\s*\d+\s+de\s+\d+\)/i', $registro['matricula'] ?? '')
            || ! is_array($detentores) || ! array_is_list($detentores) || $detentores === []) {
            return null;
        }
        $validados = [];
        foreach ($detentores as $d) {
            $item = self::bloco($d, ['nome', 'cpf_cnpj'], []);
            if ($item === null) {
                return null;
            }
            $validados[] = $item;
        }

        // A revenda usa "cnd" para CNS. Esse erro histórico termina no adapter.
        $registro['cnd'] = $registro['cns'];
        unset($registro['cns']);

        return new self(strtolower($codigo), false, $p, $registro, $a, $validados, $arquivo);
    }

    /** Lista fechada: vértices, limites e campos desconhecidos nunca atravessam o DTO. */
    private static function bloco(mixed $raw, array $obrigatorios, array $opcionais): ?array
    {
        if (! is_array($raw)) {
            return null;
        }
        $r = [];
        foreach ([...$obrigatorios, ...$opcionais] as $chave) {
            if (! array_key_exists($chave, $raw) || (! is_string($raw[$chave]) && $raw[$chave] !== null)
                || (in_array($chave, $obrigatorios, true) && ($raw[$chave] === null || trim($raw[$chave]) === ''))) {
                return null;
            }
            $r[$chave] = is_string($raw[$chave]) && trim($raw[$chave]) !== '' ? trim($raw[$chave]) : null;
        }

        return $r;
    }

    public function paraProvider(): array
    {
        return [
            'informacoes_parcela' => $this->informacoesParcela,
            'registro' => $this->registro,
            'area_georreferenciada' => $this->areaGeorreferenciada,
            'identificacao_detentor' => $this->detentores,
            'arquivo_rpa' => $this->arquivoComprovante,
        ];
    }
}
