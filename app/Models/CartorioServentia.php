<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Uma serventia de registro de imóveis como a página pública de preços do ONR a lista.
 *
 * Dado MEDIDO, não deduzido: `opcao_cidade` é a string exata da origem e `cns` só existe quando
 * foi lido. `ordinal` nulo significa que a serventia não publica número, e então `enderecavel`
 * é falso — não se monta pedido por chute.
 *
 * ⚠️ `enderecavel` falso NÃO implica `ordinal` nulo: desde 30/10/2026 a carga também zera o flag
 * quando o rótulo medido diz que a serventia está extinta (`IRATI 1° RI - (CARTÓRIO EXTINTO)` tem
 * ordinal 1 e não é endereçável), porque um pedido ali volta faturado. Quem decide endereçabilidade
 * confere as duas coisas, nunca só o ordinal.
 */
class CartorioServentia extends Model
{
    protected $table = 'cartorio_serventias';

    // `medido_em` já é o sinal de frescor da linha; created_at/updated_at seriam uma segunda resposta.
    public $timestamps = false;

    protected $fillable = [
        'servico',
        'uf',
        'municipio',
        'municipio_slug',
        'opcao_cidade',
        'cidade_base_slug',
        'ordinal',
        'nome',
        'enderecavel',
        'id_cidade_portal',
        'id_portal',
        'atende',
        'cns',
        'medido_em',
    ];

    protected function casts(): array
    {
        return [
            'ordinal' => 'integer',
            'enderecavel' => 'boolean',
            'atende' => 'boolean',
            'id_cidade_portal' => 'integer',
            'id_portal' => 'integer',
            'medido_em' => 'date',
        ];
    }
}
