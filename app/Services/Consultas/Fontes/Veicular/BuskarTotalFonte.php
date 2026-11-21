<?php

namespace App\Services\Consultas\Fontes\Veicular;

use App\Services\Consultas\Fontes\FonteAppConsultaAiBase;

/**
 * BUSKAR TOTAL (AppConsultaAi `veicular/buskar-total`, entrada por PLACA): dossiê veicular completo.
 * Lê o bloco já normalizado `data.organizado`. Expõe chassi/renavam e proprietário porque é o
 * dossiê pago. Seção ausente fica `null` (a origem não disse nada), nunca `false`; cada seção
 * traz sua `situacao` (`com_registro`/`nada_consta`/`nao_incluido`). Fora de venda: não está em
 * `advocacia.fontes_publicas_liberadas`.
 */
class BuskarTotalFonte extends FonteAppConsultaAiBase
{
    public function chave(): string
    {
        return 'veicular_buskar_total';
    }

    public function slug(): string
    {
        return 'veicular/buskar-total';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.veicular_buskar_total', 25.00);
    }

    protected function entrada(): string
    {
        return self::ENTRADA_PLACA;
    }

    protected function lerOrganizado(): bool
    {
        return true;
    }

    protected function mapearSucesso(array $o): array
    {
        $res = $this->secao($o, 'resultado');
        $v = $this->secao($o, 'veiculo');
        if ($res === null && $v === null) {
            return ['status' => 'INDETERMINADO', 'mensagem' => 'A origem respondeu sem dados do dossiê.'];
        }

        $motivos = [];
        foreach (is_array($res['motivos'] ?? null) ? $res['motivos'] : [] as $m) {
            $motivos[] = is_array($m)
                ? ['gravidade' => $this->texto($m['gravidade'] ?? null), 'descricao' => $this->texto($m['descricao'] ?? null)]
                : $this->texto($m);
        }

        $prop = $this->secao($o, 'proprietario');
        $registros = [];
        foreach (is_array($prop['registros'] ?? null) ? $prop['registros'] : [] as $r) {
            if (! is_array($r)) {
                continue;
            }
            $registros[] = [
                'nome' => $this->texto($r['nome'] ?? null),
                'documento' => $this->texto($r['documento'] ?? null),
                'municipio' => $this->texto($r['municipio'] ?? null),
                'uf' => $this->texto($r['uf'] ?? null),
            ];
        }

        $deb = $this->secao($o, 'debitos');
        $rest = $this->secao($o, 'restricoes');
        $leilao = $this->secao($o, 'leilao');
        $sin = $this->secao($o, 'sinistro');
        $rf = $this->secao($o, 'roubo_furto');
        $rj = $this->secao($o, 'renajud');
        $ri = $this->secao($o, 'renainf');
        $rc = $this->secao($o, 'recall');
        $vm = $this->secao($o, 'valor_mercado');

        $ind = isset($o['indicadores_acesos']) && is_array($o['indicadores_acesos'])
            ? array_values(array_filter(array_map(fn ($i) => $this->texto($i), $o['indicadores_acesos'])))
            : null;

        return [
            'status' => 'Positiva',
            'resultado' => $res === null ? null : [
                'selo' => $this->texto($res['selo'] ?? null),
                'titulo' => $this->texto($res['titulo'] ?? null),
                'resumo' => $this->texto($res['resumo'] ?? null),
                'motivos' => $motivos,
            ],
            'veiculo' => $v === null ? null : [
                'placa' => $this->texto($v['placa'] ?? null),
                'marca_modelo' => $this->texto($v['marca_modelo'] ?? null),
                'ano_fabricacao' => $this->texto($v['ano_fabricacao'] ?? null),
                'ano_modelo' => $this->texto($v['ano_modelo'] ?? null),
                'ano' => $this->texto($v['ano_modelo'] ?? $v['ano_fabricacao'] ?? null),
                'cor' => $this->texto($v['cor'] ?? null),
                'combustivel' => $this->texto($v['combustivel'] ?? null),
                'chassi' => $this->texto($v['chassi'] ?? null),
                'renavam' => $this->texto($v['renavam'] ?? null),
                'municipio' => $this->texto($v['municipio'] ?? null),
                'uf' => $this->texto($v['uf'] ?? null),
                'situacao_cadastral' => $this->texto($v['situacao_cadastral'] ?? null),
            ],
            'proprietario' => $prop === null ? null : [
                'situacao' => $this->texto($prop['situacao'] ?? null),
                'registros' => $registros,
            ],
            'restricoes' => $rest,
            'debitos' => $deb === null ? null : [
                'situacao' => $this->texto($deb['situacao'] ?? null),
                'total_centavos' => $deb['total_centavos'] ?? null,
                'itens' => is_array($deb['itens'] ?? null) ? $deb['itens'] : [],
            ],
            'leilao' => $leilao === null ? null : [
                'situacao' => $this->texto($leilao['situacao'] ?? null),
                'nota_danos' => $leilao['nota_danos'] ?? null,
                'perfil_seguro' => $leilao['perfil_seguro'] ?? null,
                'ocorrencias' => is_array($leilao['ocorrencias'] ?? null) ? $leilao['ocorrencias'] : [],
            ],
            'sinistro' => $sin,
            'roubo_furto' => $rf,
            'renajud' => $rj,
            'renainf' => $ri,
            'recall' => $rc,
            'valor_mercado' => $vm,
            'indicadores_acesos' => $ind,
        ];
    }

    /** Seção do dossiê como array, ou `null` quando a origem não a trouxe. */
    private function secao(array $o, string $chave): ?array
    {
        return is_array($o[$chave] ?? null) && $o[$chave] !== [] ? $o[$chave] : null;
    }
}
