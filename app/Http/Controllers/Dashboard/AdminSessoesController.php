<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Consultas\Saude\VerificacaoManual;
use App\Services\Rpa\PainelSessoes;
use Illuminate\Http\Request;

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

    /** Botão "Verificar agora": enfileira o teste da fonte; o resultado aparece ao recarregar. */
    public function verificar(Request $request, string $fonte, VerificacaoManual $verificacao)
    {
        $recusa = $verificacao->pedir($fonte, $request->user()?->id, $request->input('confirmado') === '1');

        return $recusa !== null
            ? back()->with('erro', $recusa)
            : back()->with('sucesso', "Verificação de {$fonte} pedida. Recarregue esta tela em cerca de 1 minuto para ver o resultado.");
    }
}
