<?php

namespace App\Http\Controllers\Dashboard;

use App\Services\Estudio\AlertasEstudio;
use App\Services\Estudio\AvisosEstudio;
use App\Services\Monitoramento\ResolverRegraAvisoProcessual;
use App\Support\AccountContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class EstudioAlertasController
{
    public function __construct(private AlertasEstudio $alertas, private AvisosEstudio $avisos) {}

    public function index(Request $request): JsonResponse
    {
        $contexto = $this->contexto();
        $dados = $request->validate($this->filtros() + ['pagina' => ['sometimes', 'integer', 'min:1']]);

        return $this->json($this->alertas->listar(Auth::id(), $contexto, $dados));
    }

    public function vistos(Request $request): JsonResponse
    {
        $contexto = $this->contexto(escrita: true);
        $dados = $request->validate($this->filtros() + [
            'tudo' => ['sometimes', 'boolean'],
            'ids' => [Rule::excludeIf($request->boolean('tudo')), 'required', 'array', 'min:1', 'max:1000'],
            'ids.*' => ['integer', 'min:1'],
        ]);

        return $this->json($this->alertas->alterar(Auth::id(), $contexto, $dados));
    }

    public function desfazer(Request $request): JsonResponse
    {
        $contexto = $this->contexto(escrita: true);
        $dados = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:200'],
        ]);

        return $this->json($this->alertas->alterar(Auth::id(), $contexto, $dados, desfazer: true));
    }

    public function avisos(): JsonResponse
    {
        $contexto = $this->contexto();

        return $this->json($this->avisos->ler(Auth::id(), $contexto));
    }

    public function salvarAvisos(Request $request): JsonResponse
    {
        $contexto = $this->contexto(escrita: true);
        $frequencias = Rule::in([...ResolverRegraAvisoProcessual::FREQUENCIAS, 'personalizado']);
        $dados = $request->validate([
            'email_ligado' => ['sometimes', 'boolean'],
            'whatsapp_ligado' => ['sometimes', 'boolean'],
            'urgentes' => ['sometimes', $frequencias],
            'outras' => ['sometimes', $frequencias],
            'hora' => ['sometimes', 'date_format:H:i'],
            'silencio' => ['sometimes', 'nullable', 'array:inicio,fim', 'required_array_keys:inicio,fim'],
            'silencio.inicio' => ['required_with:silencio', 'date_format:H:i'],
            'silencio.fim' => ['required_with:silencio', 'date_format:H:i'],
            'frequencia_monitoramento' => ['sometimes', $frequencias],
        ]);

        return $this->json($this->avisos->salvar(Auth::id(), $contexto, $dados));
    }

    private function filtros(): array
    {
        return [
            'familia' => ['nullable', Rule::in(array_keys(AlertasEstudio::CONTAGENS))],
            'q' => ['nullable', 'string', 'max:200'],
        ];
    }

    private function contexto(bool $escrita = false): AccountContext
    {
        abort_unless(EstudioController::liberado(), 403);
        $contexto = app(AccountContext::class);
        abort_if($escrita && $contexto->isReadOnly(), 403);

        return $contexto;
    }

    private function json(array $dados): JsonResponse
    {
        return response()->json($dados)->header('Cache-Control', 'private, no-store');
    }
}
