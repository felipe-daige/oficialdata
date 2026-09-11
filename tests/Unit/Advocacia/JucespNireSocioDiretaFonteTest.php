<?php

use App\Services\Consultas\Fontes\Advocacia\JucespNireSocioDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\JucespNireSocioFonte;
use App\Services\Consultas\Providers\JucespProvider;

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['jucesp_nire_socio_direta']);
});

test('é caminho DIRETO: R$ 0,00 e provider próprio, nunca a InfoSimples', function () {
    $f = new JucespNireSocioDiretaFonte;

    expect($f->chave())->toBe('jucesp_nire_socio_direta')
        ->and($f->custoCreditos())->toBe(0.0)
        ->and($f->provider())->toBe('jucesp')
        // Slug vazio é a declaração de que não há endpoint pago deste lado. Um slug herdado da mãe
        // mandaria a chamada para a InfoSimples e cobraria R$ 0,28 por um caminho que é grátis.
        ->and($f->slug())->toBe('');
});

test('o documento vai COM MÁSCARA, como na paga', function () {
    // Mesma medição que trava a gêmea: `txtDocumentoSocio` é busca TEXTUAL, e dígito cru casa com
    // nada. O robô normaliza de novo do lado de lá, mas a regra é a mesma nos dois caminhos.
    expect((new JucespNireSocioDiretaFonte)->params(['tipo_pessoa' => 'PF', 'documento' => '23004658844']))
        ->toBe(['documento' => '230.046.588-44']);
});

test('o provider traduz o vocabulário do robô sem inventar vazio', function () {
    $p = new JucespProvider;
    $traduzir = (new ReflectionClass($p))->getMethod('traduzir');
    $traduzir->setAccessible(true);

    $ok = $traduzir->invoke($p, ['estado' => 'SUCESSO', 'empresas' => [
        ['nire' => '35222991134', 'empresa' => 'SD STUDENT TRAVEL LTDA', 'municipio' => 'SAO PAULO'],
    ]]);

    // Shape da fonte PAGA: `mapearSucesso()` da mãe lê `data[0].resultados[]` e não sabe que houve
    // troca de caminho — é a promessa inteira do CaminhoDiretoResolver.
    expect($ok->status)->toBe('sucesso')
        ->and($ok->raw['data'][0]['resultados'][0]['nire'])->toBe('35222991134')
        ->and($ok->billable)->toBeFalse()
        ->and($ok->price)->toBe(0.0);

    // VAZIO só nasce quando a ORIGEM escreveu que não encontrou — o robô garante isso.
    expect($traduzir->invoke($p, ['estado' => 'VAZIO', 'empresas' => []])->status)->toBe('nao_encontrado');

    // 🔴 Falha NUNCA vira ausência de vínculo: captcha ou sessão perdida saem como retry/fatal.
    // Um "nada consta" nascido de captcha inocentaria quem tem 7 empresas.
    expect($traduzir->invoke($p, ['estado' => 'FALHA', 'recuperavel' => true, 'mensagem' => 'captcha'])->status)
        ->toBe('retry')
        ->and($traduzir->invoke($p, ['estado' => 'FALHA', 'recuperavel' => false])->status)->toBe('fatal');
});

test('desligar a chave devolve a fonte paga — a saída de emergência', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new JucespNireSocioDiretaFonte)->pronta())->toBeFalse();
});

test('a direta ESTENDE a paga, e o resolver não a troca por si mesma', function () {
    // O `instanceof` da mãe casa com a filha; sem o guard, uma execução já trocada voltaria a
    // passar pelo resolver.
    expect(new JucespNireSocioDiretaFonte)->toBeInstanceOf(JucespNireSocioFonte::class);
});
