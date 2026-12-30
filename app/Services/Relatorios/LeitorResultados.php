<?php

namespace App\Services\Relatorios;

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Support\CertidaoBadge;

/**
 * Lê o `resultado_dados` de um lote e diz, por fonte, o que ela respondeu — em cinco palavras que
 * o semáforo e o PDF entendem.
 *
 * - `negativa`       : respondeu e não há apontamento (inclui "positiva com efeitos de negativa").
 * - `positiva`       : respondeu com apontamento.
 * - `indeterminada`  : respondeu sem veredito (CND 611, pedido em andamento, autorização pendente).
 * - `nao_respondeu`  : foi pedida e não entregou resposta (falha, timeout, origem fora).
 * - `nao_consultada` : nem chegou a rodar (excluída pela aplicabilidade: falta dado, fora de cobertura).
 *
 * 🔴 O bloco pode estar sob a chave VENDIDA ou sob a do caminho DIRETO que rodou no lugar dela
 * (`certidao_trf` → `certidao_trf_direta`). Procurar só uma das duas daria "não respondeu" para a
 * certidão que o robô emitiu.
 */
class LeitorResultados
{
    public const NEGATIVA = 'negativa';

    /** Registros por fonte em {@see detalhe()}: a lista inteira está no PDF. */
    private const MAX_ITENS = 100;

    /** Campo que o parceiro recebe => campo do registro, nas fontes de lista. Fonte fora daqui só manda código e datas. */
    private const CAMPOS_ITEM = [
        'ceis' => self::SANCAO_CGU,
        'cnep' => self::SANCAO_CGU + ['valor' => 'valor_multa'],
        'improbidade' => ['numero' => 'processo'],
        'sit_trabalho_escravo' => ['nome' => 'estabelecimento', 'uf' => 'uf', 'ano' => 'ano_acao', 'trabalhadores' => 'trabalhadores_envolvidos', 'data' => 'inclusao_data'],
        'ofac_sancoes' => ['tipo' => 'type', 'lista' => 'list', 'programa' => 'program'],
        'onu_sancoes' => ['lista' => 'un_list_type', 'numero' => 'reference_number', 'data' => 'listed_on'],
        'pgfn_devedores' => ['nome' => 'descricao', 'valor' => 'total'],
        'cadin_nacional' => ['nome' => 'origem', 'numero' => 'inscricao', 'situacao' => 'situacao', 'data' => 'data_informacao', 'valor' => 'valor'],
        'ambiental_documento' => ['tipo' => 'tipo', 'orgao' => 'orgao', 'numero' => 'numero', 'data' => 'data', 'area_ha' => 'area'],
        'sigef_parcelas' => ['nome' => 'nome', 'numero' => 'codigo_parcela', 'matricula' => 'matricula', 'area_ha' => 'area_ha'],
    ];

    private const SANCAO_CGU = ['tipo' => 'tipo', 'orgao' => 'orgao_sancionador', 'uf' => 'uf', 'numero' => 'processo', 'data' => 'data_inicio', 'fim' => 'data_termino', 'fundamento' => 'fundamentacao_legal'];

    public const POSITIVA = 'positiva';

    public const INDETERMINADA = 'indeterminada';

    public const NAO_RESPONDEU = 'nao_respondeu';

    public const NAO_CONSULTADA = 'nao_consultada';

