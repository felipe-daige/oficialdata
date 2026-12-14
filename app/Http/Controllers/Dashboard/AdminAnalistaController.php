<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\ContatoMarketing;
use App\Models\ParecerUso;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Models\UsuarioEstado;
use App\Services\Admin\AdminAcaoService;
use App\Services\Analista\DesistenciaPorFonte;
use App\Services\Analista\DossieUsuario;
use App\Services\SaldoService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Console admin: a fila de pareceres do analista de uso e a ficha de cada pessoa.
 *
 * 🔴 NUNCA envia mensagem ao cliente. Aprovar credita (quando o desenho autoriza), registra o contato
 * e a decisão; o texto fica na tela para o dono do produto copiar e mandar à mão.
 * 🔴 A fila exclui `ativo` (a ação dele é "não mexer" e a prioridade dele é a maior da base) e
 * ordena DENTRO de cada estado, nunca de forma global: `nunca_rodou` tem prioridade zerada e é o
 * alvo inteiro da campanha.
 * Gate: `EnsureAdmin` na rota. Desenho: docs/plataforma/analista-de-uso.md.
 */
class AdminAnalistaController extends Controller
{
    use RespondeAjax;

    /** 🔴 View PARCIAL envolvida pelo layout autenticado — ver AdminQualificacoesController. */
    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    private const FUSO = 'America/Sao_Paulo';

    /** Ordem dos grupos da fila: do que mais pede ação humana ao que menos pede. */
    public const ORDEM_ESTADOS = [
        UsuarioEstado::PAROU_POS_FALHA,
        UsuarioEstado::PAGOU_SALDO_PARADO,
        UsuarioEstado::UMA_VEZ_E_SUMIU,
        UsuarioEstado::NUNCA_RODOU,
    ];

    /** Único par de estados em que o desenho autoriza crédito (quem tem saldo parado recebe conversa). */
    public const ESTADOS_COM_CREDITO = [UsuarioEstado::NUNCA_RODOU, UsuarioEstado::UMA_VEZ_E_SUMIU];

    public const ROTULO_ESTADO = [
        UsuarioEstado::PAROU_POS_FALHA => 'Parou após falha',
        UsuarioEstado::PAGOU_SALDO_PARADO => 'Pagou e o saldo parou',
        UsuarioEstado::UMA_VEZ_E_SUMIU => 'Usou uma vez e sumiu',
        UsuarioEstado::NUNCA_RODOU => 'Nunca rodou',
        UsuarioEstado::ATIVO => 'Ativo',
    ];

    public function __construct(
        private readonly SaldoService $saldo,
        private readonly AdminAcaoService $acoes,
    ) {}

    public function index(Request $request)
    {
        $abertos = ParecerUso::query()
            ->join('usuario_estados as e', function ($j) {
                $j->on('e.user_id', '=', 'pareceres_uso.user_id')->on('e.estado', '=', 'pareceres_uso.estado')->whereNull('e.saiu_em');
            })
            ->where('pareceres_uso.decisao', ParecerUso::PENDENTE)
            ->whereIn('pareceres_uso.estado', self::ORDEM_ESTADOS)
            ->orderByDesc('e.prioridade')->orderByDesc('pareceres_uso.id')
            ->with('user:id,name,email')
            ->get(['pareceres_uso.*', 'e.prioridade as prioridade_estado', 'e.entrou_em as estado_desde']);

        $grupos = collect(self::ORDEM_ESTADOS)->mapWithKeys(fn ($estado) => [$estado => $abertos->where('estado', $estado)->values()])->all();

        // Quantas PESSOAS estão em cada estado, com parecer ou sem. Sem isto a tela dizia "ninguém
        // neste estado" com 34 pessoas em `nunca_rodou` esperando o analista escrever — a fila mostra
        // pareceres, e o parecer sai no máximo 3 por dia (`analista:parecer --limite=3`, 07:30).
        $pessoasPorEstado = UsuarioEstado::query()->whereNull('saiu_em')
            ->whereIn('estado', self::ORDEM_ESTADOS)
            ->selectRaw('estado, count(*) as total')->groupBy('estado')->pluck('total', 'estado')->all();

        $data = [
            'grupos' => $grupos,
            'pessoasPorEstado' => $pessoasPorEstado,
            'desistenciaPorFonte' => DesistenciaPorFonte::agregar(),
            'medicao' => $this->medicao(),
            'rotulos' => self::ROTULO_ESTADO,
            'cores' => $this->cores(),
            'total' => $abertos->count(),
            'aprovadosHoje' => $this->aprovadosHoje(),
            'tetoDia' => (int) config('analista.aprovacoes_dia'),
            'emAberto' => $this->creditoEmAberto(),
            'concedido' => $this->creditoConcedido(),
            'tetoCampanha' => (float) config('analista.teto_campanha'),
        ];

        return $this->responder($request, 'autenticado.admin.analista.index', $data);
    }

