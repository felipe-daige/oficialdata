<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Perfis\PerfilExecutivoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('cliente sem participantes mostra botao desabilitado e lista vazia no acesso direto', function () {
    $this->actingAs($this->user)->get('/app/cliente/'.$this->cliente->id)
        ->assertOk()->assertSee('Participantes (0)')->assertSee('disabled aria-disabled="true"', false)
        ->assertDontSee('href="'.route('app.participantes', ['cliente' => $this->cliente->id]).'"', false);
    // O filtro da lista oferece todo cliente ativo: escolher um sem participantes é estado vazio, não 404.
    $this->get('/app/participantes?cliente='.$this->cliente->id)->assertOk();
    $this->get('/app/cliente/'.$this->cliente->id.'/participantes')
        ->assertOk()->assertSee('Nenhum participante vinculado a este cliente.');
});

test('a contagem do botao segue o recorte da lista — a propria empresa nao conta', function () {
    // A lista de /app/participantes esconde a empresa do usuário (`excludingEmpresaPropria`); contar
    // esse vínculo fazia o botão dizer "(1)" e abrir uma lista vazia.
    $this->user->forceFill(['cnpj' => '22333444000155'])->save();
    Participante::create(['user_id' => $this->user->id, 'cliente_id' => $this->cliente->id, 'documento' => '22333444000155', 'razao_social' => 'Empresa do próprio usuário']);

    $this->actingAs($this->user)->get('/app/cliente/'.$this->cliente->id)
        ->assertOk()->assertSee('Participantes (0)');
});

test('cliente com participantes mostra quantidade e permite abrir a lista', function () {
    Participante::create(['user_id' => $this->user->id, 'cliente_id' => $this->cliente->id, 'documento' => '22333444000155', 'razao_social' => 'Participante vinculado']);
    $this->actingAs($this->user)->get('/app/cliente/'.$this->cliente->id)
        ->assertOk()->assertSee('Participantes (1)')
        ->assertSee('href="'.route('app.participantes', ['cliente' => $this->cliente->id]).'"', false);
    $this->get('/app/participantes?cliente='.$this->cliente->id)->assertOk()->assertSee('Participante vinculado');
    $this->get('/app/cliente/'.$this->cliente->id.'/participantes')->assertOk()->assertSee('Participante vinculado');
    $outro = User::factory()->create();
    $this->actingAs($outro)->get('/app/participantes?cliente='.$this->cliente->id)->assertNotFound();
    $this->get('/app/cliente/'.$this->cliente->id.'/participantes')->assertNotFound();
});

beforeEach(function () {
    Http::preventStrayRequests();
    $this->user = User::factory()->create();
    $this->cliente = Cliente::create(['user_id' => $this->user->id, 'documento' => '11444777000161', 'tipo_pessoa' => 'PJ', 'razao_social' => 'Horizonte Comércio Ltda.', 'ativo' => true]);
});

function resultadoExecutivo(User $user, Cliente|Participante $alvo, array $dados, string $data): ConsultaResultado
{
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0, 'fontes_selecionadas' => array_keys($dados)]);

    return ConsultaResultado::create(['consulta_lote_id' => $lote->id, $alvo instanceof Cliente ? 'cliente_id' : 'participante_id' => $alvo->id, 'status' => 'sucesso', 'consultado_em' => $data, 'resultado_dados' => $dados]);
}

test('resumo conserva a ultima consulta de cada fonte sem atribuir a data do lote cadastral posterior', function () {
    $antigo = resultadoExecutivo($this->user, $this->cliente, ['cnd_federal' => ['status' => 'Negativa']], '2026-10-01 10:00:00');
    resultadoExecutivo($this->user, $this->cliente, ['razao_social' => 'Horizonte Comércio Ltda.', 'situacao_cadastral' => 'ATIVA'], '2026-10-18 10:00:00');
    $antes = $antigo->resultado_dados;
    $dados = app(PerfilExecutivoService::class)->montar($this->cliente, [], Request::create('/app/cliente/'.$this->cliente->id));

    expect($dados['resumo_fontes']->keyBy('chave')['cnd_federal']['data']->format('Y-m-d'))->toBe('2026-10-01');
    expect($dados['contagens']['todas'])->toBe(2);
    expect($antigo->fresh()->resultado_dados)->toBe($antes);
});

