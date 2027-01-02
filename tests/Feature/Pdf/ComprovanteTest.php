<?php

use App\Services\Consultas\ComprovanteArquivador;
use App\Support\Documento\Conferencia;
use App\Support\Pdf\Comprovante;
use App\Support\Pdf\ListaComprovante;
use App\Support\Pdf\OrigemComprovante;
use App\Support\Pdf\ResultadoFonte;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    config(['app.url' => 'https://oficialdata.com.br', 'consultas.comprovantes.arquivar' => true]);
    $this->amostra = require base_path('tests/Fixtures/pdf/comprovante.php');
});

function textoComprovante(string $bytes, string $modo = '-raw'): string
{
    return (new Process(['pdftotext', $modo, '-', '-']))->setInput($bytes)->mustRun()->getOutput();
}

/** Todas as páginas próprias, inclusive a primeira, a última e as fronteiras entre as partes. */
function conferirReguaComprovante(string $bytes, int $anexas = 0): array
{
    $xml = new DOMDocument;
    $xml->loadXML(textoComprovante($bytes, '-bbox'), LIBXML_NONET);
    $paginas = $xml->getElementsByTagName('page');
    $total = $paginas->length;
    $fora = [];
    foreach ($paginas as $i => $pagina) {
        if ($i >= $total - $anexas) {
            break;
        }
        $rodape = [];
        foreach ($pagina->getElementsByTagName('word') as $palavra) {
            $x = (float) $palavra->getAttribute('xMin') / .75;
            $y = (float) $palavra->getAttribute('yMin') / .75;
            $direita = (float) $palavra->getAttribute('xMax') / .75;
            $base = (float) $palavra->getAttribute('yMax') / .75;
            if ($x < 55.5 || $direita > 738.5 || $y < 32 || $base > 1092) {
                $fora[] = [$i + 1, $palavra->textContent, $x, $y, $direita, $base];
            }
            if ($base > 1058) {
                $rodape[] = $palavra->textContent;
            }
        }
        expect(implode(' ', $rodape))->toMatch('/^Emitido em \d\d\/\d\d\/\d{4} às \d\d:\d\d Página '.($i + 1).' de '.$total.'$/u');
    }
    expect($fora)->toBe([]);

    return explode("\f", rtrim(textoComprovante($bytes), "\f"));
}

it('imprime a lista de um item, a procedência da resposta e o endereço assinado inteiro', function () {
    [$chave, $dados] = ($this->amostra)('pgfn');
    $pdf = app(Comprovante::class)->gerar(7, $chave, $dados);
    $paginas = conferirReguaComprovante($pdf);
    $sha = $dados['procedencia'][0]['sha256'];

    expect($paginas)->toHaveCount(1);
    expect($paginas[0])->toContain('Há Dívida Ativa', 'Oficial', '12 6 26 004512-07', '14/03/2025', 'R$ 48.217,33',
        'CPF 123.456.789-09', 'Endereço Consultado', 'listadevedores.pgfn.gov.br/consulta', ...str_split($sha, 32))
        ->not->toContain('token=oculto', 'Onde Pesquisamos');
    preg_match('/doc-([A-F0-9]{12})-/', $paginas[0], $codigo);
    $url = Conferencia::url('doc', $codigo[1], $dados['emitido_em']);
    expect(preg_replace('/\s+/', '', $paginas[0]))->toContain($url);
});