    public function ficha(Request $request, int $user)
    {
        $alvo = User::findOrFail($user);

        $parecer = ParecerUso::where('user_id', $alvo->id)
            ->orderByRaw("CASE WHEN decisao = 'pendente' THEN 0 ELSE 1 END")->orderByDesc('id')->first();
        $estadoAberto = UsuarioEstado::where('user_id', $alvo->id)->whereNull('saiu_em')->first();
        $fone = preg_replace('/\D/', '', (string) $alvo->telefone);

        $data = [
            'alvo' => $alvo,
            'parecer' => $parecer,
            'historicoPareceres' => ParecerUso::where('user_id', $alvo->id)->when($parecer, fn ($q) => $q->where('id', '!=', $parecer->id))->orderByDesc('id')->limit(10)->get(),
            'estadoAberto' => $estadoAberto,
            'estados' => UsuarioEstado::where('user_id', $alvo->id)->orderByDesc('entrou_em')->limit(10)->get(),
            'dossie' => DossieUsuario::montar($alvo),
            'rotulos' => self::ROTULO_ESTADO,
            'cores' => $this->cores(),
            'creditaNesteEstado' => $parecer !== null && $this->estadoCredita($parecer),
            'creditoValor' => (float) config('analista.credito_valor'),
            'creditoDias' => (int) config('analista.credito_dias'),
            'foneWa' => $fone !== '' ? (str_starts_with($fone, '55') ? $fone : '55'.$fone) : null,
            'aprovadosHoje' => $this->aprovadosHoje(),
            'tetoDia' => (int) config('analista.aprovacoes_dia'),
        ];

        return $this->responder($request, 'autenticado.admin.analista.ficha', $data);
    }

    public function decidir(Request $request, int $parecer)
    {
        $dados = $request->validate([
            'decisao' => ['required', Rule::in([ParecerUso::APROVADO, ParecerUso::RECUSADO, ParecerUso::EDITADO])],
            'mensagem' => ['nullable', 'string', 'max:2000'],
        ]);
        $admin = $request->user();

        try {
            $aviso = DB::transaction(function () use ($parecer, $dados, $admin) {
                // Um decisor por vez: o teto diário e o teto da campanha são lidos e gravados aqui.
                DB::select('select pg_advisory_xact_lock(?)', [731104]);

                // Idempotência por ESTADO: a decisão já gravada fecha a porta, sem check-then-create.
                $p = ParecerUso::lockForUpdate()->findOrFail($parecer);
                if ($p->decisao !== ParecerUso::PENDENTE) {
                    throw new \DomainException('Este parecer já foi decidido.');
                }

                if ($dados['decisao'] === ParecerUso::RECUSADO) {
                    $p->forceFill(['decisao' => ParecerUso::RECUSADO, 'decidido_por' => $admin->id, 'decidido_em' => now()])->save();
                    $this->acoes->registrar($admin, $p->user, 'analista_recusou', "Parecer #{$p->id} recusado.", ['parecer_id' => $p->id, 'estado' => $p->estado]);

                    return 'Parecer recusado. Nada foi creditado nem registrado como contato.';
                }

                // Aprovar só vale para quem continua no estado do parecer: parecer de estado
                // que a pessoa já deixou é velho (ela pode ter voltado a usar).
                $aberto = UsuarioEstado::where('user_id', $p->user_id)->whereNull('saiu_em')->value('estado');
                if ($aberto !== $p->estado) {
                    throw new \DomainException('A pessoa já saiu do estado deste parecer. Recuse-o e aguarde o próximo.');
                }

                if ($this->aprovadosHoje() >= (int) config('analista.aprovacoes_dia')) {
                    throw new \DomainException('Teto de '.(int) config('analista.aprovacoes_dia').' aprovações por dia atingido. Volte amanhã.');
                }

                $credita = $this->estadoCredita($p);
                $valor = (float) config('analista.credito_valor');
                if ($credita) {
                    // Um crédito por pessoa por campanha: lê a MESMA identidade em que o dinheiro cai
                    // (`concederCreditoCampanha` credita o dono da conta), nunca o membro.
                    $dono = User::lockForUpdate()->findOrFail($p->user->accountOwner()->id);
                    if ((float) $dono->credito_campanha_concedido > 0) {
                        throw new \DomainException('Esta conta já recebeu R$ '.number_format((float) $dono->credito_campanha_concedido, 2, ',', '.').' de crédito de campanha. Só um por pessoa.');
                    }
                    if ($this->creditoConcedido() + $valor > (float) config('analista.teto_campanha') + 0.00001) {
                        throw new \DomainException('Orçamento de R$ '.number_format((float) config('analista.teto_campanha'), 2, ',', '.').' da campanha esgotado.');
                    }
                    $this->saldo->concederCreditoCampanha($p->user, $valor, 'Crédito de campanha', $p, (int) config('analista.credito_dias'));
                }

                // O que a pessoa tinha na tela é o que fica gravado, qualquer que seja o botão.
                $mensagem = filled($dados['mensagem'] ?? null) ? trim($dados['mensagem']) : $p->mensagem_proposta;

                $p->forceFill([
                    'decisao' => $dados['decisao'], 'decidido_por' => $admin->id, 'decidido_em' => now(),
                    'mensagem_proposta' => $mensagem, 'creditado_em' => $credita ? now() : null,
                ])->save();

                // O contato fica aberto (`pendente`): o texto vai à mão, e quem sabe o desfecho é o Felipe.
                ContatoMarketing::create([
                    'user_id' => $p->user_id, 'autor_id' => $admin->id, 'canal' => 'whatsapp', 'resultado' => 'pendente',
                    'anotacao' => 'Analista de uso, parecer #'.$p->id.($credita ? ', com crédito de campanha.' : '.'),
                    'contatado_em' => now(),
                ]);

                $this->acoes->registrar($admin, $p->user, 'analista_aprovou', "Parecer #{$p->id} aprovado.", [
                    'parecer_id' => $p->id, 'estado' => $p->estado, 'credito' => $credita ? $valor : 0.0,
                ]);

                return $credita
                    ? 'Aprovado. R$ '.number_format($valor, 2, ',', '.').' creditados; o texto está pronto para você enviar.'
                    : 'Aprovado e contato registrado. Neste estado não há crédito; o texto está pronto para você enviar.';
            });
        } catch (\DomainException $e) {
            return back()->withErrors(['analista' => $e->getMessage()]);
        }

        return back()->with('status', $aviso);
    }

