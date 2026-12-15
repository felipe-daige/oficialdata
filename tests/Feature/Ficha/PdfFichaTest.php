<?php

use App\Models\RelatorioPedido;
use App\Models\User;
use App\Support\Reports\MarcaPdf;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/** HTML do R2 com os avisos que falam com o cliente acesos. */
function pdfFichaHtml(?string $marca, ?array $cliente = null, array $sobrepor = []): string
{
    $pedido = RelatorioPedido::create(['user_id' => User::factory()->create()->id, 'tipo' => 'imovel', 'documento' => '52998224725', 'tipo_pessoa' => 'PF',
        'finalidade' => 'x', 'status' => RelatorioPedido::STATUS_PROCESSANDO, 'composicao' => $marca === null ? [] : ['marca' => $marca, 'ficha_pedido' => 4321] + array_filter(['marca_cliente' => $cliente])]);

    return view('reports.relatorio.imovel', array_replace([
        'comCapa' => false, 'pedido' => $pedido, 'nome' => 'MARIA', 'imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'],
        'documento' => [], 'leituraModel' => null, 'leituraDados' => null, 'leituraAlertas' => [], 'visualizacao' => true,
        'conferencia' => ['vendedores' => [], 'nao_informados' => []], 'vendedores' => [], 'donos' => [],
        'donosSemDocumento' => [['nome' => 'JOAO', 'ato' => 'R.1', 'data' => null]], 'prefeitura' => [], 'iptu_documento' => null, 'prefeituraSolicitada' => false,
        'municipioImovel' => 'Campo Grande', 'checklist' => App\Services\Relatorios\MontarRelatorioImovel::CHECKLIST, 'semaforo' => ['cor' => 'amarelo', 'hex' => '#d97706', 'rotulo' => 'Atenção', 'gatilhos' => []],
        'semResposta' => [], 'preco' => [], 'estornoLeitura' => 14.90, 'hashDoc' => 'ABCDEF123456', 'emitidoEm' => '01/12/2026 18:00', 'marcaDagua' => false,
        'leituraTexto' => ['texto' => null], 'coberturaEntrega' => ['parcial' => true, 'blocos' => [['rotulo' => 'CND', 'entregue' => false]]],
        'marcaPdf' => MarcaPdf::de($pedido),
    ], $sobrepor))->render();
}

it('o PDF da Ficha sai com a marca dela, mesmo no worker sem FICHA_URL', function () {
    config(['app.ficha_url' => '']);
    $html = pdfFichaHtml('ficha');

    expect($html)->toContain('Ficha do Imóvel')->toContain('Um produto OficialData')->toContain('contato@fichadoimovel.com.br')
        ->toContain(MarcaPdf::ficha()->simbolo)->not->toContain(App\Support\PdfReport::simboloDataUri())->not->toContain('contato@ ');
});

it('o cabeçalho do PDF da Ficha é o logo inteiro, sem a caixa do símbolo', function () {
    $html = pdfFichaHtml('ficha');

    expect($html)->toContain('alt="Ficha do Imóvel" width="116" height="28"')->not->toContain('background-color:#10422E');

    // O PNG tem a mesma proporção da caixa em que é desenhado, para não deformar.
    [$largura, $altura] = getimagesize(public_path('binary_files/logo/ficha-logo.png'));
    expect($largura / $altura)->toEqualWithDelta(116 / 28, 0.05);
});

it('o PDF da Ficha não fala de saldo, plataforma nem do suporte da OficialData', function () {
    $html = pdfFichaHtml('ficha');

    foreach (['saldo', 'plataforma', 'WhatsApp', '—'] as $termo) {
        expect($html)->not->toContain($termo);
    }
    expect($html)->toContain('14,90')->toContain('Entrega parcial');
});

it('o PDF da OficialData não muda: nome, símbolo e textos de sempre', function () {
    $html = pdfFichaHtml(null);

    expect($html)->toContain('>OficialData</span>')->toContain(App\Support\PdfReport::simboloDataUri())
        ->toContain('voltou para o seu saldo')->toContain('Consulte pela plataforma')->toContain('conciliada em saldo')
        ->not->toContain('Ficha do Imóvel');
});

it('o número do pedido no PDF da Ficha é o que o comprador vê na página dele', function () {
    expect(pdfFichaHtml('ficha'))->toContain('Pedido #4321')->not->toContain('Pedido #'.RelatorioPedido::max('id').' ');
    $html = pdfFichaHtml(null);
    expect($html)->toContain('Pedido #'.RelatorioPedido::max('id'))->not->toContain('Pedido #4321');
});

it('o PDF da Busca de bens comprada na Ficha sai com a marca e o número dela', function () {
    $dono = User::factory()->create();
    $pedido = RelatorioPedido::create(['user_id' => $dono->id, 'tipo' => 'bens', 'documento' => '52998224725', 'tipo_pessoa' => 'PF', 'finalidade' => 'x',
        'status' => RelatorioPedido::STATUS_PROCESSANDO, 'ufs' => ['SP'], 'composicao' => ['marca' => 'ficha', 'ficha_pedido' => 4321]]);
    $dados = app(App\Services\Relatorios\MontarRelatorioBens::class)->dados($pedido);
    $html = view('reports.relatorio.bens', $dados + ['coberturaEntrega' => []])->render();

    expect($html)->toContain('Ficha do Imóvel')->toContain('Pedido #4321')->not->toContain('Pedido #'.$pedido->id.'<')->not->toContain('>OficialData</span>');
});

