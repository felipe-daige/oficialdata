<?php

use App\Jobs\ProcessarConsultaJob;
use App\Services\Consultas\Cobertura\CoberturaCndMunicipal;
use App\Services\Consultas\Fontes\Advocacia\CndMunicipalDiretaFonte;
use App\Services\Consultas\Fontes\CndMunicipalFonte;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * CND Municipal é UMA fonte para quem compra e DOIS caminhos de execução: o provedor
 * (InfoSimples, 72 municípios) e a integração própria no sistema da prefeitura (WebCidadão, os
 * municípios que o provedor não alcança). Quem escolhe é o município do alvo, no
 * `ProcessarConsultaJob`.
 *
 * O que estes testes protegem é a promessa da vitrine: o painel de cobertura anuncia os dois
 * caminhos numa lista só, então o motor precisa entregar as duas — senão a tela vende Piumhi e o
 * worker devolve indisponível.
 */
function fakeWebCidadaoRoteamento(): void
{
    Http::fake([
        // Login com `codAux`: é a tela que traz o formulário de busca e o ViewState do JSF.
        '*login?codAux*' => Http::response(
            '<form><input class="cpfOuCnpj" name="formularioDefault:j_idt72:j_idt84:cpfCnpj">'
            .'<input name="javax.faces.ViewState" value="VS-1">'
            .'<button id="formularioDefault:j_idt72:j_idt84:btBuscar"></button></form>'
        ),
        '*' => Http::response('', 500),
    ]);
}

it('o município do caminho direto é aplicável na fonte unificada', function () {
    $alvo = ['documento' => '07464960000151', 'cnpj' => '07464960000151', 'municipio' => 'Piumhi', 'uf' => 'MG'];

    // 🔴 O provedor NÃO tem slug para Piumhi — é justamente por isso que o caminho direto existe.
    // Sem a linha que consulta a cobertura direta em `aplicavelPara()`, o job pularia a fonte como
    // indisponível antes de chegar à troca de instância, e o card anunciaria uma cidade que a
    // consulta recusa.
    expect((new CndMunicipalFonte)->slugPara($alvo))->toBe('')
        ->and((new CndMunicipalFonte)->aplicavelPara($alvo))->toBeTrue()
        ->and((new CndMunicipalDiretaFonte)->aplicavelPara($alvo))->toBeTrue();
});

it('município fora das duas coberturas continua indisponível, sem cobrar', function () {
    $alvo = ['documento' => '07464960000151', 'cnpj' => '07464960000151', 'municipio' => 'Piumhizinho', 'uf' => 'MG'];

    expect((new CndMunicipalFonte)->aplicavelPara($alvo))->toBeFalse()
        ->and((new CndMunicipalFonte)->motivoIndisponivel($alvo))->toContain('Piumhizinho');
});

it('o job roteia o município direto para a prefeitura e não chama o provedor', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.infosimples_teste_cnpjs', []);
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_municipal', 'cnd_municipal_direta']);

    fakeWebCidadaoRoteamento();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-roteamento',
        consultasIncluidas: ['cnd_municipal'],
        alvo: ['cnpj' => '07464960000151', 'documento' => '07464960000151', 'municipio' => 'Piumhi', 'uf' => 'MG'],
        etapas: ['Preparando consulta', 'Certidões'],
    );

    // A prova do roteamento é QUEM foi chamado. Se o job não trocasse a instância, o provedor
    // receberia a chamada com slug vazio — cobrando por um endpoint que não existe.
    Http::assertSent(fn ($r) => str_contains($r->url(), 'webcidadao.com.br'));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'api.infosimples.com'));
});

it('a cobertura da vitrine é a soma dos dois caminhos, e a de CPF é menor', function () {
    config(['consultas.cnd_municipal.infosimples_ativo' => true]);
    $resumo = CoberturaCndMunicipal::resumo();

    expect($resumo['municipios'])->toBe($resumo['provedor'] + $resumo['direta'])
        ->and($resumo['direta'])->toBeGreaterThan(0)
        // Só os municípios cujo endpoint tem `cpf` no contrato entram para pessoa física. Anunciar
        // a lista inteira para CPF seria vender o que `aplicavelPara()` recusa.
        ->and($resumo['pf'])->toBeLessThan($resumo['municipios'])
        ->and(collect(CoberturaCndMunicipal::porUf('PF'))->flatten(1)->every(fn ($c) => $c['pf']))->toBeTrue();
});

it('Piumhi aparece na cobertura unificada marcado como caminho direto', function () {
    config(['consultas.cnd_municipal.infosimples_ativo' => true]);
    $mg = collect(CoberturaCndMunicipal::porUf()['MG'] ?? [])->keyBy('cidade');

    expect($mg->has('Piumhi'))->toBeTrue()
        ->and($mg['Piumhi']['origem'])->toBe(CoberturaCndMunicipal::ORIGEM_DIRETA)
        ->and($mg['Piumhi']['pf'])->toBeTrue()
        // Belo Horizonte é do provedor e continua ao lado dele, na mesma lista: para quem compra é
        // a mesma certidão.
        ->and($mg['Belo Horizonte']['origem'])->toBe(CoberturaCndMunicipal::ORIGEM_PROVEDOR);
});

it('prioriza SP direta na sobreposição e respeita as duas chaves independentes', function () {
    $alvo = ['documento' => '12345678901', 'uf' => 'SP', 'municipio' => 'São Paulo'];
    $fonte = new CndMunicipalFonte;
    $resolver = new App\Services\Consultas\CaminhoDiretoResolver;
    config(['consultas.cnd_municipal.infosimples_ativo' => true]);
    $gate = 'consultas.cnd_municipal_direta.municipios.sp:sao-paulo.ativo';
    config([$gate => false]);
    expect($resolver->efetiva($fonte, $alvo))->toBe($fonte)
        ->and(CndMunicipalDiretaFonte::cobertura())->not->toContain('São Paulo/SP');

    config([$gate => true]);
    $direta = $resolver->efetiva($fonte, $alvo);
    expect($direta)->toBeInstanceOf(CndMunicipalDiretaFonte::class)
        ->and($direta->params($alvo)['sistema'])->toBe('sp_certidao_anonima')
        ->and(CoberturaCndMunicipal::sobreposicao())->toContain('São Paulo/SP')
        ->and(collect(CoberturaCndMunicipal::porUf('PF')['SP'])->where('cidade', 'São Paulo')->pluck('origem')->all())->toBe(['direta']);

    config(['consultas.cnd_municipal.infosimples_ativo' => false, 'consultas.infosimples_ativo' => false]);
    $fora = array_replace($alvo, ['municipio' => 'São Carlos']);
    expect($fonte->pronta())->toBeTrue()
        ->and($fonte->aplicavelPara($fora))->toBeFalse()
        ->and($fonte->foraDeCobertura($fora))->not->toBeNull()
        ->and($fonte->slugPara($fora))->toBe('')
        ->and(CoberturaCndMunicipal::resumo()['provedor'])->toBe(0)
        ->and($fonte->aplicavelPara($alvo))->toBeTrue()
        ->and($fonte->aplicavelPara(array_replace($alvo, ['municipio' => 'Piumhi', 'uf' => 'MG'])))->toBeTrue();

    config([$gate => false]);
    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and(CoberturaCndMunicipal::porUf())->not->toHaveKey('SP');
});
