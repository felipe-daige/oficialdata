<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Rpa\PainelSessoes;

/**
 * Console admin — sessões logadas, keep-alives, atendentes e Chromes do RPA, num lugar só.
 *
 * Existe porque o atendente do TJTO parou no reboot do host de 17/10/2026 e, com alerta e tudo,
 * ninguém soube a hora nem o comando para recuperar. Só leitura. Gate: EnsureAdmin na rota.
 * Docs: docs/plataforma/rpa/sessoes-logadas.md.
 */
class AdminSessoesController extends Controller
{
    use \App\Http\Controllers\Concerns\RespondeAdmin;

    public function __construct(private readonly PainelSessoes $painel) {}

    public function index()
    {
        return $this->adminView('autenticado.admin.sessoes.index', $this->painel->montar());
    }
}
