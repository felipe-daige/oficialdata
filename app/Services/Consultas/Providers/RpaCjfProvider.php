<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Log;

/**
 * Certidão Unificada da Justiça Federal (**CJF**) pelo robô próprio — R$ 0 de provedor.
 *
 * Caminho direto das `certidao_trf` / `certidao_trf_criminal`, que saíam pela revenda a R$ 0,23
 * médios (33 chamadas no ledger de 31/08 a 24/09/2026). A certidão é gratuita na origem e o
 * reCAPTCHA v3 do portal está desligado no próprio front, então não há solver a pagar: o custo é
 * o nó de RPA. Contrato e medições: `docs/plataforma/rpa/cjf-certidao-unificada.md`.
 *
 * O provider não decide veredito: entrega o texto cru do PDF e as regiões que vieram. Quem lê
 * "NÃO CONSTAM" é a fonte ({@see \App\Services\Consultas\Fontes\Advocacia\CertidaoTrfDiretaFonteBase}).
 */
class RpaCjfProvider implements ConsultaProvider
{
    /**
     * Respostas já trazidas por {@see antecipar()}, por `TIPO|documento`, consumidas UMA vez.
     *
     * Estático de propósito: o provider é resolvido de novo a cada fonte, e a antecipação acontece
     * antes do laço do job. Validade curta — resposta velha de outro lote nunca pode ser servida.
     *
     * @var array<string, array{r: array, email: string, em: int}>
     */
    private static array $antecipados = [];

    private const VALIDADE_ANTECIPADO_S = 600;

    public function __construct(private RpaClient $rpa = new RpaClient) {}

    /**
     * Pede de uma vez, em paralelo, as certidões do CJF que o mesmo alvo vai precisar.
     *
     * ⚡ Medido em 2026-09-28 (CPF, cível + criminal + eleitoral): 13,8 s pelo robô contra ~35 s em
     * sequência. Quem chama é o `ProcessarConsultaJob`, ANTES do laço de fontes; o laço continua
     * igual — cada fonte chama `consultar()` e recebe a resposta que já está aqui. Falhou a
     * antecipação, nada fica guardado e cada fonte vai ao robô sozinha, como antes.
     *
     * @param  list<array{tipo: string, email: string}>  $pedidos
     */
    public function antecipar(string $documento, array $pedidos): int
    {
        $documento = (string) preg_replace('/\D/', '', $documento);
        $r = $this->rpa->cjfCertidoes($documento, $pedidos);

        $guardados = 0;
        foreach ((array) ($r['resultados'] ?? []) as $tipo => $resultado) {
            $email = collect($pedidos)->firstWhere('tipo', $tipo)['email'] ?? '';
            self::$antecipados[strtoupper((string) $tipo).'|'.$documento] = ['r' => (array) $resultado, 'email' => $email, 'em' => now()->getTimestamp()];
            $guardados++;
        }

        return $guardados;
    }

    /** Para os testes: nenhuma resposta antecipada sobrevive entre casos. */
    public static function esquecerAntecipados(): void
    {
        self::$antecipados = [];
    }

    public function nome(): string
    {
        return 'rpa_cjf';
    }

    /**
     * @param  array{tipo?:string, documento?:string, email?:string, nome_social?:string, orgaos?:list<string>, anexar_a?:string}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $tipo = match (strtoupper((string) ($params['tipo'] ?? ''))) {
            'CRIM' => 'CRIM',
            'ELE' => 'ELE',
            default => 'CIV',
        };
        $documento = preg_replace('/\D/', '', (string) ($params['documento'] ?? ''));
        $email = trim((string) ($params['email'] ?? ''));

        if (! in_array(strlen($documento), [11, 14], true) || $email === '') {
            // Recusa NOSSA, antes de abrir navegador: sem documento ou sem o endereço do pedido não
            // há o que pedir, e sem o endereço a certidão que atrasar não teria como voltar.
            return $this->resposta([
                'status_consulta' => 'fatal',
                'codigo' => 'ENTRADA_INCOMPLETA',
                'mensagem' => 'A Certidão Unificada exige o CPF/CNPJ do consultado e o e-mail de sistema do pedido.',
            ]);
        }

        // Resposta antecipada (pedido em lote) vale só para o pedido CHEIO — reconsulta de região
        // (`orgaos`/`anexar_a`) é outra pergunta e vai sempre ao robô.
        $chave = $tipo.'|'.$documento;
        $antecipado = empty($params['orgaos']) && empty($params['anexar_a']) ? (self::$antecipados[$chave] ?? null) : null;
        unset(self::$antecipados[$chave]);

        if ($antecipado !== null && now()->getTimestamp() - $antecipado['em'] <= self::VALIDADE_ANTECIPADO_S) {
            $r = $antecipado['r'];
            // O e-mail que FOI à origem é o do pedido antecipado, e é por ele que um PDF tardio casa.
            $email = $antecipado['email'];
        } else {
            $r = $this->rpa->cjfCertidao(
                $tipo,
                $documento,
                $email,
                $params['nome_social'] ?? null,
                array_values((array) ($params['orgaos'] ?? [])),
                $params['anexar_a'] ?? null,
            );
        }

        if (($r['estado'] ?? '') !== 'SUCESSO') {
            return $this->resposta($this->falha($r));
        }

        return $this->resposta([
            'status_consulta' => 'sucesso',
            'tipo' => $r['tipo'] ?? $tipo,
            'pdf' => (bool) ($r['pdf'] ?? false),
            // Relativo a `storage/app`; quem adota para `comprovantes/{user}/` é o job.
            'arquivo_rpa' => $r['arquivo'] ?? null,
            'texto' => $r['texto'] ?? null,
            'orgaos_pedidos' => array_values((array) ($r['orgaos_pedidos'] ?? [])),
            'orgaos_emitidos' => array_values((array) ($r['orgaos_emitidos'] ?? [])),
            'tentativas' => array_values((array) ($r['tentativas'] ?? [])),
            // A fonte corrige por eles o endereço de correlação (ver `antecipar()`).
            'documento' => $documento,
            'email_usado' => $email,
        ]);
    }

    /**
     * `retry` por padrão; `fatal` só no que exige decisão humana. A borda do CJF é um F5 que
     * bloqueia o IP por minutos depois de poucas recusas — martelar piora, esperar resolve.
     */
    private function falha(array $r): array
    {
        $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');

        Log::warning('cjf: certidão unificada não entregue', ['codigo' => $codigo, 'mensagem' => $r['mensagem'] ?? null]);

        return [
            // `FORMA_INESPERADA` não-recuperável é o CJF recusando o pedido com 4xx (documento que
            // a origem não aceita) — resposta DELES, que repetir não muda.
            'status_consulta' => in_array($codigo, RpaClient::CODIGOS_HUMANOS, true)
                || ($codigo === 'FORMA_INESPERADA' && ($r['recuperavel'] ?? null) === false)
                ? 'fatal' : 'retry',
            'codigo' => $codigo,
            'mensagem' => $r['mensagem'] ?? 'O CJF não entregou a certidão agora.',
        ];
    }

    private function resposta(array $raw): RespostaProvider
    {
        $status = (string) ($raw['status_consulta'] ?? 'retry');

        if (! in_array($status, ['sucesso', 'retry', 'fatal'], true)) {
            $status = 'retry';
        }

        return new RespostaProvider(
            $status,
            $status === 'sucesso' ? 200 : 0,
            $raw,
            $raw['mensagem'] ?? null,
        );
    }
}
