<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;
use App\Services\Consultas\Eproc\TjtoTransporte;

/** TJTO consulta pública gov.br, contrato medido em docs/provedores/tjto-eproc/. */
class TjtoEprocSegundoGrauFonte extends EprocProcessosFonteBase implements FonteReconheceNumero
{
    public function chave(): string
    {
        return 'tjto_eproc_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'tjto';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Tocantins';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.27'];
    }

    public function grausAtendidos(): array
    {
        return [2];
    }

    public function reconheceNumero(string $numeroCnj, ?string $sistema = null): bool
    {
        $n = preg_replace('/\D/', '', $numeroCnj);

        return ($sistema === null || $sistema === 'eproc') && strlen($n) === 20 && substr($n, 13, 3) === '827';
    }

    public function pronta(): bool
    {
        return parent::pronta() && app(TjtoTransporte::class)->disponivel(2);
    }

    public function aceitaBuscaPorOab(): bool
    {
        return false;
    }
}
