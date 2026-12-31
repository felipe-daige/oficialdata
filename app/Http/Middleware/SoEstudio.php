<?php

namespace App\Http\Middleware;

use App\Support\AccountContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Perfil `estudio` (Felipe, 30/12/2026): a pessoa usa só o Estúdio, sem ser admin. As telas antigas
 * levam ao Início do Estúdio.
 *
 * Só a tela aberta no navegador desvia: o Estúdio usa os mesmos endereços por fetch, com
 * `?estudio=1`, e nas sub-rotas (downloads, comprovantes, gavetas), que seguem passando. É
 * arrumação de caminho, não segurança: os dados são os da própria conta.
 */
class SoEstudio
{
    private const TELAS_ANTIGAS = [
        'app/dashboard', 'app/consultas', 'app/consulta/historico', 'app/consultas/vencimentos',
        'app/investigacao', 'app/bens', 'app/relatorios', 'app/relatorios/historico',
        'app/processos', 'app/processos/acervo', 'app/processos/avisos', 'app/processos/radar',
        'app/prazos', 'app/oab', 'app/vigilancia', 'app/monitoramento', 'app/calculos',
        'app/atualizacao-judicial', 'app/custo-processo', 'app/tarefas', 'app/mensagens',
        'app/clientes', 'app/participantes', 'app/arquivos', 'app/alertas', 'app/assistente',
        'app/minha-empresa', 'app/perfil', 'app/perfil/configuracoes', 'app/perfil/equipe',
        'app/perfil/privacidade', 'app/saldo', 'app/planos', 'app/suporte', 'app/apis',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $ator = app()->bound(AccountContext::class) ? app(AccountContext::class)->actor() : $request->user();

        if ($ator?->soEstudio()
            && $request->isMethod('GET')
            && ! $request->ajax()
            && ! $request->expectsJson()
            // fetch e iframe do Estúdio dizem outro destino; navegador sem o cabeçalho conta como tela.
            && $request->header('Sec-Fetch-Dest', 'document') === 'document'
            && ! $request->boolean('estudio')
            && $request->is(...self::TELAS_ANTIGAS)) {
            return redirect()->to(AccountContext::ROTA_ESTUDIO);
        }

        return $next($request);
    }
}
