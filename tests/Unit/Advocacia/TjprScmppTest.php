<?php

use App\Services\Consultas\Fontes\Advocacia\TjprScmppPrimeiroGrauFonte;
use App\Services\Consultas\Providers\TjprScmppProvider;
use App\Services\Consultas\Scmpp\ProcessoParser;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    config()->set('consultas.providers.tjpr_scmpp', [
        'habilitado' => true, 'id_consultante' => 'oficialdata-teste', 'codigo' => 'codigo-privado',
        'endpoints' => [1 => 'https://scmpp.test/1', 2 => 'https://scmpp.test/2'],
    ]);
});

/** Fixture sintética derivada do WSDL oficial; não é resultado de homologação real. */
function scmppXml(): string
{
    return <<<'XML'
    <soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">
      <soap:Body>
        <s:consultarProcessoResposta xmlns:s="http://www.cnj.jus.br/servico-intercomunicacao-2.2.2/"
          xmlns:t="http://www.cnj.jus.br/tipos-servico-intercomunicacao-2.2.2"
          xmlns:i="http://www.cnj.jus.br/intercomunicacao-2.2.2">
          <t:sucesso>true</t:sucesso><t:mensagem>Consulta realizada</t:mensagem>
          <t:processo>
            <i:dadosBasicos numero="00000481320078160027" classeProcessual="7" nivelSigilo="0" dataAjuizamento="20070102103000">
              <i:polo polo="AT"><i:parte><i:pessoa nome="Parte Autora" racaCor="NÃO PERSISTIR" sexo="F" email="privado@example.test"/><i:advogado nome="Advogada" inscricao="PR12345"/></i:parte></i:polo>
              <i:polo polo="PA"><i:parte><i:pessoa nome="Parte Ré"/></i:parte></i:polo>
              <i:assunto><i:codigoNacional>100</i:codigoNacional></i:assunto>
              <i:magistradoAtuante>Juíza</i:magistradoAtuante>
              <i:valorCausa>1234.56</i:valorCausa><i:orgaoJulgador nomeOrgao="Vara Cível"/>
            </i:dadosBasicos>
            <i:movimento dataHora="20260903143000" nivelSigilo="0"><i:complemento>Intimação da parte</i:complemento><i:movimentoLocal descricao="Expedição de intimação"/></i:movimento>
            <i:movimento dataHora="20260904143000" nivelSigilo="0"><i:movimentoNacional codigoNacional="123"/></i:movimento>
            <i:movimento dataHora="20260905143000" nivelSigilo="1"><i:complemento>CONTEÚDO RESTRITO</i:complemento></i:movimento>
          </t:processo>
        </s:consultarProcessoResposta>
      </soap:Body>
    </soap:Envelope>
    XML;
}

it('normaliza capa, partes e movimentos sem capturar dados pessoais de carona', function () {
    $registro = (new ProcessoParser)->parse(scmppXml(), '00000481320078160027');
    expect($registro['vara'])->toBe('Vara Cível')
        ->and($registro['normalizado_valor_acao'])->toBe(1234.56)
        ->and($registro['polo_ativo'])->toBe(['Parte Autora Advogado: Advogada PR12345'])
        ->and($registro['ultimas_movimentacoes'])->toHaveCount(2)
        ->and(json_encode($registro))->not->toContain('NÃO PERSISTIR', 'privado@example.test', 'CONTEÚDO RESTRITO', 'Intimação da parte');
    $fonte = new TjprScmppPrimeiroGrauFonte;
    $dados = $fonte->dadosProcessoDe($registro);
    expect($dados['valor_acao'])->toBe(1234.56)->and($dados['distribuicao_em'])->toBe('2007-01-02 00:00:00')
        ->and($fonte->movimentacoesDe($registro)[0]['data'])->toBe('2026-09-04');
});

