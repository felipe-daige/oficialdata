<?php

namespace App\Services\Provedores;

use App\Models\ProvedorCusto;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\AccountContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Grava no ledger o que uma chamada custou de fato.
 *
 * 🔴 **É best-effort por construção, igual à camada de saúde.** Este código roda DEPOIS de uma
 * chamada já paga: se ele estourar, o dinheiro já saiu e a consulta do cliente já está pronta.
 * Deixar a exceção subir transformaria um erro de contabilidade em falha de produto — o cliente
 * perderia o resultado de algo que nós pagamos. Por isso tudo aqui é engolido e logado.
 */
class RegistroCustoProvedor
{
    /**
     * Origem da chamada, quando quem chama sabe dizer. Fica em propriedade e não em parâmetro
     * porque o `ProviderObservado` é um decorator genérico: ele não conhece a feature que o
     * invocou, e obrigar cada uma das 12 entradas a passar isso adiante mudaria 12 assinaturas.
     */
    private ?string $origem = null;

    private ?int $loteId = null;

    private ?int $accountId = null;

    private ?float $precoCliente = null;

    /**
     * Chave da fonte que está executando agora — quando quem chama sabe dizer.
     *
     * 🔴 Existe porque **slug não identifica fonte**: famílias inteiras compartilham um endpoint e
     * se distinguem pelos PARAMS. As 4 competências do TJRJ postam em `tjrj-certidoes/pedido`, as 5
     * do TJSP em `tribunal/tjsp/pedido-certidao`, as 3 do TJAL em `saj-certidoes/tjal/pedido`.
     * `FonteRegistry::chavePorSlug()` devolve a PRIMEIRA, então todo o gasto da família era
     * carimbado numa competência só: medido em 2026-09-18, R$ 2,40 de 10 pedidos do TJSP apareciam
     * inteiros em `certidao_tjsp_falencias`, e os R$ 0,33 do TJRJ em `certidao_tjrj_civel`.
     *
     * ⚠️ O total do ledger sempre esteve certo — o que mentia era a ATRIBUIÇÃO, e é dela que sai a
     * margem por produto (`MargemFonteService`). Quem não informa continua caindo no `chavePorSlug`,
     * que é o comportamento de antes.
     */
    private ?string $fonteChave = null;

    /**
     * Medições abertas: id → soma do que o ledger gravou desde que ela abriu. Pilha, não valor
     * único: a varredura de um processo pode medir dentro de outra medição, e as duas somam.
     *
     * Existe para a trilha admin dizer quanto cada verificação de monitoramento custou (21/10/2026):
     * o ledger não guarda o alvo, e a varredura roda sem lote.
     *
     * @var array<int, float>
     */
    private array $medicoes = [];

    private int $ultimaMedicao = 0;

    /** Teto de medições abertas: uma esquecida por exceção não pode crescer sem fim no worker. */
    private const MEDICOES_MAX = 50;

    /**
     * Marca a origem das próximas gravações neste processo. Ver {@see esquecerContexto()}.
     *
     * 🔴 `$accountId` é explícito de propósito. {@see contaAtual()} lê o `AccountContext`, que só
     * existe em REQUEST — e consulta roda no worker. Medido em 2026-09-14: `account_id` estava
     * **0 de 1.078 linhas** em produção justamente por isso. Quem chama sabe a conta; o contexto
     * do container, no worker, não.
     */
    public function contexto(?string $origem, ?int $loteId = null, ?int $accountId = null): void
    {
        $this->origem = $origem;
        $this->loteId = $loteId;
        $this->accountId = $accountId;
    }

    /**
     * Preço cobrado do CLIENTE pela próxima gravação. `0.0` significa INCLUSO na franquia do plano.
     *
     * Deixar `null` (o default) é a resposta honesta de quem não sabe o preço praticado — e é o
     * que mantém o contador da franquia conservador: linha sem preço não conta como inclusa.
     */
    public function precoCliente(?float $preco): void
    {
        $this->precoCliente = $preco;
    }

    /** A fonte da próxima gravação. Ver {@see self::$fonteChave}; `null` devolve o comportamento antigo. */
    public function fonte(?string $chave): void
    {
        $this->fonteChave = $chave;
    }

    /**
     * O lote marcado pelo {@see contexto()}, para quem precisa carregá-lo para FORA deste processo
     * — a pesquisa prévia debita o emolumento num job da fila `rpa`, onde o contexto não existe.
     */
    public function loteAtual(): ?int
    {
        return $this->loteId;
    }

    /** A origem marcada pelo {@see contexto()} — lida também pelo `RegistroTempoChamada`. */
    public function origemAtual(): ?string
    {
        return $this->origem;
    }

    /** A fonte marcada pelo {@see fonte()} — lida também pelo `RegistroTempoChamada`. */
    public function fonteAtual(): ?string
    {
        return $this->fonteChave;
    }