    /** Grupo de cada fonte no relatório. Fonte do TJ e processual saem da config por UF. */
    private const GRUPOS = [
        'pesquisa_previa_bens' => 'imoveis',
        'spu_dados_imoveis' => 'imoveis_uniao',
        'spu_certidao_imoveis' => 'imoveis_uniao',
        'sigef_parcelas' => 'rural',
        'sigef_detalhes_parcela' => 'rural',
        'inpi_marcas_titular' => 'marcas',
        'bcb_valores_receber' => 'valores',
        'jucesp_nire_socio' => 'participacoes',
        'cadastro' => 'identificacao',
        'cadastro_pf' => 'identificacao',
        'participacao_societaria' => 'identificacao',
        'investigativa_cpf' => 'privada',
        'busca_cpf_por_nome' => 'privada',
        'cnd_federal' => 'fiscal',
        'cnd_estadual' => 'fiscal',
        'cnd_municipal' => 'fiscal',
        'crf_fgts' => 'fiscal',
        'cndt' => 'trabalhista',
        'ceat_trt' => 'trabalhista',
        'certidao_trf' => 'judicial_federal',
        'certidao_trf_criminal' => 'judicial_federal',
        'certidao_stj' => 'judicial_federal',
        'certidao_mpf' => 'judicial_federal',
        'pgfn_devedores' => 'divida',
        'cadin_nacional' => 'divida',
        'protestos' => 'protesto',
        'protestos_resumo' => 'protesto',
        'cenprot_sp_protestos' => 'protesto',
        'ceis' => 'sancao',
        'cnep' => 'sancao',
        'improbidade' => 'sancao',
        'sit_trabalho_escravo' => 'sancao',
        'ofac_sancoes' => 'sancao',
        'onu_sancoes' => 'sancao',
        'ue_sancoes' => 'sancao',
        'uk_sancoes' => 'sancao',
        'cepim' => 'sancao',
        'leniencia' => 'sancao',
        'ceaf' => 'sancao',
        'icij_offshore_leaks' => 'sancao',
        'tcu_cni_inidoneo' => 'sancao',
        'tcu_cni_inabilitado' => 'sancao',
        'tcu_contas_irregulares' => 'sancao',
        // Cargo público não é sanção nem apontamento: grupo próprio, que o semáforo não lê.
        'pep_cgu' => 'politico',
    ];

    /** O bloco que a fonte gravou, pela chave vendida ou pela direta. */
    public function bloco(array $dados, string $chave): ?array
    {
        if ($chave === 'cadastro') {
            return isset($dados['razao_social']) || isset($dados['situacao_cadastral']) ? $dados : null;
        }

        foreach ($this->chavesPossiveis($chave) as $k) {
            if (isset($dados[$k]) && is_array($dados[$k])) {
                return $dados[$k];
            }
        }

        return null;
    }

    public function situacao(array $dados, string $chave): string
    {
        $bloco = $this->bloco($dados, $chave);
        $erro = $this->erroDe($dados, $chave);

        if ($bloco === null) {
            foreach ($this->chavesPossiveis($chave) as $k) {
                if (isset($dados['_fontes_excluidas'][$k])) {
                    return self::NAO_CONSULTADA;
                }
            }

            return self::NAO_RESPONDEU;
        }

        if ($chave === 'cadastro') {
            return $this->situacaoCadastralIrregular((string) ($bloco['situacao_cadastral'] ?? ''))
                ? self::POSITIVA : self::NEGATIVA;
        }

        $meta = $this->metaDe($dados, $chave);
        if (($meta['status'] ?? null) === 'nao_encontrado') {
            return self::NEGATIVA;
        }

        $badge = CertidaoBadge::classificar($bloco, $chave === 'cnd_federal');
        $rotulo = $badge['label'] ?? '-';

        if (! empty($badge['indeterminado'])) {
            return self::INDETERMINADA;
        }

        return match ($rotulo) {
            'Regular', 'Não encontrada', 'Sem registro' => self::NEGATIVA,
            'Irregular' => self::POSITIVA,
            'Indeterminada', 'Autorização pendente', CertidaoBadge::STATUS_EM_ANDAMENTO => self::INDETERMINADA,
            'Indisponível', '-' => $erro !== null || ($meta['status'] ?? null) !== 'sucesso'
                ? self::NAO_RESPONDEU : $this->porRegistros($bloco),
            default => $this->porRegistros($bloco),
        };
    }

    /** Lista de registros do bloco (processos, sanções, débitos, protestos), sem mexer no formato. */
    public function registros(array $dados, string $chave): array
    {
        $bloco = $this->bloco($dados, $chave) ?? [];

        foreach (['registros', 'processos', 'resultados', 'cartorios', 'participacoes'] as $campo) {
            if (isset($bloco[$campo]) && is_array($bloco[$campo]) && array_is_list($bloco[$campo])) {
                return $bloco[$campo];
            }
        }

        return [];
    }

