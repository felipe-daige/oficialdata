<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\ConsumoApiService;
use App\Services\Api\TokenApiService;
use App\Services\Api\WebhookApiService;
use App\Services\Entitlements\EntitlementService;
use App\Support\AccountContext;
use App\Support\AcessoApi;
use App\Support\Api\EscoposApi;
use App\Support\ConfirmacaoSenha;
use App\Support\DataBr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Emissão e revogação dos tokens da API pública (`/app/apis/tokens`).
 *
 * 🔴 Só o DONO que passa no `AcessoApi` emite — assinatura Pro ou superior (Essencial não tem `api_tokens`)
 * ou R$ 500 em depósitos pagos, mais a liberação manual. O token abre o caixa da conta
 * por integração — é decisão da mesma natureza de "Assinatura e saldo". Colaborador com acesso
 * de leitura contornaria o próprio papel; trial/Gratuito contornaria o entitlement comercial.
 *
 * §1.1 de docs/plataforma/api/padrao-de-implementacao.md.
 */
class ApiTokenController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(
        private readonly TokenApiService $tokens,
        private readonly EscoposApi $escopos,
        private readonly ConsumoApiService $consumo,
        private readonly CatalogoApisProprias $catalogo,
        private readonly EntitlementService $entitlements,
    ) {}

    public function index(Request $request)
    {
        if ($naoAutenticado = $this->exigeLogin($request)) {
            return $naoAutenticado;
        }

        $contexto = app(AccountContext::class);
        abort_unless($contexto->isOwner(), 403, 'Só o dono da conta emite token de API.');
        $this->exigeAssinaturaApi($contexto);

        return $this->render($request, 'autenticado.apis.tokens', [
            'tokens' => $contexto->account()->tokens()->with('criadoPor')->latest()->get(),
            'escopos' => $this->escopos->emissiveis(),
            // O texto só vem no HTML nesta ida e volta, via flash (modal "Token criado"). Depois,
            // só por `revelar`, com senha — nunca na renderização da página.
            'tokenNovo' => session('api_token_novo'),
            'maximo' => (int) config('api.tokens.maximo_por_conta', 20),
            'validadeMaximaDias' => (int) config('api.tokens.validade_maxima_dias', 365),
            'webhookUrl' => (string) ($contexto->account()->webhook_url ?? ''),
            // Existe segredo? — nunca o segredo. Fora do flash de quando nasce, ele só chega por
            // `revelarSegredoWebhook`, com senha: pôr o valor numa tela que recarrega é multiplicar
            // o lugar de onde ele pode vazar.
            'webhookTemSegredo' => ($contexto->account()->webhook_segredo ?? '') !== '',
            'webhookSegredoNovo' => session('api_webhook_segredo'),
            // Consumo PELA API, não da conta inteira: quem abre esta aba quer conferir o gasto da
            // integração contra a própria contabilidade. O consumo geral tem tela própria.
            'consumo' => $this->consumo->resumo($contexto->owner(), $this->catalogo),
        ]);
    }

    public function store(Request $request)
    {
        if ($naoAutenticado = $this->exigeLogin($request)) {
            return $naoAutenticado;
        }

        $contexto = app(AccountContext::class);
        abort_unless($contexto->isOwner(), 403, 'Só o dono da conta emite token de API.');
        $this->exigeAssinaturaApi($contexto);

        /*
         * 🔴 A validade chega em `DD/MM/AAAA`, e é preciso convertê-la ANTES do `date`.
         *
         * O campo deixou de ser `<input type="date">` porque o Chrome monta o formato do picker
         * pela língua do NAVEGADOR e ignora o `lang="pt-BR"` do documento (medido em 2026-08-31,
         * tanto no `<html>` quanto no próprio input): num navegador em inglês ele pedia
         * `mm/dd/yyyy` a um brasileiro, e "03/09" pedindo 3 de setembro emitia um token que morre
         * em 9 de março.
         *
         * `DataBr::parse` também aceita ISO — então requisição antiga, `curl` e teste que mandem
         * `2027-01-31` seguem funcionando. Só o que não é data em formato nenhum vira erro, e o
         * erro precisa ser dito aqui: normalizar em silêncio para `null` emitiria um token SEM
         * PRAZO para quem pediu prazo.
         */
        $expiraBruto = trim((string) $request->input('expira_em', ''));

        if ($expiraBruto !== '') {
            $data = DataBr::parse($expiraBruto);

            if ($data === null) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'expira_em' => 'Data inválida. Use o formato DD/MM/AAAA.',
                ]);
            }

            $request->merge(['expira_em' => $data->toDateString()]);
        }

        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:60'],
            'escopos' => ['required', 'array', 'min:1'],
            'escopos.*' => ['string', 'max:120'],
            'expira_em' => ['nullable', 'date', 'after:today'],
        ], [
            'expira_em.after' => 'A data de expiração precisa ser futura.',
        ], [
            'nome' => 'nome',
            'escopos' => 'APIs',
            'expira_em' => 'validade',
        ]);

        $emitido = $this->tokens->emitir(
            $contexto->account(),
            $contexto->actor(),
            $dados['nome'],
            $dados['escopos'],
            isset($dados['expira_em']) ? \Illuminate\Support\Carbon::parse($dados['expira_em'])->endOfDay() : null,
        );

        return redirect()->route('app.apis.tokens')
            // 🔴 Flash, não sessão persistente: o texto precisa sumir do HTML depois do modal de
            // emissão. Ver de novo é pelo `revelar`, com senha e trilha — sessão longa seria uma
            // segunda cópia sem nenhum desses controles.
            ->with('api_token_novo', [
                'texto' => $emitido['texto'],
                'nome' => $emitido['token']->name,
            ]);
    }

    /**
     * Salva (ou apaga) o endereço do webhook de conclusão da conta.
     *
     * 🔴 **`https` é exigido, não recomendado.** O corpo carrega protocolo e endereço do documento
     * de um cliente; em texto claro isso viaja legível por toda a rede entre nós e ele. Aceitar
     * `http` seria oferecer uma integração que vaza por desenho.
     *
     * O segredo nasce junto do primeiro endereço e aparece no flash; depois, só sob senha
     * (`revelarSegredoWebhook`). Trocar a URL não gera
     * segredo novo — quem já validava a assinatura continuaria validando, e girar a chave sem
     * pedir quebraria a integração do cliente no meio de um dia normal.
     */
    public function webhook(Request $request)
    {
        if ($naoAutenticado = $this->exigeLogin($request)) {
            return $naoAutenticado;
        }

        $contexto = app(AccountContext::class);
        abort_unless($contexto->isOwner(), 403, 'Só o dono da conta configura o webhook da API.');
        $this->exigeAssinaturaApi($contexto);

        $dados = $request->validate([
            'webhook_url' => ['nullable', 'string', 'max:500', 'url', 'starts_with:https://'],
            'girar_segredo' => ['nullable', 'boolean'],
        ], [
            'webhook_url.starts_with' => 'O endereço precisa ser https:// — o aviso carrega o protocolo e o endereço do documento.',
            'webhook_url.url' => 'Informe um endereço completo, como https://seu-sistema.com.br/webhooks/oficialdata.',
        ], [
            'webhook_url' => 'endereço do webhook',
        ]);

        $conta = $contexto->account();
        $url = trim((string) ($dados['webhook_url'] ?? ''));
        $girar = (bool) ($dados['girar_segredo'] ?? false);

        if ($url === '') {
            // Desligar leva o segredo junto: endereço vazio com segredo guardado é credencial viva
            // sem nada que a use.
            $conta->update(['webhook_url' => null, 'webhook_segredo' => null]);

            return redirect()->route('app.apis.tokens')
                ->with('status', 'Webhook desligado. As consultas continuam funcionando — o acompanhamento é por `GET /v1/consultas/{protocolo}`.');
        }

        $segredoNovo = ($girar || ($conta->webhook_segredo ?? '') === '')
            ? WebhookApiService::gerarSegredo()
            : null;

        $conta->update(array_filter([
            'webhook_url' => $url,
            'webhook_segredo' => $segredoNovo,
        ], fn ($v) => $v !== null));

        return redirect()->route('app.apis.tokens')
            ->with('status', 'Webhook salvo.')
            // Flash, como o token: no HTML só agora; depois, sob senha.
            ->with('api_webhook_segredo', $segredoNovo);
    }

    public function destroy(Request $request, int $token)
    {
        if ($naoAutenticado = $this->exigeLogin($request)) {
            return $naoAutenticado;
        }

        $contexto = app(AccountContext::class);
        abort_unless($contexto->isOwner(), 403, 'Só o dono da conta revoga token de API.');
        $this->exigeAssinaturaApi($contexto);

        $alvo = ApiToken::findOrFail($token);
        $this->tokens->revogar($contexto->account(), $contexto->actor(), $alvo);

        return redirect()->route('app.apis.tokens')->with('status', 'Token revogado. Quem usava esta credencial perde o acesso agora.');
    }

    /**
     * Troca as APIs de um token existente (2026-10-16), sem trocar o segredo. Erro volta no bag
     * `escoposToken` com o id do token no flash, para a tela reabrir o modal DELE e não o de
     * emissão (que lê o bag padrão).
     */
    public function escopos(Request $request, int $token)
    {
        if ($naoAutenticado = $this->exigeLogin($request)) {
            return $naoAutenticado;
        }

        $contexto = app(AccountContext::class);
        abort_unless($contexto->isOwner(), 403, 'Só o dono da conta altera token de API.');
        $this->exigeAssinaturaApi($contexto);

        $alvo = ApiToken::find($token);
        $escopos = array_values(array_filter((array) $request->input('escopos', []), 'is_string'));

        try {
            if ($alvo === null) {
                throw \Illuminate\Validation\ValidationException::withMessages(['token' => 'Este token não pertence à sua conta.']);
            }
            $alvo = $this->tokens->alterarEscopos($contexto->account(), $contexto->actor(), $alvo, $escopos);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('app.apis.tokens')
                ->withErrors($e->errors(), 'escoposToken')
                ->with('tk_escopos_abrir', $token)
                ->withInput(['escopos_token' => $escopos]);
        }

        return redirect()->route('app.apis.tokens')
            ->with('status', 'APIs do token «'.$alvo->name.'» atualizadas. O token continua o mesmo — nada muda na sua integração além do acesso.');
    }

    /**
     * O texto de um token da conta, para ver ou copiar de novo (docs/plataforma/api/tela-tokens.md).
     *
     * A ordem das recusas é contrato: dono e acesso → token da conta (404, sem confirmar que o id
     * existe) → existe cópia (409) → senha (428/422). Só então a trilha e o texto.
     */
    public function revelar(Request $request, int $token)
    {
        if ($naoAutenticado = $this->exigeLogin($request)) {
            return $naoAutenticado;
        }

        $contexto = app(AccountContext::class);
        abort_unless($contexto->isOwner(), 403, 'Só o dono da conta vê o token de API.');
        $this->exigeAssinaturaApi($contexto);

        $dados = $request->validate([
            'modo' => ['required', 'in:mostrar,copiar'],
            'senha' => ['nullable', 'string', 'max:200'],
        ]);

        /** @var ApiToken|null $alvo */
        $alvo = $contexto->account()->tokens()->whereKey($token)->first();

        if ($alvo === null) {
            return response()->json(['mensagem' => 'Token não encontrado nesta conta.'], 404);
        }

        if ($alvo->textoEmClaro() === null) {
            return response()->json([
                'revelavel' => false,
                'mensagem' => 'Deste token guardamos só o hash: ele não pode ser mostrado de novo. Emita um substituto e revogue este.',
            ], 409);
        }

        if ($recusa = $this->exigeSenha($request, (string) ($dados['senha'] ?? ''))) {
            return $recusa;
        }

        return response()->json([
            'texto' => $this->tokens->revelar($contexto->account(), $contexto->actor(), $alvo, $dados['modo']),
            'ocultar_em_segundos' => (int) config('api.tokens.visualizacao_segundos', 30),
        ]);
    }

    /** O segredo do webhook, com a mesma confirmação e a mesma trilha do token. */
    public function revelarSegredoWebhook(Request $request, WebhookApiService $webhooks)
    {
        if ($naoAutenticado = $this->exigeLogin($request)) {
            return $naoAutenticado;
        }

        $contexto = app(AccountContext::class);
        abort_unless($contexto->isOwner(), 403, 'Só o dono da conta vê o segredo do webhook.');
        $this->exigeAssinaturaApi($contexto);

        $dados = $request->validate([
            'modo' => ['required', 'in:mostrar,copiar'],
            'senha' => ['nullable', 'string', 'max:200'],
        ]);

        if (($contexto->account()->webhook_segredo ?? '') === '') {
            return response()->json(['mensagem' => 'Esta conta não tem webhook configurado.'], 404);
        }

        if ($recusa = $this->exigeSenha($request, (string) ($dados['senha'] ?? ''))) {
            return $recusa;
        }

        return response()->json([
            'texto' => $webhooks->revelarSegredo($contexto->account(), $contexto->actor(), $dados['modo']),
            'ocultar_em_segundos' => (int) config('api.tokens.visualizacao_segundos', 30),
        ]);
    }

    /** `428` pede a senha; `422` recusa a errada; null deixa passar. */
    private function exigeSenha(Request $request, string $senha): ?JsonResponse
    {
        if (ConfirmacaoSenha::valida($request)) {
            return null;
        }

        if ($senha === '') {
            return response()->json(['precisa_senha' => true, 'mensagem' => 'Confirme a sua senha para continuar.'], 428);
        }

        if (! ConfirmacaoSenha::confirmar($request, $senha)) {
            return response()->json(['message' => 'Senha incorreta.', 'errors' => ['senha' => ['Senha incorreta.']]], 422);
        }

        return null;
    }

    private function exigeAssinaturaApi(AccountContext $contexto): void
    {
        // Dois gates em série, um só lugar: plano (o cliente resolve assinando) e liberação
        // manual da operação (só operador resolve). `AcessoApi` é o mesmo gate da porta `/v1/*`
        // — tela que emite token que a porta recusa é armadilha, não conveniência.
        $bloqueio = AcessoApi::bloqueio($contexto->account());

        abort_if($bloqueio !== null, 403, AcessoApi::mensagem($bloqueio));
    }

    private function exigeLogin(Request $request)
    {
        if (Auth::check()) {
            return null;
        }

        return $this->isAjaxRequest($request)
            ? response('Não autenticado', 401)
            : redirect()->route('login');
    }

    /** @param array<string, mixed> $data */
    private function render(Request $request, string $view, array $data)
    {
        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }
}
