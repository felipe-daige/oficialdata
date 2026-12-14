<?php

namespace App\Http\Middleware;

use App\Support\AccountContext;
use App\Support\ModuloRotas;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceAccountAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if ((! $request->is('app/*', 'consultas') && ! $request->routeIs('portal.api.*')) || ! app()->bound(AccountContext::class)) {
            return $next($request);
        }

        $context = app(AccountContext::class);
        $name = (string) optional($request->route())->getName();

        // Os painéis internos OficialData têm autorização própria pelo ator real (EnsureAdmin,
        // EnsureMarketing). Marketing entra aqui pelo mesmo motivo do admin, e mais um: o
        // funcionário também é dono de uma conta comum, e é o papel DELA que o gate de módulo
        // leria — inclusive o `isReadOnly()` lá embaixo, que engoliria o registro de contato.
        if (str_starts_with($name, 'app.admin.') || str_starts_with($name, 'app.marketing.')) {
            return $next($request);
        }

        if ($this->isBillingRoute($name) && ! $context->isOwner()) {
            return $this->deny($request, 'Somente o dono da conta pode acessar cobrança, saldo e assinatura.');
        }

        if (str_starts_with($name, 'app.equipe.') && ! $context->canManageTeam()) {
            return $this->deny($request, 'Seu papel não permite gerenciar a equipe.');
        }

        if (str_starts_with($name, 'app.minha-empresa.') && ! $context->canManageTeam()) {
            return $this->deny($request, 'Seu papel não permite alterar os dados ou certificado da conta.');
        }

        // Basta UM dos módulos que alcançam a rota (ver ModuloRotas::MODULOS_ALTERNATIVOS).
        $modulos = ModuloRotas::modulosParaNome($name);
        $module = $modulos[0] ?? null;
        $permitido = $modulos === [] || array_filter($modulos, fn ($m) => $context->permits($m)) !== [];

        if (! $permitido) {
            // O dashboard é o destino padrão de login, do aceite de convite e da logo. Quem
            // não tem `painel` chegaria aqui por inércia, não por navegação — mandar pra
            // primeira tela que ele abre é mais honesto do que devolver 403 sem saída.
            if ($module === 'painel' && $this->isEntryPoint($request, $name)) {
                return redirect($context->rotaInicial());
            }

            return $this->deny($request, 'Você não tem permissão para acessar este módulo.');
        }

        // Completar os próprios dados não altera a conta compartilhada. ResolveAccountContext
        // mantém o ator autenticado nesta rota; a conferência protege contra regressão no swap.
        $editaProprioPerfil = $name === 'app.perfil.update'
            && $request->isMethod('PATCH')
            && (int) $request->user()?->id === (int) $context->actor()->id;

        // Confirmar o PRÓPRIO celular/e-mail também não altera a conta, e sem isto o membro de
        // leitura travado pela verificação de contato ficaria sem saída (403 no envio do código).
        // docs/plataforma/verificacao-celular.md
        $confirmaProprioContato = $request->routeIs('app.verificar-contato.*', 'verification.send');

        if ($context->isReadOnly() && ! $editaProprioPerfil && ! $confirmaProprioContato && ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $this->deny($request, 'Seu acesso é somente para leitura.');
        }

        return $next($request);
    }

    private function isBillingRoute(string $name): bool
    {
        foreach ([
            'app.planos', 'app.faixa-comercial', 'app.checkout', 'app.saldo',
            'app.pagamento.', 'app.assinatura.', 'app.recarga.',
            'portal.api.saldo', 'portal.api.checkout', 'portal.api.pagamento.', 'portal.api.recarga.',
        ] as $prefix) {
            if ($name === $prefix || str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Entrada por inércia (login, convite, logo), não navegação deliberada.
     *
     * Vale também para requisição AJAX: a navegação do SPA é um fetch, e ele já reconcilia
     * redirect do servidor (`resposta.redirected`, mesmo caminho dos 301 de /app/clearance e
     * /app/consulta/painel). Excluir AJAX aqui deixava o beco de pé justamente no clique — só
     * a URL digitada à mão escapava. A subrota de dados tem OUTRO nome de rota
     * (`app.dashboard.busca`), então continua 403 sem depender disto.
     */
    private function isEntryPoint(Request $request, string $name): bool
    {
        return $name === 'dashboard' && $request->isMethod('GET');
    }

    private function deny(Request $request, string $message): Response
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => false, 'message' => $message], 403);
        }

        abort(403, $message);
    }
}
