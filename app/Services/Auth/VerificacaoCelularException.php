<?php

namespace App\Services\Auth;

use RuntimeException;

/** Recusa de envio do código de celular; a mensagem vai direto para a tela. */
class VerificacaoCelularException extends RuntimeException {}
