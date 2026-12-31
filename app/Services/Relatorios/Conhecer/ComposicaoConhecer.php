<?php

namespace App\Services\Relatorios\Conhecer;

use App\Services\Api\BuscaNacional\AlcanceBuscaNacional;
use App\Services\Api\BuscaNacional\FatiasBuscaNacional;
use App\Services\Api\EspecificacaoBuscaProcessualNacional;
use App\Services\Consultas\FonteRegistry;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\LeitorResultados;

/**
 * O que o Conhecer consulta depois da identificação (que é a mesma do R1,
 * {@see ComposicaoEssencial::identificacao()}): dívidas, CNDT e sanções na etapa principal, processos no
 * Brasil todo (a mesma lista da busca nacional da API, com a Justiça do Trabalho) e a base local, lida por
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

    /** A chave dos processos em `composicao.processos`. Pedido de antes de 29/12/2026 traz uma UF no lugar. */
    public const BRASIL = 'BR';

    private const TRF = [
        'trf1' => ['AC', 'AM', 'AP', 'BA', 'DF', 'GO', 'MA', 'MT', 'PA', 'PI', 'RO', 'RR', 'TO'], 'trf2' => ['ES', 'RJ'], 'trf3' => ['MS', 'SP'],
        'trf4' => ['PR', 'RS', 'SC'], 'trf5' => ['AL', 'CE', 'PB', 'PE', 'RN', 'SE'], 'trf6' => ['MG'],
    ];

    private const TRT = [
        1 => ['RJ'], ['SP'], ['MG'], ['RS'], ['BA'], ['PE'], ['CE'], ['PA', 'AP'], ['PR'], ['DF', 'TO'], ['AM', 'RR'], ['SC'], ['PB'], ['RO', 'AC'],
        ['SP'], ['MA'], ['ES'], ['GO'], ['AL'], ['SE'], ['RN'], ['PI'], ['MT'], ['MS'],
    ];

    /** @var array<string, list<string>> */
    private array $nacional = [];

    public function __construct(private ComposicaoEssencial $essencial, private EspecificacaoBuscaProcessualNacional $busca) {}

    /** @return list<string> a etapa principal, já sem o que está fora do ar */
    public function principal(string $tipoPessoa, bool $credito): array
    {
        return $this->essencial->filtrar(array_merge(
            self::PRINCIPAL[$tipoPessoa],
            $credito ? (array) config("relatorios.conhecer.credito.{$tipoPessoa}", []) : [],
        ), $tipoPessoa);
    }

    /**
     * Os tribunais do país inteiro. A UF não escolhe nada: só põe na frente os tribunais do estado mais provável.
     *
     * @return list<string>
     */
    public function processos(?string $uf, string $tipoPessoa, int $userId = 0): array
    {
        $fontes = $this->nacional[$tipoPessoa.$userId] ??= array_values(array_unique($this->busca->fontesPara($tipoPessoa, $userId)));
        $perto = self::tribunaisDe((string) $uf);

        return [...array_filter($fontes, fn (string $f) => in_array(self::tribunal($f), $perto, true)),
            ...array_filter($fontes, fn (string $f) => ! in_array(self::tribunal($f), $perto, true))];
    }

    /**
     * Os processos em dois lotes, que andam ao mesmo tempo. O mesmo sistema nunca fica nos dois: cada origem
     * continua recebendo uma pergunta por vez.
     *
     * @param  list<string>  $fontes
     * @return list<list<string>>
     */
    public function dividir(array $fontes): array
    {
        $sistema = [];
        foreach (FatiasBuscaNacional::de($fontes) as $fatia) {
            foreach ($fatia as $chave) {
                $sistema[$chave] = str_starts_with($chave, 'tjba_pje_') ? 'tjba_pje' : (app(FonteRegistry::class)->get($chave)?->provider() ?? $chave);
            }
        }
        // A certidão trabalhista antiga e o PJe da Bahia levam minutos cada um.
        $peso = array_map(fn (string $s) => in_array($s, ['tjba_pje', 'ceat_direta'], true) ? 5 : 1, $sistema);
        $pesos = [];
        foreach ($sistema as $chave => $s) {
            $pesos[$s] = ($pesos[$s] ?? 0) + $peso[$chave];
        }
        arsort($pesos);
        $soma = [0, 0];
        $lado = [];
        foreach ($pesos as $s => $p) {
            $lado[$s] = $soma[0] <= $soma[1] ? 0 : 1;
            $soma[$lado[$s]] += $p;
        }

        return array_values(array_filter(array_map(
            fn (int $i) => array_values(array_filter($fontes, fn (string $f) => $lado[$sistema[$f]] === $i)), [0, 1])));
    }

    /**
     * Os sistemas de tribunal que ficam de fora da busca, em frases curtas.
     *
     * @param  list<string>  $fontes  os processos que o pedido consulta
     * @return list<string>
     */
    public function foraDoAlcance(array $fontes, string $tipoPessoa, int $userId): array
    {
        $notas = str_replace('Pesquisa por CPF ou CNPJ ainda não homologada:', 'Ainda não pesquisamos por CPF ou CNPJ em:',
            AlcanceBuscaNacional::notas(app(AlcanceBuscaNacional::class)->lacunasDe($fontes, $tipoPessoa, $userId), $tipoPessoa === 'PJ'));

        return in_array('trf4_processos_primeiro_grau', $fontes, true)
            ? [...$notas, 'Justiça Federal do Paraná e de Santa Catarina: a busca alcança só processos antigos.'] : $notas;
    }

    /** A sigla do tribunal da fonte, sem importar o sistema nem o grau. */
    public static function tribunal(string $chave): ?string
    {
        return preg_match('/(?:^|_)(tj[a-z]{2,3}|trt\d+|trf\d|stj|stf|tst|tse|stm)(?:_|$)/', $chave, $m) === 1 ? $m[1] : null;
    }

    /** @return list<string> */
    private static function tribunaisDe(string $uf): array
    {
        $da = fn (array $mapa) => array_keys(array_filter($mapa, fn (array $ufs) => in_array($uf, $ufs, true)));

        return $uf === '' ? [] : [$uf === 'DF' ? 'tjdft' : 'tj'.strtolower($uf), ...$da(self::TRF), ...array_map(fn (int $n) => 'trt'.$n, $da(self::TRT))];
    }

    /** @return list<string> as fontes do relatório */
    public function todas(string $tipoPessoa, bool $credito, int $userId = 0): array
    {
        return array_merge($this->principal($tipoPessoa, $credito), $this->processos(null, $tipoPessoa, $userId), self::BASE_LOCAL[$tipoPessoa]);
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
        if (str_starts_with($chave, 'credito_') || in_array($chave, ['renda_presumida', 'serasa', 'quod_restritivo_acoes', 'protestos'], true)) {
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
