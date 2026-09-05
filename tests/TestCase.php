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
    }
}