    /**
     * Roda `$fn` com o TITULAR marcado e devolve o contexto anterior ao sair.
     *
     * 🔴 Existe porque a varredura de processo e a vigilância de parte rodam no worker, onde não há
     * `AccountContext`: em 19/10/2026 o Marcello pôs 24 processos em monitoramento e as 26 chamadas
     * aos tribunais entraram no ledger sem conta nem origem — a trilha as mostrava "sem cliente".
     * Quem já marcou origem ou lote (o job do lote monitorado) mantém os seus; aqui só se completa.
     */
    public function comTitular(?string $origem, ?int $accountId, callable $fn): mixed
    {
        $antes = [$this->origem, $this->loteId, $this->accountId];
        $this->origem ??= $origem;
        $this->accountId ??= $accountId;

        try {
            return $fn();
        } finally {
            [$this->origem, $this->loteId, $this->accountId] = $antes;
        }
    }

    /** A conta (caixa) a que o usuário pertence: vínculo de membro, ou a conta de que é dono. */
    public static function contaDoUsuario(int $userId): ?int
    {
        $id = DB::table('account_members')->where('user_id', $userId)->value('account_id')
            ?? DB::table('accounts')->where('owner_user_id', $userId)->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * Roda `$fn` e devolve o que ela retornou e quanto o ledger gravou enquanto ela rodava.
     *
     * @return array{0: mixed, 1: float}
     */
    public function medir(callable $fn): array
    {
        $id = $this->abrirMedicao();
        try {
            $retorno = $fn();
        } finally {
            $custo = $this->fecharMedicao($id);
        }

        return [$retorno, $custo];
    }

    /** Para quem não consegue embrulhar a chamada numa função: abre aqui, fecha com {@see fecharMedicao()}. */
    public function abrirMedicao(): int
    {
        // Descarta a mais velha SEM renumerar: `array_shift` renumeraria as chaves inteiras, e a
        // medição legítima ainda aberta perderia o próprio id (e fecharia com custo zero).
        if (count($this->medicoes) >= self::MEDICOES_MAX) {
            unset($this->medicoes[array_key_first($this->medicoes)]);
        }
        $this->medicoes[++$this->ultimaMedicao] = 0.0;

        return $this->ultimaMedicao;
    }

    public function fecharMedicao(int $id): float
    {
        $custo = round($this->medicoes[$id] ?? 0.0, 4);
        unset($this->medicoes[$id]);

        return $custo;
    }

    private function somarNasMedicoes(float $custo): void
    {
        foreach (array_keys($this->medicoes) as $id) {
            $this->medicoes[$id] += $custo;
        }
    }

    public function esquecerContexto(): void
    {
        $this->origem = null;
        $this->loteId = null;
        $this->accountId = null;
        $this->precoCliente = null;
        $this->fonteChave = null;
    }

    public function registrar(string $provedor, string $slug, ?string $fonteChave, RespostaProvider $resposta): void
    {
        // Quem executa a fonte sabe qual é; o slug, sozinho, não distingue família — ver
        // {@see self::$fonteChave}. O parâmetro continua valendo quando ninguém informou.
        $fonteChave = $this->fonteChave ?? $fonteChave;

        try {
            // 🔴 Nunca se INFERE cobrança pelo código de retorno — é o erro que a doc do InfoSimples
            // proíbe: 606/607/619/620 cobram apesar de parecerem falha, e um 200 de provedor gratuito
            // não cobra nada. O sinal da FATURA é o `billable`, sempre.
            //
            // 🔴 Mas fatura do provedor não é o único dinheiro que sai. Origem pública lida por robô
            // nosso declara `billable: false` — e é isso que o breaker precisa ouvir —, enquanto o
            // captcha resolvido para chegar nela sai do NOSSO caixa (CapSolver). Até 2026-09-13 esse
            // gasto sumia do ledger inteiro: o 1º grau do TJMS queima ~R$ 0,01 por consulta de cliente
            // e aparecia com custo ZERO na margem por fonte. Por isso o gate é preço > 0, e não o
            // `billable` — que continua gravado como veio, para o ledger distinguir os dois dinheiros.
            $faturada = $resposta->foiFaturada();
            $gastoNosso = ! $faturada && (float) ($resposta->price ?? 0) > 0;

            if (! $faturada && ! $gastoNosso) {
                return;
            }

            // Faturado sem preço é contradição do provedor — registrar com 0 apagaria o gasto da
            // soma e o saldo derivado passaria a mentir para MAIS. Preferimos a linha ausente e o
            // log ruidoso: divergência na próxima conferência é visível, gasto silencioso não.
            if ($resposta->price === null) {
                Log::warning('Custo de provedor faturado sem price', [
                    'provedor' => $provedor, 'slug' => $slug, 'code' => $resposta->httpCode,
                ]);

                return;
            }

            ProvedorCusto::create([
                'provedor' => $provedor,
                'slug' => $slug,
                'fonte_chave' => $fonteChave,
                'custo_reais' => $resposta->price,
                'preco_cliente_reais' => $this->precoCliente,
                'billable' => $resposta->billable,
                'code' => $resposta->httpCode,
                'status' => $resposta->status,
                'account_id' => $this->accountId ?? $this->contaAtual(),
                'consulta_lote_id' => $this->loteId,
                'origem' => $this->origem ?? $this->origemDaLinhaDeComando(),
                'created_at' => now(),
            ]);
            $this->somarNasMedicoes((float) $resposta->price);
        } catch (\Throwable $e) {
            Log::warning('Falha ao registrar custo de provedor', [
                'provedor' => $provedor, 'slug' => $slug, 'erro' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Custo que NÃO vem de uma resposta de provider — o emolumento que o cartório debita da nossa
     * conta pré-paga no portal quando um pedido é aceito.
     *
     * 🔴 **Existe porque o derivado do RI Digital estava congelado.** `provedor_custos` só era
     * escrito pelo `ProviderObservado`, que registra o que a INFOSIMPLES fatura (R$ 0,26 por
     * chamada) sob o provedor `infosimples`. O emolumento — R$ 23 numa visualização, R$ 77 numa
     * certidão — sai de outro caixa, o do portal, e não passava por lugar nenhum: em 2026-08-31 a
     * tabela tinha **zero** linhas de `ridigital`, então `SaldoProvedorService::situacao()`
     * calculava `gasto_desde_marco = 0` e o saldo derivado ficava parado no valor do último marco
     * para sempre. Medido no mesmo dia: derivado dizia R$ 130,34 e o portal tinha R$ 81,30.
     *
     * O efeito era o pior possível para um alerta: ele **nunca dispararia** enquanto o marco
     * estivesse acima do limiar, mesmo com o portal zerado — e é justamente o derivado que sustenta
     * o monitoramento quando a conta vira corporativa e o `info-conta` para de devolver saldo.
     *
     * `billable` é `true` e `code` é 200 porque isto só é chamado quando o pedido foi ACEITO: o
     * emolumento saiu. Pedido recusado não chega aqui.
     */
    public function registrarEmolumento(string $provedor, string $fonteChave, float $emolumento, ?int $loteId = null, ?int $accountId = null): void
    {
        try {
            // Zero é DESCONHECIDO, nunca grátis (o MA devolve R$ 0,00 de emolumento). Registrar
            // zero afundaria a média e faria o derivado mentir para mais — o mesmo defeito que
            // este método existe para corrigir.
            if ($emolumento <= 0) {
                Log::warning('Emolumento não registrado no ledger: valor ausente ou zero', [
                    'provedor' => $provedor, 'fonte' => $fonteChave, 'valor' => $emolumento,
                ]);

                return;
            }

            ProvedorCusto::create([
                'provedor' => $provedor,
                // Não é um slug de API: é o ato que consumiu o caixa. Nomeado para que a tela de
                // custos não misture emolumento com chamada de provedor na mesma linha.
                'slug' => 'emolumento/'.$fonteChave,
                'fonte_chave' => $fonteChave,
                'custo_reais' => round($emolumento, 2),
                'billable' => true,
                'code' => 200,
                'status' => 'sucesso',
                'account_id' => $accountId ?? $this->contaAtual(),
                'consulta_lote_id' => $loteId ?? $this->loteId,
                'origem' => $this->origem ?? $this->origemDaLinhaDeComando(),
                'created_at' => now(),
            ]);
            $this->somarNasMedicoes(round($emolumento, 2));
        } catch (\Throwable $e) {
            // Mesma regra do `registrar()`: isto roda DEPOIS de um ato pago. Falhar aqui não pode
            // custar ao cliente o documento que ele já comprou.
            Log::warning('Falha ao registrar emolumento no ledger', [
                'provedor' => $provedor, 'fonte' => $fonteChave, 'erro' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Chamada sem origem feita por um comando artisan (smoke, probe, tinker de agente) leva o nome
     * do comando: `cli:tinker`. Sem isto ela entrava no ledger sem dono e a trilha não tinha como
     * dizer se era cliente ou nós. Dentro do worker não se adivinha: o job é que marca o contexto.
     */
    private function origemDaLinhaDeComando(): ?string
    {
        if (! app()->runningInConsole() || app()->runningUnitTests()) {
            return null;
        }

        $comando = (string) ($_SERVER['argv'][1] ?? '');
        if ($comando === '' || str_starts_with($comando, 'queue:') || str_starts_with($comando, 'horizon')) {
            return null;
        }

        return mb_substr('cli:'.$comando, 0, 30);
    }

    /**
     * A conta que se beneficiou da chamada, quando há uma.
     *
     * Nulo é resultado legítimo e frequente: varredura de monitoramento, scheduler e smoke rodam em
     * CLI, sem request e sem contexto de conta — e continuam sendo dinheiro que saiu.
     */
    private function contaAtual(): ?int
    {
        if (! app()->bound(AccountContext::class)) {
            return null;
        }

        try {
            return app(AccountContext::class)->account()->id;
        } catch (\Throwable) {
            return null;
        }
    }
}