test('historico por fonte conserva repeticoes e pagina sem perder fontes', function () {
    for ($i = 1; $i <= 14; $i++) {
        resultadoExecutivo($this->user, $this->cliente, ['cnd_federal' => ['status' => 'Negativa']], sprintf('2026-10-%02d 10:00:00', $i));
    }
    $dados = app(PerfilExecutivoService::class)->montar($this->cliente, [], Request::create('/app/cliente/'.$this->cliente->id.'?secao=consultas&consultas_page=2'));
    expect($dados['consultas']->total())->toBe(14)->and($dados['consultas']->count())->toBe(2);
    expect($dados['resumo_fontes']->count())->toBe(1);
    expect($dados['consultas']->previousPageUrl())->toContain('secao=consultas');
});

test('leitura por documento inclui espelho da mesma conta e exclui resultados de outra conta', function () {
    $participante = Participante::create(['user_id' => $this->user->id, 'cliente_id' => $this->cliente->id, 'documento' => $this->cliente->documento, 'razao_social' => 'Espelho']);
    resultadoExecutivo($this->user, $participante, ['cnd_federal' => ['status' => 'Negativa']], '2026-10-01 10:00:00');
    $outro = User::factory()->create();
    // Mesmo uma FK inconsistente no resultado não pode atravessar o dono do lote.
    resultadoExecutivo($outro, $this->cliente, ['cndt' => ['status' => 'Positiva']], '2026-10-18 10:00:00');
    $dados = app(PerfilExecutivoService::class)->montar($this->cliente, [], Request::create('/'));
    expect($dados['contagens']['todas'])->toBe(1);
    $this->actingAs($outro)->get('/app/cliente/'.$this->cliente->id.'?secao=consultas')->assertNotFound();
});

test('filtros por fonte situacao e periodo valem sobre o historico inteiro', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-10-18 12:00:00'));
    resultadoExecutivo($this->user, $this->cliente, ['cnd_federal' => ['status' => 'Negativa']], '2026-10-01 10:00:00');
    resultadoExecutivo($this->user, $this->cliente, ['cnd_federal' => ['status' => 'Positiva'], 'crf_fgts' => ['status' => 'Regular']], '2026-10-17 10:00:00');
    $dados = app(PerfilExecutivoService::class)->montar($this->cliente, [], Request::create('/?secao=consultas&busca=receita&situacao=atencao&periodo=7'));
    expect($dados['consultas']->total())->toBe(1)->and($dados['consultas']->first()['nome'])->toBe('Receita Federal');
    expect($dados['contagens']['todas'])->toBe(3);
});

test('prazo de certidao usa data brasileira e nao transforma ausencia de consulta em regularidade', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-10-18 12:00:00'));
    resultadoExecutivo($this->user, $this->cliente, ['crf_fgts' => ['status' => 'Regular', 'data_validade' => '23/10/2026']], '2026-10-18 10:00:00');
    $dados = app(PerfilExecutivoService::class)->montar($this->cliente, [], Request::create('/'));
    expect($dados['resumo_fontes']->first()['label'])->toBe('Vence em 5 dias');
    expect($dados['resumo_fontes']->contains('chave', 'cnd_municipal'))->toBeFalse();
});

