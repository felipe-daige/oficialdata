<?php

namespace App\Services\Consultas\Providers;

use App\Models\FonteChamada;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\PausaProvedor;
use App\Services\Consultas\Saude\FonteSaudeService;
use App\Services\Provedores\RegistroCustoProvedor;
use App\Services\Provedores\RegistroTempoChamada;
use Illuminate\Support\Facades\Log;

/**
 * Decorator que observa a SAÚDE da origem em toda chamada ao provedor
 * (docs/plataforma/camada-consultas/saude-fontes.md).
 *
 * Existe porque a detecção precisa convergir num ponto só. Na primeira versão ela morava no
 * `ProcessarConsultaJob`, e por isso valia apenas para a Consulta CNPJ: as outras 11 entradas do
 * provedor — monitoramento de processos (o comando horário PAGO), vigilância de partes, clearance,
 * certidões de 2 etapas, expansão de páginas, ficha JUCESP, backfill de regime e os smokes —
 * chamavam direto e ficavam cegas. Uma origem podia cair, derrubar a varredura de todo mundo, e
 * nada aparecer em `/app/status` nem bloquear a venda.
 *
 * Envolvendo no `ProviderResolver`, qualquer feature (presente ou futura) que consulte uma origem
 * externa herda detecção, bloqueio de venda e trilha sem escrever uma linha.
 *
 * A observação é BEST-EFFORT por construção: `FonteSaudeService::registrar()` engole as próprias
 * exceções, porque este código roda depois de uma chamada já paga.
 */
final class ProviderObservado implements \App\Services\Consultas\Contracts\ProviderReconferivel, ConsultaProvider
{
    public function __construct(
        private ConsultaProvider $interno,
        private FonteSaudeService $saude,
        private FonteRegistry $registry,
        private RegistroCustoProvedor $custo,
        private ?RegistroTempoChamada $tempo = null,
    ) {}

    public function nome(): string
    {
        return $this->interno->nome();
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if (PausaProvedor::ativa($this->nome())) {
            return PausaProvedor::recusa();
        }

        // Slug sem fonte conhecida (endpoint chamado fora do catálogo, ex.: probe de descoberta)
        // não tem linha em `integracao_statuses` — não há status a publicar.
        $chave = $this->registry->chavePorSlug($slug, $this->interno->nome());

        // Tempo de TODA chamada, inclusive a que estoura: o timeout é o caso que mais pesa na
        // espera do cliente, e medir só as que responderam mostraria a origem mais rápida do que
        // ela é. Ver docs/plataforma/camada-consultas/tempo-por-fonte.md.
        $inicio = hrtime(true);

        try {
            $resposta = $this->interno->consultar($slug, $params);
        } catch (\Throwable $e) {
            $this->tempo?->registrar(
                $this->interno->nome(), $slug, $chave, FonteChamada::STATUS_EXCECAO, null, $this->msDesde($inicio),
            );

            // DNS, TLS e timeout sem resposta também alimentam o observador existente. Erro
            // de programação não é prova de indisponibilidade da origem.
            if ($chave !== null && $e instanceof \Illuminate\Http\Client\ConnectionException) {
                $this->saude->registrar($chave,
                    new RespostaProvider('retry', 0, [], 'Falha de transporte sem resposta da origem.', billable: false),
                    $this->identidadeDe($slug, $params));
            }

            throw $e;
        }

        // Uma espera local na fila não é uma chamada nem um voto na saúde da origem.
        if ($resposta->status === 'aguardando') {
            return $resposta;
        }

        $this->tempo?->registrar(
            $this->interno->nome(), $slug, $chave, $resposta->status, $resposta->httpCode, $this->msDesde($inicio),
        );

        if ($chave !== null) {
            $this->saude->registrar($chave, $resposta, $this->identidadeDe($slug, $params));
        }

        // Ledger de custo pelo mesmo motivo que a saúde mora aqui: é o ponto por onde TODA chamada
        // paga passa. No job, ele cobriria só a Consulta CNPJ, e as outras 11 entradas — inclusive
        // a varredura horária de processos, que é a que mais gasta — sairiam de graça na
        // contabilidade. Diferente da saúde, isto vale mesmo para slug fora do catálogo (`$chave`
        // nula): probe de descoberta também é dinheiro que saiu.
        $this->custo->registrar($this->interno->nome(), $slug, $chave, $resposta);

        if (in_array($resposta->status, ['retry', 'fatal'], true)) {
            $this->registrarFalha($slug, $chave, $resposta);
        }

        return $resposta;
    }

