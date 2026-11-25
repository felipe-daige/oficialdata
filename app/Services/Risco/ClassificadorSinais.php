<?php

namespace App\Services\Risco;

use App\Support\CertidaoBadge;
use App\Support\Dinheiro;
use App\Support\FonteSemVeredito;
use App\Support\NomeFonte;
use Carbon\Carbon;

/**
 * `resultado_dados` → sinais do Score de Risco: no máximo um por fonte.
 *
 * 🔴 `status: "Positiva"` muda de sentido de fonte para fonte (dívida no protesto, "achei" no
 * INPI, valor a favor no BCB). Por isso o veredito padrão do `CertidaoBadge` só vale depois de
 * descartar `FonteSemVeredito` e fontes sem eixo; fontes de lista e valor têm régua própria.
 * Regras e calibração: docs/produtos/score-risco/score-risco-eixos.md.
 */
class ClassificadorSinais
{
    private const BUREAU = ['credito_score_pj', 'credito_score_pf'];

    /** Certidão fiscal cuja positiva é moderada (as CNDs federal/estadual são graves). */
    private const FISCAL_MODERADO = ['crf_fgts', 'cndt', 'cnd_municipal', 'cnd_municipal_direta', 'sintegra', 'pge_sp_cndt'];

    private const ETAPAS_PASSIVO = ['passivo', 'passivos'];

    /**
     * Ônus vigente da matrícula (tipos de `LeituraMatricula::TIPOS_ONUS`) → gravidade para quem
     * compra ou aluga. Constrição judicial e direito real de terceiro impedem o negócio; garantia
     * real (hipoteca, fiduciária) exige quitação; cláusula e servidão restringem. Tipo novo cai
     * como médio — nunca some.
     */
    private const GRAVIDADE_ONUS = [
        'penhora' => Gravidade::CRITICO,
        'indisponibilidade' => Gravidade::CRITICO,
        'arresto' => Gravidade::CRITICO,
        'sequestro' => Gravidade::CRITICO,
        'acao_averbada' => Gravidade::CRITICO,
        'compromisso_compra_venda' => Gravidade::CRITICO,
        'hipoteca' => Gravidade::GRAVE,
        'alienacao_fiduciaria' => Gravidade::GRAVE,
    ];

    /**
     * GeoSampa: cada fonte grava a PRÓPRIA flag de incidência (o `status` não diz nada). Flag →
     * [gravidade, motivo]. Área de influência do metrô/CPTM não é risco e fica de fora.
     *
     * @var array<string, list<array{0:string,1:string,2:string}>>
     */
    private const GEOSAMPA = [
        'geosampa_tombamento' => [['tombado', Gravidade::GRAVE, 'Imóvel tombado'], ['em_area_envoltoria', Gravidade::MODERADO, 'Imóvel em área envoltória de bem tombado']],
        'geosampa_desapropriacao' => [['tem_desapropriacao', Gravidade::GRAVE, 'Decreto de desapropriação sobre o imóvel']],
        'geosampa_areas_contaminadas' => [['tem_passivo', Gravidade::GRAVE, 'Área contaminada no imóvel']],
        'geosampa_melhoramento_viario' => [['incide', Gravidade::GRAVE, 'Melhoramento viário previsto sobre o imóvel']],
        'geosampa_geotecnico' => [['tem_restricao', Gravidade::MODERADO, 'Restrição geotécnica no imóvel']],
        'geosampa_imovel_notificado' => [['incide', Gravidade::MODERADO, 'Imóvel notificado (parcelamento ou edificação compulsórios)']],
        'geosampa_tca' => [['incide', Gravidade::MODERADO, 'Termo de compromisso ambiental sobre o imóvel']],
        'geosampa_vegetacao_significativa' => [['incide', Gravidade::MODERADO, 'Vegetação significativa protegida no imóvel']],
    ];

    private const RE_INSOLVENCIA = '/fal[eê]ncia|recupera[cç][aã]o judicial|insolv[eê]ncia|massa falida/iu';

    private const RE_RAZAO_INSOLVENCIA = '/recupera[cç][aã]o\s+judicial|massa\s+falida|em\s+liquida[cç][aã]o/iu';

    private const RE_CLASSE_GRAVE = '/execu[cç][aã]o|cumprimento de senten[cç]a|penal|criminal|crime/iu';

    private const RE_POLO_PASSIVO = '/^\s*(r[eé]u|r[eé]|executad|requerid|polo passivo|denunciad|investigad|indiciad|acusad|impetrad|embargad|reclamad|autuad)/iu';

