<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** Consulta complementar por classe; não afirma carteira integral nem fornece movimentos. */
class TjbaCarteiraFalenciasCnpjFonte extends TjbaCarteiraCnpjFonte
{
    public function chave(): string
    {
        return 'tjba_carteira_falencias_cnpj';
    }

    public function sistema(): string
    {
        return 'certidao_falencias';
    }

    public function params(array $alvo): array
    {
        return array_replace(parent::params($alvo), ['modelo' => '4']);
    }

    protected function descricaoEscopo(): string
    {
        return 'recuperação judicial, falência e concordata de primeiro grau';
    }
}
