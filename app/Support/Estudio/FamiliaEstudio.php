<?php

namespace App\Support\Estudio;

use App\Services\Consultas\FonteRegistry;
use App\Support\Api\PrecoBuscaNacional;

/** Única regra de família de fonte do Estúdio. O cliente lê o mapa pela página; não copiar estas listas. */
class FamiliaEstudio
{
    /**
     * Só entra na família a chave que a projeção do resultado dela lê; senão a tela abre vazia.
     * A ordem das regras importa: a primeira que casar vence.
     */
    private const REGRAS = [
        'matricula' => '/^registradores_matricula(_direta)?$/',
        'rural' => '/^(sigef_parcelas|sigef_detalhes_parcela|car_imovel|car_demonstrativo|sncr_ccir|cafir_imovel)$/',
        'bens' => '/^(pesquisa_previa_bens|historico_veicular|confirmacao_veicular)$/',
        'vinculos' => '/^(participacao_societaria|cadastro|vinculos_societarios)$/',
        'localizar' => '/^(cadastro_quod|investigativa_cpf|titular_telefone)$/',
        'dividas' => '/^(protestos|pgfn_devedores|pge_sp_divida_ativa|cadin_nacional|sefaz_sp_cadin|pref_sp_cadin|pref_sp_multas_unai|falencias)$/',
        'credito' => '/^(credito_score_pf|credito_score_pj|renda_presumida)$/',
        'processos' => '/^(busca_processual_nacional$|tj|trf|pdpj_processos_|mp_sp_inquerito_civil|carf_processo|cvm_processo_administrativo)/',
        'certidoes' => '/^(certidao_|cnd|crf_fgts|ceat_trt|svma_certidao_ambiental|cetesb_cnd|pge_sp_cndt$)/',
    ];

    public static function daFonte(string $chave): ?string
    {
        foreach (self::REGRAS as $familia => $regra) {
            if (preg_match($regra, $chave)) {
                return $familia;
            }
        }

        return null;
    }

    /** @return array<string, string> Chave => família, das fontes registradas e da busca nacional, que o catálogo oferece fora do registro. */
    public static function mapa(): array
    {
        $mapa = [];
        foreach ([...array_keys(app(FonteRegistry::class)->todas()), PrecoBuscaNacional::CHAVE_COTA] as $chave) {
            if ($familia = self::daFonte($chave)) {
                $mapa[$chave] = $familia;
            }
        }

        return $mapa;
    }
}
