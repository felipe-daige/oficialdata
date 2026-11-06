<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Log;

/**
 * Certidão Negativa de Nada Consta do **TJES** pelo robô próprio — R$ 0 de provedor, sem captcha.
 *
 * 🔴 **O ES só abre com Chrome honesto MAIS saída residencial** (medido 2026-11-05): curl do
 * datacenter, curl do residencial e Chrome honesto do datacenter levam `403` do `awselb/2.0`. Por
 * isso a rota mora no nó `rpa-tjes`, que tem a credencial do proxy; o `rpa-1` não tem e não pode
 * ganhar env sem recreate (lá vivem os Chromes de login gov.br). Quem roteia é
 * `RpaClient::baseUrlDe()`.
 *
 * ⚠️ **Nenhuma decisão de veredito aqui.** O robô devolve o texto da certidão e o `nada_consta`
 * literal; quem resolve "Negativa"/"INDETERMINADO" é a FONTE, pela mesma regra do MPSP e das
 * certidões de tribunal. Sem a frase, o veredito é INDETERMINADO — nunca "Positiva".
 *
 * ⚠️ A InfoSimples **não tem slug de ES**: não há fallback pago por baixo. Falha aqui é desfecho
 * honesto, sem certidão e sem cobrança.
 */
class RpaTjesProvider implements ConsultaProvider
{
    public function __construct(private RpaClient $rpa = new RpaClient) {}

    public function nome(): string
    {
        return 'rpa_tjes';
    }

    /**
     * @param  array{pessoa?:string, documento?:string, nome?:string, instancia?:string, natureza?:string, nome_mae?:string, nome_pai?:string}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $pessoa = strtoupper((string) ($params['pessoa'] ?? 'PJ')) === 'PF' ? 'PF' : 'PJ';
        $documento = preg_replace('/\D/', '', (string) ($params['documento'] ?? ''));
        $nome = trim((string) ($params['nome'] ?? ''));
        $mae = trim((string) ($params['nome_mae'] ?? ''));

        // Recusa NOSSA, antes de abrir navegador: a origem exige estes campos e devolveria o
        // formulário de volta depois de já termos gasto banda do proxy pago.
        if ($documento === '' || $nome === '' || ($pessoa === 'PF' && $mae === '')) {
            return $this->resposta([
                'status_consulta' => 'fatal',
                'codigo' => 'ENTRADA_INCOMPLETA',
                'mensagem' => $pessoa === 'PF'
                    ? 'A certidão do TJES exige CPF, primeiro nome e o nome da mãe do consultado.'
                    : 'A certidão do TJES exige o CNPJ e a razão social do consultado.',
            ]);
        }

        $r = $this->rpa->tjesCertidao(
            $documento,
            $nome,
            (string) ($params['instancia'] ?? '1'),
            (string) ($params['natureza'] ?? '99'),
            $pessoa,
            $mae !== '' ? $mae : null,
            trim((string) ($params['nome_pai'] ?? '')) !== '' ? trim((string) $params['nome_pai']) : null,
        );

        if (($r['estado'] ?? '') !== 'SUCESSO') {
            return $this->resposta($this->falha($r));
        }

        /*
         * 🔴 O IMPEDIMENTO é o desfecho POSITIVO do TJES: a origem achou registros e por isso não
         * emite a negativa online (medido em 2026-11-05: "identificou registros em 26 processos").
         * É `sucesso` porque a pergunta foi respondida — o que falta é o PDF, não a informação.
         */
        if (($r['impedimento'] ?? false) === true) {
            /*
             * 🔴 Impedimento SEM contagem não é veredito — pode ser identificação fraca (a própria
             * tela pede para revisar os dados). Regra da casa (2026-10-15): cobra quando a origem
             * diz algo CONCLUSIVO sobre o alvo, estorna quando não diz. Então sem o número a
             * resposta é `fatal` com `origemRespondeu` — a origem está viva (não é queda), e nada
             * é cobrado. É o mesmo desenho do TJRS "não fornecido por meio eletrônico".
             */
            if ((int) ($r['processos_encontrados'] ?? 0) <= 0) {
                return new RespostaProvider('fatal', 0, [
                    'status_consulta' => 'fatal',
                    'codigo' => 'IMPEDIMENTO_SEM_CONTAGEM',
                    'mensagem' => trim((string) ($r['mensagem_origem'] ?? ''))
                        ?: 'O TJES não emitiu a certidão online e não informou quantos registros encontrou. '
                            .'Pode ser identificação insuficiente; confira os dados. Nada foi cobrado.',
                ], null, billable: false, price: 0.0, origemRespondeu: true);
            }

            return $this->resposta([
                'status_consulta' => 'sucesso',
                'impedimento' => true,
                'processos_encontrados' => $r['processos_encontrados'] ?? null,
                'mensagem_origem' => $r['mensagem_origem'] ?? null,
                'instancia' => $r['instancia'] ?? ($params['instancia'] ?? '1'),
                'natureza' => $r['natureza'] ?? ($params['natureza'] ?? '99'),
                'natureza_rotulo' => $r['natureza_rotulo'] ?? null,
                'nome' => $r['nome'] ?? $nome,
                'documento' => $r['documento'] ?? $documento,
                'texto' => $r['texto'] ?? null,
            ]);
        }

