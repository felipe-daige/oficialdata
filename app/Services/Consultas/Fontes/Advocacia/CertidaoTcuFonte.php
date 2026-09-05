<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\Concerns\BasesConsultadas;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;

/**
 * TCU — Consulta Consolidada de PJ (`tcu/consolidada-pj`): certidão que verifica, numa chamada,
 * Licitantes Inidôneos (TCU), CNIA/improbidade (CNJ), CEIS e CNEP (Portal da Transparência).
 *
 * 🔴 **BUG CORRIGIDO EM 2026-07-29 — não regredir.** Esta fonte estendia `FonteListaInfoSimples`,
 * que faz `total = count(registros)`. Mas `data[0].certidoes[]` NÃO é uma lista de apontamentos:
 * é uma lista de BASES CONSULTADAS, uma por cadastro, cada uma com o próprio
 * `resultado_consulta`. Com as quatro bases limpas, o normalizer via "4 registros" e devolvia
 * **Positiva** — ou seja, TODA consulta desta fonte acusava o alvo de irregularidade. Confirmado
 * no acervo: os únicos dois `certidao_tcu` existentes tinham "Nada Consta" nas quatro bases e
 * status `Positiva`.
 *
 * O veredito agora é a conjunção das bases (trait `BasesConsultadas`), com a mesma assimetria
 * deliberada da CGU CNC: base ilegível não acusa ninguém — vira `nao_classificada`.
 *
 * Contrato: `docs/provedores/infosimples/README.md` §4.4 e §5.9.
 */
class CertidaoTcuFonte extends FonteCertidaoInfoSimples
{
    use BasesConsultadas;

    public function chave(): string
    {
        return 'certidao_tcu';
    }

    public function slug(): string
    {
        return 'tcu/consolidada-pj';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.certidao_tcu', 1.00);
    }

    protected function mapearSucesso(array $data): array
    {
        $itens = [];
        foreach (['certidoes', 'consultas', 'bases_dados_consultas'] as $chave) {
            if (is_array($data[$chave] ?? null)) {
                $itens = $data[$chave];
                break;
            }
        }

        $c = $this->classificarBases($itens, 'resultado_consulta', [
            'emissor', 'descricao', 'resultado_consulta', 'observacao', 'certidao_orgao_original_url',
        ]);

        // A resposta observada não traz `conseguiu_emitir_certidao_negativa`; quando não vier, o
        // veredito sai só das bases (todas limpas = Negativa; alguma ilegível = INDETERMINADO).
        $conseguiuEmitir = array_key_exists('conseguiu_emitir_certidao_negativa', $data)
            ? (bool) $data['conseguiu_emitir_certidao_negativa']
            : null;

        return [
            'status' => $this->statusConsolidado($c, $conseguiuEmitir),
            'certidao_codigo' => $data['codigo_controle'] ?? $data['certidao_codigo'] ?? null,
            'emissao_data' => $data['emissao_data'] ?? $data['data_emissao'] ?? null,
            'data_validade' => $data['data_validade'] ?? $data['validade_data'] ?? null,
            'conseguiu_emitir' => $conseguiuEmitir,
            'bases_consultadas' => $c['bases'],
            'total_bases' => count($c['bases']),
            'bases_com_apontamento' => $c['apontamentos'],
            'bases_nao_classificadas' => $c['nao_classificadas'],
            'mensagem' => $data['mensagem'] ?? $this->resumo($c),
        ];
    }

    /** A origem não devolve frase pronta: compõe uma equivalente à das demais certidões. */
    private function resumo(array $c): string
    {
        $total = count($c['bases']);

        if ($c['apontamentos'] !== []) {
            return 'Consta apontamento em '.count($c['apontamentos']).' de '.$total
                .' base(s) consultada(s): '.implode(', ', $c['apontamentos']).'.';
        }

        if ($c['nao_classificadas'] !== []) {
            return 'Não foi possível concluir: '.count($c['nao_classificadas']).' de '.$total
                .' base(s) não retornaram resultado legível ('.implode(', ', $c['nao_classificadas']).').';
        }

        return "Nada consta nas {$total} bases consultadas (TCU, CNJ, CEIS e CNEP).";
    }
}
