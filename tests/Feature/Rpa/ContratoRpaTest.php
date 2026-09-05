<?php

use App\Services\Rpa\Dto\OcorrenciaPesquisaPrevia;
use App\Services\Rpa\Dto\PesquisaPreviaConsulta;
use App\Services\Rpa\Dto\PesquisaPreviaResultado;
use App\Services\Rpa\EstadoLeitura;

/**
 * Camada RPA — F1, fundação (docs/plataforma/rpa/README.md).
 *
 * O que estes testes prendem são as DUAS invariantes que valem dinheiro e que não dependem de
 * navegador nenhum:
 *
 *   1. três estados, nunca dois — "quebrou" não pode virar "nada consta";
 *   2. campo não raspado é `null`, nunca `0` — um monetário ausente que vira 0,00 fecha a conta do
 *      cliente errada e ninguém percebe até o fechamento do mês.
 *
 * Não há teste de portal aqui de propósito: o portal se valida pelo canário (`rpa:canario`), que
 * roda contra a página real e custa R$ 0.
 */
describe('três estados, nunca dois', function () {
    it('exige marcador POSITIVO para SUCESSO', function () {
        expect(EstadoLeitura::deMarcadores(marcadorPositivo: true, textoNenhumaOcorrencia: false))
            ->toBe(EstadoLeitura::SUCESSO);
    });

    it('exige o texto EXPLÍCITO de nenhuma ocorrência para VAZIO', function () {
        expect(EstadoLeitura::deMarcadores(marcadorPositivo: false, textoNenhumaOcorrencia: true))
            ->toBe(EstadoLeitura::VAZIO);
    });

    it('🔴 página sem marcador nenhum é FALHA, jamais VAZIO', function () {
        // Este é o defeito mais caro do produto: tela quebrada virando "nada consta" num laudo
        // patrimonial que o advogado leva para execução.
        expect(EstadoLeitura::deMarcadores(marcadorPositivo: false, textoNenhumaOcorrencia: false))
            ->toBe(EstadoLeitura::FALHA);
    });

    it('trata contradição da própria página como FALHA', function () {
        expect(EstadoLeitura::deMarcadores(marcadorPositivo: true, textoNenhumaOcorrencia: true))
            ->toBe(EstadoLeitura::FALHA);
    });

    it('cai em FALHA quando o estado vem ilegível do container', function () {
        expect(EstadoLeitura::de(null))->toBe(EstadoLeitura::FALHA)
            ->and(EstadoLeitura::de(''))->toBe(EstadoLeitura::FALHA)
            ->and(EstadoLeitura::de('OK'))->toBe(EstadoLeitura::FALHA)
            ->and(EstadoLeitura::de('VAZIO'))->toBe(EstadoLeitura::VAZIO);
    });

    it('considera VAZIO uma resposta legítima, e só FALHA como não-resposta', function () {
        expect(EstadoLeitura::SUCESSO->respondeu())->toBeTrue()
            ->and(EstadoLeitura::VAZIO->respondeu())->toBeTrue()
            ->and(EstadoLeitura::FALHA->respondeu())->toBeFalse();
    });
});

describe('QtdeOcorrencias — 1 tem, 0 não tem, -1 erro', function () {
    $ocorrencia = fn (?int $qtde) => new OcorrenciaPesquisaPrevia(
        idCartorio: 7,
        nomeCartorio: '1º RI de Taquaritinga',
        matricula: '21916',
        ultimaAtualizacao: null,
        qtdeOcorrencias: $qtde,
    );

    it('1 é SUCESSO', function () use ($ocorrencia) {
        expect($ocorrencia(1)->estado())->toBe(EstadoLeitura::SUCESSO);
    });

    it('0 é VAZIO — o zero que a ORIGEM afirmou', function () use ($ocorrencia) {
        expect($ocorrencia(0)->estado())->toBe(EstadoLeitura::VAZIO);
    });

    it('🔴 -1 é FALHA: é o erro declarado pela origem, não "não achou"', function () use ($ocorrencia) {
        expect($ocorrencia(OcorrenciaPesquisaPrevia::QTDE_ERRO)->estado())->toBe(EstadoLeitura::FALHA);
    });

    it('🔴 null é FALHA: erro NOSSO de leitura vale o mesmo que erro da origem', function () use ($ocorrencia) {
        expect($ocorrencia(null)->estado())->toBe(EstadoLeitura::FALHA);
    });

    it('campo ausente no payload vira null, nunca 0', function () {
        $o = OcorrenciaPesquisaPrevia::deArray(['NomeCartorio' => '2º RI', 'Matricula' => '  ']);

        expect($o->qtdeOcorrencias)->toBeNull()
            ->and($o->estado())->toBe(EstadoLeitura::FALHA)
            // string vazia/só espaço é ausência, não matrícula em branco
            ->and($o->matricula)->toBeNull()
            ->and($o->ultimaAtualizacao)->toBeNull();
    });
});

