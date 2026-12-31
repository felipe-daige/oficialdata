<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\Account;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Advocacia\CatalogoPerguntas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\Credito\SerasaFonte;
use App\Services\SaldoService;
use App\Support\Api\EscoposApi;
use App\Support\Consultas\CustoFonte;
use App\Support\Consultas\EixoFranquia;
use App\Support\Consultas\ExigeDeposito;
use App\Support\FonteSensivel;
use App\Support\Landing\ResumoFontesPublicas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config(['consultas.sollos_ativo' => true, 'consultas.providers.sollos.token' => 'teste-sintetico']);
});

function respostaSerasa(array $resultados): array
{
    return (new SerasaFonte)->normalizar(['resultados' => $resultados])['serasa'];
}

it('separa dívidas e protestos e minimiza o bloco e o envelope de cache', function () {
    $raw = ['resultados' => [
        'nome' => 'NOME-SINTETICO', 'identificacao' => ['cpf' => 'CPF-SINTETICO', 'mae' => 'MAE-SINTETICA', 'nascimento' => 'NASCIMENTO-SINTETICO'],
        'enderecos' => ['ENDERECO-SINTETICO'], 'dados_adicionais' => ['phones' => ['TELEFONE-SINTETICO']],
        'secoes' => [['key' => 'negative_details', 'items' => ['CONTRATO-SINTETICO']]],
        'score' => ['valor' => 2, 'descricao' => 'DEFAULT - DIVIDA VENCIDA COM INSTITUICAO FINANCEIRA HA MAIS DE 90 DIAS'],
        'negativacao' => [
            'possui' => true, 'quantidade_ativas' => 6, 'quantidade_protestos' => 4, 'valor_total' => 1200,
            'resumo' => [['tipo' => 'REFIN', 'quantidade' => 2, 'valorTotal' => 800], ['tipo' => 'PROTESTO', 'quantidade' => 4, 'valorTotal' => 400]],
            'itens' => [
                ['data' => '2025-11-21', 'valor' => 300, 'credor' => 'BANCO EXEMPLO', 'tipo' => 'OUTRAS OPER', 'contrato' => 'CONTRATO-SINTETICO'],
                ['data' => '2025-11-13', 'valor' => 500, 'credor' => 'FINANCEIRA MODELO', 'tipo' => 'OUTRAS OPER'],
            ],
            'protestos' => [['data' => '2026-09-24', 'valor' => 100, 'cidade' => 'Cidade Modelo', 'cartorio' => '06']],
        ],
    ]];
    $fonte = new SerasaFonte;
    $minimizada = SerasaFonte::minimizarResposta($raw);
    $bloco = respostaSerasa($raw['resultados']);

    expect($fonte->normalizar($minimizada)['serasa'])->toBe($bloco)
        ->and($bloco)->toMatchArray([
            'status' => 'Positiva', 'status_consulta' => 'SUCESSO', 'score' => 2,
            'score_motivo' => 'Dívida com banco há mais de 90 dias', 'nada_consta' => false,
            'total_registros' => 2, 'valor_total' => 'R$ 800,00', 'protestos_informados' => 4,
            'protestos_valor_total' => 'R$ 400,00', 'cheques_sem_fundo' => 0,
        ])
        ->and($bloco['registros'][0])->toBe([
            'informante' => 'BANCO EXEMPLO', 'data_debito' => '21/11/2025', 'valor' => 'R$ 300,00', 'natureza' => 'OUTRAS OPER',
        ])
        ->and($bloco['protestos'][0])->toBe([
            'data' => '24/09/2026', 'valor' => 'R$ 100,00', 'cidade' => 'Cidade Modelo', 'cartorio' => '06',
        ])
        ->and(json_encode([$bloco, $minimizada]))->not->toContain('SINTETIC');
});