it('mantém os 214 processos em partes, com grupo e cabeçalho repetidos, abaixo de 128 MiB', function () {
    gc_collect_cycles();
    memory_reset_peak_usage();
    [$chave, $dados] = ($this->amostra)('processos', 214);
    $pdf = app(Comprovante::class)->gerar(7, $chave, $dados);
    expect(memory_get_peak_usage(true))->toBeLessThan(128 * 1024 * 1024);

    $paginas = conferirReguaComprovante($pdf);
    expect(count($paginas))->toBeGreaterThan(3);
    expect(array_shift($paginas))->toContain('214 Processos', 'Por Tribunal', 'Por Área', 'Pedem Atenção', 'Confira este Documento');
    $numeros = [];
    foreach ($paginas as $pagina) {
        expect($pagina)->toContain('Distribuído', 'Processo', 'Classe', 'Parte', 'Situação', 'CNPJ 45.987.321/0001-60')
            ->toMatch('/\b(TJ[A-Z]{2}|TRT2|TRF[34])\b/');
        preg_match_all('/\b(\d{7}-01\.2026\.8\.26\.0100)\b/', $pagina, $m);
        expect($m[1])->not->toBeEmpty();
        array_push($numeros, ...$m[1]);
        preg_match_all('/Confira o nome da parte no registro (\d+)\./', $pagina, $avisos);
        foreach ($avisos[1] as $i) {
            expect($pagina)->toContain((1000000 + $i).'-01.2026.8.26.0100');
        }
    }
    sort($numeros);
    expect($numeros)->toBe(array_column($dados['registros'], 'processo'));
    expect(substr_count(implode('', $paginas), 'Confira o nome da parte'))->toBe(12);
});

it('corta a lista impressa no teto, declara o recorte e conta a lista inteira', function () {
    config(['consultas.comprovantes.max_registros' => 20]);
    [$chave, $dados] = ($this->amostra)('processos', 60);
    $paginas = conferirReguaComprovante(app(Comprovante::class)->gerar(7, $chave, $dados));

    expect($paginas[0])->toContain('60 Processos', 'Recortado', 'Exibindo 20 de 60.', 'A Lista Completa mostra 20 de 60 registros.');
    expect(end($paginas))->toContain('Fim do Recorte, 20 de 60.');
    preg_match_all('/\b(\d{7}-01\.2026\.8\.26\.0100)\b/', implode("\n", array_slice($paginas, 1)), $m);
    expect(array_unique($m[1]))->toHaveCount(20);
});

it('não declara recorte quando a lista cabe no teto', function () {
    [$chave, $dados] = ($this->amostra)('processos', 7);
    $texto = implode("\n", conferirReguaComprovante(app(Comprovante::class)->gerar(7, $chave, $dados)));

    expect($texto)->not->toContain('Recortado', 'Fim do Recorte');
});

it('compõe a ficha cadastral e o quadro societário sem perder o nome ou os zeros do CNPJ', function (array $identificacao) {
    [$chave, $dados] = ($this->amostra)('ficha');
    $dados['documento'] = '00ABCDEF000195';
    $dados['qsa'][0] = ['nome_socio' => 'SÓCIA EXEMPLO LTDA'] + $identificacao;
    $paginas = conferirReguaComprovante(app(Comprovante::class)->gerar(7, $chave, $dados));

    expect($paginas)->toHaveCount(1);
    expect(preg_replace('/\s+/u', ' ', $paginas[0]))->toContain('Empresa Ativa', $dados['alvo_nome'], '00.ABC.DEF/0001-95',
        'Dados Cadastrais', 'R$ 150.000,00', 'Quadro de Sócios', 'Pedro da Silva', 'SÓCIA EXEMPLO LTDA');
})->with([
    'tipo normalizado' => [['tipo' => 'PJ', 'cpf_cnpj' => '**.***.***/****-**']],
    'documento normalizado' => [['cpf_cnpj' => '11.222.333/0001-81']],
    'documento bruto' => [['cnpj_cpf_do_socio' => '04.252.011/0001-10']],
]);

it('agrupa as matrículas de três cartórios, mostra o mapa e omite o requerente', function (int $n) {
    [$chave, $dados] = ($this->amostra)('imoveis', $n);
    $dados['fichas'][] = ['itens' => [['rotulo' => 'Requerente', 'valor' => 'Pessoa Oculta']]];
    $texto = implode("\n", conferirReguaComprovante(app(Comprovante::class)->gerar(7, $chave, $dados)));
    expect($texto)->toContain('Onde Pesquisamos', '1º Registro', '2º Registro', '3º Registro', 'CNS', 'Matrícula', 'Penhora')
        ->not->toContain('Pessoa Sigilosa', 'Nome Reservado', 'Pessoa Oculta', 'Requerente', 'Solicitante');
    foreach ($dados['imoveis'] as $item) {
        expect($texto)->toContain($item['matricula']);
    }
})->with([3, 38]);

