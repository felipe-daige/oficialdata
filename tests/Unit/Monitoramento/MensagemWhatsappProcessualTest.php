<?php

use App\Support\Monitoramento\MensagemWhatsappProcessual;

function contextoAvisoWhats(array $extra = []): array
{
    return array_merge([
        'numero' => '5001619-10.2026.8.13.0460', 'categoria' => 'Demais novidades',
        'categoria_chave' => 'demais_novidades', 'tipo' => 'movimentacao',
        'ato' => 'Proferido despacho', 'ato_completo' => 'Proferido despacho de mero *expediente*',
        'data_ato' => '09/11/2026', 'classe' => 'Embargos à Execução Fiscal', 'origem' => 'TJMG',
        'partes' => [['rotulo' => 'Embargante', 'nome' => 'Fulano e mais 4']],
        'local' => '1ª Vara Cível · Ouro Fino · TJMG', 'tem_cliente' => false,
        'cliente' => 'Sem cliente vinculado', 'url' => 'https://x/app/processos/1',
    ], $extra);
}

// Formato aprovado pelo Felipe em 18/11/2026, por envio real: uma informação por linha, com rótulo.
test('aviso traz o ato em negrito e uma informação rotulada por linha', function () {
    expect(MensagemWhatsappProcessual::aviso(contextoAvisoWhats()))->toBe(implode("\n", [
        '*Proferido despacho de mero expediente*',
        '',
        '*Processo:* 5001619-10.2026.8.13.0460',
        '*Data:* 09/11/2026',
        '*Classe:* Embargos à Execução Fiscal',
        '*Tribunal:* TJMG',
        '',
        'Ver no OficialData:',
        'https://x/app/processos/1',
    ]));
});

test('aviso mostra tipo e cliente quando ha, e some com linha sem dado', function () {
    $texto = MensagemWhatsappProcessual::aviso(contextoAvisoWhats([
        'categoria_chave' => 'decisoes_sentencas', 'tem_cliente' => true, 'cliente' => 'Bim Ltda',
        'data_ato' => null, 'classe' => null,
    ]));

    expect($texto)->toContain("*Proferido despacho de mero expediente*\n*Tipo:* Decisão ou sentença\n")
        ->toContain('*Cliente:* Bim Ltda')
        ->not->toContain('*Data:*')->not->toContain('*Classe:*')
        ->not->toContain('Embargante')->not->toContain('Vara');
});

test('resumo lista um bloco por novidade, conta e corta em cinco', function () {
    $itens = array_map(fn ($i) => contextoAvisoWhats(['ato_completo' => 'Ato '.$i,
        'numero' => $i <= 4 ? '5001619-10.2026.8.13.0460' : '1023082-26.2026.8.13.0024']), range(1, 7));
    $texto = MensagemWhatsappProcessual::resumo($itens, 'https://x/app/processos');

    expect($texto)->toStartWith("7 novidades em 2 processos\n\n*Ato 1*\n*Processo:* 5001619-10.2026.8.13.0460\n*Data:* 09/11/2026\n")
        ->toContain('*Ato 5*')->not->toContain('*Ato 6*')
        ->toContain('+ 2 novidades no acervo')
        ->toEndWith("Ver todos no OficialData:\nhttps://x/app/processos");
});

test('nenhuma mensagem de processo usa travessao', function () {
    $itens = [contextoAvisoWhats(['categoria_chave' => 'intimacoes_prazos', 'tem_cliente' => true, 'cliente' => 'X'])];

    expect(MensagemWhatsappProcessual::aviso($itens[0]))->not->toContain('—')
        ->and(MensagemWhatsappProcessual::resumo($itens, 'u'))->not->toContain('—');
});
