<?php

namespace App\Services\Relatorios\Conhecer;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\LeitorResultados;

/**
 * O que o Conhecer consulta depois da identificação (que é a mesma do R1,
 * {@see ComposicaoEssencial::identificacao()}): dívidas, CNDT e sanções na etapa principal, processos
 * pelo mapa do Vigia (cobre os 27 estados no tribunal e na Justiça Federal) e a base local, lida por
 * {@see ListasConhecer}. Sem protesto e sem certidão além da CNDT.
 */
class ComposicaoConhecer
{
    private const PRINCIPAL = [
        'PJ' => ['pgfn_devedores', 'cadin_nacional', 'cndt', 'ceis', 'cnep', 'cepim', 'leniencia', 'improbidade', 'tcu_cnp',
            'tcu_cni_inidoneo', 'tcu_contas_irregulares', 'sit_trabalho_escravo', 'ofac_sancoes', 'onu_sancoes', 'icij_offshore_leaks'],
        'PF' => ['pgfn_devedores', 'cadin_nacional', 'cndt', 'ceis', 'cnep', 'improbidade', 'ceaf', 'tcu_cnp', 'tcu_cni_inidoneo',
            'tcu_cni_inabilitado', 'tcu_contas_irregulares', 'sit_trabalho_escravo', 'ofac_sancoes', 'onu_sancoes', 'icij_offshore_leaks'],
    ];

    /** Fora dos lotes e do catálogo: o relatório lê direto da base própria. */
    public const BASE_LOCAL = ['PJ' => ['ue_sancoes', 'uk_sancoes'], 'PF' => ['pep_cgu', 'ue_sancoes', 'uk_sancoes']];

    public function __construct(private ComposicaoEssencial $essencial, private CatalogoFontesAvulsas $catalogo) {}

    /** @return list<string> a etapa principal, já sem o que está fora do ar */
    public function principal(string $tipoPessoa, bool $credito): array
    {
        return $this->essencial->filtrar(array_merge(
            self::PRINCIPAL[$tipoPessoa],
            $credito ? (array) config("relatorios.conhecer.credito.{$tipoPessoa}", []) : [],
        ), $tipoPessoa);
    }

    /** @return list<string> tribunal da UF e Justiça Federal; sem UF conhecida, nada */
    public function processos(?string $uf, string $tipoPessoa): array
    {
        if ($this->essencial->normalizarUfs([$uf]) === []) {
            return [];
        }
        $vigia = new ComposicaoImovel($this->essencial, $this->catalogo);

        return array_values(array_unique(array_merge(
            $vigia->processosVigia((string) $uf, $tipoPessoa),
            $vigia->processosVigia((string) $uf, $tipoPessoa, federal: true),
        )));
    }

    /** @return list<string> as fontes do relatório */
    public function todas(string $tipoPessoa, ?string $uf, bool $credito): array
    {
        return array_merge($this->principal($tipoPessoa, $credito), $this->processos($uf, $tipoPessoa), self::BASE_LOCAL[$tipoPessoa]);
    }

    /** @return list<string> o que deveria rodar e está fora do ar, nas chamadas anteriores */
    public function indisponiveis(): array
    {
        return $this->essencial->indisponiveis();
    }

    /**
     * A pergunta do resultado que a fonte responde.
     *
     * @throws \InvalidArgumentException fonte sem parte definida: não cai calada em nenhuma
     */
    public function parteDe(string $chave): string
    {
        if ($chave === 'participacao_societaria') {
            return 'vinculos';
        }
        // Certidão de processos no TCU: não é sanção.
        if ($chave === 'tcu_cnp') {
            return 'processos';
        }
        if (str_starts_with($chave, 'credito_') || $chave === 'renda_presumida') {
            return 'dividas';
        }
        $grupo = app(LeitorResultados::class)->grupoDe($chave);

        return match (true) {
            $grupo === 'divida' => 'dividas',
            $grupo === 'trabalhista' => 'trabalhista',
            in_array($grupo, ['sancao', 'politico'], true) => 'integridade',
            $grupo === 'processos' => 'processos',
            in_array($grupo, ['identificacao', 'privada'], true) => 'identidade',
            default => throw new \InvalidArgumentException("Fonte sem parte no Conhecer: {$chave}."),
        };
    }
}