    /**
     * O motivo da tentativa, porque a seguinte o apaga: `_fontes_erro` guarda só o último e some quando
     * a fonte responde. No lote 1170 uma passada de R$ 1,48 falhou e nada dizia por quê.
     */
    private function registrarFalha(string $slug, ?string $chave, RespostaProvider $resposta): void
    {
        try {
            Log::warning('consulta.tentativa_falhou', [
                'consulta_lote_id' => $this->custo->loteAtual(),
                'origem' => $this->custo->origemAtual(),
                'fonte' => $this->custo->fonteAtual() ?? $chave,
                'provedor' => $this->interno->nome(),
                'slug' => $slug,
                'status' => $resposta->status,
                'codigo' => $resposta->httpCode,
                'custo' => $resposta->price,
                // CPF, CNPJ (inclusive alfanumérico) e número de processo não vão para o arquivo de log.
                'motivo' => mb_substr((string) preg_replace(
                    ['/\d[\d.\/-]{9,}\d/', '/\b[0-9A-Z]{2}\.?[0-9A-Z]{3}\.?[0-9A-Z]{3}\/?[0-9A-Z]{4}-?\d{2}\b/'],
                    '[documento]', (string) $resposta->mensagem,
                ), 0, 300),
            ]);
        } catch (\Throwable) {
            // Roda depois de uma chamada já paga: log indisponível não pode custar a resposta.
        }
    }

    /**
     * Repasse do `reconferir` ao provider embrulhado — a espera de tela de `FonteEsperaCurta`
     * pergunta ao provider RESOLVIDO, e o resolvido é sempre este decorator.
     *
     * 🔴 Sem este repasse o `instanceof ProviderReconferivel` falha em silêncio e a espera não
     * acontece: a fonte volta `retry` na primeira volta e o lote fecha em um segundo — exatamente o
     * defeito que a espera existe para corrigir. Decorator que não repassa capacidade some com ela.
     *
     * Fora da observação de saúde de propósito: reconferir NÃO chama a origem (lê a fila do RPA),
     * então não é evidência de que a origem está de pé ou caída. Registrar aqui encheria a série de
     * saúde com votos que não mediram nada.
     */
    public function reconferir(array $raw): ?RespostaProvider
    {
        return $this->interno instanceof \App\Services\Consultas\Contracts\ProviderReconferivel
            ? $this->interno->reconferir($raw)
            : null;
    }

    /** Mesmo repasse do `reconferir`, pelo mesmo motivo. */
    public function desistir(array $raw): ?RespostaProvider
    {
        return $this->interno instanceof \App\Services\Consultas\Contracts\ProviderReconferivel
            ? $this->interno->desistir($raw)
            : null;
    }

    /**
     * Documento do alvo, usado só para deduplicar votos por alvo distinto (o serviço hasheia antes
     * de guardar). Sem documento nos params — caso de fonte endereçada por número de processo ou
     * chave de acesso — devolve o identificador do próprio alvo, que serve igual para o dedup.
     */
    private function msDesde(int|float $inicio): int
    {
        return (int) round((hrtime(true) - $inicio) / 1_000_000);
    }

    private function documentoDe(array $params): string
    {
        foreach (['cnpj', 'cpf', 'documento', 'numero_processo', 'nfe', 'cte', 'placa', 'sql'] as $campo) {
            if (! empty($params[$campo]) && is_scalar($params[$campo])) {
                return (string) $params[$campo];
            }
        }

        return '';
    }

    private function identidadeDe(string $slug, array $params): string
    {
        return $this->interno instanceof \App\Services\Consultas\Contracts\ProviderComIdentidadeTecnica
            ? $this->interno->identidadeObservacao($slug, $params)
            : $this->documentoDe($params);
    }
}
