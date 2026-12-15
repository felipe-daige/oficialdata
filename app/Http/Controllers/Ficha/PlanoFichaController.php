<?php

namespace App\Http\Controllers\Ficha;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\DocumentoValido;
use App\Rules\TelefoneBr;
use App\Services\Ficha\AssinaturaFicha;
use App\Services\Ficha\CompradorFicha;
use App\Services\Ficha\LoginFicha;
use App\Support\Ficha\MarcaFicha;
use App\Support\Ficha\OrigemFicha;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Planos da Ficha: a vitrine, a assinatura (fatura no Asaas) e "Meu plano". Liga com a venda
 * (FICHA_COMPRA). Quem assina sem estar logado informa os dados como num pedido: a conta nasce como
 * a do comprador avulso, e o acesso depois é pelo link no e-mail.
 */
class PlanoFichaController extends Controller
{
    public function __construct(private AssinaturaFicha $assinaturas, private LoginFicha $login) {}

    public function planos(Request $request): Response
    {
        $this->exigir();
        $conta = $this->conta();
        // Os planos são uma seção do início (09/12/2026); esta tela é o passo de assinar o plano escolhido.
        // Logado, a tela é /app/planos (`FichaLogadoSoNaArea`, 13/12/2026) e lista todos.
        if (! $request->filled('plano') && $conta === null) {
            $origem = OrigemFicha::consulta(OrigemFicha::parametros($request->query()));

            return redirect()->to(MarcaFicha::url('/').$origem.'#planos');
        }

        return $this->tela('ficha.planos', [
            'titulo' => 'Planos | '.MarcaFicha::NOME,
            'descricao' => 'Assinatura mensal da Ficha do Imóvel: crédito para os relatórios e desconto em todo pedido.',
            'canonical' => MarcaFicha::url('/planos'),
            'planos' => $this->assinaturas->planos(),
            'conta' => $conta,
            'resumo' => $conta !== null ? $this->assinaturas->resumo($conta) : null,
            'dono' => $conta !== null && ! $this->assinaturas->dono($conta) ? $conta->accountOwner() : null,
        ]);
    }

    public function assinar(Request $request, string $plano, CompradorFicha $compradores): JsonResponse
    {
        $this->exigir();
        $conta = $this->conta();
        $dados = $request->validate(($conta === null ? [
            'comprador.nome' => 'required|string|min:3|max:120|regex:/\pL/u',
            'comprador.email' => 'required|email:rfc|max:190',
            'comprador.documento' => ['bail', 'required', 'string', 'max:20', new DocumentoValido],
            'comprador.telefone' => ['nullable', 'string', 'max:20', new TelefoneBr],
        ] : []) + ['aceite_termos' => 'accepted'], [
            'required' => 'Preencha todos os campos.',
            'comprador.email.email' => 'Confira o seu e-mail.',
            'comprador.nome.regex' => 'Escreva o nome com letras, não o número do documento.',
            'aceite_termos.accepted' => 'Aceite os termos de uso para continuar.',
        ]);

        try {
            $user = $conta ?? $compradores->garantir($dados['comprador'], $request->ip(), $request->userAgent(), OrigemFicha::doFormulario($request->input('origem_utm')));

            return response()->json(['url' => $this->assinaturas->assinar($user, $plano)]);
        } catch (RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['erro' => 'Não conseguimos abrir a assinatura agora. Tente de novo em instantes.'], 422);
        }
    }

    public function meuPlano(): Response
    {
        $this->exigir();
        $conta = $this->conta();
        if ($conta === null) {
            return redirect()->to(MarcaFicha::url('/entrar'));
        }

        return $this->tela('ficha.area.plano', [
            'titulo' => 'Plano e crédito | '.MarcaFicha::NOME,
            'descricao' => 'Área do cliente da Ficha do Imóvel.',
            'canonical' => MarcaFicha::url('/'),
            'privado' => true,
            'p' => app(\App\Support\Ficha\AreaFicha::class)->plano($conta),
            'dono' => $this->assinaturas->dono($conta) ? null : $conta->accountOwner(),
            // Sem plano, os planos aparecem na própria tela (10/12/2026), em vez de um link para o início.
            'planos' => $this->assinaturas->planos(),
            // Marca da imobiliária no PDF (15/12/2026): o formulário só para o dono com plano.
            'marca' => app(\App\Services\Ficha\MarcaImobiliaria::class)->da($conta),
            'marcaLiberada' => app(\App\Services\Ficha\MarcaImobiliaria::class)->liberada($conta),
        ]);
    }

    public function cancelar(): RedirectResponse
    {
        $this->exigir();
        $conta = $this->conta();
        if ($conta === null) {
            return redirect()->to(MarcaFicha::url('/entrar'));
        }

        try {
            $this->assinaturas->cancelar($conta);
            $aviso = 'Assinatura cancelada. O plano e o crédito seguem até o fim do mês já pago.';
        } catch (RuntimeException $e) {
            $aviso = $e->getMessage();
        } catch (\Throwable $e) {
            report($e);
            $aviso = 'Não conseguimos cancelar agora. Tente de novo em instantes.';
        }

        return redirect()->to(MarcaFicha::url('/app/plano'))->with('status', $aviso);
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

    private function tela(string $view, array $dados): Response
    {
        $resposta = response()->view($view, $dados);
        $resposta->headers->set('Cache-Control', 'no-store, private');

        return $resposta;
    }
}
