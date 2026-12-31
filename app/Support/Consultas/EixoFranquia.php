<?php

namespace App\Support\Consultas;

/**
 * Em qual cota do plano uma fonte gasta (escada 2026-10).
 *
 * A família vem de `consultas.fonte_etapa` — a MESMA marca que monta as etapas do progresso —,
 * então fonte nova de certidão judicial nasce na cota certa sem ninguém listar nada.
 *
 * 🔴 O eixo de certidões é só para certidão BARATA (decisão F5, 2026-09-30): custo conhecido e
 * até {@see CUSTO_MAX_CERTIDAO}. Lá cada célula conta 1, sem peso — o que só fecha a conta quando
 * a certidão sai de robô nosso. A certidão de CICLO pago na revenda (`certidao_tjsc`, R$ 0,66:
 * pedido + conferências) e a de custo desconhecido vão para o eixo de CONSULTAS com o peso do
 * custo (`PesoConsulta`), que aparece no card antes do clique.
 *
 * Fora das duas cotas (`null`): repasse de cartório (dinheiro de terceiro) e fonte SENSÍVEL (CPF,
 * placa, titular de contato), que guarda o piso de R$ 1,00 em todo plano (decisão F6).
 */
final class EixoFranquia
{
    public const CONSULTAS = 'consultas';

    public const CERTIDOES = 'certidoes';

    /**
     * Cota do CADIN Nacional nos planos antigos. Fontes de `advocacia.cesta_protesto_divida`,
     * 1 unidade cada, com cota própria — não gastam as consultas nem as certidões.
     */
    public const PROTESTO_DIVIDA = 'protesto_divida';

    /** Planos investigativos (2026-10-14): fontes de localização e pesquisa prévia de bens. */
    public const LOCALIZACAO = 'localizacao';

    /** Planos investigativos (2026-10-14): fontes de etapa `credito` (score, Quod, renda). */
    public const CREDITO = 'credito';

    /**
     * Desconto por VOLUME no mês (Felipe, 07/12/2026): não são cotas, são contadores. Uma linha por
     * cobrança no ledger, estornada junto com ela; a posição decide a faixa (Padrão, Volume,
     * Atacado) em {@see \App\Services\Consultas\VolumeMensal}. 🔴 Ficam FORA de {@see TODOS}: lá só
     * entra o que o plano inclui, e somar volume como cota usada esgotaria a franquia do cliente.
     */
    public const VOLUME_CARTORIO = 'volume_cartorio';

    public const VOLUME_API = 'volume_api';

    /**
     * Atos de cartório por DIA sem taxa (cota diária, 08/12/2026): prévia, matrícula e inteiro teor
     * ({@see PrecoOnr::FONTES}) no Escritório e no Comercial. Dentro dela o ato sai só pelo
     * emolumento (marca `_cota_onr` com taxa 0).
     */
    public const CARTORIO = 'cartorio';

    /**
     * Cota ESPECIAL por mês da escada diária (16/12/2026): fonte que custa dinheiro, mas pouco
     * ({@see \App\Support\Planos\EscadaPlanos::especial}). O trial manual tem a do plano do teste.
     */
    public const ESPECIAIS = 'especiais';

    /** Todos os eixos com cota, na ordem em que a tela os mostra. */
    public const TODOS = [self::CONSULTAS, self::CERTIDOES, self::PROTESTO_DIVIDA, self::LOCALIZACAO, self::CREDITO, self::CARTORIO, self::ESPECIAIS];

    /** Teto de custo (R$) para uma certidão contar no eixo de certidões. */
    public const CUSTO_MAX_CERTIDAO = 0.05;

