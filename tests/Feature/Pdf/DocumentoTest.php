<?php

use App\Support\Documento\Conferencia;
use App\Support\HoraBr;
use App\Support\Pdf\Documento;
use App\Support\Pdf\QrPontos;
use App\Support\QrCode;
use App\Support\Reports\MarcaCliente;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->dirPdf = sys_get_temp_dir().'/base-pdf-'.bin2hex(random_bytes(8));
    File::makeDirectory($this->dirPdf, 0700);
    $this->arquivo = $this->dirPdf.'/amostra.pdf';
    $this->emissao = CarbonImmutable::parse('2026-12-23T01:32:00Z');
    config(['app.url' => 'https://oficialdata.com.br']);
});

afterEach(function () {
    File::deleteDirectory($this->dirPdf);
});

function popplerBasePdf(string ...$argumentos): string
{
    return (new Process($argumentos))->mustRun()->getOutput();
}

it('imprime uma folha A4 com as cinco fontes embutidas, a conferência e o rodapé reservado', function () {
    $sha = hash('sha256', 'resposta sintética');
    $pdf = Documento::render('pdf.amostra', ['emitidoEm' => $this->emissao, 'sha256' => $sha]);
    file_put_contents($this->arquivo, $pdf);

    expect($pdf)->toStartWith('%PDF-');
    expect(popplerBasePdf('pdfinfo', $this->arquivo))->toMatch('/^Pages:\s+1$/m')->toContain('(A4)');
    $fontes = popplerBasePdf('pdffonts', $this->arquivo);
    foreach (['Archivo-Regular', 'Archivo-SemiBold', 'Archivo-Bold', 'IBMPlexMono-Medium', 'IBMPlexMono-SemiBold'] as $fonte) {
        expect($fontes)->toMatch('/'.preg_quote($fonte, '/').'\s+CID TrueType\s+Identity-H\s+yes\b/');
    }

    $texto = popplerBasePdf('pdftotext', '-layout', $this->arquivo, '-');
    expect($texto)->toContain('Nº OD-7K4P-2QX9', 'Dados da Consulta', 'Procedência', 'Confira este Documento',
        'Emitido em 22/12/2026 às 22:32', 'Página 1 de 1', ...str_split($sha, 32))
        ->not->toContain($sha, 'Gerado por');
    $url = Conferencia::url('doc', substr($sha, 0, 12), $this->emissao->setTimezone(HoraBr::FUSO));
    expect(popplerBasePdf('pdfinfo', '-url', $this->arquivo))->toContain($url);
    $linhas = explode("\n", popplerBasePdf('pdftotext', '-raw', $this->arquivo, '-'));
    $i = array_search('Confira este Documento', $linhas, true);
    expect($i)->toBeInt();
    $link = array_slice($linhas, $i + 1, 3);
    expect($link[0])->toEndWith('/v/');
    expect($link[1])->toMatch('/^doc-[A-F0-9]{12}-$/');
    expect(implode('', $link))->toBe($url);

    $folha = imagecreatefromstring(popplerBasePdf('pdftoppm', '-singlefile', '-r', '96', '-png', $this->arquivo));
    expect([imagesx($folha), imagesy($folha)])->toBe([794, 1123]);
    expect(imagecolorat($folha, 56, 1058))->toBe(0xDCE2EA)
        ->and(imagecolorat($folha, 737, 1058))->toBe(0xDCE2EA)
        ->and(imagecolorat($folha, 55, 1058))->toBe(0xFFFFFF)
        ->and(imagecolorat($folha, 738, 1058))->toBe(0xFFFFFF);

    $dom = new DOMDocument;
    $dom->loadXML(popplerBasePdf('pdftotext', '-bbox', $this->arquivo, '-'), LIBXML_NONET);
    $rodape = [];
    foreach ($dom->getElementsByTagName('word') as $palavra) {
        // As caixas do Poppler vêm em pt. A régua do desenho está em px a 96 dpi.
        $y = (float) $palavra->getAttribute('yMax') * 96 / 72;
        if ($y > 1058) {
            $rodape[] = $palavra->textContent;
        }
        expect($y)->toBeLessThanOrEqual(1092);
        expect((float) $palavra->getAttribute('xMax') * 96 / 72)->toBeLessThanOrEqual(738.1);
    }
    expect(implode(' ', $rodape))->toBe('Emitido em 22/12/2026 às 22:32 Página 1 de 1');
});

