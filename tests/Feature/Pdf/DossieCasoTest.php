<?php

use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\Cartorio\DocumentoSemRequerente;
use App\Services\Investigacao\DossieCaso;
use App\Services\Investigacao\LeituraAssistida;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    config(['app.url' => 'https://oficialdata.com.br', 'services.gemini.key' => 'falsa', 'services.gemini.base_url' => 'https://gemini.teste/v1beta']);
    $this->caso = (require base_path('tests/Fixtures/pdf/dossie.php'))(User::factory()->create(['is_admin' => true]));
});

function textoDossie(string $bytes, string $modo = '-raw'): string
{
    return (new Process(['pdftotext', $modo, '-', '-']))->setInput($bytes)->mustRun()->getOutput();
}

/** Páginas próprias dentro da área útil, rodapé com o total real; devolve o texto de cada página. */
function reguaDossie(string $bytes, int $anexas): array
{
    $xml = new DOMDocument;
    $xml->loadXML(textoDossie($bytes, '-bbox'), LIBXML_NONET);
    $paginas = $xml->getElementsByTagName('page');
    $total = $paginas->length;
    $fora = [];
    foreach ($paginas as $i => $pagina) {
        if ($i >= $total - $anexas) {
            break;
        }
        $rodape = [];
        foreach ($pagina->getElementsByTagName('word') as $palavra) {
            [$x, $y] = [(float) $palavra->getAttribute('xMin') / .75, (float) $palavra->getAttribute('yMin') / .75];
            [$direita, $base] = [(float) $palavra->getAttribute('xMax') / .75, (float) $palavra->getAttribute('yMax') / .75];
            if ($x < 55.5 || $direita > 738.5 || $y < 32 || $base > 1092) {
                $fora[] = [$i + 1, $palavra->textContent, round($x), round($y), round($direita), round($base)];
            }
            if ($base > 1058) {
                $rodape[] = $palavra->textContent;
            }
        }
        expect(implode(' ', $rodape))->toMatch('/^Emitido em \d\d\/\d\d\/\d{4} às \d\d:\d\d Página '.($i + 1).' de '.$total.'$/u');
    }
    expect($fora)->toBe([]);

    return array_map(fn ($p) => preg_replace('/\s+/u', ' ', $p), explode("\f", rtrim(textoDossie($bytes), "\f")));
}