    /** `$cartorio`: o plano leva cartório ONR na cota ({@see \App\Support\Planos\EscadaPlanos::cartorioNaCota}). */
    /**
     * `$diaria`: o plano vende cota DIÁRIA ({@see \App\Support\Planos\EscadaPlanos::diaria}). Aí as
     * fontes de localização (`planos.fontes_localizacao`) saem da cota: 10 por dia dariam 300
     * localizações por mês no plano de R$ 49 e concorreriam com as cotas de Investigação.
     */
    public static function de(string $chave, bool $ordinarias = false, bool $investigativo = false, bool $cartorio = false, bool $diaria = false): ?string
    {
        if (in_array($chave, ['serasa', 'quod_restritivo_acoes'], true) || FontesRetiradas::contem($chave)) {
            return null;
        }
        if ($chave === CndEstadualAdministrativa::CHAVE) {
            return self::de('cnd_estadual', $ordinarias, $investigativo, $cartorio, $diaria);
        }
        // Investigativo (2026-10-14): só localização e crédito têm cota; o resto é avulso com o
        // desconto do plano. Vem antes da regra "sensível → null" de propósito: a cota de
        // localização É o produto deste plano.
        if ($investigativo) {
            if (in_array($chave, (array) config('planos.fontes_localizacao', []), true)
                || in_array($chave, (array) config('planos.cartorio_na_localizacao', []), true)) {
                return self::LOCALIZACAO;
            }

            return config("consultas.fonte_etapa.{$chave}") === 'credito' ? self::CREDITO : null;
        }

        if ($ordinarias) {
            // Cartório ONR também gasta a cota de consultas (2026-10-15): dentro dela sai só pelo
            // emolumento (`PrecoOnr::condicao`, marca `_cota_onr`), fora dela volta a taxa. Só do
            // Escritório para cima (2026-10-27); abaixo, o cartório fica fora da cota.
            if ($cartorio && in_array($chave, PrecoOnr::FONTES, true)) {
                // Cota diária (08/12/2026): eixo próprio de cartório, que não gasta as consultas.
                return self::CARTORIO;
            }
            if ($diaria && \App\Support\Planos\EscadaPlanos::sempreEspecial($chave)) {
                return self::ESPECIAIS;
            }
            if (! ($diaria && in_array($chave, (array) config('planos.fontes_localizacao', []), true))
                && \App\Support\Planos\EscadaPlanos::ordinaria($chave)) {
                return self::CONSULTAS;
            }

            // A localização e a Skynet saem da cota do dia e entram na especial, por mês (16/12/2026).
            return $diaria && \App\Support\Planos\EscadaPlanos::especial($chave) ? self::ESPECIAIS : null;
        }

        // Emolumento de cartório é dinheiro de terceiro: nunca incluso em cota.
        if (AcordoComercial::ehRepasse($chave)) {
            return null;
        }

        // Fonte sensível fica com o piso de R$ 1,00, dentro ou fora de cota.
        if (AcordoComercial::ehSensivel($chave)) {
            return null;
        }

        if (in_array($chave, (array) config('advocacia.cesta_protesto_divida', []), true)) {
            return self::PROTESTO_DIVIDA;
        }

        if (config("consultas.fonte_etapa.{$chave}") !== 'certidoes_judiciais') {
            return self::CONSULTAS;
        }

        $custo = CustoFonte::de($chave);

        return $custo !== null && $custo <= self::CUSTO_MAX_CERTIDAO
            ? self::CERTIDOES
            : self::CONSULTAS;
    }

    /**
     * Certidão barata e item da cesta do CADIN contam 1 por célula; consulta (inclusive
     * a certidão cara) usa o peso por custo. Fora de eixo devolve o peso também — ninguém reserva
     * célula sem eixo.
     */
    public static function unidades(string $chave, bool $ordinarias = false, bool $investigativo = false): int
    {
        if ($chave === CndEstadualAdministrativa::CHAVE) {
            return self::unidades('cnd_estadual', $ordinarias, $investigativo);
        }
        if ($ordinarias || $investigativo) {
            return 1;
        }

        return in_array(self::de($chave), [self::CERTIDOES, self::PROTESTO_DIVIDA], true)
            ? 1
            : PesoConsulta::de($chave);
    }
}
