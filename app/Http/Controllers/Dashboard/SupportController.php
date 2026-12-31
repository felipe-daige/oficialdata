<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SupportController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    private const AUTH_SUPPORT_VIEW = 'autenticado.suporte.index';

    public function index(Request $request)
    {
        $context = $this->buildPrefillData($request);

        if ($this->isAjaxRequest($request)) {
            return response()
                ->view(self::AUTH_SUPPORT_VIEW, $context)
                ->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => self::AUTH_SUPPORT_VIEW,
        ], $context));
    }

    public function store(Request $request): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $validated = $request->validate([
            'categoria' => 'required|string|in:duvida,problema_tecnico,cobranca,sugestao',
            'assunto' => 'required|string|max:150',
            'mensagem' => 'required|string|max:2000',
            'contexto' => 'nullable|string|max:120',
            'url_origem' => 'nullable|string|max:500',
            'mensagem_erro' => 'nullable|string|max:500',
            'anexo' => AtendimentoController::ANEXO,
        ]);

        $atendimento = app(AtendimentoController::class)->criar($request, $validated);

        $successMessage = 'Solicitação enviada ao suporte com sucesso.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $successMessage,
                'atendimento' => $atendimento->id,
            ]);
        }

        return redirect()
            ->route('app.suporte.index')
            ->with('support_success', $successMessage);
    }

    private function buildPrefillData(Request $request): array
    {
        $contexto = $this->sanitizeText($request->query('contexto'), 120);
        $urlOrigem = $this->sanitizeText($request->query('url'), 500);
        $mensagemErro = $this->sanitizeText($request->query('mensagem'), 500);

        // Aviso da plataforma que já sabe o que o cliente quer pedir (ex.: liberar a relação completa
        // acima do teto de páginas) manda assunto e texto prontos — não é erro, e o formulário não
        // pode chamá-lo de "Erro em ...".
        $assuntoPronto = $this->sanitizeText($request->query('assunto'), 150);
        $textoPronto = $this->sanitizeText($request->query('texto'), 1000);

        $assunto = old('assunto');
        if ($assunto === null && $assuntoPronto !== '') {
            $assunto = $assuntoPronto;
        }
        if ($assunto === null && $urlOrigem !== '') {
            $assunto = Str::limit('Erro em '.$urlOrigem, 150, '');
        }

        $mensagem = old('mensagem');
        if ($mensagem === null && $textoPronto !== '') {
            $mensagem = $textoPronto;
        }
        if ($mensagem === null && $mensagemErro !== '') {
            $mensagem = trim($mensagemErro."\n\nDescreva abaixo o que estava fazendo quando o erro aconteceu:");
        }

        return [
            'supportCategories' => [
                'duvida' => 'Dúvida',
                'problema_tecnico' => 'Problema técnico',
                'cobranca' => 'Cobrança',
                'sugestao' => 'Sugestão',
            ],
            'prefillContext' => [
                'contexto' => old('contexto', $contexto),
                'url_origem' => old('url_origem', $urlOrigem),
                'mensagem_erro' => old('mensagem_erro', $mensagemErro),
                'assunto' => $assunto ?? '',
                'mensagem' => $mensagem ?? '',
                'categoria' => old('categoria', $contexto !== '' ? 'problema_tecnico' : 'duvida'),
            ],
        ];
    }

    private function sanitizeText(mixed $value, int $maxLength): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        $sanitized = strip_tags((string) $value);
        $sanitized = preg_replace('/\s+/u', ' ', $sanitized) ?? '';

        return Str::limit(trim($sanitized), $maxLength, '');
    }
}