it('confirma nada consta no PF com score, probabilidade e escala informados', function () {
    $bloco = respostaSerasa([
        'tipo' => 'PF', 'score' => ['valor' => 585, 'probabilidade_inadimplencia' => '12,00%', 'escala_referencia' => 'Escala de 0 a 1000'],
        'negativacao' => ['possui' => false, 'quantidade_ativas' => 0, 'quantidade_protestos' => 0,
            'resumo' => array_map(fn ($tipo) => ['tipo' => $tipo, 'quantidade' => 0, 'valorTotal' => 0],
                ['Pefin', 'Refin', 'Dívida vencida', 'Cheque sem fundo', 'Protesto'])],
        'secoes' => [['state' => 'RETURNED_EMPTY']],
    ]);

    expect($bloco)->toMatchArray([
        'status' => 'Negativa', 'status_consulta' => 'NAO_ENCONTRADO', 'nada_consta' => true,
        'score' => 585, 'probabilidade' => '12,00%', 'escala' => ['minimo' => 0, 'maximo' => 1000],
        'total_registros' => 0, 'valor_total' => 'R$ 0,00', 'protestos_informados' => 0,
    ]);
});

it('mantém o score quando a origem não confirma o veredito', function (array $dados) {
    $bloco = respostaSerasa($dados + ['score' => ['valor' => 0, 'descricao' => 'RISCO MODERADO', 'escala_referencia' => 'Faixa de 0 a 1000']]);
    expect($bloco)->toMatchArray(['status' => 'INDETERMINADO', 'nada_consta' => null, 'score' => 0, 'score_motivo' => 'Risco moderado'])
        ->and($bloco)->not->toHaveKey('escala');
})->with([[[]], [['negativacao' => ['quantidade_ativas' => 0]]]]);

it('prioriza toda evidência de restrição diante de um possui falso', function (array $negativacao) {
    expect(respostaSerasa(['negativacao' => ['possui' => false] + $negativacao]))
        ->toMatchArray(['status' => 'Positiva', 'nada_consta' => false]);
})->with([
    'ativa' => [['quantidade_ativas' => 1]],
    'item' => [['itens' => [['valor' => 20]]]],
    'protesto' => [['protestos' => [['valor' => 20]]]],
    'cheque' => [['cheques_sem_fundo' => [[]]]],
]);

it('subtrai protestos somente se o detalhe permite calcular o valor sem resumo', function () {
    $base = ['quantidade_ativas' => 3, 'valor_total' => 100, 'protestos' => [['valor' => 11.75], ['valor' => 18.60]]];
    expect(respostaSerasa(['negativacao' => ['quantidade_protestos' => 2] + $base]))
        ->toMatchArray(['total_registros' => 1, 'valor_total' => 'R$ 69,65'])
        ->and(respostaSerasa(['negativacao' => ['quantidade_protestos' => 3] + $base])['valor_total'])->toBeNull();
});

it('usa os IDs, o preço, o piso e a trava de depósito do crédito avulso', function () {
    $fonte = new SerasaFonte;
    $pf = ['documento' => str_repeat('0', 11)];
    $pj = ['documento' => str_repeat('0', 14)];
    expect($fonte)->toBeInstanceOf(FonteSemComprovanteDaOrigem::class)
        ->and($fonte->pronta())->toBeTrue()
        ->and($fonte->provider())->toBe('sollos')
        ->and($fonte->slugPara($pf))->toBe('128')->and($fonte->params($pf))->toBe(['cpf' => $pf['documento']])
        ->and($fonte->slugPara($pj))->toBe('149')->and($fonte->params($pj))->toBe(['cnpj' => $pj['documento']])
        ->and(CustoFonte::de('serasa'))->toBe(5.49)
        ->and(app(CatalogoFontesAvulsas::class)->precoDe('serasa'))->toBe(9.90)
        ->and(config('consultas.providers.sollos.precos'))->toMatchArray([128 => 4.90, 149 => 5.49])
        ->and(FonteSensivel::somenteAdmin('serasa'))->toBeTrue();

    foreach ([[false, false, false, false], [true, false, true, true], [true, false, true, false], [false, true, false, false]] as $modo) {
        expect(EixoFranquia::de('serasa', ...$modo))->toBeNull();
    }

    config(['advocacia.fontes_exigem_deposito' => ['serasa']]);
    $user = User::factory()->create(['credits' => 10]);
    expect($fonte->aplicavelPara($pf + ['user_id' => $user->id]))->toBeFalse()
        ->and($fonte->motivoIndisponivel($pf + ['user_id' => $user->id]))->toBe(ExigeDeposito::MOTIVO);
});

