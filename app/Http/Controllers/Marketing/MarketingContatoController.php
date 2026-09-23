<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\ContatoMarketing;
use App\Models\User;
use App\Services\Marketing\MarketingClientesService;
use App\Support\AccountContext;
use App\Support\HoraBr;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Registro manual do contato. O que entra aqui é o DESFECHO — e, quando existe, o combinado de
 * quando voltar a falar — nunca o envio da mensagem em si.
 *
 * O envio em si tem dois caminhos: da ficha ou do split (`origem` em `ficha`/`marketing`) o botão
 * abre o painel de WhatsApp INTERNO (`/app/whatsapp?lead=`), nunca `wa.me` — a mensagem sai pelo
 * nosso próprio painel, com bolha, ack e histórico. De dentro da conversa (`origem=whatsapp`) a
 * mensagem já saiu por lá antes deste registro existir; aqui só se anota o resultado da conversa
 * que acabou de acontecer ali dentro.
 */
class MarketingContatoController extends Controller
{
    /** Atalhos de retorno oferecidos na tela, em dias. `0` = sem retorno marcado. */
    private const RETORNOS = [0, 1, 2, 3, 7, 15, 30];

    public function __construct(private readonly MarketingClientesService $clientes) {}

    public function store(Request $request, int $id)
    {
        // Passa pelo service para herdar a MESMA regra de quem marketing pode tocar — validar o
        // id contra `users` direto deixaria registrar contato em conta de operador.
        abort_if($this->clientes->cliente($id) === null, 404);

        $dados = $request->validate([
            'canal' => ['required', Rule::in(array_keys(ContatoMarketing::CANAIS))],
            'resultado' => ['required', Rule::in(array_keys(ContatoMarketing::RESULTADOS))],
            'anotacao' => ['nullable', 'string', 'max:2000'],
            'contatado_em' => ['nullable', 'date'],
            'retorno_dias' => ['nullable', 'integer', Rule::in(self::RETORNOS)],
            'proximo_contato_em' => ['nullable', 'date'],
            'conversa_id' => ['nullable', 'integer'],
        ], [], [
            'canal' => 'canal',
            'resultado' => 'resultado',
            'anotacao' => 'anotação',
            'contatado_em' => 'data do contato',
            'proximo_contato_em' => 'data do retorno',
        ]);

        // 🔴 O que vem do `datetime-local` é a hora do RELÓGIO DE QUEM DIGITOU (São Paulo), e o
        // banco guarda UTC. Sem o fuso explícito, "falei às 20h" virava 20h UTC — 17h na tela do
        // colega, três horas antes de a conversa ter acontecido.
        $contatadoEm = isset($dados['contatado_em'])
            ? Carbon::parse($dados['contatado_em'], HoraBr::FUSO)->utc()
            : now();

        if ($contatadoEm->isFuture()) {
            return back()->withInput()->withErrors([
                'contatado_em' => 'A data do contato não pode estar no futuro.',
            ]);
        }

        // ATOR, não `$request->user()` — mesma razão do `destroy()`: fora das rotas pessoais o
        // `ResolveAccountContext` troca o usuário resolvido pelo DONO da conta, e o botão
        // "Remover" do painel autoriza pelo ator. Escrever o dono aqui produzia um registro que o
        // próprio autor não conseguia apagar.
        // 🔴 `autor_id` é o ATOR desde 2026-09-23. Registros anteriores a essa data carregam o
        // DONO da conta (era `$request->user()->id`, já substituído pelo middleware) — não há
        // como saber quem digitou de fato, então NÃO foram reescritos. A tabela guarda as duas
        // eras de propósito; não inferir autoria antiga a partir do dono.
        ContatoMarketing::create([
            'user_id' => $id,
            'autor_id' => $this->ator()->id,
            'canal' => $dados['canal'],
            'resultado' => $dados['resultado'],
            'anotacao' => $dados['anotacao'] ?? null,
            'contatado_em' => $contatadoEm,
            'proximo_contato_em' => $this->retorno($dados),
        ]);

        return $this->voltar($request, $id, 'Contato registrado.');
    }

