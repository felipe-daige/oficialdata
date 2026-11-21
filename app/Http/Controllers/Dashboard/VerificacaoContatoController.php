<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Rules\TelefoneBr as RegraTelefoneBr;
use App\Services\Auth\CodigoCelularService;
use App\Services\Auth\VerificacaoCelularException;
use App\Support\AccountContext;
use App\Support\Auth\VerificacaoExigida;
use App\Support\TelefoneBr;
use Illuminate\Http\Request;

/**
 * Tela de trava /app/verificar-contato: código no WhatsApp para o celular e, se o usuário estiver
 * marcado como suspeito, confirmação do e-mail. docs/plataforma/verificacao-celular.md
 */
class VerificacaoContatoController extends Controller
{
    public function __construct(private CodigoCelularService $codigos) {}

    public function show(Request $request)
    {
        $user = $this->ator($request);
        $voltar = $this->voltarSeguro($request->query('voltar'));

        $precisaCelular = VerificacaoExigida::celular($user)
            || ($user->telefone_verificado_em === null && $request->boolean('opcional'));
        $precisaEmail = VerificacaoExigida::email($user);
        $precisaNumero = VerificacaoExigida::numero($user);

        if (! $precisaCelular && ! $precisaEmail && ! $precisaNumero) {
            return redirect($voltar);
        }

        return view('autenticado.verificar-contato', [
            'user' => $user,
            'voltar' => $voltar,
            'precisaCelular' => $precisaCelular,
            'precisaEmail' => $precisaEmail,
            'precisaNumero' => $precisaNumero,
            'ehCelular' => TelefoneBr::ehCelular($user->telefone),
            'telefoneFormatado' => TelefoneBr::formatar($user->telefone),
            'codigoPendente' => $this->codigos->temCodigoPendente($user),
            'segundosReenvio' => $this->codigos->segundosParaReenvio($user),
        ]);
    }

    public function enviar(Request $request)
    {
        try {
            $this->codigos->enviar($this->ator($request));
        } catch (VerificacaoCelularException $e) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $e->getMessage()], 422)
                : back()->withErrors(['envio' => $e->getMessage()]);
        }

        $mensagem = 'Enviamos o código para o seu WhatsApp.';

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => $mensagem, 'reenvio_em' => CodigoCelularService::INTERVALO_REENVIO])
            : back()->with('status', $mensagem);
    }

    public function conferir(Request $request)
    {
        $dados = $request->validate(['codigo' => ['required', 'string', 'max:10']]);
        $user = $this->ator($request);

        if (! $this->codigos->conferir($user, preg_replace('/\D/', '', $dados['codigo']) ?? '')) {
            $erro = 'Código incorreto ou expirado. Confira ou peça outro.';

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $erro], 422)
                : back()->withErrors(['codigo' => $erro]);
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'WhatsApp confirmado.']);
        }

        $voltar = $this->voltarSeguro($request->input('voltar'));

        return VerificacaoExigida::pendente($user->fresh())
            ? redirect('/app/verificar-contato?voltar='.urlencode($voltar))->with('status', 'Celular confirmado.')
            : redirect($voltar)->with('status', 'Celular confirmado.');
    }

    public function telefone(Request $request)
    {
        $dados = $request->validate(['telefone' => ['required', 'string', 'max:20', new RegraTelefoneBr]]);

        if (! TelefoneBr::ehCelular($dados['telefone'])) {
            return back()->withErrors(['telefone' => 'Informe um número de celular com WhatsApp.']);
        }

        $user = $this->ator($request);
        $this->codigos->descartar($user);
        $user->telefone = TelefoneBr::canonico($dados['telefone']);
        $user->save();

        return back()->with('status', 'Número atualizado. Peça o código para confirmar.');
    }

    private function ator(Request $request)
    {
        return app()->bound(AccountContext::class) ? app(AccountContext::class)->actor() : $request->user();
    }

    /** Só caminho interno do app; qualquer outra coisa (URL externa, `//host`) cai no painel. */
    private function voltarSeguro(mixed $voltar): string
    {
        return is_string($voltar) && preg_match('#^/app(/[A-Za-z0-9/_\-]*)?$#', $voltar) === 1
            && ! str_starts_with($voltar, '/app/verificar-contato')
            ? $voltar
            : '/app/dashboard';
    }
}
