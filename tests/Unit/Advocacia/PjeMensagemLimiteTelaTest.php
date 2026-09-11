<?php

use App\Services\Consultas\Fontes\Advocacia\Trf1PjeProcessosFonte;

/**
 * A mensagem do PJe não pode afirmar completude que a origem não dá.
 *
 * 🔴 **O defeito (medido em 2026-09-11).** A busca por documento do INSS (`29979036000140`) no TRF1
 * devolveu "30 processo(s) localizado(s) na origem" — para o réu mais processado da Justiça
 * Federal. O Itaú no TJMG: 30. E os docblocks das 5 fontes PJe registram 30 em TODO smoke
 * (Telefônica, Bradesco, Banco do Brasil, em cinco tribunais). Oito medições, oito vezes 30,
 * anotado como contagem.
 *
 * O "30" é o texto `N resultados encontrados` da própria tela pública (`seletores.json`,
 * `regexTotal`), e o robô não percorre a relação além do que a tela mostra. Se o portal limita a
 * busca em 30 ou pagina de 30 em 30 ficou em aberto — e a mensagem é escrita para ser verdadeira nos
 * dois casos: 30 é o que a tela exibe, não o total do acervo.
 *
 * A fixture é a resposta crua real do provider, do host de produção.
 */
function pjeRawLimiteTela(int $total, int $processos, int $truncadas): array
{
    return ['data' => [[
        'pagina_atual' => 1,
        'paginas' => 1,
        'total_encontrado' => $total,
        'fichas_truncadas' => $truncadas,
        'processos' => array_map(fn (int $i) => [
            'numero_processo' => sprintf('%07d-00.2024.4.01.3400', $i),
            'classe' => 'PROCEDIMENTO COMUM CÍVEL (7)',
        ], range(1, $processos)),
    ]]];
}

test('relacao no limite da tela nao se apresenta como o acervo inteiro', function () {
    $fonte = new Trf1PjeProcessosFonte;
    $raw = json_decode(file_get_contents(base_path('tests/Fixtures/Pje/trf1_relacao_documento_inss.json')), true);

    $d = $fonte->normalizar($raw, 'sucesso')[$fonte->chave()];

    // O número continua sendo o que a tela declarou — o que muda é o que se AFIRMA sobre ele.
    expect($d['total_registros'])->toBe(30)
        ->and($d['registros'])->toHaveCount(25)
        ->and($d)->toHaveKey('relacao_limitada')
        ->and($d['relacao_limitada'])->toBeTrue()
        // 🔴 A frase que afirmava completude.
        ->and($d['mensagem'])->not->toContain('localizado(s) na origem')
        ->and($d['mensagem'])->toContain('não o total do acervo')
        ->and($d['mensagem'])->toContain('pode ter outros processos neste tribunal')
        // O que JÁ era honesto continua dito.
        ->and($d['mensagem'])->toContain('25 detalhado(s) nesta consulta')
        ->and($d['mensagem'])->toContain('5 ficha(s) não foram abertas nesta passagem');
});

test('relacao abaixo do limite continua dizendo a contagem exata', function () {
    $fonte = new Trf1PjeProcessosFonte;

    $d = $fonte->normalizar(pjeRawLimiteTela(12, 12, 0), 'sucesso')[$fonte->chave()];

    expect($d)->toHaveKey('relacao_limitada')
        ->and($d['relacao_limitada'])->toBeFalse()
        ->and($d['mensagem'])->toBe('12 processo(s) localizado(s).');
});

/**
 * Truncamento NOSSO (teto de 25 fichas abertas) sobre uma relação que a tela mostrou inteira:
 * aqui "localizado(s) na origem" é verdade, e o aviso de parte faltando não pode aparecer.
 */
test('fichas truncadas abaixo do limite nao viram aviso de acervo incompleto', function () {
    $fonte = new Trf1PjeProcessosFonte;

    $d = $fonte->normalizar(pjeRawLimiteTela(28, 25, 3), 'sucesso')[$fonte->chave()];

    expect($d['relacao_limitada'])->toBeFalse()
        ->and($d['mensagem'])->toBe(
            '28 processo(s) localizado(s) na origem; 25 detalhado(s) nesta consulta. 3 ficha(s) não foram abertas nesta passagem.'
        );
});

test('o nada consta do PJe nao muda', function () {
    $fonte = new Trf1PjeProcessosFonte;

    $d = $fonte->normalizar([], 'nao_encontrado')[$fonte->chave()];

    expect($d['mensagem'])->toBe('Nenhum processo localizado no acervo eletrônico (PJe) deste tribunal.')
        ->and($d['relacao_limitada'] ?? false)->toBeFalse();
});

function resultadoPjeLimiteTela(array $dados): App\Models\ConsultaResultado
{
    $r = new App\Models\ConsultaResultado;
    $r->status = App\Models\ConsultaResultado::STATUS_SUCESSO;
    $r->resultado_dados = $dados;
    $r->id = 1217;

    return $r;
}

/**
 * 🔴 O chip da fita escrevia "30 processos" — a mesma afirmação de contagem exata da mensagem, na
 * superfície mais visível do card. Com a relação no limite da tela, ele diz "30+ processos"; abaixo
 * do limite, a contagem continua exata.
 */
test('o chip do card nao afirma contagem exata quando a relacao bateu no limite da tela', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['trf1_pje_processos', 'tjmg_pje_processos']);

    $strip = app(App\Services\Consultas\ResultadoDetalhePresenter::class)->certidoes(resultadoPjeLimiteTela([
        'trf1_pje_processos' => ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 30, 'relacao_limitada' => true],
        'tjmg_pje_processos' => ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 12, 'relacao_limitada' => false],
    ]));
    $por = collect($strip)->keyBy('chave');

    expect($por['trf1_pje_processos']['label'])->toBe('30+ processos')
        ->and($por['tjmg_pje_processos']['label'])->toBe('12 processos');
});
