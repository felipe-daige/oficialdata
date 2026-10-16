<?php

namespace App\Services\Api;

use App\Models\Account;
use App\Models\AccountActivityLog;
use App\Models\ApiToken;
use App\Models\User;
use App\Support\AcessoApi;
use App\Support\Api\EscoposApi;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Emissão e revogação dos tokens da API pública.
 *
 * É o único lugar que cria token: o `createToken()` do Sanctum sozinho grava `abilities: ['*']`
 * por padrão e não conhece prefixo, últimos 4 nem autoria. Chamar o trait direto de um
 * controller reintroduziria as três lacunas de uma vez — a pior delas sendo o curinga.
 *
 * §1.1 de docs/plataforma/api/padrao-de-implementacao.md.
 */
class TokenApiService
{
    public function __construct(
        private readonly EscoposApi $escopos,
    ) {}

    /**
     * Emite um token para a CONTA. Devolve o model e o texto em claro — que é a única vez em
     * que ele existe fora do cliente.
     *
     * @param  list<string>  $escopos  escopos completos (`consultas:{slug}`)
     * @return array{token: ApiToken, texto: string}
     *
     * @throws ValidationException
     */
    public function emitir(
        Account $conta,
        User $ator,
        string $nome,
        array $escopos,
        ?CarbonInterface $expiraEm = null,
    ): array {
        // Emitir é o ato que cria a credencial; o gate tem de ser o MESMO da porta, senão a conta
        // sai daqui com um token que toma 403 na primeira chamada — pior que não emitir.
        if (($bloqueio = AcessoApi::bloqueio($conta)) !== null) {
            throw new AuthorizationException(AcessoApi::mensagem($bloqueio));
        }

        $nome = trim($nome);
        if ($nome === '') {
            throw ValidationException::withMessages(['nome' => 'Dê um nome ao token — é por ele que você vai saber o que revogar.']);
        }

        // 🔴 Escopo vazio nunca vira curinga. Um token sem escopo que autenticasse seria o
        // oposto exato do contrato: cliente que integra uma fonte não pode alcançar as outras.
        [$validos, $recusados] = array_values($this->escopos->separar($escopos));

        if ($recusados !== []) {
            // A mensagem separa os dois motivos porque a ação do usuário é diferente em cada um:
            // escopo INEXISTENTE é erro de digitação (ou catálogo que mudou), e escopo de API sem
            // endpoint é só cedo demais — ele não precisa corrigir nada, precisa esperar.
            $semEndpoint = array_values(array_intersect($recusados, array_keys($this->escopos->emissiveis())));
            $inexistentes = array_values(array_diff($recusados, $semEndpoint));

            throw ValidationException::withMessages([
                'escopos' => trim(implode(' ', array_filter([
                    $semEndpoint === [] ? null
                        : 'Estas APIs ainda não têm endpoint para chamar, então não podem receber token: '
                            .implode(', ', $semEndpoint).'. Elas aparecem na lista para você conhecer o catálogo — quando abrirem, marque-as no token que você já usa (Editar APIs) ou emita um novo.',
                    $inexistentes === [] ? null
                        : 'Estes escopos não existem: '.implode(', ', $inexistentes).'.',
                ]))),
            ]);
        }

        if ($validos === []) {
            throw ValidationException::withMessages([
                'escopos' => 'Escolha pelo menos uma API. Token sem escopo não acessa nada — e um que acessasse tudo é o que este contrato proíbe.',
            ]);
        }

        $maximo = (int) config('api.tokens.maximo_por_conta', 20);
        if ($conta->tokens()->count() >= $maximo) {
            throw ValidationException::withMessages([
                'nome' => "Esta conta já tem {$maximo} tokens ativos. Revogue algum antes de emitir outro.",
            ]);
        }

        if ($expiraEm !== null) {
            $tetoDias = (int) config('api.tokens.validade_maxima_dias', 365);
            if ($expiraEm->isPast()) {
                throw ValidationException::withMessages(['expira_em' => 'A data de expiração já passou.']);
            }
            if ($expiraEm->greaterThan(now()->addDays($tetoDias))) {
                throw ValidationException::withMessages([
                    'expira_em' => "A validade máxima é de {$tetoDias} dias.",
                ]);
            }
        }

        return DB::transaction(function () use ($conta, $ator, $nome, $validos, $expiraEm) {
            $novo = $conta->createToken($nome, $validos, $expiraEm);

            // 🔴 O Sanctum devolve `{id}|{prefixo}{aleatório}{crc}` e nós entregamos só o CORPO,
            // depois da barra. O `findToken()` do pacote aceita as DUAS formas: com barra ele
            // busca pela chave primária, sem barra ele casa o SHA-256 na coluna única `token` —
            // então token antigo, emitido com o `5|`, continua autenticando pelo outro ramo.
            //
            // O que se ganha tirando: o id da linha parava de viajar em texto claro dentro da
            // credencial (dá para estimar quantos tokens a plataforma já emitiu), o `|` deixa de
            // exigir aspas em shell e em arquivo YAML, e a credencial fica com a mesma cara de
            // `ghp_…`/`sk_live_…` — prefixo + corpo, sem enfeite.
            //
            // As pistas guardadas (`prefixo`/`ultimos4`) já eram as do corpo: é o que o cliente vê
            // no arquivo de configuração dele, e portanto o que ele casa com a linha da tela.
            $corpo = str_contains($novo->plainTextToken, '|')
                ? explode('|', $novo->plainTextToken, 2)[1]
                : $novo->plainTextToken;

            /** @var ApiToken $token */
            $token = $novo->accessToken;
            $token->forceFill([
                'prefixo' => mb_substr($corpo, 0, (int) config('api.tokens.prefixo_visivel', 12)),
                'ultimos4' => mb_substr($corpo, -4),
                // Cópia cifrada para o dono ver de novo (docs/plataforma/api/tela-tokens.md).
                // Autenticar continua sendo só pelo hash da coluna `token`.
                'token_cifrado' => $corpo,
                'criado_por_user_id' => $ator->id,
            ])->save();

            $this->registrarNaTrilha($conta, $ator, 'api_token_emitido', $token, [
                'nome' => $nome,
                'escopos' => $validos,
                'expira_em' => $expiraEm?->toDateTimeString(),
            ]);

            return ['token' => $token->refresh(), 'texto' => $corpo];
        });
    }

