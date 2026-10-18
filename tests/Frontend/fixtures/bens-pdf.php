<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Somente dados fictícios em memória: não consulta fontes nem persiste pedidos.
$pedido = (new App\Models\RelatorioPedido)->forceFill([
    'id' => 99003, 'documento' => '00123456000199', 'tipo_pessoa' => 'PJ',
    'ufs' => ['SP', 'MS'], 'finalidade' => 'Demonstração de pesquisa patrimonial', 'composicao' => [],
]);
$bens = [];
foreach (range(1, ($argv[1] ?? '') === 'extenso' ? 50 : 9) as $numero) {
    $bens[] = ['tipo' => 'imovel_matriculado', 'matricula' => (string) (21000 + $numero),
        'identificador' => '111138/'.(21000 + $numero), 'cartorio' => '1º Registro de Imóveis de Município Demonstrativo',
        'municipio' => 'Município Demonstrativo', 'uf' => 'SP', 'origem' => 'Registro de imóveis (pesquisa)',
        'fonte' => 'pesquisa_previa_bens', 'vinculo' => App\Support\Bem::VINCULO_INDETERMINADO, 'consultado_em' => '2026-10-13',
    ];
}
$empresaBem = ['tipo' => 'imovel_rural', 'identificador' => 'parcela-demonstrativa-001',
    'descricao' => 'Fazenda de demonstração', 'origem' => 'Fonte oficial', 'fonte' => 'sigef_parcelas',
    'vinculo' => 'detentor', 'municipio' => 'Município Demonstrativo', 'uf' => 'MS',
    'consultado_em' => '2026-10-13', 'detalhes' => ['area_ha' => '125,50', 'registro_situacao' => 'Não confirmada']];