it('oferece o pedido de acesso à Serasa e reserva o despacho avulso ao ator admin', function () {
    Bus::fake();
    $user = User::factory()->create(['is_admin' => false]);
    $conta = Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta sintética']);
    $conta->forceFill(['fontes_sensiveis_liberadas' => ['serasa' => ['em' => now()->toIso8601String(), 'por' => null]]])->save();
    $alvo = Cliente::forceCreate(['user_id' => $user->id, 'documento' => str_repeat('0', 14),
        'nome' => 'Alvo sintético', 'razao_social' => 'Alvo sintético', 'tipo_pessoa' => 'PJ', 'uf' => 'GO']);
    app(SaldoService::class)->add($user, 100, type: 'purchase');
    $this->actingAs($user);

    $catalogo = app(CatalogoFontesAvulsas::class);
    $chaves = fn (array $grupos) => collect($grupos)->pluck('fontes')->flatten(1)->pluck('chave')->all();
    $pedido = ['fontes' => ['serasa'], 'cliente_ids' => [$alvo->id], 'tab_id' => (string) Str::uuid(),
        'quantidade' => 1, 'tipos_pessoa' => ['PJ'], 'fluxo' => 'alvos', 'frequencia' => 'uma_vez',
        'dados_pf' => [['tipo' => 'cliente', 'id' => $alvo->id, 'documento' => $alvo->documento, 'tipo_pessoa' => 'PJ']],
        'finalidade_sensivel' => 'Teste sintético de autorização.'];

    expect(FonteSensivel::liberadaPara($user, 'serasa'))->toBeFalse()
        ->and(collect($catalogo->grupos(userId: $user->id))->pluck('fontes')->flatten(1)->firstWhere('chave', 'serasa'))
        ->toMatchArray(['estado' => 'restrita', 'selecionavel' => false])
        ->and($catalogo->chavesDisponiveis(userId: $user->id))->not->toContain('serasa')
        ->and(app(CatalogoPerguntas::class)->estadoDasQueEntregam(['serasa'], 'PJ', $user->id))->toBe([])
        ->and(array_keys(app(CatalogoApisProprias::class)->canonicas()))->not->toContain('serasa')
        ->and(array_column(app(EscoposApi::class)->emissiveis(), 'chave_fonte'))->not->toContain('serasa')
        ->and(array_column(ResumoFontesPublicas::catalogoPublico(), 'chave'))->not->toContain('serasa');
    $this->getJson('/app/investigacao/estudio/consultas?modo=familias&tipo_pessoa=PJ')->assertForbidden();
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido)->assertUnprocessable();
    Bus::assertNothingBatched();
    expect(ConsultaLote::count())->toBe(0);

    $admin = $user->fresh();
    $admin->update(['is_admin' => true]);
    $this->actingAs($admin);
    app()->forgetInstance(\App\Support\AccountContext::class);

    expect($chaves($catalogo->grupos(userId: $admin->id)))->toContain('serasa')
        ->and($chaves($catalogo->grupos()))->not->toContain('serasa');
    $this->getJson('/app/investigacao/estudio/consultas?modo=familias&tipo_pessoa=PJ')->assertOk()->assertJsonFragment(['chave' => 'serasa']);
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk();
    Bus::assertBatched(fn ($batch) => collect($batch->jobs)
        ->contains(fn ($job) => $job instanceof ProcessarConsultaJob && $job->atorSerasaId === $admin->id));
    Http::assertNothingSent();
});

it('executa a Serasa na fila só quando o pedido já nasceu autorizado', function (bool $autorizado) {
    config(['advocacia.fontes_exigem_deposito' => [], 'consultas.fontes_pausadas' => [], 'advocacia.fontes_em_manutencao' => []]);
    Http::fake(['*' => Http::response(['resultados' => []])]);
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $job = new ProcessarConsultaJob(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'serasa-sintetica', consultasIncluidas: ['serasa'],
        alvo: ['cnpj' => '00000000000191', 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'user_id' => $userId],
        etapas: ['Preparando consulta'], somenteFontes: ['serasa'], precosVenda: ['serasa' => 9.90],
        serasaDoPedido: $autorizado,
    );
    app()->call([$job, 'handle']);

    $autorizado ? Http::assertSentCount(1) : Http::assertNothingSent();
})->with(['autorizado' => true, 'sem autorização' => false]);
