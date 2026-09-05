<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;
use App\Services\Consultas\ResultadoDetalhePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * O que o lote **#353** mostrava na tela em 2026-08-21, e por que era perigoso.
 *
 * Uma senhora com UM imóvel apareceu em 18 matrículas do RI de Dourados, e o card entregava
 * "Ocorrência: Sim — 18 matrículas" sem dizer, em lugar nenhum de destaque, que apontamento não é
 * propriedade. Quem lê isso conclui "18 imóveis" e decide errado nos dois sentidos: penhora bem que
 * não é do devedor, ou desmente uma pessoa que sabe muito bem o que tem no nome.
 *
 * A causa não é defeito do ONR — é o Indicador Pessoal (Lei 6.015/73, art. 180), o repositório dos
 * nomes de TODAS as pessoas que figurarem nos livros, "ativa ou passivamente, direta ou
 * indiretamente". O nome entra quando se compra e NÃO sai quando se vende.
 */
uses(RefreshDatabase::class);

function resultadoPreviaPositiva(): ConsultaResultado
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 27.04, 'fontes_selecionadas' => ['pesquisa_previa_bens'],
    ]);
    $cliente = Cliente::create([
        'user_id' => $user->id, 'tipo_pessoa' => 'PF', 'documento' => '01540022838',
        'nome' => 'Lucia', 'ativo' => true,
    ]);

    // Payload no formato da origem: a serventia que acha volta uma vez POR MATRÍCULA.
    $itens = [];
    foreach (['9732', '9733', '10142'] as $matricula) {
        $itens[] = [
            'uf' => 'MS', 'cartorio' => 'DOURADOS - REGISTRO DE IMÓVEIS DA 1° CIRCUNSCRIÇÃO',
            'cns' => '062661', 'matricula' => $matricula, 'gerou_ocorrencias' => true,
        ];
    }
    $itens[] = ['uf' => 'MS', 'cartorio' => 'RI MARACAJU', 'cns' => '062700', 'matricula' => '', 'gerou_ocorrencias' => false];

    $bloco = (new PesquisaPreviaBensFonte)->normalizar([
        'protocolo' => 'PB260800071888',
        'cpf_cnpj_pesquisado' => '01540022838',
        'nome_pesquisado' => 'Lucia',
        'total_itens' => count($itens),
        'itens' => $itens,
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => 'sucesso',
        'resultado_dados' => $bloco,
        'consultado_em' => now(),
    ]);
}

function cardPrevia(): array
{
    $presenter = app(ResultadoDetalhePresenter::class);

    return $presenter->blocos(
        resultadoPreviaPositiva(),
        $presenter->esperadasDoPlano(['pesquisa_previa_bens']),
    )[0];
}

it('o card carrega a nota em destaque de que apontamento não é propriedade', function () {
    $nota = cardPrevia()['nota'];

    expect($nota)->not->toBeNull()
        ->and($nota)->toContain('NÃO é uma lista de imóveis')
        ->and($nota)->toContain('ex-proprietário')
        ->and($nota)->toContain('cônjuge')
        ->and($nota)->toContain('Indicador Pessoal')
        // A ausência de data é metade do problema: sem ela ninguém sabe se o apontamento é atual.
        ->and($nota)->toContain('NÃO traz a data do ato')
        // E a saída: o cliente precisa saber o que pedir a seguir, não só o que não concluir.
        ->and($nota)->toContain('Pesquisa Qualificada');
});

it('a ocorrência usa o verbo que impede a leitura "tem N imóveis"', function () {
    $itens = collect(cardPrevia()['itens'])->keyBy('label');

    expect($itens['Ocorrência']['valor'])->toBe('Sim — o documento aparece em 3 matrículas')
        // 4 linhas, 2 serventias — o alcance conta cartório, não linha.
        ->and($itens['Alcance da busca']['valor'])->toStartWith('2 cartórios');
});

/**
 * O nome NÃO confirma identidade: o ONR devolve no resultado exatamente o que foi enviado no
 * pedido, sem conferir contra o documento. Um CPF com um dígito trocado devolve as matrículas de
 * outra pessoa — com o nome certo impresso ao lado. O rótulo precisa dizer de onde o nome veio.
 */
it('o rótulo do alvo não afirma identidade confirmada', function () {
    $rotulos = collect(cardPrevia()['itens'])->pluck('label');

    expect($rotulos)->toContain('Buscado por (nome informado + documento)')
        ->and($rotulos)->not->toContain('Pesquisado');
});

/**
 * O aviso do TOPO. A nota azul do rodapé continua existindo (é ela que vai para o PDF do lote e
 * para a API), mas na tela o cliente lê "18 matrículas" antes de chegar ao rodapé — e a conclusão
 * errada já está formada. O alerta é o mesmo conteúdo em forma de leitura imediata: duas linhas
 * sempre à vista e o detalhe inteiro a um clique.
 */
it('o card abre com o alerta de interpretação, antes de qualquer número', function () {
    $alerta = cardPrevia()['alerta_interpretacao'];

    expect($alerta)->not->toBeNull()
        ->and($alerta['titulo'])->toContain('NÃO significa ser dono')
        // O resumo sozinho já precisa desmontar a leitura errada: é o que fica visível fechado.
        ->and($alerta['resumo'])->toContain('qualquer papel')
        ->and($alerta['resumo'])->toContain('qualquer época');
});

it('o detalhe do alerta traz os papéis, a base legal, a falta de data e a saída', function () {
    $alerta = cardPrevia()['alerta_interpretacao'];
    $papeis = implode(' | ', $alerta['papeis']);
    $detalhes = collect($alerta['detalhes'])->map(fn ($d) => $d['titulo'].' '.$d['texto'])->implode(' ');
    $saida = implode(' ', $alerta['saida']);

    expect($papeis)->toContain('ex-proprietário')
        ->and($papeis)->toContain('cônjuge')
        ->and($papeis)->toContain('fiador')
        // Base legal nominal: é o que sustenta o aviso quando o cliente duvida dele.
        ->and($detalhes)->toContain('Indicador Pessoal')
        ->and($detalhes)->toContain('6.015/73')
        ->and($detalhes)->toContain('art. 180')
        ->and($detalhes)->toContain('data de ato')
        // E a saída, com o nome exato do produto que confirma titularidade.
        ->and($saida)->toContain('Pesquisa Qualificada')
        ->and($saida)->toContain('inteiro teor');
});

/**
 * Fonte sem alerta não ganha caixa nenhuma: a chave existe em todo bloco (o blade lê sem `??`),
 * mas vale null fora da Pesquisa Prévia — senão o aviso viraria moldura em card que não precisa.
 */
it('fonte comum não carrega alerta de interpretação', function () {
    $presenter = app(ResultadoDetalhePresenter::class);
    $blocos = $presenter->blocos(
        resultadoPreviaPositiva(),
        $presenter->esperadasDoPlano(['pesquisa_previa_bens', 'cnd_federal']),
    );

    $outras = collect($blocos)->reject(fn ($b) => $b['chave'] === 'pesquisa_previa_bens');

    expect($outras)->not->toBeEmpty()
        ->and($outras->pluck('alerta_interpretacao')->filter()->all())->toBe([]);
});
