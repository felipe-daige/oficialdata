<?php

namespace App\Services\Consultas;

use App\Models\BemEncontrado;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\Bem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Acervo local e paginado. Nunca consulta o cartório nem afirma propriedade. */
class MatriculasDaConta
{
    public function __construct(private HistoricoPorIdentificador $historico, private EntitlementService $entitlements) {}

    public function listar(User $user, string $termo = '', int $pagina = 1): array
    {
        $user = $user->accountOwner();
        $normalizar = fn ($expr) => "upper(regexp_replace(coalesce({$expr}, ''), '[^0-9A-Za-z]', '', 'g'))";
        $ctx = "resultado_dados->'_alvo_contexto'";
        $numero = $normalizar("{$ctx}->>'imovel_matricula'");
        $lotes = $this->historico->lotesVisiveis($user);
        $consultas = ConsultaResultado::query()->whereIn('consulta_lote_id', $lotes)
            ->whereRaw("jsonb_exists_any(resultado_dados, '{registradores_matricula,registradores_certidao}'::text[])")
            ->whereRaw("{$numero} <> ''")
            ->selectRaw("id, consulta_lote_id, cliente_id, participante_id, {$ctx} as dados, {$numero} as numero,
                coalesce({$ctx}->>'imovel_cartorio', '') as cartorio,
                upper(coalesce({$ctx}->>'imovel_municipio', '')) as municipio,
                upper(coalesce({$ctx}->>'imovel_uf', '')) as uf");
        $consultas->selectSub(ConsultaLote::query()->select('created_at')->whereColumn('consulta_lotes.id', 'consulta_resultados.consulta_lote_id'), 'recente_em');
        $retencao = $this->entitlements->retencaoMeses($user);
        $cartorioBem = "coalesce(substring(detalhes->>'cartorio' from '^\\s*0*([0-9]+)\\s*º'), '')";
        $bens = BemEncontrado::doUsuario($user->id)->whereIn('tipo', Bem::TIPOS_IMOVEL_COM_MATRICULA)
            ->whereNotIn('fonte', ['registradores_matricula', 'registradores_certidao'])
            ->when($retencao !== null, fn ($q) => $q->where('consultado_em', '>=', now()->subMonths($retencao)))
            // Um bem de lote retido/excluído não ressuscita pela projeção derivada.
            ->where(fn ($q) => $q->whereNull('consulta_lote_id')->orWhereIn('consulta_lote_id', $this->historico->lotesVisiveis($user)))
            ->whereRaw($normalizar("detalhes->>'matricula'")." <> ''")
            ->selectRaw('id, consultado_em as recente_em, '.$normalizar("detalhes->>'matricula'")." as numero,
                {$cartorioBem} as cartorio, upper(coalesce(municipio, '')) as municipio, upper(coalesce(uf, '')) as uf");
        $bensUnicos = DB::query()->fromSub($bens, 'bem_local')->whereNotExists(function ($q) use ($consultas) {
            $q->selectRaw('1')->fromSub(clone $consultas, 'consultada')
                ->whereColumn('consultada.numero', 'bem_local.numero')
                ->whereColumn('consultada.cartorio', 'bem_local.cartorio')
                ->whereColumn('consultada.municipio', 'bem_local.municipio')
                ->whereColumn('consultada.uf', 'bem_local.uf')
                ->where('consultada.cartorio', '<>', '')->where('consultada.municipio', '<>', '')->where('consultada.uf', '<>', '');
        });

        $termo = preg_replace('/[^0-9A-Za-z]/', '', strtoupper($termo));
        $paginar = function ($base) use ($termo, $pagina) {
            // Identidade incompleta conserva o ID: números iguais não provam ser o mesmo imóvel.
            $identidade = "numero, cartorio, municipio, uf, case when cartorio = '' or municipio = '' or uf = '' then id else 0 end";
            $unicos = DB::query()->fromSub($base, 'acervo')
                ->when($termo !== '', fn ($q) => $q->where('numero', 'like', $termo.'%'))
                ->selectRaw("distinct on ({$identidade}) *")
                ->orderByRaw("{$identidade}, recente_em desc nulls last, id desc");

            return DB::query()->fromSub($unicos, 'unicos')
                ->orderByRaw('case when numero = ? then 0 else 1 end', [$termo])
                ->orderByRaw('recente_em desc nulls last')->orderByDesc('id')->offset(($pagina - 1) * 10)->limit(11)->get();
        };
        $consultadas = $paginar($consultas);
        $encontradas = $paginar($bensUnicos);
        $coincidencias = DB::query()->fromSub(clone $bens, 'coincidencia')->where(function ($q) use ($consultadas) {
            $q->whereRaw('false');
            foreach ($consultadas->take(10) as $row) {
                if ($row->cartorio !== '' && $row->municipio !== '' && $row->uf !== '') {
                    $q->orWhere(fn ($item) => $item->where('numero', $row->numero)->where('cartorio', $row->cartorio)
                        ->where('municipio', $row->municipio)->where('uf', $row->uf));
                }
            }
        })->orderByDesc('id')->limit(100)->get();
        $bensCoincidentes = BemEncontrado::with(['cliente', 'participante'])->whereIn('id', $coincidencias->pluck('id'))->get()->keyBy('id');
        $resultado = ['success' => true, 'pagina' => $pagina, 'mais_consultadas' => $consultadas->count() > 10, 'mais_encontradas' => $encontradas->count() > 10];
        $registros = ConsultaResultado::with(['lote', 'cliente', 'participante'])->whereIn('id', $consultadas->take(10)->pluck('id'))->get()->keyBy('id');
        $resultado['consultadas'] = $consultadas->take(10)->map(function ($row) use ($user, $registros, $coincidencias, $bensCoincidentes) {
            $r = $registros[$row->id];
            $dados = array_intersect_key((array) ($r->resultado_dados['_alvo_contexto'] ?? []), array_flip(['imovel_matricula', 'imovel_cartorio', 'imovel_municipio', 'imovel_uf']));
            $item = $this->item('resultado:'.$r->id, $dados, $r, $user);
            $coincidente = $coincidencias->first(fn ($b) => $b->numero === $row->numero && $b->cartorio === $row->cartorio && $b->municipio === $row->municipio && $b->uf === $row->uf);
            $tambemEncontrada = $coincidente !== null;
            if ($coincidente && ! $item['alvo_ref']) {
                $item = $this->item('resultado:'.$r->id, $dados, $bensCoincidentes[$coincidente->id], $user);
            }

            return $item + $this->documento($r, $user) + [
                'origem' => 'Já consultadas', 'data' => $r->lote?->created_at?->toDateString(),
                'tambem_encontrada' => $tambemEncontrada,
                'ver_url' => route('app.consulta.lote.show', ['id' => $r->consulta_lote_id], false),
            ];
        })->values()->all();
        $registrosBens = BemEncontrado::with(['cliente', 'participante'])->whereIn('id', $encontradas->take(10)->pluck('id'))->get()->keyBy('id');
        $resultado['encontradas'] = $encontradas->take(10)->map(function ($row) use ($user, $registrosBens) {
            $bem = $registrosBens[$row->id];
            $registro = $bem->registro() ?? [];
            $dados = array_filter([
                'imovel_matricula' => $registro['matricula'] ?? null,
                'imovel_cartorio' => isset($registro['cartorio_numero']) ? (string) $registro['cartorio_numero'] : null,
                'imovel_municipio' => $bem->municipio, 'imovel_uf' => $bem->uf,
            ], fn ($v) => is_string($v) && $v !== '');

            return $this->item('bem:'.$bem->id, $dados, $bem, $user) + [
                'cartorio_nome' => $registro['cartorio'] ?? null,
                'origem' => 'Encontradas em consultas', 'data' => $bem->consultado_em?->toDateString(),
                'ver_url' => null, 'estado' => 'Referência encontrada; não equivale a documento adquirido ou propriedade',
            ];
        })->values()->all();

        return $resultado;
    }

    private function documento(ConsultaResultado $resultado, User $owner): array
    {
        $estado = 'Documento ausente no arquivo local';
        foreach (['registradores_matricula', 'registradores_certidao', 'registradores_matricula_direta', 'registradores_certidao_direta'] as $fonte) {
            $bloco = $resultado->resultado_dados[$fonte] ?? null;
            if (! is_array($bloco)) {
                continue;
            }
            if (! empty($bloco['comprovante_excluido_em'])) {
                $estado = 'Documento excluído';

                continue;
            }
            if (($bloco['status_consulta'] ?? '') === 'EM_EMISSAO') {
                $estado = 'Documento em emissão';

                continue;
            }
            $path = $bloco['comprovante_arquivo'] ?? null;
            if (is_string($path) && str_starts_with($path, 'comprovantes/'.$owner->id.'/')
                && ! str_contains($path, '..') && Storage::disk('local')->exists($path)) {
                return ['estado' => 'Documento disponível', 'documento_url' => route('app.consulta.comprovante', [$resultado, $fonte], false).'?preview=1'];
            }
        }

        return ['estado' => $estado, 'documento_url' => null];
    }

    private function item(string $referencia, array $dados, $registro, User $owner): array
    {
        $alvo = $registro->cliente ?: $registro->participante;
        $ref = $alvo && (int) $alvo->user_id === (int) $owner->id
            ? ($registro->cliente ? 'cliente:' : 'participante:').$alvo->id : null;

        return ['referencia' => $referencia, 'dados' => $dados, 'alvo_ref' => $ref,
            'alvo_nome' => $ref ? ($alvo->razao_social ?: $alvo->nome) : null];
    }
}
