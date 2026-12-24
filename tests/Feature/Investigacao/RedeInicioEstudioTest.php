<?php

use App\Models\AccountMember;
use App\Models\BemEncontrado;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Investigacao\RedeInicioEstudio;
use App\Services\Investigacao\SincronizarAcervo;
use App\Support\Bem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const REDE_INICIO = '/app/investigacao/estudio/rede';

beforeEach(function () {
    Http::preventStrayRequests();
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
});

function alvoRede(User $user, string $doc, string $nome): int
{
    return DB::table('pessoas')->insertGetId([
        'user_id' => $user->id, 'documento' => $doc, 'nome' => $nome, 'created_at' => now(),
    ]);
}

function resultadoRede(User $user, string $doc, array $dados, ?int $participante = null, string $status = 'sucesso'): ConsultaResultado
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'fontes_selecionadas' => array_keys($dados),
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $participante, 'alvo_documento' => $doc,
        'status' => $status, 'resultado_dados' => $dados, 'consultado_em' => now(),
    ]);
}

function bemRede(User $user, ConsultaResultado $resultado, string $tipo, string $id, string $fonte, array $detalhes = []): void
{
    BemEncontrado::create([
        'user_id' => $user->id, 'consulta_lote_id' => $resultado->consulta_lote_id, 'alvo_tipo' => 'CPF',
        'alvo_documento' => $resultado->alvo_documento, 'tipo' => $tipo, 'identificador' => $id,
        'descricao' => 'Bem de Teste', 'fonte' => $fonte, 'confianca' => Bem::CONFIANCA_INDICIO,
        'consultado_em' => $resultado->consultado_em, 'detalhes' => $detalhes,
    ]);
}

it('responde com o recorte privado, as datas e só achados concluídos', function () {
    $id = alvoRede($this->admin, '52998224725', 'Marina Prado');
    $resultado = resultadoRede($this->admin, '52998224725', [
        'investigativa_cpf' => ['status' => 'Positiva', 'enderecos' => ['RUA DO IPE, 100 - CENTRO - SAO PAULO/SP - CEP 01234-567']],
        'tjsp_esaj_primeiro_grau' => ['status' => 'Positiva', 'registros' => [['processo' => '0000001-00.2026.8.26.0001', 'classe' => 'Execução']]],
        'protestos' => ['status' => 'Negativa', 'nada_consta' => true, 'protestos' => []],
        'pgfn_devedores' => ['status' => 'Positiva', 'registros' => [['descricao' => 'Inscrição de Teste', 'valor' => 1500]]],
        'cndt' => ['status' => 'Negativa', 'validade' => '24/06/2027'],
        'certidao_federal' => ['status_consulta' => 'EM_EMISSAO'],
        'historico_veicular' => ['status' => 'Positiva', 'registros' => [['placa' => 'ABC1D23']]],
    ]);
    bemRede($this->admin, $resultado, Bem::TIPO_VEICULO, 'ABC1D23', 'historico_veicular');
    $resposta = $this->getJson(REDE_INICIO)->assertOk()->assertHeader('Server-Timing')
        ->assertJsonStructure(['cursor', 'visiveis', 'recente', 'alvos' => ['*' => ['id', 'nome', 'tipo', 'consultando', 'em_comum']],
            'descobertas' => ['*' => ['id', 'tipo', 'rotulo', 'fonte', 'fonte_nome', 'data', 'em_comum', 'ligacoes' => [
                '*' => ['alvo_id', 'lote_id', 'fonte', 'data'],
            ]]]])
        ->assertJsonPath('alvos.0.id', $id)->assertJsonPath('alvos.0.consultando', false);
    expect($resposta->headers->get('Cache-Control'))->toContain('private', 'no-store')
        ->and(collect($resposta->json('descobertas'))->pluck('tipo')->sort()->values()->all())
        ->toBe(['certidao', 'divida', 'endereco', 'processo', 'veiculo'])
        ->and(collect($resposta->json('descobertas'))->pluck('fonte')->all())->not->toContain('protestos', 'certidao_federal');
    Http::assertNothingSent();
});

