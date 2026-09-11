<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\RecaptchaV2Cascata;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Log;

/**
 * Certidões do **MPSP** (Ministério Público de São Paulo) pelo robô próprio — R$ 0 de provedor.
 *
 * A origem é o Atendimento ao Cidadão, **sem login**, e a certidão é expedida gratuitamente pela
 * internet. Não há revendedor no meio: o custo é o do captcha (~R$ 0,02) e o do nó de RPA.
 *
 * 🔴 **O captcha é resolvido AQUI e o token vai pronto ao robô** — mesmo desenho do TJMG. É
 * reCAPTCHA v2 de caixinha, sitekey fixa, e a `RecaptchaV2Cascata` já corre dois solvers em
 * paralelo (~13 s medidos). Um segundo solver dentro do contêiner duplicaria a máquina e as cópias
 * divergiriam no primeiro reajuste de preço.
 *
 * ⚠️ **Só o CÍVEL está publicado.** O criminal percorre o mesmo fluxo e a origem devolve `Erro 400`
 * no endpoint do relatório — medido 3 vezes em 2026-09-09, em PF e PJ. Como os dois caminhos batem
 * no MESMO endpoint e só muda o tipo no payload, o defeito é do servidor deles. O provider aceita
 * `Criminal` porque o dia em que voltar não deve exigir deploy; quem decide o que se vende é a
 * fonte, não este arquivo.
 *
 * ⚠️ **A origem limita cadência.** Medido no mesmo dia: cerca de 10 pedidos numa hora e ela passa a
 * falhar de formas variadas, inclusive no caminho que funcionava. Por isso a falha é `retry` por
 * padrão — o que parece defeito costuma ser a origem pedindo espaço.
 */
class RpaMpspProvider implements ConsultaProvider
{
    public function __construct(
        private RpaClient $rpa = new RpaClient,
        private ?RecaptchaV2Cascata $captcha = null,
    ) {}

    public function nome(): string
    {
        return 'rpa_mpsp';
    }

    /**
     * @param  array{tipo_certidao?:string, tipo_pessoa?:string, nome?:string, documento?:string, nascimento?:string, nome_mae?:string}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $tipoCertidao = ($params['tipo_certidao'] ?? 'Civil') === 'Criminal' ? 'Criminal' : 'Civil';
        $nome = trim((string) ($params['nome'] ?? ''));
        $documento = preg_replace('/\D/', '', (string) ($params['documento'] ?? ''));

        if ($nome === '' || $documento === '') {
            // Recusa NOSSA, antes de gastar captcha: a origem exige os dois e devolveria erro de
            // preenchimento depois de já termos pago o solver.
            return $this->resposta([
                'status_consulta' => 'fatal',
                'codigo' => 'ENTRADA_INCOMPLETA',
                'mensagem' => 'O MPSP exige nome/razão social e o documento do consultado.',
            ]);
        }

        $token = $this->captcha()->resolver(
            (string) config('rpa.mpsp.captcha.sitekey'),
            (string) config('rpa.mpsp.captcha.pagina'),
        );

        if ($token === null || $token === '') {
            // Sem token o robô nem sai: o formulário não submete. `retry` porque solver fora do ar
            // é estado passageiro, não recusa da origem.
            return $this->resposta([
                'status_consulta' => 'retry',
                'codigo' => 'CAPTCHA_NAO_RESOLVIDO',
                'mensagem' => 'Não foi possível resolver o desafio do portal do MPSP agora.',
            ]);
        }

        $r = $this->rpa->mpspCertidao(
            $tipoCertidao,
            strtoupper((string) ($params['tipo_pessoa'] ?? 'PJ')) === 'PF' ? 'PF' : 'PJ',
            $nome,
            $documento,
            $token,
            $params['nascimento'] ?? null,
            $params['nome_mae'] ?? null,
        );

        if (($r['estado'] ?? '') !== 'SUCESSO') {
            return $this->resposta($this->falha($r, 'MPSP não entregou a certidão'));
        }

        $pedido = is_array($r['pedido'] ?? null) ? $r['pedido'] : [];

        return $this->resposta([
            'status_consulta' => 'sucesso',
            'tipo_certidao' => $r['tipo_certidao'] ?? $tipoCertidao,
            // 🔴 O código de validação é a PROCEDÊNCIA: sem ele o PDF de duas consultas fica
            // indistinguível, e o destinatário do parecer não tem como conferir no portal.
            'codigo_validacao' => $r['codigo_validacao'] ?? ($pedido['HashValido'] ?? null),
            'emitida_em' => $r['emitida_em'] ?? ($pedido['DataEmissao'] ?? null),
            'nome' => $pedido['Nome'] ?? $nome,
            'documento' => $pedido['DocumentoIdentificacao'] ?? $documento,
            'url_documento' => $r['url_documento'] ?? null,
            // Caminho RELATIVO a `storage/app`, como o CNDT e o TJMG devolvem. Quem adota o
            // arquivo para `comprovantes/{user}/` é o `ProcessarConsultaJob` — só ele tem o
            // `userId`.
            'arquivo_rpa' => $r['arquivo'] ?? null,
            // Texto CRU do PDF (via `pdftotext` no contêiner). Quem transforma em veredito é a
            // FONTE — o provider não decide se alguém consta, pela mesma regra do Portal da
            // Transparência.
            'texto' => $r['texto'] ?? null,
        ]);
    }

    /**
     * Falha do contêiner virando resposta do provider.
     *
     * `retry` por padrão e `fatal` só no que exige decisão humana — repetir captcha ou credencial
     * recusada aproxima o bloqueio da origem (mesma regra do `RpaTjmgProvider`).
     */
    private function falha(array $r, string $mensagem): array
    {
        $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');

        Log::warning('mpsp: '.$mensagem, ['codigo' => $codigo, 'mensagem' => $r['mensagem'] ?? null]);

        return [
            'status_consulta' => in_array($codigo, RpaClient::CODIGOS_HUMANOS, true) ? 'fatal' : 'retry',
            'codigo' => $codigo,
            'mensagem' => $r['mensagem'] ?? $mensagem,
        ];
    }

    /** Resolvido tarde para o teste poder injetar sem tocar no construtor das 3 dependências. */
    private function captcha(): RecaptchaV2Cascata
    {
        return $this->captcha ??= app(RecaptchaV2Cascata::class);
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
