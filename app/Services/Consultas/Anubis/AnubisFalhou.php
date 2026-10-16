<?php

namespace App\Services\Consultas\Anubis;

/** Qualquer falha ao obter o passaporte do Anubis. A mensagem vai para log e alerta ao admin. */
class AnubisFalhou extends \RuntimeException {}
