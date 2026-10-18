<?php

namespace App\Services\Relatorios;

use App\Models\BemEncontrado;
use App\Support\Bem;
use App\Support\Documento;

/** Acervo público derivado, sanitizado ANTES de atravessar a fronteira entre contas. */
class BaseProprioBens
{
    public const AVISO = 'Dado da base própria da OficialData, sem fé pública. Só a certidão do cartório comprova a propriedade e a situação atual do imóvel.';

    public function buscar(string $documento, array $excluirLotes = []): array
    {
        $q = BemEncontrado::where('alvo_documento', Documento::normalizar($documento))
            ->whereIn('tipo', Bem::TIPOS_IMOVEL)
            ->whereIn('fonte', ['pesquisa_previa_bens', 'spu_dados_imoveis', 'spu_certidao_imoveis', 'sigef_parcelas', 'sigef_detalhes_parcela']);
        if ($excluirLotes !== []) {
            $q->where(fn ($q) => $q->whereNull('consulta_lote_id')->orWhereNotIn('consulta_lote_id', $excluirLotes));
        }

        return $q->orderByDesc('consultado_em')->get()->map(function (BemEncontrado $bem) {
            return [
                'tipo' => $bem->tipo, 'identificador' => $bem->identificador,
                'uf' => $bem->uf, 'municipio' => $bem->municipio, 'fonte' => $bem->fonte,
                'cartorio' => data_get($bem->detalhes, 'cartorio'),
                'matricula' => data_get($bem->detalhes, 'matricula'),
                'endereco' => LocalizacaoBensPdf::endereco(['detalhes' => $bem->detalhes]),
                'consultado_em' => $bem->consultado_em?->toIso8601String(),
                'origem' => 'Base própria OficialData',
            ];
        })->unique(fn ($b) => self::chave($b))->values()->all();
    }

    public static function chave(array $bem): string
    {
        return implode('|', [$bem['tipo'] ?? '', $bem['uf'] ?? '', $bem['municipio'] ?? '',
            $bem['cartorio'] ?? data_get($bem, 'detalhes.cartorio', ''),
            $bem['matricula'] ?? data_get($bem, 'detalhes.matricula', '') ?: ($bem['identificador'] ?? '')]);
    }
}
