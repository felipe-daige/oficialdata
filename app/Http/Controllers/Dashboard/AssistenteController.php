<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessarTurnoAssistenteJob;
use App\Services\Assistente\AcessoAssistente;
use App\Services\Assistente\CanalTurno;
use App\Services\Assistente\CestaConsulta;
use App\Services\Assistente\DescobertaCpf;
use App\Services\Assistente\FerramentasAssistente;
use App\Services\Assistente\HistoricoConversa;
use App\Services\Assistente\ListaConversas;
use App\Services\Assistente\PastasProcessos;
use App\Services\Assistente\PoliticaUso;
use App\Support\AccountContext;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AssistenteController extends Controller
{
    /** Quantas mensagens a tela carrega por vez, na abertura e em cada "carregar anteriores". */
    private const MENSAGENS_POR_PAGINA = 60;

    /** @var array<string, float> preço de tabela por fonte, memorizado durante a leitura do histórico */
    private array $tabela = [];

    /** Apresentação autenticada, sem abrir conversa nem executar ferramentas. */
    public function conhecer(Request $request)
    {
        $view = 'autenticado.assistente.conhecer';

        return $request->ajax() ? view($view) : view('autenticado.layouts.app', ['initialView' => $view]);
    }

    /**
     * Pedido da home: abre conversa NOVA e a tela o envia sozinha (Felipe, 26/11/2026; antes caía na última
     * conversa, com o texto parado na caixa). Só o id vai na URL; o texto viaja por sessão, uma vez só, e
     * quem chama a IA é a tela, pelo mesmo POST do botão de enviar, com os mesmos freios do `PoliticaUso`.
     */
    public function iniciar(Request $request, HistoricoConversa $historico)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        $in = $request->validate(['mensagem' => 'required|string|max:3000']);
        [$ator, $dono] = $this->atorEDono($request);
        $conversa = $historico->nova($ator, $dono);

        return redirect()->route('app.assistente.index', ['conversa' => $conversa->id])
            ->with('assistente_enviar', $in['mensagem']);
    }

    public function index(Request $request, HistoricoConversa $historico)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        [$ator, $dono] = $this->atorEDono($request);
        // Sem `?conversa=`, retoma a de atividade mais recente. Com, abre aquela — o que o modelo recebe de
        // contexto é o que a pessoa vê. Parâmetro presente que não é inteiro positivo é 403, não "ausente":
        // query suja não cai silenciosamente em outra conversa, e 403 (nunca 404) não revela qual id existe.
        $pedida = $this->conversaPedida($request);
        $conversa = $historico->abrir($ator, $pedida, $dono);
        $mensagens = $this->mensagensDaTela($conversa);
        $view = 'autenticado.assistente.index';
        $dados = ['conversaId' => $conversa->id, 'mensagens' => $mensagens,
            'conversaTitulo' => (string) $conversa->titulo, 'atorNome' => $ator->name,
            'mensagensHoje' => RateLimiter::attempts(PoliticaUso::chaveMensagens($ator->id)),
            'mensagensTeto' => app(PoliticaUso::class)->limiteDiario($ator, $dono)['mensagens']];

        return $request->ajax() ? view($view, $dados) : view('autenticado.layouts.app', ['initialView' => $view, ...$dados]);
    }

    public function mensagem(Request $request, HistoricoConversa $historico, PoliticaUso $politica)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        $in = $request->validate(['mensagem' => 'required|string|max:3000', 'conversa_id' => 'nullable|integer']);
        [$ator, $dono] = $this->atorEDono($request);
        // Os freios antes de qualquer efeito: nada é aberto nem enfileirado se recusar. O job repete a guarda.
        $politica->autorizarMensagem($ator, $dono);
        // Conversa de outro ator (ou encerrada) é 403, nunca 404: não revela se o id existe.
        $c = $historico->abrir($ator, isset($in['conversa_id']) ? (int) $in['conversa_id'] : null, $dono);
        // Um turno por conversa: com mais de um `worker-assistente` (abertura de 21/11/2026), dois envios na
        // mesma conversa (outra aba) rodariam em paralelo e o segundo responderia sem ver o primeiro. A tela
        // já trava o botão; esta é a guarda do servidor. Antes de abrir o turno, então nada é consumido.
        abort_if($politica->emVooNaConversa($c->id), 409, 'Há uma resposta em andamento nesta conversa. Aguarde ela terminar.');
        // 🔴 Reabrir aqui, nunca no motor: o job (`handle` e `failed`) e o stream rebuscam a conversa com
        // `whereNull('encerrada_em')`. Se ela chegasse encerrada ao job, o POST já teria queimado uma das
        // mensagens do dia e o turno morreria em silêncio por "conversa inexistente".
        if ($c->encerrada_em !== null) {
            $c->update(['encerrada_em' => null]);
        }
        // Nome da conversa antes de enfileirar: o job pode levar minutos e a gaveta precisa do rótulo agora.
        $historico->nomearSeNecessario($c, $in['mensagem']);
        $turnoId = (string) \Illuminate\Support\Str::uuid();
        $politica->abrirTurno($dono, $turnoId, $c->id);
        // Canal aberto antes do job: o stream de um turno sem canal (inventado ou expirado) termina em erro.
        (new CanalTurno($c->id, $turnoId))->abrir();
        ProcessarTurnoAssistenteJob::dispatch($c->id, $ator->id, $turnoId, $in['mensagem']);

        return response()->json(['conversa_id' => $c->id, 'turno_id' => $turnoId, 'titulo' => (string) $c->titulo]);
    }

    /**
     * Abrir UM grupo do catálogo direto da tela, sem turno de IA. O panorama lista todos os grupos e
     * o clique pinta o cartão daquele — é o que sustenta o teto de um grupo detalhado por turno
     * (`assistente.catalogo_grupos_por_turno`): a pessoa continua alcançando o catálogo inteiro, só
     * não recebe quatro cartões de uma vez.
     *
     * Leitura de config + registry: R$ 0, nenhuma origem tocada, nenhuma mensagem do teto diário
     * consumida, porque não há chamada ao provedor de IA. `orientacao` é texto para o MODELO e sai da
     * resposta, como em `ConversaAssistente` — a tela nunca a mostra.
     */
    public function catalogo(Request $request, FerramentasAssistente $ferramentas)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        $in = $request->validate(['tipo_pessoa' => 'required|in:PF,PJ', 'grupo' => 'required|string|max:60',
            // A UF vem do cartão que o modelo já pintou: clicar num grupo mantém o mesmo recorte
            // de estado da conversa, senão o clique reabriria as fontes dos outros 26 estados.
            'uf' => 'nullable|string|size:2']);

        return response()->json(\Illuminate\Support\Arr::except(
            $ferramentas->executar('catalogo_fontes', $in, $request), ['orientacao']
        ));
    }

    /** A lista da gaveta. Leitura local: nao chama origem, nao cobra, nao conta no teto diario. */
    public function conversas(Request $request, ListaConversas $lista)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        [$ator] = $this->atorEDono($request);
        $in = $request->validate(['busca' => 'nullable|string|max:80', 'cursor' => 'nullable|string|max:120']);

        return response()->json($lista->pagina($ator, $in['busca'] ?? null, $in['cursor'] ?? null));
    }

    /** Renomear é escrita de rótulo: só na própria conversa, nunca em arquivada. */
    public function renomear(Request $request, HistoricoConversa $historico, int $conversa)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        [$ator, $dono] = $this->atorEDono($request);
        $in = $request->validate(['titulo' => 'required|string|max:120']);
        $c = $historico->abrir($ator, $conversa, $dono);
        $c->update(['titulo' => $in['titulo']]);

        return response()->json(['titulo' => $c->titulo]);
    }

    /**
     * "Excluir" da tela: ESCONDE. Grava `arquivada_em` e também `encerrada_em` — só a primeira deixaria a
     * conversa aberta, e a visita seguinte retomaria justamente a que a pessoa acabou de remover da lista.
     * Nada é apagado: mensagens e corpus ficam, e a exclusão de verdade é a do Centro de Privacidade.
     */
    public function arquivar(Request $request, HistoricoConversa $historico, PoliticaUso $politica, int $conversa)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        [$ator, $dono] = $this->atorEDono($request);
        $c = $historico->abrir($ator, $conversa, $dono);
        abort_if($politica->emVooNaConversa($c->id), 409, 'Há uma resposta em andamento nesta conversa. Tente de novo quando ela terminar.');
        $c->update(['arquivada_em' => now(), 'encerrada_em' => $c->encerrada_em ?? now()]);

        return response()->json(['arquivada' => true]);
    }

    /** Página anterior do histórico da conversa aberta: leitura local, não cobra. */
    public function mensagens(Request $request, HistoricoConversa $historico, int $conversa)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        [$ator, $dono] = $this->atorEDono($request);
        $in = $request->validate(['antes_de' => 'nullable|integer|min:1']);
        $c = $historico->abrir($ator, $conversa, $dono);
        $antesDe = isset($in['antes_de']) ? (int) $in['antes_de'] : null;
        $itens = $this->mensagensDaTela($c, $antesDe);
        $maisAntiga = $itens === [] ? null : $c->mensagens()->whereIn('papel', ['usuario', 'assistente'])
            ->when($antesDe !== null, fn ($q) => $q->where('id', '<', $antesDe))
            ->orderByDesc('id')->limit(self::MENSAGENS_POR_PAGINA)->get(['id'])->last()?->id;

        return response()->json([
            'itens' => $itens,
            'tem_mais' => $maisAntiga !== null && $c->mensagens()->whereIn('papel', ['usuario', 'assistente'])
                ->where('id', '<', $maisAntiga)->exists(),
        ]);
    }

    public function confirmar(Request $request, FerramentasAssistente $ferramentas)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        $in = $request->validate(['confirmacao' => 'required|string|size:48', 'confirmado' => 'required|accepted', 'conversa_id' => 'nullable|integer']);

        return response()->json($ferramentas->confirmar($request, $in['confirmacao'], isset($in['conversa_id']) ? (int) $in['conversa_id'] : null));
    }

    /** Clique em "Confirmar pedido" do cartão de liberação da API: registra o pedido, não libera nada. */
    public function apiAcessoConfirmar(Request $request, FerramentasAssistente $ferramentas)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        $in = $request->validate(['confirmacao' => 'required|string|size:48', 'confirmado' => 'required|accepted', 'conversa_id' => 'nullable|integer']);

        return response()->json($ferramentas->confirmarPedidoApi($request, $in['confirmacao'], isset($in['conversa_id']) ? (int) $in['conversa_id'] : null));
    }

    /**
     * Clique em "Consultar selecionadas" ou em "Continuar" no cartão: o mesmo preparo da ferramenta
     * `preparar_consulta`, sem turno de IA. Não consulta nem cobra — devolve o cartão.
     */
    public function consultaPreparar(Request $request, HistoricoConversa $historico, CestaConsulta $cesta)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        [$ator, $dono] = $this->atorEDono($request);
        $in = $request->validate(['conversa_id' => 'nullable|integer', 'alvo_tipo' => 'nullable|string', 'alvo_id' => 'nullable|integer',
            'documento' => 'nullable|string|max:20', 'nome' => 'nullable|string|max:200',
            'fontes' => 'required|array|min:1|max:15', 'fontes.*' => 'string|max:40', 'dados' => 'nullable|array|max:40']);
        $conversa = $historico->abrirAtiva($ator, isset($in['conversa_id']) ? (int) $in['conversa_id'] : null, $dono);
        try {
            return response()->json(Arr::except($cesta->preparar(Arr::except($in, ['conversa_id']), $dono, $conversa), ['orientacao']));
        } catch (ValidationException $e) {
            return response()->json(['message' => (string) collect($e->errors())->flatten()->first()], 422);
        }
    }

    /** Preço do pedido preparado: o que a tela de Consultas mostraria. Não consome o pedido. */
    public function consultaCotar(Request $request, HistoricoConversa $historico, CestaConsulta $cesta)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        [$ator, $dono] = $this->atorEDono($request);
        $in = $request->validate(['confirmacao' => 'required|string|size:48', 'conversa_id' => 'nullable|integer']);
        $conversa = $historico->abrirAtiva($ator, isset($in['conversa_id']) ? (int) $in['conversa_id'] : null, $dono);
        [$status, $corpo] = $cesta->cotar($request, $dono, $conversa, $in['confirmacao']);

        return response()->json($corpo, $status);
    }

    /** O clique que gasta: executa pela mesma porta da tela de Consultas (`CestaConsulta::confirmar`). */
    public function consultaConfirmar(Request $request, HistoricoConversa $historico, CestaConsulta $cesta)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        [$ator, $dono] = $this->atorEDono($request);
        $in = $request->validate(['confirmacao' => 'required|string|size:48', 'confirmado' => 'required|accepted',
            'conversa_id' => 'nullable|integer', 'nome' => 'nullable|string|max:200', 'associacao' => 'nullable|string|max:20',
            'finalidade' => 'nullable|string|max:2000', 'aceite_cartorio' => 'nullable|boolean',
            'total_confirmado' => 'nullable|numeric|min:0']);
        $conversa = $historico->abrirAtiva($ator, isset($in['conversa_id']) ? (int) $in['conversa_id'] : null, $dono);
        [$status, $corpo] = $cesta->confirmar($request, $dono, $conversa, $in['confirmacao'], [
            'nome' => $in['nome'] ?? null, 'associacao' => $in['associacao'] ?? null,
            'finalidade' => $in['finalidade'] ?? null, 'aceite_cartorio' => (bool) ($in['aceite_cartorio'] ?? false),
            'total_confirmado' => $in['total_confirmado'] ?? null]);

        return response()->json($corpo, $status);
    }

    /** O clique que busca o CPF pelo nome: a descoberta paga de /app/consultas, filtrada pela máscara. */
    public function descobertaConfirmar(Request $request, HistoricoConversa $historico, DescobertaCpf $descoberta)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        [$ator, $dono] = $this->atorEDono($request);
        $in = $request->validate(['confirmacao' => 'required|string|size:48', 'finalidade' => 'required|string|max:2000',
            'conversa_id' => 'nullable|integer']);
        $conversa = $historico->abrirAtiva($ator, isset($in['conversa_id']) ? (int) $in['conversa_id'] : null, $dono);
        [$status, $corpo] = $descoberta->confirmar($dono, $ator, $conversa, $in['confirmacao'], $in['finalidade']);

        return response()->json($corpo, $status);
    }

    /** Aplica a mudança de pastas que o assistente propôs. Organização local: não cobra e não toca processo. */
    public function pastasConfirmar(Request $request, HistoricoConversa $historico, PastasProcessos $pastas)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        [$ator, $dono] = $this->atorEDono($request);
        $in = $request->validate(['confirmacao' => 'required|string|size:48', 'confirmado' => 'required|accepted', 'conversa_id' => 'nullable|integer']);
        $conversa = $historico->abrirAtiva($ator, isset($in['conversa_id']) ? (int) $in['conversa_id'] : null, $dono);

        return response()->json($pastas->confirmar($dono, $ator, $conversa, $in['confirmacao']));
    }

    /** Situação do lote de um pedido do chat. Leitura local: não cobra e não toca origem. */
    public function consultaSituacao(Request $request, CestaConsulta $cesta, string $pedido)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        [$ator, $dono] = $this->atorEDono($request);
        $situacao = $cesta->situacao($dono, $pedido);
        if ($situacao !== null) {
            return response()->json($situacao);
        }

        // Sem lote: pedido vivo devolve o token, e o cartão repintado ganha o botão de novo.
        return response()->json(['lote_id' => null] + ($cesta->retomavel($ator, $dono, $pedido) ?? []));
    }

    public function reiniciar(Request $request, HistoricoConversa $historico)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        [$ator] = $this->atorEDono($request);
        $historico->encerrarAbertas($ator);
        $request->session()->forget('assistente');
        $request->session()->put('assistente.nonce', \Illuminate\Support\Str::random(32));

        return response()->json(['mensagem' => 'Conversa reiniciada.']);
    }

    /** Id pedido na query. Presente e inválido é 403: `integer()` devolveria 0 e abriria outra conversa. */
    private function conversaPedida(Request $request): ?int
    {
        if (! $request->has('conversa')) {
            return null;
        }
        $id = $request->integer('conversa');
        abort_if($id < 1, 403, 'Conversa indisponível.');

        return $id;
    }

    /**
     * As mensagens que a tela mostra, em ordem cronológica. `payload` virou `resultados` (o que a ferramenta
     * produziu para a tela); só `texto` volta ao modelo. Fonte única do `index` e da paginação para trás.
     *
     * @return list<array{papel:string,texto:string,resultados:array,incompleta:bool,id:int}>
     */
    private function mensagensDaTela(\App\Models\AssistenteConversa $conversa, ?int $antesDe = null): array
    {
        return $conversa->mensagens()->whereIn('papel', ['usuario', 'assistente'])
            ->when($antesDe !== null, fn ($q) => $q->where('id', '<', $antesDe))
            ->orderByDesc('id')->limit(self::MENSAGENS_POR_PAGINA)
            ->get(['id', 'papel', 'texto', 'payload', 'incompleta'])->reverse()->values()
            // O mesmo corte do turno ao vivo: o payload guarda tudo o que o modelo leu, a tela não.
            ->map(fn ($m) => ['id' => (int) $m->id, 'papel' => $m->papel, 'texto' => (string) $m->texto,
                'resultados' => $this->comPrecoDeTabela(\App\Services\Assistente\ConversaAssistente::semCartoesRedundantes((array) ($m->payload ?? []))),
                'incompleta' => (bool) $m->incompleta])
            ->all();
    }

    /**
     * Cartão guardado antes de 12/11/2026 não traz `preco_cheio`, e a tela riscava só as fontes da
     * cota. Completa na leitura, sem regravar a mensagem: só onde a tabela de HOJE é maior que o
     * preço guardado, e nunca em repasse de cartório (lá o número é piso, não tabela).
     */
    private function comPrecoDeTabela(mixed $no): mixed
    {
        if (! is_array($no)) {
            return $no;
        }
        if (is_string($no['chave'] ?? null) && (is_int($no['preco'] ?? null) || is_float($no['preco'] ?? null)) && ! isset($no['preco_cheio'])) {
            $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
            $tabela = $this->tabela[$no['chave']] ??= $catalogo->temPrecoDinamico([$no['chave']]) ? -1.0 : $catalogo->precoDe($no['chave']);
            // Repasse de cartório guardado sem a marca: o número é piso, e a tela precisa dizer "a partir de".
            if ($tabela < 0 && isset($no['estado']) && ! isset($no['preco_uf'])) {
                $no['a_partir_de'] = true;
            }
            if ($tabela > (float) $no['preco'] + 0.004) {
                $no['preco_cheio'] = $tabela;
            }
        }

        return array_map(fn ($filho) => $this->comPrecoDeTabela($filho), $no);
    }

    /** @return array{0: \App\Models\User, 1: \App\Models\User} ator (quem fala) e dono da conta (quem paga) */
    private function atorEDono(Request $request): array
    {
        $contexto = $request->attributes->get('account_context');

        return $contexto instanceof AccountContext
            ? [$contexto->actor(), $contexto->owner()]
            : [$request->user(), $request->user()];
    }
}
