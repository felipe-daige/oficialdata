<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\Cartorio\MatriculaCopiaLeitura;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
});

function resultadoCopiaMatricula(string $fonte = 'registradores_matricula', array $extra = []): array
{
    $owner = User::factory()->create();
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $slug = $fonte === 'registradores_certidao' ? 'certidao-inteiro-teor' : 'visualizacao-matricula';
    $token = app(TokenApiService::class)->emitir($conta->refresh(), $owner, 'Leitura', ['consultas:'.$slug])['texto'];
    $lote = ConsultaLote::create(['user_id' => $owner->id, 'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'fontes_selecionadas' => [$fonte],
        'origem' => ConsultaLote::ORIGEM_API, 'tab_id' => 'copia-'.uniqid()]);
    $path = "comprovantes/{$owner->id}/matricula.pdf";
    Storage::disk('local')->put($path, file_get_contents(base_path('tests/Fixtures/ridigital/matricula-camadas.pdf')));
    $resultado = ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [$fonte => $extra + ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $path]]]);

    return [$owner, $token, $lote, $resultado, $path];
}

function coresCopiaMatricula(string $path): array
{
    $p = new Process(['pdftoppm', '-f', '1', '-singlefile', '-scale-to', '400', '-png', $path]);
    $p->mustRun();
    $img = imagecreatefromstring($p->getOutput());
    $laranja = $azul = 0;
    for ($x = 0; $x < imagesx($img); $x++) {
        for ($y = 0; $y < imagesy($img); $y++) {
            $c = imagecolorsforindex($img, imagecolorat($img, $x, $y));
            $laranja += (int) ($c['red'] > $c['green'] + 15 && $c['green'] > $c['blue'] + 15);
            $azul += (int) ($c['blue'] > 120 && $c['red'] < 80);
        }
    }
    imagedestroy($img);

    return [$laranja, $azul];
}

it('remove as duas camadas em todas as páginas e preserva texto, ONR, rodapé e outra imagem de igual dimensão', function () {
    $original = base_path('tests/Fixtures/ridigital/matricula-camadas.pdf');
    $hash = hash_file('sha256', $original);
    $copia = app(MatriculaCopiaLeitura::class)->gerar($original);
    expect($copia)->not->toBeNull();
    try {
        $antes = new Process(['pdftotext', '-layout', $original, '-']);
        $depois = new Process(['pdftotext', '-layout', $copia, '-']);
        $antes->mustRun();
        $depois->mustRun();
        // Cairo reposiciona glifos e o pdftotext pode inserir espaços entre eles.
        expect(preg_replace('/\s+/', '', $depois->getOutput()))
            ->toBe(preg_replace('/\s+/', '', $antes->getOutput()))
            ->toContain('ONR', 'SOLICITADOPOR', '16/10/2026');
        $info = new Process(['pdfinfo', $copia]);
        $info->mustRun();
        expect($info->getOutput())->toMatch('/Pages:\s+2\b/');
        [$laranjaAntes, $azulAntes] = coresCopiaMatricula($original);
        [$laranjaDepois, $azulDepois] = coresCopiaMatricula($copia);
        expect($laranjaAntes)->toBeGreaterThan(20)
            ->and($laranjaDepois)->toBe(0)
            ->and($azulDepois)->toBeGreaterThan(20)
            ->and(abs($azulAntes - $azulDepois))->toBeLessThan(10)
            ->and(hash_file('sha256', $original))->toBe($hash)
            ->and(fileperms($copia) & 0777)->toBe(0600);
        // Duas imagens da tarja por página deixam de ser desenhadas; a imagem azul permanece.
        $imagens = new Process(['pdfimages', '-list', $copia]);
        $imagens->mustRun();
        expect(preg_match_all('/^\s+\d+\s+\d+\s+image\s/m', $imagens->getOutput()))->toBe(2);
    } finally {
        unlink($copia);
    }
});

