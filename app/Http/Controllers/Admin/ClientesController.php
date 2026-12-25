<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Admin\AuditoriaReceitaService;
use App\Services\Admin\ConsoleContas;
use App\Support\HoraBr;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Clientes, a lista de contas do admin novo (docs/produtos/admin/README.md): busca por nome,
 * e-mail, CPF ou CNPJ, recortes em chips, uma linha por conta com o link para a ficha do dono, e na
 * lateral o funil e a origem de quem se cadastrou nos últimos 7 dias.
 *
 * A lista não esconde conta nenhuma (o admin precisa achar qualquer uma, inclusive as da casa). O
 * funil e a origem tiram as contas internas, como os números de Hoje. "7 dias" são dias de São
 * Paulo: a janela sai do PHP e vai em UTC para o banco.
 */
class ClientesController extends Controller
{
    private const POR_PAGINA = 25;

    private const PESSOAS_SEM_CONTA = 10;

    /** Tamanho máximo da busca, o mesmo do console antigo (lá validado; aqui cortado). */
    private const BUSCA_MAX = 120;

    /** Rótulo de cada recorte, na ordem de ConsoleContas::SEGMENTOS. */
    private const ROTULOS = [
        'todas' => 'Todas', 'pagantes' => 'Pagantes', 'trial' => 'Em trial', 'gratuito' => 'Gratuito',
        'api' => 'API liberada', 'bloqueadas' => 'Bloqueadas', 'acordo' => 'Com acordo',
    ];

    public function __invoke(Request $request, ConsoleContas $contas, AuditoriaReceitaService $auditoria)
    {
        // Página inteira, fora do SPA do console antigo: resposta não OK faz o spa.js recarregar.
        if ($request->ajax()) {
            return response()->noContent(409);
        }

        $busca = is_string($request->query('q')) ? trim(mb_substr(trim($request->query('q')), 0, self::BUSCA_MAX)) : '';
        $segmento = $request->query('segmento');
        $segmento = is_string($segmento) && in_array($segmento, ConsoleContas::SEGMENTOS, true) ? $segmento : 'todas';

        $pagina = $contas->lista(['q' => $busca, 'segmento' => $segmento], self::POR_PAGINA);
        $pessoasSemConta = $busca === '' ? collect() : $contas->pessoasSemConta($busca, self::PESSOAS_SEM_CONTA);

        // A busca do cabeçalho que acha uma conta só, sem recorte e sem pessoa sem conta, abre a
        // ficha direto (o admin buscou alguém, não uma lista). count() junto de total(): numa página
        // além da primeira o total segue 1, mas a página vem vazia e não há ficha para abrir.
        if ($busca !== '' && $segmento === 'todas' && $pagina->total() === 1 && $pagina->count() === 1 && $pessoasSemConta->isEmpty()) {
            return redirect()->route('app.admin.cliente', $pagina->first()->owner_user_id);
        }

        $atividade = $contas->ultimaAtividade($pagina->pluck('owner_user_id')->all());
        $contagens = $contas->segmentos($busca);
        $agora = CarbonImmutable::now(HoraBr::FUSO);

        $filtros = [];
        foreach (ConsoleContas::SEGMENTOS as $chave) {
            $filtros[] = [
                'rotulo' => self::ROTULOS[$chave],
                'contagem' => $contagens[$chave],
                'atual' => $chave === $segmento,
                'href' => route('app.admin.clientes', array_filter(['segmento' => $chave === 'todas' ? null : $chave, 'q' => $busca])),
            ];
        }

        $linhas = collect($pagina->items())->map(function ($conta) use ($atividade, $agora) {
            $trial = $conta->owner->trial_expires_at?->isFuture() ?? false;

            return [
                'nome' => $conta->nome,
                'plano' => $conta->plano_console,
                'trial' => $trial,
                // O plano já está no texto da linha. Chip só para plano contratado: Gratuito não ganha,
                // e no trial o chip é "Trial" (o plano emprestado já diz "(trial)" no texto).
                'chip_plano' => ! $conta->plano_console_gratuito && ! $trial,
                'saldo' => $conta->owner->is_admin ? null : (float) $conta->owner->credits,
                'atividade' => $this->atividade($atividade[$conta->owner_user_id] ?? null, $agora),
                'api' => $conta->api_liberada_em !== null,
                'bloqueada' => $conta->owner->bloqueado_em !== null,
                // Ficha do cliente, sempre pelo id do usuário dono.
                'ficha' => route('app.admin.cliente', $conta->owner_user_id),
            ];
        });

        $semConta = $pessoasSemConta->map(fn (User $pessoa) => [
            'nome' => trim($pessoa->name.' '.$pessoa->sobrenome),
            'email' => $pessoa->email,
            'cadastro' => HoraBr::de($pessoa->created_at, 'd/m/Y'),
            'ficha' => route('app.admin.cliente', $pessoa->id),
        ]);

        return view('admin.clientes', [
            'aba' => 'clientes',
            'analista' => $request->query('gaveta') === 'analista'
                ? app(\App\Http\Controllers\Dashboard\AdminAnalistaController::class)->dados() : null,
            'formCadastro' => in_array('criar-conta', [$request->query('gaveta'), $request->old('_gaveta')], true)
                ? app(\App\Http\Controllers\Dashboard\AdminUsuariosController::class)->formData() : null,
            'busca' => $busca,
            'segmento' => $segmento,
            'total' => $contagens['todas'],
            'filtros' => $filtros,
            'pagina' => $pagina,
            'linhas' => $linhas,
            'semConta' => $semConta,
            ...$this->semana($agora, $auditoria),
        ]);
    }

