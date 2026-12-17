<?php

namespace Tests;

use App\Services\Consultas\Saude\FonteSaudeService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * O mapa de saúde das fontes é memoizado NO PROCESSO (o cache é `database`, e uma leitura por
     * fonte era N+1 na vitrine). Em produção quem o invalida é `IntegracaoStatus`, a cada escrita.
     * Na suíte não existe escrita: o `RefreshDatabase` TRUNCA a tabela, e truncate não dispara
     * evento de model — o memo do teste anterior sobreviveria ao banco que o originou.
     */
    protected function setUp(): void
    {
        parent::setUp();

        FonteSaudeService::esquecerMemo();

        // 🔴 O app-test monta o `.env` de PRODUÇÃO na rede dos robôs: com o `RPA_TOKEN` real, toda
        // chamada que escapa do `Http::fake` é ato de verdade. Em 20/10/2026 um teste protocolou e
        // pagou R$ 177,04 no ONR. Token falso, mas não vazio: a fonte segue "configurada" e o robô
        // de produção responde `401`. Quem testa o token o redefine no próprio corpo.
        config()->set('rpa.token', 'token-da-suite-de-testes');

        // O .env de produção também escolhe o executor estadual. Cada teste que usa RPA
        // configura a URL explicitamente junto com o Http::fake.
        foreach (array_keys(config('rpa')) as $chave) {
            if (str_starts_with($chave, 'sefaz_')) {
                config()->set("rpa.{$chave}.base_url", '');
            }
        }

        // O token da IPRoyal também COMPRA proxy pela API de revenda, e o painel de provedores o lê
        // a cada render: vazio, o cartão usa o cálculo pela data e nenhum teste sai para a rede.
        // Quem testa a leitura da API o redefine junto com `Http::fake`.
        config()->set('provedores.iproyal.token', '');

        // Os mapas de cartório por conta guardam ids de PRODUÇÃO (101, 86), e na suíte os ids de
        // conta só crescem (a sequence não volta no rollback). Uma conta de teste que caía no 101
        // herdava a taxa combinada dele: era o vermelho intermitente do `PlanoIntegradorTest`
        // (08/12/2026). Quem testa a regra monta o próprio mapa; quem confere a config de produção
        // a lê do arquivo.
        config()->set('planos.onr.taxas_por_conta', []);
        config()->set('planos.onr.cota_sem_taxa_contas', []);
    }

    /**
     * `set_time_limit(120)` de um controller vale para a REQUISIÇÃO na web, mas aqui vale para o
     * processo do Pest inteiro: o teste do PDF do BI armava o relógio e outro teste, minutos depois,
     * morria com "Maximum execution time", derrubando a suíte em paralelo (02/12/2026).
     */
    protected function tearDown(): void
    {
        set_time_limit(0);

        parent::tearDown();
    }
}