it('conta 3 e 2 páginas de anexos sem carimbar nem alterar os PDFs de origem', function () {
    $anexos = [];
    foreach ([3, 2] as $i => $n) {
        $dom = new Dompdf;
        $dom->loadHtml(implode('<div style="page-break-before:always"></div>', array_map(
            fn ($j) => "Original {$i} folha {$j}", range(1, $n)
        )));
        $dom->render();
        $anexos[] = $caminho = $this->dirPdf."/original-{$i}.pdf";
        file_put_contents($caminho, $dom->output());
    }
    $hash = fn (string $arquivo) => hash_file('sha256', $arquivo);
    $antes = array_map($hash, $anexos);
    file_put_contents($this->arquivo, Documento::render('pdf.amostra', anexos: $anexos));

    expect(popplerBasePdf('pdfinfo', $this->arquivo))->toMatch('/^Pages:\s+6$/m');
    $paginas = explode("\f", popplerBasePdf('pdftotext', '-layout', $this->arquivo, '-'));
    expect(array_shift($paginas))->toContain('Página 1 de 6');
    expect(array_map('trim', $paginas))->toBe([
        'Original 0 folha 1', 'Original 0 folha 2', 'Original 0 folha 3',
        'Original 1 folha 1', 'Original 1 folha 2', '',
    ]);
    expect(array_map($hash, $anexos))->toBe($antes);
});

it('cifra com a senha o documento de uma parte e o juntado com anexo; quem tem a senha abre e imprime', function () {
    $dom = new Dompdf;
    $dom->loadHtml('Original folha 1');
    $dom->render();
    file_put_contents($anexo = $this->dirPdf.'/original.pdf', $dom->output());

    foreach (['unica' => [], 'juntado' => [$anexo]] as $caso => $anexos) {
        file_put_contents($this->arquivo, Documento::render('pdf.amostra', anexos: $anexos, senha: '11222333000181'));

        $semSenha = new Process(['pdfinfo', $this->arquivo]);
        expect($semSenha->run())->not->toBe(0, $caso);
        $info = popplerBasePdf('pdfinfo', '-upw', '11222333000181', $this->arquivo);
        expect($info)->toMatch('/^Encrypted:\s+yes \(print:yes copy:no change:no/m')
            ->toMatch('/^Pages:\s+'.(1 + count($anexos)).'$/m');
        if ($caso === 'juntado') {
            expect($info)->toContain('algorithm:AES-256');
            expect(popplerBasePdf('pdftotext', '-upw', '11222333000181', $this->arquivo, '-'))->toContain('Página 1 de 2', 'Original folha 1');
        }
    }
});

it('une três partes, preserva a ordem, a marca e a numeração global inclusive na última parte incompleta', function () {
    Storage::fake('local');
    $marca = new MarcaCliente(MarcaCliente::guardar([
        'nome' => 'Empresa Exemplo',
        'logo' => base64_encode(File::get(public_path('binary_files/logo/oficialdata-icon-256.png'))),
    ]));
    $dados = ['paginas' => array_map(fn ($n) => ['secao' => "Bloco {$n}", 'lembrete' => "Resumo {$n}"], range(1, 5))];
    $pdf = Documento::render('pdf.amostra', $dados, $marca, paginasPorParte: 2);
    file_put_contents($this->arquivo, $pdf);

    expect(popplerBasePdf('pdfinfo', $this->arquivo))->toMatch('/^Pages:\s+5$/m');
    $paginas = explode("\f", popplerBasePdf('pdftotext', '-layout', $this->arquivo, '-'));
    foreach (range(1, 5) as $n) {
        $texto = $paginas[$n - 1];
        expect($texto)->toContain("Página {$n} de 5", "Bloco {$n}", 'Gerado por', 'Nº OD-7K4P-2QX9');
        expect(str_contains($texto, "Resumo {$n}"))->toBe($n > 1);
    }
});