it('distingue a falta de emissão do resultado negativo e reproduz o motivo da origem', function () {
    [$chave, $dados] = ($this->amostra)('sem');
    [$texto] = conferirReguaComprovante(app(Comprovante::class)->gerar(7, $chave, $dados));
    expect($texto)->toContain('Sem Emissão', 'O que a Fonte Respondeu', 'insuficientes', 'Recebida, Sem Certidão')
        ->not->toContain('Nada Consta', 'Há Dívida');
});

it('trata até Renajud como comercial, sem imagem, nome ou endereço do fornecedor', function () {
    [$chave, $dados] = ($this->amostra)('comercial', 12);
    $dados['capturas'] = [['imagens' => ['data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/orgaos/pgfn.png')))]]];
    $dados['fichas'][] = ['itens' => [['rotulo' => 'Fornecedor', 'valor' => 'Nome Oculto']]];
    $pdf = app(Comprovante::class)->gerar(7, $chave, $dados);
    $texto = implode("\n", conferirReguaComprovante($pdf));
    expect($texto)->toContain('Comercial', OrigemComprovante::AVISO, 'ABC1101', 'ABC1112', 'Circulação Bloqueada', 'R$ 1.536.002,28')
        ->not->toContain('Fornecedor Demonstração', 'Nome Oculto', 'provedor.test', 'Tela da Fonte', 'Portal do Órgão', 'Renajud, Renajud');
    expect(ResultadoFonte::restricoes(['renajud' => 'Não', 'restricoes' => 'Sem Restrição']))->toBe('')
        ->and(ResultadoFonte::restricoes(['restricoes' => 'Renajud', 'renajud' => 'Circulação Bloqueada']))->toBe('Renajud, Circulação Bloqueada');
    expect(OrigemComprovante::identificar($chave, true)['logo'])->toBeNull();
    $imagens = (new Process(['pdfimages', '-list', '-']))->setInput($pdf)->mustRun()->getOutput();
    // Somente a marca da plataforma. O teste injetou uma imagem do órgão para tentar vazá-la.
    expect($imagens)->not->toMatch('/\bimage\s+'.getimagesize(public_path('images/orgaos/pgfn.png'))[0].'\s/');
});

it('imprime o protesto mais recente com valor e data no fato, no resumo e na linha', function () {
    [$chave, $dados] = ($this->amostra)('protesto');
    [$texto] = conferirReguaComprovante(app(Comprovante::class)->gerar(7, $chave, $dados));
    expect(preg_replace('/\s+/u', ' ', $texto))->toContain('Protesto de R$ 1.980,75, em 18/04/2026', 'o Mais Recente em 18/04/2026', '05/09/2024');
    expect(substr_count($texto, '18/04/2026'))->toBe(3);
});

it('mostra o período do endereço sem substituir a data do fato pela da consulta', function () {
    [$chave, $dados] = ($this->amostra)('enderecos', 6);
    $texto = implode("\n", conferirReguaComprovante(app(Comprovante::class)->gerar(7, $chave, $dados)));
    expect($texto)->toContain('Rua de Exemplo, 6', 'De 2019 a 2020', 'Comercial');
});

