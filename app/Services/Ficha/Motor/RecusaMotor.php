<?php

namespace App\Services\Ficha\Motor;

use RuntimeException;

/** A OficialData recusou o pedido de vez: tentar de novo dá na mesma. */
final class RecusaMotor extends RuntimeException {}
