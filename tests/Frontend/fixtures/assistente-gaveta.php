<?php

// Tela real da Clara (modo AJAX, sem layout), como o `index` a entrega: conversa 11 recém-aberta, sem
// título nem mensagem, e por isso fora da gaveta (que lista só conversa nomeada). Só renderiza:
// nenhum banco é escrito e nenhum provedor é chamado.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Http::preventStrayRequests();

// O teste monta a tela sem o layout autenticado, que normalmente inclui esta dependência.
echo '<script src="/js/consulta-cota.js"></script>';
echo view('autenticado.assistente.index', [
    'conversaId' => 11,
    'mensagens' => [],
    'conversaTitulo' => '',
    'atorNome' => 'Revisão visual',
    'mensagensHoje' => 0,
    'mensagensTeto' => 40,
])->render();