    /**
     * Quem se cadastrou do começo do dia, 6 dias atrás, até agora, fora as contas internas: quantos
     * confirmaram o e-mail, fizeram uma consulta e compraram saldo; e por onde chegaram.
     *
     * @return array{funil: list<array{0: string, 1: int}>, origens: list<array{rotulo: string, total: int}>}
     */
    private function semana(CarbonImmutable $agora, AuditoriaReceitaService $auditoria): array
    {
        $novos = User::query()
            ->where('created_at', '>=', $agora->startOfDay()->subDays(6)->utc())
            ->whereNotIn('id', $auditoria->usuariosInternos())
            ->toBase();

        $numeros = (clone $novos)->selectRaw(
            'count(*) as criaram,'
            .' count(*) filter (where email_verified_at is not null) as confirmaram,'
            .' count(*) filter (where exists (select 1 from consulta_lotes cl where cl.user_id = users.id)) as consultaram,'
            ." count(*) filter (where exists (select 1 from credit_transactions ct where ct.user_id = users.id and ct.type = 'purchase' and ct.amount > 0)) as pagaram"
        )->first();

        $nomes = config('cadastro.origens', []);
        $origens = (clone $novos)->selectRaw('origem_cadastro, count(*) as total')->groupBy('origem_cadastro')->get()
            ->map(fn ($linha) => [
                'rotulo' => $linha->origem_cadastro === null ? 'Site' : ($nomes[$linha->origem_cadastro] ?? ucfirst($linha->origem_cadastro)),
                'total' => (int) $linha->total,
            ])
            ->sort(fn ($a, $b) => [$b['total'], $a['rotulo']] <=> [$a['total'], $b['rotulo']])
            ->values()->all();

        return [
            'funil' => [
                ['Criaram conta', (int) $numeros->criaram],
                ['Confirmaram e-mail', (int) $numeros->confirmaram],
                ['Fizeram a 1ª consulta', (int) $numeros->consultaram],
                ['Pagaram', (int) $numeros->pagaram],
            ],
            'origens' => $origens,
        ];
    }

    /** "ativo hoje", "ativo ontem", "ativo há N dias" (dias de São Paulo) ou "sem atividade registrada". */
    private function atividade(?CarbonImmutable $instante, CarbonImmutable $agora): string
    {
        if ($instante === null) {
            return 'sem atividade registrada';
        }
        $dias = (int) $instante->setTimezone(HoraBr::FUSO)->startOfDay()->diffInDays($agora->startOfDay());

        return match (true) {
            $dias <= 0 => 'ativo hoje',
            $dias === 1 => 'ativo ontem',
            default => 'ativo há '.$dias.' dias',
        };
    }
}
