<?php

namespace App\Services\Analista;

use App\Models\AssistenteConversa;
use App\Models\AssistenteMensagem;
use App\Models\AssistentePedido;
use App\Models\ContatoMarketing;
use App\Models\EventoUso;
use App\Models\ParecerUso;
use App\Models\SuporteAtendimento;
use App\Models\SuporteMensagem;
use App\Models\User;
use App\Models\UsuarioEstado;
use App\Services\SaldoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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
            ->when($visitantes->isNotEmpty(), fn ($q) => $q->orWhere(fn ($o) => $o->whereNull('user_id')->whereIn('visitante_id', $visitantes)))
            ->delete();
        ParecerUso::where('user_id', $user->id)->delete();
        // UPDATE, não DELETE: a linha prova que a pessoa já foi abordada (anti-objetivo: oferecer duas
        // vezes), e sem a anotação livre não carrega dado pessoal.
        ContatoMarketing::where('user_id', $user->id)->update(['anotacao' => null]);
        UsuarioEstado::where('user_id', $user->id)->delete();
        // Assistente: o texto digitado é a conversa da pessoa (inclui documentos de terceiros) e o pedido
        // mascarado é o corpus dela. `users` é anonimizado, nunca apagado, então o cascade das FKs não dispara:
        // as mensagens saem junto com a conversa.
        $this->limparSuporte($user);
        AssistentePedido::where('ator_id', $user->id)->delete();
        AssistenteConversa::doAtor($user->id)->delete();

        // O crédito de campanha mora na conta DONA. Anonimizar um assento não pode expirar o
        // crédito do dono: só quem é o próprio dono expira o que está na sua coluna.
        if ($user->accountOwner()->is($user)) {
            $this->saldo->expirarCreditoCampanha($user, forcar: true);
        }
    }

    /**
     * Exportação COMPLETA (art. 18): sem janela e sem teto. A memória é contida lendo colunas
     * explícitas sem hidratar models (`toBase`). Linhas de visitante NÃO são exportadas: um
     * navegador compartilhado pode ter rastro de terceiro (exporta-se com cautela, apaga-se com
     * generosidade).
     *
     * @return array{eventos: list<array<string,mixed>>, pareceres: list<array<string,mixed>>, estados: list<array<string,mixed>>, contatos: list<array<string,mixed>>, assistente: list<array<string,mixed>>, pedidos_assistente: list<array<string,mixed>>}
     */
    public function exportar(User $user): array
    {
        $iso = fn ($v) => $v === null ? null : \Illuminate\Support\Carbon::parse($v)->toIso8601String();

        return [
            'eventos' => EventoUso::where('user_id', $user->id)->orderBy('criado_em')
                ->toBase()->get(['tipo', 'tela', 'duracao_ms', 'contexto', 'criado_em'])
                ->map(fn ($e) => [
                    'tipo' => $e->tipo, 'tela' => $e->tela, 'duracao_ms' => $e->duracao_ms,
                    'contexto' => $e->contexto === null ? null : json_decode($e->contexto, true),
                    'em' => $iso($e->criado_em),
                ])->all(),
            'pareceres' => ParecerUso::where('user_id', $user->id)->orderBy('created_at')
                ->toBase()->get(['estado', 'texto', 'acao_proposta', 'valor_proposto', 'mensagem_proposta', 'decisao', 'decidido_em', 'created_at'])
                ->map(fn ($p) => [
                    'estado' => $p->estado, 'texto' => $p->texto, 'acao_proposta' => $p->acao_proposta,
                    'valor_proposto' => $p->valor_proposto, 'mensagem_proposta' => $p->mensagem_proposta,
                    'decisao' => $p->decisao, 'decidido_em' => $iso($p->decidido_em), 'em' => $iso($p->created_at),
                ])->all(),
            'estados' => UsuarioEstado::where('user_id', $user->id)->orderBy('entrou_em')
                ->toBase()->get(['estado', 'motivo', 'entrou_em', 'saiu_em'])
                ->map(fn ($s) => [
                    'estado' => $s->estado, 'motivo' => $s->motivo === null ? null : json_decode($s->motivo, true),
                    'entrou_em' => $iso($s->entrou_em), 'saiu_em' => $iso($s->saiu_em),
                ])->all(),
            'contatos' => ContatoMarketing::where('user_id', $user->id)->orderBy('contatado_em')
                ->toBase()->get(['canal', 'resultado', 'anotacao', 'contatado_em'])
                ->map(fn ($c) => [
                    'canal' => $c->canal, 'resultado' => $c->resultado, 'anotacao' => $c->anotacao, 'em' => $iso($c->contatado_em),
                ])->all(),
            // Conversas do assistente com as mensagens (texto digitado e respostas) em ordem.
            'assistente' => AssistenteConversa::doAtor($user->id)->orderBy('id')
                ->toBase()->get(['id', 'titulo', 'encerrada_em', 'created_at'])
                ->map(fn ($c) => [
                    'titulo' => $c->titulo, 'em' => $iso($c->created_at), 'encerrada_em' => $iso($c->encerrada_em),
                    'mensagens' => AssistenteMensagem::where('conversa_id', $c->id)->orderBy('id')
                        ->toBase()->get(['papel', 'texto', 'incompleta', 'created_at'])
                        ->map(fn ($m) => ['papel' => $m->papel, 'texto' => $m->texto, 'incompleta' => (bool) $m->incompleta, 'em' => $iso($m->created_at)])->all(),
                ])->all(),
            'pedidos_assistente' => AssistentePedido::where('ator_id', $user->id)->orderBy('id')
                ->toBase()->get(['texto_mascarado', 'intencao', 'produto', 'created_at'])
                ->map(fn ($p) => [
                    'texto' => $p->texto_mascarado, 'intencao' => $p->intencao, 'produto' => $p->produto, 'em' => $iso($p->created_at),
                ])->all(),
        ];
    }

    /**
     * O Suporte guarda o que o titular escreveu e anexou: o texto vira aviso de remoção (ficam data,
     * categoria e situação) e o anexo sai do disco, que nem o cascade apaga. O arquivo só depois do
     * commit: rollback não pode deixar a linha apontando para um arquivo que já sumiu.
     */
    private function limparSuporte(User $user): void
    {
        $atendimentos = SuporteAtendimento::query()
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('titular_id', $user->id));
        $mensagens = SuporteMensagem::whereIn('atendimento_id', (clone $atendimentos)->select('id'));
        $arquivos = (clone $mensagens)->whereNotNull('anexo')->pluck('anexo')->all();

        // `toBase` preserva o `updated_at`: anonimizar não é movimento no atendimento.
        $removido = 'Removido a Pedido do Titular';
        (clone $mensagens)->toBase()->update(['texto' => $removido, 'anexo' => null, 'anexo_nome' => null]);
        $atendimentos->toBase()->update(['assunto' => $removido]);

        if ($arquivos !== []) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($arquivos));
        }
    }
}