    private function estadoCredita(ParecerUso $p): bool
    {
        return $p->acao_proposta === ParecerUso::ACAO_CREDITO && in_array($p->estado, self::ESTADOS_COM_CREDITO, true);
    }

    /** Aprovações (inclui as editadas) no dia de São Paulo. */
    private function aprovadosHoje(): int
    {
        $inicio = CarbonImmutable::now(self::FUSO)->startOfDay()->utc();

        return ParecerUso::whereIn('decisao', [ParecerUso::APROVADO, ParecerUso::EDITADO])->where('decidido_em', '>=', $inicio)->count();
    }

    /**
     * Contas que contam no orçamento de campanha. O crédito do plano da Ficha do Imóvel usa o mesmo
     * balde (não paga cartório), mas é mensalidade paga, não orçamento de marketing.
     */
    private function contasDeCampanha(): \Illuminate\Database\Eloquent\Builder
    {
        return User::query()->where(fn ($q) => $q->whereNull('origem_cadastro')
            ->orWhere('origem_cadastro', '<>', \App\Services\Ficha\CompradorFicha::ORIGEM));
    }

    /** Orçamento gasto: tudo o que já foi concedido, histórico, que nunca diminui. */
    private function creditoConcedido(): float
    {
        return round((float) $this->contasDeCampanha()->sum('credito_campanha_concedido'), 2);
    }

    /**
     * Placar da campanha: crédito CONCEDIDO x gasto em 14 dias (só pareceres já medidos).
     *
     * 🔴 O concedido sai do EXTRATO, nunca de `valor_proposto`. `valor_proposto` é o palpite do
     * modelo, limitado a [0, credito_valor] em {@see AnalistaParecer}, e `estadoCredita()` não exige
     * que seja positivo: "propõe R$ 0, concede R$ 20" é alcançável. Somá-lo como se fosse dinheiro
     * imprimia razão acima de 100% e contradizia, na mesma página, o `creditoConcedido()` do
     * cabeçalho. Pelo extrato a razão > 100% é impossível por construção, e o número sobrevive a
     * mudar `ANALISTA_CREDITO_VALOR` — `config x n` reescreveria o histórico em silêncio.
     */
    private function medicao(): array
    {
        $medidos = ParecerUso::whereNotNull('creditado_em')->whereNotNull('gasto_em_14d')
            ->get(['id', 'gasto_em_14d']);

        if ($medidos->isEmpty()) {
            return ['n' => 0, 'creditado' => 0.0, 'gasto' => 0.0];
        }

        $creditado = (float) SaldoTransacao::where('type', 'credito_campanha')
            ->where('source_type', ParecerUso::class)
            ->whereIn('source_id', $medidos->pluck('id'))
            ->sum('amount');

        return [
            'n' => $medidos->count(),
            'creditado' => round($creditado, 2),
            'gasto' => round((float) $medidos->sum('gasto_em_14d'), 2),
        ];
    }

    /** Crédito de campanha ainda em aberto (não gasto, não expirado) na base inteira. */
    private function creditoEmAberto(): float
    {
        return round((float) $this->contasDeCampanha()->sum('credito_campanha_restante'), 2);
    }

    /** @return array<string,string> */
    private function cores(): array
    {
        return [
            UsuarioEstado::PAROU_POS_FALHA => '#b91c1c',
            UsuarioEstado::PAGOU_SALDO_PARADO => '#b45309',
            UsuarioEstado::UMA_VEZ_E_SUMIU => '#374151',
            UsuarioEstado::NUNCA_RODOU => '#1d4ed8',
            UsuarioEstado::ATIVO => '#15803d',
        ];
    }

    private function responder(Request $request, string $view, array $data)
    {
        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }
}
