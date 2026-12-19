<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Investigacao\GrafoService;
use App\Support\Bem;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config(['mapas.ativo' => false, 'rfb.enriquecimento_max' => 0]);
    $this->usuario = User::factory()->create();
    $this->grafo = app(GrafoService::class);
});

function salvarContatoQuadro(User $usuario, string $doc, array $dados): void
{
    $alvo = Participante::firstOrCreate(['user_id' => $usuario->id, 'documento' => $doc], [
        'cliente_id' => donoTeste($usuario->id), 'razao_social' => 'TESTE',
    ]);
    $lote = ConsultaLote::create(['user_id' => $usuario->id, 'status' => 'concluido', 'total_participantes' => 1]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $alvo->id,
        'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
        'resultado_dados' => $dados,
    ]);
}

it('projeta no quadro só os contatos Quod do documento da conta, com data da fonte', function (string $doc) {
    salvarContatoQuadro($this->usuario, $doc, ['cadastro_quod' => ['status' => 'Positiva', 'registros' => [
        ['tipo' => 'Telefone', 'contato' => '(11) 98765-4321', 'visto_em' => '03/12/2026'],
        ['tipo' => 'Telefone', 'contato' => '5511987654321', 'visto_em' => '10/08/2024'],
        ['tipo' => 'Endereço', 'contato' => 'Rua das Flores, 100 - Centro - Campinas/SP - CEP 13000-000', 'visto_em' => '31/02/2026'],
        ['tipo' => 'Telefone', 'contato' => '123'],
        ['tipo' => 'Endereço', 'contato' => []],
    ]]]);
    salvarContatoQuadro(User::factory()->create(), $doc, ['cadastro_quod' => ['status' => 'Positiva', 'registros' => [
        ['tipo' => 'Telefone', 'contato' => '(11) 90000-0002'],
    ]]]);
    $rede = $this->grafo->derivarLocal($this->usuario->id, $doc, 0);
    $linhas = collect($rede['arestas'])->where('fonte', 'cadastro_quod');
    $tel = $linhas->firstWhere('vinculo', 'telefone_investigativo');
    expect($linhas)->toHaveCount(2)
        ->and(collect($rede['nos'])->firstWhere('id', $tel['para'])['meta']['quod'])->toBe('Visto em 03/12/2026')
        ->and($tel['visto_em'])->toBe('03/12/2026')
        ->and($tel['confianca'])->toBe(Bem::CONFIANCA_INDICIO)
        ->and($tel['de'])->toBe($this->grafo->idPessoa($doc))
        ->and($linhas->firstWhere('vinculo', 'endereco_investigativo')['visto_em'])->toBeNull();
    Http::assertNothingSent();
})->with(['52998224725', '03007331000141']);

it('preserva a origem dupla e as datas por pessoa quando duas pessoas usam o mesmo número', function () {
    $doc = '52998224725';
    $parente = '11144477735';
    salvarContatoQuadro($this->usuario, $doc, ['investigativa_cpf' => [
        'status' => 'Positiva', 'telefones' => [['numero' => '11987654321', 'operadora' => 'TESTE']],
        'parentes' => [['nome' => 'OUTRO TESTE', 'cpf' => $parente, 'parentesco' => 'IRMAO']],
    ]]);
    foreach ([$doc => '01/10/2025', $parente => '02/12/2026'] as $cpf => $data) {
        salvarContatoQuadro($this->usuario, (string) $cpf, ['cadastro_quod' => ['status' => 'Positiva', 'registros' => [
            ['tipo' => 'Telefone', 'contato' => '(11) 98765-4321', 'visto_em' => $data],
        ]]]);
    }
    $rede = $this->grafo->derivarLocal($this->usuario->id, $doc, 0);
    $nos = collect($rede['nos'])->where('tipo_informacao', 'telefone');
    $linhas = collect($rede['arestas'])->where('para', $nos->sole()['id'])->keyBy('de');
    expect($linhas)->toHaveCount(2)
        ->and($linhas['pf_'.$doc]['fontes'])->toBe(['investigativa_cpf', 'cadastro_quod'])
        ->and($linhas['pf_'.$doc]['visto_em'])->toBe('01/10/2025')
        ->and($linhas['pf_'.$parente]['visto_em'])->toBe('02/12/2026')
        ->and($nos->sole()['meta']['quod'])->toBe('Ver vínculos')
        ->and($nos->sole()['meta']['operadora'])->toBe('TESTE');
});

