<?php

namespace App\Services\Investigacao;

/** Contagem de apresentação: a pasta e sua folha aberta representam o mesmo item. */
final class ResumoDoCaso
{
    /** @return array{empresas: int, bens: int, pessoas: int, documentos: list<string>} */
    public function contar(array $nos): array
    {
        $itens = [];
        foreach ($nos as $no) {
            foreach ($no['grupo']['itens'] ?? [] as $item) {
                $itens[$item['id']] = $item;
            }
        }
        // O nó completo prevalece sobre sua representação reduzida na pasta.
        foreach ($nos as $no) {
            $itens[$no['id']] = $no;
        }

        $contagem = ['empresas' => 0, 'bens' => 0, 'pessoas' => 0];
        $documentos = [];
        foreach ($itens as $no) {
            $estado = $no['estado'] ?? '';
            $pessoaRelacionada = ($no['tipo_informacao'] ?? '') === 'pessoa_relacionada';
            if (in_array($estado, ['grupo', 'consulta', 'manual'], true)
                || ($estado === 'informacao' && ! $pessoaRelacionada)) {
                continue;
            }
            $doc = (string) ($no['documento'] ?? '');
            if ($doc !== '') {
                $documentos[$doc] = $doc;
            }
            // A raiz é o próprio caso, nunca uma entidade ligada a ele: sem esta guarda, a
            // investigação de uma empresa contava "1 empresa" mesmo sem vínculo nenhum (#7).
            if ($estado === 'raiz' || ! empty($no['raiz_provisoria'])) {
                continue;
            }
            if (($no['tipo_pessoa'] ?? '') === 'PJ' || str_starts_with($no['id'], 'pj_')) {
                $contagem['empresas']++;
            } elseif ($estado === 'bem') {
                $contagem['bens']++;
            } elseif ($pessoaRelacionada || ($estado !== 'raiz' && empty($no['raiz_provisoria'])
                && in_array($estado, ['consultavel', 'incompleto'], true))) {
                $contagem['pessoas']++;
            }
        }

        return $contagem + ['documentos' => array_values($documentos)];
    }
}