it('preserva nomes e endereços longos ao lado do QR', function () {
    $endereco = 'consulta.exemplo.test/resultado/'.str_repeat('abcdef012345', 12);
    $nome = 'Escritório de Planejamento Empresarial de Minas Gerais';
    $pdf = Documento::render('pdf._procedencia', [
        'consultadoEm' => $this->emissao,
        'resposta' => 'Recebida e Guardada',
        'endereco' => $endereco,
        'solicitante' => $nome,
        'sha256' => hash('sha256', 'Resposta'),
    ]);
    file_put_contents($this->arquivo, $pdf);

    $texto = popplerBasePdf('pdftotext', '-raw', $this->arquivo, '-');
    expect(preg_replace('/\s+/', '', $texto))->toContain($endereco, str_replace(' ', '', $nome), 'ConfiraesteDocumento');
});

it('imprime os selos, a pílula de papel e a ressalva no mesmo corpo', function () {
    view()->addNamespace('prova', $this->dirPdf);
    file_put_contents($this->dirPdf.'/blocos.blade.php', <<<'BLADE'
        @include('pdf._topo', ['titulo' => 'Exemplo', 'numero' => 'OD-123'])
        @foreach ($estados as $estado)
            @include('pdf._selo', ['estado' => $estado])
        @endforeach
        <div>
            @include('pdf._selo', ['estado' => 'Em Cobrança', 'tom' => 'alerta'])
            @include('pdf._pilula', ['texto' => 'Devedor'])
        </div>
        @include('pdf._ressalva', ['texto' => 'Índice ainda não publicado.'])
        BLADE);
    $estados = ['Consta', 'Nada Consta', 'Encontrado', 'Não Encontrado', 'Sem Emissão', 'Em Andamento', 'Fora do Ar', 'Oficial', 'Comercial'];
    $pdf = Documento::render('prova::blocos', compact('estados'), new MarcaCliente(['nome' => 'Empresa Exemplo']));
    file_put_contents($this->arquivo, $pdf);

    expect(popplerBasePdf('pdftotext', '-layout', $this->arquivo, '-'))->toContain(
        'Empresa Exemplo', 'Gerado por', 'Devedor', 'Em Cobrança', 'Índice ainda não publicado.', 'Sem Resposta', ...array_diff($estados, ['Fora do Ar'])
    );
});

it('recusa a parte que geraria uma folha extra sem numeração', function () {
    view()->addNamespace('prova', $this->dirPdf);
    file_put_contents($this->dirPdf.'/excesso.blade.php', str_repeat('Linha de exemplo<br>', 80));
    expect(fn () => Documento::render('prova::excesso'))->toThrow(RuntimeException::class, 'excedeu a área útil');
});

it('não entrega páginas com totais falsos se um anexo for ilegível', function () {
    file_put_contents($this->arquivo, 'arquivo inválido');
    expect(fn () => Documento::render('pdf.amostra', anexos: [$this->arquivo]))->toThrow(RuntimeException::class, 'contar as páginas');
});

it('devolve o JIT inclusive se a view da parte falhar', function () {
    $original = ini_get('pcre.jit');
    ini_set('pcre.jit', '0');
    try {
        expect(fn () => Documento::render('pdf.amostra', ['sha256' => 'inválido']))
            ->toThrow(Illuminate\View\ViewException::class, '64 dígitos');
        expect(ini_get('pcre.jit'))->toBe($original);
    } finally {
        ini_set('pcre.jit', $original);
    }
});