    private const RE_ENCERRADO = '/baixad|arquivad|extint|encerrad/iu';

    /** @return list<Sinal> */
    public function sinais(array $dados): array
    {
        $sinais = [];

        foreach ($dados as $chave => $valor) {
            $chave = (string) $chave;
            if ($chave === '' || str_starts_with($chave, '_')) {
                continue;
            }

            $sinal = match (true) {
                $chave === 'situacao_cadastral' => $this->situacaoCnpj($valor),
                $chave === 'razao_social' => $this->razaoSocial($valor),
                ! is_array($valor) => null,
                $chave === 'cadastro_pf' => $this->situacaoCpf($valor),
                $chave === 'bcb_valores_receber' => $this->bcb($valor),
                $chave === 'leitura_matricula' => $this->onusMatricula($valor),
                isset(self::GEOSAMPA[$chave]) => $this->geosampa($chave, $valor),
                $chave === 'cetesb_areas_contaminadas' => $this->cetesbAreas($valor),
                in_array($chave, FonteSemVeredito::CHAVES, true) => null,
                default => $this->porVeredito($chave, $valor),
            };

            if ($sinal !== null) {
                $sinais[] = $sinal;
            }
        }

        return $sinais;
    }

    private function situacaoCnpj(mixed $valor): ?Sinal
    {
        if (! is_string($valor) || trim($valor) === '') {
            return null;
        }
        $situacao = mb_strtoupper(trim($valor));
        $gravidade = match ($situacao) {
            'ATIVA' => Gravidade::LIMPO,
            'SUSPENSA' => Gravidade::GRAVE,
            'INAPTA', 'BAIXADA', 'NULA' => Gravidade::CRITICO,
            default => null,
        };

        return $gravidade === null ? null
            : new Sinal('situacao_cadastral', Eixo::CADASTRAL, $gravidade, 'Situação cadastral '.$situacao);
    }

    private function situacaoCpf(array $bloco): ?Sinal
    {
        $situacao = mb_strtoupper(trim((string) ($bloco['situacao_cadastral'] ?? '')));
        if ($situacao === '') {
            return null;
        }
        $gravidade = match (true) {
            str_contains($situacao, 'REGULAR') && ! str_contains($situacao, 'PENDENTE') => Gravidade::LIMPO,
            str_contains($situacao, 'FALECID'), str_contains($situacao, 'CANCELAD'), str_contains($situacao, 'NULA') => Gravidade::CRITICO,
            str_contains($situacao, 'SUSPENS'), str_contains($situacao, 'PENDENTE') => Gravidade::GRAVE,
            default => null,
        };

        return $gravidade === null ? null
            : new Sinal('cadastro_pf', Eixo::CADASTRAL, $gravidade, 'Situação do CPF '.$situacao, data: $this->data($bloco));
    }

    private function razaoSocial(mixed $valor): ?Sinal
    {
        if (! is_string($valor) || ! preg_match(self::RE_RAZAO_INSOLVENCIA, $valor, $m)) {
            return null;
        }
        $motivo = match (true) {
            (bool) preg_match('/recupera/iu', $m[0]) => 'Recuperação judicial na razão social',
            (bool) preg_match('/falida/iu', $m[0]) => 'Massa falida na razão social',
            default => 'Em liquidação na razão social',
        };

        return new Sinal('razao_social', Eixo::JUDICIAL, Gravidade::CRITICO, $motivo);
    }

    private function bcb(array $bloco): ?Sinal
    {
        if (($bloco['possui_valores_receber'] ?? null) !== true) {
            return null;
        }

        return new Sinal('bcb_valores_receber', Eixo::CREDITO, Gravidade::A_FAVOR, 'Valores a receber no Banco Central', data: $this->data($bloco));
    }

    /** Ônus da matrícula lida por IA (anexada ao alvo por `RiskScoreService::comLeituraMatricula`). */
    private function onusMatricula(mixed $leitura): ?Sinal
    {
        if (! is_array($leitura) || ! array_key_exists('onus_vigentes', $leitura)) {
            return null;
        }

        $pior = Gravidade::LIMPO;
        $tipos = [];
        foreach ((array) $leitura['onus_vigentes'] as $onus) {
            $tipo = (string) ($onus['tipo'] ?? 'outro');
            $gravidade = self::GRAVIDADE_ONUS[$tipo] ?? Gravidade::MODERADO;
            $tipos[] = \App\Services\Cartorio\LeituraMatricula::TIPOS_ONUS[$tipo] ?? 'Outro ônus';
            if (Gravidade::rank($gravidade) > Gravidade::rank($pior)) {
                $pior = $gravidade;
            }
        }

        $motivo = $tipos === []
            ? 'Matrícula lida sem ônus vigente identificado'
            : 'Ônus vigente na matrícula: '.implode(', ', array_unique($tipos));

        return new Sinal('leitura_matricula', Eixo::IMOVEL, $pior, $motivo, quantidade: count($tipos));
    }

