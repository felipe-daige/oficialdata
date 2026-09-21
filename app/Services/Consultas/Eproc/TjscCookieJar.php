<?php

namespace App\Services\Consultas\Eproc;

use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Cookie\SetCookie;

/** Compatibilidade com os nomes de sessão observados no TJSC em 2026-09-20. */
class TjscCookieJar extends CookieJar
{
    public function setCookie(SetCookie $cookie): bool
    {
        if ($cookie->getDomain() === 'eprocwebcon.tjsc.jus.br'
            && in_array($cookie->getName(), ['/consulta1g/', '/consulta2g/'], true)) {
            $cookie = new class($cookie->toArray()) extends SetCookie
            {
                public function validate()
                {
                    // Só o nome excepcional é tolerado. Valor, domínio, expiração,
                    // Secure e Path continuam sujeitos às regras do Guzzle.
                    $dados = $this->toArray();
                    $dados['Name'] = 'tjsc_session';

                    return (new SetCookie($dados))->validate();
                }
            };
        }

        return parent::setCookie($cookie);
    }
}
