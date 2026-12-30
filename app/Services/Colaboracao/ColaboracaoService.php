<?php

namespace App\Services\Colaboracao;

use App\Models\AccountMember;
use App\Models\Cliente;
use App\Models\ColaboracaoAssunto;
use App\Models\ColaboracaoRegistro;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Investigacao;
use App\Models\Pessoa;
use App\Models\Processo;
use App\Support\AccountContext;
use App\Support\BuscaBens;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Colaboração da conta: autoria pessoal, acesso por módulo e avisos internos, sem e-mail. */
class ColaboracaoService
{
    public const ORIGENS = [
        'lote' => [ConsultaLote::class, 'consultas'],
        'resultado' => [ConsultaResultado::class, 'consultas'],
        'investigacao' => [Investigacao::class, 'consultas'],
        'processo' => [Processo::class, 'processos'],
        'cliente' => [Cliente::class, 'clientes'],
        'pessoa' => [Pessoa::class, 'clientes'],
    ];

    public function visiveis(AccountContext $contexto): Builder
    {
        $modulos = array_values(array_filter(AccountMember::MODULOS, fn ($modulo) => $contexto->permits($modulo)));

        return ColaboracaoAssunto::query()->where('account_id', $contexto->account()->id)
            ->where(fn ($q) => $q->whereNull('chat_chave')->orWhere('chat_chave', 'geral')
                ->orWhere(fn ($q) => $q->where('criado_por', $contexto->actor()->id)->orWhere('chat_destinatario_id', $contexto->actor()->id)))
            ->where(fn ($q) => $q->whereNull('origem_modulo')->orWhereIn('origem_modulo', $modulos))
            ->when(! BuscaBens::liberadaPara($contexto->actor()), fn ($q) => $q->where(fn ($q) => $q->whereNull('origem_tipo')->orWhere('origem_tipo', '!=', 'investigacao')));
    }

    public function assunto(AccountContext $contexto, int $id): ColaboracaoAssunto
    {
        return $this->visiveis($contexto)->findOrFail($id);
    }

    /** A referência é reconstruída no servidor; nunca aceitar URL/título/módulo do navegador. */
    public function origem(AccountContext $contexto, ?string $tipo, ?int $id): ?array
    {
        if (! $tipo) {
            return null;
        }
        abort_unless(isset(self::ORIGENS[$tipo]) && $id, 404);
        [$classe, $modulo] = self::ORIGENS[$tipo];
        abort_unless($contexto->permits($modulo), 403);
        if ($tipo === 'investigacao') {
            abort_unless(BuscaBens::liberadaPara($contexto->actor()), 403);
        }
        $query = $classe::query();
        if ($tipo === 'resultado') {
            $query->whereHas('lote', fn ($q) => $q->where('user_id', $contexto->owner()->id));
        } else {
            $query->where('user_id', $contexto->owner()->id);
        }
        $modelo = $query->findOrFail($id);
        [$titulo, $url] = match ($tipo) {
            'lote' => ['Consulta #'.$id, '/app/consulta/lote/'.$id],
            'resultado' => ['Resultado #'.$id.' · '.($modelo->alvo_documento ?: $modelo->participante?->documento ?: $modelo->cliente?->documento ?: 'Consulta'), '/app/consulta/lote/'.$modelo->consulta_lote_id],
            'investigacao' => [$modelo->nome ?: 'Investigação #'.$id, '/app/investigacao/'.$id],
            'processo' => ['Processo '.($modelo->numero_cnj ?: '#'.$id), '/app/processos/'.$id],
            'cliente' => [$modelo->razao_social ?: $modelo->nome ?: 'Cliente #'.$id, '/app/cliente/'.$id],
            'pessoa' => [$modelo->nome ?: \App\Support\Documento::formatar($modelo->documento), '/app/investigacao/estudio#perfil/'.$id],
        };

        return compact('tipo', 'id', 'modulo', 'titulo', 'url');
    }

