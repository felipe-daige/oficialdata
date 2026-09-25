<?php

namespace App\Services\Asaas;

use RuntimeException;

/** A guia não foi paga porque a conferência antes do pagamento reprovou. Nenhum dinheiro saiu. */
class GuiaRecusada extends RuntimeException {}