$dados = ['comCapa' => false, 'pedido' => $pedido, 'nome' => 'EMPRESA DEMONSTRATIVA DE PARTICIPAÇÕES LTDA.',
    'emitidoEm' => '13/10/2026 10:00', 'hashDoc' => 'DEMONSTRACAO99003',
    'bens' => $bens, 'basePropria' => [array_merge($bens[0], ['matricula' => '99999', 'origem' => 'Base própria OficialData'])],
    'empresas' => [['razao_social' => 'SOCIEDADE VINCULADA DE DEMONSTRAÇÃO LTDA.', 'cnpj' => '11222333000181',
        'fontes' => [['fonte' => 'SIGEF', 'situacao' => 'positiva']], 'bens' => [$empresaBem]]],
    'identificacao' => ['situacao' => 'ATIVA'], 'sociosAlvo' => null, 'vinculos' => [], 'jucesp' => [], 'pgfn' => [],
    'fontes' => [['fonte' => 'Pesquisa de imóveis', 'chave' => 'pesquisa_previa_bens', 'uf' => 'SP', 'situacao' => 'positiva', 'texto' => 'Matrículas vinculadas ao documento.', 'em' => '2026-10-13'],
        ['fonte' => 'Pesquisa de imóveis', 'chave' => 'pesquisa_previa_bens', 'uf' => 'MS', 'situacao' => 'nao_respondeu', 'texto' => 'Pesquisa sem resposta.', 'em' => null]],
    'leitura' => ['texto' => 'Foram encontrados vínculos com matrículas e uma parcela rural em empresa vinculada. A pesquisa registral não comprova propriedade atual.'],
    'avisoBasePropria' => App\Services\Relatorios\BaseProprioBens::AVISO,
    'anexos' => [], 'marcaDagua' => false,
];
// Modo explícito de demonstração: local público, sem vínculo com a pessoa fictícia.
if (in_array($argv[1] ?? '', ['enderecos', 'enderecos-google'], true)) {
    $pedido->tipo_pessoa = 'PF';
    $pedido->documento = '52998224725';
    $dados['nome'] = 'PESSOA DEMONSTRATIVA';
    $dados['identificacao'] = ['nascimento_confirmado' => true];
    $dados['basePropria'] = [];
    $dados['enderecosPrivados'] = [[
        'tipo' => 'endereco', 'endereco' => ['logradouro' => 'Avenida Paulista', 'numero' => '1578',
            'bairro' => 'Bela Vista', 'municipio' => 'São Paulo', 'uf' => 'SP', 'cep' => '01310200'],
        'origem' => 'Demonstração · endereço público do MASP', 'fonte' => 'investigativa_cpf',
        'consultado_em' => '2026-10-13',
    ]];
    if (($argv[1] ?? '') === 'enderecos' && !empty($argv[2])) {
        $dados['enderecosPrivados'][0]['localizacao_pdf']['imagens'] = [[
            'titulo' => 'Vista de satélite', 'capturada_em' => null,
            'dados' => 'data:image/png;base64,'.base64_encode(file_get_contents($argv[2])),
        ]];
    }
    if (($argv[1] ?? '') === 'enderecos-google') {
        // Único modo que chama mapas; não consulta a base privada nem cartórios.
        $dados = app(App\Services\Relatorios\LocalizacaoBensPdf::class)->preparar($dados);
    }
}
if (($argv[1] ?? '') === 'vazio') {
    $dados['bens'] = $dados['basePropria'] = $dados['empresas'] = [];
    $pedido->ufs = ['MS'];
    $dados['fontes'] = [$dados['fontes'][1]];
    $dados['leitura']['texto'] = 'Pesquisa inconclusiva: as respostas disponíveis não permitem concluir ausência de patrimônio.';
}
if (($argv[1] ?? '') === 'historico') {
    $dados['bens'] = $dados['empresas'] = [];
    $pedido->ufs = [];
    $dados['fontes'] = [['fonte' => 'Registro de imóveis', 'chave' => 'pesquisa_previa_bens', 'uf' => null, 'situacao' => 'nao_consultada', 'texto' => 'Pesquisa não contratada.', 'em' => null]];
}
if (($argv[1] ?? '') === 'cadastro') {
    $dados['nome'] = 'EMPRESA DEMONSTRATIVA DE ADMINISTRAÇÃO DE BENS E PARTICIPAÇÕES SOCIETÁRIAS LTDA.';
    $dados['identificacao'] += ['capital_social' => 1250000, 'data_inicio_atividade' => '1998-03-17',
        'natureza_juridica' => 'Sociedade Empresária Limitada', 'porte' => 'Demais',
        'endereco' => ['logradouro' => 'Rua de Demonstração', 'numero' => '123', 'municipio' => 'São Paulo', 'uf' => 'SP']];
    $dados['sociosAlvo'] = array_map(fn ($i) => ['nome' => 'Pessoa demonstrativa '.$i, 'cpf_cnpj' => '***123456**', 'qualificacao' => 'Sócio', 'data_entrada' => '2020-01-15'], range(1, 20));
    $dados['fontes'][] = ['fonte' => 'Marcas', 'chave' => 'inpi_marcas_titular', 'uf' => null, 'situacao' => 'negativa', 'texto' => '', 'em' => '2026-10-13'];
    $dados['fontes'][] = ['fonte' => 'JUCESP', 'chave' => 'jucesp_nire_socio', 'uf' => null, 'situacao' => 'nao_consultada', 'texto' => 'Não disponível nesta pesquisa.', 'em' => null];
    $dados['fontes'][] = ['fonte' => 'SPU', 'chave' => 'spu_dados_imoveis', 'uf' => null, 'situacao' => 'indeterminada', 'texto' => 'Resposta inconclusiva.', 'em' => '2026-10-13'];
}
$dados['termometro'] = app(App\Services\Relatorios\TermometroBens::class)->avaliar(array_merge($dados['bens'], array_merge([], ...array_column($dados['empresas'], 'bens'))), $dados['basePropria'], [], false);
if (($argv[1] ?? '') === 'anexos') {
    $arquivo = tempnam(sys_get_temp_dir(), 'bens-anexo-');
    try {
        file_put_contents($arquivo, Barryvdh\DomPDF\Facade\Pdf::loadHTML('<html><body>ORIGINAL FICTICIO PRESERVADO 1<div style="page-break-before:always">ORIGINAL FICTICIO PRESERVADO 2</div></body></html>')->output());
        $dados['anexos'] = [['rotulo' => 'Documento de demonstração', 'caminho' => $arquivo, 'paginas' => 2, 'de' => null, 'ate' => null]];
        $dados['anexosIncorporados'] = App\Support\Reports\AnexosPdf::disponivel();
        echo app(App\Services\Relatorios\MontarRelatorioBens::class)->renderComAnexos($dados);
    } finally {
        unlink($arquivo);
    }
} else {
    echo App\Support\Reports\ParecerPdf::render('reports.relatorio.bens', $dados);
}
