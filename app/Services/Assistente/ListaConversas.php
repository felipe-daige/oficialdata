<?php

namespace App\Services\Assistente;

use App\Models\AssistenteConversa;
use App\Models\User;

/**
 * A lista da gaveta: conversas visíveis de um ATOR, da mais ativa para a mais antiga.
 *
 * Leitura local e gratuita — não entra no teto diário de mensagens, que conta turno pago, não navegação.
 */
class ListaConversas
{
    public const POR_PAGINA = 20;

    private const MAX_BUSCA = 80;

    public function __construct(private HistoricoConversa $historico) {}

    /**
     * @return array{itens: list<array{id:int,titulo:string,atualizada_em:string,corrente:bool}>, proxima_pagina: ?string}
     */
    public function pagina(User $ator, ?string $busca = null, ?string $cursor = null, int $porPagina = self::POR_PAGINA): array
    {
        $query = AssistenteConversa::doAtor($ator->id)->naoArquivada()
            // Conversa sem título é a que o `index` cria a cada visita e que nenhum turno chegou a nomear.
            // Fora da lista: linha sem nome não é alcançável pela busca por título nem útil para a pessoa.
            ->whereNotNull('titulo')
            ->orderByDesc('updated_at')->orderByDesc('id');

        if (is_string($busca) && trim($busca) !== '') {
            $termo = mb_substr(trim($busca), 0, self::MAX_BUSCA);
            // `%` e `_` são curingas do ILIKE: sem escapar, buscar "%" lista tudo e "_" casa qualquer caractere.
            $escapado = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $termo);
            $query->whereRaw('titulo ILIKE ? ESCAPE \'\\\'', ['%'.$escapado.'%']);
        }

        if (($par = $this->decodificar($cursor)) !== null) {
            // Cursor pelo PAR (updated_at, id), não offset: conversa tocada entre duas páginas reordena a lista,
            // e o offset devolveria item repetido ou engoliria um.
            $query->whereRaw('(updated_at, id) < (?, ?)', [$par[0], $par[1]]);
        }

        $linhas = $query->limit($porPagina + 1)->get(['id', 'titulo', 'updated_at']);
        $temMais = $linhas->count() > $porPagina;
        $pagina = $linhas->take($porPagina);
        $correnteId = $this->historico->correnteDe($ator)?->id;

        return [
            'itens' => $pagina->map(fn (AssistenteConversa $c) => [
                'id' => (int) $c->id,
                'titulo' => (string) $c->titulo,
                'atualizada_em' => $c->updated_at?->toIso8601String(),
                'corrente' => (int) $c->id === $correnteId,
            ])->values()->all(),
            'proxima_pagina' => $temMais && ($ultima = $pagina->last()) ? $this->codificar($ultima) : null,
        ];
    }

    private function codificar(AssistenteConversa $c): string
    {
        return base64_encode($c->updated_at->format('Y-m-d H:i:s.u').'|'.$c->id);
    }

    /** @return array{0: string, 1: int}|null */
    private function decodificar(?string $cursor): ?array
    {
        if (! is_string($cursor) || $cursor === '') {
            return null;
        }
        $cru = base64_decode($cursor, true);
        if ($cru === false || ! str_contains($cru, '|')) {
            return null;
        }
        [$data, $id] = explode('|', $cru, 2);
        if (! ctype_digit($id) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(\.\d+)?$/', $data) !== 1) {
            return null;
        }

        return [$data, (int) $id];
    }
}
