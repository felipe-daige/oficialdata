<?php

namespace App\Services\Relatorios;

/** Recorte do bureau já arquivado. Não consulta origem nem entrega contatos à IA/PDF. */
class CreditoRelatorio
{
    public function __construct(private LeitorResultados $leitor) {}

    public function ler(array $dados, string $tipoPessoa): array
    {
        $chave = $tipoPessoa === 'PF' ? 'credito_score_pf' : 'credito_score_pj';
        $credito = $this->recortar($dados, $chave, ['score', 'score_faixa', 'total_registros', 'valor_total']);
        $b = $this->leitor->bloco($dados, $chave) ?? [];
        $credito['negativacoes'] = match (mb_strtolower((string) ($b['status'] ?? ''))) {
            'positiva' => 'Apontamentos informados',
            'negativa' => 'Sem negativações na base consultada',
            default => 'Indeterminado: negativações não informadas',
        };
        $credito['registros'] = array_values(array_map(
            fn ($r) => array_intersect_key((array) $r, array_flip(['informante', 'data_debito', 'data_disponibilizacao', 'praca', 'uf', 'valor'])),
            (array) ($b['registros'] ?? []),
        ));
        $renda = $tipoPessoa === 'PF' ? $this->recortar($dados, 'renda_presumida', ['renda_presumida', 'renda_familiar', 'classe_economica']) : null;
        if ($renda !== null) {
            if (in_array(strtoupper((string) ($renda['classe_economica'] ?? '')), ['', 'X'], true)) {
                $renda['classe_economica'] = null;
            }
            foreach (['renda_presumida', 'renda_familiar'] as $campo) {
                if (in_array(trim((string) ($renda[$campo] ?? '')), ['', '0', '0.00', '0,00', 'R$ 0,00'], true)) {
                    $renda[$campo] = null;
                }
            }
        }

        return [
            'score' => $credito,
            'renda' => $renda,
            'cadastro' => $this->recortar($dados, 'cadastro_quod', ['nome', 'data_nascimento', 'data_abertura', 'situacao_origem']),
        ];
    }

    private function recortar(array $dados, string $chave, array $campos): array
    {
        return [
            'chave' => $chave,
            'origem' => 'Bureau de crédito · base privada',
            'em' => $this->leitor->metaDe($dados, $chave)['em'] ?? null,
            'situacao' => $this->leitor->situacao($dados, $chave),
        ] + array_intersect_key($this->leitor->bloco($dados, $chave) ?? [], array_flip($campos));
    }
}
