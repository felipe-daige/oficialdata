<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Support\CatalogoComercialArquivo;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Entrega o catálogo comercial em PDF — a peça que o comercial manda por e-mail, agora também na
 * mão de quem está na vitrine.
 *
 * O arquivo é o MESMO que o `catalogo:pdf` gera: ele mora em `storage/app/catalogo/`, que é o
 * volume compartilhado com o contêiner de RPA (`/dados/app/catalogo` lá) — o Laravel escreve o
 * HTML, o Chrome de lá imprime o PDF de volta no mesmo lugar, e este controller o serve. Não há
 * segunda cópia a sincronizar.
 *
 * ⚠️ **Não gera nada sob demanda, e é decisão.** Imprimir exige o Chrome do outro contêiner, e o
 * app não tem socket do Docker para chamá-lo; um clique do usuário não pode depender disso. A peça
 * é regerada à mão quando o catálogo muda de forma relevante — ver `docs/comercial/catalogo-pdf.md`.
 *
 * 🔴 **Sem gate de plano** (decisão do Felipe, 2026-09-15): o PDF traz preço de TABELA e nome de
 * fonte, a mesma informação que a vitrine mostra a todo usuário e que a landing publica sem login.
 * O que ele NÃO traz é o preço do comprador — `CatalogoPecaComercial` monta a peça sem `userId`,
 * então nenhum desconto de plano ou acordo vaza aqui.
 */
class CatalogoComercialController extends Controller
{
    public function __invoke(): BinaryFileResponse
    {
        // Quem acha o arquivo é o `CatalogoComercialArquivo`, e não este controller: a vitrine
        // precisa da MESMA resposta para decidir se desenha o botão. Duas buscas independentes
        // divergem, e a tela passaria a oferecer um download que a rota não tem.
        $pdf = CatalogoComercialArquivo::atual();

        abort_if($pdf === null, 404, 'O catálogo ainda não foi gerado.');

        return response()->download($pdf, CatalogoComercialArquivo::NOME_DOWNLOAD, [
            // Sem o tipo explícito o navegador recebe `application/octet-stream` e alguns clientes
            // de e-mail passam a tratar o anexo como binário desconhecido.
            'Content-Type' => 'application/pdf',
        ]);
    }
}
