<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\ConsentLog;
use App\Models\ConsultaLote;
use App\Models\EfdImportacao;
use App\Models\Participante;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Models\XmlImportacao;
use App\Services\Lgpd\ConsentLogService;
use App\Support\CsvExport;
use App\Support\PdfReport;
use App\Support\Reports\ReportTheme;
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

        return back()->with('status', 'Consentimento de marketing revogado.');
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

        return back()->with('status', 'Consentimento de marketing concedido. Você pode revogar quando quiser.');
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

        $trilha = ConsentLog::where('user_id', $user->id)->orderByDesc('created_at')->get();
        $conta = $this->contextoDeConta($user);
        $titularidade = $this->titularidade($this->escopoDeDados($user));

        $dados = [
            'titular' => [
                'nome' => trim($user->name.' '.($user->sobrenome ?? '')) ?: $user->name,
                'email' => $user->email,
                'empresa' => $user->empresa,
                'cnpj' => $user->cnpj,
                'criado_em' => $user->created_at,
                'conta' => $conta['conta'] ?? null,
            ],
            'situacao' => $this->situacaoVigente($user),
            'trilha' => $trilha,
            'tipoLabels' => [
                ConsentLog::TIPO_TERMOS => 'Termos de Uso',
                ConsentLog::TIPO_PRIVACIDADE => 'Política de Privacidade',
                ConsentLog::TIPO_MARKETING => 'Marketing',
                ConsentLog::TIPO_EXCLUSAO => 'Exclusão de conta',
            ],
            'acaoLabels' => [
                ConsentLog::ACAO_ACEITE => 'Aceite',
                ConsentLog::ACAO_REVOGACAO => 'Revogação',
                ConsentLog::ACAO_SOLICITACAO => 'Solicitação',
                ConsentLog::ACAO_CANCELAMENTO => 'Cancelamento',
            ],
            'kpis' => [
                ['label' => 'Clientes', 'valor' => number_format($titularidade['clientes'], 0, ',', '.')],
                ['label' => 'Participantes', 'valor' => number_format($titularidade['participantes'], 0, ',', '.')],
                ['label' => 'Importações EFD', 'valor' => number_format($titularidade['importacoes_efd'], 0, ',', '.')],
                ['label' => 'Importações XML', 'valor' => number_format($titularidade['importacoes_xml'], 0, ',', '.')],
                ['label' => 'Consultas', 'valor' => number_format($titularidade['consultas_lotes'], 0, ',', '.')],
            ],
            // Sobre os identificadores do documento, não sobre a hora de emissão: reemitir o
            // mesmo comprovante tem que dar o mesmo hash.
            'hashDoc' => PdfReport::hashDocumento('lgpd-trilha', $user->id, $trilha->count(), optional($trilha->first())->id),
            // Comprovante de um direito do titular não é entregável comercial: sem o selo
            // "Relatório Executivo", que aqui só confundiria o destinatário do documento.
            'pdfExecutivo' => false,
        ];

        return PdfReport::render('reports.lgpd-trilha-consentimento', $dados)
            ->download('oficialdata-comprovante-consentimento-'.now()->format('Ymd-His').'.pdf');
    }

    /**
     * Estado atual de cada consentimento — o que o PDF mostra antes da trilha bruta.
     *
     * @return list<array{objeto: string, estado: string, versao: ?string, detalhe: string, hex: string}>
     */
    private function situacaoVigente(User $user): array
    {
        $fmt = fn ($d) => $d ? $d->format('d/m/Y H:i') : null;
        $aceiteEm = $fmt($user->terms_accepted_at);

        $documento = function (string $objeto, ?string $versaoAceita, string $versaoVigente) use ($aceiteEm): array {
            if ($aceiteEm === null) {
                return ['objeto' => $objeto, 'estado' => 'Sem registro', 'versao' => $versaoAceita,
                    'detalhe' => 'Conta anterior à trilha de consentimento; não há data de aceite gravada.',
                    'hex' => ReportTheme::NEUTRO];
            }

            if ($versaoAceita !== $versaoVigente) {
                return ['objeto' => $objeto, 'estado' => 'Desatualizado', 'versao' => $versaoAceita,
                    'detalhe' => 'Aceito em '.$aceiteEm.'. A versão vigente passou a ser a v'.$versaoVigente.'.',
                    'hex' => ReportTheme::ALERTA];
            }

            return ['objeto' => $objeto, 'estado' => 'Aceito', 'versao' => $versaoAceita,
                'detalhe' => 'Aceito em '.$aceiteEm.' na versão vigente.', 'hex' => ReportTheme::OK];
        };

        return [
            $documento('Termos de Uso', $user->terms_version, config('legal.terms_version')),
            $documento('Política de Privacidade', $user->privacy_version, config('legal.privacy_version')),
            [
                'objeto' => 'Comunicações de marketing',
                'estado' => $user->marketing_opt_in ? 'Autorizado' : 'Não autorizado',
                'versao' => null,
                'detalhe' => $user->marketing_opt_in
                    ? 'Consentimento concedido'.($fmt($user->marketing_opt_in_at) ? ' em '.$fmt($user->marketing_opt_in_at) : '').'.'
                    : 'Sem consentimento ativo'.($fmt($user->marketing_opt_in_at) ? ' desde '.$fmt($user->marketing_opt_in_at) : '').'. E-mails de serviço não dependem deste consentimento.',
                'hex' => $user->marketing_opt_in ? ReportTheme::OK : ReportTheme::NEUTRO,
            ],
            [
                'objeto' => 'Exclusão de conta',
                'estado' => $user->deletion_requested_at ? 'Solicitada' : 'Não solicitada',
                'versao' => null,
                'detalhe' => $user->deletion_requested_at
                    ? 'Pedido registrado em '.$fmt($user->deletion_requested_at).', pendente de processamento (retenção fiscal de SPED/XML preservada).'
                    : 'Nenhum pedido de exclusão pendente nesta conta.',
                'hex' => $user->deletion_requested_at ? ReportTheme::IRREGULAR : ReportTheme::OK,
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

        return back()->with('status', 'Pedido de exclusão registrado. Nossa equipe processará respeitando a retenção fiscal obrigatória.');
    }

    public function cancelarExclusao(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        $user->forceFill(['deletion_requested_at' => null])->save();

        (new ConsentLogService)->registrar($user->id, ConsentLog::TIPO_EXCLUSAO, ConsentLog::ACAO_CANCELAMENTO,
            ip: $request->ip(), userAgent: $request->userAgent());

        return back()->with('status', 'Pedido de exclusão cancelado.');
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
            'importacoes_efd' => EfdImportacao::where('user_id', $userId)->count(),
            'importacoes_xml' => XmlImportacao::where('user_id', $userId)->count(),
            'consultas_lotes' => ConsultaLote::where('user_id', $userId)->count(),
        ];
    }
}
