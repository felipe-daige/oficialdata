<?php

namespace App\Http\Controllers\Ficha;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Ficha\EquipeFicha;
use App\Services\Ficha\LoginFicha;
use App\Support\Ficha\MarcaFicha;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Equipe do plano da Ficha: a tela da conta e o aceite do convite. Liga com a venda (FICHA_COMPRA).
 * Regras em {@see EquipeFicha}.
 */
class EquipeFichaController extends Controller
{
    public function __construct(private EquipeFicha $equipe, private LoginFicha $login) {}

    public function equipe(): Response
    {
        $this->exigir();
        $conta = $this->conta();
        if ($conta === null) {
            return redirect()->to(MarcaFicha::url('/entrar'));
        }

        return $this->tela('ficha.area.equipe', [
            'titulo' => 'Equipe | '.MarcaFicha::NOME,
            'equipe' => $this->equipe->resumo($conta),
            'uso' => app(\App\Support\Ficha\AreaFicha::class)->usoDoMes($conta),
            'planosComEquipe' => collect((array) config('planos.ficha', []))->filter(fn ($p) => (int) $p['assentos'] > 1),
        ]);
    }

    public function convidar(Request $request): RedirectResponse
    {
        return $this->acao(function (User $conta) use ($request) {
            $email = $request->validate(['email' => 'required|email:rfc|max:190'], [
                'email.required' => 'Informe o e-mail de quem você quer convidar.',
                'email.email' => 'Confira o e-mail.',
            ])['email'];
            $this->equipe->convidar($conta, $email, $request->ip());

            return 'Convite enviado para '.mb_strtolower(trim($email)).'.';
        });
    }

    public function cancelarConvite(Request $request, int $convite): RedirectResponse
    {
        return $this->acao(function (User $conta) use ($request, $convite) {
            $this->equipe->cancelarConvite($conta, $convite, $request->ip());

            return 'Convite cancelado.';
        });
    }

    public function remover(Request $request, int $membro): RedirectResponse
    {
        return $this->acao(function (User $conta) use ($request, $membro) {
            $this->equipe->remover($conta, $membro, $request->ip());

            return 'Pessoa removida da equipe.';
        });
    }

    /** Abrir o link só mostra o convite (antivírus de e-mail abre links sozinho): entra no clique. */
    public function convite(string $token): Response
    {
        $this->exigir();
        $convite = $this->equipe->convite($token);
        if ($convite === null) {
            return $this->conviteInvalido();
        }

        return $this->tela('ficha.convite', [
            'titulo' => 'Convite | '.MarcaFicha::NOME,
            'convite' => $convite,
            'conta' => $this->equipe->nomeDaConta($convite->account),
            'novo' => $this->equipe->convidado($convite) === null,
            'token' => $token,
        ]);
    }

    public function aceitar(Request $request, string $token): Response
    {
        $this->exigir();
        $convite = $this->equipe->convite($token);
        if ($convite === null) {
            return $this->conviteInvalido();
        }
        $novo = $this->equipe->convidado($convite) === null;
        $dados = $request->validate($novo ? ['nome' => 'required|string|min:3|max:120|regex:/\pL/u', 'password' => 'required|string|min:8|max:200|confirmed', 'aceite_termos' => 'accepted'] : [], [
            'nome.required' => 'Informe o seu nome.',
            'nome.min' => 'Informe o seu nome.',
            'nome.regex' => 'Escreva o nome com letras, não o número do documento.',
            'password.required' => 'Crie uma senha.',
            'password.min' => 'A senha precisa ter pelo menos 8 caracteres.',
            'password.confirmed' => 'As duas senhas não são iguais.',
            'aceite_termos.accepted' => 'Aceite os termos de uso para continuar.',
        ]);

        try {
            $user = $this->equipe->aceitar($token, $dados['nome'] ?? null, $request->ip(), $request->userAgent(), $dados['password'] ?? null);
        } catch (RuntimeException $e) {
            return $this->conviteInvalido($e->getMessage());
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->to(MarcaFicha::url('/app/relatorios'))->with('status', 'Você entrou na equipe. Os pedidos da conta aparecem aqui.');
    }

    /** @param  \Closure(User): string  $fazer */
    private function acao(\Closure $fazer): RedirectResponse
    {
        $this->exigir();
        $conta = $this->conta();
        if ($conta === null) {
            return redirect()->to(MarcaFicha::url('/entrar'));
        }

        try {
            $aviso = $fazer($conta);
        } catch (ModelNotFoundException) {
            // Convite ou pessoa de outra conta (ou que já saiu): não existe para quem pede.
            abort(404);
        } catch (RuntimeException $e) {
            $aviso = $e->getMessage();
        }

        return redirect()->to(MarcaFicha::url('/app/equipe'))->with('status', $aviso);
    }

    private function conviteInvalido(?string $motivo = null): Response
    {
        return $this->tela('ficha.convite', ['titulo' => 'Convite | '.MarcaFicha::NOME, 'convite' => null,
            'motivo' => $motivo ?? EquipeFicha::CONVITE_INVALIDO]);
    }

    private function conta(): ?User
    {
        $user = Auth::user();

        return $this->login->podeEntrar($user) ? $user : null;
    }

    private function exigir(): void
    {
        abort_unless((bool) config('app.ficha_compra'), 404);
    }

    /** O convite carrega o token na URL: nada de cache nem Referer. */
    private function tela(string $view, array $dados): Response
    {
        $resposta = response()->view($view, $dados + ['descricao' => 'Área do cliente da Ficha do Imóvel.', 'canonical' => MarcaFicha::url('/'), 'privado' => true]);
        $resposta->headers->set('Cache-Control', 'no-store, private');
        $resposta->headers->set('Referrer-Policy', 'no-referrer');

        return $resposta;
    }
}