    /**
     * Lista lida em parte: páginas que não chegaram (`faltam`) ou relação limitada pela própria origem
     * (`faltam` = 0). Conta o que de fato chegou, não o que foi pedido: no pedido #3 (2026-10-07) a
     * expansão morreu na página 2 e o PDF afirmava "buscou as 20 primeiras" com 50 de 632 processos.
     *
     * @param  array<string, array<string, mixed>>  $paginacao  `composicao.paginacao`
     * @return array{faltam: int, texto: string}|null
     */
    public function parcial(string $chave, array $bloco, array $paginacao, ?int $porPagina): ?array
    {
        $pag = $this->paginacaoDe($chave, $paginacao);
        $coletadas = count(array_unique(array_filter(array_map('intval', array_merge(
            [(int) ($bloco['pagina_atual'] ?? 1)],
            (array) ($bloco['paginas_coletadas'] ?? []),
        )))));

        if ($pag !== null && (int) ($pag['total_paginas'] ?? 0) > $coletadas) {
            $totalPaginas = (int) $pag['total_paginas'];
            $faltam = $totalPaginas - $coletadas;
            $estimativa = $porPagina ? ' (cerca de '.number_format($faltam * $porPagina, 0, ',', '.').' processos)' : '';
            $naoChegaram = max(0, (int) ($pag['buscadas_ate'] ?? 0) - $coletadas);

            return ['faltam' => $faltam, 'texto' => "O relatório leu {$coletadas} de {$totalPaginas} páginas desta origem; faltam {$faltam}{$estimativa}."
                .($naoChegaram > 0 ? " {$naoChegaram} ".($naoChegaram === 1 ? 'página pedida não respondeu' : 'páginas pedidas não responderam').' a tempo.' : '')];
        }

        return empty($bloco['relacao_limitada']) && empty($bloco['tem_mais_paginas']) ? null
            : ['faltam' => 0, 'texto' => 'A origem limitou a relação devolvida; pode haver mais processos além dos listados.'];
    }

    /** A paginação da fonte, pela chave vendida ou pela direta. */
    public function paginacaoDe(string $chave, array $paginacao): ?array
    {
        foreach ($this->chavesPossiveis($chave) as $k) {
            if (isset($paginacao[$k])) {
                return (array) $paginacao[$k];
            }
        }

        return null;
    }

    /** Por que a fonte ficou de fora da consulta, pela chave vendida ou pela direta. */
    public function motivoExclusao(array $dados, string $chave): ?string
    {
        foreach ($this->chavesPossiveis($chave) as $k) {
            if (isset($dados['_fontes_excluidas'][$k])) {
                return (string) ($dados['_fontes_excluidas'][$k]['detalhe'] ?? 'Não se aplica a este alvo.');
            }
        }

        return null;
    }

    /**
     * O tema da ficha da pessoa na Ficha (processos, protestos, dívidas, certidões, sanções), pelo grupo da fonte.
     * Identificação, crédito, imóveis e o resto ficam fora dos 5 temas: null.
     */
    public static function temaDe(string $grupo): ?string
    {
        return match (true) {
            $grupo === 'processos' => 'processos',
            $grupo === 'protesto' => 'protestos',
            in_array($grupo, ['divida', 'fiscal'], true) => 'dividas',
            in_array($grupo, ['trabalhista', 'judicial_federal'], true), str_starts_with($grupo, 'tj_') => 'certidoes',
            $grupo === 'sancao' => 'sancoes',
            default => null,
        };
    }

    /**
     * Cada fonte de `pessoas[]` com o tema (API dos relatórios e dos documentos). Pelo grupo, então vale também para
     * o que foi gravado antes de 15/12/2026.
     */
    public static function comTema(mixed $pessoas): ?array
    {
        if (! is_array($pessoas)) {
            return null;
        }

        return array_map(fn ($p) => is_array($p) ? array_replace($p, ['fontes' => array_map(fn ($f) => is_array($f)
            ? $f + ['tema' => self::temaDe((string) ($f['grupo'] ?? ''))] : $f, (array) ($p['fontes'] ?? []))]) : $p, $pessoas);
    }

