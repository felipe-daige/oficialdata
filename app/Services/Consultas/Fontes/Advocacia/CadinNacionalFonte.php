<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteSollosBase;

/**
 * Dívida ativa no CADIN Nacional — Sollos #52 (CPF) / #59 (CNPJ), R$ 0,19.
 *
 * Soma as inscrições em dívida ativa da União (SIDA/PGFN), FGTS, Previdência, Banco do Brasil,
 * Bacen e ANM, com o número de cada inscrição e se ela está parcelada ou em juízo. Achou na Fase A
 * (2026-10-07) R$ 1,1 mi parcelado no SISPAR num CNPJ que a nossa `pgfn_devedores` (dados abertos,
 * que não publicam dívida negociada) dá como Negativa — é por isso que as duas andam juntas no R1.
 *
 * Os valores vêm como NÚMERO (não string): não passam pelo `reais()` da base, que leria o ponto
 * decimal como milhar. A resposta traz junto o cadastro completo (RFB + QSA no PJ; nome,
 * nascimento, RG, endereço e telefones no PF) — **só a dívida é gravada** (minimização).
 *
 * Contrato e fixtures: docs/provedores/sollos/novas-fontes.md.
 */
class CadinNacionalFonte extends FonteSollosBase implements FonteSemComprovanteDaOrigem
{
    private const ORIGENS = [
        'sida' => 'Dívida ativa da União (PGFN)',
        'fgts' => 'FGTS',
        'previdencia' => 'Previdência',
        'bb' => 'Banco do Brasil',
        'bacen' => 'Bacen',
        'anm' => 'ANM (Agência Nacional de Mineração)',
    ];

    /** Linha de `observacoes` ("CHAVE:valor") → campo do registro. */
    private const OBSERVACOES = [
        'NUMERO_INSCRICAO' => 'inscricao',
        'SITUAÇÃO' => 'situacao',
        'ESTADO' => 'estado_inscricao',
        'EM JUIZO' => 'em_juizo',
        'UF' => 'uf',
    ];

    private const MAX_REGISTROS = 200;

    public function chave(): string
    {
        return 'cadin_nacional';
    }

    protected function idConsulta(string $tipoPessoa): string
    {
        return $tipoPessoa === 'PF'
            ? (string) config('consultas.providers.sollos.consultas.cadin_nacional_pf', '52')
            : (string) config('consultas.providers.sollos.consultas.cadin_nacional_pj', '59');
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cadin_nacional', 0.19);
    }

    public function colunasComprovante(): array
    {
        return [
            'origem' => 'Origem',
            'inscricao' => 'Inscrição',
            'situacao' => 'Situação',
            'data_informacao' => 'Informado em',
            'valor' => 'Valor',
        ];
    }

    protected function origemBase(): string
    {
        return 'Base agregada do CADIN Nacional (fornecedor privado) — não é certidão.';
    }

    protected function mapearSucesso(array $r): array
    {
        $divida = $r['dados']['divida_ativa'] ?? null;

        // Sem o bloco de dívida a origem não respondeu à pergunta — não vender nada consta.
        if (! is_array($divida)) {
            return ['status' => 'INDETERMINADO', 'mensagem' => 'A origem respondeu sem informar a dívida ativa.'];
        }

        $porOrigem = [];
        foreach (self::ORIGENS as $codigo => $rotulo) {
            $valor = $this->numero($divida[$codigo] ?? null);
            if ($valor > 0) {
                $porOrigem[$codigo] = ['rotulo' => $rotulo, 'valor' => $this->moeda($valor), 'valor_numero' => $valor];
            }
        }

        $registros = [];
        foreach ((array) ($divida['detalhes'] ?? []) as $d) {
            if (! is_array($d) || count($registros) >= self::MAX_REGISTROS) {
                continue;
            }
            $codigo = strtolower((string) ($d['origem'] ?? ''));
            $registros[] = array_filter([
                'origem' => self::ORIGENS[$codigo] ?? ($this->texto($d['origem'] ?? null)),
                'data_informacao' => $this->texto($d['data_informacao'] ?? null),
                'valor' => is_numeric($d['valor'] ?? null) ? $this->moeda((float) $d['valor']) : null,
            ] + $this->observacoes((string) ($d['observacoes'] ?? '')), fn ($v) => $v !== null);
        }

        $total = $this->numero($divida['total'] ?? null);
        $consta = $total > 0 || $registros !== [];

        return [
            'status' => $consta ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $consta,
            'total_registros' => count($registros),
            'valor_total' => $this->moeda($total),
            'valor_total_numero' => $total,
            'por_origem' => $porOrigem,
            'registros' => $registros,
            'mensagem' => $consta
                ? 'Consta(m) '.count($registros).' inscrição(ões) em dívida ativa, total de '.$this->moeda($total).'.'
                : 'Nada consta no CADIN Nacional para este documento.',
        ];
    }

    /** @return array<string, string|null> */
    private function observacoes(string $texto): array
    {
        $campos = [];
        foreach (preg_split('/\R/u', $texto) ?: [] as $linha) {
            [$k, $v] = array_pad(explode(':', $linha, 2), 2, null);
            $campo = self::OBSERVACOES[mb_strtoupper(trim((string) $k))] ?? null;
            if ($campo !== null) {
                $campos[$campo] = $this->texto($v);
            }
        }

        return $campos;
    }

    private function numero(mixed $valor): float
    {
        return is_numeric($valor) ? (float) $valor : 0.0;
    }

    private function moeda(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }
}
