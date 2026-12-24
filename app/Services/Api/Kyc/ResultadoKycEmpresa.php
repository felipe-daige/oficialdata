<?php

namespace App\Services\Api\Kyc;

use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use App\Support\CertidaoBadge;
use App\Support\Kyc\ComposicaoKycEmpresa;

/**
 * Projeta o `resultado_dados` de um alvo na resposta do KYC: veredito, frase-resumo e blocos.
 *
 * 🔴 Bloco sem resposta NUNCA vira "nada consta": qualquer marca em `_fontes_erro`, chave ausente ou
 * status que não seja um veredito (INDETERMINADO, INDISPONIVEL, NAO_ENCONTRADA) sai como
 * `nao_consultado`, sem contagem nenhuma.
 *
 * Veredito: algum apontamento = `com_apontamentos` (os blocos seguem dizendo o que faltou); senão,
 * bloco comprado sem resposta ou relação de processos parcial = `incompleto`.
 */
final class ResultadoKycEmpresa
{
    private const ROTULOS = [
        'cadastro' => 'cadastro',
        'dividas' => 'dívida ativa',
        'cobrancas' => 'cobranças',
        'trabalhista' => 'trabalhista',
        'processos' => 'processos',
    ];

    /** Ordem das partes na frase-resumo. */
    private const ORDEM_RESUMO = ['cadastro', 'processos', 'cobrancas', 'dividas', 'trabalhista'];

    private const COBRANCAS = [
        'negativacoes' => ['negativação', 'negativações'],
        'acoes' => ['ação de cobrança', 'ações de cobrança'],
        'falencias' => ['registro de falência ou recuperação', 'registros de falência ou recuperação'],
        'ccf' => ['cheque sem fundo', 'cheques sem fundo'],
    ];

    private const CAMPOS_CADASTRO = [
        'razao_social', 'nome_fantasia', 'situacao_cadastral', 'motivo_situacao_cadastral', 'data_inicio_atividade',
        'natureza_juridica', 'porte', 'capital_social', 'endereco', 'cnaes', 'qsa',
    ];

    /**
     * @param  array<string, mixed>  $dados  `consulta_resultados.resultado_dados`
     * @param  list<string>  $partes  partes compradas; vazio = todas. Bloco não comprado não aparece.
     * @return array{veredito: string, resumo: string, blocos: array<string, array<string, mixed>>}
     */
    public static function projetar(array $dados, array $partes = []): array
    {
        $blocos = [];
        foreach (ComposicaoKycEmpresa::fontes($partes) as $chave) {
            $blocos[ComposicaoKycEmpresa::blocoDe($chave)][] = $chave;
        }

        foreach ($blocos as $bloco => $chaves) {
            $blocos[$bloco] = match ($bloco) {
                'cadastro' => self::cadastro($dados),
                'dividas' => self::dividas($dados),
                'cobrancas' => self::cobrancas($dados),
                'trabalhista' => self::trabalhista($dados),
                'processos' => self::processos($dados, $chaves),
            };
        }

        $incompleto = array_filter(
            $blocos,
            fn (array $b) => $b['situacao'] === 'nao_consultado' || ! empty($b['parcial']),
        );

        return [
            'veredito' => match (true) {
                in_array(true, array_column($blocos, 'apontamento'), true) => 'com_apontamentos',
                $incompleto !== [] => 'incompleto',
                default => 'sem_apontamentos',
            },
            'resumo' => self::resumo($blocos),
            'blocos' => $blocos,
        ];
    }

    /**
     * A fonte do KYC ficou sem resposta, e o bloco dela sai `nao_consultado`? No lote de KYC o job devolve
     * a parte dela ao saldo (`ProcessarConsultaJob`): a mesma pergunta, para o contrato dizer a verdade.
     *
     * @param  array<string, mixed>  $dados  `consulta_resultados.resultado_dados`
     */
    public static function semResposta(array $dados, string $chave): bool
    {
        return $chave === 'cadastro'
            ? self::cadastro($dados)['situacao'] === 'nao_consultado'
            : self::fonte($dados, $chave)[1] === null;
    }

