<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Sleep;

/**
 * JUCESP Online lido pelo NOSSO robô, com o certificado A1 — R$ 0,00 de provedor.
 *
 * Irmão do `esaj` em natureza (origem pública que substitui uma fonte paga) e do `pje` em caminho
 * (precisa de navegador). O portal do estado autentica por mTLS no próprio domínio, então esta é a
 * rara origem GOV que escapa do gov.br — e do hCaptcha invisível que tranca a JUCER.
 *
 * ## As duas chamadas, e por que não é uma
 *
 * O portal pede um código de imagem de 5 caracteres depois de algumas buscas na mesma conta. Quem
 * resolve é o {@see CapSolver} (a chave mora aqui, não no nó), então o fluxo é:
 *
 *     POST /jucesp/socio-empresas          → SUCESSO|VAZIO, ou CAPTCHA_PENDENTE + a imagem
 *     CapSolver::resolverImagem()          → ~0,2 s
 *     POST /jucesp/socio-empresas/captcha  → responde NA MESMA ABA e colhe a relação
 *
 * 🔴 A aba fica VIVA entre as duas: o `guid` do desafio morre com ela, e reabrir a busca para
 * responder geraria um desafio novo, invalidando o que já foi resolvido. Mesmo desenho do login da
 * JUCER e da certidão do TJMG.
 *
 * ## Vocabulário de saída
 *
 * `billable: false` e `price: 0.0` em TODAS as respostas, sem exceção — não há fatura deste lado, e
 * declarar preço de venda aqui inventaria gasto em `provedor_custos`
 * ([[feedback-price-billable-e-custo-do-provedor]]).
 *
 * 🔴 `nao_encontrado` só sai quando o robô devolve `VAZIO`, que por sua vez só nasce quando a
 * ORIGEM escreveu "não encontrou nenhuma empresa correspondente". Captcha não resolvido, sessão
 * perdida ou layout novo saem como `retry`/`fatal` — nunca como ausência de vínculo. A fonte paga
 * gêmea passou 6 semanas fora da vitrine por causa de um vazio que parecia resposta.
 */
class JucespProvider implements ConsultaProvider
{
    private const TAMANHO_CAPTCHA = 5;

    public function __construct(
        private RpaClient $rpa = new RpaClient,
        private ?CapSolver $captcha = null,
    ) {
        $this->captcha ??= app(CapSolver::class);
    }

    public function nome(): string
    {
        return 'jucesp';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = (string) ($params['documento'] ?? '');

        if ($documento === '') {
            return $this->falha('fatal', 'Documento do sócio ausente.');
        }

        $tentativas = max(1, (int) config('rpa.jucesp.tentativas_captcha', 3));
        $resposta = $this->rpa->jucespSocioEmpresas($documento);

        for ($i = 0; $i < $tentativas; $i++) {
            if (($resposta['estado'] ?? null) !== 'CAPTCHA_PENDENTE') {
                break;
            }

            $codigo = $this->captcha->resolverImagem((string) ($resposta['imagemBase64'] ?? ''), ['case' => true]);

            if ($codigo === null || trim($codigo) === '') {
                return $this->falha('retry', 'O solucionador não leu o código da imagem da JUCESP.');
            }

            // 🔴 MAIÚSCULAS: o desafio só desenha letras maiúsculas e dígitos, e o CapSolver devolve
            // minúsculas mesmo com `case: true` (`grnqz`, `9fart` — 2026-09-24). A mesma busca
            // passou respondida como `Z9GZ4`. Converter acerta com ou sem diferenciação na origem.
            $codigo = strtoupper(trim($codigo));

            // O campo é `maxlength=5`: leitura de outro tamanho é recusa certa, e responder mataria
            // a aba de graça. Pede um desafio novo no lugar.
            if (strlen($codigo) !== self::TAMANHO_CAPTCHA) {
                if ($i + 1 < $tentativas) {
                    $resposta = $this->rpa->jucespSocioEmpresas($documento);
                }

                continue;
            }

            // 🔴 Responder na hora é recusa certa, mesmo com o código CERTO: medido em 2026-09-24,
            // 0 de 8 aceitos a ~0,25 s do desafio contra 4 de 5 esperando 15 s — com leituras do
            // CapSolver conferidas na imagem. O portal trata resposta instantânea como robô.
            Sleep::for((int) config('rpa.jucesp.espera_captcha_segundos', 15))->seconds();

            $resposta = $this->rpa->jucespSocioCaptcha((string) ($resposta['sessao'] ?? ''), $codigo);

            // Recusa = o OCR errou, e a aba já morreu do lado do robô. A rodada seguinte precisa de
            // uma BUSCA nova (desafio novo), não de outra resposta na mesma sessão.
            if (($resposta['codigo'] ?? null) === 'CAPTCHA_RECUSADO' && $i + 1 < $tentativas) {
                $resposta = $this->rpa->jucespSocioEmpresas($documento);
            }
        }

        // Acabaram as tentativas com um desafio ainda aberto: é o solucionador que não acertou, não
        // a origem que recusou o alvo. Transitório — nunca `fatal`.
        if (($resposta['estado'] ?? null) === 'CAPTCHA_PENDENTE') {
            return $this->falha('retry', 'O solucionador não leu o código da imagem da JUCESP.');
        }

        return $this->traduzir($resposta);
    }

    /** O vocabulário do robô (`ESTADO`/`CODIGO`) dito no vocabulário da camada de consultas. */
    private function traduzir(array $resposta): RespostaProvider
    {
        $estado = (string) ($resposta['estado'] ?? '');

        if ($estado === 'SUCESSO' || $estado === 'VAZIO') {
            return new RespostaProvider(
                $estado === 'SUCESSO' ? 'sucesso' : 'nao_encontrado',
                200,
                // Shape da fonte PAGA, de propósito: `JucespNireSocioFonte::mapearSucesso()` lê
                // `data[0].resultados[]` e não precisa saber por qual caminho o dado chegou.
                ['data' => [[
                    'resultados' => array_map(static fn (array $e) => [
                        'nire' => $e['nire'] ?? null,
                        'empresa' => $e['empresa'] ?? null,
                        'municipio' => $e['municipio'] ?? null,
                    ], $resposta['empresas'] ?? []),
                ]]],
                billable: false,
                price: 0.0,
            );
        }

        // `recuperavel` do robô decide retry vs fatal: captcha recusado e sessão vencida voltam;
        // documento inválido e layout novo, não.
        $status = ($resposta['recuperavel'] ?? false) ? 'retry' : 'fatal';

        return $this->falha($status, (string) ($resposta['mensagem'] ?? 'A JUCESP não respondeu.'));
    }

    private function falha(string $status, string $mensagem): RespostaProvider
    {
        return new RespostaProvider($status, 0, [], $mensagem, billable: false, price: 0.0);
    }
}
