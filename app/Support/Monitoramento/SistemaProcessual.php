<?php

namespace App\Support\Monitoramento;

use App\Models\Processo;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteReconheceNumero;
use App\Services\Consultas\FonteRegistry;

/**
 * Sistema do tribunal (PJe, eproc, e-SAJ, Projudi...) de uma fonte processual ou de um processo.
 *
 * É a "fonte" que o cliente vê na ficha do processo e no modal de cobertura. 🔴 Nunca o fornecedor:
 * a gêmea paga do TJSP lê o mesmo e-SAJ que a direta, então para o cliente as duas são "e-SAJ".
 * Rótulo e logo moram em `config('orgaos.sistemas')`, com os arquivos locais e a procedência.
 *
 * Uma regra só para a ficha (`FontesDoProcesso`), o modal (`TribunalRouter::coberturaDetalhada`),
 * a busca por documento e o link ao portal (`PortalProcessualOficial`).
 * Spec: docs/produtos/monitoramento-processos/README.md (Sistemas dos tribunais, 25/10/2026)
 */
final class SistemaProcessual
{
    /** Provider que É o sistema do tribunal (ou só lê um sistema). */
    private const POR_PROVIDER = [
        'eproc' => 'eproc',
        'eproc_distribuicao' => 'eproc',
        'trf4_consulta' => 'eproc',
        'esaj' => 'esaj',
        'tjba_saj' => 'esaj',
        'projudi' => 'projudi',
        'projudi_tjgo' => 'projudi',
        'tjba_projudi' => 'projudi',
        'tjrj_dcp' => 'dcp',
        'tjto_sproc' => 'sproc',
        'tjmt_consulta' => 'pje',
    ];

    /** Fonte revendida: o provider é o fornecedor, então o sistema vem da chave. */
    private const POR_CHAVE = [
        'tjsp_primeiro_grau' => 'esaj',
        'tjsp_segundo_grau' => 'esaj',
        'trt_processos' => 'pje',
        'tjrj_eproc_processos' => 'eproc',
        'cnj_seeu_processos' => 'seeu',
    ];

    /**
     * Provider que lê MAIS de um sistema numa consulta só. O TJMT unifica PJe, Apolo e Projudi
     * (`TjmtProcessoMapper::SISTEMAS`), e a cobertura precisa dizer os três.
     */
    private const VARIOS_POR_PROVIDER = [
        'tjmt_consulta' => ['pje', 'apolo', 'projudi'],
    ];

    /** Código do sistema a partir do rótulo que a origem grava (`PJE1G`, `E-Proc V2`, `DCP`...). */
    public static function normalizar(?string $valor): ?string
    {
        $v = strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', (string) $valor));

        return match (true) {
            $v === '' => null,
            str_starts_with($v, 'pje') => 'pje',
            str_contains($v, 'eproc') => 'eproc',
            in_array($v, ['esaj', 'saj'], true) => 'esaj',
            str_contains($v, 'projudi') => 'projudi',
            in_array($v, ['dcp', 'apolo', 'sproc', 'seeu'], true) => $v,
            default => null,
        };
    }

    /** Sistema principal que a fonte lê, ou null quando ela não é um sistema processual. */
    public static function daFonte(?Fonte $fonte): ?string
    {
        return self::sistemasDaFonte($fonte)[0] ?? null;
    }

    /**
     * Todos os sistemas que a fonte lê, o principal primeiro.
     *
     * @return list<string>
     */
    public static function sistemasDaFonte(?Fonte $fonte): array
    {
        if ($fonte === null) {
            return [];
        }

        $provider = $fonte->provider();
        if (isset(self::VARIOS_POR_PROVIDER[$provider])) {
            return self::VARIOS_POR_PROVIDER[$provider];
        }

        $codigo = ($fonte instanceof FonteReconheceNumero ? self::normalizar($fonte->sistema()) : null)
            ?? self::POR_CHAVE[$fonte->chave()]
            ?? self::POR_PROVIDER[$provider]
            ?? (str_contains($provider, 'pje') ? 'pje' : null);

        return $codigo === null ? [] : [$codigo];
    }

    /**
     * Sistema em que o processo está: migração detectada, depois o que a origem gravou no registro
     * (no TJMT diz se é PJe ou Projudi), depois o sistema da fonte que o leu.
     */
    public static function doProcesso(Processo $processo): ?string
    {
        $extras = (array) $processo->extras;

        return self::normalizar($extras['migrado_para'] ?? null)
            ?? self::normalizar($extras['sistema_origem'] ?? null)
            ?? self::daFonte(app(FonteRegistry::class)->get((string) $processo->fonte_chave));
    }

    /**
     * @return array{codigo: string, rotulo: string, nome: string, logo: ?string, fundo: string, largura: int}|null
     */
    public static function info(?string $codigo): ?array
    {
        $dados = $codigo === null ? null : config('orgaos.sistemas.'.$codigo);
        if (! is_array($dados)) {
            return null;
        }

        return [
            'codigo' => $codigo,
            'rotulo' => (string) $dados['rotulo'],
            'nome' => (string) ($dados['nome'] ?? $dados['rotulo']),
            'logo' => is_string($dados['logo'] ?? null) ? $dados['logo'] : null,
            'fundo' => is_string($dados['fundo'] ?? null) ? $dados['fundo'] : '#ffffff',
            'largura' => (int) ($dados['largura'] ?? 0),
        ];
    }

    public static function rotulo(?string $codigo): ?string
    {
        return self::info($codigo)['rotulo'] ?? null;
    }
}
