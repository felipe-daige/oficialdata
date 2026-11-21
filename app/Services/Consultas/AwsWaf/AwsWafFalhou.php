<?php

namespace App\Services\Consultas\AwsWaf;

/**
 * O passaporte do AWS WAF não saiu. `recuperavel = false` é o CAPTCHA de imagem (o TRT3): repetir
 * não muda o veredito — a consulta responde `retry` sem renovar a cada chamada.
 */
class AwsWafFalhou extends \RuntimeException
{
    public function __construct(string $mensagem, public readonly string $codigo = 'DESCONHECIDO', public readonly bool $recuperavel = true)
    {
        parent::__construct($mensagem);
    }
}
