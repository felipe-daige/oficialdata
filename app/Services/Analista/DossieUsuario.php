<?php

namespace App\Services\Analista;

use App\Models\ConsultaLote;
use App\Models\ContatoMarketing;
use App\Models\EventoUso;
use App\Models\RelatorioPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\FonteRegistry;

/**
 * O que o analista lê sobre UMA pessoa antes de opinar: o rastro dela, resumido.
 *
 * 🔴 Só agregados, chaves de fonte, contagens e valores. Nenhum documento (CPF/CNPJ) de terceiro, nem
 * texto livre digitado por alguém (`anotacao` de contato, `nome_informado` de pedido): o parecer é
 * prosa sobre uma pessoa nomeada e entra na exportação LGPD dela, então o que alimenta o modelo tem
 * de poder ser lido pelo titular sem expor ninguém.
 *
 * O histórico de contato e de crédito concedido está aqui de propósito: sem ele o parecer propõe
 * duas vezes a mesma coisa para a mesma pessoa, que é um anti-objetivo declarado do desenho.
 */
class DossieUsuario
{
    /** Quantos lançamentos recentes do extrato entram; o resto vira só contagem por tipo. */
    public const EXTRATO_MAX = 15;

    /**
     * Rótulo livre (tipo, status) só passa se não parecer documento: com 11 ou mais dígitos, formatado
     * ou não, é descartado. Os valores esperados são palavras curtas; documento ali seria vazamento.
     */
    private static function limpo(mixed $valor): ?string
    {
        $texto = (string) $valor;

        return strlen((string) preg_replace('/\D/', '', $texto)) >= 11 ? null : $texto;
    }

    /** @return array<string,mixed> */
    public static function montar(User $user): array
    {
        $lotes = ConsultaLote::where('user_id', $user->id)->orderBy('created_at')->get(['status', 'fontes_selecionadas', 'creditos_cobrados', 'created_at']);

        $fontes = [];
        $registro = app(FonteRegistry::class);
        foreach ($lotes as $lote) {
            foreach ((array) $lote->fontes_selecionadas as $k => $v) {
                $chave = is_string($v) ? $v : (is_string($k) ? $k : null);
                // Só chave que o catálogo conhece: texto qualquer guardado no lote não chega ao modelo.
                if ($chave !== null && preg_match('/^[a-z0-9_]{1,80}$/', $chave) === 1 && $registro->get($chave) !== null) {
                    $fontes[$chave] = ($fontes[$chave] ?? 0) + 1;
                }
            }
        }
        arsort($fontes);

        $transacoes = SaldoTransacao::where('user_id', $user->id)->orderByDesc('created_at')->orderByDesc('id')->get(['type', 'amount', 'created_at']);

        return [
            'nome' => $user->name,
            'conta_criada_em' => $user->created_at?->toDateString(),
            'saldo_atual' => round((float) $user->credits, 2),
            'extrato' => [
                'recentes' => $transacoes->take(self::EXTRATO_MAX)->map(fn ($t) => [
                    'tipo' => $t->type, 'valor' => round((float) $t->amount, 2), 'em' => $t->created_at?->toDateString(),
                ])->all(),
                'por_tipo' => $transacoes->groupBy('type')->map->count()->all(),
            ],
            'lotes' => [
                'total' => $lotes->count(),
                'por_status' => $lotes->groupBy('status')->filter(fn ($g, $s) => self::limpo($s) !== null)->map->count()->all(),
                'primeiro_em' => $lotes->first()?->created_at?->toDateString(),
                'ultimo_em' => $lotes->last()?->created_at?->toDateString(),
                'valor_cobrado' => round((float) $lotes->sum('creditos_cobrados'), 2),
            ],
            'fontes_escolhidas' => $fontes,
            'pedidos' => RelatorioPedido::where('user_id', $user->id)->orderBy('created_at')
                ->get(['tipo', 'status', 'preco_cobrado', 'composicao', 'created_at'])
                ->map(fn ($p) => [
                    'tipo' => self::limpo($p->tipo), 'status' => self::limpo($p->status),
                    'valor' => $p->isento() ? 0.0 : round((float) $p->preco_cobrado, 2), 'em' => $p->created_at?->toDateString(),
                ])->all(),
            'eventos' => [
                'por_tipo' => EventoUso::where('user_id', $user->id)->selectRaw('tipo, count(*) as n')->groupBy('tipo')->pluck('n', 'tipo')
                    ->filter(fn ($n, $tipo) => self::limpo($tipo) !== null)->all(),
                'ultimo_em' => EventoUso::where('user_id', $user->id)->max('criado_em'),
            ],
            'contatos' => ContatoMarketing::where('user_id', $user->id)->orderBy('contatado_em')
                ->get(['canal', 'resultado', 'contatado_em'])
                ->map(fn ($c) => ['canal' => $c->canal, 'resultado' => $c->resultado, 'em' => $c->contatado_em?->toDateString()])->all(),
            'credito_concedido' => [
                'total' => round((float) $user->credito_campanha_concedido, 2),
                'expirado' => round((float) $user->credito_campanha_expirado, 2),
                'restante' => round((float) $user->credito_campanha_restante, 2),
                'concessoes' => $transacoes->where('type', 'credito_campanha')->map(fn ($t) => [
                    'valor' => round((float) $t->amount, 2), 'em' => $t->created_at?->toDateString(),
                ])->values()->all(),
            ],
        ];
    }
}
