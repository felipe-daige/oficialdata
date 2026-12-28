<?php

namespace App\Services\Investigacao;

use App\Services\Monitoramento\MonitoramentoEstudio;
use App\Support\AccountContext;
use App\Support\Documento;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LigadosDaPessoa
{
    private const GRUPOS = [
        'familia' => 'Família',
        'sociedade' => 'Sociedade',
        'bens_contatos' => 'Bens e Contatos',
        'outros' => 'Outros Vínculos',
    ];

    private const MOTIVOS = [
        'consulta' => 'Consultada por Você', 'manual' => 'Cadastrada por Você', 'alvo' => 'Alvo de Caso', 'processo' => 'Na Sua Carteira de Processos',
    ];

    private readonly int $conta;

    private array $monitoradas;

    public function __construct(private readonly AccountContext $contexto, private readonly MonitoramentoEstudio $monitoramento)
    {
        $this->conta = $contexto->owner()->id;
    }

    public function monitoradas(): array
    {
        return $this->monitoradas ??= $this->monitoramento->porDocumento($this->conta);
    }

    public function empresa(): ?object
    {
        return once(fn () => $this->fichaPropria());
    }

    private function fichaPropria(): ?object
    {
        $dono = $this->contexto->owner();
        $documento = Documento::normalizar($dono->cnpj);
        if (! Documento::valido($documento)) {
            $documento = Documento::normalizar($dono->cpf);
        }
        $ficha = DB::table('pessoas as p')->where('user_id', $this->conta)->where(fn ($q) => $q
            ->where('propria', true)->when(Documento::valido($documento), fn ($q) => $q->orWhere('documento', $documento)))
            ->orderByRaw('case when documento = ? then 0 else 1 end', [$documento])
            ->orderByDesc('id')->select(['id', 'nome', 'documento', 'created_at as ultima'])
            ->selectSub($this->quantidade(), 'ligados')->first();
        if ($ficha || ! Documento::valido($documento)) {
            return $ficha;
        }

        return (object) ['id' => null, 'nome' => $dono->name, 'documento' => $documento, 'ultima' => null];
    }

    // Classificar antes da busca: a origem que casou com q pode não ser a que dá cartão.
    public function situacoes(bool $gaveta = false): Builder
    {
        $ativas = array_keys(array_filter($this->monitoradas(), fn ($dados) => ! empty($dados['desde'])));

        return DB::table('pessoa_origens as s')->join('pessoas as alvo', 'alvo.id', '=', 's.pessoa_id')
            ->where('s.user_id', $this->conta)->where('alvo.user_id', $this->conta)
            ->groupBy('s.pessoa_id', 'alvo.documento')->select('s.pessoa_id')
            ->when($gaveta, fn ($b) => $b
                ->selectRaw("bool_or(s.papel = 'Consultado') consultada")
                ->selectRaw("count(distinct s.partida) filter (where s.tipo = 'vinculo' and s.partida <> s.pessoa_id) partidas"))
            ->selectRaw("bool_or(s.papel in ('Consultado','Alvo','Incluída manualmente') or s.tipo in ('manual','processo'))
                or s.pessoa_id = ? or alvo.documento = any(?::text[]) as investigada",
                [$this->empresa()?->id ?? 0, '{'.implode(',', $ativas).'}']);
    }

    private function vinculos(): Builder
    {
        return DB::table('pessoa_origens as v')->where('v.user_id', $this->conta)->where('v.tipo', 'vinculo')
            ->whereColumn('v.partida', '<>', 'v.pessoa_id');
    }

    public function quantidade(): Builder
    {
        return $this->vinculos()->whereColumn('v.partida', 'p.id')->selectRaw('count(distinct v.pessoa_id)');
    }

    private function texto(string $fonte, string $papel, string $documento, object $partida, bool $comNome = false): string
    {
        $propria = $partida->id === $this->empresa()?->id;
        $nome = $propria ? 'Sua Empresa' : trim((string) $partida->nome);
        $palavras = preg_split('/\s+/u', $nome);
        $duas = $propria || mb_strlen($palavras[0]) <= 2;
        $curto = $nome === '' ? 'Pessoa' : implode(' ', array_slice($palavras, 0, $duas ? 2 : 1));
        if (mb_strtoupper($curto) === $curto && strlen($partida->documento) === 11) {
            $curto = mb_convert_case($curto, MB_CASE_TITLE, 'UTF-8');
        }
        $papel = mb_convert_case($papel ?: 'Vínculo', MB_CASE_TITLE, 'UTF-8');
        $empresa = strlen($partida->documento) === 14;
        if ($fonte === 'participacao_societaria' || ($fonte === 'cadastro' && strlen($documento) === 14 && ! $empresa)) {
            return $curto.' é '.$papel;
        }

        return $comNome ? $papel.($empresa || $propria ? ' da ' : ' de ').$curto : $papel;
    }

    public function vinculoDoCartao(): Builder
    {
        return $this->vinculos()->join('pessoas as vp', fn ($j) => $j->on('vp.id', '=', 'v.partida')->on('vp.user_id', '=', 'v.user_id'))
            ->whereColumn('v.pessoa_id', 'f.pessoa_id')
            ->where(fn ($q) => $q->whereRaw('not f.investigada')->orWhereColumn('v.id', 'f.origem')
                ->when($this->empresa()?->id, fn ($q) => $q->orWhere('v.partida', $this->empresa()?->id)))
            ->selectRaw("json_build_object('id',vp.id,'papel',v.papel,'fonte',v.fonte,'nome',vp.nome,'documento',vp.documento,'em',v.created_at)")
            ->orderByRaw('v.partida is not distinct from ? desc', [$this->empresa()?->id])->orderByDesc('v.created_at')->orderByDesc('v.id')->limit(1);
    }

    public function cartao(object $pessoa): ?array
    {
        $v = json_decode($pessoa->vinculo ?? 'null');
        if (! $v) {
            return null;
        }
        $v->propria = $v->id === $this->empresa()?->id;
        $v->texto = $this->texto($v->fonte, $v->papel, $pessoa->documento, $v, true);
        $v->em = Carbon::parse($v->em, 'UTC')->toIso8601String();
        unset($v->fonte);

        return (array) $v;
    }

    public function gaveta(int $id, string $busca, ?string $grupo, int $pagina): array
    {
        $pessoa = DB::table('pessoas')->where(['user_id' => $this->conta, 'id' => $id])->firstOrFail(['id', 'nome', 'documento']);
        $q = addcslashes(mb_substr(trim($busca), 0, 100), '\\%_');
        $doc = preg_replace('/[.\/\s-]/', '', strtoupper($q));
        // Uma linha por pessoa antes de paginar. A prioridade mais baixa vence entre as fontes.
        $vinculos = $this->vinculos()->where('v.partida', $id)
            ->join('pessoas as p', 'p.id', '=', 'v.pessoa_id')->where('p.user_id', $this->conta)
            ->when($q !== '', fn ($b) => $b->where(fn ($b) => $b
                ->where('p.nome', 'ilike', "%$q%")
                ->when($doc !== '', fn ($b) => $b->orWhere('p.documento', 'like', "%$doc%"))))
            ->groupBy('p.id')->select(['p.id', 'p.nome', 'p.documento'])
            ->selectRaw('max(v.created_at) em')
            ->selectRaw("json_agg(json_build_object('fonte', v.fonte, 'papel', v.papel) order by v.id) papeis")
            ->selectRaw("min(case
                when v.fonte = 'investigativa_cpf' then 1
                when v.fonte in ('cadastro','participacao_societaria') then 2
                when v.fonte in ('confirmacao_veicular','titular_telefone','titular_email') then 3
                else 4 end) prioridade");

        $ordenados = DB::query()->fromSub($vinculos, 'p')->select('p.*')
            ->selectRaw('row_number() over (partition by prioridade order by em desc, id desc) posicao')
            ->selectRaw('count(*) over (partition by prioridade) quantidade, count(*) over () total');
        $limite = $grupo ? 20 : 3;
        $inicio = $grupo ? ($pagina - 1) * $limite : 0;
        $chaves = array_keys(self::GRUPOS);
        $posicao = array_search($grupo, $chaves, true);
        $linhas = DB::query()->fromSub($ordenados, 'l')
            ->joinSub($this->situacoes(gaveta: true), 's', 's.pessoa_id', '=', 'l.id')
            ->when($grupo, fn ($b) => $b->where('prioridade', $posicao === false ? 0 : $posicao + 1))
            ->whereBetween('posicao', [$inicio + 1, $inicio + $limite])
            ->orderBy('prioridade')->orderBy('posicao')
            ->get(['l.*', 's.investigada', 's.consultada', 's.partidas']);

        $grupos = [];
        foreach ($linhas->groupBy('prioridade') as $prioridade => $linhasGrupo) {
            $chave = $chaves[$prioridade - 1];
            $total = (int) $linhasGrupo->first()->quantidade;
            $itens = $linhasGrupo->map(fn ($p) => $this->item($p, $pessoa))->values();
            $grupos[] = ['chave' => $chave, 'rotulo' => self::GRUPOS[$chave], 'total' => $total, 'mais' => $total > $inicio + $limite, 'itens' => $itens];
        }

        return ['pessoa' => $pessoa, 'total' => (int) ($linhas->first()->total ?? 0), 'grupos' => $grupos];
    }

    private function item(object $p, object $pessoa): array
    {
        $papeis = collect(json_decode($p->papeis))
            ->map(fn ($o) => $this->texto($o->fonte, $o->papel, $p->documento, $pessoa))
            ->unique()->values();
        $papel = match ($papeis->count()) {
            1 => $papeis[0],
            2 => $papeis->join(' e '),
            default => $papeis[0].', '.$papeis[1].' +'.($papeis->count() - 2),
        };

        return ['id' => $p->id, 'nome' => $p->nome, 'documento' => $p->documento, 'papel' => $papel,
            'em' => Carbon::parse($p->em, 'UTC')->toIso8601ZuluString(), 'investigada' => $p->investigada,
            'consultada' => $p->consultada, 'outras' => max(0, $p->partidas - 1)];
    }

    public function procedencia(object $p, Collection $origens): ?array
    {
        if ($p->id === $this->empresa()?->id) {
            return null;
        }
        $vinculos = $origens->where('tipo', 'vinculo')->whereNotNull('partida_id')->where('partida_id', '!=', $p->id);
        $v = $vinculos->firstWhere('partida_id', $this->empresa()?->id) ?? $vinculos->first();
        $partida = $v ? (object) ['id' => $v->partida_id, 'nome' => $v->partida, 'documento' => $v->partida_doc] : null;
        $consultas = $origens->where('papel', 'Consultado')->sortBy('created_at');
        $motivos = [
            'consulta' => $consultas->last(),
            'manual' => $origens->first(fn ($o) => $o->tipo === 'manual' || $o->papel === 'Incluída manualmente'),
            'alvo' => $origens->firstWhere('papel', 'Alvo'),
            'processo' => $origens->firstWhere('tipo', 'processo'),
        ];
        $tipo = array_key_first(array_filter($motivos));
        $origem = $motivos[$tipo] ?? $v ?? $origens->first();
        $data = fn ($o) => $o ? Carbon::parse($o->created_at, 'UTC')->toIso8601String() : null;

        return ['titulo' => self::MOTIVOS[$tipo] ?? 'De Onde Veio', 'tipo' => $tipo ?? 'origem',
            'primeira' => $data($consultas->first()), 'em' => $data($origem),
            'caso' => $tipo === 'alvo' && $origem->investigacao_id ? ['id' => $origem->investigacao_id, 'nome' => $origem->nome] : null,
            'partida' => $partida, 'vinculo' => $v ? $this->texto($v->fonte, $v->papel, $p->documento, $partida) : null,
            'fonte' => $v?->fonte, 'outras' => max(0, $vinculos->unique('partida_id')->count() - 1), 'total' => $origens->count()];
    }
}
