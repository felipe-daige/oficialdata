<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\Contracts\Fonte;
use App\Support\TextoOficial;

class CadastroFonte implements Fonte
{
    public function chave(): string
    {
        return 'cadastro';
    }

    public function fornece(): array
    {
        // Atributos GRÁTIS do cadastro (minhareceita): identidade, endereço, situação E o raio-X
        // tributário. O regime/Simples/QSA detalhado/CNAEs secundários/parecer viveram em
        // `AnaliseFiscalFonte` (paga) entre a migração escada→à la carte e 2026-09-03; a chamada
        // sempre foi a MESMA e o split existia só para cobrar a descoberta do regime. Decisão
        // comercial revertida: uma consulta só, grátis, com tudo o que a chamada devolve.
        return [
            'situacao_cadastral',
            'dados_cadastrais',
            'endereco',
            'cnaes',
            'qsa',
            'capital_social',
            'natureza_juridica',
            'porte',
            'data_inicio_atividade',
            // Vieram da Análise Fiscal (2026-09-03). `regime_tributario` era a sentinela que o
            // ProcessarConsultaJob lia para decidir manter/descartar o bloco enriquecido — não há
            // mais o que decidir, mas o atributo segue sendo o que o histórico e os kits guardam.
            'regime_tributario',
            'regime_tributario_historico',
            'historico_simples',
            'qsa_detalhado',
            'cnaes_secundarios',
            'parecer_fiscal',
        ];
    }

    public function provider(): string
    {
        return 'minhareceita';
    }

    public function slug(): string
    {
        return ''; // minhareceita monta a URL pelo CNPJ
    }

    public function slugPara(array $alvo): string
    {
        return '';
    }

    public function params(array $alvo): array
    {
        return ['cnpj' => preg_replace('/[^0-9]/', '', (string) ($alvo['cnpj'] ?? ''))];
    }

    public function custoCreditos(): float
    {
        return 0;
    }

    /** minhareceita.org é CNPJ-only; o análogo PF é a fonte paga `cadastro_pf` (receita-federal/cpf). */
    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function pronta(): bool
    {
        return true; // minhareceita: grátis e sempre disponível
    }

