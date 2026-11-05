<?php

namespace App\Http\Middleware;

use App\Models\AccountActivityLog;
use App\Support\AccountContext;
use App\Support\Breadcrumb;
use App\Support\TrilhaConta;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Trilha de uso da conta: quem abriu o quê, quem baixou o quê, quem foi barrado onde.
 *
 * Roda em `terminate()` — a gravação acontece DEPOIS da resposta sair (no FPM, depois do
 * `fastcgi_finish_request`), então a trilha não entra no tempo de página. Pelo mesmo motivo
 * tudo aqui é best-effort dentro de `try/catch`: auditoria que derruba requisição é pior do
 * que auditoria com buraco.
 *
 * Fica ANTES do `EnforceAccountAccess` na pilha de propósito: o 403 é justamente o evento
 * que o gestor precisa ver ("o Fulano está batendo em Clearance todo dia"), e middleware que
 * roda depois do abort nunca veria a tentativa. `terminate` é chamado mesmo assim.
 *
 * O que NÃO entra (senão a trilha vira log de rede e some o que importa):
 * - polling e SSE (progresso, stream, saldo, contadores) — dezenas por minuto, nenhum ato;
 * - prefetch do SPA (`X-SPA-Prefetch`) — passar o mouse por cima de um link não é visitar,
 *   e o `spa.js` faz prefetch no hover com headers idênticos aos da navegação real;
 * - a mesma página repetida dentro de 5 min pela mesma pessoa — F5 e volta do navegador;
 * - as rotas de equipe, que já gravam evento próprio, mais rico, pelo `AccountService::log`.
 */
class RegistrarAtividadeConta
{
    /** Janela de deduplicação de página, em segundos. */
    private const JANELA_REPETICAO = 300;

    /**
     * Trechos de CAMINHO que são conversa de máquina, não navegação. Casados por
     * `str_contains` sobre o path — cobre variações por id sem virar lista de rotas.
     */
    private const CAMINHOS_MUDOS = [
        '/progresso', '/stream', '/balance', '/saldo/balance', '/todos-ids',
        '/precheck', '/calcular-custo', '/status', '/contador', '/ping',
        '/csrf-token', '/autocomplete', '/buscar-cnpj', '/sugestoes',
        // Telemetria do analista de uso: um POST por navegação e outro a cada troca de aba. Sem
        // isto, cada beacon virava `ACAO` na trilha (a dedupe de 5 min só vale para `PAGINA`) e
        // oito "Eventos uso" enchiam o `trilhaRecente` de `/app/equipe`, que é tela de CLIENTE —
        // a atividade real da equipe saía do painel. Medido em produção em 05/11/2026.
        '/eventos-uso',
    ];

