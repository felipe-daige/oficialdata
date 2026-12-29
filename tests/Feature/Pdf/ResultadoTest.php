<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\PepCguFonte;
use App\Support\Pdf\Resultado;
use Dompdf\Dompdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    config(['app.url' => 'https://oficialdata.com.br']);
});

function textoResultado(string $bytes, string $modo = '-raw'): array
{
    $texto = (new Process(['pdftotext', $modo, '-', '-']))->setInput($bytes)->mustRun()->getOutput();

    return $modo === '-raw' ? explode("\f", rtrim($texto, "\f")) : [$texto];
}

/** Nada abaixo do topo do rodapé, nada fora das margens, e o rodapé com a numeração global. */
function conferirReguaResultado(string $bytes, array $anexas = []): void
{
    $xml = new DOMDocument;
    $xml->loadXML(textoResultado($bytes, '-bbox')[0], LIBXML_NONET);
    $paginas = $xml->getElementsByTagName('page');
    $fora = [];
    foreach ($paginas as $i => $pagina) {
        if (in_array($i + 1, $anexas, true)) {
            continue;
        }
        $rodape = [];
        foreach ($pagina->getElementsByTagName('word') as $palavra) {
            [$x, $y] = [(float) $palavra->getAttribute('xMin') / .75, (float) $palavra->getAttribute('yMin') / .75];
            [$direita, $base] = [(float) $palavra->getAttribute('xMax') / .75, (float) $palavra->getAttribute('yMax') / .75];
            if ($x < 55.5 || $direita > 738.5 || $y < 32 || $base > 1092) {
                $fora[] = [$i + 1, $palavra->textContent];
            }
            if ($base > 1058) {
                $rodape[] = $palavra->textContent;
            } elseif ($base > 1054) {
                $fora[] = [$i + 1, $palavra->textContent, $base];
            }
        }
        expect(implode(' ', $rodape))->toMatch('/^(Emitido em \d\d\/\d\d\/\d{4} às \d\d:\d\d|Anexo \d+ de \d+ do Resultado Nº OD(-[0-9A-F]{4}){3}) Página '.($i + 1).' de '.$paginas->length.'$/u');
    }
    expect($fora)->toBe([]);
}

function loteResultado(User $user, array $documentos): ConsultaLote
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => count($documentos),
        'creditos_cobrados' => 0, 'tab_id' => 'tab-res-'.uniqid(), 'processado_em' => now(), 'fontes_selecionadas' => ['cndt'],
    ]);
    foreach ($documentos as $documento => $dados) {
        ConsultaResultado::create([
            'consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_SUCESSO, 'alvo_documento' => (string) $documento,
            'resultado_dados' => $dados, 'consultado_em' => now(),
        ]);
    }

    return $lote;
}

function originalDoOrgao(int $userId): string
{
    $dom = new Dompdf;
    $dom->loadHtml('<p>Certidão emitida pelo órgão.</p><p style="page-break-before: always">Segunda folha do órgão.</p>');
    $dom->render();
    Storage::disk('local')->put($caminho = "comprovantes/{$userId}/cnd-federal.pdf", $dom->output());

    return $caminho;
}

/** Oito fontes, uma fora do ar, e o original do órgão na CND Federal. */
function oitoFontes(int $userId, string $nome = 'JULIANA RIBEIRO MATOS'): array
{
    return [
        '_alvo_contexto' => ['documento' => '52998224725', 'nome' => $nome],
        'pgfn_devedores' => ['registros' => [
            ['inscricao' => '12 6 26 004512-07', 'natureza' => 'Não Previdenciária', 'situacao' => 'Em Cobrança', 'inscrita_em' => '2025-03-14', 'valor' => 48217.33],
            ['inscricao' => '12 1 25 011873-40', 'natureza' => 'Previdenciária', 'situacao' => 'Ajuizada', 'inscrita_em' => '2024-09-02', 'valor' => 12904.10],
        ]],
        'protestos' => ['status' => 'Positiva', 'registros' => [
            ['cidade' => 'Campinas', 'cartorio' => '2º Tabelionato', 'uf' => 'SP', 'valor_protestado' => '12.000,00', 'data_protesto' => '2026-10-08'],
        ]],
        'cnd_federal' => ['status' => 'Negativa', 'validade' => '2027-06-20', 'comprovante_arquivo' => originalDoOrgao($userId)],
        'cndt' => ['status' => 'Negativa', 'nada_consta' => true],
        'ceis' => ['nada_consta' => true, 'registros' => []],
        'tjsp_esaj_primeiro_grau' => ['registros' => array_map(static fn (int $i) => [
            'processo' => sprintf('%07d-12.2025.8.26.0100', 1000000 + $i), 'tribunal' => 'TJSP', 'classe' => 'Execução Fiscal',
            'polo' => 'Ré', 'situacao' => 'Ativo', 'distribuicao' => '2026-11-0'.$i,
        ], range(1, 3))],
        'crf_fgts' => ['status' => 'Negativa', 'nada_consta' => true],
        'cnd_estadual' => ['uf' => 'SP'],
        '_fontes_meta' => ['cnd_estadual' => ['status' => 'fatal']],
        '_fontes_erro' => ['cnd_estadual' => ['mensagem' => 'Portal da Sefaz fora do ar.']],
    ];
}