function respostaGemini(array $conteudo): void
{
    Http::fake(['gemini.teste/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($conteudo)]]]]]])]);
}

it('monta o caso de cobrança com as páginas que o Neste Dossiê promete, sem a folha da IA', function () {
    $dossie = app(DossieCaso::class);
    $dados = $dossie->montar($this->caso);
    $paginas = reguaDossie($dossie->pdf($dados), 10);

    expect($paginas)->toHaveCount(14)
        ->and($paginas[0])->toContain('Dossiê do Caso', 'Cobrança de Dívida', 'Cobrança Marina Teles', 'Devedor: Marina Albuquerque Teles', 'CPF 123.456.789-09',
            'Respostas do Caso', '6 Perguntas da Cobrança', 'Onde Encontrar', 'Campinas', 'Pedem Atenção', 'Após a Ação', 'Protestado', 'Ajuizada',
            'Neste Dossiê', 'Quem Está no Caso e Rede Pág. 2', 'Patrimônio e Linha do Tempo Pág. 3', 'Lacunas e Anexos Pág. 4', 'Comprovantes Pág. 5 a 14')
        ->not->toContain('Leitura com IA', 'Recortado', 'Síntese do Caso')
        ->and($paginas[1])->toContain('Quem Está no Caso', '2 Pessoas e 1 Empresa', 'REDE PRADO', 'Sócia Administradora', 'Cônjuge', 'A Rede do Caso', 'Matrícula 48.213', 'Base Comercial, Indício')
        ->and($paginas[2])->toContain('Patrimônio no Caso', 'Bens do Devedor e os Que Saíram do Nome Dele', 'FTR4E21', 'Linha do Tempo do Caso', '02/01/2026', '12/04/2026', '100 Dias Depois da Execução')
        ->and($paginas[3])->toContain('O Que Este Dossiê Não Cobre', 'Contas e Aplicações', 'Pedir Sisbajud no Processo', 'Anexos', '10 Comprovantes', 'Impressão Digital do Dossiê', 'Confira este Documento')
        ->and($paginas[4])->toContain('Comprovante fictício da consulta');
    // A página citada na resposta e na tabela é a página real do comprovante.
    $pgfn = collect($dados['arquivos'])->firstWhere('chave', 'pgfn_devedores');
    expect(collect($dados['atencao'])->firstWhere('selo', 'Ajuizada')['pagina'])->toBe($pgfn['inicio'])
        ->and($paginas[$pgfn['inicio'] - 1])->toContain('Comprovante fictício');
});

it('lê o caso como o PDF imprime, sem preparar anexo nem criar arquivo', function () {
    // Com comprovante de cartório no caso, passar pelos anexos chamaria a cópia sem requerente.
    $matricula = ConsultaResultado::all()
        ->first(fn ($r) => isset($r->resultado_dados['registradores_matricula']));
    $path = "comprovantes/{$this->caso->user_id}/matricula.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4');
    $dadosMatricula = $matricula->resultado_dados;
    $dadosMatricula['registradores_matricula']['comprovante_arquivo'] = $path;
    $matricula->update(['resultado_dados' => $dadosMatricula]);
    $this->mock(DocumentoSemRequerente::class)->shouldNotReceive('gerar');
    $arquivos = Storage::disk('local')->allFiles();

    $pecas = app(DossieCaso::class)->leitura($this->caso);
    expect(Storage::disk('local')->allFiles())->toBe($arquivos);

    $this->mock(DocumentoSemRequerente::class)->shouldReceive('gerar')->once()->andReturnNull();
    $dados = app(DossieCaso::class)->montar($this->caso);
    $semPagina = fn (array $itens) => array_map(fn ($i) => Arr::except($i, 'pagina'), $itens);

    expect($pecas['respostas'])->not->toBeEmpty()
        ->and($pecas['atencao'])->not->toBeEmpty()
        ->and($pecas['linha'])->not->toBeEmpty()
        ->and($semPagina($dados['respostas']))->toEqual(array_slice($pecas['respostas'], 0, 6))
        ->and($semPagina($dados['atencao']))->toEqual($pecas['atencao'])
        ->and($semPagina($dados['linha']))->toEqual($pecas['linha']);
});

it('tira a frase com número inventado, cita a página real e avisa que não foi revisada', function () {
    $dossie = app(DossieCaso::class);
    $fatos = $dossie->montar($this->caso)['fatos'];
    $refPgfn = collect($fatos)->first(fn ($f) => str_contains($f['texto'], 'Dívida Ativa da União'))['ref'];
    respostaGemini([
        'sintese' => [
            ['texto' => 'A devedora doou a matrícula 48.213 em 12/04/2026, 100 dias depois da execução (Pág. 9).', 'refs' => ['secao:patrimonio']],
            ['texto' => 'Ela deve R$ 99.999,00 à União — e já há ação.', 'refs' => [$refPgfn]],
            ['texto' => 'Há dívida ativa da União já ajuizada.', 'refs' => [$refPgfn]],
        ],
        'hipoteses' => [['hipotese' => 'A doação pode ter sido feita para afastar o imóvel da execução.', 'base' => 'Doação ao cônjuge em 12/04/2026.', 'nao_afirma' => 'Não afirma fraude nem intenção.', 'refs' => ['secao:patrimonio']]],
        'passos' => [['passo' => 'Pedir a certidão de inteiro teor', 'motivo' => 'Confirmar a doação com fé pública.']],
    ]);

    $leitura = app(LeituraAssistida::class)->ler($fatos);
    expect($leitura['sintese'])->toHaveCount(2)->and($leitura['recusadas'])->toBe(1)
        ->and($leitura['sintese'][0]['texto'])->not->toContain('Pág.')
        ->and($leitura['conferidos'])->toBe(3);

    $dados = $dossie->montar($this->caso, $leitura);
    $paginas = reguaDossie($dossie->pdf($dados), 10);
    $pgfn = collect($dados['arquivos'])->firstWhere('chave', 'pgfn_devedores')['inicio'];

    expect($paginas)->toHaveCount(15)
        ->and($paginas[0])->toContain('Síntese do Caso', 'Escrita com IA, Não Revisada', 'Não Revisada.', '(Pág. 3)', "(Pág. {$pgfn})", 'Os 3 números do texto foram conferidos',
            'Leitura com IA Pág. 4', 'Lacunas e Anexos Pág. 5', 'Comprovantes Pág. 6 a 15')
        ->not->toContain('99.999', 'Pedem Atenção')
        ->and($paginas[1])->toContain('Pedem Atenção', 'Quem Está no Caso')
        ->and($paginas[3])->toContain('Esta página foi escrita com IA', 'Hipóteses de Trabalho', 'Não Afirma', 'Próximos Passos Sugeridos', 'Pedir a certidão de inteiro teor')
        ->and($paginas[4])->toContain('O Que Este Dossiê Não Cobre');
    Http::assertSentCount(1);
});

it('mostra quem revisou e quantos números conferiu', function () {
    $dossie = app(DossieCaso::class);
    $leitura = ['sintese' => [['texto' => 'Há dívida ativa da União já ajuizada.', 'refs' => []]], 'hipoteses' => [], 'passos' => [], 'conferidos' => 0,
        'revisada' => ['por' => 'Ana Revisora', 'em' => '23/12/2026']];
    $paginas = reguaDossie($dossie->pdf($dossie->montar($this->caso, $leitura)), 10);

    expect($paginas)->toHaveCount(14)
        ->and($paginas[0])->toContain('Revisada por Ana Revisora em 23/12/2026.', 'O texto não cita números.', 'Escrita com IA', 'Lacunas e Anexos Pág. 4')
        ->not->toContain('Não Revisada', 'Leitura com IA Pág.');
});

it('leva os originais no ZIP com o manifesto dos mesmos SHA-256 da tabela de anexos', function () {
    $dossie = app(DossieCaso::class);
    $dados = $dossie->montar($this->caso);
    $pdf = $dossie->pdf($dados);
    $destino = tempnam(sys_get_temp_dir(), 'teste-dossie-');
    $dossie->zip($dados, $pdf, $destino);

    $zip = new ZipArchive;
    $zip->open($destino);
    $linhas = array_filter(explode("\n", $zip->getFromName('manifesto.txt')));
    expect($linhas)->toHaveCount(11);
    foreach ($linhas as $linha) {
        [$sha, $nome] = explode('  ', $linha, 2);
        expect(hash('sha256', $zip->getFromName($nome)))->toBe($sha);
    }
    expect(explode('  ', $linhas[0])[1])->toBe('dossie-'.strtolower($dados['numero']).'.pdf')
        ->and(collect($dados['arquivos'])->pluck('sha256')->all())->toBe(array_map(fn ($l) => explode('  ', $l)[0], array_slice($linhas, 1)));
    $zip->close();
    unlink($destino);
});

it('recorta os comprovantes acima do teto e diz quantos ficaram de fora', function () {
    $caso = (require base_path('tests/Fixtures/pdf/dossie.php'))(User::factory()->create(), DossieCaso::MAX_ANEXOS + 2, transferencia: false);
    $dossie = app(DossieCaso::class);
    $dados = $dossie->montar($caso);
    $paginas = reguaDossie($dossie->pdf($dados), DossieCaso::MAX_ANEXOS);

    expect($paginas)->toHaveCount(4 + DossieCaso::MAX_ANEXOS)
        ->and($paginas[0])->toContain('Recortado', 'Anexamos 40 de 42 comprovantes')
        ->and($paginas[3])->toContain('Fim do Recorte, 40 de 42.', 'Comprovantes de Marina Albuquerque Teles', 'Pessoa, 40 Comprovantes', 'Comprovantes Fora do Anexo');
});

it('mantém as referências com oito perguntas, quatro lacunas visíveis e quarenta anexos', function () {
    $caso = (require base_path('tests/Fixtures/pdf/dossie.php'))(User::factory()->create(), DossieCaso::MAX_ANEXOS, transferencia: false);
    $caso->update(['finalidade_lgpd' => 'Avaliação de Imóvel Rural']);
    $lote = ConsultaResultado::where('alvo_documento', $caso->alvo_documento)->latest('id')->firstOrFail()->consulta_lote_id;
    $pdf = new Dompdf\Dompdf;
    $pdf->loadHtml('<p>Prova da parcela rural do caso</p>');
    $pdf->render();
    $arquivo = "comprovantes/{$caso->user_id}/prova-rural.pdf";
    Storage::disk('local')->put($arquivo, $pdf->output());
    $rural = ConsultaResultado::create([
        'consulta_lote_id' => $lote, 'alvo_documento' => $caso->alvo_documento, 'status' => 'concluido', 'consultado_em' => now(),
        'resultado_dados' => ['sigef_parcelas' => [
            'status' => 'Positiva', 'total_registros' => 1, 'parcelas' => [['nome' => 'Sítio Boa Vista']], 'comprovante_arquivo' => $arquivo,
        ]] + array_fill_keys(['cndt', 'cnd_federal', 'crf_fgts', 'certidao_tjms'], ['status_consulta' => 'timeout']),
    ]);
    $dossie = app(DossieCaso::class);
    $dados = $dossie->montar($caso);
    $paginas = reguaDossie($dossie->pdf($dados), DossieCaso::MAX_ANEXOS);
    $paginaDaProva = collect($dados['arquivos'])->firstWhere('id', $rural->id.':sigef_parcelas')['inicio'];

    expect([...$dados['respostas'], ...$dados['demaisRespostas']])->toHaveCount(8)
        ->and(count($dados['lacunas']))->toBeGreaterThanOrEqual(4)
        ->and($paginas)->toHaveCount(44)
        ->and($paginas[0])->toContain('Lacunas e Anexos Pág. 4', 'Comprovantes Pág. 5 a 44')
        ->and($paginas[3])->toContain('Outras Respostas do Caso', 'Imóvel Rural, 1 Imóvel Rural', 'Anexos')
        ->and($paginas[3])->toMatch('/Imóvel Rural, 1 Imóvel Rural.*Pág\. ?'.$paginaDaProva.'\b/u')
        ->and($paginas[$paginaDaProva - 1])->toContain('Prova da parcela rural do caso')
        ->and($paginas[43])->toContain('Comprovante fictício da consulta');
});
