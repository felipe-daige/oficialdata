<?php

namespace App\Services\Djen;

/**
 * O DJEN não respondeu depois das tentativas do `DjenClient`. É EXCEÇÃO, não página vazia: tratar
 * falha como fim de lista marcava o histórico como carregado pela metade (e para sempre).
 */
class DjenIndisponivel extends \RuntimeException {}
