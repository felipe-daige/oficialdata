<?php

namespace App\Services\Admin;

use App\Models\AdminPendencia;
use App\Models\CartorioDocumentoPedido;
use App\Models\CertidaoEmailQuarentena;
use App\Models\CertidaoPedido;
use App\Models\ConsultaPendencia;
use App\Models\ConsultaPublicaRemocao;
use App\Models\MovimentacaoRotulo;
use App\Models\ProvedorPedidoRepresado;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Support\Facades\DB;

/** União paginada no PostgreSQL; nenhuma transição ou chamada de provedor. */
class ConsoleOperacao
{
    public const TIPOS = [
        'consulta' => ['Consultas Penduradas', '/app/admin?fila=pendencias-fontes&detalhes=1'],
        'documento' => ['Certidões por E-mail', '/app/admin?fila=certidoes-quarentena&detalhes=1'],
        'assistido' => ['Atendimento Assistido', '/app/admin?fila=assistido&detalhes=1'],
        'credito' => ['Fila de Crédito', '/app/admin?fila=credito&detalhes=1'],
        'tarefa' => ['Pendências', '/app/admin?fila=pendencias&detalhes=1'],
        'cartorio' => ['Bloqueios de Cartório', '/app/admin?fila=cartorio&detalhes=1'],
        'lgpd' => ['Remoções LGPD', '/app/admin?fila=lgpd&detalhes=1'],
        'rotulo' => ['Rótulos Processuais', '/app/admin/sistema?gaveta=rotulos'],
    ];

    public function bases(): array
    {
        $assistidas = collect(app(FonteRegistry::class)->todas())->filter(fn ($f) => $f->provider() === 'assistido')->keys()->all();
        $tjgo = array_keys(\App\Services\Consultas\Tjgo\CertidoesAssistidas::MODALIDADES);
        $pedidosAssistidos = CertidaoPedido::where(fn ($q) => $q
            ->where(fn ($q) => $q->whereIn('tipo', $assistidas)->whereIn('estado', CertidaoPedido::ABERTOS))
            ->orWhere(fn ($q) => $q->whereIn('tipo', $tjgo)->whereIn('estado', array_unique([...CertidaoPedido::ABERTOS, ...\App\Services\Consultas\Tjgo\OrcamentoCertidao::PREVIOS]))));

        return [
            'consulta' => ConsultaPendencia::aguardando()->selectRaw("id, 'consulta'::text as tipo, fonte::text as titulo, status::text as estado, created_at as recebido, 0 as prioridade, user_id, valor_retido::numeric as retido, referencia_id as lote_id"),
            'documento' => CertidaoEmailQuarentena::acionaveis()->selectRaw("id, 'documento'::text as tipo, assunto::text as titulo, motivo::text as estado, recebido_em as recebido, 1 as prioridade, null::bigint as user_id, null::numeric as retido, null::bigint as lote_id"),
            'assistido' => $pedidosAssistidos->selectRaw("id, 'assistido'::text as tipo, tipo::text as titulo, estado::text as estado, solicitado_em as recebido, 1 as prioridade, user_id, null::numeric as retido, consulta_lote_id as lote_id"),
            'credito' => ProvedorPedidoRepresado::aguardando()->selectRaw("id, 'credito'::text as tipo, descricao::text as titulo, status::text as estado, created_at as recebido, 0 as prioridade, user_id, null::numeric as retido, null::bigint as lote_id"),
            'tarefa' => AdminPendencia::abertas()->selectRaw("id, 'tarefa'::text as tipo, titulo::text as titulo, status::text as estado, created_at as recebido, CASE WHEN lembrar_em <= CURRENT_DATE THEN 1 ELSE 3 END as prioridade, null::bigint as user_id, null::numeric as retido, null::bigint as lote_id"),
            'cartorio' => CartorioDocumentoPedido::where('observado_em', '>=', now()->subDays(app(\App\Services\Consultas\Cartorio\RegistroPedidosCartorio::class)->janelaDias()))->selectRaw("id, 'cartorio'::text as tipo, ('Matrícula ' || matricula)::text as titulo, origem::text as estado, observado_em as recebido, 2 as prioridade, user_id, null::numeric as retido, consulta_lote_id as lote_id"),
            'lgpd' => ConsultaPublicaRemocao::where('status', ConsultaPublicaRemocao::PENDENTE)->selectRaw("id, 'lgpd'::text as tipo, nome_socio::text as titulo, status::text as estado, created_at as recebido, 2 as prioridade, null::bigint as user_id, null::numeric as retido, null::bigint as lote_id"),
            'rotulo' => MovimentacaoRotulo::where('origem', 'desconhecido')->selectRaw("id, 'rotulo'::text as tipo, rotulo::text as titulo, origem::text as estado, primeiro_visto_em as recebido, 4 as prioridade, null::bigint as user_id, null::numeric as retido, null::bigint as lote_id"),
        ];
    }

