<?php

namespace App\Support\Ficha;

use App\Services\Ficha\AdminFontesFicha;
use App\Services\Ficha\AdminPedidosFicha;
use Symfony\Component\HttpFoundation\Response;

class PaginaAdminFicha
{
    public function __construct(private AdminPedidosFicha $pedidos) {}

    public function exibir(string $view, string $titulo, array $dados, ?string $aba = null): Response
    {
        return response()->view('ficha.admin.'.$view, $dados + [
            'titulo' => $titulo.' | Admin da '.MarcaFicha::NOME,
            'descricao' => 'Área administrativa da Ficha do Imóvel.',
            'canonical' => url()->current(),
            'privado' => true,
            'adminAba' => $aba ?? $view,
            'totalFila' => $dados['totalFila'] ?? $this->pedidos->fila()->count(),
            // Só o cache: o menu não chama a API em toda página.
            'fontesFora' => app(AdminFontesFicha::class)->temForaEmCache(),
        ]);
    }
}