    /** O cadastro é a única fonte gravada plana, no topo do `resultado_dados`. */
    private static function cadastro(array $dados): array
    {
        $situacao = mb_strtoupper(trim((string) ($dados['situacao_cadastral'] ?? '')));
        if ($situacao === '' || isset($dados['_fontes_erro']['cadastro'])) {
            return ['situacao' => 'nao_consultado'];
        }

        return ['situacao' => 'consultado', 'apontamento' => $situacao !== 'ATIVA']
            + array_intersect_key($dados, array_flip(self::CAMPOS_CADASTRO));
    }

    private static function dividas(array $dados): array
    {
        [$bloco, $apontamento] = self::fonte($dados, 'pgfn_devedores');
        if ($apontamento === null) {
            return ['situacao' => 'nao_consultado'];
        }

        return [
            'situacao' => 'consultado',
            'apontamento' => $apontamento,
            'quantidade' => (int) ($bloco['total_registros'] ?? 0),
            'valor_total' => $bloco['total_divida'] ?? null,
            'itens' => $bloco['registros'] ?? [],
            // Parceladas, garantidas ou suspensas: não são apontamento, mas a dívida existe.
            'outras_inscricoes' => $bloco['outras_inscricoes'] ?? [],
            // Só a base local traz: a data do retrato trimestral.
            'posicao' => $bloco['posicao'] ?? null,
        ];
    }

    private static function cobrancas(array $dados): array
    {
        [$bloco, $apontamento] = self::fonte($dados, 'quod_restritivo_acoes');
        if ($apontamento === null) {
            return ['situacao' => 'nao_consultado'];
        }

        return ['situacao' => 'consultado', 'apontamento' => $apontamento]
            + array_intersect_key($bloco, self::COBRANCAS);
    }

    private static function trabalhista(array $dados): array
    {
        [$bloco, $apontamento] = self::fonte($dados, 'cndt');
        if ($apontamento === null) {
            return ['situacao' => 'nao_consultado'];
        }

        return [
            'situacao' => 'consultado',
            'apontamento' => $apontamento,
            'certidao' => $bloco['status'],
            'certidao_codigo' => $bloco['certidao_codigo'] ?? null,
            'data_validade' => $bloco['data_validade'] ?? null,
        ];
    }

    /** @param list<string> $chaves */
    private static function processos(array $dados, array $chaves): array
    {
        $consultados = $faltam = $itens = $numeros = [];
        $quantidade = 0;
        $apontamento = $parcial = false;
        foreach ($chaves as $chave) {
            $sigla = strtoupper(substr($chave, strlen(PdpjProcessosFonte::PREFIXO)));
            [$bloco, $consta] = self::fonte($dados, $chave);
            if ($consta === null) {
                $faltam[] = $sigla;

                continue;
            }

            $consultados[] = $sigla;
            $apontamento = $apontamento || $consta;
            $parcial = $parcial || ! empty($bloco['relacao_parcial']);
            $registros = $bloco['registros'] ?? [];
            // O total declarado pela origem pode passar do que coube na relação.
            $quantidade += max(0, (int) ($bloco['total_registros'] ?? 0) - count($registros));
            foreach ($registros as $registro) {
                $itens[] = ['tribunal' => $sigla] + $registro;
                // STJ e TSE filtram pela tramitação: o mesmo processo volta com o número da origem.
                $numero = preg_replace('/\D/', '', (string) ($registro['processo'] ?? ''));
                if ($numero === '' || ! isset($numeros[$numero])) {
                    $quantidade++;
                    $numeros[$numero] = true;
                }
            }
        }

        $tribunais = ['tribunais_consultados' => $consultados, 'tribunais_nao_consultados' => $faltam];
        if ($consultados === []) {
            return ['situacao' => 'nao_consultado'] + $tribunais;
        }

        return [
            'situacao' => 'consultado',
            'apontamento' => $apontamento,
            'parcial' => $parcial || $faltam !== [],
            'quantidade' => $quantidade,
            'itens' => $itens,
        ] + $tribunais;
    }

