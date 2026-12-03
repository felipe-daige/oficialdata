<?php

namespace App\Http\Controllers\Ficha;

use App\Http\Controllers\Controller;
use App\Models\FichaPedido;
use App\Services\Ficha\LoginFicha;
use App\Support\Ficha\MarcaFicha;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Área logada da Ficha: entrar pelo link no e-mail, sair e "Meus pedidos". Liga com a venda. */
class AreaFichaController extends Controller
{
    private const RESPOSTA = 'Se este e-mail tiver pedidos na Ficha do Imóvel, enviamos um link para entrar. Confira a caixa de entrada e o spam.';

    public function __construct(private LoginFicha $login) {}

    public function entrar(): Response
    {
        $this->exigir();

        return $this->tela('ficha.entrar', ['titulo' => 'Entrar | '.MarcaFicha::NOME]);
    }

    public function pedirLink(Request $request): RedirectResponse
    {
        $this->exigir();
        $dados = $request->validate(['email' => 'required|email:rfc|max:190'], ['required' => 'Informe o seu e-mail.', 'email' => 'Confira o seu e-mail.']);
        $this->login->pedir($dados['email']);

        return redirect()->to(MarcaFicha::url('/entrar'))->with('status', self::RESPOSTA);
    }

    /** Abrir o link só mostra o botão: quem abre sozinho (antivírus de e-mail) não gasta nem entra. */
    public function link(Request $request, string $nonce): Response
    {
        $this->exigir();
        if ($this->login->podeEntrar(Auth::user())) {
            return redirect()->to(MarcaFicha::url('/conta/pedidos'));
        }
        $user = $request->hasValidSignature() ? $this->login->quem($nonce) : null;
        if ($user === null) {
            return $this->linkInvalido();
        }

        return $this->tela('ficha.entrar-confirmar', ['titulo' => 'Entrar | '.MarcaFicha::NOME,
            'email' => $user->email, 'acao' => $request->fullUrl()]);
    }

    /** O clique no botão (POST com CSRF) gasta o link e entra. */
    public function confirmar(Request $request, string $nonce): Response
    {
        $this->exigir();
        $user = $request->hasValidSignature() ? $this->login->consumir($nonce) : null;
        if ($user === null) {
            return $this->linkInvalido();
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->to(MarcaFicha::url('/conta/pedidos'));
    }

    private function linkInvalido(): Response
    {
        return $this->tela('ficha.entrar', ['titulo' => 'Entrar | '.MarcaFicha::NOME,
            'erroLink' => 'Este link já foi usado ou venceu. Peça um novo abaixo.']);
    }

    public function sair(Request $request): RedirectResponse
    {
        $this->exigir();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to(MarcaFicha::url('/'));
    }

    public function pedidos(): Response
    {
        $this->exigir();
        $user = Auth::user();
        if (! $this->login->podeEntrar($user)) {
            return redirect()->to(MarcaFicha::url('/entrar'));
        }

        return $this->tela('ficha.conta-pedidos', [
            'titulo' => 'Meus pedidos | '.MarcaFicha::NOME,
            // Os pedidos da conta: com equipe, o dono e os colegas veem todos, com quem pediu.
            'pedidos' => FichaPedido::with('autor')->where('user_id', $user->accountOwner()->id)->latest('id')->limit(100)->get(),
        ]);
    }

    private function exigir(): void
    {
        abort_unless((bool) config('app.ficha_compra'), 404);
    }

    /** O link de entrada carrega a assinatura na URL: nada de cache nem Referer. */
    private function tela(string $view, array $dados): Response
    {
        $resposta = response()->view($view, $dados + ['descricao' => 'Área do cliente da Ficha do Imóvel.', 'canonical' => MarcaFicha::url('/'), 'privado' => true]);
        $resposta->headers->set('Cache-Control', 'no-store, private');
        $resposta->headers->set('Referrer-Policy', 'no-referrer');

        return $resposta;
    }
}
