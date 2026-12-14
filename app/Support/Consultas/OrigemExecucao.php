<?php

namespace App\Support\Consultas;

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteCertidaoDireta;
use App\Services\Consultas\FonteRegistry;

/**
 * De onde sai o dado de uma consulta do catálogo — o canto inferior direito do card (2026-11-12).
 *
 * Três respostas, nenhuma inferida do nome da fonte:
 *  - **base própria**: a OficialData lê base que ela mesma mantém (dump de dado aberto, cálculo
 *    sobre o acervo). Não há chamada externa no momento do pedido;
 *  - **integração direta**: robô ou HTTP nosso falando direto com a origem oficial (tribunal,
 *    SEFAZ, cartório, órgão federal);
 *  - **fornecedor externo**: um provedor de dados contratado faz a chamada por nós.
 *
 * 🔴 Quem decide é o `provider()` da fonte que RODA na tela, não o da fonte registrada: a chave
 * vendida pode ter caminho direto (`CaminhoDiretoResolver::CAMINHOS_DIRETOS`) que já substituiu a
 * revenda — o TJSP do e-SAJ, as certidões do SAJ, STJ, MPF, MPT… Ler só o registrado chamaria de
 * "fornecedor externo" o que sai por robô nosso. O gate é o mesmo do resolver: `pronta()`, e
 * `protocoloPronto()` para certidão de duas etapas (conferir pedido não é protocolar).
 *
 * ⚠️ Origem institucional ≠ provider de execução (ver `docs/provedores/origens.md`). O ONR é a
 * origem oficial do registro de imóveis e o robô é nosso, então `rpa_onr` é integração direta,
 * embora fature emolumento e por isso esteja em `api.provedores_pagos`. O que torna uma fonte
 * "externa" é ter TERCEIRO entre nós e a origem, não ter custo.
 */
final class OrigemExecucao
{
    public const BASE_PROPRIA = 'base_propria';

    public const INTEGRACAO_DIRETA = 'integracao_direta';

    public const FORNECEDOR_EXTERNO = 'fornecedor_externo';

    /**
     * Providers que são provedor de dados contratado — há um terceiro entre nós e a origem.
     * Provider fora desta lista e de `PROVIDERS_BASE_PROPRIA` é caminho nosso direto na origem;
     * o `OrigemExecucaoTest` acusa provider pago de `api.provedores_pagos` que não esteja
     * classificado aqui nem nas exceções de `PAGOS_DIRETOS`.
     */
    public const PROVIDERS_EXTERNOS = [
        'infosimples', 'sollos', 'appconsultaai', 'directdata', 'skynet', 'ridigital', 'openai',
        // Gratuito, mas é um serviço de terceiro que espelha a Receita — não a Receita.
        'minhareceita',
    ];

    /** Providers que leem base mantida pela OficialData. */
    public const PROVIDERS_BASE_PROPRIA = ['pgfn_dados_abertos', 'rfb_dump', 'derivado', 'listas_publicas'];

    /** Faturam (emolumento, solver), mas o caminho é nosso direto na origem oficial. */
    public const PAGOS_DIRETOS = ['rpa_onr', 'rpa_ridigital_certidao', 'rpa_ridigital_vm'];

    /**
     * Chaves cujo caminho direto depende do ALVO além do tipo de documento: UF (CND estadual),
     * município (CND municipal) ou o TRT da sede (as duas CEAT: a física só onde a CEAT oficial é
     * o app do PJe; a digital onde o egresso do TRT está de pé). Com o direto ativo, parte das
     * execuções ainda sai pela revenda — o card diz "fornecedor externo", com a nota.
     */
    public const DIRETO_DEPENDE_DO_ALVO = ['cnd_estadual', 'cnd_municipal', 'ceat_trt', 'ceat_trt_digital'];

    public const ROTULOS = [
        self::BASE_PROPRIA => 'Base própria',
        self::INTEGRACAO_DIRETA => 'Integração direta',
        self::FORNECEDOR_EXTERNO => 'Fornecedor externo',
    ];

    /**
     * @return array{tipo: string, rotulo: string, texto: string, parcial: bool}|null Nulo quando a
     *                                                                                chave não tem fonte registrada (card de roadmap).
     */
    public static function de(string $chave, ?Fonte $fonte = null, ?string $orgao = null): ?array
    {
        $fonte ??= app(FonteRegistry::class)->get($chave);
        if ($fonte === null) {
            return null;
        }

        $parcial = false;
        $provider = $fonte->provider();
        $direta = app(FonteRegistry::class)->get(CaminhoDiretoResolver::CAMINHOS_DIRETOS[$chave] ?? '');

        if ($direta !== null && self::diretaAtiva($direta)) {
            // Direta que não cobre todo documento que a vendida aceita (CJF só CNPJ, SAJ só PJ)
            // deixa o resto na revenda — mesma regra do `aplicavelPara()` no resolver.
            $parcial = in_array($chave, self::DIRETO_DEPENDE_DO_ALVO, true)
                || array_diff($fonte->aceitaPessoa(), $direta->aceitaPessoa()) !== [];

            if (! $parcial) {
                $provider = $direta->provider();
            }
        }

        $tipo = self::tipoDoProvider($provider);
        $parcial = $parcial && $tipo === self::FORNECEDOR_EXTERNO;

        return [
            'tipo' => $tipo,
            'rotulo' => self::ROTULOS[$tipo],
            'texto' => self::texto($tipo, $parcial, $orgao),
            'parcial' => $parcial,
        ];
    }

    public static function tipoDoProvider(string $provider): string
    {
        if (in_array($provider, self::PROVIDERS_EXTERNOS, true)) {
            return self::FORNECEDOR_EXTERNO;
        }

        return in_array($provider, self::PROVIDERS_BASE_PROPRIA, true)
            ? self::BASE_PROPRIA
            : self::INTEGRACAO_DIRETA;
    }

    private static function diretaAtiva(Fonte $direta): bool
    {
        return $direta instanceof FonteCertidaoDireta ? $direta->protocoloPronto() : $direta->pronta();
    }

    /** O MESMO texto vai no selo do topo e no rodapé do card — o cliente lê uma explicação só. */
    private static function texto(string $tipo, bool $parcial, ?string $orgao): string
    {
        return match ($tipo) {
            self::FORNECEDOR_EXTERNO => $parcial
                ? 'Usamos um fornecedor externo para esta consulta em parte dos casos: conforme o estado, o município ou o tipo de documento, ela sai por integração direta com a origem; nos demais, um provedor de dados contratado pela OficialData faz a chamada.'
                : 'Usamos um fornecedor externo para esta consulta: um provedor de dados contratado pela OficialData faz a chamada à origem e nos devolve o resultado.',
            self::BASE_PROPRIA => 'Base própria: o resultado vem de uma base mantida pela OficialData, sem chamada externa no momento da consulta.',
            default => 'Integração direta: a OficialData consulta a origem oficial'.($orgao ? " ({$orgao})" : '').', sem intermediário.',
        };
    }
}