    public function membros(AccountContext $contexto, ?string $modulo = null, ?string $origemTipo = null): Collection
    {
        return AccountMember::query()->where('account_id', $contexto->account()->id)
            ->with('user')->get()->filter(fn ($m) => $m->user && ! $m->user->bloqueado_em && ! $m->user->anonimizado_em
                && $m->permits('tarefas') && (! $modulo || $m->permits($modulo))
                && ($origemTipo !== 'investigacao' || BuscaBens::liberadaPara($m->user)))->values();
    }

    public function validarPessoas(AccountContext $contexto, array $ids, ?string $modulo, ?string $origemTipo, bool $executar = false): void
    {
        $membros = $this->membros($contexto, $modulo, $origemTipo);
        if ($executar) {
            $membros = $membros->reject(fn ($m) => $m->isReadOnly());
        }
        $permitidos = $membros->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        foreach ($ids as $id) {
            if (! in_array((int) $id, $permitidos, true)) {
                throw ValidationException::withMessages([$executar ? 'responsavel_id' : 'mencoes' => 'Escolha uma pessoa ativa da equipe com acesso a este conteúdo.']);
            }
        }
    }

    public function podeGerir(AccountContext $contexto, ColaboracaoAssunto $assunto): bool
    {
        return ! $contexto->isReadOnly() && ($contexto->canManageTeam() || $assunto->criado_por === $contexto->actor()->id);
    }

    public function transicoes(AccountContext $contexto, ColaboracaoAssunto $assunto): array
    {
        if ($assunto->tipo !== 'tarefa' || $contexto->isReadOnly()) {
            return [];
        }
        $gestor = $this->podeGerir($contexto, $assunto);
        if (! $gestor && $assunto->responsavel_id !== $contexto->actor()->id) {
            return [];
        }
        $transicoes = match ($assunto->status) {
            'pendente' => ['em_andamento'],
            'em_andamento' => ['em_revisao'],
            'em_revisao' => $gestor ? ['concluida', 'em_andamento'] : [],
            'concluida', 'cancelada' => $gestor ? ['pendente'] : [],
            default => [],
        };
        if ($gestor && ! in_array($assunto->status, ['concluida', 'cancelada'], true)) {
            $transicoes[] = 'cancelada';
        }

        return $transicoes;
    }

    /** Registro e avisos devem estar dentro da mesma transação da alteração. */
    public function registrar(AccountContext $contexto, ColaboracaoAssunto $assunto, string $tipo, string $texto, array $dados = [], array $mencoes = []): ColaboracaoRegistro
    {
        $registro = $assunto->registros()->create([
            'autor_id' => $contexto->actor()->id, 'tipo' => $tipo, 'texto' => $texto, 'dados' => $dados,
        ]);
        $membros = $this->membros($contexto, $assunto->origem_modulo, $assunto->origem_tipo);
        $destinatarios = array_unique(array_filter(array_merge($mencoes, [$assunto->criado_por, $assunto->responsavel_id])));
        if ($assunto->chat_chave) {
            $destinatarios = $assunto->chat_chave === 'geral'
                ? $membros->pluck('user_id')->all()
                : array_filter([$assunto->criado_por, $assunto->chat_destinatario_id]);
        }
        $ativos = $membros->pluck('user_id')->all();
        foreach ($destinatarios as $id) {
            if ((int) $id === $contexto->actor()->id || ! in_array((int) $id, $ativos, true)) {
                continue;
            }
            DB::table('colaboracao_avisos')->insertOrIgnore([
                'assunto_id' => $assunto->id, 'registro_id' => $registro->id, 'user_id' => $id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $assunto->touch();

        return $registro;
    }

    public function avisos(AccountContext $contexto): \Illuminate\Database\Query\Builder
    {
        return DB::table('colaboracao_avisos')->where('user_id', $contexto->actor()->id)
            ->whereIn('assunto_id', $this->visiveis($contexto)->select('id'));
    }
}
