<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteDadosInfoSimples;

/**
 * Valor Venal de Referência (base de cálculo do ITBI) de um imóvel de São Paulo.
 *
 * Contrato do painel InfoSimples colado em 2026-07-27 (`docs/provedores/infosimples/README.md`
 * §3.5), SEM chamada de descoberta:
 * - slug `pref/sp/sao-paulo/valor-ref`; params `sql*` + `data_consulta*`; preço de exemplo 0,20;
 * - 200: `endereco`, `sql`, `normalizado_sql`, `valor`, `normalizado_valor`, `site_receipt`;
 * - 611 indeterminado / 612 imóvel não localizado, ambos billable.
 *
 * É fonte de DADO, não certidão: um valor de referência não atesta regularidade nem pendência,
 * então nunca produz veredito Positiva/Negativa.
 *
 * O alvo do lote continua sendo o CPF/CNPJ do consulente — o imóvel entra como requisito de alvo
 * (`advocacia.requisitos_alvo.pref_sp_valor_referencia = ['sql']`), mesmo padrão do `ano` nas
 * autuações do IBAMA. Sem SQL a fonte fica INDISPONÍVEL: não chama e não cobra.
 */
class PrefSpValorReferenciaFonte extends FonteDadosInfoSimples
{
    public function chave(): string
    {
        return 'pref_sp_valor_referencia';
    }

    public function slug(): string
    {
        return 'pref/sp/sao-paulo/valor-ref';
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        // O documento do alvo só identifica QUEM consulta; o bem é identificado pelo SQL.
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.pref_sp_valor_referencia', 0.20);
    }

    /**
     * SQL do imóvel: 11 dígitos, sem máscara.
     *
     * ⚠️ `normalizado_sql` da RESPOSTA está invertido entre endpoints da Prefeitura (em
     * `debitos-iptu` vem formatado, aqui vem em dígitos) — por isso a normalização é sempre nossa,
     * na entrada e na saída, e o `normalizado_sql` da origem nunca é usado como identidade.
     */
    private function sqlDe(array $alvo): string
    {
        return preg_replace('/\D/', '', (string) ($alvo['sql'] ?? ''));
    }

    /**
     * Fuso do calendário da origem. O Laravel roda em UTC, mas a Prefeitura de São Paulo raciocina
     * no calendário local: entre 21h e 00h (SP) o `now()` em UTC já é o dia seguinte, e a origem
     * rejeita a data futura. Provado no smoke de 2026-07-27: `data_consulta=2026-07-28` devolveu
     * `607` FATURADO ("deve estar no formato ISO 8601"), mesmo o valor já estando em ISO.
     */
    private const FUSO_ORIGEM = 'America/Sao_Paulo';

    /**
     * Grafia de `data_consulta`: ISO `AAAA-MM-DD`, confirmada pelo smoke de 2026-07-27 — a própria
     * mensagem de erro da origem exige ISO 8601, então o `"01/01/23"` (dd/mm/aa) que o painel ecoa
     * no `header.parameters` é formatação de EXIBIÇÃO, não contrato de entrada. O formato segue em
     * config só como escape hatch operacional.
     *
     * A data também nunca pode ficar no futuro em relação ao calendário de São Paulo — daí o teto
     * em `hoje`, aplicado inclusive à data informada pelo usuário.
     */
    private function dataConsulta(array $alvo): string
    {
        $formato = (string) config('consultas.pref_sp_valor_ref_data_formato', 'Y-m-d');
        $hoje = now()->timezone(self::FUSO_ORIGEM);
        $informada = trim((string) ($alvo['data_consulta'] ?? ''));

        if ($informada !== '') {
            $data = date_create($informada, new \DateTimeZone(self::FUSO_ORIGEM));
            if ($data !== false) {
                return min($hoje, \Illuminate\Support\Carbon::instance($data))->format($formato);
            }
        }

        return $hoje->format($formato);
    }

    public function params(array $alvo): array
    {
        return [
            'sql' => $this->sqlDe($alvo),
            'data_consulta' => $this->dataConsulta($alvo),
        ];
    }

    public function aplicavelPara(array $alvo): bool
    {
        return strlen($this->sqlDe($alvo)) === 11;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'O Valor de Referência exige o SQL do imóvel (11 dígitos) da Prefeitura de São Paulo.';
    }

    protected function mapearSucesso(array $data): array
    {
        $sql = preg_replace('/\D/', '', (string) ($data['sql'] ?? $data['normalizado_sql'] ?? ''));
        $valor = $data['normalizado_valor'] ?? null;

        return [
            'identificadores' => array_filter([
                'sql' => $sql !== '' ? $sql : null,
                'sql_origem' => $data['sql'] ?? null,
            ], fn ($valor) => $valor !== null && $valor !== ''),
            'dados' => array_filter([
                'endereco' => $data['endereco'] ?? null,
                'valor_referencia' => $data['valor'] ?? null,
                // Para valores monetários o `normalizado_*` da origem É confiável (float) e deve
                // ser preferido à string, que vem formatada em pt-BR.
                'valor_referencia_numerico' => is_numeric($valor) ? (float) $valor : null,
            ], fn ($valor) => $valor !== null && $valor !== ''),
            'mensagem' => 'Valor Venal de Referência localizado na Prefeitura de São Paulo.',
        ];
    }
}