it('liga a empresa, o endereço normalizado e a matrícula aos dois alvos sem fundir unidades diferentes', function () {
    $docs = ['52998224725', '11144477735'];
    $ids = [];
    foreach ($docs as $i => $doc) {
        $ids[] = alvoRede($this->admin, $doc, 'Pessoa '.$i);
        $endereco = $i ? 'R DO IPE, 100 - CENTRO - SAO PAULO/SP - CEP 01234567' : 'RUA DO IPÊ, 100 - CENTRO - SAO PAULO/SP - CEP 01234-567';
        $resultado = resultadoRede($this->admin, $doc, [
            'cadastro_quod' => ['status' => 'Positiva', 'registros' => [
                ['tipo' => 'Endereço', 'contato' => $endereco],
                ['tipo' => 'Endereço', 'contato' => "RUA FLORES, 23 - AP $i - CENTRO - SAO PAULO/SP - CEP 05432-100"],
            ]],
            'participacao_societaria' => ['status' => 'Positiva', 'participacoes' => [['cnpj' => '11222333000181', 'razao_social' => 'Oficina Ipê']]],
            'pesquisa_previa_bens' => ['status' => 'Positiva', 'imoveis' => [['matricula' => '125', 'cartorio' => '1º RI', 'uf' => 'SP']]],
        ]);
        bemRede($this->admin, $resultado, Bem::TIPO_EMPRESA, $i ? '11.222.333/0001-81' : '11222333000181', 'participacao_societaria');
        bemRede($this->admin, $resultado, Bem::TIPO_IMOVEL_MATRICULADO, '012345/125', 'pesquisa_previa_bens', ['cns' => '012345', 'matricula' => '125']);
    }

    $dados = $this->getJson(REDE_INICIO)->assertOk()->assertJsonCount(5, 'descobertas')->json();
    $comuns = collect($dados['descobertas'])->where('em_comum', true);
    expect($comuns->pluck('tipo')->sort()->values()->all())->toBe(['empresa', 'endereco', 'imovel']);
    foreach ($comuns as $no) {
        expect(array_column($no['ligacoes'], 'alvo_id'))->toBe($ids);
    }
    expect(array_column($dados['alvos'], 'em_comum'))->toBe([true, true]);
});

it('manda só o novo ou alterado desde o cursor, inclusive respostas que chegam na mesma linha', function () {
    $id = alvoRede($this->admin, '52998224725', 'Marina Prado');
    $lote = resultadoRede($this->admin, '52998224725', ['cndt' => ['status' => 'Negativa', 'validade' => '24/06/2027']]);
    $inicial = $this->getJson(REDE_INICIO)->assertJsonCount(1, 'descobertas')->json('cursor');
    $this->getJson(REDE_INICIO.'?desde='.$inicial)->assertOk()->assertJsonCount(0, 'descobertas')->assertJsonPath('cursor', $inicial);
    $lote->update(['resultado_dados' => $lote->resultado_dados + [
        'cadastro_quod' => ['status' => 'Positiva', 'registros' => [
            ['tipo' => 'Endereço', 'contato' => 'RUA TESTE, 10 - CENTRO - SAO PAULO/SP - CEP 01234-000'],
        ]],
    ]]);
    $delta = $this->getJson(REDE_INICIO.'?desde='.$inicial)->assertOk()->assertJsonCount(1, 'descobertas')
        ->assertJsonPath('descobertas.0.tipo', 'endereco')->assertJsonCount(2, 'visiveis')->json('cursor');
    expect($delta)->not->toBe($inicial);
    DB::table('pessoas')->where('id', $id)->delete();
    $this->getJson(REDE_INICIO.'?desde='.$delta)->assertOk()->assertJsonCount(0, 'alvos')->assertJsonCount(0, 'visiveis');
    $this->getJson(REDE_INICIO.'?desde=incorreto')->assertUnprocessable();
});

it('exclui fichas e lotes de outra conta, mesmo com o documento igual ou com vínculo cruzado', function () {
    $outra = User::factory()->create();
    $doc = '52998224725';
    alvoRede($this->admin, $doc, 'Minha Ficha');
    alvoRede($outra, $doc, 'Ficha de Outra Conta');
    $estranho = Participante::create(['cliente_id' => donoTeste($outra->id), 'razao_social' => 'Outro Cadastro', 'user_id' => $outra->id, 'documento' => $doc]);
    $dados = ['cadastro_quod' => ['status' => 'Positiva', 'registros' => [
        ['tipo' => 'Endereço', 'contato' => 'RUA SIGILOSA, 10 - CENTRO - SAO PAULO/SP - CEP 01234-000'],
    ]]];
    resultadoRede($outra, $doc, $dados);
    resultadoRede($this->admin, $doc, $dados, $estranho->id);
    $this->getJson(REDE_INICIO)->assertOk()->assertJsonCount(1, 'alvos')->assertJsonPath('alvos.0.nome', 'Minha Ficha')
        ->assertJsonCount(0, 'descobertas')->assertDontSee('SIGILOSA');
    Http::assertNothingSent();
});

it('permite somente o administrador titular', function () {
    $comum = User::factory()->create();
    $this->actingAs($comum)->getJson(REDE_INICIO)->assertForbidden();
    $membro = User::factory()->create(['is_admin' => true]);
    $conta = app(AccountService::class)->ensureForOwner($this->admin)->account_id;
    AccountMember::create(['user_id' => $membro->id, 'account_id' => $conta, 'papel' => AccountMember::PAPEL_ADMIN]);
    $this->actingAs($membro)->getJson(REDE_INICIO)->assertForbidden();
});

