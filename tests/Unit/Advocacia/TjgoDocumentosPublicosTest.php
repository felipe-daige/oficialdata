<?php

use App\Services\Consultas\Tjgo\DocumentosPublicosTjgo;
use Illuminate\Support\Facades\Http;

function tjgoFichaDocumento(): string
{
    return mb_convert_encoding(file_get_contents(base_path('tests/Fixtures/Consultas/tjgo_projudi_ficha_1grau.html')), 'UTF-8', 'ISO-8859-1')
        ."<a href=\"javascript:buscarArquivosMovimentacaoJSON('12345', 'BuscaProcesso', 'Id_MovimentacaoArquivo', 6, 'false')\">Documento</a>";
}

function tjgoArquivoPublico(): array
{
    return ['id' => '45678', 'hash' => 'hash-origem', 'AcessoArquivo' => '1',
        'AcessoUsuario' => '2', 'valido' => 'true', 'recibo' => 'true', 'codigo_temp' => ''];
}

beforeEach(function () {
    config(['egresso.sobrepor' => '', 'consultas.providers.projudi_tjgo.url' => 'https://projudi.tjgo.jus.br']);
});

it('baixa somente PDF real após revalidar ficha link e permissão', function () {
    Http::fakeSequence()->push(mb_convert_encoding(tjgoFichaDocumento(), 'ISO-8859-1', 'UTF-8'))
        ->push(json_encode([tjgoArquivoPublico()]))->push('%PDF-1.7 teste', 200, ['Content-Type' => 'application/pdf']);
    $r = (new DocumentosPublicosTjgo)->baixar('5119738-92.2012.8.09.0051', '12345', '45678');
    expect($r['conteudo'])->toBe('%PDF-1.7 teste')->and($r['custo_provedor'])->toBe(0.0);
    Http::assertSentCount(3);
    Http::assertSent(fn ($r) => ($r->data()['Id_MovimentacaoArquivo'] ?? null) === '45678' && ($r->data()['hash'] ?? null) === 'hash-origem');
});

it('não consulta ID de movimento que não está na ficha do processo', function () {
    Http::fakeSequence()->push(mb_convert_encoding(tjgoFichaDocumento(), 'ISO-8859-1', 'UTF-8'));
    expect((new DocumentosPublicosTjgo)->baixar('5119738-92.2012.8.09.0051', '999', '45678'))->toBeNull();
    Http::assertSentCount(1);
});

it('recusa documento restrito inválido ou ambíguo antes do download', function (string $caso) {
    $d = tjgoArquivoPublico();
    $lista = match ($caso) {
        'restrito' => [array_replace($d, ['AcessoArquivo' => '2'])],
        'sem acesso' => [array_replace($d, ['AcessoUsuario' => '0'])],
        'inválido' => [array_replace($d, ['valido' => 'false'])],
        'sem recibo' => [array_replace($d, ['recibo' => 'false'])],
        'hash ausente' => [array_replace($d, ['hash' => ''])],
        'duplicado' => [$d, $d],
    };
    Http::fakeSequence()->push(mb_convert_encoding(tjgoFichaDocumento(), 'ISO-8859-1', 'UTF-8'))->push(json_encode($lista));
    expect((new DocumentosPublicosTjgo)->baixar('5119738-92.2012.8.09.0051', '12345', '45678'))->toBeNull();
    Http::assertSentCount(2);
})->with(['restrito', 'sem acesso', 'inválido', 'sem recibo', 'hash ausente', 'duplicado']);

it('não devolve formulário HTML ou bloqueio como PDF', function () {
    Http::fakeSequence()->push(mb_convert_encoding(tjgoFichaDocumento(), 'ISO-8859-1', 'UTF-8'))
        ->push(json_encode([tjgoArquivoPublico()]))->push('<html>Captcha</html>', 200, ['Content-Type' => 'text/html']);
    expect((new DocumentosPublicosTjgo)->baixar('5119738-92.2012.8.09.0051', '12345', '45678'))->toBeNull();
});

it('aceita original HTML em fragmento com CNJ mas recusa página de formulário', function (bool $formulario) {
    $html = '<p>Processo 5119738-92.2012.8.09.0051 — decisão</p>';
    if ($formulario) {
        $html .= '<form name="Formulario"></form>';
    }
    Http::fakeSequence()->push(mb_convert_encoding(tjgoFichaDocumento(), 'ISO-8859-1', 'UTF-8'))
        ->push(json_encode([tjgoArquivoPublico()]))->push($html, 200, ['Content-Type' => 'text/html']);
    $r = (new DocumentosPublicosTjgo)->baixar('5119738-92.2012.8.09.0051', '12345', '45678', 'html');
    if ($formulario) {
        expect($r)->toBeNull();
    } else {
        expect($r['conteudo'])->toBe($html);
    }
})->with([false, true]);