        return $this->resposta([
            'status_consulta' => 'sucesso',
            // 🔴 O número é a PROCEDÊNCIA: é com ele que o destinatário confere a certidão em
            // `/certidao-negativa/autenticidade`. Sem ele, dois PDFs ficam indistinguíveis.
            'certidao_numero' => $r['numero'] ?? null,
            'nada_consta' => $r['nada_consta'] ?? null,
            'emitida_em' => $r['emitida_em'] ?? null,
            'validade_ate' => $r['validade_ate'] ?? null,
            'validade_dias' => $r['validade_dias'] ?? null,
            'instancia' => $r['instancia'] ?? ($params['instancia'] ?? '1'),
            'natureza' => $r['natureza'] ?? ($params['natureza'] ?? '99'),
            'natureza_rotulo' => $r['natureza_rotulo'] ?? null,
            'nome' => $r['nome'] ?? $nome,
            'documento' => $r['documento'] ?? $documento,
            // Caminho RELATIVO a `storage/app`; quem adota para `comprovantes/{user}/` é o
            // `ProcessarConsultaJob`, único que tem o `userId`.
            'arquivo_rpa' => $r['arquivo'] ?? null,
            'texto' => $r['texto'] ?? null,
        ]);
    }

    /**
     * Falha do contêiner virando resposta do provider. `retry` por padrão: `403` do balanceador e
     * lentidão do portal são passageiros, e o que exige decisão humana está em `CODIGOS_HUMANOS`.
     */
    private function falha(array $r): array
    {
        $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');

        Log::warning('tjes: certidão não entregue', ['codigo' => $codigo, 'mensagem' => $r['mensagem'] ?? null]);

        /*
         * 🔴 O TJES CONFERE os dados contra o cadastro antes de emitir e devolve o motivo escrito —
         * medido em 2026-11-05: "O nome da mãe informado não corresponde ao cadastro". Repetir com
         * o mesmo dado falha para sempre, então é `fatal`, e a frase da ORIGEM vai ao cliente: é
         * ela que diz o que corrigir. Nada é cobrado em qualquer dos dois caminhos.
         */
        $recusaDeDado = in_array($codigo, ['CADASTRO_DIVERGENTE', 'ENTRADA_RECUSADA'], true);

        return [
            'status_consulta' => $recusaDeDado || in_array($codigo, RpaClient::CODIGOS_HUMANOS, true) ? 'fatal' : 'retry',
            'codigo' => $codigo,
            'mensagem' => $recusaDeDado
                ? trim((string) ($r['mensagem'] ?? 'O TJES recusou os dados informados.'))
                    .' O TJES confere os dados contra o cadastro oficial antes de emitir; corrija a grafia na ficha e peça de novo. Nada foi cobrado.'
                : ($r['mensagem'] ?? 'O TJES não entregou a certidão.'),
        ];
    }

    private function resposta(array $raw): RespostaProvider
    {
        $status = (string) ($raw['status_consulta'] ?? 'retry');

        if (! in_array($status, ['sucesso', 'retry', 'fatal'], true)) {
            $status = 'retry';
        }

        return new RespostaProvider($status, $status === 'sucesso' ? 200 : 0, $raw, $raw['mensagem'] ?? null);
    }
}
