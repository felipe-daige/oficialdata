<?php

namespace App\Http\Controllers\Ficha;

use App\Http\Controllers\Controller;
use App\Services\Ficha\LoginFicha;
use App\Services\Ficha\MarcaImobiliaria;
use App\Support\Ficha\MarcaFicha;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** A marca da imobiliária no PDF, no perfil e em Plano e crédito: salvar, remover e a prévia da logo. */
class MarcaFichaController extends Controller
{
    public function __construct(private MarcaImobiliaria $marcas, private LoginFicha $login) {}

    public function salvar(Request $request): RedirectResponse
    {
        $user = $this->conta();
        $perfil = $request->input('origem') === 'perfil';
        $validator = validator($request->all(), [
            'nome' => ['required', 'string', 'min:2', 'max:80'],
            'contato' => ['nullable', 'string', 'max:120'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
        ], [
            'nome.required' => 'Escreva o nome da imobiliária.',
            'nome.min' => 'Use pelo menos duas letras no nome.',
            'nome.max' => 'Use até 80 letras no nome.',
            'contato.max' => 'Use até 120 letras no contato.',
            'logo.mimes' => 'A logo precisa ser uma imagem PNG, JPG ou WebP.',
            'logo.max' => 'A logo pode ter até 4 MB.',
        ]);

        if ($perfil && $validator->fails()) {
            return $this->voltar()->withErrors($validator, 'marca')->withInput();
        }
        $dados = $validator->validate();

        try {
            $this->marcas->salvar($user, $dados, $request->file('logo'));
        } catch (RuntimeException $e) {
            return $this->voltar()->withErrors(['logo' => $e->getMessage()], $perfil ? 'marca' : 'default')->withInput();
        }

        return $this->voltar()->with($perfil ? 'statusMarca' : 'status', 'Pronto. A sua marca está salva.');
    }

    public function remover(Request $request): RedirectResponse
    {
        $aviso = $request->input('origem') === 'perfil' ? 'statusMarca' : 'status';
        try {
            $this->marcas->remover($this->conta());
        } catch (RuntimeException $e) {
            return $this->voltar()->with($aviso, $e->getMessage());
        }

        return $this->voltar()->with($aviso, 'Marca removida. Os próximos relatórios saem só com a marca da Ficha.');
    }

    public function logo(): Response
    {
        $png = $this->marcas->logo($this->conta());
        abort_if($png === null, 404);

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function conta(): \App\Models\User
    {
        abort_unless((bool) config('app.ficha_compra'), 404);
        $user = Auth::user();
        abort_unless($this->login->podeEntrar($user), 403);

        return $user;
    }

    private function voltar(): RedirectResponse
    {
        // Salva da janela "Gerar com a minha marca" do pedido: volta ao pedido, com a janela aberta.
        $pedido = (string) request()->input('pedido', '');
        if (preg_match('/^[A-Za-z0-9]{12}$/', $pedido) === 1) {
            return redirect()->to(MarcaFicha::url('/app/pedido/'.$pedido).'#marca');
        }

        if (request()->input('origem') === 'perfil') {
            return redirect()->to(MarcaFicha::url('/app/perfil').'#marca');
        }

        return redirect()->to(MarcaFicha::url('/app/plano').'#marca');
    }
}
