<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteDadosInfoSimples;

/**
 * ANVISA — Autorização de Funcionamento de Empresa (AFE). Diz se o CNPJ tem autorização sanitária
 * federal, para quais atividades e em que situação.
 *
 * Fonte de **DADO**, não certidão: a ausência de AFE não é irregularidade — a maioria das empresas
 * não precisa de uma. O que importa é o contrário: quem ATUA em atividade regulada (farmácia,
 * distribuidora de medicamento, cosmético, alimento) e não tem AFE ativa está operando fora da lei.
 * Cruzar `atividades_classes` com o CNAE do cadastro é o que transforma isso em achado — e essa
 * leitura é do usuário, não nossa, por isso nenhum veredito é inventado aqui.
 *
 * Contrato do painel InfoSimples, colado em 2026-07-30 — nenhuma chamada externa:
 * - param: **`cnpj` obrigatório** (é o único; não há ramo alternativo);
 * - `200` em `data[0].autorizacoes[]`, cada uma com `empresa{}` e `autorizacao{}`;
 * - `autorizacao`: `numero_autorizacao`, `data_autorizacao`, `situacao` ("Ativa"),
 *   `numero_processo`, `tipo_autorizacao` ("Farmácia"), `atividades_classes[]{tipo, atividades[]}`;
 * - `611` e `612` são **billable**. Preço R$ 0,24.
 *
 * ⚠️ `empresa.representantes_tecnicos` e `.representantes_legais` vieram VAZIOS no exemplo, então o
 * shape dos itens é desconhecido e pode conter PII (nome, CPF, nº de registro no conselho). Vale a
 * regra da JUCESP: **allowlist, nunca blocklist** — ver `docs/verticais/advocacia/README.md` § "Payload que traz
 * dado sensível não pedido".
 */
class AnvisaEmpresaFonte extends FonteDadosInfoSimples
{
    /** Teto de autorizações resumidas: empresa grande acumula AFE por atividade. */
    private const MAX_AUTORIZACOES = 20;

    /**
     * Campos do representante que servem à diligência. O resto fica fora — inclusive o que a origem
     * inventar depois, porque o shape não foi observado (arrays vazios no exemplo do painel).
     */
    private const CAMPOS_REPRESENTANTE = ['nome', 'cargo', 'conselho', 'registro', 'uf'];

    public function chave(): string
    {
        return 'anvisa_empresa';
    }

