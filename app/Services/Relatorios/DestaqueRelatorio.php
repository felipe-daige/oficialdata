<?php

namespace App\Services\Relatorios;

/** Dados de leitura do achado, compartilhados pela tela e pelo PDF; não reclassifica a fonte. */
final class DestaqueRelatorio
{
    public static function de(string $chave, array $bloco): array
    {
        $fatos = [];
        if ($chave === 'cadin_nacional') {
            foreach ((array) ($bloco['registros'] ?? []) as $registro) {
                $partes = [];
                foreach (['inscricao' => 'Inscrição', 'situacao' => 'Situação', 'valor' => 'Valor', 'origem' => 'Origem', 'data_informacao' => 'Data da informação'] as $campo => $rotulo) {
                    if (is_scalar($registro[$campo] ?? null) && (string) $registro[$campo] !== '') {
                        $partes[] = $rotulo.': '.$registro[$campo];
                    }
                }
                if ($partes !== []) {
                    $fatos[] = implode(' · ', $partes);
                }
            }
        }

        return [
            'titulo' => $chave === 'cadin_nacional' ? 'Consta inscrição em dívida ativa' : null,
            'mensagem' => is_string($bloco['mensagem'] ?? null) ? $bloco['mensagem'] : null,
            'valor' => $chave === 'cadin_nacional' && is_string($bloco['valor_total'] ?? null) ? $bloco['valor_total'] : null,
            'fatos' => $fatos,
            'origem' => is_string($bloco['origem_base'] ?? null) ? $bloco['origem_base'] : null,
        ];
    }
}
