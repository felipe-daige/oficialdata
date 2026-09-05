<?php

use App\Models\Investigacao;
use App\Services\Investigacao\DossiePacote;
use Illuminate\Support\Facades\Storage;

/**
 * O pacote é a cadeia de custódia — e o que se testa aqui é a promessa impressa no LEIA-ME:
 * `sha256sum -c SHA256SUMS` fecha, e anexo que sumiu do disco não desaparece em silêncio.
 */
function dadosDePacote(array $anexos): array
{
    return [
        'investigacao' => new Investigacao(['id' => 7, 'nome' => 'Caso Teste', 'alvo_documento' => '01073199185']),
        'emitidoEm' => '27/08/2026 21:00',
        'hashDoc' => 'ABC123',
        'anexos' => $anexos,
    ];
}

function anexoDeTeste(string $numero, string $path, bool $existe): array
{
    return [
        'numero' => $numero,
        'titulo' => 'Comprovante — Fonte X',
        'origem' => 'Consulta L1-R1',
        'documento' => 'FULANO',
        'ficha' => 1,
        'arquivo' => basename($path),
        'path' => $path,
        'existe' => $existe,
        'bytes' => $existe ? 9 : 0,
        'sha256' => $existe ? hash('sha256', 'conteudo!') : null,
    ];
}

function abrirPacote(string $zip): ZipArchive
{
    $arquivo = new ZipArchive;
    expect($arquivo->open($zip))->toBeTrue();

    return $arquivo;
}

it('empacota o PDF, os anexos e o manifesto, com os hashes fechando', function () {
    Storage::fake('local');
    Storage::disk('local')->put('comprovantes/1/prova.pdf', 'conteudo!');

    $zip = app(DossiePacote::class)->gerar(
        dadosDePacote([anexoDeTeste('A-01', 'comprovantes/1/prova.pdf', true)]),
        'PDF-BYTES',
        storage_path('app/pacote-teste.zip'),
    );

    $arquivo = abrirPacote($zip);
    $nomes = collect(range(0, $arquivo->numFiles - 1))->map(fn ($i) => $arquivo->getNameIndex($i));

    expect($nomes)->toContain('manifesto.json', 'SHA256SUMS', 'LEIA-ME.txt')
        ->and($nomes->first(fn ($n) => str_starts_with($n, 'anexos/A-01')))->not->toBeNull();

    $manifesto = json_decode((string) $arquivo->getFromName('manifesto.json'), true);

    expect($manifesto['dossie']['sha256'])->toBe(hash('sha256', 'PDF-BYTES'))
        ->and($manifesto['anexos'])->toHaveCount(1)
        ->and($manifesto['ausentes'])->toBeEmpty()
        ->and($manifesto['anexos'][0]['sha256'])->toBe(hash('sha256', 'conteudo!'));

    // A promessa do LEIA-ME: cada linha do SHA256SUMS bate com o arquivo que está no pacote.
    foreach (explode("\n", trim((string) $arquivo->getFromName('SHA256SUMS'))) as $linha) {
        [$hash, $nome] = preg_split('/\s+/', $linha, 2);

        expect(hash('sha256', (string) $arquivo->getFromName(trim($nome))))->toBe($hash);
    }

    $arquivo->close();
    @unlink($zip);
});

// 🔴 Tirar o ausente do manifesto faria a numeração do Caderno C pular sem explicação — e "o anexo
// A-02 não existe mais" é informação, não sujeira.
it('mantém no manifesto o anexo que sumiu do disco, com o motivo', function () {
    Storage::fake('local');
    Storage::disk('local')->put('comprovantes/1/prova.pdf', 'conteudo!');

    $zip = app(DossiePacote::class)->gerar(
        dadosDePacote([
            anexoDeTeste('A-01', 'comprovantes/1/prova.pdf', true),
            anexoDeTeste('A-02', 'comprovantes/1/sumiu.pdf', false),
        ]),
        'PDF-BYTES',
        storage_path('app/pacote-teste-ausente.zip'),
    );

    $arquivo = abrirPacote($zip);
    $manifesto = json_decode((string) $arquivo->getFromName('manifesto.json'), true);

    expect($manifesto['anexos'])->toHaveCount(1)
        ->and($manifesto['ausentes'])->toHaveCount(1)
        ->and($manifesto['ausentes'][0]['numero'])->toBe('A-02')
        ->and($manifesto['ausentes'][0]['motivo'])->toContain('não está mais no acervo')
        ->and($arquivo->getFromName('anexos/A-02-sumiu.pdf'))->toBeFalse();

    $arquivo->close();
    @unlink($zip);
});

// Anexo que o payload diz existir mas o disco não tem: a checagem é do DISCO, não da flag.
it('não confia na flag do payload quando o disco discorda', function () {
    Storage::fake('local');

    $zip = app(DossiePacote::class)->gerar(
        dadosDePacote([anexoDeTeste('A-01', 'comprovantes/1/fantasma.pdf', true)]),
        'PDF-BYTES',
        storage_path('app/pacote-teste-fantasma.zip'),
    );

    $arquivo = abrirPacote($zip);
    $manifesto = json_decode((string) $arquivo->getFromName('manifesto.json'), true);

    expect($manifesto['anexos'])->toBeEmpty()
        ->and($manifesto['ausentes'])->toHaveCount(1);

    $arquivo->close();
    @unlink($zip);
});
