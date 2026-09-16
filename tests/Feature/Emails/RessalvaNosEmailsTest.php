<?php

use App\Notifications\CertidaoProntaNotification;
use App\Notifications\ConsultaConcluidaNotification;
use App\Notifications\ConsultaPendenteResolvida;
use App\Notifications\ConsultaReexecutadaNotification;
use App\Support\Mail\Blocos;
use Illuminate\Notifications\AnonymousNotifiable;

/**
 * 🔴 Os QUATRO e-mails que entregam resultado levam a ressalva de leitura.
 *
 * Antes de 2026-09-16 nenhum levava: a ressalva morava só no card da vitrine. O pior era o de
 * certidão pronta, que estampava "Negativa · Nada consta contra o documento consultado na base do
 * órgão" em cartão grande — sobre uma certidão do TJMG que cobre UMA comarca. E-mail é o canal que
 * se encaminha e se arquiva.
 */
function htmlDoEmail($notificacao): string
{
    return (string) $notificacao->toMail(new AnonymousNotifiable)->render();
}

function loteComFontes(array $fontes): ConsultaConcluidaNotification
{
    return new ConsultaConcluidaNotification(123, [[
        'nome' => 'F. D. D. SERVICOS LTDA',
        'documento' => '63.112.970/0001-07',
        'fontes' => array_map(fn ($par) => ['chave' => $par[0], 'status' => $par[1], 'arquivo' => null], $fontes),
    ]]);
}

it('conclusão: a linha marca a ressalva e o bloco diz o alcance', function () {
    $html = htmlDoEmail(loteComFontes([['certidao_tjmg_civel', 'Negativa'], ['cnd_federal', 'Negativa']]));

    expect($html)->toContain("ver\u{00A0}ressalva")
        ->and($html)->toContain('Como ler estes resultados')
        ->and($html)->toContain('comarca pesquisada')
        ->and($html)->toContain('dentro do alcance');
});

it('conclusão: o assunto não arquiva "nada consta" seco quando há ressalva', function () {
    $com = loteComFontes([['certidao_tjmg_civel', 'Negativa']])->toMail(new AnonymousNotifiable)->subject;
    $sem = loteComFontes([['cnd_federal', 'Negativa']])->toMail(new AnonymousNotifiable)->subject;

    expect($com)->toContain('nada consta (com ressalvas)')
        ->and($sem)->toContain('nada consta')
        ->and($sem)->not->toContain('com ressalvas');
});

it('conclusão: lote sem fonte ressalvada não ganha bloco nem marca', function () {
    $html = htmlDoEmail(loteComFontes([['cnd_federal', 'Negativa']]));

    expect($html)->not->toContain('Como ler estes resultados')
        ->and($html)->not->toContain('ressalva');
});

it('conclusão: fonte INDISPONÍVEL não ganha ressalva sobre um documento que não existe', function () {
    $html = htmlDoEmail(loteComFontes([['certidao_tjrs_civel', 'INDISPONIVEL'], ['cnd_federal', 'Negativa']]));

    expect($html)->not->toContain('Como ler estes resultados');
});

it('🔴 certidão pronta: o cartão deixa de dizer "nada consta contra o documento"', function () {
    $html = htmlDoEmail(new CertidaoProntaNotification(
        'certidao_tjmg_civel', '63112970000107', 'Negativa', null, 'ABC-123', 123,
        ['razao_social' => 'F. D. D. SERVICOS LTDA', 'tipo_label' => 'Cível'],
    ));

    expect($html)->not->toContain('Nada consta contra o documento consultado')
        ->and($html)->toContain('dentro do alcance desta certidão')
        ->and($html)->toContain('Como ler esta certidão')
        ->and($html)->toContain('comarca pesquisada');
});

it('certidão pronta sem ressalva mantém a leitura de sempre', function () {
    $html = htmlDoEmail(new CertidaoProntaNotification(
        'cnd_federal', '63112970000107', 'Negativa', null, 'ABC-123', 123, [],
    ));

    expect($html)->toContain('Nada consta contra o documento consultado')
        ->and($html)->not->toContain('Como ler esta certidão');
});

it('pendente resolvida e reexecutada levam o mesmo bloco', function () {
    $item = [
        'fonte' => 'certidao_tjdft_criminal',
        'nome' => App\Support\NomeFonte::de('certidao_tjdft_criminal'),
        'documento' => '63112970000107',
        'status' => 'Negativa',
        'arquivo' => null,
    ];

    // O construtor da pendente lê o banco; o que se testa aqui é só o corpo do e-mail.
    $pendente = (new ReflectionClass(ConsultaPendenteResolvida::class))->newInstanceWithoutConstructor();
    $pendente->itens = [$item];
    $pendente->loteId = 123;

    foreach ([$pendente, new ConsultaReexecutadaNotification([$item], 123, 1.0)] as $notificacao) {
        $html = htmlDoEmail($notificacao);

        expect($html)->toContain("ver\u{00A0}ressalva")
            ->and($html)->toContain('Como ler estes resultados')
            ->and($html)->toContain('transitada em julgado');
    }
});

it('🔴 ficha: rótulo longo QUEBRA, curto não — senão o veredito sai da tela no celular', function () {
    $html = (string) Blocos::ficha([
        'Razão social' => 'F. D. D. SERVICOS LTDA',
        'Certidão Cível Estadual de Minas Gerais (TJMG, por comarca)' => 'Negativa',
    ], 'Teste');

    preg_match_all('#<td style="[^"]*">([^<]+)</td>#u', $html, $m, PREG_SET_ORDER);
    $estilo = collect($m)->mapWithKeys(fn ($x) => [html_entity_decode($x[1]) => $x[0]]);

    expect($estilo['Razão social'])->toContain('white-space: nowrap')
        ->and($estilo['Certidão Cível Estadual de Minas Gerais (TJMG, por comarca)'])->not->toContain('nowrap');
});