    private function geosampa(string $chave, mixed $bloco): ?Sinal
    {
        if (! is_array($bloco)) {
            return null;
        }
        if (! in_array($bloco['status_consulta'] ?? null, ['SUCESSO', 'NAO_ENCONTRADO'], true)) {
            return new Sinal($chave, Eixo::IMOVEL, Gravidade::SEM_RESPOSTA, NomeFonte::de($chave).' sem resposta');
        }

        foreach (self::GEOSAMPA[$chave] as [$flag, $gravidade, $motivo]) {
            if (($bloco[$flag] ?? false) === true) {
                return new Sinal($chave, Eixo::IMOVEL, $gravidade, $motivo, data: $this->data($bloco));
            }
        }

        return new Sinal($chave, Eixo::IMOVEL, Gravidade::LIMPO, NomeFonte::de($chave), data: $this->data($bloco));
    }

    /** CETESB por nome: área contaminada cadastrada em nome do alvo é passivo ambiental dele. */
    private function cetesbAreas(mixed $bloco): ?Sinal
    {
        if (! is_array($bloco) || ! in_array($bloco['status_consulta'] ?? null, ['SUCESSO', 'NAO_ENCONTRADO'], true)) {
            return null;
        }
        $total = (int) ($bloco['total_areas'] ?? 0);

        return $total > 0
            ? new Sinal('cetesb_areas_contaminadas', Eixo::AMBIENTAL, Gravidade::GRAVE, $total.' área(s) contaminada(s) na CETESB', quantidade: $total, data: $this->data($bloco))
            : new Sinal('cetesb_areas_contaminadas', Eixo::AMBIENTAL, Gravidade::LIMPO, 'CETESB: áreas contaminadas', data: $this->data($bloco));
    }

    private function porVeredito(string $chave, array $bloco): ?Sinal
    {
        $eixo = Eixo::daFonte($chave);
        if ($eixo === null) {
            return null;
        }

        $hex = CertidaoBadge::classificar($bloco, aplicarIndeterminado: true)['hex'];
        // O rótulo de catálogo às vezes traz o fornecedor ("CND Estadual — InfoSimples"); o
        // cliente lê o motivo, e fornecedor não é informação dele.
        $nome = (string) preg_replace('/(?:\s+—\s+|:\s+)InfoSimples$/iu', '', NomeFonte::de($chave));
        $valor = $this->valor($bloco);
        $quantidade = $this->quantidade($bloco);
        $data = $this->data($bloco);

        return match ($hex) {
            CertidaoBadge::HEX_REGULAR => new Sinal($chave, $eixo, Gravidade::LIMPO, $nome, $valor, $quantidade, $data),
            CertidaoBadge::HEX_INDETERMINADO, CertidaoBadge::HEX_FALHOU, CertidaoBadge::HEX_ERRO_INTERNO => new Sinal($chave, $eixo, Gravidade::SEM_RESPOSTA, $nome.' sem resposta', $valor, $quantidade, $data),
            CertidaoBadge::HEX_IRREGULAR => $this->adverso($chave, $eixo, $bloco, $nome, $valor, $quantidade, $data),
            default => null,
        };
    }

