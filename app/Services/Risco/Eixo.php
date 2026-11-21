<?php

namespace App\Services\Risco;

use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;

/**
 * Eixos do Score de Risco. A fonte cai no eixo pela etapa do catálogo
 * (`config('consultas.fonte_etapa')`) — a mesma que agrupa o PDF por tema em
 * `ConsultaReportService::temaDaFonte` —, com as exceções de `passivo` (protesto é crédito,
 * falência é judicial). Cadastrais e patrimônio não têm eixo. O eixo Imóvel (fase 2, 13/11/2026)
 * reúne ônus da matrícula lida por IA, restrições urbanísticas do GeoSampa e CND de obra — risco
 * da TRANSAÇÃO sobre o bem, que a imobiliária precisa ver junto do risco da pessoa.
 */
final class Eixo
{
    public const CADASTRAL = 'cadastral';

    public const FISCAL = 'fiscal';

    public const JUDICIAL = 'judicial';

    public const CREDITO = 'credito';

    public const INTEGRIDADE = 'integridade';

    public const AMBIENTAL = 'ambiental';

    public const IMOVEL = 'imovel';

    public const TODOS = [
        self::CADASTRAL,
        self::FISCAL,
        self::JUDICIAL,
        self::CREDITO,
        self::IMOVEL,
        self::INTEGRIDADE,
        self::AMBIENTAL,
    ];

    /**
     * Fontes do eixo Imóvel. As do GeoSampa estão em `FonteSemVeredito` porque o BADGE
     * genérico inverteria o sinal delas; aqui cada uma é lida pela própria flag
     * (`ClassificadorSinais::imovel()`), então a exclusão do badge não vale para o score.
     */
    public const FONTES_IMOVEL = [
        'leitura_matricula', 'cnd_obra',
        'geosampa_tombamento', 'geosampa_desapropriacao', 'geosampa_areas_contaminadas',
        'geosampa_melhoramento_viario', 'geosampa_geotecnico', 'geosampa_imovel_notificado',
        'geosampa_tca', 'geosampa_vegetacao_significativa',
    ];

    /** Protestos (base agregada, cartório, SEFAZ) leem solvência: eixo crédito. */
    public const FONTES_PROTESTO = ['protestos', 'protestos_resumo', 'cenprot_sp_protestos', 'sefaz_mg_protesto'];

    private const POR_ETAPA = [
        'certidoes_federais' => self::FISCAL,
        'certidoes_estaduais' => self::FISCAL,
        'certidoes_judiciais' => self::JUDICIAL,
        'processual' => self::JUDICIAL,
        'credito' => self::CREDITO,
        'integridade' => self::INTEGRIDADE,
        'ambiental' => self::AMBIENTAL,
        'passivo' => self::FISCAL,
        'passivos' => self::FISCAL,
    ];

    private const LABELS = [
        self::CADASTRAL => 'Cadastral',
        self::FISCAL => 'Fiscal',
        self::JUDICIAL => 'Judicial',
        self::CREDITO => 'Crédito',
        self::INTEGRIDADE => 'Integridade',
        self::AMBIENTAL => 'Ambiental',
        self::IMOVEL => 'Imóvel',
    ];

    /** Ordem de leitura por visão — lente de apresentação; o veredito não muda com ela. */
    private const ORDEM = [
        'advogado' => [self::JUDICIAL, self::CREDITO, self::INTEGRIDADE, self::IMOVEL, self::FISCAL, self::CADASTRAL, self::AMBIENTAL],
        'imobiliaria' => [self::CREDITO, self::JUDICIAL, self::IMOVEL, self::INTEGRIDADE, self::FISCAL, self::CADASTRAL, self::AMBIENTAL],
        'contador' => [self::FISCAL, self::CADASTRAL, self::CREDITO, self::JUDICIAL, self::INTEGRIDADE, self::IMOVEL, self::AMBIENTAL],
    ];

    public static function label(string $eixo): string
    {
        return self::LABELS[$eixo] ?? $eixo;
    }

    /** @return list<string> */
    public static function ordemPara(?string $visao): array
    {
        return self::ORDEM[$visao ?? 'contador'] ?? self::ORDEM['contador'];
    }

    public static function daFonte(string $chave): ?string
    {
        if (in_array($chave, self::FONTES_IMOVEL, true)) {
            return self::IMOVEL;
        }
        if (in_array($chave, self::FONTES_PROTESTO, true)) {
            return self::CREDITO;
        }
        if ($chave === 'falencias') {
            return self::JUDICIAL;
        }

        $etapa = config('consultas.fonte_etapa.'.$chave);
        if (is_string($etapa) && isset(self::POR_ETAPA[$etapa])) {
            return self::POR_ETAPA[$etapa];
        }

        if (self::ehProcessual($chave)) {
            return self::JUDICIAL;
        }

        if (preg_match('/^(certidao_(tj|trf|trt|stj|stf|tst|mp)|ceat_)/', $chave)) {
            return self::JUDICIAL;
        }

        return null;
    }

    public static function ehProcessual(string $chave): bool
    {
        if (config('consultas.fonte_etapa.'.$chave) === 'processual') {
            return true;
        }
        if (in_array($chave, (array) config('advocacia.grupos.processual.fontes', []), true)) {
            return true;
        }

        return app(FonteRegistry::class)->get($chave) instanceof FonteProcessual;
    }
}