    public function slug(): string
    {
        return 'anvisa/empresas';
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.anvisa_empresa', 1.00);
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    protected function mapearSucesso(array $data): array
    {
        $autorizacoes = $this->autorizacoes($data);
        $empresa = $this->empresaDe($data);

        return [
            'identificadores' => array_filter([
                'nome' => $empresa['razao_social'] ?? null,
                'nome_fantasia' => $empresa['nome_fantasia'] ?? null,
                'cnpj' => $empresa['cnpj'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'dados' => array_filter([
                'total_autorizacoes' => $autorizacoes === [] ? null : count($autorizacoes),
                // Situação da PRIMEIRA autorização não resume nada quando há várias; o que resume é
                // haver ao menos uma ativa.
                'possui_autorizacao_ativa' => $autorizacoes === []
                    ? null
                    : $this->temAtiva($autorizacoes),
                'endereco' => $this->enderecoDe($empresa),
                'site' => $empresa['site'] ?? null,
                'sac' => $empresa['sac'] ?? null,
                'representantes' => $this->representantes($empresa),
            ], fn ($v) => $v !== null && $v !== '' && $v !== []),
            'autorizacoes' => $autorizacoes,
            'mensagem' => $autorizacoes === []
                ? 'Nenhuma autorização de funcionamento localizada na ANVISA para este CNPJ.'
                : 'Constam '.count($autorizacoes).' autorização(ões) de funcionamento na ANVISA.',
        ];
    }

    /**
     * Uma linha por autorização, com as atividades achatadas em texto. `atividades_classes` é
     * lista de grupos com lista dentro — aninhamento demais para a tabela do card, e o que o usuário
     * precisa ler é "Comércio: Cosméticos, Alimentos…".
     *
     * @return list<array<string,mixed>>
     */
    private function autorizacoes(array $data): array
    {
        $brutas = is_array($data['autorizacoes'] ?? null) ? $data['autorizacoes'] : [];

        $linhas = [];
        foreach (array_slice($brutas, 0, self::MAX_AUTORIZACOES) as $bruta) {
            if (! is_array($bruta)) {
                continue;
            }

            $a = is_array($bruta['autorizacao'] ?? null) ? $bruta['autorizacao'] : [];

            $linha = array_filter([
                'numero_autorizacao' => $a['numero_autorizacao'] ?? null,
                'tipo_autorizacao' => $a['tipo_autorizacao'] ?? null,
                'situacao' => $a['situacao'] ?? null,
                'data_autorizacao' => $a['data_autorizacao'] ?? null,
                'numero_processo' => $a['numero_processo'] ?? null,
                'atividades' => $this->atividades($a['atividades_classes'] ?? null),
            ], fn ($v) => $v !== null && $v !== '');

            if ($linha !== []) {
                $linhas[] = $linha;
            }
        }

        return $linhas;
    }

    /** "Comércio: Cosméticos, Perfumes · Ervanário" — grupos separados, atividades juntas. */
    private function atividades(mixed $classes): ?string
    {
        if (! is_array($classes)) {
            return null;
        }

        $partes = [];
        foreach ($classes as $classe) {
            if (! is_array($classe)) {
                continue;
            }

            $tipo = trim((string) ($classe['tipo'] ?? ''));
            $itens = array_values(array_filter(
                array_map(fn ($i) => trim((string) $i), (array) ($classe['atividades'] ?? [])),
                // A origem usa "-" para "sem detalhamento": é ruído, não atividade.
                fn (string $i) => $i !== '' && $i !== '-',
            ));

            if ($tipo === '' && $itens === []) {
                continue;
            }

            $partes[] = $itens === [] ? $tipo : $tipo.': '.implode(', ', $itens);
        }

        return $partes === [] ? null : implode(' · ', $partes);
    }

    /** Dados da empresa vêm repetidos dentro de cada autorização; a primeira basta. */
    private function empresaDe(array $data): array
    {
        foreach ((array) ($data['autorizacoes'] ?? []) as $bruta) {
            if (is_array($bruta) && is_array($bruta['empresa'] ?? null)) {
                return $bruta['empresa'];
            }
        }

        return [];
    }

    private function enderecoDe(array $empresa): ?string
    {
        $endereco = trim((string) ($empresa['endereco'] ?? ''));
        $cidade = trim((string) ($empresa['cidade_uf'] ?? ''));

        $texto = trim($endereco.($endereco !== '' && $cidade !== '' ? ' — ' : '').$cidade);

        return $texto === '' ? null : $texto;
    }

    /** @param  list<array<string,mixed>>  $autorizacoes */
    private function temAtiva(array $autorizacoes): bool
    {
        foreach ($autorizacoes as $a) {
            $situacao = @iconv('UTF-8', 'ASCII//TRANSLIT', (string) ($a['situacao'] ?? ''));
            if (str_contains(mb_strtolower((string) $situacao), 'ativa')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Representantes técnicos e legais sob allowlist. Vieram vazios no exemplo do painel, então o
     * shape é desconhecido — e campo desconhecido de pessoa física é exatamente onde o `cutis` da
     * JUCESP se escondia.
     *
     * @return list<array<string,mixed>>
     */
    private function representantes(array $empresa): array
    {
        $out = [];
        foreach (['representantes_tecnicos' => 'técnico', 'representantes_legais' => 'legal'] as $campo => $tipo) {
            foreach ((array) ($empresa[$campo] ?? []) as $bruto) {
                if (is_string($bruto)) {
                    $bruto = ['nome' => $bruto];
                }

                if (! is_array($bruto)) {
                    continue;
                }

                $linha = array_filter(
                    array_intersect_key($bruto, array_flip(self::CAMPOS_REPRESENTANTE)),
                    fn ($v) => $v !== null && $v !== '',
                );

                if ($linha !== []) {
                    $out[] = ['tipo' => $tipo] + $linha;
                }
            }
        }

        return $out;
    }
}
