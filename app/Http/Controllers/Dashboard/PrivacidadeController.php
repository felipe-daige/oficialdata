<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\ConsentLog;
use App\Models\ConsultaLote;
use App\Models\Participante;
use App\Models\SaldoTransacao;
use App\Models\SuporteAtendimento;
use App\Models\SuporteMensagem;
use App\Models\User;
use App\Services\Lgpd\ConsentLogService;
use App\Support\CsvExport;
use App\Support\HoraBr;
use App\Support\Pdf\Exportacao;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * LGPD fase 2 — Centro de Privacidade do titular (aba /app/perfil/privacidade).
 *
 * Direitos do titular implementados: ver consentimentos, revogar marketing, exportar os
 * próprios dados (DSAR/JSON) e SOLICITAR exclusão de conta.
 *
 * A exclusão é um PEDIDO (flag `deletion_requested_at`), nunca um hard-delete no clique —
 * o processamento/anonimização respeita a retenção fiscal de SPED/XML (feito off-line).
 * Trilha de auditoria de consentimento (consent_logs) = fase 2.1.
 */
class PrivacidadeController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    /** Trilha na tela é leitura rápida; o histórico completo sai no CSV/JSON. */
    private const HISTORICO_LIMITE = 50;

    public function index(Request $request)
    {
        $view = 'autenticado.privacidade.index';

        if (! Auth::check()) {
            if ($this->isAjaxRequest($request)) {
                return response('Não autenticado', 401);
            }

            return redirect()->route('login');
        }

        /** @var User $user */
        $user = Auth::user();
        if ($request->boolean('estudio')) {
            return $this->dadosDaGaveta($user);
        }

        $data = [
            'user' => $user,
            // Conta multiusuário: a consequência do pedido é OUTRA para dono e para membro,
            // e "sua conta" sozinho é ambíguo demais para um botão irreversível.
            'contaLgpd' => $this->contextoDeConta($user),
            'titularidade' => $this->titularidade($this->escopoDeDados($user)),
            'historico' => ConsentLog::where('user_id', $user->id)
                ->orderByDesc('created_at')
                ->limit(self::HISTORICO_LIMITE)
                ->get(),
            // A tela mostra "aceito na v1.0 · vigente v1.0": sem a versão vigente ao lado, o
            // titular não tem como saber se o que ele aceitou ainda é o texto atual.
            'historicoTotal' => ConsentLog::where('user_id', $user->id)->count(),
            'historicoLimite' => self::HISTORICO_LIMITE,
            'versaoTermos' => config('legal.terms_version'),
            'versaoPrivacidade' => config('legal.privacy_version'),
            // Data do último aceite POR DOCUMENTO. `users.terms_accepted_at` guarda só o aceite
            // mais recente, qualquer que seja o documento — desde que o aceite passou a ser por
            // documento (leitor em modal), mostrar essa data nas duas linhas mentiria em uma delas.
            'aceitesPorDocumento' => $this->ultimoAceitePorDocumento($user),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /** A gaveta Seus Dados do Perfil no Estúdio. */
    private function dadosDaGaveta(User $user)
    {
        app(EstudioController::class)->conta();
        $aceites = $this->ultimoAceitePorDocumento($user);
        $conta = $this->contextoDeConta($user);

        return response()->json([
            'documentos' => collect($aceites)->map(fn ($aceite, $slug) => [
                'nome' => $slug === \App\Support\DocumentoLegal::TERMOS ? 'Termos de Uso' : 'Política de Privacidade',
                'aceito_em' => ($aceite->created_at ?? $user->terms_accepted_at)?->toIso8601String(), 'url' => '/'.$slug,
            ])->values(),
            'novidades' => (bool) $user->marketing_opt_in,
            'exclusao_em' => $user->deletion_requested_at?->toIso8601String(),
            'papel' => match (true) {
                $conta !== null && ! $conta['eh_dono'] => 'membro',
                $conta !== null && ! $conta['sozinho'] => 'titular_com_equipe',
                default => 'titular',
            },
        ])->header('Cache-Control', 'private, no-store');
    }

    private function feito(Request $request, string $mensagem)
    {
        return $request->expectsJson() ? response()->json(['message' => $mensagem]) : back()->with('status', $mensagem);
    }

    /**
     * Último aceite registrado na trilha para cada documento legal.
     *
     * @return array<string, \App\Models\ConsentLog|null> slug do documento => evento
     */
    private function ultimoAceitePorDocumento(User $user): array
    {
        $aceites = [];

        foreach (\App\Support\DocumentoLegal::slugs() as $slug) {
            $aceites[$slug] = ConsentLog::where('user_id', $user->id)
                ->where('tipo', \App\Support\DocumentoLegal::tipoConsent($slug))
                ->where('acao', ConsentLog::ACAO_ACEITE)
                ->orderByDesc('created_at')
                ->first();
        }

        return $aceites;
    }

    public function revogarMarketing(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        $user->forceFill([
            'marketing_opt_in' => false,
            'marketing_opt_in_at' => now(),
        ])->save();

        (new ConsentLogService)->registrar($user->id, ConsentLog::TIPO_MARKETING, ConsentLog::ACAO_REVOGACAO,
            valor: false, ip: $request->ip(), userAgent: $request->userAgent());

        return $this->feito($request, 'Consentimento de marketing revogado.');
    }

    /**
     * Contrapartida de `revogarMarketing`. Sem isto o consentimento era via de mão única: quem
     * revogava (ou nunca optou no signup) não tinha como voltar atrás dentro do produto, o que
     * contraria a própria natureza revogável/renovável do consentimento (LGPD, art. 8º, §5º).
     */
    public function concederMarketing(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        $user->forceFill([
            'marketing_opt_in' => true,
            'marketing_opt_in_at' => now(),
        ])->save();

        (new ConsentLogService)->registrar($user->id, ConsentLog::TIPO_MARKETING, ConsentLog::ACAO_ACEITE,
            valor: true, versao: config('legal.privacy_version'),
            ip: $request->ip(), userAgent: $request->userAgent());

        return $this->feito($request, 'Consentimento de marketing concedido. Você pode revogar quando quiser.');
    }

    public function exportarDados(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        $payload = [
            'gerado_em' => now()->toIso8601String(),
            'aviso' => 'Exportação de dados pessoais do titular (LGPD, art. 18). Dados de clientes/participantes que você administra não são dados pessoais SEUS e aparecem apenas como contagem.',
            'perfil' => [
                'nome' => $user->name,
                'email' => $user->email,
                'empresa' => $user->empresa,
                'cargo' => $user->cargo,
                'cnpj' => $user->cnpj,
                'criado_em' => optional($user->created_at)->toIso8601String(),
            ],
            'consentimentos' => [
                'termos_aceitos_em' => optional($user->terms_accepted_at)->toIso8601String(),
                'marketing_opt_in' => (bool) $user->marketing_opt_in,
                'marketing_opt_in_em' => optional($user->marketing_opt_in_at)->toIso8601String(),
            ],
            'exclusao' => [
                'solicitada_em' => optional($user->deletion_requested_at)->toIso8601String(),
            ],
            'trilha_consentimento' => ConsentLog::where('user_id', $user->id)
                ->orderBy('created_at')
                ->get(['tipo', 'acao', 'valor', 'versao', 'ip', 'created_at'])
                ->map(fn ($l) => [
                    'tipo' => $l->tipo,
                    'acao' => $l->acao,
                    'valor' => $l->valor,
                    'versao' => $l->versao,
                    'ip' => $l->ip,
                    'em' => optional($l->created_at)->toIso8601String(),
                ]),
            // Volume da conta em que o titular trabalha. O `aviso` acima já diz que não são
            // dados pessoais dele; `conta` deixa explícito de quem eles são.
            'titularidade' => $this->titularidade($this->escopoDeDados($user)),
            'conta' => $this->contextoDeConta($user),
            // Uso do produto e pareceres de IA escritos SOBRE o titular (LGPD, art. 18, II).
            'analise_de_uso' => app(\App\Services\Analista\LimpezaLgpdAnalista::class)->exportar($user),
            'atendimentos_suporte' => SuporteAtendimento::where('user_id', $user->id)
                ->with(['mensagens' => fn ($q) => $q->orderBy('id')])->orderBy('id')->get()
                ->map(fn (SuporteAtendimento $a) => [
                    'numero' => $a->id,
                    'categoria' => $a->categoria,
                    'assunto' => $a->assunto,
                    'situacao' => $a->status,
                    'aberto_em' => optional($a->created_at)->toIso8601String(),
                    'resolvido_em' => optional($a->resolvido_em)->toIso8601String(),
                    'mensagens' => $a->mensagens->map(fn (SuporteMensagem $m) => [
                        'autor' => $m->equipe ? 'Equipe OficialData' : 'Titular',
                        'texto' => $m->texto,
                        'anexo' => $m->anexo_nome,
                        'em' => optional($m->created_at)->toIso8601String(),
                    ]),
                ]),
            'saldo' => [
                'valor_reais' => round($user->credits, 2),
                'transacoes' => SaldoTransacao::where('user_id', $user->id)
                    ->orderBy('created_at')
                    ->get(['type', 'amount', 'description', 'created_at'])
                    ->map(fn ($t) => [
                        'tipo' => $t->type,
                        'valor_reais' => round($t->amount, 2),
                        'descricao' => $t->description,
                        'em' => optional($t->created_at)->toIso8601String(),
                    ]),
            ],
        ];

        $filename = 'oficialdata-meus-dados-'.now()->format('Ymd-His').'.json';

        return response()->json($payload, 200, [
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    public function exportarCsv(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        $logs = ConsentLog::where('user_id', $user->id)->orderBy('created_at')->get();

        $linhas = $logs->map(fn ($l) => [
            optional($l->created_at)->toIso8601String(),
            $l->tipo,
            $l->acao,
            $l->valor === null ? '' : ($l->valor ? 'true' : 'false'),
            $l->versao,
            $l->ip,
        ]);

        $filename = 'oficialdata-consentimentos-'.now()->format('Ymd-His').'.csv';

        return CsvExport::download($filename, ['data', 'tipo', 'acao', 'valor', 'versao', 'ip'], $linhas);
    }

    /**
     * Comprovante de consentimento em PDF.
     *
     * Divisão de papéis entre as três exportações: o JSON é a portabilidade legível por máquina
     * (art. 18, V) e o CSV é a mesma trilha crua em planilha; este PDF é o documento que o titular
     * arquiva ou apresenta — identificação, situação vigente, trilha completa e hash de
     * integridade no rodapé, no mesmo padrão visual dos demais relatórios do produto.
     */
    public function exportarPdfTrilha(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        $trilha = ConsentLog::where('user_id', $user->id)->orderByDesc('created_at')->orderByDesc('id')->get();
        $conta = $this->contextoDeConta($user)['conta'] ?? '-';
        $titularidade = $this->titularidade($this->escopoDeDados($user));
        $nome = trim($user->name.' '.($user->sobrenome ?? '')) ?: $user->name;
        $objetos = [
            ConsentLog::TIPO_TERMOS => ['Termos de Uso', 'documento'],
            ConsentLog::TIPO_PRIVACIDADE => ['Política de Privacidade', 'escudo'],
            ConsentLog::TIPO_MARKETING => ['Comunicações de Marketing', 'enviar'],
            ConsentLog::TIPO_EXCLUSAO => ['Exclusão de Conta', 'cadeado'],
        ];
        $atos = [
            ConsentLog::ACAO_ACEITE => 'Aceite',
            ConsentLog::ACAO_REVOGACAO => 'Revogação',
            ConsentLog::ACAO_SOLICITACAO => 'Pedido',
            ConsentLog::ACAO_CANCELAMENTO => 'Cancelamento',
        ];
        $pedeAtencao = [ConsentLog::ACAO_REVOGACAO, ConsentLog::ACAO_SOLICITACAO];
        $linha = fn (ConsentLog $log) => Exportacao::quando($log->created_at) + [
            'icone' => $objetos[$log->tipo][1] ?? 'documento',
            'acao' => ($atos[$log->acao] ?? ucfirst((string) $log->acao)).', '.($objetos[$log->tipo][0] ?? ucfirst((string) $log->tipo)),
            'descricao' => implode(', ', array_filter([
                $log->versao ? 'Versão '.$log->versao : 'Sem versão registrada',
                $log->user_agent ? \App\Support\UserAgentResumo::curto($log->user_agent) : null,
            ])),
            'origem' => (string) ($log->ip ?? ''),
            'alerta' => in_array($log->acao, $pedeAtencao, true),
        ];
        $atencao = $trilha->whereIn('acao', $pedeAtencao);

        $pdf = Exportacao::pdf([
            'titulo' => 'Comprovante de Consentimento',
            'prefixo' => 'CS',
            'chave' => 'lgpd|'.$user->id,
            'recorte' => ['Titular' => $nome, 'E-mail' => $user->email, 'Conta' => $conta, 'Cadastro' => HoraBr::de($user->created_at, 'd/m/Y') ?? '-'],
            'lembrete' => ['Titular' => $nome, 'E-mail' => $user->email],
            'unidade' => ['Evento', 'Eventos'],
            'rotuloTotal' => 'Eventos de Consentimento',
            'colunas' => ['hora' => 'Hora', 'origem' => 'Origem'],
            'porTipo' => $trilha->countBy('tipo')->sortDesc()
                ->map(fn ($n, $tipo) => ['icone' => $objetos[$tipo][1] ?? 'documento', 'rotulo' => $objetos[$tipo][0] ?? ucfirst((string) $tipo), 'n' => $n])
                ->values()->all(),
            'atencao' => ['rotulo' => ['Revogação ou Pedido', 'Revogações e Pedidos'], 'total' => $atencao->count(),
                'linhas' => $atencao->take(5)->map(fn (ConsentLog $log) => ['quando' => HoraBr::de($log->created_at, 'd/m/Y H:i')] + $linha($log))->all()],
            'restante' => 'estão na plataforma, em Privacidade',
            'vazio' => 'Nenhum Evento Registrado',
            'nota' => 'A trilha só recebe acréscimos: nenhum registro é editado ou removido depois de gravado. Contas criadas antes dela não têm registro retroativo, e a ausência de linhas não significa ausência de aceite.',
            'secoes' => [
                ['titulo' => 'Situação Vigente', 'icone' => 'escudo', 'nota' => 'em '.HoraBr::agora(),
                    'itens' => array_map(fn ($item) => ['rotulo' => $item['objeto'].': '.$item['estado'], 'texto' => $item['detalhe']], $this->situacaoVigente($user))],
                ['titulo' => 'Dados de Terceiros na Conta', 'icone' => 'pessoas', 'nota' => 'Só a contagem, sem conteúdo',
                    'itens' => [
                        ['rotulo' => 'Clientes', 'texto' => number_format($titularidade['clientes'], 0, ',', '.')],
                        ['rotulo' => 'Participantes', 'texto' => number_format($titularidade['participantes'], 0, ',', '.')],
                        ['rotulo' => 'Consultas', 'texto' => number_format($titularidade['consultas_lotes'], 0, ',', '.')],
                    ]],
            ],
            'procedencia' => ['Gerado por' => $nome.', o Titular', 'Conta' => $conta],
        ], $trilha->map($linha), $trilha->count());

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="oficialdata-comprovante-consentimento-'.now()->format('Ymd-His').'.pdf"',
        ]);
    }

    /**
     * Estado atual de cada consentimento, que o PDF mostra depois da trilha.
     *
     * @return list<array{objeto: string, estado: string, detalhe: string}>
     */
    private function situacaoVigente(User $user): array
    {
        $fmt = fn ($d) => $d ? HoraBr::de($d) : null;
        $aceiteEm = $fmt($user->terms_accepted_at);

        $documento = function (string $objeto, ?string $versaoAceita, string $versaoVigente) use ($aceiteEm): array {
            if ($aceiteEm === null) {
                return ['objeto' => $objeto, 'estado' => 'Sem Registro',
                    'detalhe' => 'Conta anterior à trilha de consentimento; não há data de aceite gravada.'];
            }

            if ($versaoAceita !== $versaoVigente) {
                return ['objeto' => $objeto, 'estado' => 'Desatualizado',
                    'detalhe' => 'Aceito em '.$aceiteEm.' na versão '.$versaoAceita.'. A versão vigente passou a ser a '.$versaoVigente.'.'];
            }

            return ['objeto' => $objeto, 'estado' => 'Aceito', 'detalhe' => 'Aceito em '.$aceiteEm.' na versão vigente, '.$versaoAceita.'.'];
        };

        return [
            $documento('Termos de Uso', $user->terms_version, config('legal.terms_version')),
            $documento('Política de Privacidade', $user->privacy_version, config('legal.privacy_version')),
            [
                'objeto' => 'Comunicações de Marketing',
                'estado' => $user->marketing_opt_in ? 'Autorizado' : 'Não Autorizado',
                'detalhe' => $user->marketing_opt_in
                    ? 'Consentimento concedido'.($fmt($user->marketing_opt_in_at) ? ' em '.$fmt($user->marketing_opt_in_at) : '').'.'
                    : 'Sem consentimento ativo'.($fmt($user->marketing_opt_in_at) ? ' desde '.$fmt($user->marketing_opt_in_at) : '').'. E-mails de serviço não dependem deste consentimento.',
            ],
            [
                'objeto' => 'Exclusão de Conta',
                'estado' => $user->deletion_requested_at ? 'Solicitada' : 'Não Solicitada',
                'detalhe' => $user->deletion_requested_at
                    ? 'Pedido registrado em '.$fmt($user->deletion_requested_at).', pendente de processamento.'
                    : 'Nenhum pedido de exclusão pendente nesta conta.',
            ],
        ];
    }

    public function solicitarExclusao(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        // Idempotente: preserva o timestamp do primeiro pedido.
        if ($user->deletion_requested_at === null) {
            $user->forceFill(['deletion_requested_at' => now()])->save();

            (new ConsentLogService)->registrar($user->id, ConsentLog::TIPO_EXCLUSAO, ConsentLog::ACAO_SOLICITACAO,
                ip: $request->ip(), userAgent: $request->userAgent());

            Log::info('lgpd.exclusao.solicitada', [
                'user_id' => $user->id,
                'ip' => $request->ip(),
            ]);

            // O assento só é devolvido quando a anonimização roda. Quem administra a conta
            // precisa enxergar o pedido antes disso para planejar a substituição.
            if (app()->bound(\App\Support\AccountContext::class)) {
                $context = app(\App\Support\AccountContext::class);
                app(\App\Services\Accounts\AccountService::class)->log(
                    $context->account(),
                    $user,
                    'exclusao_conta_solicitada',
                    null,
                    ['eh_dono' => $context->isOwner()],
                    $request->ip(),
                );
            }
        }

        return $this->feito($request, 'Pedido de exclusão registrado. Nossa equipe processará respeitando a retenção fiscal obrigatória.');
    }

    public function cancelarExclusao(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        $user->forceFill(['deletion_requested_at' => null])->save();

        (new ConsentLogService)->registrar($user->id, ConsentLog::TIPO_EXCLUSAO, ConsentLog::ACAO_CANCELAMENTO,
            ip: $request->ip(), userAgent: $request->userAgent());

        return $this->feito($request, 'Pedido de exclusão cancelado.');
    }

    /**
     * Papel do titular na conta multiusuário + o que o pedido de exclusão realmente faz.
     *
     * @return array{conta: ?string, eh_dono: bool, membros: int, sozinho: bool}|null
     */
    private function contextoDeConta(User $user): ?array
    {
        if (! app()->bound(\App\Support\AccountContext::class)) {
            return null;
        }

        $context = app(\App\Support\AccountContext::class);
        $outros = \App\Models\AccountMember::where('account_id', $context->account()->id)
            ->where('user_id', '!=', $user->id)
            ->count();

        return [
            'conta' => $context->account()->nome,
            'eh_dono' => $context->isOwner(),
            'membros' => $outros,
            'sozinho' => $outros === 0,
        ];
    }

    /**
     * Os dados fiscais são gravados com o `user_id` do DONO. Contar pelo ator faria o
     * colaborador ver zero em tudo, como se a conta em que ele trabalha estivesse vazia.
     */
    private function escopoDeDados(User $user): int
    {
        return app()->bound(\App\Support\AccountContext::class)
            ? app(\App\Support\AccountContext::class)->owner()->id
            : $user->id;
    }

    /**
     * Contagem dos dados que o titular administra (não são dados pessoais dele; só o volume).
     *
     * @return array<string, int>
     */
    private function titularidade(int $userId): array
    {
        return [
            'clientes' => Cliente::where('user_id', $userId)->count(),
            'participantes' => Participante::where('user_id', $userId)->count(),
            'consultas_lotes' => ConsultaLote::where('user_id', $userId)->count(),
        ];
    }
}