    public function grupoDe(string $chave): string
    {
        if (isset(self::GRUPOS[$chave])) {
            return self::GRUPOS[$chave];
        }

        foreach ((array) config('relatorios.tj', []) as $uf) {
            foreach ((array) ($uf['certidoes'] ?? []) as $natureza => $lista) {
                if (in_array($chave, (array) $lista, true)) {
                    return 'tj_'.$natureza;
                }
            }
            if (in_array($chave, (array) ($uf['processos'] ?? []), true)) {
                return 'processos';
            }
        }

        // Cíveis só do Kit da escritura (fora de `tj.*` para não mexer em R1, R3 e R4).
        foreach ((array) config('relatorios.imovel.escritura.civel', []) as $lista) {
            if (in_array($chave, (array) $lista, true)) {
                return 'tj_civel';
            }
        }

        foreach ((array) config('relatorios.trf_processos', []) as $lista) {
            if (in_array($chave, (array) $lista, true)) {
                return 'processos';
            }
        }

        // Mapa próprio do Vigia (20/12/2026): processo por documento como os de cima, fora do escopo de R1 a R4.
        if (in_array($chave, ComposicaoImovel::chavesProcessosVigia(), true)) {
            return 'processos';
        }

        // Tribunais que só a busca do Brasil todo consulta: não estão nos mapas de cima.
        if (preg_match('/^(tj[a-z]{2,3}|trf\d|pdpj_processos)_/', $chave) === 1 || preg_match('/^ceat_trt_(digital_)?nacional_/', $chave) === 1) {
            return 'processos';
        }

        return 'outros';
    }

    /** O que mostrar ao lado do nome da fonte: o status como a origem escreveu, quando houver. */
    public function statusTexto(array $dados, string $chave): ?string
    {
        $bloco = $this->bloco($dados, $chave);
        if ($bloco === null) {
            return null;
        }
        if ($chave === 'cadastro') {
            return (string) ($bloco['situacao_cadastral'] ?? '') ?: null;
        }

        $status = $bloco['status'] ?? null;

        return is_string($status) && $status !== '' ? $status : null;
    }

    /**
     * O que a fonte disse além do veredito, para a tela do parceiro: código e datas da certidão, valor da dívida e cada
     * registro achado. Datas em ISO, valores em número. Nome e documento de terceiro (detentor da parcela, nome escrito
     * na lista) ficam só no PDF. `null` quando a fonte não trouxe nada disso.
     *
     * @return array{codigo?: string, numero?: string, emissao?: string, validade?: string, valor?: float, total?: int, incompleto?: true, itens?: list<array<string, mixed>>}|null
     */
    public function detalhe(array $dados, string $chave): ?array
    {
        $b = $this->bloco($dados, $chave) ?? [];
        $limpo = fn (array $campos) => array_filter($campos, fn ($v) => $v !== null && $v !== '' && $v !== []);
        $texto = fn (mixed $v) => is_scalar($v) ? trim((string) $v) : null;
        $numero = $texto($b['certidao_codigo'] ?? null);
        $codigo = $texto($b['codigo_validacao'] ?? $b['codigo_verificacao'] ?? $b['chave_autenticidade'] ?? null) ?: $numero;
        $detalhe = $limpo([
            'codigo' => $codigo, 'numero' => $numero !== $codigo ? $numero : null,
            'emissao' => self::dataIso($b['emissao_data'] ?? null), 'validade' => self::dataIso($b['data_validade'] ?? null),
        ]);

        $campos = self::CAMPOS_ITEM[$chave] ?? null;
        if ($campos === null || $this->situacao($dados, $chave) !== self::POSITIVA) {
            return $detalhe ?: null;
        }

        $registros = array_values(array_filter((array) ($b['registros'] ?? $b['parcelas'] ?? []), 'is_array'));
        $itens = array_map(fn (array $r) => $limpo(array_map(fn (string $de) => match (true) {
            str_starts_with($de, 'data') || in_array($de, ['inclusao_data', 'listed_on'], true) => self::dataIso($r[$de] ?? null),
            in_array($de, ['valor', 'total', 'valor_multa', 'area', 'area_ha'], true) => self::decimal($r[$de] ?? null),
            default => $texto($r[$de] ?? null),
        }, $campos)), array_slice($registros, 0, self::MAX_ITENS));
        $valor = self::decimal($b['total_divida'] ?? $b['valor_total_numero'] ?? null);

        return $detalhe + $limpo([
            'valor' => $valor > 0 ? $valor : null,
            // Na PGFN o total conta naturezas da dívida, não dívidas: sai só o valor.
            'total' => $chave === 'pgfn_devedores' ? null : ((int) ($b['total_registros'] ?? count($registros)) ?: null),
            'incompleto' => ! empty($b['parcial']) ? true : null,
            'itens' => array_values(array_filter($itens)),
        ]) ?: null;
    }

