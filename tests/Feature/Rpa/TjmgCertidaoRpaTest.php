<?php

use App\Services\Rpa\EstadoLeitura;
use App\Services\Rpa\RpaClient;
use App\Support\ComarcaTjmg;
use Illuminate\Support\Facades\Http;

/**
 * Certidão do TJMG pelo RUPE — o lado Laravel do alvo 2 do RPA.
 *
 * Nenhum teste aqui toca no tribunal. O que se prende:
 *
 *  1. **A trava é de ATO, não de dinheiro.** A origem é gratuita, mas protocolar abre uma
 *     solicitação real num tribunal assinada em nome de uma pessoa nossa, e põe um servidor público
 *     a trabalhar. Travada, a chamada NEM SAI — é o mesmo desenho da trava do ONR, e pelo mesmo
 *     motivo: uma trava só fica a uma linha de distância de um acidente.
 *  2. **O andamento NÃO é travado** — perguntar como está um pedido que já existe não cria nada.
 *  3. **O solicitante nunca viaja no corpo.** Quem assina perante o tribunal é config do container
 *     (decisão de produto de 2026-08-27, §7 do SDD); mandar daqui abriria a porta para assinar em
 *     nome de qualquer um.
 *  4. **A comarca vai como id interno do TJMG**, que não é alfabético nem IBGE.
 */
beforeEach(function () {
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.token', 'token-de-teste');
    config()->set('rpa.tjmg.permitir_protocolo', false);
});

it('com a trava ligada a chamada nem sai', function () {
    Http::fake();

    $r = (new RpaClient)->tjmgIniciarCertidao([
        'nomePesquisado' => 'FULANO DE TAL',
        'documento' => '11144477735',
        'natureza' => 'CIVEL',
        'comarcaId' => 30,
    ], 'token-do-captcha');

    expect($r['estado'])->toBe(EstadoLeitura::FALHA->value)
        ->and($r['codigo'])->toBe('TJMG_PROTOCOLO_TRAVADO');

    Http::assertNothingSent();
});

it('destravada, protocola pela rota certa e sem mandar o solicitante', function () {
    config()->set('rpa.tjmg.permitir_protocolo', true);

    Http::fake([
        'rpa:3000/tjmg/certidao/iniciar' => Http::response([
            'estado' => 'SUCESSO',
            'sessao' => 'sessao-1',
            'texto' => 'Código enviado',
        ]),
    ]);

    $r = (new RpaClient)->tjmgIniciarCertidao([
        'nomePesquisado' => 'FULANO DE TAL',
        'documento' => '11144477735',
        'natureza' => 'CRIMINAL',
        'comarcaId' => ComarcaTjmg::porSlug('belo-horizonte')['id'],
    ], 'token-do-captcha');

    expect($r['estado'])->toBe(EstadoLeitura::SUCESSO->value)
        ->and($r['sessao'])->toBe('sessao-1');

    Http::assertSent(function ($req) {
        $d = $req->data();

        return str_ends_with($req->url(), '/tjmg/certidao/iniciar')
            && $d['captchaToken'] === 'token-do-captcha'
            && $d['natureza'] === 'CRIMINAL'
            // 🔴 o solicitante é do container, nunca do corpo
            && ! array_key_exists('cpfSolicitante', $d)
            && ! array_key_exists('nomeSolicitante', $d)
            && ! array_key_exists('email', $d);
    });
});

it('o andamento nao e travado: perguntar nao cria nada', function () {
    Http::fake([
        'rpa:3000/tjmg/certidao/andamento' => Http::response([
            'estado' => 'SUCESSO',
            'numeroSolicitacao' => '201909040006157746',
            'texto' => 'Situação: Solicitada',
        ]),
    ]);

    $r = (new RpaClient)->tjmgAndamentoCertidao('201909040006157746', 'token-do-captcha');

    expect($r['estado'])->toBe(EstadoLeitura::SUCESSO->value);
    Http::assertSentCount(1);
});

it('a comarca viaja como id interno do TJMG, que nao e alfabetico', function () {
    // Medido no `<select>` da origem: ABAETÉ é 7 e ABRE CAMPO é 1.
    expect(ComarcaTjmg::porSlug('abaete')['id'])->toBe(7)
        ->and(ComarcaTjmg::porSlug('abre-campo')['id'])->toBe(1)
        ->and(ComarcaTjmg::todas())->toHaveCount(298);
});

it('a acao do captcha espelha a medida na origem', function () {
    // 🔴 `acao` é assinada dentro do token do v3: valor diferente do que a origem espera é recusado
    // parecendo "token inválido". Espelha `docker/rpa/seletores.json` (alvos.tjmg.captcha).
    expect(config('rpa.tjmg.captcha.acao'))->toBe('submit')
        ->and(config('rpa.tjmg.captcha.sitekey'))->toBe('6LeQY7AUAAAAAEfngXYog4Pmim0eNDxc8kvhHfQy');
});

it('a tela promete DIAS UTEIS, nunca 48 horas', function () {
    // A cartilha da Corregedoria manda o sistema calcular 2 DIAS ÚTEIS, e o servidor pode
    // prorrogar. Prometer "48h" numa sexta-feira seria mentir.
    expect(config('rpa.tjmg.prazo_dias_uteis'))->toBe(2)
        ->and(config('rpa.tjmg.documento_expira_dias'))->toBe(90);
});