it('anexa o PDF autorizado, conserva o original intacto e conta as páginas dele', function () {
    Storage::fake('local');
    $dom = new Dompdf;
    $dom->loadHtml('Original Primeira<div style="page-break-before: always">Original Segunda</div>');
    $dom->render();
    $bytes = $dom->output();
    $path = 'comprovantes/7/2026/12/certidao.pdf';
    Storage::disk('local')->put($path, $bytes);
    [$chave, $dados] = ($this->amostra)('certidao');
    $bloco = ['comprovante_arquivo' => $path] + $dados;
    $arquivador = app(ComprovanteArquivador::class);
    expect($arquivador->arquivarComDocumento(8, $chave, $bloco, []))->toBeNull();
    $comAnexo = $arquivador->arquivarComDocumento(7, $chave, $bloco, ['nome' => $dados['alvo_nome'], 'documento' => $dados['documento']]);
    expect($comAnexo)->not->toBeNull();
    $paginas = conferirReguaComprovante(Storage::disk('local')->get($comAnexo), 2);

    expect($paginas)->toHaveCount(3);
    expect($paginas[0])->toContain('Página 1 de 3', 'A1B2.C3D4.E5F6.7A8B', 'Documento Anexado', ...str_split(hash('sha256', $bytes), 32));
    expect(array_map('trim', array_slice($paginas, 1)))->toBe(['Original Primeira', 'Original Segunda']);
    expect(Storage::disk('local')->get($path))->toBe($bytes);
    expect($arquivador->arquivarComDocumento(7, $chave, $bloco + ['comprovante_consulta_arquivo' => $comAnexo], []))->toBeNull();
    expect(Storage::disk('local')->allFiles())->toHaveCount(2);
});

it('agrupa sete processos nos três tribunais e preserva a ordem da lista', function () {
    [$chave, $dados] = ($this->amostra)('processos', 7);
    $paginas = conferirReguaComprovante(app(Comprovante::class)->gerar(7, $chave, $dados));
    $texto = implode("\n", $paginas);
    expect($texto)->toContain('7 Processos', 'TJSP', 'TJMG', 'TRT2', 'Processos por Tribunal');
    foreach ($dados['registros'] as $item) {
        expect($texto)->toContain($item['processo']);
    }
});

it('reserva tabela para três partes do mesmo polo e mantém os outros nomes e detalhes inteiros', function () {
    [$chave, $dados] = ($this->amostra)('partes');
    $texto = implode("\n", conferirReguaComprovante(app(Comprovante::class)->gerar(7, $chave, $dados)));
    expect(preg_replace('/\s+/u', ' ', $texto))->toContain(
        $dados['alvo_nome'], $dados['registros'][0]['classe'],
        'Partes do Processo Nº 1', '00.ABC.DEF/0001-95', 'Fundição do Vale S.A.', 'Agropecuária EIRELI',
        'Ferragens ME', 'Juçara Silva', 'Bia de Sousa', 'Bruna Lima', 'Comércio EPP',
    )->not->toContain('Partes do Processo Nº 2');
});

it('desloca a descrição muito longa para o detalhe sem perder o texto nem abreviar o valor', function () {
    $descricao = str_repeat('Detalhamento completo da inscrição na origem. ', 6);
    $lista = ListaComprovante::de('outra', [
        ['numero' => '000001', 'descricao' => $descricao, 'valor' => '-2345678.91'],
        ['numero' => '000002', 'descricao' => 'Curta', 'valor' => '0'],
    ], []);
    expect($lista['linhas'][0]['extra']['Descrição'])->toBe(trim($descricao))
        ->and($lista['linhas'][0]['celulas']['valor'])->toBe('R$ -2.345.678,91')
        ->and($lista['linhas'][1]['celulas']['descricao'])->toBe('Curta');
});

it('mantém e-mail, IPv6 e o maior valor da tabela inteiros na área útil', function () {
    [$chave, $dados] = ($this->amostra)('identificadores');
    $texto = implode("\n", conferirReguaComprovante(app(Comprovante::class)->gerar(7, $chave, $dados)));
    expect($texto)->toContain($dados['busca']['termo'], $dados['registros'][0]['ip'], 'R$ -12.345.678.901,23', 'R$ 0,00');
});

