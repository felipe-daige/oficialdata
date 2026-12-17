<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

abstract class SpDucProvider implements ConsultaProvider
{
    private const LIMITE = 'sp-iptu-certidao';

    private const TRAVA = 'sp-iptu-certidao-emissao';

    public function __construct(
        protected RpaClient $rpa = new RpaClient,
        private TwoCaptcha $captcha = new TwoCaptcha,
    ) {}

    public function nome(): string
    {
        return 'sp_certidao_anonima';
    }

    abstract protected function iniciar(string $identificador): array;

    abstract protected function traduzir(array $resposta, string $identificador, array $contexto): RespostaProvider;

    protected function solicitar(string $identificador, array $contexto): RespostaProvider
    {
        // 🔴 Uma emissão de SP por vez na aplicação inteira: o robô só tem uma vaga. Sem a trava, um
        // lote com dois imóveis de SP em workers paralelos fazia o segundo bater em "já há uma
        // certidão de SP em andamento". Quem não consegue a vez a tempo volta `retry`.
        $prazoTotal = max(60, (int) config('rpa.sp_iptu.prazo_total', 420));

        try {
            return Cache::lock(self::TRAVA, $prazoTotal + 30)->block(
                max(0, (int) config('rpa.sp_iptu.espera_vez', 120)),
                fn () => $this->emitir($identificador, $contexto, $prazoTotal),
            );
        } catch (LockTimeoutException) {
            return $this->falha('retry', 423, 'Outra certidão de São Paulo está sendo emitida. A certidão será tentada de novo.');
        }
    }

    /** @param array<string, string> $contexto */
    private function emitir(string $identificador, array $contexto, int $prazoTotal): RespostaProvider
    {
        $porHora = max(1, (int) config('rpa.sp_iptu.max_por_hora', 20));

        if (RateLimiter::tooManyAttempts(self::LIMITE, $porHora)) {
            return $this->falha('retry', 429, 'Limite de emissões por hora na Prefeitura de São Paulo atingido. A certidão será tentada de novo.');
        }

        RateLimiter::hit(self::LIMITE, 3600);

        $tetos = [
            'form' => max(1, (int) config('rpa.sp_iptu.tentativas_form', 3)),
            'f5' => max(1, (int) config('rpa.sp_iptu.tentativas_f5', 3)),
        ];
        $usados = ['form' => 0, 'f5' => 0];
        $inicio = now()->getTimestamp();

        $resposta = $this->iniciar($identificador);

        while (($resposta['estado'] ?? null) === 'CAPTCHA_PENDENTE') {
            $sessao = (string) ($resposta['sessao'] ?? '');
            $tipo = ($resposta['tipo'] ?? '') === 'f5' ? 'f5' : 'form';

            if ($usados[$tipo] >= $tetos[$tipo]) {
                return $this->abandonar($sessao, $tipo === 'f5'
                    ? 'O desafio de segurança da Prefeitura de São Paulo não foi vencido. A certidão será tentada de novo.'
                    : 'O código da imagem da Prefeitura de São Paulo não foi aceito. A certidão será tentada de novo.');
            }

            // Até 7 chamadas ao robô: o total precisa caber no `--timeout` do worker.
            if (now()->getTimestamp() - $inicio >= $prazoTotal) {
                return $this->abandonar($sessao, 'A emissão na Prefeitura de São Paulo passou do prazo. A certidão será tentada de novo.');
            }

            $tamanho = (int) ($resposta['tamanhoEsperado'] ?? ($tipo === 'f5' ? 6 : 4));
            $codigo = $this->captcha->resolverImagem((string) ($resposta['imagemBase64'] ?? ''), [
                'case' => true, 'min' => $tamanho, 'max' => $tamanho,
            ]);
            $codigo = trim((string) $codigo);

            // Leitura de outro tamanho é recusa certa: responder gastaria uma rodada na F5 à toa.
            if ($codigo === '' || mb_strlen($codigo) !== $tamanho) {
                return $this->abandonar($sessao, 'O código da imagem da Prefeitura de São Paulo não foi lido. A certidão será tentada de novo.');
            }

            $usados[$tipo]++;
            $resposta = $this->rpa->spIptuResponder($sessao, $codigo);
        }

        return $this->traduzir($resposta, $identificador, $contexto);
    }

    /**
     * Desiste com a aba ainda aberta no robô: fecha-a na hora (senão a única vaga de SP fica presa
     * até o TTL de 3 min) e devolve `retry`.
     */
    private function abandonar(string $sessao, string $mensagem): RespostaProvider
    {
        if ($sessao !== '') {
            $this->rpa->spIptuEncerrar($sessao);
        }

        return $this->falha('retry', 0, $mensagem);
    }

    protected function falha(
        string $status,
        int $http,
        string $mensagem,
        ?bool $origemRespondeu = null,
        bool $semRetentativa = false,
    ): RespostaProvider {
        return new RespostaProvider($status, $http, ['mensagem' => $mensagem], $mensagem,
            billable: false, price: 0.0, origemRespondeu: $origemRespondeu, semRetentativa: $semRetentativa);
    }
}
