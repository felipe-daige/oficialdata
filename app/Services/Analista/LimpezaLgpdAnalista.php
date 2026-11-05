<?php

namespace App\Services\Analista;

use App\Models\EventoUso;
use App\Models\ParecerUso;
use App\Models\User;
use App\Models\UsuarioEstado;
use App\Services\SaldoService;

/**
 * O que o Analista de uso sabe de uma pessoa, do ponto de vista da LGPD
 * (docs/plataforma/analista-de-uso.md). Um lugar só, chamado pelos DOIS caminhos de anonimização
 * (`AdminAcaoService::anonimizarUsuario` e `ProcessarExclusoesLgpd`) e pela exportação do titular.
 *
 * O parecer é prosa de IA sobre uma pessoa nomeada e o evento é a navegação dela: dado pessoal em
 * sentido forte. `usuario_estados` é perfilamento (classificação de comportamento, com métricas
 * de gasto e saldo em `motivo`): também entra, nos dois sentidos. O lançamento financeiro
 * (`credit_transactions`) NÃO é tocado: é a trilha fiscal e sobrevive à anonimização.
 */
class LimpezaLgpdAnalista
{
    public function __construct(private readonly SaldoService $saldo) {}

    /** Apaga o rastro do titular e expira o crédito de campanha que ele segura. Rode dentro da transação do chamador. */
    public function anonimizar(User $user): void
    {
        // O rastro anterior ao cadastro: `ColarVisitante` costura o user_id nos eventos, mas o
        // `visitante_id` permanece neles, e o mesmo visitante pode ter linhas posteriores sem
        // user_id (navegou deslogado). Sem apagar por visitante, sobra sessão apontando para
        // alguém real.
        $visitantes = EventoUso::where('user_id', $user->id)->whereNotNull('visitante_id')
            ->distinct()->pluck('visitante_id');

        EventoUso::where('user_id', $user->id)
            ->when($visitantes->isNotEmpty(), fn ($q) => $q->orWhereIn('visitante_id', $visitantes))
            ->delete();
        ParecerUso::where('user_id', $user->id)->delete();
        UsuarioEstado::where('user_id', $user->id)->delete();

        // O crédito de campanha mora na conta DONA. Anonimizar um assento não pode expirar o
        // crédito do dono: só quem é o próprio dono expira o que está na sua coluna.
        if ($user->accountOwner()->is($user)) {
            $this->saldo->expirarCreditoCampanha($user, forcar: true);
        }
    }

    /** @return array{eventos: list<array<string,mixed>>, pareceres: list<array<string,mixed>>, estados: list<array<string,mixed>>} */
    public function exportar(User $user): array
    {
        return [
            'eventos' => EventoUso::where('user_id', $user->id)->orderBy('criado_em')->get()
                ->map(fn ($e) => [
                    'tipo' => $e->tipo, 'tela' => $e->tela, 'duracao_ms' => $e->duracao_ms,
                    'contexto' => $e->contexto, 'em' => optional($e->criado_em)->toIso8601String(),
                ])->all(),
            'pareceres' => ParecerUso::where('user_id', $user->id)->orderBy('created_at')->get()
                ->map(fn ($p) => [
                    'estado' => $p->estado, 'texto' => $p->texto, 'acao_proposta' => $p->acao_proposta,
                    'valor_proposto' => $p->valor_proposto, 'mensagem_proposta' => $p->mensagem_proposta,
                    'decisao' => $p->decisao, 'decidido_em' => optional($p->decidido_em)->toIso8601String(),
                    'em' => optional($p->created_at)->toIso8601String(),
                ])->all(),
            'estados' => UsuarioEstado::where('user_id', $user->id)->orderBy('entrou_em')->get()
                ->map(fn ($s) => [
                    'estado' => $s->estado, 'motivo' => $s->motivo,
                    'entrou_em' => optional($s->entrou_em)->toIso8601String(),
                    'saiu_em' => optional($s->saiu_em)->toIso8601String(),
                ])->all(),
        ];
    }
}