it('recusa formato desconhecido e PDF assinado sem apagar o original ou deixar temporários', function () {
    $path = Storage::disk('local')->path('sem-tarja.pdf');
    $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>Registro sem a tarja conhecida</p>')->output();
    file_put_contents($path, $pdf);
    $temporarios = glob(sys_get_temp_dir().'/matricula-leitura-*');
    expect(app(MatriculaCopiaLeitura::class)->gerar($path))->toBeNull()
        ->and(file_get_contents($path))->toBe($pdf)
        ->and(glob(sys_get_temp_dir().'/matricula-leitura-*'))->toBe($temporarios);
    file_put_contents($path, $pdf."\n/ByteRange [0 10 20 30]");
    expect(app(MatriculaCopiaLeitura::class)->gerar($path))->toBeNull();
});

/** Bytes de uma entrega em arquivo temporário (`deleteFileAfterSend` só apaga quando envia). */
function bytesDaEntregaCopia($resposta): string
{
    $tmp = $resposta->baseResponse->getFile()->getPathname();
    try {
        return (string) file_get_contents($tmp);
    } finally {
        @unlink($tmp);
    }
}

it('na interface toda entrega sai sem o requerente, e a opção explícita tira também a tarja, sem alterar o acervo', function () {
    // Desde 30/11/2026 (PR #65) o PDF de cartório nunca sai com o requerente: o padrão deixou de
    // ser o original e virou a cópia `copia-sem-requerente`; a tarja é opção sobre ela.
    [$owner, , , $resultado, $path] = resultadoCopiaMatricula();
    $original = Storage::disk('local')->get($path);
    $url = route('app.consulta.comprovante', [$resultado, 'registradores_matricula']);
    $padrao = bytesDaEntregaCopia($this->actingAs($owner)->get($url)->assertOk()
        ->assertHeader('X-Documento-Versao', 'copia-sem-requerente'));
    bytesDaEntregaCopia($this->get($url.'?remover_tarja_consulta=0')->assertOk()
        ->assertHeader('X-Documento-Versao', 'copia-sem-requerente'));
    $semTarja = bytesDaEntregaCopia($this->get($url.'?remover_tarja_consulta=1')->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Documento-Versao', 'copia-sem-requerente'));
    expect($semTarja)->not->toBe($original)
        ->and($semTarja)->not->toBe($padrao)
        ->and(Storage::disk('local')->get($path))->toBe($original)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(1);
    $this->actingAs(User::factory()->create())->get($url.'?remover_tarja_consulta=1')->assertNotFound();
    Http::assertNothingSent();
});

it('a API aceita true no download e preserva autenticação, isolamento, original e dinheiro', function () {
    [$owner, $token, $lote, , $path] = resultadoCopiaMatricula();
    $original = Storage::disk('local')->get($path);
    $transacoes = DB::table('credit_transactions')->count();
    $url = "/v1/consultas/{$lote->id}/documento";
    bytesDaEntregaCopia($this->withHeader('Authorization', 'Bearer '.$token)->get($url)->assertOk()
        ->assertHeader('X-Documento-Versao', 'copia-sem-requerente'));
    bytesDaEntregaCopia($this->get($url.'?remover_tarja_consulta=true')->assertOk()
        ->assertHeader('X-Documento-Versao', 'copia-sem-requerente'));
    expect(Storage::disk('local')->get($path))->toBe($original)
        ->and(DB::table('credit_transactions')->count())->toBe($transacoes);
    $this->getJson($url.'?remover_tarja_consulta=banana')->assertStatus(422);
    Auth::forgetGuards();
    $outro = User::factory()->create();
    $conta = app(AccountService::class)->ensureForOwner($outro)->account;
    liberarApiTeste($outro);
    $outroToken = app(TokenApiService::class)->emitir($conta->refresh(), $outro, 'Outro', ['consultas:visualizacao-matricula'])['texto'];
    $this->withHeader('Authorization', 'Bearer '.$outroToken)->getJson($url.'?remover_tarja_consulta=1')->assertNotFound();
    Http::assertNothingSent();
});

it('não trata certidão de inteiro teor nem permite usar a opção para buscar documento na origem', function () {
    [$owner, $token, $lote, $resultado, $path] = resultadoCopiaMatricula('registradores_certidao');
    $mock = $this->mock(MatriculaCopiaLeitura::class);
    $mock->shouldNotReceive('gerar');
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson("/v1/consultas/{$lote->id}/documento?remover_tarja_consulta=1")->assertStatus(422);
    Auth::forgetGuards();
    $this->actingAs($owner)->get(route('app.consulta.comprovante', [$resultado, 'registradores_certidao']).'?remover_tarja_consulta=1')->assertStatus(422);
    [$owner, $token, $lote, $resultado, $path] = resultadoCopiaMatricula('registradores_matricula', ['comprovante' => 'https://origem.example/matricula.pdf']);
    Storage::disk('local')->delete($path);
    Auth::forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.$token)->getJson("/v1/consultas/{$lote->id}/documento?remover_tarja_consulta=1")->assertStatus(422);
    Auth::forgetGuards();
    $this->actingAs($owner)->get(route('app.consulta.comprovante', [$resultado, 'registradores_matricula']).'?remover_tarja_consulta=1')->assertStatus(422);
    Http::assertNothingSent();
});