it('marca o alvo cujo lote ainda está na fila sem promover o resultado pendente', function () {
    $doc = '52998224725';
    alvoRede($this->admin, $doc, 'Marina Prado');
    $r = resultadoRede($this->admin, $doc, ['cndt' => ['status' => 'Negativa', 'validade' => '24/06/2027']], null, 'pendente');
    $r->lote->update(['status' => ConsultaLote::STATUS_PROCESSANDO]);

    $this->getJson(REDE_INICIO)->assertOk()->assertJsonPath('alvos.0.consultando', true)->assertJsonCount(0, 'descobertas');
});

it('respeita os tetos e mantém poucas leituras numa conta cheia', function () {
    for ($i = 1; $i <= 18; $i++) {
        $doc = sprintf('%011d', $i);
        $ultimo = alvoRede($this->admin, $doc, 'Pessoa de Teste '.$i);
        for ($j = 1; $j <= 35; $j++) {
            resultadoRede($this->admin, $doc, [
                'cadastro_quod' => ['status' => 'Positiva', 'registros' => [[
                    'tipo' => 'Endereço', 'contato' => "RUA DA FAZENDA, $j - AP $i - CENTRO - SAO PAULO/SP - CEP 01234-000",
                ]]],
            ]);
        }
    }

    DB::enableQueryLog();
    $resposta = $this->getJson(REDE_INICIO)->assertOk()
        ->assertJsonCount(RedeInicioEstudio::MAX_ALVOS, 'alvos')->assertJsonPath('alvos.0.id', $ultimo)
        ->assertJsonCount(RedeInicioEstudio::MAX_DESCOBERTAS, 'descobertas');
    $consultas = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => preg_match('/from "(pessoas|consulta_(?:resultados|lotes)|bens_encontrados)"/', $sql));
    DB::disableQueryLog();
    expect($consultas->count())->toBeLessThanOrEqual(4);

    if (getenv('MEDIR_REDE_INICIO')) {
        $cursor = $resposta->json('cursor');
        foreach ([['integral', REDE_INICIO], ['incremental', REDE_INICIO.'?desde='.$cursor]] as [$modo, $url]) {
            for ($i = 0; $i < 5; $i++) {
                $r = $this->getJson($url)->assertOk();
                fwrite(STDOUT, sprintf("\nREDE %s %d bytes %s\n", $modo, strlen($r->getContent()), $r->headers->get('Server-Timing')));
            }
        }
    }
});

it('início mostra o bem ligado só pela pessoa e não o de pessoa de outra conta', function () {
    // O filtro por pessoa é defesa em profundidade: a FK composta impede montar um bem com pessoa de outra conta.
    $pessoa = alvoRede($this->admin, '52998224725', 'Marina Prado');
    $dados = ['historico_veicular' => ['status' => 'Positiva', 'registros' => [['placa' => 'ABC1D23']]]];
    $resultado = resultadoRede($this->admin, '52998224725', $dados);
    bemRede($this->admin, $resultado, Bem::TIPO_VEICULO, 'ABC1D23', 'historico_veicular');
    DB::table('bens_encontrados')->update(['pessoa_id' => $pessoa]);

    $outra = User::factory()->create(['is_admin' => true]);
    $alheia = alvoRede($outra, '52998224725', 'Outra Conta');
    $deles = resultadoRede($outra, '52998224725', $dados);
    bemRede($outra, $deles, Bem::TIPO_VEICULO, 'XYZ9K87', 'historico_veicular');
    DB::table('bens_encontrados')->where('user_id', $outra->id)->update(['pessoa_id' => $alheia]);

    $veiculos = collect($this->getJson(REDE_INICIO)->assertOk()->json('descobertas'))->where('tipo', 'veiculo');

    expect($veiculos->pluck('rotulo')->values()->all())->toBe(['ABC1D23'])
        ->and(BemEncontrado::where('user_id', $this->admin->id)->sole()->pessoa->id)->toBe($pessoa);
});

it('acervo registra a pessoa de um resultado ligado só pela pessoa', function () {
    $pessoa = DB::table('pessoas')->insertGetId(['user_id' => $this->admin->id, 'documento' => '52998224725']);
    $lote = ConsultaLote::create(['user_id' => $this->admin->id, 'status' => 'concluido', 'total_participantes' => 1]);
    $resultado = ConsultaResultado::forceCreate(['consulta_lote_id' => $lote->id, 'pessoa_id' => $pessoa,
        'status' => 'sucesso', 'consultado_em' => now(), 'resultado_dados' => []]);

    app(SincronizarAcervo::class)->executar($this->admin->id, 0);

    expect(DB::table('pessoa_origens')->where(['pessoa_id' => $pessoa, 'tipo' => 'resultado'])->value('referencia'))
        ->toBe((string) $resultado->id);
});
