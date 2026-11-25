<?php

namespace App\Services\Api\BuscaNacional;

use App\Models\ConsultaLote;
use App\Support\Cnpj;
use App\Support\Documento;

/**
 * As buscas nacionais da MESMA empresa (raiz do CNPJ) na mesma conta, lado a lado: cada filial é uma busca
 * própria, e o cliente quer saber o total da empresa. Cada processo conta uma vez (o número CNJ), como em
 * {@see ResultadoBuscaNacional}. Só lê. docs/produtos/consulta-cnpj/filiais.md
 */
class EmpresaBuscaNacional
{
    private const MAX = 20;

    public function __construct(private readonly ResultadoBuscaNacional $resultado) {}

    /**
     * `null` = busca de CPF ou empresa com uma busca só.
     *
     * @return array{estabelecimentos: list<array<string, mixed>>, unicos: ?int, nao_listados: int}|null
     */
    public function montar(ConsultaLote $lote): ?array
    {
        $documento = (string) Documento::normalizar((string) ($lote->resultado_resumo['busca_nacional']['documento'] ?? ''));
        if (strlen($documento) !== 14) {
            return null;
        }

        // A mais recente de cada CNPJ: refazer a busca de um estabelecimento não pode contar duas vezes.
        $lotes = ConsultaLote::where('user_id', $lote->user_id)
            ->whereNotNull('resultado_resumo->busca_nacional')
            ->where('resultado_resumo->busca_nacional->documento', 'like', substr($documento, 0, 8).'%')
            ->where('status', '!=', ConsultaLote::STATUS_ERRO)
            ->orderByDesc('id')->limit(self::MAX * 3)->get()
            ->unique(fn (ConsultaLote $l) => (string) ($l->resultado_resumo['busca_nacional']['documento'] ?? ''))
            ->take(self::MAX);

        if ($lotes->count() < 2) {
            return null;
        }

        $numeros = [];
        $naoListados = 0;
        $todosProntos = true;
        $estabelecimentos = [];
        foreach ($lotes->sortBy(fn (ConsultaLote $l) => (string) $l->resultado_resumo['busca_nacional']['documento']) as $l) {
            $doc = (string) $l->resultado_resumo['busca_nacional']['documento'];
            $pronto = $l->status === ConsultaLote::STATUS_CONCLUIDO;
            $total = null;
            if ($pronto) {
                $r = $this->resultado->montar($l);
                $total = (int) $r['total'];
                $naoListados += (int) $r['nao_listados'];
                foreach ($r['processos'] as $p) {
                    if (! ($p['so_bndt'] ?? false) && filled($p['numero'] ?? null)) {
                        $numeros[$p['numero']] = true;
                    }
                }
            } else {
                $todosProntos = false;
            }
            $estabelecimentos[] = [
                'lote_id' => $l->id,
                'documento' => Cnpj::formatar($doc),
                'matriz' => ! Cnpj::ehFilial($doc),
                'pronto' => $pronto,
                'total' => $total,
                'atual' => $l->id === $lote->id,
            ];
        }

        return [
            'estabelecimentos' => $estabelecimentos,
            'unicos' => $todosProntos ? count($numeros) : null,
            'nao_listados' => $naoListados,
        ];
    }
}