it('mantém unidades diferentes e não resgata contatos substituídos por nada consta', function () {
    $doc = '52998224725';
    $registros = array_map(fn ($unidade) => ['tipo' => 'Endereço', 'contato' => "Rua das Flores, 100 - {$unidade} - Centro - Campinas/SP - CEP 13000-000"], ['AP 31', 'SALA 8']);
    salvarContatoQuadro($this->usuario, $doc, ['cadastro_quod' => ['status' => 'Positiva', 'registros' => $registros]]);
    expect(collect($this->grafo->derivarLocal($this->usuario->id, $doc)['nos'])->where('tipo_informacao', 'localizacao'))->toHaveCount(2);
    salvarContatoQuadro($this->usuario, $doc, ['cadastro_quod' => ['status' => 'Negativa', 'nada_consta' => true, 'registros' => $registros]]);
    expect(collect(app(GrafoService::class)->derivarLocal($this->usuario->id, $doc)['nos'])->where('tipo_informacao', 'localizacao'))->toBeEmpty();
});

it('mostra a data de cada telefone na pasta e não atribui uma data à pasta inteira', function () {
    $doc = '52998224725';
    $registros = array_map(fn ($n) => [
        'tipo' => 'Telefone', 'contato' => '1199999000'.$n, 'visto_em' => '0'.$n.'/10/2026',
    ], range(1, 4));
    salvarContatoQuadro($this->usuario, $doc, ['cadastro_quod' => ['status' => 'Positiva', 'registros' => $registros]]);
    $rede = $this->grafo->derivarLocal($this->usuario->id, $doc);
    $agrupado = $this->grafo->agruparFolhas($rede, [], []);
    $grupo = collect($agrupado['nos'])->firstWhere('estado', 'grupo');
    expect($grupo['grupo']['itens'])->toHaveCount(4)
        ->and($grupo['grupo']['itens'][0]['sub'])->toBe('Quod · Visto em 04/10/2026')
        ->and(collect($agrupado['arestas'])->firstWhere('para', $grupo['id']))->not->toHaveKey('visto_em');
});

it('reúne a mesma unidade das duas fontes sem criar vínculo entre pessoas por CEP', function () {
    $doc = '52998224725';
    $quod = ['status' => 'Positiva', 'registros' => [['tipo' => 'Endereço', 'contato' => 'CEP 13000-000']]];
    salvarContatoQuadro($this->usuario, '11144477735', ['cadastro_quod' => $quod]);
    $quod['registros'][] = ['tipo' => 'Endereço', 'contato' => 'Rua das Flores, 100 - AP 31 - Centro - Campinas/SP - CEP 13000-000'];
    salvarContatoQuadro($this->usuario, $doc, ['cadastro_quod' => $quod, 'investigativa_cpf' => [
        'status' => 'Positiva', 'enderecos' => ['R DAS FLORES, 100 - AP 31 - CENTRO, CAMPINAS-SP 13000000'],
        'parentes' => [['nome' => 'OUTRO TESTE', 'cpf' => '11144477735', 'parentesco' => 'IRMAO']],
    ]]);
    $rede = $this->grafo->derivarLocal($this->usuario->id, $doc);
    $linhas = collect($rede['arestas'])->where('vinculo', 'endereco_investigativo');
    expect(collect($rede['nos'])->where('tipo_informacao', 'localizacao'))->toHaveCount(3)
        ->and($linhas)->toHaveCount(3)
        ->and($linhas->where('fonte_rotulo', 'Fonte privada + Quod'))->toHaveCount(1);
});
