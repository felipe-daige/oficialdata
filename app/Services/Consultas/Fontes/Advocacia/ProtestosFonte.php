<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteSollosBase;

/**
 * Protestos em cartório, base NACIONAL, **COM a data de cada protesto** — Sollos #217
 * ("Protesto Nacional Completo + Data", R$ 1,80).
 *
 * Irmã SEM data: `protestos_resumo` (`ProtestosResumoFonte`, Sollos #39/#40, R$ 0,28). As duas
 * respondem o mesmo conjunto de títulos — medido no smoke de 2026-10-07: 7 títulos e R$ 72.273,71
 * nas duas — e a diferença que se vende é UMA: **esta traz a data, aquela não**. O nome e a
 * descrição da vitrine dizem isso com todas as letras.
 *
 * 🔴 **Trocou de provedor em 2026-10-07, mantendo a chave `protestos`** (já tinha trocado em
 * 2026-08-27, da InfoSimples para a Direct Data). Motivo: a Direct Data custava R$ 3,50 e ficou
 * desligada; a Sollos entrega o mesmo IEPTB-nacional a R$ 1,80 e com mais detalhe por cartório
 * (nome, endereço, telefone). Kits e lotes antigos continuam apontando para a mesma chave. A
 * implementação Direct Data fica no histórico do git.
 *
 * ⚠️ **Fonte de DESCOBERTA, não de prova.** Sem comprovante da origem; a certidão de protesto se
 * pede no cartório indicado. **Nenhuma variante informa o credor/apresentante** (campos vêm
 * vazios, medido) — não prometer "quem protestou".
 *
 * 📌 `data_vencimento` volta sempre igual a `data_protesto` (medido nos 7 títulos): parece cópia
 * do lado da origem, então só a data do protesto é exibida.
 */
class ProtestosFonte extends FonteSollosBase implements FonteSemComprovanteDaOrigem
{
    /** Teto de títulos aplanados no jsonb; o total real fica em `total_titulos`. */
    private const MAX_TITULOS = 200;

    public function chave(): string
    {
        return 'protestos';
    }

    /** Cenprot Nacional só depois do primeiro depósito — regra em `ExigeDeposito`. */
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

    /** #217 aceita CPF ou CNPJ no mesmo id e no mesmo parâmetro (`cpfCnpj`). */
    protected function idConsulta(string $tipoPessoa): string
    {
        return (string) config('consultas.providers.sollos.consultas.protestos', '217');
    }

    public function params(array $alvo): array
    {
        return ['cpfCnpj' => $this->documento($alvo)];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.protestos', 1.80);
    }

    public function colunasComprovante(): array
    {
        return [
            'uf' => 'UF',
            'cidade' => 'Município',
            'cartorio' => 'Cartório',
            'data_protesto' => 'Data do protesto',
            'valor_protestado' => 'Valor protestado',
        ];
    }

    protected function mapearSucesso(array $r): array
    {
        $titulos = [];
        $cartorios = [];

        foreach ((array) ($r['dados'] ?? []) as $uf) {
            if (! is_array($uf)) {
                continue;
            }
            $sigla = $this->texto($uf['uf'] ?? null);

            foreach ((array) ($uf['cartorios'] ?? []) as $c) {
                if (! is_array($c)) {
                    continue;
                }
                $nome = $this->texto($c['descricao'] ?? null);
                $cidade = $this->texto($c['municipio'] ?? null);
                $cartorios[] = array_filter([
                    'uf' => $sigla,
                    'cidade' => $cidade,
                    'cartorio' => $nome,
                    'endereco' => $this->texto($c['endereco'] ?? null),
                    'telefone' => $this->texto($c['telefone'] ?? null),
                    'quantidade' => is_numeric($c['num_protestos'] ?? null) ? (int) $c['num_protestos'] : null,
                ], fn ($v) => $v !== null);

                foreach ((array) ($c['protesto'] ?? []) as $t) {
                    if (! is_array($t) || count($titulos) >= self::MAX_TITULOS) {
                        continue;
                    }
                    $titulos[] = array_filter([
                        'uf' => $sigla,
                        'cidade' => $cidade,
                        'cartorio' => $nome,
                        'data_protesto' => $this->texto($t['data_protesto'] ?? null),
                        'valor_protestado' => $this->reais($t['valor_protestado'] ?? null),
                    ], fn ($v) => $v !== null);
                }
            }
        }

        // Mais recente primeiro: é o que o leitor precisa ver no topo.
        usort($titulos, fn ($a, $b) => $this->ordem($b['data_protesto'] ?? '') <=> $this->ordem($a['data_protesto'] ?? ''));

        $total = is_numeric($r['num_protestos'] ?? null) ? (int) $r['num_protestos'] : null;
        if ($total === null && $r === []) {
            return ['status' => 'INDETERMINADO', 'mensagem' => 'A origem respondeu sem informar a relação de protestos.'];
        }
        $total ??= count($titulos);
        $consta = $total > 0;

        return [
            'status' => $consta ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $consta,
            'com_datas' => true,
            'total_registros' => $total,
            'total_titulos' => $total,
            'valor_total' => $this->reais($r['valor_total'] ?? null),
            'registros' => $titulos,
            'cartorios' => $cartorios,
            'mensagem' => $consta
                ? "Constam {$total} título(s) protestado(s), com a data de cada protesto."
                : 'Nada consta para este documento.',
        ];
    }

    private function ordem(string $data): int
    {
        return preg_match('#^(\d{2})/(\d{2})/(\d{4})#', $data, $m) ? (int) ($m[3].$m[2].$m[1]) : 0;
    }
}
