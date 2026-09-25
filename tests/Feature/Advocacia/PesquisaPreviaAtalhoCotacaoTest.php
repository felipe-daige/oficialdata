<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;
use App\Services\Consultas\ResultadoDetalhePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * O resultado da Pesquisa Prévia é o início da cadeia (achar → ler a matrícula → certidão), e até
 * 2026-09-24 ele entregava as matrículas como texto: quem acabou de pagar a prévia precisava ir ao
 * dossiê de `/app/bens` ou redigitar matrícula, UF e cartório no painel para dar o passo seguinte.
 *
 * Cada linha com matrícula passa a trazer as MESMAS ofertas do dossiê (`OfertasPatrimonio`) — link
 * para o painel à la carte com o imóvel preenchido; nada aqui cobra.
 */
uses(RefreshDatabase::class);

function atalhoPreviaCenario(): array
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1,
        'processado_em' => now(), 'creditos_cobrados' => 27.04, 'fontes_selecionadas' => ['pesquisa_previa_bens'],
    ]);
    $cliente = Cliente::create([
        'user_id' => $user->id, 'tipo_pessoa' => 'PF', 'documento' => '01540022838',
        'nome' => 'Lucia', 'ativo' => true,
    ]);

    $itens = [
        ['uf' => 'MS', 'cartorio' => '1º Registro de Imóveis de Dourados', 'cns' => '062661', 'matricula' => '9732', 'gerou_ocorrencias' => true],
        ['uf' => 'MS', 'cartorio' => '1º Registro de Imóveis de Dourados', 'cns' => '062661', 'matricula' => '10142', 'gerou_ocorrencias' => true],
        // Serventia que acusou ocorrência sem devolver o número: há o que ler, não o que pedir.
        ['uf' => 'MS', 'cartorio' => 'RI MARACAJU', 'cns' => '062700', 'matricula' => '', 'gerou_ocorrencias' => true],
    ];

    $bloco = (new PesquisaPreviaBensFonte)->normalizar([
        'protocolo' => 'PB260800071888',
        'cpf_cnpj_pesquisado' => '01540022838',
        'nome_pesquisado' => 'Lucia',
        'total_itens' => count($itens),
        'itens' => $itens,
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => 'sucesso',
        'resultado_dados' => $bloco,
        'consultado_em' => now(),
    ]);

    return compact('user', 'lote', 'cliente', 'resultado');
}

function atalhoPreviaLista(ConsultaResultado $resultado): array
{
    $presenter = app(ResultadoDetalhePresenter::class);
    $card = $presenter->blocos($resultado->fresh(), $presenter->esperadasDoPlano(['pesquisa_previa_bens']))[0];

    return collect($card['listas'])->firstWhere('titulo', 'Matrículas encontradas');
}

it('cada matrícula traz os atalhos de visualização e inteiro teor com o imóvel preenchido', function () {
    ['resultado' => $resultado] = atalhoPreviaCenario();
    $lista = atalhoPreviaLista($resultado);

    expect($lista['linhas'])->toHaveCount(3)
        ->and($lista['acoes'])->toHaveCount(3);

    $acoes = collect($lista['acoes'][0])->keyBy('fonte');

    expect($acoes->keys()->all())->toBe(['registradores_matricula', 'registradores_certidao'])
        ->and($acoes['registradores_matricula']['rotulo'])->toBe('Cotar visualização')
        ->and($acoes['registradores_certidao']['rotulo'])->toBe('Cotar certidão')
        // Emolumento varia por cartório: o preço da vitrine é piso, nunca valor firme (lote 297).
        ->and($acoes['registradores_matricula']['preco_label'])->toStartWith('a partir de ');

    parse_str((string) parse_url($acoes['registradores_matricula']['url'], PHP_URL_QUERY), $q);
    expect(parse_url($acoes['registradores_matricula']['url'], PHP_URL_PATH))->toBe('/app/consultas')
        ->and($q['fonte'])->toBe('registradores_matricula')
        ->and($q['documento'])->toBe('01540022838')
        ->and($q['imovel_matricula'])->toBe('9732')
        ->and($q['imovel_uf'])->toBe('MS')
        ->and($q['imovel_cartorio'])->toBe('1');

    parse_str((string) parse_url($lista['acoes'][1][0]['url'], PHP_URL_QUERY), $q2);
    expect($q2['imovel_matricula'])->toBe('10142');
});

it('linha sem matrícula não oferece pedido — não há o que protocolar', function () {
    ['resultado' => $resultado] = atalhoPreviaCenario();

    expect(atalhoPreviaLista($resultado)['acoes'][2])->toBe([]);
});

it('documento já comprado vira atalho para abrir, e o outro produto continua à venda', function () {
    ['lote' => $lote, 'cliente' => $cliente, 'resultado' => $resultado] = atalhoPreviaCenario();

    $loteCompra = ConsultaLote::create([
        'user_id' => $lote->user_id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 60, 'fontes_selecionadas' => ['registradores_matricula'],
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $loteCompra->id,
        'cliente_id' => $cliente->id,
        'status' => 'sucesso',
        'resultado_dados' => [
            'registradores_matricula' => [
                'status_consulta' => 'SUCESSO',
                'identificadores' => ['matricula' => '9732'],
                'comprovante_arquivo' => 'comprovantes/1/matricula-9732.pdf',
            ],
        ],
        'consultado_em' => now(),
    ]);

    $acoes = collect(atalhoPreviaLista($resultado)['acoes'][0])->keyBy('fonte');

    expect($acoes['registradores_matricula']['estado'])->toBe('comprado')
        ->and($acoes['registradores_matricula']['rotulo'])->toBe('Abrir visualização')
        ->and($acoes['registradores_matricula']['url'])->toContain('preview=1')
        ->and($acoes['registradores_certidao']['estado'])->toBe('cotar');

    // A matrícula vizinha não herda a compra da 9732.
    $vizinha = collect(atalhoPreviaLista($resultado)['acoes'][1])->keyBy('fonte');
    expect($vizinha['registradores_matricula']['estado'])->toBe('cotar');
});

it('a tela do lote desenha os botões dentro da linha da matrícula', function () {
    ['user' => $user, 'lote' => $lote] = atalhoPreviaCenario();

    $html = $this->actingAs($user)->get('/app/consulta/lote/'.$lote->id)->assertOk()->getContent();

    expect($html)->toContain('data-previa-atalho')
        ->and($html)->toContain('Cotar visualização')
        ->and($html)->toContain('Cotar certidão')
        ->and($html)->toContain('imovel_matricula=9732');
});