it('a API responde erro claro para tarja desconhecida e a entrega sem requerente continua disponível', function () {
    [, $token, $lote, , $path] = resultadoCopiaMatricula();
    Storage::disk('local')->put($path, \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>Modelo desconhecido</p>')->output());
    $url = "/v1/consultas/{$lote->id}/documento";
    $this->withHeader('Authorization', 'Bearer '.$token)->getJson($url.'?remover_tarja_consulta=1')
        ->assertStatus(422)->assertJsonPath('code_message', MatriculaCopiaLeitura::ERRO);
    bytesDaEntregaCopia($this->get($url)->assertOk()->assertHeader('X-Documento-Versao', 'copia-sem-requerente'));
});

it('só oferece a opção na interface para o PDF local de visualização e a documenta no OpenAPI', function () {
    $render = fn ($fonte) => view('autenticado.consulta.partials._comprovante-acoes', [
        'comprovantes' => [['titulo' => 'Documento', 'comprovante_url' => '/app/consulta/resultado/1/comprovante/'.$fonte]],
    ])->render();
    expect($render('registradores_matricula'))->toContain('data-matricula-copia-leitura', '?remover_tarja_consulta=1')
        ->and($render('registradores_certidao'))->not->toContain('data-matricula-copia-leitura');
    $doc = app(\App\Services\Api\GeradorOpenApi::class)->documento();
    $download = $doc['paths']['/v1/consultas/{protocolo}/documento']['get'];
    expect(collect($download['parameters'])->firstWhere('name', 'remover_tarja_consulta')['schema'])
        ->toBe(['type' => 'boolean', 'default' => false])
        ->and($download['responses'])->toHaveKey('422');
});

// Separado do teste acima de propósito: aquele gera PDF de verdade e depende do PyMuPDF, que o runner
// do CI não tem. Este prova só o contrato do erro, com o serviço recusando.
it('recusa da cópia sai no envelope da API, nunca no erro padrão do framework', function () {
    [, $token, $lote] = resultadoCopiaMatricula();
    $this->mock(MatriculaCopiaLeitura::class)->shouldReceive('gerar')->once()->andReturnNull();

    $r = $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson("/v1/consultas/{$lote->id}/documento?remover_tarja_consulta=1")
        ->assertStatus(422)->assertJsonPath('code_message', MatriculaCopiaLeitura::ERRO);

    expect($r->json())->not->toHaveKey('exception')->not->toHaveKey('trace');
});