describe('campo não raspado é null, nunca 0', function () {
    it('não inventa total quando falta parcela', function () {
        $r = new PesquisaPreviaResultado(
            estado: EstadoLeitura::SUCESSO,
            retorno: true,
            codigoErro: null,
            erroDescricao: null,
            idPesquisa: 'P1',
            protocolo: '123',
            vlPesquisa: 30.00,
            vlTaxaAdmin: 5.00,
            vlTaxaIss: null,   // o RPA não conseguiu raspar o ISS
            vlTotal: null,
        );

        expect($r->totalConferido())->toBeNull()
            ->and($r->divergenciaDeTotal())->toBeNull();
    });

    it('confere o total quando as três parcelas existem', function () {
        $r = new PesquisaPreviaResultado(
            estado: EstadoLeitura::SUCESSO,
            retorno: true, codigoErro: null, erroDescricao: null,
            idPesquisa: 'P1', protocolo: '123',
            vlPesquisa: 30.00, vlTaxaAdmin: 5.00, vlTaxaIss: 1.50, vlTotal: 36.50,
        );

        expect($r->totalConferido())->toBe(36.50)
            ->and($r->divergenciaDeTotal())->toBeFalse();
    });

    it('acusa divergência entre o total lido e a soma das parcelas', function () {
        $r = new PesquisaPreviaResultado(
            estado: EstadoLeitura::SUCESSO,
            retorno: true, codigoErro: null, erroDescricao: null,
            idPesquisa: 'P1', protocolo: '123',
            vlPesquisa: 30.00, vlTaxaAdmin: 5.00, vlTaxaIss: 1.50, vlTotal: 99.00,
        );

        expect($r->divergenciaDeTotal())->toBeTrue();
    });

    it('a falha não carrega valor nenhum — nem zero', function () {
        $r = PesquisaPreviaResultado::falha('SESSAO_EXPIRADA', 'a sessão ASPX morreu no meio');

        expect($r->estado)->toBe(EstadoLeitura::FALHA)
            ->and($r->vlPesquisa)->toBeNull()
            ->and($r->vlTaxaAdmin)->toBeNull()
            ->and($r->vlTaxaIss)->toBeNull()
            ->and($r->vlTotal)->toBeNull()
            ->and($r->protocolo)->toBeNull()
            ->and($r->ocorrencias)->toBe([]);
    });

    it('só promove a matrícula de ocorrência que se provou', function () {
        $r = new PesquisaPreviaResultado(
            estado: EstadoLeitura::SUCESSO,
            retorno: true, codigoErro: null, erroDescricao: null,
            idPesquisa: 'P1', protocolo: '123',
            vlPesquisa: null, vlTaxaAdmin: null, vlTaxaIss: null, vlTotal: null,
            ocorrencias: [
                OcorrenciaPesquisaPrevia::deArray(['Matricula' => '21916', 'QtdeOcorrencias' => 1]),
                // matrícula presente mas a origem declarou erro: NÃO vira bem
                OcorrenciaPesquisaPrevia::deArray(['Matricula' => '999', 'QtdeOcorrencias' => -1]),
                // matrícula não informada na prévia: obriga a Qualificada, não é achado
                OcorrenciaPesquisaPrevia::deArray(['QtdeOcorrencias' => 1]),
            ],
        );

        expect($r->ocorrenciasComMatricula())->toHaveCount(1)
            ->and($r->ocorrenciasComMatricula()[0]->matricula)->toBe('21916');
    });
});

describe('contrato espelha ConsultaPesquisaPrevia_v4', function () {
    it('devolve o payload com a grafia EXATA do Web Service', function () {
        $c = new PesquisaPreviaConsulta(
            cpfCnpj: '33000167000101',
            uf: 'sp',
            nomePessoa: 'Fulano',
            nomeRequerente: 'OficialData',
            emailRequerente: 'contato@oficialdata.com.br',
            cpfRequerente: '00000000000',
        );

        expect($c->paraContratoOficial())->toBe([
            'CPFCNPJ' => '33000167000101',
            'NomePessoa' => 'Fulano',
            'IDEstado' => 'SP',
            'NomeRequerente' => 'OficialData',
            'EmailRequerente' => 'contato@oficialdata.com.br',
            'CPFRequerente' => '00000000000',
            'Finalidade' => 2,
        ]);
    });

    it('a finalidade padrão é 2 — investigação jurídica, nunca 3 (titularidade)', function () {
        expect((new PesquisaPreviaConsulta(cpfCnpj: '1', uf: 'SP'))->finalidade)->toBe(2);
    });

    it('conhece as UFs em que a Pesquisa Prévia existe', function () {
        // Cobertura MEDIDA na origem em 2026-08-19: as 27 UFs respondem (3.567 cartórios). A versão
        // anterior deste teste cravava BA como fora — herança da lista de 10 UFs copiada da página.
        expect((new PesquisaPreviaConsulta(cpfCnpj: '1', uf: 'SP'))->ufSuportada())->toBeTrue()
            ->and((new PesquisaPreviaConsulta(cpfCnpj: '1', uf: 'BA'))->ufSuportada())->toBeTrue()
            ->and((new PesquisaPreviaConsulta(cpfCnpj: '1', uf: 'XX'))->ufSuportada())->toBeFalse();
    });

    it('a serialização mantém os nomes do contrato oficial', function () {
        $r = PesquisaPreviaResultado::falha('CAPTCHA_VISIVEL');

        expect(array_keys($r->paraArray()))->toBe([
            'estado', 'Retorno', 'Codigoerro', 'Errodescricao', 'IDPesquisa', 'Protocolo',
            'VlPesquisa', 'VlTaxaAdmin', 'VlTaxaISS', 'VlTotal', 'ResultadoConsulta', 'origem',
        ]);
    });
});