    /**
     * Troca as APIs que um token existente pode chamar (2026-10-16). O segredo NÃO muda: é o que
     * permite a integração do cliente ganhar uma API nova sem mexer no ERP dele.
     *
     * As travas são as da emissão: acesso à API vigente, só API com endpoint, nunca vazio, nunca
     * curinga. A exceção é o que o token JÁ tinha: API que fechou depois da emissão continua nele
     * enquanto o dono não a desmarcar — salvar outra mudança não pode cortar a integração dele.
     *
     * @param  list<string>  $escopos
     *
     * @throws ValidationException
     */
    public function alterarEscopos(Account $conta, User $ator, ApiToken $token, array $escopos): ApiToken
    {
        $this->garantirDaConta($conta, $token);

        if (($bloqueio = AcessoApi::bloqueio($conta)) !== null) {
            throw new AuthorizationException(AcessoApi::mensagem($bloqueio));
        }

        $antes = array_values(array_filter((array) $token->abilities, fn ($e) => is_string($e) && $e !== '*'));
        [$validos, $recusados] = array_values($this->escopos->separar($escopos));
        $mantidos = array_values(array_intersect($recusados, $antes));
        $recusados = array_values(array_diff($recusados, $mantidos));

        if ($recusados !== []) {
            throw ValidationException::withMessages([
                'escopos' => 'Estas APIs não podem ser marcadas — não existem ou ainda não têm endpoint: '
                    .implode(', ', $recusados).'.',
            ]);
        }

        $depois = array_values(array_unique([...$validos, ...$mantidos]));
        if ($depois === []) {
            throw ValidationException::withMessages([
                'escopos' => 'Deixe pelo menos uma API marcada. Para tirar o acesso inteiro, revogue o token.',
            ]);
        }

        return DB::transaction(function () use ($conta, $ator, $token, $antes, $depois) {
            $token->forceFill(['abilities' => $depois])->save();

            $this->registrarNaTrilha($conta, $ator, 'api_token_escopos_alterados', $token, [
                'nome' => (string) $token->name,
                'mascarado' => $token->mascarado(),
                'antes' => $antes,
                'depois' => $depois,
            ]);

            return $token->refresh();
        });
    }

    /**
     * Revoga. É DELETE, não uma coluna `revogado_em`: o `Guard` do Sanctum não leria a coluna,
     * e um token marcado como revogado que continua autenticando é pior do que nenhum controle.
     * O ato fica na trilha da conta, que é append-only.
     */
    public function revogar(Account $conta, User $ator, ApiToken $token): void
    {
        $this->garantirDaConta($conta, $token);

        DB::transaction(function () use ($conta, $ator, $token) {
            $this->registrarNaTrilha($conta, $ator, 'api_token_revogado', $token, [
                'nome' => (string) $token->name,
                'mascarado' => $token->mascarado(),
            ]);

            $token->delete();
        });
    }

    /**
     * O texto do token para o dono ver ou copiar de novo, com o ato na trilha
     * (docs/plataforma/api/tela-tokens.md). Quem chama já conferiu dono, acesso à API e senha.
     * Null quando não há cópia cifrada.
     */
    public function revelar(Account $conta, User $ator, ApiToken $token, string $modo): ?string
    {
        $this->garantirDaConta($conta, $token);

        $texto = $token->textoEmClaro();

        if ($texto === null) {
            return null;
        }

        // `modo` separa "viu na tela" de "copiou sem desenhar". O texto NUNCA vai para a trilha.
        $this->registrarNaTrilha($conta, $ator, 'api_token_visualizado', $token, [
            'nome' => (string) $token->name,
            'mascarado' => $token->mascarado(),
            'modo' => $modo,
        ]);

        return $texto;
    }

    /** Escopo de conta. Sem esta checagem, um id de outra conta na URL alcançaria token alheio. */
    private function garantirDaConta(Account $conta, ApiToken $token): void
    {
        if ((int) $token->tokenable_id !== (int) $conta->id || $token->tokenable_type !== $conta->getMorphClass()) {
            throw ValidationException::withMessages(['token' => 'Este token não pertence à sua conta.']);
        }
    }

    /** @param  array<string, mixed>  $detalhes */
    private function registrarNaTrilha(Account $conta, User $ator, string $acao, ApiToken $token, array $detalhes): void
    {
        AccountActivityLog::create([
            'account_id' => $conta->id,
            'actor_user_id' => $ator->id,
            'acao' => $acao,
            'subject_type' => ApiToken::class,
            'subject_id' => $token->id,
            'detalhes' => $detalhes,
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
