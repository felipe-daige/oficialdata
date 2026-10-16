<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Monitoramento\AgendaPrazos;
use App\Support\IcsFeed;
use App\Support\Marca;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Agenda de prazos e audiências + feed .ics.
 *
 * O feed é o salto: em vez de um site que o advogado visita, o produto passa a aparecer na agenda
 * dele, sem login e no lugar onde já organiza o dia.
 *
 * Spec: docs/verticais/advocacia/feats/agenda-de-prazos.md
 */
class PrazosController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    /**
     * Ressalva que viaja DENTRO de cada evento do calendário.
     *
     * No `.ics` ela é ainda mais necessária que na tela: o evento sai do contexto do produto e vai
     * parar num aplicativo de terceiro, onde ninguém viu de onde a data veio.
     */
    private const RESSALVA = 'Serviço auxiliar de acompanhamento. Não substitui a consulta ao '
        .'Diário de Justiça nem ao sistema do tribunal, e não constitui aviso oficial de prazo. '
        .'A data indicada é o INÍCIO do prazo, não o vencimento.';

    public function __construct(private AgendaPrazos $agenda) {}

    public function index(Request $request)
    {
        if (! Auth::check()) {
            return $this->isAjaxRequest($request)
                ? response('Não autenticado', 401)
                : redirect()->route('login');
        }

        $compromissos = $this->agenda->montar((int) Auth::id());
        $view = 'autenticado.processos.prazos';

        // Processos DISTINTOS, não itens: dois prazos do mesmo processo não monitorado são uma
        // lacuna de cobertura só, e contar item inflaria o aviso.
        $descobertos = $compromissos->reject(fn (array $c) => $c['monitorado'])
            ->pluck('processo_id')
            ->unique();

        // O passado sai da lista principal e vai para um bloco próprio.
        //
        // A agenda mostra 14 dias para trás de propósito (prazo iniciado anteontem ainda corre),
        // mas em ordem crescente isso jogava o passado para o TOPO: a tela abria pelo que já
        // começou e o próximo compromisso — a pergunta que traz o usuário aqui — só aparecia
        // depois de rolar a página inteira. Continua tudo na tela; muda quem lidera.
        $hoje = now()->startOfDay();
        [$emCurso, $futuros] = $compromissos->partition(fn (array $c) => $c['data']->lt($hoje));

        $data = [
            'semanas' => $this->agenda->porSemana($futuros),
            // Do mais recente para o mais antigo: entre os que já começaram, o de ontem é o que
            // ainda tem prazo sobrando.
            'emCurso' => $emCurso->sortByDesc(fn (array $c) => $c['data']->timestamp)->values(),
            'proximos' => $futuros->take(4)->values(),
            'resumo' => $this->agenda->resumo($compromissos),
            'calendario' => $this->paraCalendario($compromissos),
            'janela' => [
                'hoje' => $hoje->toDateString(),
                'inicio' => $hoje->copy()->subDays(AgendaPrazos::DIAS_ATRAS)->toDateString(),
                'fim' => $hoje->copy()->addDays(AgendaPrazos::DIAS_ADIANTE)->toDateString(),
                // Dia que o calendário abre já expandido: o próximo compromisso, ou — se não há
                // nada à frente — o último que começou. Abrir no dia de hoje vazio faria o
                // usuário caçar no grid o que a tela já sabe.
                'foco' => ($futuros->first()['data'] ?? $emCurso->last()['data'] ?? null)?->toDateString(),
            ],
            'total' => $compromissos->count(),
            'descobertos' => $descobertos->count(),
            'feedUrl' => Auth::user()->agenda_token
                ? route('agenda.feed', ['token' => Auth::user()->agenda_token])
                : null,
            'feedGeradoEm' => Auth::user()->agenda_token_em,
            // Publicar no calendário externo é entitlement de tier; a agenda em si não é.
            'feedLiberado' => app(\App\Services\Entitlements\EntitlementService::class)
                ->permits(Auth::user(), 'agenda_ics'),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * Os compromissos no formato que o grid do mês consome — datas como `Y-m-d`, sem Carbon.
     *
     * O calendário é montado no cliente porque navegar de mês não pode custar uma ida ao servidor:
     * a janela inteira (14 dias atrás + 90 à frente) cabe em quatro meses e já veio do banco nesta
     * requisição. Serializar aqui, e não na Blade, mantém a view sem lógica de transporte.
     *
     * @param  Collection<int, array<string,mixed>>  $compromissos
     * @return array<int, array<string,mixed>>
     */
    private function paraCalendario(Collection $compromissos): array
    {
        return $compromissos->map(fn (array $c) => [
            'uid' => $c['uid'],
            'cliente_id' => $c['cliente_id'] ?? null,
            'participante_id' => $c['participante_id'] ?? null,
            'data' => $c['data']->format('Y-m-d'),
            'tipo' => $c['tipo'],
            'cor' => $c['cor'],
            'acao' => $c['acao'] ?? $c['titulo'],
            'parte' => $c['parte'],
            'processo' => $c['processo'],
            'classe' => $c['classe'],
            'detalhe' => $c['detalhe'],
            'monitorado' => (bool) $c['monitorado'],
            'lido_em' => optional($c['lido_em'] ?? null)->format('d/m/Y'),
            'url' => route('app.processos.show', $c['processo_id']),
        ])->values()->all();
    }

    /**
     * Gera ou ROTACIONA o token do feed.
     *
     * Rotacionar invalida a assinatura anterior de propósito: URL de calendário vaza fácil (é
     * colada em cliente de e-mail e em app de terceiro), e ter como cortar o acesso sem trocar de
     * conta é o requisito. O usuário é avisado na tela de que precisará reassinar.
     */
    public function gerarToken(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        $user = Auth::user();
        // 48 caracteres do alfabeto do Str::random (~285 bits): opaco, sem relação com o id, e
        // fora do alcance de força bruta mesmo sem rate limit.
        $user->agenda_token = Str::random(48);
        $user->agenda_token_em = now();
        $user->save();

        return response()->json([
            'url' => route('agenda.feed', ['token' => $user->agenda_token]),
            'gerado_em' => $user->agenda_token_em->format('d/m/Y H:i'),
        ]);
    }

    public function revogarToken(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        $user = Auth::user();
        $user->agenda_token = null;
        $user->agenda_token_em = null;
        $user->save();

        return response()->json(['revogado' => true]);
    }

    /**
     * O feed em si — SEM sessão. É o cliente de calendário (robô do Google/Outlook) que busca.
     *
     * Token inválido devolve 404 seco: distinguir "não existe" de "revogado" entregaria de graça
     * um oráculo de enumeração.
     */
    public function feed(Request $request, string $token)
    {
        // Token curto nem chega ao banco: `Str::random(48)` é o único formato que emitimos, e
        // consultar por lixo é trabalho gratuito para quem estiver varrendo a URL.
        abort_if(strlen($token) !== 48, 404);

        $user = User::where('agenda_token', $token)->first();

        abort_if($user === null, 404);

        // O tier vigente manda, não o token: quem cai para um plano sem `agenda_ics` para de
        // publicar mesmo com token válido no banco. 404 (e não 403) pelo mesmo motivo do token
        // inválido — o robô do calendário não é o canal para explicar plano.
        abort_if(
            ! app(\App\Services\Entitlements\EntitlementService::class)->permits($user, 'agenda_ics'),
            404,
        );

        $eventos = $this->agenda->montar($user->id)
            ->map(fn (array $c) => [
                'uid' => $c['uid'],
                'data' => $c['data'],
                'titulo' => $c['titulo'],
                // Escopo MÍNIMO: rótulo do ato, processo e data. Nada de teor completo, valor da
                // causa ou nome de parte — o feed atravessa serviços de terceiro.
                //
                // A ressalva de cobertura VIAJA JUNTO, e aqui ela importa mais que na tela: o
                // evento vai parar num aplicativo de terceiro, onde ninguém vê de onde veio nem
                // que aquele processo não está sendo relido. Omitir o não monitorado em silêncio
                // seria pior — sumiria do calendário sem o advogado saber por quê.
                'detalhe' => trim(implode(' · ', array_filter([
                    $c['detalhe'],
                    $c['classe'],
                    $c['ressalva'],
                ]))),
                'url' => route('app.processos.show', $c['processo_id']),
            ])
            ->all();

        $ics = IcsFeed::montar(
            $eventos,
            Marca::nome().' — Prazos e audiências',
            // Domínio FIXO no UID, não `$request->getHost()`: o UID identifica o evento para
            // sempre no calendário de quem assinou o feed. Se ele acompanhasse o host, uma troca
            // de domínio (ou um acesso por `www.`) faria todo cliente de calendário tratar os
            // eventos antigos como novos e duplicar a agenda inteira do usuário.
            Marca::ICS_UID_DOMINIO,
            self::RESSALVA,
        );

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="oficialdata-prazos.ics"',
            // Feed de agenda nunca deve ser indexado nem guardado por intermediário.
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