it('traz a tela oficial depois do resultado e identifica a resposta capturada', function () {
    [$chave, $dados] = ($this->amostra)('tela');
    $texto = implode("\n", conferirReguaComprovante(app(Comprovante::class)->gerar(7, $chave, $dados)));
    expect($texto)->toContain('Tela da Fonte no Momento da Consulta', 'Tela de exemplo da consulta', 'Página Capturada', 'Nada Consta');
});

it('preserva as participações atuais e encerradas e a competência da base', function () {
    [$chave, $dados] = ($this->amostra)('societaria');
    $texto = implode("\n", conferirReguaComprovante(app(Comprovante::class)->gerar(7, $chave, $dados)));
    expect($texto)->toContain('Participações Atuais', 'Participações Encerradas', '11/2026', '00.ABC.DEF/0001-95', '13/02/2024', '11/01/2025');
});

it('classifica o desfecho e o tom sem depender do Blade', function (string $chave, array $dados, string $estado, string $tom) {
    $resultado = ResultadoFonte::de($chave, $dados);
    expect($resultado->estado)->toBe($estado)
        ->and($resultado->tom)->toBe($tom)
        ->and($resultado->fato === 'Fora do Ar')->toBeFalse()
        ->and($resultado->frase)->not->toBeEmpty()
        ->and(count($resultado->linhas))->toBeLessThanOrEqual(4);
})->with([
    ['cndt', ['status' => 'Positiva'], 'Consta', 'restricao'],
    ['cnd_estadual_direta_sp', ['status' => 'Positiva com efeitos de negativa'], 'Nada Consta', 'ok'],
    ['bcb_valores_receber', ['status' => 'Positiva'], 'Encontrado', 'info'],
    ['participacao_societaria', ['participacoes' => [['cnpj' => '12345678000195']]], 'Encontrado', 'info'],
    ['cadastro', ['razao_social' => 'EMPRESA ME'], 'Encontrado', 'info'],
    ['tjmg_eproc_primeiro_grau', ['status_consulta' => 'SUCESSO', 'registros' => []], 'Não Encontrado', 'neutro'],
    ['pesquisa_previa_bens', ['imoveis' => [], 'fichas' => [['titulo' => 'Alcance']]], 'Não Encontrado', 'neutro'],
    ['cnd_federal', ['sem_emissao' => true, 'status' => 'Negativa'], 'Sem Emissão', 'alerta'],
    ['outra', ['status_consulta' => 'EM_EMISSAO'], 'Em Andamento', 'info'],
    ['outra', ['status_consulta' => 'TIMEOUT'], 'Fora do Ar', 'neutro'],
]);

it('preserva a identidade de solicitantes e fornecedores até em campos repetidos', function () {
    $dados = ['requerente' => ['nome' => 'Pessoa Reservada'], 'recibo' => ['nome' => 'Pessoa Reservada', 'protocolo' => 'A-30']];
    expect(OrigemComprovante::paraExibicao('pesquisa_previa_bens', $dados, false))->toBe(['recibo' => ['protocolo' => 'A-30']]);
    $dados = ['fornecedor' => ['nome' => 'Base de Exemplo'], 'nota' => 'Captura da Base de Exemplo', 'placa' => 'ABC1234'];
    expect(OrigemComprovante::comercial('outra', $dados))->toBeTrue()
        ->and(OrigemComprovante::paraExibicao('outra', $dados, true))->toBe(['placa' => 'ABC1234']);
});