it('pinta no dompdf exatamente os centros da matriz de nível M, incluindo os três olhos', function (string $url) {
    $matriz = QrCode::matriz($url);
    $lado = count($matriz) + 8;
    $svg = QrPontos::svg($url);
    expect($svg)->toContain('r="0.46"', '#0e1a2b');

    // Rasteriza o SVG pelo mesmo motor do documento. Dez pixels por módulo,
    // quatro módulos de margem, sem depender de leitor de QR ou correção de erros.
    $px = $lado * 10;
    $dom = new Dompdf;
    $dom->setPaper([0, 0, $px * 0.75, $px * 0.75]);
    $dom->loadHtml('<style>@page { margin:0 } body { margin:0 }</style>'
        .'<img style="position:absolute;top:0;left:0" width="'.$px.'" height="'.$px.'" src="data:image/svg+xml;base64,'.base64_encode($svg).'">');
    $dom->render();
    file_put_contents($this->arquivo, $dom->output());
    $png = popplerBasePdf('pdftoppm', '-singlefile', '-r', '96', '-png', $this->arquivo);
    $imagem = imagecreatefromstring($png);
    for ($y = 0; $y < $lado; $y++) {
        $centros = [];
        for ($x = 0; $x < $lado; $x++) {
            $centros[] = imagecolorat($imagem, $x * 10 + 5, $y * 10 + 5) === 0x0E1A2B;
        }
        $esperado = array_pad($matriz[$y - 4] ?? [], $lado - 8, false);
        expect($centros)->toBe(array_merge(array_fill(0, 4, false), $esperado, array_fill(0, 4, false)));
    }
})->with(['OD', 'https://oficialdata.com.br/v/doc-BA2000DFDED2-20261222-c22c069292', str_repeat('a', 213)]);

it('mede só o fluxo, repete o cabeçalho e numera folhas fixas, partes variáveis e o anexo', function () {
    view()->addNamespace('prova', $this->dirPdf);
    file_put_contents($this->dirPdf.'/lista.blade.php', <<<'BLADE'
        @if (isset($linhas))
            <table>
                <thead><tr><th>Cabeçalho Repetido</th></tr></thead>
                <tbody>
                @foreach ($linhas as $n)
                    <tr><td style="padding: 12px">
                        Início {{ $n }}<br>
                        @if ($n % 2 === 0) Texto de apoio<br> @endif
                        Fim {{ $n }}
                    </td></tr>
                @endforeach
                </tbody>
            </table>
        @else
            {{ $secao }}
        @endif
        BLADE);

    $anexo = $this->dirPdf.'/anexo.pdf';
    file_put_contents($anexo, Documento::render('prova::lista', ['secao' => 'Anexo Original']));
    $pdf = Documento::render('prova::lista', ['paginas' => [
        ['secao' => 'Primeira Folha'],
        ['fluxo' => true, 'linhas' => range(1, 32)],
        ['fluxo' => true, 'linhas' => range(33, 61)],
        ['secao' => 'Última Folha'],
    ]], new MarcaCliente(['nome' => 'Empresa Exemplo']), [$anexo]);
    file_put_contents($this->arquivo, $pdf);

    $paginas = explode("\f", trim(popplerBasePdf('pdftotext', '-layout', $this->arquivo, '-'), "\f"));
    $total = count($paginas);
    expect($total)->toBeGreaterThanOrEqual(7);
    expect(array_pop($paginas))->toContain('Anexo Original', 'Página 1 de 1')->not->toContain('Gerado por');
    $itens = [];
    foreach ($paginas as $i => $texto) {
        expect($texto)->toContain('Página '.($i + 1).' de '.$total, 'Gerado por');
        if ($i > 0 && $i < $total - 2) {
            expect($texto)->toContain('Cabeçalho Repetido', 'Início');
            preg_match_all('/Início (\d+)/u', $texto, $inicio);
            preg_match_all('/Fim (\d+)/u', $texto, $fim);
            expect($inicio[1])->toBe($fim[1]);
            array_push($itens, ...$inicio[1]);
        }
    }
    expect($itens)->toBe(array_map('strval', range(1, 61)));
});
