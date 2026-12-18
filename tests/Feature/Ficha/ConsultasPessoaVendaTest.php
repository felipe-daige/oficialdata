<?php

use App\Services\Ficha\Motor\MotorRelatorios;
use App\Support\Ficha\CoberturaFicha;
use App\Support\Ficha\DocumentosFicha;
use App\Support\Ficha\DocumentosFichaPagina;

/* Consultas avulsas de pessoa na Ficha (entrega 2 da ficha da pessoa): o preço e onde vende saem de
 * `consultas_pessoa` nas opções da API; sem preço, a consulta some do catálogo. */

const PESSOA_HOST = 'https://fichadoimovel.com.br';

const CONSULTAS_PESSOA = ['certidao-trabalhista', 'certidao-civel-tj', 'certidao-justica-federal', 'protestos', 'debitos-federais', 'dividas', 'sancoes', 'processos', 'endereco-recente',
    'contatos-enderecos', 'endereco-completo', 'cpf-pelo-nome', 'empresas-socio'];

function opcoesPessoaFicha(array $mapa, array $tribunais = []): void
{
    $motor = Mockery::mock(MotorRelatorios::class);
    $motor->shouldReceive('opcoes')->andReturn(['cidades_iptu' => [], 'precos_por_uf' => [], 'escritura_ufs' => [], 'vigia_ufs' => [],
        'consultas_pessoa' => $mapa, 'consultas_pessoa_tribunais' => $tribunais]);
    app()->instance(MotorRelatorios::class, $motor);
    // O preço é lido uma vez por requisição: o teste que troca as opções no meio começa outra.
    app()->forgetScopedInstances();
}

it('as 12 consultas de pessoa ficam no catálogo, com o preço das opções', function () {
    opcoesPessoaFicha(['certidao-trabalhista' => ['SP' => ['PF' => 4.9, 'PJ' => 4.9], 'MG' => ['PF' => null, 'PJ' => 3.9]]]);
    $d = DocumentosFicha::buscar('certidao-trabalhista');

    expect($d['campos'])->toBe('consulta-pessoa')->and($d['disponivel'])->toBeTrue()->and($d['cartorio'])->toBeFalse()
        ->and(DocumentosFicha::vende($d))->toBeTrue()
        ->and(DocumentosFicha::aPartirDe('certidao-trabalhista'))->toBe(3.9)
        ->and(DocumentosFicha::precoPessoa('certidao-trabalhista', 'MG', 'PF'))->toBeNull()
        ->and(DocumentosFicha::precoPessoa('certidao-trabalhista', 'SP', 'PF'))->toBe(4.9)
        ->and(DocumentosFicha::vende(DocumentosFicha::buscar('processos')))->toBeFalse()
        ->and(DocumentosFicha::produtos())->toContain('documento-certidao-trabalhista', 'documento-processos')
        ->and(DocumentosFichaPagina::GRUPOS['Consultas da pessoa'])->toBe(CONSULTAS_PESSOA)
        ->and(CoberturaFicha::de('certidao-trabalhista')['atende'])->toBe(['MG', 'SP']);
    foreach (CONSULTAS_PESSOA as $slug) {
        $p = DocumentosFichaPagina::de($slug);
        expect(DocumentosFicha::buscar($slug)['campos'])->toBe('consulta-pessoa')->and($p['grupo'])->toBe('Consultas da pessoa')
            ->and($p['ficha'])->toBe($slug === 'empresas-socio' ? null : 'posso-comprar')
            ->and(json_encode([$p, DocumentosFicha::buscar($slug)], JSON_UNESCAPED_UNICODE))->not->toContain('—');
    }
});

it('sem o mapa nas opções, nenhuma consulta de pessoa vende e o resto segue', function () {
    opcoesPessoaFicha([]);

    foreach (CONSULTAS_PESSOA as $slug) {
        expect(DocumentosFicha::vende(DocumentosFicha::buscar($slug)))->toBeFalse();
    }
    expect(DocumentosFicha::vende(DocumentosFicha::buscar('pesquisa-previa')))->toBeTrue();
});

it('página da consulta de pessoa abre só se vende', function () {
    opcoesPessoaFicha(['certidao-trabalhista' => ['SP' => ['PF' => 4.9, 'PJ' => 4.9]]]);
    $html = $this->get(PESSOA_HOST.'/documentos/certidao-trabalhista')->assertOk()
        ->assertSee('Consultas da pessoa')->assertSee('Certidão trabalhista')->assertSee('O preço aparece antes do Pix.')->getContent();

    expect($html)->not->toContain('—');
    $this->get(PESSOA_HOST.'/documentos/processos')->assertNotFound();
});

it('o início mostra numa aba própria só as consultas de pessoa que vendem', function () {
    opcoesPessoaFicha(['protestos' => ['SP' => ['PF' => 9.9, 'PJ' => 9.9]]]);
    $html = $this->get(PESSOA_HOST.'/')->assertOk()->getContent();
    preg_match('#<section[^>]*id="documentos".*?</section>#s', $html, $secao);

    expect($secao[0])->toContain('/documentos/protestos')->not->toContain('/documentos/processos')
        ->and(substr_count($secao[0], 'name="fi-catalogo"'))->toBe(4)->and($secao[0])->toContain('Pessoa');

    opcoesPessoaFicha([]);
    preg_match('#<section[^>]*id="documentos".*?</section>#s', $this->get(PESSOA_HOST.'/')->assertOk()->getContent(), $semPessoa);
    expect(substr_count($semPessoa[0], 'name="fi-catalogo"'))->toBe(3)->and($semPessoa[0])->not->toContain('Consultas da pessoa');
});

it('processos: busca nacional, com o prazo, o aviso da primeira página e a lista de tribunais', function () {
    opcoesPessoaFicha(['processos' => array_fill_keys(['SP', 'RS', 'AC'], ['PF' => 4.9, 'PJ' => 4.9])], ['PF' => 1, 'PJ' => 2, 'linhas' => [
        ['uf' => 'SP', 'estado' => 'São Paulo', 'tribunal' => 'TJSP', 'pf' => true, 'pj' => true],
        ['uf' => 'RS', 'estado' => 'Rio Grande do Sul', 'tribunal' => 'TRF4', 'pf' => false, 'pj' => true],
    ]]);
    $html = $this->get(PESSOA_HOST.'/documentos/processos')->assertOk()
        ->assertSee('em todo o Brasil')->assertSee('Costuma sair em cerca de meia hora.')
        ->assertSee('lista todos os tribunais consultados')
        ->assertSee('Tribunais pesquisados')->assertSee('1 tribunal para pessoa física e 2 para empresa')
        ->assertSee('São Paulo')->assertSee('TJSP')->assertSee('TRF4 (só empresa)')
        ->assertDontSee('Você escolhe o estado no pedido')->assertDontSee('O estado da consulta')->getContent();
    expect($html)->not->toContain('no PR, SC, RS e MG')->not->toContain('—');
});

it('apresenta a certidão federal unificada sem pedir estado', function () {
    config(['app.ficha_compra' => true]);
    opcoesPessoaFicha(['certidao-justica-federal' => ['SP' => ['PF' => 4.9, 'PJ' => 4.9]]]);
    $url = PESSOA_HOST.'/documentos/certidao-justica-federal';
    $this->get($url)->assertOk()->assertSee('todas as regiões')->assertDontSee('O estado da consulta');
    $this->get($url.'/pedir')->assertOk()->assertSee('Consulta nacional')->assertDontSee('name="uf"', false);
});