    private function adverso(string $chave, string $eixo, array $bloco, string $nome, ?float $valor, ?int $qtd, ?string $data): Sinal
    {
        $moeda = $valor !== null && $valor > 0 ? ' ('.Dinheiro::brl($valor).')' : '';

        [$gravidade, $motivo] = match (true) {
            in_array($chave, Eixo::FONTES_PROTESTO, true) => [
                $this->porLimites($valor, $qtd, 500_000, 50, 50_000, 5),
                ($qtd !== null ? $qtd.' protesto(s)' : 'Protestos').$moeda,
            ],
            in_array($chave, self::BUREAU, true) => [
                $this->porLimites($valor, $qtd, 1_000_000, 20, 50_000, 5),
                ($qtd !== null ? $qtd.' negativação(ões) em bureau' : 'Negativações em bureau').$moeda,
            ],
            $chave === 'falencias' => [Gravidade::CRITICO, 'Falência ou recuperação judicial'],
            Eixo::ehProcessual($chave) => $this->processual($bloco, $nome, $qtd),
            $eixo === Eixo::JUDICIAL => [$this->certidaoJudicial($chave), $nome.' positiva'],
            $eixo === Eixo::INTEGRIDADE => [$chave === 'icij_offshore_leaks' ? Gravidade::MODERADO : Gravidade::CRITICO, $nome.' com registro'],
            $eixo === Eixo::AMBIENTAL => [$chave === 'ibama_embargos' ? Gravidade::GRAVE : Gravidade::MODERADO, $nome.' positiva'],
            $eixo === Eixo::IMOVEL => [Gravidade::MODERADO, $nome.' positiva'],
            in_array(config('consultas.fonte_etapa.'.$chave), self::ETAPAS_PASSIVO, true) => [
                $valor !== null && $valor >= 500_000 ? Gravidade::CRITICO : Gravidade::GRAVE,
                $nome.' com registro'.$moeda,
            ],
            in_array($chave, self::FISCAL_MODERADO, true) => [Gravidade::MODERADO, $nome.' positiva'],
            default => [Gravidade::GRAVE, $nome.' positiva'],
        };

        return new Sinal($chave, $eixo, $gravidade, $motivo, $valor, $qtd, $data);
    }

    private function porLimites(?float $valor, ?int $qtd, float $valorCritico, int $qtdCritico, float $valorGrave, int $qtdGrave): string
    {
        $valor ??= 0.0;
        $qtd ??= 0;

        return match (true) {
            $valor >= $valorCritico || $qtd >= $qtdCritico => Gravidade::CRITICO,
            $valor >= $valorGrave || $qtd >= $qtdGrave => Gravidade::GRAVE,
            default => Gravidade::MODERADO,
        };
    }

    /** @return array{0:string,1:string} */
    private function processual(array $bloco, string $nome, ?int $qtd): array
    {
        $gravidade = Gravidade::MODERADO;
        $detalhe = '';

        foreach ((array) ($bloco['registros'] ?? []) as $registro) {
            if (! is_array($registro)) {
                continue;
            }
            $classe = (string) ($registro['classe'] ?? '');
            if ($classe !== '' && preg_match(self::RE_INSOLVENCIA, $classe)) {
                $gravidade = Gravidade::CRITICO;
                $detalhe = ', incluindo falência ou recuperação judicial';
                break;
            }
            $ativo = ! preg_match(self::RE_ENCERRADO, (string) ($registro['situacao'] ?? ''));
            $passivo = (bool) preg_match(self::RE_POLO_PASSIVO, (string) ($registro['parte_consultada'] ?? ''));
            if ($ativo && $passivo && $classe !== '' && preg_match(self::RE_CLASSE_GRAVE, $classe)) {
                $gravidade = Gravidade::GRAVE;
                $detalhe = ', incluindo execução ou ação penal em andamento';
            }
        }

        return [$gravidade, ($qtd !== null ? $qtd.' processo(s)' : 'Processos').' em '.$nome.$detalhe];
    }

    private function certidaoJudicial(string $chave): string
    {
        return match (true) {
            (bool) preg_match('/falencia/', $chave) => Gravidade::CRITICO,
            (bool) preg_match('/criminal|antecedentes|execucao_penal|mandado|crime/', $chave) => Gravidade::GRAVE,
            default => Gravidade::MODERADO,
        };
    }

    private function valor(array $bloco): ?float
    {
        $bruto = $bloco['valor_total'] ?? $bloco['total_divida'] ?? null;
        if (is_int($bruto) || is_float($bruto)) {
            return (float) $bruto;
        }
        if (! is_string($bruto) || trim($bruto) === '') {
            return null;
        }
        try {
            return Dinheiro::deBrl($bruto);
        } catch (\Throwable) {
            return null;
        }
    }

    private function quantidade(array $bloco): ?int
    {
        foreach (['total_titulos', 'total_registros', 'quantidade_processos', 'total_processos'] as $campo) {
            $v = $bloco[$campo] ?? null;
            if (is_numeric($v)) {
                return (int) $v;
            }
        }

        return null;
    }

    /** Data do sinal em Y-m-d, para saber se está desatualizado. */
    private function data(array $bloco): ?string
    {
        foreach (['emissao_data', 'consultado_em', 'comprovante_arquivado_em'] as $campo) {
            $v = $bloco[$campo] ?? null;
            if (! is_string($v) || trim($v) === '') {
                continue;
            }
            try {
                return preg_match('#^\d{2}/\d{2}/\d{4}#', $v)
                    ? Carbon::createFromFormat('d/m/Y', substr($v, 0, 10))->toDateString()
                    : Carbon::parse($v)->toDateString();
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }
}
