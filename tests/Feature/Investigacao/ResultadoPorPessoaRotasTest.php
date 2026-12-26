<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Investigacao\LoteEstudio;
use App\Services\Investigacao\ResultadoPorPessoa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

const LOTE_ESTUDIO = '/app/investigacao/estudio/consultas/lote/';

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    $this->titular = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->titular);
});

function rotasResultadoQuod(string $telefone): array
{
    return ['cadastro_quod' => ['registros' => [['tipo' => 'Telefone', 'contato' => $telefone]]]];
}

/** Lote concluído, um resultado por linha, na ordem dada. */
function rotasResultadoLote(int $u, array $linhas, ?int $total = null): ConsultaLote
{
    $lote = ConsultaLote::create(['user_id' => $u, 'status' => 'concluido', 'total_participantes' => $total ?? count($linhas),
        'fontes_selecionadas' => ['cadastro_quod']]);
    foreach ($linhas as $linha) {
        ConsultaResultado::forceCreate($linha + ['consulta_lote_id' => $lote->id, 'status' => 'sucesso', 'consultado_em' => now()]);
    }

    return $lote;
}

function rotasResultadoDuasPessoas(int $u): array
{
    $a = DB::table('pessoas')->insertGetId(['user_id' => $u, 'documento' => '11144477735', 'nome' => 'Ana Exemplo']);
    $b = DB::table('pessoas')->insertGetId(['user_id' => $u, 'documento' => '52998224725', 'nome' => 'Bruno Exemplo']);
    $lote = rotasResultadoLote($u, [
        ['pessoa_id' => $a, 'resultado_dados' => rotasResultadoQuod('11911112222')],
        ['pessoa_id' => $b, 'resultado_dados' => rotasResultadoQuod('11933334444')],
    ]);

    return [$lote, 'p:'.$a, 'p:'.$b];
}

it('devolve o resultado por pessoa sem cache', function () {
    [$lote] = rotasResultadoDuasPessoas($this->titular->id);

    $resp = $this->getJson(LOTE_ESTUDIO.$lote->id.'/resultado')->assertOk()->assertJsonCount(2, 'pessoas')
        ->assertJsonPath('lote.id', $lote->id);

    expect($resp->headers->get('Cache-Control'))->toContain('private', 'no-store');
});

it('detalhe por pessoa não mistura as pessoas', function () {
    [$lote, $a, $b] = rotasResultadoDuasPessoas($this->titular->id);

    foreach ([[$a, '1111', '3333'], [$b, '3333', '1111']] as [$chave, $dentro, $fora]) {
        $resp = $this->getJson(LOTE_ESTUDIO.$lote->id.'/pessoa/'.$chave)->assertOk()
            ->assertJsonCount(1, 'contatos')->assertJsonPath('resumo.telefones', 1);
        expect($resp->json('contatos.0.valor'))->toContain($dentro)->not->toContain($fora)
            ->and($resp->headers->get('Cache-Control'))->toContain('private', 'no-store');
    }
});

it('o recorte com várias linhas da mesma pessoa é lido como individual', function () {
    $u = $this->titular->id;
    $lote = rotasResultadoLote($u, [
        ['alvo_documento' => '11144477735', 'resultado_dados' => rotasResultadoQuod('11911112222')],
        ['alvo_documento' => '11144477735', 'resultado_dados' => ['credito_score_pf' => ['score' => 700]]],
        ['alvo_documento' => '52998224725', 'resultado_dados' => rotasResultadoQuod('11933334444')],
    ]);
    $leitura = app(LoteEstudio::class);
    $pessoa = app(ResultadoPorPessoa::class)->agrupar($lote)['d:11144477735'];

    expect($pessoa)->toHaveCount(2)
        ->and($leitura->ler($lote, $pessoa)['credito']['score'])->not->toBeNull()
        ->and($leitura->ler($lote)['credito']['score'] ?? null)->toBeNull();
});

