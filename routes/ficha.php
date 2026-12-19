<?php

use App\Http\Controllers\Ficha\AdminClientesFichaController;
use App\Http\Controllers\Ficha\AdminFichaController;
use App\Http\Controllers\Ficha\AdminNumerosFichaController;
use App\Http\Controllers\Ficha\AreaFichaController;
use App\Http\Controllers\Ficha\CompraFichaController;
use App\Http\Controllers\Ficha\EquipeFichaController;
use App\Http\Controllers\Ficha\PlanoFichaController;
use App\Http\Controllers\Ficha\SiteFichaController;
use App\Http\Middleware\AdminFicha;
use App\Http\Middleware\FichaLogadoSoNaArea;
use App\Support\Ficha\MarcaFicha;
use App\Support\Ficha\OrigemFicha;
use Illuminate\Support\Facades\Route;

/*
| Ficha do Imóvel: marca própria de imóveis no host de FICHA_URL.
| Incluído por routes/web.php ANTES das rotas sem domínio, como o portal da API: no host da Ficha
| a rota dela precisa casar primeiro. `Route::domain()` é resolvido no registro, então ligar ou
| trocar FICHA_URL em produção exige config:cache e route:cache.
*/
if (! MarcaFicha::ativo()) {
    return;
}

Route::domain(MarcaFicha::dominio())->name('ficha.')->middleware(FichaLogadoSoNaArea::class)->group(function () {
    // Logado só vê a área `/app` (Felipe, 13/12/2026): cada página do site tem par lá dentro, e o desvio
    // de um para o outro é do `FichaLogadoSoNaArea`, pelo nome da rota. Rota sem par passa direto.
    Route::get('/', [SiteFichaController::class, 'inicio'])->name('inicio');
    // O QR no fim do PDF da Ficha (16/12/2026). Serve a quem recebeu o PDF, com ou sem conta.
    Route::get('/v/{codigo}', \App\Http\Controllers\Ficha\ConferenciaFichaController::class)->where('codigo', '[A-Za-z0-9\-]{1,120}')
        ->middleware('throttle:60,1,ficha-conferencia')->name('conferencia');
    Route::get('/produtos/{slug}', [SiteFichaController::class, 'produto'])->where('slug', '[a-z0-9-]+')->name('produto');
    // A lista de consultas avulsas virou seção do início (09/12/2026): o endereço antigo leva até ela.
    Route::get('/certidoes', function () {
        $origem = OrigemFicha::consulta(OrigemFicha::parametros(request()->query()));

        return redirect()->to(MarcaFicha::url('/').$origem.'#documentos', 301);
    })->name('certidoes');

    // Compra avulsa, atrás de FICHA_COMPRA. O pedido já pago segue acessível.
    $vendaveis = implode('|', array_keys(\App\Services\Ficha\PedidoFichaService::PRODUTOS));
    Route::get('/produtos/{produto}/pedir', [CompraFichaController::class, 'formulario'])->where('produto', $vendaveis)->name('pedir');
    Route::post('/produtos/{produto}/cotar', [CompraFichaController::class, 'cotar'])->where('produto', $vendaveis)->middleware('throttle:20,1,ficha-cotar')->name('cotar');
    Route::post('/produtos/{produto}/pagar', [CompraFichaController::class, 'pagar'])->where('produto', $vendaveis)->middleware('throttle:5,10,ficha-pagar')->name('pagar');
    // Documentos avulsos do ONR (pesquisa prévia, matrícula, inteiro teor), também atrás de FICHA_COMPRA.
    $documentos = implode('|', array_map(fn ($p) => substr($p, strlen(\App\Support\Ficha\DocumentosFicha::PREFIXO)), \App\Support\Ficha\DocumentosFicha::produtos()));
    // e-Protocolo: o título em PDF sobe antes da cotação, pela API de anexos da OficialData (09/12/2026).
    // "Já tenho a matrícula" (15/12/2026): o PDF sobe pela API de anexos antes do preço, como o título do e-Protocolo.
    Route::post('/documentos/leitura-matricula/arquivo', [CompraFichaController::class, 'arquivoLeitura'])->middleware('throttle:10,1,ficha-titulo')
        ->name('documento.leitura.arquivo');
    Route::post('/documentos/protocolo-eletronico/titulo', [CompraFichaController::class, 'tituloEProtocolo'])->middleware('throttle:10,1,ficha-titulo')
        ->name('documento.eprotocolo.titulo');
    Route::get('/documentos/{documento}', [SiteFichaController::class, 'documento'])->where('documento', $documentos)->name('documento');
    Route::get('/documentos/{documento}/pedir', [CompraFichaController::class, 'formularioDocumento'])->where('documento', $documentos)->name('documento.pedir');
    Route::post('/documentos/{documento}/cotar', [CompraFichaController::class, 'cotarDocumento'])->where('documento', $documentos)->middleware('throttle:20,1,ficha-cotar')->name('documento.cotar');
    Route::post('/documentos/{documento}/pagar', [CompraFichaController::class, 'pagarDocumento'])->where('documento', $documentos)->middleware('throttle:5,10,ficha-pagar')->name('documento.pagar');
    // Cidades e cartórios de um estado, do rol que está no próprio código (não chama a API).
    Route::get('/documentos/cartorios/{uf}', [CompraFichaController::class, 'cartorios'])->where('uf', '[A-Za-z]{2}')
        ->middleware('throttle:60,1,ficha-cartorios')->name('documento.cartorios');
    // Cadeia dominial: pede o orçamento ao cartório, grátis (o Pix só vem depois do "Aprovar e pagar").
    Route::post('/documentos/quem-foi-dono/orcamento', [CompraFichaController::class, 'orcamentoDocumento'])->middleware('throttle:5,10,ficha-pagar')
        ->name('documento.orcamento');
    // Certidão por tipo: a tela pergunta o preço da cotação até o robô terminar (não cobra).
    Route::get('/documentos/{documento}/cotacao/{id}', [CompraFichaController::class, 'cotacaoDocumento'])->where(['documento' => $documentos, 'id' => '[0-9]+'])
        ->middleware('throttle:60,1,ficha-cotacao')->name('documento.cotacao');
    Route::middleware('throttle:60,1,ficha-pedido')->where(['token' => '[A-Za-z0-9]{40}'])->group(function () {
        Route::get('/ver/{token}', [CompraFichaController::class, 'verCliente'])->where('token', '[a-zA-Z0-9]{40}')->name('cliente.ver');
        Route::get('/pedidos/{token}', [CompraFichaController::class, 'pedido'])->name('pedido');
        Route::get('/pedidos/{token}/situacao', [CompraFichaController::class, 'situacao'])->name('pedido.situacao');
        Route::get('/pedidos/{token}/andamento', [CompraFichaController::class, 'andamento'])->withoutMiddleware('throttle:60,1,ficha-pedido')->middleware('throttle:120,1,ficha-andamento')->name('pedido.andamento');
        Route::get('/pedidos/{token}/documento', [CompraFichaController::class, 'documento'])->name('pedido.documento');
        // O visor da tela (16/12/2026): cada página do PDF em imagem. Página longa pede muitas de uma vez.
        Route::get('/pedidos/{token}/pagina/{n}', [CompraFichaController::class, 'pagina'])->where('n', '[0-9]{1,3}')->withoutMiddleware('throttle:60,1,ficha-pedido')->middleware('throttle:300,1,ficha-pagina')->name('pedido.pagina');
        Route::post('/pedidos/{token}/feito', [CompraFichaController::class, 'feito'])->name('pedido.feito');
        // Cadeia dominial: o "sim" do cliente ao orçamento do cartório (gera o Pix, ou paga com crédito e saldo).
        Route::post('/pedidos/{token}/aprovar', [CompraFichaController::class, 'aprovar'])->middleware('throttle:10,10,ficha-aprovar')->name('pedido.aprovar');
    });

    // Área logada: e-mail e senha (Felipe, 03/12/2026). Os links de uso único confirmam o e-mail
    // (`/entrar/{nonce}`) e criam a senha (`/senha/{nonce}`). Liga com a venda (FICHA_COMPRA).
    Route::get('/entrar', [AreaFichaController::class, 'entrar'])->name('entrar');
    Route::post('/entrar', [AreaFichaController::class, 'entrarComSenha'])->middleware('throttle:10,1,ficha-login')->name('entrar.senha');
    // "Continuar com Google" (10/12/2026): só existe com FICHA_GOOGLE_CLIENT_ID; o controller recusa sem ele.
    Route::post('/entrar/google', [AreaFichaController::class, 'entrarComGoogle'])->middleware('throttle:10,1,ficha-google')->name('entrar.google');
    Route::get('/criar-conta', [AreaFichaController::class, 'criarConta'])->name('criar-conta');
    Route::post('/criar-conta', [AreaFichaController::class, 'cadastrar'])->middleware('throttle:5,10,ficha-criar-conta')->name('criar-conta.salvar');
    Route::get('/senha', [AreaFichaController::class, 'esqueci'])->name('senha');
    Route::post('/senha', [AreaFichaController::class, 'pedirSenha'])->middleware('throttle:5,10,ficha-senha')->name('senha.pedir');
    Route::get('/senha/{nonce}', [AreaFichaController::class, 'senhaNova'])->where('nonce', '[A-Za-z0-9]{40}')->middleware('throttle:20,10,ficha-entrar-link')->name('senha.link');
    Route::post('/senha/{nonce}', [AreaFichaController::class, 'salvarSenha'])->where('nonce', '[A-Za-z0-9]{40}')->middleware('throttle:20,10,ficha-entrar-link')->name('senha.salvar');
    Route::get('/entrar/{nonce}', [AreaFichaController::class, 'link'])->where('nonce', '[A-Za-z0-9]{40}')->middleware('throttle:20,10,ficha-entrar-link')->name('entrar.link');
    Route::post('/entrar/{nonce}', [AreaFichaController::class, 'confirmar'])->where('nonce', '[A-Za-z0-9]{40}')->middleware('throttle:20,10,ficha-entrar-link')->name('entrar.confirmar');
    Route::post('/app/sair', [AreaFichaController::class, 'sair'])->name('sair');
    // Três telas (Felipe, 17/12/2026): Relatórios e Consultas vendem, Meus pedidos acompanha. O nome no menu segue a rota.
    Route::get('/app', [AreaFichaController::class, 'inicio'])->name('app');
    Route::get('/app/relatorios', [AreaFichaController::class, 'relatorios'])->name('conta.relatorios');
    Route::get('/app/consultas', [AreaFichaController::class, 'consultas'])->name('conta.consultas');
    Route::get('/app/pedidos', [AreaFichaController::class, 'pedidos'])->name('conta.pedidos');
    // Pessoas cadastradas ou encontradas em pedidos da conta.
    Route::post('/app/pessoas/pedido/{token}/{posicao}', [AreaFichaController::class, 'pessoaDoPedido'])->whereNumber('posicao')->middleware('throttle:30,1,ficha-pessoa')->name('conta.pessoa.pedido');
    Route::get('/app/pessoas/nova', [AreaFichaController::class, 'formPessoa'])->name('conta.pessoa.nova');
    Route::post('/app/pessoas', [AreaFichaController::class, 'salvarPessoa'])->middleware('throttle:30,1,ficha-pessoa')->name('conta.pessoa.criar');
    Route::get('/app/pessoas/{pessoa}/editar', [AreaFichaController::class, 'formPessoa'])->whereNumber('pessoa')->name('conta.pessoa.editar');
    Route::post('/app/pessoas/{pessoa}', [AreaFichaController::class, 'salvarPessoa'])->whereNumber('pessoa')->middleware('throttle:30,1,ficha-pessoa')->name('conta.pessoa.salvar');
    Route::get('/app/pessoas', [AreaFichaController::class, 'pessoas'])->name('conta.pessoas');
    Route::get('/app/pessoas/{pessoa}', [AreaFichaController::class, 'pessoa'])->whereNumber('pessoa')->name('conta.pessoa');
    Route::get('/app/pessoas/{pessoa}/andamento', [AreaFichaController::class, 'pessoaAndamento'])->whereNumber('pessoa')->middleware('throttle:120,1,ficha-andamento')->name('conta.pessoa.andamento');
    Route::post('/app/pessoas/{pessoa}/apagar', [AreaFichaController::class, 'apagarPessoa'])->whereNumber('pessoa')->name('conta.pessoa.apagar');
    // A lista mudou de nome em 17/12/2026; o pedido de cada uma segue em `/app/certidoes/{slug}/pedir`. 302, e não 301: o
    // navegador guarda o 301 para sempre, e foi isso que obrigou o menu a usar `/app/relatorios?ver=todos`.
    Route::get('/app/certidoes', fn () => redirect()->route('ficha.conta.consultas', request()->query()))->name('conta.documentos');
    Route::get('/app/perfil', [AreaFichaController::class, 'perfil'])->name('conta.perfil');
    Route::post('/app/perfil', [AreaFichaController::class, 'salvarPerfil'])->name('conta.perfil.salvar');
    Route::prefix('/app/admin')->name('admin.')->middleware(AdminFicha::class)->group(function () {
        Route::get('/', [AdminFichaController::class, 'hoje'])->name('hoje');
        Route::get('/pedidos', [AdminFichaController::class, 'pedidos'])->name('pedidos');
        Route::get('/pedidos/{pedido}', [AdminFichaController::class, 'pedido'])->whereNumber('pedido')->name('pedido');
        Route::get('/pedidos/{pedido}/pdf', [AdminFichaController::class, 'pdf'])->whereNumber('pedido')->name('pedido.pdf');
        Route::post('/pedidos/{pedido}/{acao}', [AdminFichaController::class, 'agir'])
            ->whereNumber('pedido')->whereIn('acao', ['reenviar', 'conferir', 'devolver', 'aviso', 'resolver', 'nota'])
            ->middleware('throttle:20,1,ficha-admin-pedidos')->name('pedido.acao');
        Route::get('/clientes', [AdminClientesFichaController::class, 'clientes'])->name('clientes');
        Route::get('/clientes/{user}', [AdminClientesFichaController::class, 'cliente'])->whereNumber('user')->name('cliente');
        Route::post('/clientes/{user}/{acao}', [AdminClientesFichaController::class, 'agir'])
            ->whereNumber('user')->whereIn('acao', ['credito', 'senha', 'bloquear', 'desbloquear', 'liberar-localizacao', 'retirar-localizacao', 'nota'])
            ->middleware('throttle:20,1,ficha-admin-clientes')->name('cliente.acao');
        Route::get('/origem', [AdminNumerosFichaController::class, 'origem'])->name('origem');
        Route::get('/dinheiro', [AdminNumerosFichaController::class, 'dinheiro'])->name('dinheiro');
        Route::get('/fontes', [AdminNumerosFichaController::class, 'fontes'])->name('fontes');
        Route::get('/sistema', [AdminNumerosFichaController::class, 'sistema'])->name('sistema');
    });

    // Assinatura mensal (crédito + desconto). Também atrás de FICHA_COMPRA.
    $planos = implode('|', \App\Services\Ficha\AssinaturaFicha::PLANOS);
    Route::get('/planos', [PlanoFichaController::class, 'planos'])->name('planos');
    Route::post('/planos/{plano}/assinar', [PlanoFichaController::class, 'assinar'])->where('plano', $planos)->middleware('throttle:5,10,ficha-assinar')->name('planos.assinar');
    Route::get('/app/plano', [PlanoFichaController::class, 'meuPlano'])->name('conta.plano');
    Route::post('/app/plano/cancelar', [PlanoFichaController::class, 'cancelar'])->middleware('throttle:5,10,ficha-cancelar')->name('conta.plano.cancelar');
    // Marca da imobiliária no PDF (plano pago, 15/12/2026): só o dono muda; a equipe vê a prévia.
    Route::post('/app/plano/marca', [\App\Http\Controllers\Ficha\MarcaFichaController::class, 'salvar'])->middleware('throttle:10,10,ficha-marca')->name('conta.plano.marca');
    Route::post('/app/plano/marca/remover', [\App\Http\Controllers\Ficha\MarcaFichaController::class, 'remover'])->middleware('throttle:10,10,ficha-marca')->name('conta.plano.marca.remover');
    Route::get('/app/plano/marca/logo', [\App\Http\Controllers\Ficha\MarcaFichaController::class, 'logo'])->name('conta.plano.marca.logo');
    // Equipe do plano: o dono convida pelo e-mail, o colega entra pelo link. Também atrás de FICHA_COMPRA.
    Route::get('/app/equipe', [EquipeFichaController::class, 'equipe'])->name('conta.equipe');
    Route::post('/app/equipe/convidar', [EquipeFichaController::class, 'convidar'])->middleware('throttle:10,10,ficha-convidar')->name('conta.equipe.convidar');
    Route::post('/app/equipe/convites/{convite}/cancelar', [EquipeFichaController::class, 'cancelarConvite'])->whereNumber('convite')->name('conta.equipe.convite.cancelar');
    Route::post('/app/equipe/membros/{membro}/remover', [EquipeFichaController::class, 'remover'])->whereNumber('membro')->name('conta.equipe.membro.remover');
    Route::get('/convite/{token}', [EquipeFichaController::class, 'convite'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1,ficha-convite')->name('convite');
    Route::post('/convite/{token}', [EquipeFichaController::class, 'aceitar'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1,ficha-convite-aceitar')->name('convite.aceitar');
    // Pares na área das telas do site que o logado usa: mesmo controller, menu da área (13/12/2026).
    Route::get('/app/relatorios/{produto}/pedir', [CompraFichaController::class, 'formulario'])->where('produto', $vendaveis)->name('conta.pedir');
    Route::get('/app/certidoes/{documento}/pedir', [CompraFichaController::class, 'formularioDocumento'])->where('documento', $documentos)->name('conta.documento.pedir');
    Route::get('/app/planos', [PlanoFichaController::class, 'planos'])->name('conta.planos');
    // Cada pedido tem um endereço só, curto, do Pix ao resultado (16/12/2026). O código é o começo do token e só vale na conta.
    Route::match(['post', 'delete'], '/app/pedido/{codigo}/cliente', [CompraFichaController::class, 'cliente'])->where('codigo', '[A-Za-z0-9]{12}')->middleware('throttle:15,1,ficha-cliente')->name('conta.pedido.cliente');
    Route::get('/app/pedido/{codigo}', [CompraFichaController::class, 'pedidoDaConta'])->where('codigo', '[A-Za-z0-9]{12}')->middleware('throttle:60,1,ficha-pedido')->name('conta.pedido.codigo');
    Route::post('/app/pedido/{codigo}/reconsultar', [CompraFichaController::class, 'reconsultar'])->where('codigo', '[A-Za-z0-9]{12}')->middleware('throttle:10,1,ficha-reconsulta')->name('conta.pedido.reconsultar');
    // "Gerar com a minha marca" (16/12/2026): o PDF da consulta de pessoa com a marca da imobiliária. Sem plano, cobra uma vez.
    Route::post('/app/pedido/{codigo}/marca', [CompraFichaController::class, 'gerarMarca'])->where('codigo', '[A-Za-z0-9]{12}')->middleware('throttle:10,1,ficha-marca-pdf')->name('conta.pedido.marca');
    Route::get('/app/pedido/{codigo}/marca.pdf', [CompraFichaController::class, 'marcaPdf'])->where('codigo', '[A-Za-z0-9]{12}')->middleware('throttle:60,1,ficha-pedido')->name('conta.pedido.marca.pdf');
    // Endereços antigos do pedido, com o token inteiro: levam ao curto.
    Route::get('/app/relatorios/{token}', [CompraFichaController::class, 'pedido'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1,ficha-pedido')->name('conta.pedido');
    Route::get('/app/pedidos/{token}', [CompraFichaController::class, 'pedido'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1,ficha-pedido');
    Route::get('/app/senha', [AreaFichaController::class, 'esqueci'])->name('conta.senha');
    Route::get('/conta/admin/pedidos', fn () => redirect()->route('ficha.admin.pedidos', request()->query(), 301));
    foreach ([
        '/app/historico' => 'pedidos',
        '/conta' => 'pedidos',
        '/conta/pedidos' => 'pedidos',
        '/conta/documentos' => 'consultas',
        '/conta/perfil' => 'perfil',
        '/conta/plano' => 'plano',
        '/conta/equipe' => 'equipe',
    ] as $antigo => $destino) {
        Route::get($antigo, fn () => redirect()->route('ficha.conta.'.$destino, request()->query(), 301));
    }
});
