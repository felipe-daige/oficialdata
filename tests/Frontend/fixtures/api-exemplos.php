<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$exemplos = app(App\Services\Api\ExemplosIntegracaoApi::class)->para(
    app(App\Services\Api\EspecificacaoCndt::class), 'https://api.exemplo.test',
);
$html = view('api_docs.partials.pesquisa-previa-passo-a-passo', [
    'spec' => app(App\Services\Api\EspecificacaoPesquisaPreviaBens::class),
    'baseApi' => 'https://api.exemplo.test',
    'tituloSecao' => 'Exemplo',
    'json' => fn ($dados) => json_encode($dados),
])->render();
preg_match('/<pre data-exemplo-postman[^>]*><code>(.*?)<\/code><\/pre>/s', $html, $matches);
$exemplos['postman'] = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
echo json_encode($exemplos, JSON_THROW_ON_ERROR);