test('cliente e participante servem as duas telas e mantem relatorio cadastro e historico navegaveis', function () {
    $participante = Participante::create(['user_id' => $this->user->id, 'cliente_id' => $this->cliente->id, 'documento' => '22333444000155', 'razao_social' => 'Participante de teste']);
    foreach (['/app/cliente/'.$this->cliente->id, '/app/participante/'.$participante->id] as $url) {
        $this->actingAs($this->user)->get($url)->assertOk()->assertSee('Nunca consultado')->assertSee('Ver todas as consultas')->assertDontSee('Nenhuma pendência');
        $this->get($url.'?secao=consultas')->assertOk()->assertSee('Todas as consultas')->assertSee('Nenhuma consulta registrada');
        $this->get($url.'?secao=cadastro')->assertOk()->assertSee('Registro Jurídico e Econômico');
        $this->get($url.'?secao=historico')->assertOk()->assertSee('historico-consultas-perfil');
        $this->get($url.'?secao=consultas', ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html'])->assertOk()->assertSee('Todas as consultas');
    }
});

test('JSON de cliente preserva o contrato do modal', function () {
    $this->actingAs($this->user)->getJson('/app/cliente/'.$this->cliente->id, ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertJsonPath('cliente.id', $this->cliente->id)->assertJsonPath('stats.total_participantes', 0);
});

test('falha sem resposta nao afirma que nao ha pendencias', function () {
    $lote = ConsultaLote::create(['user_id' => $this->user->id, 'status' => 'erro', 'total_participantes' => 1, 'creditos_cobrados' => 0]);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'cliente_id' => $this->cliente->id, 'status' => 'erro', 'consultado_em' => now(), 'resultado_dados' => []]);
    $this->actingAs($this->user)->get('/app/cliente/'.$this->cliente->id)
        ->assertOk()->assertSee('Consultas disponíveis')->assertSee('Falha na consulta')->assertDontSee('Nenhuma pendência');
});

test('certidao emitida sem lote continua acessivel no perfil', function () {
    App\Models\Certidao::create(['user_id' => $this->user->id, 'cliente_id' => $this->cliente->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => $this->cliente->documento, 'tipo' => 'cnd_federal', 'status' => 'Negativa', 'emitida_em' => '2026-10-01', 'arquivo_path' => 'comprovantes/teste.pdf']);
    $dados = app(PerfilExecutivoService::class)->montar($this->cliente, [], Request::create('/'));
    expect($dados['contagens']['todas'])->toBe(1)
        ->and($dados['resumo_fontes']->first()['chave'])->toBe('cnd_federal')
        ->and($dados['resumo_fontes']->first()['comprovante'])->not->toBeNull();
});

test('resumo nao funde certidoes estaduais de origens diferentes', function () {
    resultadoExecutivo($this->user, $this->cliente, ['cnd_estadual' => ['status' => 'Negativa', 'uf' => 'AC']], '2026-10-17 10:00:00');
    resultadoExecutivo($this->user, $this->cliente, ['cnd_estadual' => ['status' => 'Negativa', 'uf' => 'AL']], '2026-10-18 10:00:00');
    $dados = app(PerfilExecutivoService::class)->montar($this->cliente, [], Request::create('/'));
    expect($dados['resumo_fontes']->count())->toBe(2)
        ->and($dados['resumo_fontes']->pluck('nome')->unique()->count())->toBe(2);
});

test('cadastro salvo usado como contexto de uma CND nao vira nova execucao', function () {
    $resultado = resultadoExecutivo($this->user, $this->cliente, ['razao_social' => 'Horizonte', 'situacao_cadastral' => 'ATIVA', 'cnd_estadual' => ['status' => 'Negativa']], '2026-10-18 10:00:00');
    $resultado->lote->update(['fontes_selecionadas' => ['cnd_estadual']]);
    $dados = app(PerfilExecutivoService::class)->montar($this->cliente, [], Request::create('/'));
    expect($dados['contagens']['todas'])->toBe(1)->and($dados['consultas']->first()['chave'])->toBe('cnd_estadual');
});

test('data de exibicao usa Sao Paulo sem mudar o instante persistido em UTC', function () {
    $resultado = resultadoExecutivo($this->user, $this->cliente, ['cnd_federal' => ['status' => 'Negativa']], '2026-10-02 01:00:00');
    $dados = app(PerfilExecutivoService::class)->montar($this->cliente, [], Request::create('/'));
    expect($dados['consultas']->first()['data']->format('d/m/Y H:i'))->toBe('01/10/2026 22:00')
        ->and($resultado->fresh()->consultado_em->format('Y-m-d H:i:s'))->toBe('2026-10-02 01:00:00');
});