it('sem recorte o detalhe do lote segue igual', function () {
    $lote = rotasResultadoLote($this->titular->id, [
        ['alvo_documento' => '11144477735', 'resultado_dados' => rotasResultadoQuod('11911112222')],
    ]);
    $chave = 'd:11144477735';

    $inteiro = $this->getJson(LOTE_ESTUDIO.$lote->id)->assertOk()->assertJsonPath('resumo.telefones', 1)->json();
    $pessoa = $this->getJson(LOTE_ESTUDIO.$lote->id.'/pessoa/'.$chave)->assertOk()->json();

    expect($pessoa)->toEqual($inteiro);
});

it('chave que não está no lote é 404', function () {
    [$lote] = rotasResultadoDuasPessoas($this->titular->id);

    foreach (['p:999999', 'd:00000000000', 'x:1'] as $chave) {
        $this->getJson(LOTE_ESTUDIO.$lote->id.'/pessoa/'.$chave)->assertNotFound();
    }
});

it('lote de outra conta é 404', function () {
    [$lote, $a] = rotasResultadoDuasPessoas($this->titular->id);
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    $this->getJson(LOTE_ESTUDIO.$lote->id.'/resultado')->assertNotFound();
    $this->getJson(LOTE_ESTUDIO.$lote->id.'/pessoa/'.$a)->assertNotFound();
});

it('não admin é 403', function () {
    [$lote, $a] = rotasResultadoDuasPessoas($this->titular->id);
    $this->actingAs(User::factory()->create());

    $this->getJson(LOTE_ESTUDIO.$lote->id.'/resultado')->assertForbidden();
    $this->getJson(LOTE_ESTUDIO.$lote->id.'/pessoa/'.$a)->assertForbidden();
});

it('numa reconsulta da mesma pessoa vence a resposta concluída e cada fonte entra uma vez', function () {
    $tjsp = 'tjsp_esaj_primeiro_grau';
    $tjmg = 'tjmg_eproc_primeiro_grau';
    $lote = rotasResultadoLote($this->titular->id, [
        ['alvo_documento' => '11144477735', 'consultado_em' => now()->subDay(), 'resultado_dados' => [
            '_fontes_meta' => [$tjsp => ['status' => 'ERRO'], $tjmg => ['status' => 'SUCESSO']],
            '_fontes_erro' => [$tjsp => ['status' => 'fatal', 'codigo' => 601, 'mensagem' => 'Fora do ar']],
            $tjmg => ['status_consulta' => 'Negativa', 'total_registros' => 0, 'registros' => []],
        ] + rotasResultadoQuod('11911112222')],
        ['alvo_documento' => '11144477735', 'resultado_dados' => [
            '_fontes_meta' => [$tjsp => ['status' => 'SUCESSO']],
            $tjsp => ['status_consulta' => 'Positiva', 'total_registros' => 1,
                'registros' => [['processo' => '0000001-45.2025.8.26.0100', 'classe' => 'Procedimento Comum Cível']]],
        ] + rotasResultadoQuod('11911112222')],
    ]);
    $lote->update(['fontes_selecionadas' => [$tjsp, $tjmg, 'cadastro_quod']]);

    $resp = $this->getJson(LOTE_ESTUDIO.$lote->id.'/pessoa/d:11144477735')->assertOk()
        ->assertJsonPath('resumo.falhas', [])->assertJsonPath('resumo.inconclusivos', [])
        ->assertJsonPath('resumo.previstas', 2)->assertJsonPath('resumo.feitas', 2)
        ->assertJsonPath('resumo.processos', 1)->assertJsonCount(1, 'processos')->assertJsonCount(1, 'contatos');

    expect($resp->json('resumo.consultado_em'))->toStartWith(now()->toDateString());
});

it('limita os comprovantes às linhas da pessoa escolhida e recusa chaves de fora', function () {
    [$lote, $a, $b] = rotasResultadoDuasPessoas($this->titular->id);
    $url = '/app/consulta/lote/'.$lote->id.'/baixar?pessoa=';
    $this->get($url.'p:999999')->assertNotFound();
    $ids = app(ResultadoPorPessoa::class)->agrupar($lote)[$a]->modelKeys();
    $documentos = \App\Support\Pdf\Resultado::documentos($lote, $ids);
    expect(array_merge(...array_column($documentos, 'ids')))->toBe([$lote->resultados()->first()->id]);
    $this->get($url.urlencode($a))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->get($url.urlencode($b))->assertNotFound();
});