it('esconde o fornecedor do dado sem apagar nome real que contém as mesmas palavras', function () {
    $reais = ['nome' => 'FORNECEDORA MODELO LTDA', 'socio' => 'Provedor de Internet Exemplo Ltda', 'endereco' => 'Rua Catálogo Fotográfico, 10',
        'empresa' => 'LOGOS E IMAGEM LTDA', 'razao_social' => 'QUODLIBET EDITORA LTDA', 'titulo' => 'Foto Exemplo ME'];
    $dados = ['registros' => [$reais], 'fichas' => [['titulo' => 'Vínculos', 'itens' => [
        ['rotulo' => 'Empresa', 'valor' => 'Fornecedora Modelo Ltda'], ['rotulo' => 'Fornecedor', 'valor' => 'Nome Oculto'],
    ]], ['titulo' => 'Logo da Fonte', 'itens' => [['rotulo' => 'Arquivo', 'valor' => 'x']]]]];

    expect(OrigemComprovante::paraExibicao('vinculos_societarios', $dados, true))->toBe([
        'registros' => [$reais],
        'fichas' => [['titulo' => 'Vínculos', 'itens' => [['rotulo' => 'Empresa', 'valor' => 'Fornecedora Modelo Ltda']]]],
    ]);
    expect(OrigemComprovante::paraExibicao('vinculos_societarios', [
        'nota' => 'Dados da base Quod', 'aviso' => 'Resposta Direct Data', 'linha' => 'Fornecedor: Nome Oculto', 'logo_url' => 'a.png', 'provedor_id' => 'x', 'uf' => 'SP',
    ], true))->toBe(['uf' => 'SP']);
});

it('usa as cinco colunas de crédito com o nome registrado do credor', function (string $fonte) {
    $paginas = app(Comprovante::class)->paginas(7, $fonte, [
        'status' => 'Positiva', 'total_registros' => 1,
        'registros' => [[
            'informante' => 'SP-SP/FORNECEDOR E PROVEDOR MODELO LTDA', 'data_debito' => '2025-02-21', 'data_disponibilizacao' => '2025-03-02',
            'praca' => 'São Paulo', 'uf' => 'SP', 'valor' => '100,10',
        ]],
    ]);

    expect(array_column($paginas[0]['lista']['colunas'], 'rotulo'))->toBe(['Credor', 'Débito em', 'Incluído em', 'Base', 'Valor'])
        ->and($paginas[0]['grupos'][''][0]['celulas'])->toMatchArray([
            'credor' => 'FORNECEDOR E PROVEDOR MODELO LTDA', 'debito' => '21/02/2025', 'inclusao' => '02/03/2025', 'base' => 'São Paulo', 'valor' => 'R$ 100,10',
        ]);
})->with(['credito_score_pf', 'credito_score_pj']);

it('imprime a leitura reunida do comprovante e informa a base que falta', function () {
    $bloco = ['status' => 'Positiva', 'total_registros' => 1, 'registros' => [
        ['informante' => 'BANCO MODELO S.A.', 'valor' => 100.25, 'data_debito' => '21/11/2025'],
    ]];
    $reunido = \App\Services\Investigacao\CreditoReunido::montar([
        'credito_score_pj' => ['bloco' => $bloco + ['score' => 138]],
        'serasa' => ['bloco' => $bloco + ['score' => 2, 'protestos_informados' => 1, 'protestos_valor_total' => 800]],
    ]);
    $pdf = app(Comprovante::class);
    $dados = ['documento' => '11222333000181', 'alvo_nome' => 'Horizonte Serviços Ltda',
        'bloco' => $bloco, 'credito_reunido' => $reunido];
    $folha = $pdf->paginas(7, 'serasa', $dados)[0];
    expect($folha['titulo'])->toBe('Crédito Completo')
        ->and($folha['creditoReunido']['total'])->toBe(100.25)
        ->and($pdf->paginas(7, 'credito_score_pj', $dados)[0]['creditoReunido'])->toBeNull();
    $html = view('pdf.ficha._dividas', ['creditoReunido' => $folha['creditoReunido'], 'f' => ['dividas' => []]])->render();
    expect(str_replace("\u{A0}", ' ', $html))->toContain('R$ 100,25', 'R$ 800,00', 'BANCO MODELO S.A.', 'Boa Vista, Serasa',
        'Score 138', 'Score 2', 'Quod', 'Não Consultada', 'Informação de bureau de crédito, não é certidão.')
        ->not->toContain('images/orgaos/')
        ->and($pdf->paginas(7, 'quod_restritivo_acoes', ['documento' => '11222333000181', 'bloco' => ['status' => 'Negativa']])[0]['titulo'])->not->toBe('Crédito Completo');
});