it('autentica com o nome de campo do WSDL e senha diária no fuso do tribunal', function () {
    Carbon::setTestNow(Carbon::parse('2026-09-20 01:00:00', 'UTC'));
    try {
        Http::fake(['*' => Http::response(scmppXml(), 200)]);
        $resposta = (new TjprScmppProvider)->consultar('scmpp/tjpr/primeiro-grau', ['processo' => '0000048-13.2007.8.16.0027']);
        expect($resposta->status)->toBe('sucesso')->and($resposta->price)->toBe(0.0);
        Http::assertSent(function ($r) {
            $body = $r->body();
            $xml = new DOMDocument;
            $xml->loadXML($body);
            $xp = new DOMXPath($xml);
            $xp->registerNamespace('t', 'http://www.cnj.jus.br/tipos-servico-intercomunicacao-2.2.2');

            return $r->url() === 'https://scmpp.test/1'
                && $xp->evaluate('string(//t:idConsultante)') === 'oficialdata-teste'
                && $xp->evaluate('string(//t:senhaConsultante)') === md5('codigo-privado20260919')
                && $xp->evaluate('string(//t:movimentos)') === 'true'
                && ! str_contains($body, 'codigo-privado')
                && ! str_contains($body, 'idManifestante');
        });
    } finally {
        Carbon::setTestNow();
    }
});

it('consulta o serviço próprio da segunda instância', function () {
    Http::fake(['*' => Http::response(scmppXml())]);
    (new TjprScmppProvider)->consultar('scmpp/tjpr/segundo-grau', ['processo' => '00000481320078160027']);
    Http::assertSent(fn ($r) => $r->url() === 'https://scmpp.test/2');
});

it('não sai para a rede sem credencial ou quando desabilitado', function (string $campo, mixed $valor) {
    config()->set('consultas.providers.tjpr_scmpp.'.$campo, $valor);
    Http::fake();
    expect((new TjprScmppProvider)->consultar('scmpp/tjpr/primeiro-grau', ['processo' => '00000481320078160027'])->status)->toBe('retry');
    Http::assertNothingSent();
})->with([['id_consultante', ''], ['codigo', ''], ['habilitado', false]]);

it('não usa documento ou número de outro tribunal como consulta SCMPP', function (array $params) {
    Http::fake();
    expect((new TjprScmppProvider)->consultar('scmpp/tjpr/primeiro-grau', $params)->status)->toBe('erro_participante');
    Http::assertNothingSent();
})->with([[['documento' => '12345678000199']], [['processo' => '50000000120258210001']]]);

it('recusa sigilo, identidade divergente, SOAP Fault, XML inválido e DTD', function (string $tipo) {
    $xml = match ($tipo) {
        'sigilo' => str_replace('nivelSigilo="0"', 'nivelSigilo="1"', scmppXml()),
        'numero' => str_replace('00000481320078160027', '00000481320078160028', scmppXml()),
        'false' => str_replace('<t:sucesso>true</t:sucesso>', '<t:sucesso>false</t:sucesso>', scmppXml()),
        'fault' => '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><soap:Fault><faultstring>Senha codigo-privado inválida</faultstring></soap:Fault></soap:Body></soap:Envelope>',
        'html' => '<html>Manutenção</html>',
        'dtd' => '<!DOCTYPE test [<!ENTITY x SYSTEM "file:///etc/passwd">]>'.scmppXml(),
        'data' => str_replace('20260903143000', '20261303143000', scmppXml()),
    };
    Http::fake(['*' => Http::response($xml)]);
    $r = (new TjprScmppProvider)->consultar('scmpp/tjpr/primeiro-grau', ['processo' => '00000481320078160027']);
    expect($r->status)->toBe('retry')->and($r->raw)->toBe([])
        ->and($r->mensagem)->not->toContain('codigo-privado');
})->with(['sigilo', 'numero', 'false', 'fault', 'html', 'dtd', 'data']);

it('indisponibilidade HTTP não produz processo nem nada consta', function () {
    Http::fake(['*' => Http::response('Erro', 503)]);
    $r = (new TjprScmppProvider)->consultar('scmpp/tjpr/primeiro-grau', ['processo' => '00000481320078160027']);
    expect($r->status)->toBe('retry')->and($r->raw)->toBe([]);
});