it('recusa outro CNJ sem consultar arquivos', function () {
    Http::fakeSequence()->push(mb_convert_encoding(tjgoFichaDocumento(), 'ISO-8859-1', 'UTF-8'));
    expect((new DocumentosPublicosTjgo)->baixar('5255279-33.2021.8.09.0035', '12345', '45678'))->toBeNull();
    Http::assertSentCount(1);
});

it('segue apenas o redirecionamento institucional medido de original HTML', function (string $destino, bool $permitido) {
    Http::fakeSequence()->push(mb_convert_encoding(tjgoFichaDocumento(), 'ISO-8859-1', 'UTF-8'))
        ->push(json_encode([tjgoArquivoPublico()]))->push('', 302, ['Location' => $destino])
        ->push('<p>5119738-92.2012.8.09.0051 — decisão</p>', 200, ['Content-Type' => 'text/html']);
    $r = (new DocumentosPublicosTjgo)->baixar('5119738-92.2012.8.09.0051', '12345', '45678', 'html');
    expect($r !== null)->toBe($permitido);
    Http::assertSentCount($permitido ? 4 : 3);
})->with([
    ['https://projudi-2026-prd.s3.tjgo.jus.br/20260119/1016/id_123_online.html?assinatura=origem', true],
    ['https://outro.test/documento.html', false],
    ['https://projudi-2026-prd.s3.tjgo.jus.br.evil.test/20260119/1016/id_123_online.html', false],
    ['http://projudi-2026-prd.s3.tjgo.jus.br/20260119/1016/id_123_online.html', false],
    ['https://projudi-2026-prd.s3.tjgo.jus.br/arquivo-inventado.html', false],
]);

it('recusa sobreposição de proxy sem chamadas externas', function () {
    config(['egresso.sobrepor' => 'tjgo_ficha_publica_numero=bloqueado']);
    Http::fake();
    expect((new DocumentosPublicosTjgo)->baixar('5119738-92.2012.8.09.0051', '12345', '45678'))->toBeNull();
    Http::assertNothingSent();
});

it('lista somente arquivos públicos válidos sem expor hash ou usuário', function () {
    $publico = tjgoArquivoPublico() + ['nome_arquivo' => 'Decisão.html', 'arquivo_tipo' => 'Decisão'];
    Http::fakeSequence()->push(mb_convert_encoding(tjgoFichaDocumento(), 'ISO-8859-1', 'UTF-8'))
        ->push(json_encode([$publico, array_replace($publico, ['id' => '999', 'AcessoArquivo' => '2'])]));
    $r = (new DocumentosPublicosTjgo)->arquivos('5119738-92.2012.8.09.0051', '12345');
    expect($r['documentos'])->toHaveCount(1)->and($r['documentos'][0]['formatos'])->toBe(['pdf', 'html', 'recibo'])
        ->and($r['documentos'][0])->not->toHaveKey('hash')->not->toHaveKey('AcessoUsuario');
    Http::assertSentCount(2);
});

it('lista movimentos com título sem coletar servidor ou arquivos antecipadamente', function () {
    $html = tjgoFichaDocumento()."<table><tr><td>12</td><td><span class=\"filtro_tipo_movimentacao\">Decisão</span></td><td>Servidor privado</td><td><a href=\"javascript:buscarArquivosMovimentacaoJSON('12345', 'BuscaProcesso', 'Id_MovimentacaoArquivo', 6, 'false')\">Arquivo</a></td></tr></table>";
    Http::fakeSequence()->push(mb_convert_encoding($html, 'ISO-8859-1', 'UTF-8'));
    $r = (new DocumentosPublicosTjgo)->movimentos('5119738-92.2012.8.09.0051');
    expect($r['movimentos'])->toContain(['id' => '12345', 'evento' => '12', 'titulo' => 'Decisão'])
        ->and(json_encode($r))->not->toContain('Servidor privado');
    Http::assertSentCount(1);
});

it('não anuncia um PDF sem recibo como original HTML', function () {
    $arquivo = array_replace(tjgoArquivoPublico(), ['recibo' => 'false', 'nome_arquivo' => 'Original.pdf']);
    Http::fakeSequence()->push(mb_convert_encoding(tjgoFichaDocumento(), 'ISO-8859-1', 'UTF-8'))->push(json_encode([$arquivo]));
    $r = (new DocumentosPublicosTjgo)->arquivos('51197389220128090051', '12345');
    expect($r['documentos'])->toHaveCount(1)->and($r['documentos'][0]['formatos'])->toBe([]);
});
