<?php

use App\Services\Consultas\Fontes\Advocacia\TjalEsajSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajSegundoGrauFonte;
use App\Services\Consultas\Providers\EsajProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * 🔴 Portal CEGO para zero à esquerda deixa de ser VENDIDO — auditoria de 2026-09-12.
 *
 * O guard de 2026-09-11 (`EsajDocumentoComZeroTest`) acertou o VEREDITO: 2º grau cego devolve
 * INDETERMINADO e nunca "nada consta". Mas a VENDA continuava. Medido nesta auditoria:
 *
 *   • a fonte é oferecida e cobrada a R$ 1,00 na vitrine;
 *   • ela roda, o provider devolve `sucesso` (o bloco é que vira INDETERMINADO);
 *   • `ProcessarConsultaJob::valorEstornavel()` só é chamado nos ramos que PULAM a fonte — logo
 *     não há estorno, e o cliente paga por uma busca que a origem não sabe fazer.
 *
 * E são **34% dos participantes e 31% dos clientes** do cadastro que começam com zero.
 *
 * A trava é `aplicavelPara()`, o hook que o contrato `Fonte` descreve exatamente assim: *"Quando
 * false, o job pula a fonte sem chamar o provedor nem cobrar"* — e o mesmo ramo soma
 * `valorEstornavel()`, então no lote avulso (pago adiantado) o valor volta.
 *
 * 🔴 **A lista de tribunais continua NÃO cravada**, pelo mesmo motivo do guard: quem responde é o
 * portal, pelo alvo de controle, e a resposta vive 6 h no cache `esaj:cego-zero:{base}/{caderno}`.
 * Portal que consertar volta a vender sozinho; portal que adoecer sai da venda sozinho.
 */
beforeEach(function () {
    Cache::flush();
    config()->set('advocacia.fontes_publicas_liberadas', [
        'tjsp_esaj_segundo_grau', 'tjal_esaj_segundo_grau', 'tjsp_esaj_primeiro_grau',
    ]);
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'cadernos' => ['primeiro-grau' => 'cpopg', 'segundo-grau' => 'cposg'],
    ]);
    config()->set('consultas.providers.esaj.portais.tjal', [
        'url' => 'https://tjal.test',
        'cadernos' => ['segundo-grau' => 'cposg5'],
    ]);
    config()->set('consultas.providers.esaj.pausa_ms', 0);
});

/** Faz o portal responder "sem resultado" a tudo — inclusive ao alvo de controle. */
function portalCego(): void
{
    Http::fake(['*' => Http::response(file_get_contents(
        base_path('tests/Fixtures/Esaj/tjsp_cposg_sem_resultado.html')
    ))]);
}

test('enquanto o portal NAO foi sondado, a fonte segue aplicavel — nao se presume cegueira', function () {
    // Sem nada no cache não há prova de que o portal esteja cego. Presumir seria tirar da venda
    // um tribunal são, que é o erro simétrico do falso "nada consta".
    expect((new TjspEsajSegundoGrauFonte)->aplicavelPara(['documento' => '02558157000162', 'tipo' => 'PJ']))
        ->toBeTrue();
});

test('depois de o portal se revelar CEGO, o 2o grau deixa de ser aplicavel ao documento com zero', function () {
    portalCego();

    // A primeira consulta é o que sonda o controle e grava o veredito no cache (6 h).
    $fonte = new TjspEsajSegundoGrauFonte;
    $resposta = (new EsajProvider)->consultar('esaj/tjsp/segundo-grau', ['documento' => '02558157000162']);
    expect($fonte->normalizar($resposta->raw, $resposta->status)[$fonte->chave()]['status'])
        ->toBe('INDETERMINADO');

    // A partir daí a fonte se recusa — o job pula sem chamar o provedor e sem cobrar.
    expect($fonte->aplicavelPara(['documento' => '02558157000162', 'tipo' => 'PJ']))->toBeFalse();

    // E o motivo diz a verdade: é o portal que não indexa, não "faltou parâmetro".
    $motivo = $fonte->motivoIndisponivel(['documento' => '02558157000162', 'tipo' => 'PJ']);
    expect($motivo)->toContain('zero')
        ->and($motivo)->toContain('2ª instância');
});

test('documento SEM zero a esquerda continua vendendo no mesmo portal cego', function () {
    portalCego();
    (new EsajProvider)->consultar('esaj/tjsp/segundo-grau', ['documento' => '02558157000162']);

    // A cegueira é do PAR (portal, documento com zero) — não do portal inteiro.
    expect((new TjspEsajSegundoGrauFonte)->aplicavelPara(['documento' => '60701190000104', 'tipo' => 'PJ']))
        ->toBeTrue();
});

test('o 1o grau nao paga o pedagio: o defeito e so da 2a instancia', function () {
    portalCego();
    (new EsajProvider)->consultar('esaj/tjsp/segundo-grau', ['documento' => '02558157000162']);

    expect((new TjspEsajPrimeiroGrauFonte)->aplicavelPara(['documento' => '02558157000162', 'tipo' => 'PJ']))
        ->toBeTrue();
});

test('a trava e POR PORTAL — TJAL sadio segue vendendo com o TJSP cego', function () {
    // Só o TJSP responde vazio; o TJAL devolve relação de verdade para o controle.
    Http::fake([
        'esaj.test/*' => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposg_sem_resultado.html'))),
        'tjal.test/*' => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposg_relacao_documento.html'))),
    ]);
    (new EsajProvider)->consultar('esaj/tjsp/segundo-grau', ['documento' => '02558157000162']);

    expect((new TjspEsajSegundoGrauFonte)->aplicavelPara(['documento' => '02558157000162', 'tipo' => 'PJ']))->toBeFalse()
        ->and((new TjalEsajSegundoGrauFonte)->aplicavelPara(['documento' => '02558157000162', 'tipo' => 'PJ']))->toBeTrue();
});

test('numero de processo nao e afetado — o defeito e da busca por DOCUMENTO', function () {
    portalCego();
    (new EsajProvider)->consultar('esaj/tjsp/segundo-grau', ['documento' => '02558157000162']);

    // Buscar por número passa por outro caminho da origem, que nunca teve o defeito.
    expect((new TjspEsajSegundoGrauFonte)->aplicavelPara(['processo' => '2163552-05.2026.8.26.0000']))
        ->toBeTrue();
});
