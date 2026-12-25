<?php

namespace App\Support\Estudio;

use App\Services\Consultas\FonteRegistry;
use App\Support\Api\PrecoBuscaNacional;
use App\Support\Pdf\ResultadoFonte;

/** Única regra de família de fonte do Estúdio. O cliente lê o mapa pela página; não copiar estas listas. */
class FamiliaEstudio
{
    /** A ordem das regras importa: a primeira que casar vence. */
    private const REGRAS = [
        'matricula' => '/^registradores_matricula(_direta)?$/',
        'rural' => '/^(sigef_parcelas|sigef_detalhes_parcela|car_imovel|car_demonstrativo|sncr_ccir|cafir_imovel|nirf_imovel|nirf_imovel_direta)$/',
        'bens' => '/^(pesquisa_previa_bens|historico_veicular|confirmacao_veicular)$/',
        'vinculos' => '/^(participacao_societaria|cadastro|vinculos_societarios)$/',
        'localizar' => '/^(cadastro_quod|investigativa_cpf|titular_telefone)$/',
        'dividas' => '/^(protestos|pgfn_devedores|pge_sp_divida_ativa|cadin_nacional|sefaz_sp_cadin|pref_sp_cadin|pref_sp_multas_unai|falencias|sefaz_mg_cadin|sefaz_mg_protesto|pref_sp_divida_ativa)$/',
        'credito' => '/^(credito_score_pf|credito_score_pj|renda_presumida)$/',
        'processos' => '/^(busca_processual_nacional$|datajud_historico$|mp_sp_inquerito_civil|carf_processo|cvm_processo_administrativo)|_processos$/',
        'certidoes' => '/^(certidao_|cnd|crf_fgts|ceat_trt|mte_certidao|svma_certidao_ambiental|cetesb_cnd|pge_sp_cndt$|cartorio_pj_certidao$)/',
    ];

    public static function daFonte(string $chave): ?string
    {
        foreach (self::REGRAS as $familia => $regra) {
            // Os tribunais saem da mesma regra do PDF, que já deixa as certidões de fora.
            if (preg_match($regra, $chave) || ($familia === 'processos' && ResultadoFonte::processual($chave, []))) {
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