    /** `DD/MM/AAAA` ou `AAAA-MM-DD` (com ou sem hora); data impossível é `null`. */
    private static function dataIso(mixed $v): ?string
    {
        $v = is_string($v) ? trim($v) : '';
        [$a, $m, $d] = match (true) {
            preg_match('#^(\d{2})/(\d{2})/(\d{4})#', $v, $p) === 1 => [$p[3], $p[2], $p[1]],
            preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $p) === 1 => [$p[1], $p[2], $p[3]],
            default => [0, 0, 0],
        };

        return checkdate((int) $m, (int) $d, (int) $a) ? "{$a}-{$m}-{$d}" : null;
    }

    /** Número, ou texto em reais (`R$ 1.234,56`). */
    private static function decimal(mixed $v): ?float
    {
        if (is_string($v) && str_contains($v, ',')) {
            $v = str_replace(',', '.', (string) preg_replace('/[^\d,-]/', '', $v));
        }

        return is_numeric($v) ? (float) $v : null;
    }

    /** Documento da origem arquivado; evidências OficialData não entram em relatórios. */
    public function comprovante(array $dados, string $chave): ?string
    {
        $bloco = $this->bloco($dados, $chave) ?? [];
        if (! \App\Support\Reports\AnexosPdf::daOrigem($bloco)) {
            return null;
        }
        $path = trim((string) ($bloco['comprovante_arquivo'] ?? ''));

        return $path !== '' ? $path : null;
    }

    public function metaDe(array $dados, string $chave): array
    {
        foreach ($this->chavesPossiveis($chave) as $k) {
            if (isset($dados['_fontes_meta'][$k]) && is_array($dados['_fontes_meta'][$k])) {
                return $dados['_fontes_meta'][$k];
            }
        }

        return [];
    }

    public function erroDe(array $dados, string $chave): ?array
    {
        foreach ($this->chavesPossiveis($chave) as $k) {
            if (isset($dados['_fontes_erro'][$k]) && is_array($dados['_fontes_erro'][$k])) {
                return $dados['_fontes_erro'][$k];
            }
        }

        return null;
    }

    /** INAPTA, SUSPENSA, BAIXADA, NULA, CANCELADA, óbito — o §6 manda para o vermelho. */
    public function situacaoCadastralIrregular(string $situacao): bool
    {
        $s = mb_strtoupper(trim($situacao));
        if ($s === '') {
            return false;
        }

        foreach (['INAPT', 'SUSPENS', 'BAIXAD', 'NUL', 'CANCELAD', 'OBITO', 'ÓBITO', 'FALECID', 'TITULAR FALECIDO'] as $marca) {
            if (str_contains($s, $marca)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function chavesPossiveis(string $chave): array
    {
        $direta = CaminhoDiretoResolver::CAMINHOS_DIRETOS[$chave] ?? null;

        return $direta !== null ? [$chave, $direta] : [$chave];
    }

    private function porRegistros(array $bloco): string
    {
        if (array_key_exists('nada_consta', $bloco)) {
            return $bloco['nada_consta'] ? self::NEGATIVA : self::POSITIVA;
        }

        $total = $bloco['total_registros'] ?? null;
        if (is_numeric($total)) {
            return (int) $total > 0 ? self::POSITIVA : self::NEGATIVA;
        }

        return self::INDETERMINADA;
    }
}
