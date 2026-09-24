<?php

use App\Services\Correcao\SidraClient;
use Illuminate\Support\Facades\Http;

// Resposta real do SIDRA (tabela 1737, variável 2266), recortada: a 1ª linha é o CABEÇALHO,
// não um dado — e `V` vem como string.
function respostaSidraIpca(array $linhas): array
{
    $cabecalho = ['NC' => 'Nível Territorial (Código)', 'V' => 'Valor', 'D3C' => 'Mês (Código)', 'D3N' => 'Mês'];

    return array_merge([$cabecalho], array_map(fn ($l) => [
        'NC' => '1', 'MN' => 'Número-índice', 'V' => $l[1], 'D2C' => '2266', 'D3C' => $l[0], 'D3N' => $l[0],
    ], $linhas));
}

it('lê o número-índice do IPCA no SIDRA, pulando o cabeçalho', function () {
    Http::fake(['apisidra.ibge.gov.br/*' => Http::response(respostaSidraIpca([
        ['202608', '7633.2300000000000'],
        ['202607', '7657.7300000000000'],
    ]))]);

    $pontos = (new SidraClient)->buscarSerie('ipca');

    expect($pontos)->toBe([
        ['mes' => '2026-07-01', 'valor' => 7657.73],
        ['mes' => '2026-08-01', 'valor' => 7633.23],
    ]);

    Http::assertSent(fn ($r) => str_contains($r->url(), '/values/t/1737/n1/all/v/2266/p/all'));
});

it('descarta mês sem valor publicado ("..." / "-")', function () {
    Http::fake(['apisidra.ibge.gov.br/*' => Http::response(respostaSidraIpca([
        ['202607', '7657.73'],
        ['202608', '...'],
    ]))]);

    expect((new SidraClient)->buscarSerie('ipca'))->toBe([['mes' => '2026-07-01', 'valor' => 7657.73]]);
});

it('falha alto quando o SIDRA responde erro, para o repositório cair na reserva', function () {
    Http::fake(['apisidra.ibge.gov.br/*' => Http::response('Tabela inexistente', 500)]);

    (new SidraClient)->buscarSerie('ipca');
})->throws(RuntimeException::class);

it('falha alto quando a série vem vazia, em vez de cachear série nenhuma', function () {
    Http::fake(['apisidra.ibge.gov.br/*' => Http::response(respostaSidraIpca([]))]);

    (new SidraClient)->buscarSerie('ipca');
})->throws(RuntimeException::class);

it('recusa índice que o SIDRA não serve', function () {
    (new SidraClient)->buscarSerie('igpm');
})->throws(InvalidArgumentException::class);