    public function query(array $filtros = [])
    {
        $bases = $this->bases();
        $union = array_shift($bases)->toBase();
        foreach ($bases as $base) {
            $union->unionAll($base->toBase());
        }
        $query = DB::query()->fromSub($union, 'fila')->leftJoin('users as titular', 'titular.id', '=', 'fila.user_id')
            ->select('fila.*', 'titular.name as titular_nome', 'titular.email as titular_email');
        if (isset(self::TIPOS[$filtros['fila'] ?? ''])) {
            $query->where('fila.tipo', $filtros['fila']);
        }
        if (filled($filtros['q'] ?? null)) {
            $like = '%'.addcslashes(trim($filtros['q']), '%_\\').'%';
            $query->where(fn ($q) => $q->where('titulo', 'ilike', $like)->orWhere('titular.name', 'ilike', $like)->orWhereRaw('fila.id::text ILIKE ?', [$like]));
        }

        return $query;
    }

    public function painel(array $filtros): array
    {
        $query = $this->query($filtros);
        $query->orderBy('prioridade')->orderBy('recebido', ($filtros['ordenar'] ?? '') === 'recentes' ? 'desc' : 'asc')->orderBy('tipo')->orderBy('fila.id');
        $selecionado = null;
        if (preg_match('/^([a-z]+):(\d+)$/', (string) ($filtros['item'] ?? ''), $m) && isset(self::TIPOS[$m[1]])) {
            $selecionado = $this->query()->where('fila.tipo', $m[1])->where('fila.id', $m[2])->first();
        }

        return ['itens' => $query->paginate(20)->withQueryString(), 'selecionado' => $selecionado, 'detalhe' => $selecionado ? $this->detalhe($selecionado) : null, 'tipos' => self::TIPOS, 'contagens' => $this->contagens()];
    }

    private function detalhe(object $item): array
    {
        $model = match ($item->tipo) {
            'consulta' => ConsultaPendencia::class, 'documento' => CertidaoEmailQuarentena::class,
            'assistido' => CertidaoPedido::class, 'credito' => ProvedorPedidoRepresado::class,
            'tarefa' => AdminPendencia::class, 'cartorio' => CartorioDocumentoPedido::class,
            'lgpd' => ConsultaPublicaRemocao::class, 'rotulo' => MovimentacaoRotulo::class,
        };
        $registro = $model::findOrFail($item->id);
        $eventos = [];
        foreach (['created_at' => 'Registro Criado', 'recebido_em' => 'Documento Recebido', 'solicitado_em' => 'Pedido Solicitado', 'observado_em' => 'Bloqueio Observado', 'primeiro_visto_em' => 'Rótulo Observado', 'proximo_reteste_em' => 'Próximo Reteste Agendado', 'encerrada_em' => 'Encerramento Registrado', 'processado_em' => 'Processamento Registrado', 'resolvido_em' => 'Resolução Registrada', 'concluido_em' => 'Conclusão Registrada'] as $campo => $rotulo) {
            if ($registro->getAttribute($campo)) {
                $eventos[] = ['rotulo' => $rotulo, 'data' => $registro->getAttribute($campo)];
            }
        }
        $autores = $item->lote_id ? DB::table('credit_transactions')->join('users', 'users.id', '=', 'credit_transactions.actor_user_id')
            ->where('source_type', \App\Models\ConsultaLote::class)->where('source_id', $item->lote_id)
            ->where('credit_transactions.user_id', $item->user_id)->distinct()->pluck('users.name')->all() : [];

        return ['eventos' => $eventos, 'autores' => $autores, 'mensagem' => $registro->ultima_mensagem ?? $registro->motivo_encerramento ?? $registro->nota ?? $registro->erro,
            'conta' => $item->user_id ? \App\Models\Account::where('owner_user_id', $item->user_id)->first(['id', 'nome']) : null];
    }

    public function contagens(): array
    {
        return $this->query()->select('tipo')->selectRaw('count(*) as total')->groupBy('tipo')->pluck('total', 'tipo')->all();
    }
}
