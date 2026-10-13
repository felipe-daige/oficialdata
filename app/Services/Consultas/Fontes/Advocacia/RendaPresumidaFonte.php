<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteSollosBase;
use App\Support\Consultas\ExigeDeposito;

/**
 * Renda presumida e classe econômica — Sollos #83 (só CPF, R$ 0,12).
 *
 * Medida em 2026-10-07 em três CPFs (docs/provedores/sollos/smokes.md): só um trouxe dado (classe
 * `A`, renda presumida e familiar, fonte de renda, profissão). Os outros dois voltaram `success`,
 * COBRADOS, com classe `X` e renda nula — a base não cobre todo CPF. Esse vazio é "sem informação"
 * (`Negativa`), nunca renda zero: `renda_familiar: "0"` no vazio não é dado.
 *
 * Os valores vêm como texto sem centavos (`"28161"`) e passam pelo `reais()` da base. Fonte de
 * renda e profissão ficam como a origem escreve (caixa alta, sem acento): não há original para
 * recuperar a grafia.
 *
 * Minimização: a `sintese` (nome, CPF, RG, sexo, mãe) é descartada.
 */
class RendaPresumidaFonte extends FonteSollosBase implements FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'renda_presumida';
    }

    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo)
            && $this->tipoPessoa($alvo) === 'PF'
            && ! ExigeDeposito::bloqueada($this->chave(), isset($alvo['user_id']) ? (int) $alvo['user_id'] : null);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return ExigeDeposito::bloqueada($this->chave(), isset($alvo['user_id']) ? (int) $alvo['user_id'] : null)
            ? ExigeDeposito::MOTIVO
            : 'Esta consulta é só para CPF.';
    }

    protected function idConsulta(string $tipoPessoa): string
    {
        return (string) config('consultas.providers.sollos.consultas.renda_presumida', '83');
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.renda_presumida', 0.12);
    }

    public function colunasComprovante(): array
    {
        return [];
    }

    protected function origemBase(): string
    {
        return 'Informação de bureau de crédito (base privada). Não é certidão e não substitui a consulta '
            .'formal ao SPC/Serasa/Boa Vista.';
    }

    protected function mapearSucesso(array $r): array
    {
        $renda = $r['renda'] ?? null;
        if (! is_array($renda) && ! array_key_exists('classe_economica', $r)) {
            return ['status' => 'INDETERMINADO', 'mensagem' => 'A origem respondeu sem informar a renda.'];
        }
        $renda = (array) $renda;

        $classe = strtoupper((string) $this->texto($r['classe_economica'] ?? null));
        $classe = in_array($classe, ['', 'X'], true) ? null : $classe;
        $presumida = $this->valor($renda['renda_presumida'] ?? null);
        $familiar = $this->valor($renda['renda_familiar'] ?? null);

        if ($classe === null && $presumida === null && $familiar === null) {
            return [
                'status' => 'Negativa',
                'nada_consta' => true,
                'mensagem' => 'A base não tem renda estimada para este CPF.',
            ];
        }

        return array_filter([
            'status' => 'Positiva',
            'nada_consta' => false,
            'classe_economica' => $classe,
            'renda_presumida' => $presumida,
            'renda_familiar' => $familiar,
            'fonte_renda' => $this->texto($renda['fonte_renda'] ?? null),
            'profissao' => $this->texto($r['profissao'] ?? null),
            'mensagem' => 'Renda e classe econômica são estimativa da origem, não comprovação de renda.',
        ], fn ($v) => $v !== null);
    }

    /** Valor positivo em reais, ou null — zero no vazio da origem não é renda. */
    private function valor(mixed $v): ?string
    {
        $texto = $this->texto($v);

        return $texto !== null && (float) str_replace(',', '.', $texto) > 0 ? $this->reais($texto) : null;
    }
}