    /**
     * Bloco de uma fonte e o que ele afirma: `true` consta, `false` nada consta, `null` sem resposta.
     * Positiva com efeitos de negativa é regular ({@see CertidaoBadge}).
     *
     * @return array{0: array<string, mixed>, 1: ?bool}
     */
    private static function fonte(array $dados, string $chave): array
    {
        $bloco = $dados[$chave] ?? null;
        if (! is_array($bloco) || isset($dados['_fontes_erro'][$chave])) {
            return [[], null];
        }

        return [$bloco, match (CertidaoBadge::classificar($bloco)['label']) {
            'Irregular' => true,
            'Regular' => false,
            default => null,
        }];
    }

    /** @param array<string, array<string, mixed>> $blocos */
    private static function resumo(array $blocos): string
    {
        $frases = $faltam = [];
        foreach (self::ORDEM_RESUMO as $nome) {
            $bloco = $blocos[$nome] ?? null;
            if ($bloco === null) {
                continue;
            }
            if ($bloco['situacao'] === 'nao_consultado') {
                $faltam[] = self::ROTULOS[$nome];

                continue;
            }

            array_push($frases, ...match ($nome) {
                'cadastro' => $bloco['apontamento'] ? [self::fraseCadastro($bloco)] : [],
                'processos' => [self::fraseProcessos($bloco)],
                'cobrancas' => self::frasesCobrancas($bloco),
                'dividas' => self::frasesDividas($bloco),
                'trabalhista' => [match (true) {
                    $bloco['apontamento'] => 'com débitos trabalhistas',
                    str_contains(mb_strtolower($bloco['certidao']), 'positiva') => 'certidão trabalhista positiva com efeitos de negativa',
                    default => 'sem débitos trabalhistas',
                }],
            });
        }

        if ($faltam !== []) {
            $frases[] = 'não consultado: '.implode(', ', $faltam);
        }

        return implode(', ', $frases);
    }

    private static function fraseCadastro(array $bloco): string
    {
        $motivo = trim((string) ($bloco['motivo_situacao_cadastral'] ?? ''));

        return 'CNPJ com situação '.mb_strtoupper(trim($bloco['situacao_cadastral']))
            .($motivo === '' ? '' : " ({$motivo})");
    }

    private static function fraseProcessos(array $bloco): string
    {
        if (! $bloco['apontamento']) {
            return $bloco['parcial'] ? 'processos consultados em parte' : 'sem processos';
        }

        return self::contar($bloco['quantidade'], 'processo', 'processos')
            .($bloco['parcial'] ? ' (consulta parcial)' : '');
    }

    /** @return list<string> */
    private static function frasesDividas(array $bloco): array
    {
        $outras = count($bloco['outras_inscricoes']);
        $frase = $bloco['apontamento'] ? 'com dívida ativa' : 'sem dívida ativa';
        if ($outras === 0) {
            return [$frase];
        }

        return [
            $bloco['apontamento'] ? $frase : "{$frase} em cobrança",
            self::contar($outras, 'inscrição parcelada, garantida ou suspensa', 'inscrições parceladas, garantidas ou suspensas'),
        ];
    }

    /** @return list<string> */
    private static function frasesCobrancas(array $bloco): array
    {
        if (! $bloco['apontamento']) {
            return ['sem cobranças'];
        }

        $frases = [];
        foreach (self::COBRANCAS as $chave => [$um, $varios]) {
            if ($quantidade = (int) ($bloco[$chave]['quantidade'] ?? 0)) {
                $frases[] = self::contar($quantidade, $um, $varios);
            }
        }

        return $frases ?: ['com cobranças'];
    }

    private static function contar(int $quantidade, string $um, string $varios): string
    {
        return $quantidade.' '.($quantidade === 1 ? $um : $varios);
    }
}