it('agrupa as 8 fontes pelo desfecho e cada linha aponta para a página do comprovante, com o original do órgão em seguida', function () {
    $user = User::factory()->create(['name' => 'Ana Costa']);
    $lote = loteResultado($user, ['52998224725' => oitoFontes($user->id)]);

    $plano = Resultado::plano($lote);
    expect($plano['fila'])->toBeFalse()->and($plano['zip'])->toBeFalse();

    $pdf = app(Resultado::class)->pdf($lote, $plano);
    $paginas = textoResultado($pdf);
    $capa = $paginas[0];

    expect($capa)->toContain('Resultado da Consulta')
        ->toContain('Juliana Ribeiro Matos')->toContain('CPF 529.982.247-25')
        ->toContain('2 fontes encontraram pendência')
        ->toContain('1 fonte encontrou registros, leia o comprovante')
        ->toContain('4 fontes sem nenhum registro')
        ->toContain('1 fonte sem resposta, valor devolvido')
        ->toContain('Pedem Atenção')
        ->not->toContain('Score')->not->toContain('Risco');

    // A página 1 cabe com 8 fontes; a procedência fecha a abertura, antes do primeiro comprovante.
    preg_match_all('/Pág\. (\d+)/u', $capa, $m);
    $inicios = array_values(array_unique(array_map('intval', $m[1])));
    sort($inicios);
    expect($inicios)->toHaveCount(8)->and($inicios[0])->toBe(2)
        ->and($capa)->toContain('Pedida por Ana Costa.')->toContain('8 comprovantes anexados, a partir da página 2.');
    foreach ($inicios as $n => $inicio) {
        expect($paginas[$inicio - 1])->toContain('Comprovante de Consulta')
            ->toContain('Anexo '.($n + 1).' de 8 do Resultado Nº');
    }
    // A CND Federal leva as duas folhas do órgão logo depois do comprovante, intactas.
    $orgao = array_keys(array_filter($paginas, static fn (string $p) => (bool) preg_match('/(emitida pelo|folha do) órgão/u', $p)));
    expect($orgao)->toHaveCount(2)->and($paginas[$orgao[0] - 1])->toContain('Certidão de Débitos Federais');

    conferirReguaResultado($pdf, array_map(static fn (int $i) => $i + 1, $orgao));
    expect(Storage::disk('local')->get("comprovantes/{$user->id}/cnd-federal.pdf"))->toStartWith('%PDF-');
});

it('PEP encontrada entra como registro, nunca como pendência', function () {
    $bloco = app(PepCguFonte::class)->normalizar(['data' => [[
        'resultados' => [['nome' => 'AARAO FICTICIO NETO', 'cpf_mascarado' => '***.982.247-**', 'funcao' => 'VEREADOR', 'search_score' => 100]],
        'competencia' => '2026-10',
    ]]]);
    $lote = loteResultado(User::factory()->create(), ['52998224725' => ['_alvo_contexto' => ['documento' => '52998224725', 'nome' => 'AARAO FICTICIO NETO']] + $bloco]);

    expect(Resultado::documentos($lote)[0]['fontes']['pep_cgu']['estado'])->toBe('Encontrado')
        ->and(preg_replace('/\s+/u', ' ', textoResultado(app(Resultado::class)->pdf($lote))[0]))
        ->toContain('Nenhuma pendência nas fontes consultadas')
        ->not->toContain('Pendência em')
        ->not->toContain('Pedem Atenção');
});

