<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$spec = app(App\Services\Api\EspecificacaoPesquisaPreviaBens::class);
$exemplos = app(App\Services\Api\ExemplosConsultaApi::class)->para($spec, 'https://api.exemplo.test');
$exemplos['postman_html'] = view('api_docs.partials.pesquisa-previa-passo-a-passo', [
    'spec' => $spec,
    'baseApi' => 'https://api.exemplo.test',
    'tituloSecao' => 'Exemplo',
    'json' => fn ($dados) => json_encode($dados),
])->render();
echo json_encode($exemplos, JSON_THROW_ON_ERROR);