    /** Prefixos de NOME de rota cuja ESCRITA já é gravada com mais contexto em outro lugar. */
    private const ROTAS_COM_TRILHA_PROPRIA = ['app.equipe.'];

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            $this->registrar($request, $response);
        } catch (\Throwable $e) {
            // Silencioso de propósito: ver docblock.
        }
    }

    private function registrar(Request $request, Response $response): void
    {
        if (! app()->bound(AccountContext::class) || ! $request->is('app/*', 'consultas')) {
            return;
        }

        if ($request->headers->get('X-SPA-Prefetch') === '1') {
            return;
        }

        $metodo = $request->method();
        if (in_array($metodo, ['HEAD', 'OPTIONS'], true)) {
            return;
        }

        $caminho = '/'.ltrim($request->path(), '/');
        foreach (self::CAMINHOS_MUDOS as $trecho) {
            if (str_contains($caminho, $trecho)) {
                return;
            }
        }

        // Só as ESCRITAS de equipe são puladas: elas já gravam um evento próprio, com o
        // e-mail e o papel envolvidos. O GET da tela continua entrando — abrir a trilha da
        // equipe é navegação como qualquer outra, e sumir com ela deixaria justamente a tela
        // de auditoria fora da auditoria.
        $rota = (string) optional($request->route())->getName();
        if ($metodo !== 'GET') {
            foreach (self::ROTAS_COM_TRILHA_PROPRIA as $prefixo) {
                if ($rota !== '' && str_starts_with($rota, $prefixo)) {
                    return;
                }
            }
        }

        $status = $response->getStatusCode();
        $acao = $this->classificar($request, $response, $metodo, $status);
        if ($acao === null) {
            return;
        }

        $context = app(AccountContext::class);

        // Página repetida na janela curta é a MESMA visita (F5, voltar, reabrir aba). O
        // `Cache::add` é atômico: só o primeiro da janela grava.
        if ($acao === TrilhaConta::PAGINA) {
            $chave = 'trilha:'.$context->account()->id.':'.$context->actor()->id.':'.md5($caminho);
            if (! Cache::add($chave, 1, self::JANELA_REPETICAO)) {
                return;
            }
        }

        AccountActivityLog::create([
            'account_id' => $context->account()->id,
            'actor_user_id' => $context->actor()->id,
            'acao' => $acao,
            'detalhes' => array_filter([
                'metodo' => $metodo,
                'caminho' => $caminho,
                'rota' => $rota ?: null,
                'titulo' => $this->titulo($acao, $caminho, $rota),
                'arquivo' => $acao === TrilhaConta::DOWNLOAD ? $this->nomeDoArquivo($response) : null,
                'status' => $status !== 200 ? $status : null,
                'agente' => Str::limit((string) $request->userAgent(), 180, ''),
            ], fn ($v) => $v !== null && $v !== ''),
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);
    }

    private function classificar(Request $request, Response $response, string $metodo, int $status): ?string
    {
        if ($status === 403) {
            return TrilhaConta::NEGADO;
        }

        if ($status >= 400) {
            return null; // 404/419/422/500 são defeito ou validação, não ato do usuário.
        }

        if ($this->ehDownload($response)) {
            return TrilhaConta::DOWNLOAD;
        }

        if ($metodo !== 'GET') {
            return TrilhaConta::ACAO;
        }

        return $this->ehHtml($response) ? TrilhaConta::PAGINA : null;
    }

    /**
     * Download é o `Content-Disposition: attachment` — vale para PDF do dompdf, XLSX, ZIP e
     * para o `Storage::download` dos comprovantes, que responde `StreamedResponse`. Olhar a
     * extensão da URL não serviria: quase nenhuma rota de export tem extensão no caminho.
     */
    private function ehDownload(Response $response): bool
    {
        $disposition = (string) $response->headers->get('Content-Disposition');

        return str_contains(strtolower($disposition), 'attachment')
            || ($response instanceof BinaryFileResponse && $disposition !== '');
    }

    private function ehHtml(Response $response): bool
    {
        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            return false;
        }

        return str_contains(strtolower((string) $response->headers->get('Content-Type')), 'text/html');
    }

    private function nomeDoArquivo(Response $response): ?string
    {
        $disposition = (string) $response->headers->get('Content-Disposition');

        if (preg_match('/filename\*?=(?:UTF-8\'\')?"?([^";]+)"?/i', $disposition, $m) === 1) {
            return rawurldecode(trim($m[1]));
        }

        return null;
    }

    /**
     * Nome humano da tela. Vem do catálogo do Ctrl+K via `Breadcrumb` — a MESMA fonte da
     * topbar, nunca uma segunda tabela "caminho → nome" (CLAUDE.md). Resolver aqui, e não na
     * leitura, é o que faz o rótulo refletir o destino de quem andou: `Breadcrumb::registro()`
     * é gateado por `auth()->user()`, e dentro de `/app` esse é o dono da conta.
     */
    private function titulo(string $acao, string $caminho, string $rota): ?string
    {
        if ($acao === TrilhaConta::ACAO || $acao === TrilhaConta::DOWNLOAD) {
            return $this->tituloDaAcao($rota, $caminho);
        }

        $trilha = collect(Breadcrumb::trilha($caminho))
            ->pluck('rotulo')
            ->reject(fn ($r) => $r === 'Home')
            ->filter()
            ->values();

        return $trilha->isEmpty() ? null : $trilha->implode(' › ');
    }

    /**
     * Escrita não tem entrada no catálogo (o Ctrl+K só lista destino de GET), então o nome
     * sai do NOME DA ROTA, que já é vocabulário do projeto: `app.consulta.executar` vira
     * "Consulta · executar". Melhor um nome derivado e sempre presente do que um mapa manual
     * que nasce incompleto e envelhece a cada rota nova.
     */
    private function tituloDaAcao(string $rota, string $caminho): string
    {
        if ($rota === '') {
            return $caminho;
        }

        $partes = array_values(array_filter(explode('.', $rota), fn ($p) => $p !== 'app'));

        return ucfirst(str_replace(['-', '_'], ' ', implode(' · ', $partes)));
    }
}