it('lote de 3: abertura com situação, por fonte e lista completa, e os 3 Resultados no mesmo PDF', function () {
    $user = User::factory()->create();
    $lote = loteResultado($user, [
        // Nome de fonte longo na restrição: a tabela Pedem Atenção não pode passar da margem.
        '11222333000181' => ['razao_social' => 'ALFA LTDA', 'cndt' => ['status' => 'Positiva'], 'crf_fgts' => ['nada_consta' => true, 'status' => 'Negativa'],
            'protestos' => ['status' => 'Positiva', 'registros' => [['cidade' => 'Campinas', 'cartorio' => '2º Tabelionato', 'uf' => 'SP', 'valor_protestado' => '12.000,00', 'data_protesto' => '2026-10-08']]]],
        '22333444000172' => ['razao_social' => 'BETA LTDA', 'cndt' => ['nada_consta' => true, 'status' => 'Negativa'], 'crf_fgts' => ['nada_consta' => true, 'status' => 'Negativa']],
        '33444555000163' => ['razao_social' => 'GAMA LTDA', 'cndt' => ['nada_consta' => true, 'status' => 'Negativa'], '_fontes_erro' => ['crf_fgts' => ['mensagem' => 'Fora do ar']]],
    ]);

    $plano = Resultado::plano($lote);
    expect($plano['zip'])->toBeFalse()->and($plano['documentos'])->toHaveCount(3);

    $pdf = app(Resultado::class)->pdf($lote, $plano);
    $paginas = textoResultado($pdf);

    expect($paginas[0])->toContain('Resultado da Consulta em Lote')->toContain('3 Empresas')
        ->toContain('Com Restrição, 33%')->toContain('Não Confirmadas, 33%')->toContain('Sem Restrição, 33%')
        ->toContain('Mais Restrições Primeiro')->toContain('Alfa LTDA')
        ->toContain('Por Fonte');
    $lista = implode("\n", $paginas);
    expect($lista)->toContain('Lista Completa')
        ->and(substr_count($lista, 'Resultado da Consulta'.PHP_EOL))->toBeGreaterThanOrEqual(3)
        ->and(strpos($lista, 'Alfa LTDA'))->toBeLessThan(strpos($lista, 'Gama LTDA'));
    conferirReguaResultado($pdf);
});

it('lote de 11: o PDF do lote e um Resultado por documento, num ZIP', function () {
    $user = User::factory()->create();
    $documentos = [];
    foreach (range(1, 11) as $i) {
        $documentos[sprintf('%08d000191', $i)] = ['razao_social' => "EMPRESA {$i} LTDA", 'cndt' => ['nada_consta' => true, 'status' => 'Negativa']];
    }
    $lote = loteResultado($user, $documentos);

    $plano = Resultado::plano($lote);
    expect($plano['zip'])->toBeTrue()->and($plano['fila'])->toBeTrue();

    $destino = sys_get_temp_dir().'/resultado-'.uniqid().'.zip';
    app(Resultado::class)->zip($lote, $destino, $plano);
    $zip = new ZipArchive;
    $zip->open($destino);
    $nomes = array_map(static fn (int $i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
    $lotePdf = $zip->getFromName('000-lote-'.$lote->id.'.pdf');
    $um = $zip->getFromName($nomes[1]);
    $zip->close();
    @unlink($destino);

    expect($nomes)->toHaveCount(12)->and($nomes[0])->toBe('000-lote-'.$lote->id.'.pdf')
        ->and($nomes[1])->toStartWith('001-empresa-1-ltda-00000001000191');
    expect(textoResultado($lotePdf)[0])->toContain('11 Empresas')
        ->and(implode("\n", textoResultado($lotePdf)))->not->toContain('Comprovante de Consulta');
    expect(textoResultado($um)[0])->toContain('Resultado da Consulta')->toContain('Empresa 1 LTDA');
});

it('lote de 200: a lista completa sai em partes abaixo de 128 MB e a fila divide o ZIP em tarefas', function () {
    $user = User::factory()->create();
    $documentos = [];
    foreach (range(1, 200) as $i) {
        $documentos[sprintf('%08d000191', $i)] = ['razao_social' => "EMPRESA {$i} LTDA", 'cndt' => ['nada_consta' => $i % 7 !== 0, 'status' => $i % 7 ? 'Negativa' : 'Positiva'],
            'crf_fgts' => ['nada_consta' => true, 'status' => 'Negativa'], 'protestos' => ['nada_consta' => true, 'status' => 'Negativa']];
    }
    $lote = loteResultado($user, $documentos);
    $plano = Resultado::plano($lote);
    expect($plano['zip'])->toBeTrue();

    memory_reset_peak_usage();
    $base = memory_get_usage();
    $pdf = app(Resultado::class)->pdf($lote, $plano);
    expect(memory_get_peak_usage() - $base)->toBeLessThan(128 * 1024 * 1024);

    $paginas = textoResultado($pdf);
    expect(implode("\n", $paginas))->toContain('200 Empresas')->toContain('Empresa 200 LTDA');
    conferirReguaResultado($pdf);

    $fatias = Resultado::fatias($plano['documentos']);
    expect(count($fatias))->toBeGreaterThan(1)
        ->and(array_sum(array_map('count', $fatias)))->toBe(200);
    foreach ($fatias as $fatia) {
        expect(array_sum(array_column($fatia, 'partes')))->toBeLessThanOrEqual(Resultado::PARTES_POR_TAREFA);
    }

    Bus::fake();
    Resultado::agendar($lote, $plano);
    Bus::assertChained(array_fill(0, count($fatias) + 1, Illuminate\Queue\CallQueuedClosure::class));
    expect($lote->fresh()->resultado_resumo['relatorio']['status'])->toBe('gerando');
});
