<?php

namespace App\Services\Juris;

use RuntimeException;

/** O nó de jurisprudência não pôde responder: sem configuração, sem conexão, token recusado ou 5xx. */
class JurisIndisponivel extends RuntimeException {}
