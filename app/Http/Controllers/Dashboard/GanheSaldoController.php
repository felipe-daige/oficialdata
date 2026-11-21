<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Http\Requests\EnviarBonusQualificacaoRequest;
use App\Services\Comercial\BonusQualificacaoRecusado;
use App\Services\Comercial\BonusQualificacaoService;
use App\Support\TrialOferta;
use Illuminate\Http\Request;

/**
 * Bônus de qualificação — formulário e acompanhamento (docs/produtos/bonus-qualificacao.md).
 * Rota `app.saldo.bonus*`: o `EnforceAccountAccess` já a trata como cobrança (só o dono).
 */
class GanheSaldoController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    private const VIEW = 'autenticado.saldo.bonus';

    public function __construct(private BonusQualificacaoService $bonus) {}

    public function show(Request $request)
    {
        $dono = $request->user()->accountOwner();
        $data = [
            'qualificacao' => $this->bonus->daConta($dono),
            'elegivel' => $this->bonus->elegivel($dono),
            'emailConfirmado' => $dono->hasVerifiedEmail(),
            // Trial exige celular confirmado mesmo com a trava desligada (docs/plataforma/verificacao-celular.md).
            'celularConfirmado' => $dono->telefone_verificado_em !== null,
            'perguntas' => (array) config('bonus_qualificacao.perguntas'),
            'secoes' => (array) config('bonus_qualificacao.secoes'),
            'horarios' => (array) config('bonus_qualificacao.reuniao_horarios'),
            'janelaReuniao' => EnviarBonusQualificacaoRequest::janelaReuniao(),
            'valorFormulario' => (float) config('bonus_qualificacao.valor_formulario'),
            'tetoAtendimento' => (float) config('bonus_qualificacao.teto_atendimento'),
            'maximo' => TrialOferta::maximo(),
            'validoAte' => $dono->bonus_expira_em,
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view(self::VIEW, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => self::VIEW], $data));
    }

    public function enviar(EnviarBonusQualificacaoRequest $request)
    {
        try {
            $q = $this->bonus->enviar($request->user()->accountOwner(), $request->respostas());
        } catch (BonusQualificacaoRecusado $e) {
            return $this->isAjaxRequest($request)
                ? response()->json(['success' => false, 'message' => $e->getMessage()], $e->status)
                : back()->withErrors(['bonus' => $e->getMessage()]);
        }

        $mensagem = 'Pedido de trial recebido. O administrador analisará suas respostas; o trial começa somente após a aprovação.';

        return $this->isAjaxRequest($request)
            ? response()->json(['success' => true, 'message' => $mensagem, 'redirect' => '/app/ganhe-saldo'])
            : redirect('/app/ganhe-saldo')->with('success', $mensagem);
    }
}
