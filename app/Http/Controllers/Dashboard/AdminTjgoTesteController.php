<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Services\Consultas\Providers\ProjudiTjgoProvider;
use App\Support\Documento;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class AdminTjgoTesteController extends Controller
{
    use RespondeAjax;

    public function __construct(private readonly ProjudiTjgoProvider $provider) {}

    public function index(Request $request)
    {
        $view = 'autenticado.admin.tjgo-teste';
        $data = ['custoSolver' => (float) config('consultas.providers.projudi_tjgo.custo_captcha')];
        if (! $this->isAjaxRequest($request)) {
            $data['initialView'] = $view;
            $view = 'autenticado.layouts.app';
        }

        return response()->view($view, $data)->header('Cache-Control', 'private, no-store');
    }

    public function consultar(Request $request)
    {
        $dados = $request->validate([
            'tipo' => ['required', 'in:oab,documento'],
            'alvo' => ['required', 'string', 'max:40'],
            'recorte' => ['required', 'in:padrao,arquivado'],
            'pagina' => ['required', 'integer', 'min:1', 'max:40'],
        ]);
        if ($dados['tipo'] === 'oab') {
            $alvo = strtoupper(preg_replace('/\s/', '', $dados['alvo']));
            if (! preg_match('/^[A-Z]{2}\d{1,8}[NABS]$/', $alvo)) {
                throw ValidationException::withMessages(['alvo' => 'Informe UF, número e complemento da OAB, por exemplo GO12345N.']);
            }
            $params = ['oab' => $alvo, 'carteira_oab' => true];
        } else {
            $alvo = Documento::normalizar($dados['alvo']);
            if (! preg_match('/^(?:\d{11}|\d{14})$/', $alvo) || ! Documento::valido($alvo)) {
                throw ValidationException::withMessages(['alvo' => 'Informe um CPF ou CNPJ válido.']);
            }
            $params = ['documento' => $alvo];
        }
        $params['pagina'] = (int) $dados['pagina'];
        if ($dados['recorte'] === 'arquivado') {
            $params['status_processo'] = 'arquivado';
        }
        try {
            $r = $this->provider->consultar('projudi_tjgo/tjgo', $params);
        } catch (\Throwable) {
            return response()->json(['status' => 'indisponivel', 'mensagem' => 'Não foi possível confirmar a consulta na origem. Isso não comprova ausência de processos.'], 503)
                ->header('Cache-Control', 'private, no-store');
        }
        $data = $r->raw['data'][0] ?? [];
        $processos = [];
        foreach ($data['processos'] ?? [] as $p) {
            if (! is_array($p) || ! empty($p['ficha_restrita']) || ! empty($p['leitura_rasa'])) {
                continue;
            }
            $processos[] = array_intersect_key($p, array_flip(['processo', 'situacao', 'grau', 'classe', 'serventia', 'polo_ativo', 'polo_passivo']));
        }

        return response()->json([
            'status' => $r->status,
            'mensagem' => $r->status === 'sucesso' ? 'Consulta concluída neste recorte. Não comprova cobertura integral.' : 'A origem não confirmou a consulta. Isso não comprova ausência de processos.',
            'pagina' => $data['pagina_atual'] ?? (int) $dados['pagina'],
            'paginas' => $data['paginas'] ?? null,
            'recorte' => $dados['recorte'],
            'processos' => $processos,
            'restritos' => $data['resultados_restritos'] ?? null,
            'truncadas' => $data['fichas_truncadas'] ?? null,
            'custo_solver_estimado' => $r->price,
        ])->header('Cache-Control', 'private, no-store');
    }
}
