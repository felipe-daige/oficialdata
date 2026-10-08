<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteSollosBase;

/**
 * Protestos em cartório, base NACIONAL, **SEM a data dos protestos** — Sollos #39 (CPF) / #40
 * (CNPJ), "Protesto Nacional Provedor 01", R$ 0,28.
 *
 * Entrega quantidade, valor total, cartórios (nome, endereço, telefone) e o valor de cada título.
 * **A data a origem devolve como "NAO DIVULGADO"** (medido em 2026-10-07) — quem precisa da data
 * compra a irmã `protestos` (Sollos #217, R$ 1,80), que responde o MESMO conjunto com data. A
 * vitrine diz isso no nome do card; o relatório R1 roda esta primeiro e só busca a irmã quando
 * esta dá positivo.
 *
 * ⚠️ Fonte de DESCOBERTA, sem comprovante da origem e sem credor/apresentante (vazios, medido).
 * Nada consta é cobrado pela Sollos (medido): por isso o R1 não roda a irmã de R$ 1,80 à toa.
 */
class ProtestosResumoFonte extends FonteSollosBase implements FonteSemComprovanteDaOrigem
{
    private const MAX_TITULOS = 200;

    public function chave(): string
    {
        return 'protestos_resumo';
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo)
            && ! \App\Support\Consultas\ExigeDeposito::bloqueada($this->chave(), isset($alvo['user_id']) ? (int) $alvo['user_id'] : null);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return \App\Support\Consultas\ExigeDeposito::bloqueada($this->chave(), isset($alvo['user_id']) ? (int) $alvo['user_id'] : null)
            ? \App\Support\Consultas\ExigeDeposito::MOTIVO
            : parent::motivoIndisponivel($alvo);
    }

    protected function idConsulta(string $tipoPessoa): string
    {
        return $tipoPessoa === 'PF'
            ? (string) config('consultas.providers.sollos.consultas.protestos_resumo_pf', '39')
            : (string) config('consultas.providers.sollos.consultas.protestos_resumo_pj', '40');
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.protestos_resumo', 0.28);
    }

    public function colunasComprovante(): array
    {
        return [
            'uf' => 'UF',
            'cidade' => 'Município',
            'cartorio' => 'Cartório',
            'valor_protestado' => 'Valor protestado',
        ];
    }

    protected function mapearSucesso(array $r): array
    {
        $resumo = is_array($r['protestoresumo'] ?? null) ? $r['protestoresumo'] : null;
        $lista = is_array($r['protesto'] ?? null) ? $r['protesto'] : null;

        // Sem resumo e sem lista a origem não respondeu à pergunta — não vender nada consta.
        if ($resumo === null && $lista === null) {
            return ['status' => 'INDETERMINADO', 'mensagem' => 'A origem respondeu sem informar a relação de protestos.'];
        }

        $titulos = [];
        $cartorios = [];
        foreach ((array) $lista as $c) {
            if (! is_array($c)) {
                continue;
            }
            $nome = $this->texto($c['nome'] ?? null);
            $cidade = $this->texto($c['cidade'] ?? null);
            $uf = $this->texto($c['uf'] ?? null);
            $cartorios[] = array_filter([
                'uf' => $uf,
                'cidade' => $cidade,
                'cartorio' => $nome,
                'endereco' => $this->texto($c['endereco'] ?? null),
                'telefone' => $this->texto($c['telefone'] ?? null),
                'quantidade' => is_numeric($c['protestos'] ?? null) ? (int) $c['protestos'] : null,
            ], fn ($v) => $v !== null);

            foreach ((array) ($c['protesto'] ?? []) as $t) {
                if (! is_array($t) || count($titulos) >= self::MAX_TITULOS) {
                    continue;
                }
                $titulos[] = array_filter([
                    'uf' => $uf,
                    'cidade' => $cidade,
                    'cartorio' => $nome,
                    'valor_protestado' => $this->reais($t['valorProtestado'] ?? $t['valor'] ?? null),
                ], fn ($v) => $v !== null);
            }
        }

        $total = is_numeric($resumo['totalocorrencias'] ?? null) ? (int) $resumo['totalocorrencias'] : count($titulos);
        $consta = $total > 0;

        return [
            'status' => $consta ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $consta,
            'com_datas' => false,
            'total_registros' => $total,
            'total_titulos' => $total,
            'valor_total' => $this->reais($resumo['valortotal'] ?? null),
            'registros' => $titulos,
            'cartorios' => $cartorios,
            'mensagem' => $consta
                ? "Constam {$total} título(s) protestado(s). Esta consulta não traz a data dos protestos."
                : 'Nada consta para este documento.',
        ];
    }
}