    public function aplicavelPara(array $alvo): bool
    {
        return true; // cadastral é nacional
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Cadastro indisponível.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        // Cadastro (minhareceita) é sucesso-ou-nada: sem dado em qualquer não-sucesso.
        if ($status !== 'sucesso') {
            return [];
        }

        $qsa = array_map(fn ($s) => [
            'nome' => $s['nome_socio'] ?? null,
            'cpf_cnpj' => $s['cnpj_cpf_do_socio'] ?? null,
            'data_entrada' => $s['data_entrada_sociedade'] ?? null,
            'qualificacao' => $s['qualificacao_socio'] ?? null,
            // `identificador_de_socio` da RFB: 1 = pessoa jurídica, 2 = pessoa física,
            // 3 = estrangeiro. É o único campo que diz se o sócio se consulta por CNPJ ou por CPF
            // — o documento em si vem mascarado e não serve para deduzir isso.
            'tipo' => match ((int) ($s['identificador_de_socio'] ?? 0)) {
                1 => 'PJ',
                2 => 'PF',
                3 => 'estrangeiro',
                default => null,
            },
        ], $raw['qsa'] ?? []);

        $cnaes = array_merge(
            isset($raw['cnae_fiscal']) ? [[
                'codigo' => $raw['cnae_fiscal'] ?? null,
                'descricao' => $raw['cnae_fiscal_descricao'] ?? null,
                'principal' => true,
            ]] : [],
            array_map(fn ($c) => [
                'codigo' => $c['codigo'] ?? null,
                'descricao' => $c['descricao'] ?? null,
                'principal' => false,
            ], $raw['cnaes_secundarios'] ?? []),
        );

        return [
            'razao_social' => $raw['razao_social'] ?? null,
            'nome_fantasia' => $raw['nome_fantasia'] ?? null,
            'situacao_cadastral' => $raw['descricao_situacao_cadastral'] ?? null,
            'situacao_cadastral_codigo' => $raw['situacao_cadastral'] ?? null,
            'motivo_situacao_cadastral' => $raw['descricao_motivo_situacao_cadastral'] ?? null,
            'porte' => $raw['porte'] ?? ($raw['descricao_porte'] ?? null),
            'natureza_juridica' => $raw['natureza_juridica'] ?? null,
            'capital_social' => $raw['capital_social'] ?? null,
            'matriz_filial' => ($raw['identificador_matriz_filial'] ?? null) == 1 ? 'matriz' : 'filial',
            'data_inicio_atividade' => $raw['data_inicio_atividade'] ?? null,
            'telefone_1' => $raw['ddd_telefone_1'] ?? null,
            'telefone_2' => $raw['ddd_telefone_2'] ?? null,
            'email' => $raw['email'] ?? null,
            'endereco' => [
                'uf' => $raw['uf'] ?? null,
                'cep' => $raw['cep'] ?? null,
                'bairro' => $raw['bairro'] ?? null,
                'numero' => $raw['numero'] ?? null,
                'municipio' => $raw['municipio'] ?? null,
                'logradouro' => $raw['logradouro'] ?? null,
                'complemento' => $raw['complemento'] ?? null,
                'tipo_logradouro' => $raw['descricao_tipo_de_logradouro'] ?? null,
                'codigo_municipio' => $raw['codigo_municipio_ibge'] ?? null,
            ],
            'cnaes' => $cnaes,
            'qsa' => $qsa,
            'simples_nacional' => (bool) ($raw['opcao_pelo_simples'] ?? false),
            'data_opcao_simples' => $raw['data_opcao_pelo_simples'] ?? null,
            'data_exclusao_simples' => $raw['data_exclusao_do_simples'] ?? null,
            'mei' => (bool) ($raw['opcao_pelo_mei'] ?? false),
            // Derivados do cadastro (minhareceita) — usados pelo plano Validação.
            'regime_tributario' => $this->regimeTributario($raw),
            'regime_tributario_nota' => $this->notaRegime($raw),
            'historico_simples' => [
                'optante' => (bool) ($raw['opcao_pelo_simples'] ?? false),
                'data_opcao' => $raw['data_opcao_pelo_simples'] ?? null,
                'data_exclusao' => $raw['data_exclusao_do_simples'] ?? null,
                'mei_optante' => (bool) ($raw['opcao_pelo_mei'] ?? false),
                'mei_data_opcao' => $raw['data_opcao_pelo_mei'] ?? null,
                'mei_data_exclusao' => $raw['data_exclusao_do_mei'] ?? null,
            ],
            // Histórico de regime (forma de tributação por ano) que a RFB publica.
            'regime_tributario_historico' => array_map(fn ($r) => [
                'ano' => $r['ano'] ?? null,
                'forma' => $this->humanizarRegime((string) ($r['forma_de_tributacao'] ?? '')),
            ], is_array($raw['regime_tributario'] ?? null) ? $raw['regime_tributario'] : []),
            'consultas_realizadas' => ['situacao_cadastral', 'dados_cadastrais', 'endereco', 'cnaes', 'qsa', 'simples_nacional', 'mei', 'regime_tributario', 'historico_simples'],
        ];
    }

    /**
     * Regime tributário real (minhareceita):
     * MEI > Simples Nacional > forma de tributação do ano mais recente (Lucro Real/Presumido/
     * Arbitrado, da RFB) > "Não informado" quando a RFB não publica.
     */
    private function regimeTributario(array $raw): string
    {
        if ((bool) ($raw['opcao_pelo_mei'] ?? false)) {
            return 'MEI';
        }
        if ((bool) ($raw['opcao_pelo_simples'] ?? false)) {
            return 'Simples Nacional';
        }

        $hist = is_array($raw['regime_tributario'] ?? null) ? $raw['regime_tributario'] : [];
        if ($hist) {
            usort($hist, fn ($a, $b) => ($b['ano'] ?? 0) <=> ($a['ano'] ?? 0));
            $forma = (string) ($hist[0]['forma_de_tributacao'] ?? '');
            if ($forma !== '') {
                return $this->humanizarRegime($forma);
            }
        }

        return 'Não informado'; // RFB não publica regime p/ este CNPJ (nem Simples/MEI)
    }

