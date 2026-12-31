<?php

namespace App\Services\Consultas\PortalTransparencia;

use App\Services\Consultas\Dto\SancaoCguV1;

/**
 * Único ponto que conhece o JSON oficial da API da CGU (spec §3). Converte a lista de itens já
 * varrida e conferida pelo provider no envelope que `FonteListaInfoSimples::mapearRelacaoTopo()`
 * consome — `['data' => [...registros...], 'data_count' => N]`.
 *
 * 🔴 CEIS/CNEP saem no shape ANINHADO InfoSimples-compatível (`sancao{}`, `orgao_sancionador{}`)
 * para o `data_get` com ponto do `camposResumo()` daquelas fontes funcionar SEM mudança. CEPIM e
 * leniência saem chatos, com `camposResumo()` nativo real (a API dá objeto estruturado).
 */
class PortalTransparenciaTradutor
{
    /**
     * @param  list<array<string,mixed>>  $itens  itens crus da API, já conferidos contra o alvo
     * @param  string  $doc  documento do alvo, só dígitos
     * @return array{data: list<array<string,mixed>>, data_count: int, nome: ?string, _relacao_completa: bool}
     */
    public function paraEnvelope(string $slug, array $itens, string $doc, bool $truncado = false): array
    {
        $endpoint = EndpointCgu::deSlug($slug);

        if ($endpoint === null) {
            return ['data' => [], 'data_count' => 0, 'nome' => null, '_relacao_completa' => true];
        }

        if ($endpoint === EndpointCgu::GARANTIA_SAFRA) {
            return [
                'data' => array_map($this->pagamento(...), $itens),
                'data_count' => count($itens),
                'nome' => null,
                '_relacao_completa' => ! $truncado,
            ];
        }

        $dtos = match ($endpoint->familia()) {
            'ceis_cnep' => array_map(fn ($i) => SancaoCguV1::deCeisCnep($i), array_values($itens)),
            'cepim' => array_map(fn ($i) => SancaoCguV1::deCepim($i), array_values($itens)),
            'leniencia' => array_map(fn ($i) => SancaoCguV1::deLeniencia($i, $doc), array_values($itens)),
            'ceaf' => array_map(fn ($i) => SancaoCguV1::deCeaf($i), array_values($itens)),
        };

        $registros = array_map(fn (SancaoCguV1 $d) => $d->paraRegistro(), $dtos);

        return [
            'data' => $registros,
            'data_count' => count($registros),
            // `nome` do bloco: razão social do alvo. CEIS/CNEP também o recebem via
            // `cadastro_receita` no item[0] (o trait RelacaoSancaoCgu já o lê); emitir aqui também
            // serve CEPIM/leniência, cujo `mapearRelacaoTopo` nativo (Task 6) lê `$raw['data'][0]['cadastro_receita']`.
            'nome' => $dtos[0]->cadastroReceita ?? null,
            '_relacao_completa' => ! $truncado,
        ];
    }

    public function pagamentoValido(mixed $item): bool
    {
        $data = $item['dataMesReferencia'] ?? null;
        $beneficiario = $item['beneficiarioSafra'] ?? null;

        return is_array($beneficiario)
            && is_string($beneficiario['cpfFormatado'] ?? '')
            && is_string($beneficiario['nis'] ?? '')
            && is_string($item['municipio']['nomeIBGE'] ?? '')
            && is_string($item['municipio']['uf']['sigla'] ?? '')
            && is_string($data)
            && preg_match('/^\d{4}-(0[1-9]|1[0-2])-\d{2}$/D', $data)
            && is_numeric($item['valor'] ?? null);
    }

    private function pagamento(array $item): array
    {
        $municipio = $item['municipio'] ?? [];

        return [
            'mes_referencia' => substr($item['dataMesReferencia'], 0, 7),
            'ano' => (int) substr($item['dataMesReferencia'], 0, 4),
            'municipio' => $municipio['nomeIBGE'],
            'uf' => $municipio['uf']['sigla'],
            'valor' => (float) $item['valor'],
            'situacao' => 'Pagamento registrado no Portal da Transparência',
        ];
    }
}
