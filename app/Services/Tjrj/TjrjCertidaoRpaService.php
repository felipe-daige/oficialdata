<?php

namespace App\Services\Tjrj;

use App\Services\Captcha\DesafioNaAba;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Certidão de distribuição do TJRJ pelo CJE, dirigida no NAVEGADOR.
 *
 * Contrato das 6 telas e das seis armadilhas: `docs/provedores/tjrj/cje-no-navegador.md`.
 *
 * 🔴 **Por que existe.** O `TjrjCertidoesProvider` monta a sessão num `CookieJar`, compra um
 * token de hCaptcha e posta. Em 03/11/2026 CapSolver e 2Captcha tiraram o hCaptcha do catálogo, e
 * **não há meio-termo**: token é amarrado à sessão de quem o produziu, então resolver no
 * navegador e postar pelo PHP devolve recusa com token válido na mão — é o `ERL0033800` do
 * gov.br. Ou o fluxo inteiro vem para a aba, ou não vem.
 *
 * ⚠️ **O que este serviço NÃO decide, e continua do provider:** a comarca (o CJE é por comarca), a
 * finalidade, o teto de **10 requerimentos por dia por requerente** — que é o que torna "o
 * requerente é o próprio consultado" decisão de produto —, a entrega por e-mail e a conferência
 * gratuita. Aqui só se dirige a tela.
 */
class TjrjCertidaoRpaService
{
    public function __construct(
        private RpaClient $rpa = new RpaClient,
        private ?TwoCaptcha $captcha = null,
        private ?DesafioNaAba $laco = null,
    ) {}

    /**
     * Protocola um requerimento e devolve o número.
     *
     * @param  array{tipoPessoa?:string,nome?:string,documento?:string,email?:string,telefone?:string}  $requerente
     * @param  array{dataNascimento?:string,nomeMae?:string,nomePai?:string}  $requerido
     * @return array<string, mixed>
     */
    public function protocolar(
        array $requerente,
        string $competencia = 'CV',
        array $requerido = [],
        string $finalidade = '',
        string $complemento = '',
        string $comarcaId = '',
        bool $capital = false,
        string $comarcaPorta = '',
    ): array {
        $abertura = $this->rpa->tjrjCertidaoAbrir(
            $requerente, $competencia, $requerido, $finalidade, $complemento, $comarcaId, $capital, $comarcaPorta,
        );
        $sessao = (string) ($abertura['sessao'] ?? '');

        if ($sessao === '') {
            throw new RuntimeException('o contêiner não devolveu sessão do CJE');
        }

        try {
            $rodadas = $this->laco()->vencer(
                fn () => $this->rpa->tjrjCertidaoDesafio($sessao),
                fn (array $r) => $this->rpa->tjrjCertidaoResponderDesafio($sessao, $r),
                'tjrj',
            );

            $saida = $this->rpa->tjrjCertidaoProtocolar($sessao);
            $saida['rodadas_captcha'] = $rodadas;

            Log::warning('tjrj: requerimento PROTOCOLADO no tribunal', [
                'numero' => $saida['numeroRequerimento'] ?? null,
                'competencia' => $competencia,
                'rodadas' => $rodadas,
            ]);

            return $saida;
        } finally {
            // 🔴 Sempre devolver a aba. O varredor do contêiner cobre o esquecimento, mas até lá
            // um Chrome fica vivo dentro de 1 g de VPS e o teto de sessões trava o próximo pedido
            // — numa fila, isso vira indisponibilidade que ninguém explica.
            try {
                $this->rpa->tjrjCertidaoDescartar($sessao);
            } catch (\Throwable $e) {
                Log::warning('tjrj: não consegui descartar a sessão', ['sessao' => $sessao, 'erro' => $e->getMessage()]);
            }
        }
    }

    private function laco(): DesafioNaAba
    {
        return $this->laco ??= new DesafioNaAba($this->captcha);
    }
}