    /**
     * Só o autor apaga o próprio registro (o admin apaga qualquer um). Registro de conversa é
     * memória compartilhada: deixar um colega apagar o que o outro anotou perde o histórico sem
     * ninguém saber por quê.
     */
    public function destroy(Request $request, int $id, ContatoMarketing $contato)
    {
        abort_if((int) $contato->user_id !== $id, 404);

        // ATOR, não `$request->user()`: fora das rotas pessoais o `ResolveAccountContext` troca
        // o usuário resolvido pelo DONO da conta, e `painel-lead.blade.php` já decide o botão
        // "Remover" pelo ator (mesmo fallback de `WhatsappController::ator()`). Autorizar aqui
        // pelo dono divergia da view nos dois sentidos: registro do ator via o botão e batia 403
        // ao clicar; registro criado por `store()` (que grava `autor_id` do dono) escondia o
        // botão do próprio ator que poderia apagá-lo.
        $ator = $this->ator();
        abort_if(! $ator->is_admin && (int) $contato->autor_id !== (int) $ator->id, 403);

        $contato->delete();

        return $this->voltar($request, $id, 'Registro de contato removido.');
    }

    /**
     * Quem está operando de fato. Mesmo fallback de `WhatsappController::ator()` — este
     * controller também é alcançado por rotas `/app/marketing/*`, onde `ResolveAccountContext`
     * substitui `$request->user()` pelo dono da conta.
     */
    private function ator(): ?User
    {
        return app()->bound(AccountContext::class) ? app(AccountContext::class)->actor() : Auth::user();
    }

    /**
     * Quando voltar a falar. O atalho em dias vence a data digitada — quem clicou "em 3 dias"
     * depois de ter aberto o calendário está corrigindo a escolha, não somando outra.
     *
     * 09h de São Paulo, e não a hora do clique: retorno marcado às 23h vence às 23h, quando
     * ninguém está trabalhando, e some da fila do dia seguinte antes de alguém abrir a tela.
     */
    private function retorno(array $dados): ?Carbon
    {
        $dias = (int) ($dados['retorno_dias'] ?? 0);

        // Lead encerrado não tem retorno: "virou cliente" ou "não tem interesse" sai da fila, e
        // um retorno pendurado ali reapareceria como trabalho a fazer para sempre.
        if (in_array($dados['resultado'], ContatoMarketing::RESULTADOS_ENCERRADOS, true)) {
            return null;
        }

        if ($dias > 0) {
            return Carbon::now(HoraBr::FUSO)->addDays($dias)->setTime(9, 0)->utc();
        }

        if (! empty($dados['proximo_contato_em'])) {
            return Carbon::parse($dados['proximo_contato_em'], HoraBr::FUSO)->utc();
        }

        return null;
    }

    /**
     * Volta para onde o registro foi feito, com o mesmo filtro quando aplicável — quem registra em
     * série não quer ser jogado numa ficha a cada anotação. Os filtros são relidos do request e
     * remontados pela rota nomeada: nada de `redirect()->to($request->input('voltar'))`, que é um
     * open redirect esperando um forjador de formulário.
     */
    private function voltar(Request $request, int $id, string $status)
    {
        // Registro feito de dentro do chat volta para o chat. A URL é remontada pela rota
        // nomeada a partir de um id validado — nunca `redirect()->to($request->input(...))`,
        // que é um open redirect esperando um forjador de formulário.
        if ($request->input('origem') === 'whatsapp' && $request->filled('conversa_id')) {
            return redirect()->route('app.whatsapp.index', ['conversa' => (int) $request->input('conversa_id')])
                ->with('status', $status);
        }

        // Registro feito no split volta para o split, com o mesmo lead aberto e os mesmos
        // filtros: quem trabalha a fila não quer ser jogado numa página de ficha a cada anotação.
        if ($request->input('origem') === 'marketing') {
            return redirect()->route(
                'app.marketing.index',
                array_merge(
                    $request->only(['q', 'situacao', 'dias', 'ordenar', 'persona', 'page']),
                    ['lead' => $id]
                )
            )->with('status', $status);
        }

        return redirect()->route('app.marketing.clientes.show', $id)->with('status', $status);
    }
}
