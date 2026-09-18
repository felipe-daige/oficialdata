<?php

namespace App\Jobs;

use App\Models\Processo;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteFichaCompletavel;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use App\Services\Consultas\ProviderResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Abre, DEPOIS da busca e em ritmo lento, a ficha dos processos que ficaram só com a linha.
 *
 * 🔴 O defeito que ele fecha (e2e de 2026-09-16, CEMIG no TJMG): a busca por documento achou 1.827
 * processos e só 50 tinham conteúdo. A relação do eproc é um índice — número, autor e réu —, e
 * classe, vara e movimentações moram na ficha de cada processo; a busca abre as primeiras
 * `max_fichas` (25 por grau) e para ali, porque abrir 1.827 fichas dentro da consulta do usuário
 * significaria uma espera de meia hora e uma rajada de mil requisições num servidor público.
 *
 * O resultado era pior que incompleto: era AMBÍGUO. "0 movimentações" num processo que nunca foi
 * lido é indistinguível de um processo sem andamento nenhum, e o cliente não tem como saber qual
 * dos dois está vendo.
 *
 * ## O que torna isto barato
 *
 * O `hash` da linha abre a ficha FORA da sessão da busca — medido em 2026-09-16: hash de dois dias
 * antes, sem cookie nenhum, `200` com a capa inteira em 0,7 s. Então completar **não custa
 * provedor**: nenhum captcha é resolvido, `price` sai 0 e nenhum caminho de cobrança é tocado. O
 * preço é tempo e requisição.
 *
 * ⚠️ **Exceção medida: TJRJ (2026-09-17).** Lá o `hash` só abre numa sessão que passou pelo captcha.
 * A primeira ficha da fatia sai pela busca por número (um Turnstile, ~R$ 0,01, registrado no ledger
 * pelo `ProviderObservado`) e as seguintes reusam a sessão — por isso o provider é resolvido UMA vez
 * por fatia. Custo: um token a cada ~200 fichas, não um por ficha.
 *
 * ## Por que devagar, e em fatias
 *
 * - **Ritmo** (`completar_pausa_ms`, 1s): a origem é pública e gratuita. Rajada é o que faz um
 *   portal ganhar defesa, e uma fonte bloqueada cai para todos os clientes de uma vez.
 * - **Fatia** (`completar_por_execucao`, 200 ≈ 3,5 min): `queue.connections.database.retry_after`
 *   é de 1.000 s e o worker mata em 600 s. Job que passe disso é re-executado — aqui sem prejuízo
 *   financeiro, mas com trabalho repetido no tribunal. Cada execução processa uma fatia e
 *   re-despacha o resto, igual ao `ExpandirPaginasJob`.
 * - **Teto** (`completar_max`): evita que um alvo patológico vire trabalho infinito.
 *
 * ⚠️ **Não avisa ninguém.** O processo recém-descoberto não tem assinatura, e `PersistenciaProcessos`
 * silencia o que chega em processo sem monitoramento — a primeira leitura é linha de base, não
 * novidade. Completar a ficha é terminar de LER o que já foi comprado, nunca um alerta novo.
 */
class CompletarFichasProcessuaisJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Falha aqui é inofensiva: o processo continua com a linha, e a fatia seguinte segue sozinha. */
    public int $tries = 1;

    /**
     * @param  list<int>  $processoIds  processos deste usuário que esperam ficha, em ordem
     */
    public function __construct(
        public string $chaveFonte,
        public int $userId,
        public array $processoIds,
    ) {}

    public function handle(
        FonteRegistry $registry,
        ProviderResolver $providers,
        PersistenciaProcessos $persistencia,
    ): void {
        $fonte = $registry->get($this->chaveFonte);

        if (! $fonte instanceof FonteFichaCompletavel || ! $fonte instanceof FonteProcessual || ! $fonte instanceof Fonte) {
            return;
        }

        $porExecucao = max(1, (int) config('consultas.providers.eproc.completar_por_execucao', 200));
        $fatia = array_slice($this->processoIds, 0, $porExecucao);
        $resto = array_slice($this->processoIds, count($fatia));

        // 🔴 O TEMPO é o limite real, não a contagem — e foi ele que quebrou em produção
        // (2026-09-17). A fatia de 200 cabia nos 600 s do worker enquanto a ficha custava ~1,7 s
        // (TJMG, direto); no 2º grau do TJRJ, que sai pelo proxy residencial, ela custa ~6 s e a
        // mesma fatia pediria 20 minutos. O worker matava o job, o retry batia em
        // `MaxAttemptsExceededException` e o resto da fatia SUMIA: 2.190 processos do Rio ficaram
        // com "0 movimentações" sem ninguém para remandá-los.
        //
        // ⚠️ E o estrago não era só o que faltava ler: morrer no meio deixa a conexão com
        // transação abortada, e as fichas seguintes falham em cadeia com `25P02` — que é o erro
        // que aparecia no log, escondendo a causa.
        $orcamento = (float) config('consultas.providers.eproc.completar_tempo_max_s', 420);
        $inicio = microtime(true);

        // 🔴 UM provider para a fatia inteira, e não um por ficha. No TJRJ a ficha só abre numa
        // sessão que passou pelo captcha, e a sessão vive na instância do `EprocProvider`: resolvido
        // a cada ficha, cada uma pagaria o próprio Turnstile. Nos portais que abrem sem sessão
        // (TJMG, TRF6) não muda nada.
        $provider = $providers->resolver($fonte->provider());

        foreach ($fatia as $i => $id) {
            $this->completar($fonte, $provider, $persistencia, (int) $id);

            // O que não coube vai INTEIRO para a próxima execução, na frente do resto.
            if ($orcamento > 0 && (microtime(true) - $inicio) >= $orcamento) {
                $resto = array_merge(array_slice($fatia, $i + 1), $resto);
                break;
            }
        }

        if ($resto !== []) {
            self::dispatch($this->chaveFonte, $this->userId, $resto);
        }
    }

    private function completar(
        Fonte&FonteFichaCompletavel&FonteProcessual $fonte,
        ConsultaProvider $provider,
        PersistenciaProcessos $persistencia,
        int $id,
    ): void {
        // `comArquivados()`: o acervo dormente também merece ser lido até o fim — quem o esconde é
        // a tela, não a captura. O `user_id` é trava, não filtro: id vindo de payload de fila nunca
        // pode ler o acervo de outra conta.
        $processo = Processo::comArquivados()
            ->where('user_id', $this->userId)
            ->find($id);

        $endereco = $processo === null ? null : $fonte->enderecoDaFicha((array) $processo->extras);

        if ($processo === null || $endereco === null) {
            return;
        }

        // Já lido por outro caminho (a varredura do monitoramento, ou uma busca posterior que
        // alcançou este processo dentro do teto de fichas): nada a fazer, e uma requisição a menos.
        //
        // ⚠️ A pergunta é "a ficha já foi aberta?", não "tem movimentação?". Ficha sem evento
        // nenhum existe, e pelo critério antigo ela voltava para a fila em toda busca.
        if (isset(((array) $processo->extras)['ficha_lida_em'])) {
            return;
        }

        $this->respirar();

        try {
            $resposta = $provider->consultar($fonte->slug(), ['ficha_url' => $endereco, 'processo' => $processo->numero_cnj]);

            if ($resposta->status !== 'sucesso') {
                return;
            }

            $persistencia->gravar(
                $fonte,
                $resposta->raw,
                $this->userId,
                $processo->participante_id,
                $processo->cliente_id,
                $processo->numero_cnj,
            );
        } catch (\Throwable $e) {
            // Uma ficha que cai não derruba a fatia: o processo fica com a linha que já tinha.
            Log::warning('Ficha não completada', [
                'processo_id' => $id,
                'fonte' => $this->chaveFonte,
                'erro' => $e->getMessage(),
            ]);
        }
    }

    /** Fôlego entre fichas — é o que mantém a porta do tribunal aberta. */
    private function respirar(): void
    {
        usleep(max(0, (int) config('consultas.providers.eproc.completar_pausa_ms', 1000)) * 1000);
    }
}