    /**
     * Nota exibida junto do regime (x-regime-tributario). Só quando o regime atual ficou
     * "Não informado" mas houve opção pelo Simples no passado — paridade com as notas
     * legadas "foi optante do Simples Nacional até <data>" que o n8n gravava.
     */
    private function notaRegime(array $raw): ?string
    {
        if ($this->regimeTributario($raw) !== 'Não informado') {
            return null;
        }

        $exclusao = trim((string) ($raw['data_exclusao_do_simples'] ?? ''));
        if ($exclusao === '') {
            return null;
        }

        try {
            return 'foi optante do Simples Nacional até '.\Carbon\Carbon::parse($exclusao)->format('d/m/Y');
        } catch (\Throwable) {
            return null;
        }
    }

    /** True quando o cadastro veio sem regime real (candidato ao fallback pela matriz). */
    public function regimeIndefinido(array $dados): bool
    {
        return ($dados['regime_tributario'] ?? null) === 'Não informado';
    }

    /**
     * Completa o regime de uma FILIAL com o da matriz. O regime (Lucro Real/Presumido/
     * Arbitrado) é da pessoa jurídica inteira, mas a RFB só publica os arquivos de forma
     * de tributação para o CNPJ da matriz — filial vinha "Não informado" mesmo consultada.
     * `regime_tributario_origem = 'matriz'` já é reconhecido pelo ResultadoDetalhePresenter.
     */
    public function aplicarRegimeDaMatriz(array $dados, array $rawMatriz): array
    {
        $regime = $this->regimeTributario($rawMatriz);

        if ($regime === 'Não informado') {
            // Matriz também sem regime publicado — aproveita ao menos a nota histórica dela.
            $dados['regime_tributario_nota'] ??= $this->notaRegime($rawMatriz);

            return $dados;
        }

        $dados['regime_tributario'] = $regime;
        $dados['regime_tributario_origem'] = 'matriz';
        $dados['regime_tributario_nota'] = 'regime da matriz (RFB)';

        if (empty($dados['regime_tributario_historico'])) {
            $dados['regime_tributario_historico'] = array_map(fn ($r) => [
                'ano' => $r['ano'] ?? null,
                'forma' => $this->humanizarRegime((string) ($r['forma_de_tributacao'] ?? '')),
            ], is_array($rawMatriz['regime_tributario'] ?? null) ? $rawMatriz['regime_tributario'] : []);
        }

        return $dados;
    }

    /**
     * "LUCRO REAL" → "Lucro Real"; "IMUNE DO IRPJ" → "Imune do IRPJ".
     *
     * 🔴 MEDIDO na base em 2026-09-03, sobre os 4 mil resultados mais recentes — os três valores
     * que a RFB publica hoje são `LUCRO PRESUMIDO` (53), `ISENTO DO IRPJ` (6) e `IMUNE DE IRPJ` (2).
     * `ucwords(mb_strtolower())` sozinho devolvia "Isento Do Irpj": preposição com maiúscula e a
     * sigla destruída. Passou despercebido enquanto o regime era produto PAGO e quase ninguém via;
     * desde que a Análise Fiscal voltou para o cadastro grátis, isto sai no card de todo CNPJ.
     *
     * A regra de caixa mudou-se para `App\Support\TextoOficial` em 2026-09-04, quando as fontes de
     * sanção da CGU passaram a precisar da MESMA coisa (`MINISTERIO PUBLICO DA UNIAO`). Dois
     * algoritmos de caixa divergem em três meses; as siglas de tributo foram junto.
     */
    private function humanizarRegime(string $forma): string
    {
        return TextoOficial::nomeProprio($forma) ?? '';
    }
}
