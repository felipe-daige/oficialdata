<?php

namespace App\Services\Investigacao;

use App\Services\Monitoramento\MonitoramentoEstudio;
use App\Support\AccountContext;
use App\Support\Documento;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LigadosDaPessoa
{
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
}