it('marca desconhecida cai na OficialData e o símbolo da Ficha existe', function () {
    $p = new RelatorioPedido(['composicao' => ['marca' => 'outra']]);

    expect(MarcaPdf::de($p)->nome)->toBe('OficialData')
        ->and(strlen(MarcaPdf::ficha()->simbolo))->toBeGreaterThan(500);
});

it('na Ficha, o relatório do imóvel é um laudo: pergunta, resposta, pontos com o que fazer e lista com a quem pedir', function () {
    $html = pdfFichaHtml('ficha');

    expect($html)->toContain('POSSO COMPRAR ESTE IMÓVEL?')->toContain('O que conferimos')->toContain('O que achamos e o que fazer')
        ->toContain('Não conseguimos ler a matrícula')->toContain('O que fazer:')->toContain('Antes de assinar')->toContain('Palavras deste relatório')
        // Sem a data de cada consulta nos dados, o PDF não promete que ela está lá.
        ->not->toContain('com a data')
        // O CPF de quem vende não vai no rodapé de toda página.
        ->not->toContain('CPF <span class="pdf-documento">529.982.247-25');
});

it('o laudo é só do relatório do imóvel na Ficha: a OficialData segue com o desenho dela', function () {
    expect(pdfFichaHtml(null))->not->toContain('laudo-')->not->toContain('POSSO COMPRAR')->toContain('Protocolo <span class="mono">ABCDEF123456')
        ->toContain('Checklist antes de assinar')->toContain('<span class="sec-n">01</span>');
});

it('com a marca da imobiliária: a logo dela no topo, a Ficha como quem conferiu e o contato no fim', function () {
    Illuminate\Support\Facades\Storage::fake('local');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
    Illuminate\Support\Facades\Storage::disk('local')->put('relatorios/marcas/x.png', $png);
    $html = pdfFichaHtml('ficha', ['nome' => 'Imobiliária Exemplo', 'contato' => 'CRECI 1234-J', 'logo' => 'relatorios/marcas/x.png']);

    expect($html)->toContain('alt="Imobiliária Exemplo"')->toContain('data:image/png;base64,'.base64_encode($png))
        ->toContain('Conferido pela')->toContain('Preparado para você por Imobiliária Exemplo')->toContain('CRECI 1234-J')
        // A autenticidade continua sendo da Ficha.
        ->not->toContain('contato@fichadoimovel.com.br');
});

it('marca da imobiliária sem logo: o nome no lugar; logo apagada do disco não derruba o PDF', function () {
    Illuminate\Support\Facades\Storage::fake('local');
    $html = pdfFichaHtml('ficha', ['nome' => 'Imobiliária Exemplo', 'contato' => null, 'logo' => 'relatorios/marcas/sumiu.png']);

    expect($html)->toContain('class="laudo-marca-nome"')->toContain('line-height:1.2;">Imobiliária Exemplo</div>')->toContain('Preparado para você por Imobiliária Exemplo.')->not->toContain('alt="Imobiliária Exemplo"');
});

it('sem a marca da imobiliária, o PDF da Ficha não muda', function () {
    expect(pdfFichaHtml('ficha'))->not->toContain('Conferido pela')->not->toContain('Preparado para você por');
});

it('no PDF da Ficha, embaixo do logo não vai o nome do relatório (Felipe, 15/12/2026)', function () {
    $html = pdfFichaHtml('ficha');
    $topo = substr($html, strpos($html, 'alt="Ficha do Imóvel" width="116"'), 400);

    expect($topo)->not->toContain('Compra de imóvel')->not->toContain('Posso comprar?')
        // A OficialData segue com o título embaixo da marca.
        ->and(pdfFichaHtml(null))->toContain('font-size:9pt; color:#526175; line-height:1.3;">Compra de imóvel');
});

it('no laudo, o "Consta" da tabela sai em vermelho; o que não saiu pela internet segue laranja (Felipe, 15/12/2026)', function () {
    $linhas = [
        ['chave' => 'protestos', 'rotulo' => 'Protestos em cartório', 'uf' => null, 'grupo' => 'protesto', 'situacao' => 'positiva', 'status_texto' => null],
        ['chave' => 'cnd_federal', 'rotulo' => 'CND Federal', 'uf' => null, 'grupo' => 'fiscal', 'situacao' => 'indeterminada', 'status_texto' => null],
    ];
    $vendedor = ['papel' => 'vendedor', 'nome' => 'MARIA DA SILVA', 'documento' => '52998224725', 'linhas' => $linhas, 'processos' => [],
        'semaforo' => (new App\Services\Relatorios\Semaforo)->avaliar($linhas)];
    $html = pdfFichaHtml('ficha', null, ['vendedores' => [$vendedor]]);

    expect($html)->toContain('class="consta">Consta</td>')->toContain('class="atencao">Não saiu pela internet</td>')
        ->toContain('background-color: #DC2626;"></span>Protestos em cartório')
        ->toContain('>Consta</span>');
});
