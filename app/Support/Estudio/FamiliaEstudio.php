<?php

namespace App\Support\Estudio;

use App\Services\Consultas\FonteRegistry;
use App\Support\Api\PrecoBuscaNacional;

/** Única regra de família e de categoria de fonte do Estúdio. O cliente lê os mapas pela página; não copiar estas listas. */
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
        'credito' => '/^(credito_score_pf|credito_score_pj|serasa|quod_restritivo_acoes|renda_presumida)$/',
        'processos' => '/^(busca_processual_nacional$|tj|trf|pdpj_processos_|mp_sp_inquerito_civil|carf_processo|cvm_processo_administrativo)/',
        'certidoes' => '/^(certidao_|cnd|crf_fgts|ceat_trt|svma_certidao_ambiental|cetesb_cnd|pge_sp_cndt$)/',
    ];

    /** Famílias que são a mesma categoria na ficha. As outras levam o próprio nome. */
    private const CATEGORIA_DA_FAMILIA = ['matricula' => 'bens', 'rural' => 'bens'];

    /**
     * Categoria da fonte sem família, ou que na ficha fica em outro lugar. A primeira que casar vence;
     * o que sobra são licenças e certidões avulsas.
     */
    private const CATEGORIAS = [
        'identidade' => '/^(cadastro$|cadastro_pf$|obito|quitacao_eleitoral$|busca_cpf_por_nome$|sintegra$|ccc_ie$|pref_sp_ccm$|jucesp_(?!nire_socio))/',
        'vinculos' => '/^jucesp_nire_socio/',
        'localizar' => '/^titular_email$/',
        'integridade' => '/^(improbidade$|ceis$|cnep$|cgu_cnc|cepim$|leniencia$|ceaf$|tce_|tcu_|ibama_|sit_trabalho_escravo$|ofac_|onu_|ue_|uk_|pep_|icij_)/',
        'bens' => '/^(veicular_|registradores_|onr_|spu_|cib_|nirf_|sncr_|geosampa_|inpi_|avcb_|cetesb_areas_contaminadas$|mapa_propriedade$|situacao_fiscal_imovel$|imoveis_iptu$|pref_sp_valor_referencia$|pesquisa_previa_)/',
        'dividas' => '/^(quod_restritivo_acoes$|sefaz_mg_(cadin|protesto)$|pref_sp_divida_ativa$)/',
        'credito' => '/^(bcb_valores_receber$|garantia_safra$)/',
        'processos' => '/^(trt|tse_processos$|datajud_|siam_processos$|cade_processos$|cnj_seeu|comprot_|rfb_representacao|mandado_prisao$)/',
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

    /** Uma das nove categorias da ficha. Toda fonte tem a sua, mesmo sem tela de resultado própria. */
    public static function categoria(string $chave): string
    {
        foreach (self::CATEGORIAS as $categoria => $regra) {
            if (preg_match($regra, $chave)) {
                return $categoria;
            }
        }
        $familia = self::daFonte($chave) ?? 'certidoes';

        return self::CATEGORIA_DA_FAMILIA[$familia] ?? $familia;
    }

    /** @return array<string, string> Chave => categoria, só das fontes em que ela não é a própria família. */
    public static function categorias(): array
    {
        $mapa = [];
        foreach (array_keys(app(FonteRegistry::class)->todas()) as $chave) {
            if (($categoria = self::categoria($chave)) !== self::daFonte($chave)) {
                $mapa[$chave] = $categoria;
            }
        }

        return $mapa;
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
