<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rpa\RpaClient;
use App\Support\ComarcaTjmg;
use Illuminate\Support\Facades\Log;

/**
 * Provider das certidões judiciais do TJMG, pelo contêiner de RPA (portal RUPE).
 *
 * Contrato medido e provado em produção em 2026-08-27 — solicitação `202608270035507109`, liberada
 * no mesmo minuto, R$ 0,00. Desenho: `docs/verticais/advocacia/certidao-tjmg-rupe.md`.
 *
 * **O fluxo tem três chamadas e um e-mail no meio**, e é isso que o torna diferente de tudo:
 *
 *   1. `iniciar`  — monta a solicitação e pede o código de verificação; a aba fica ABERTA;
 *   2. o TJMG manda o código para a caixa de sistema, que o IMAP do Laravel lê;
 *   3. `confirmar` — devolve o código na MESMA sessão e grava; devolve o número da solicitação;
 *   4. `andamento` — lê a situação e baixa o PDF quando liberado.
 *
 * 🔴 **A emissão costuma ser IMEDIATA.** Medido: liberada no mesmo minuto do pedido. Os "2 dias
 * úteis" da cartilha da Corregedoria são o TETO do caminho lento (quando o sistema acha
 * inconsistência), não a regra. Por isso este provider tenta o andamento logo depois de gravar: na
 * maioria dos casos a certidão já está lá, e a consulta fecha em tela.
 *
 * ⚠️ **O captcha só é resolvido no ANDAMENTO.** Na criação, a própria página roda o grecaptcha no
 * nosso chromium (o botão visível chama a função do iframe) — não gasta CapSolver.
 */
class RpaTjmgProvider implements ConsultaProvider
{
    public function __construct(
        private RpaClient $rpa = new RpaClient,
        private CapSolver $captcha = new CapSolver,
    ) {}

    public function nome(): string
    {
        return 'rpa_tjmg';
    }

    /**
     * Executa o pedido inteiro, do zero ao PDF.
     *
     * @param  array{natureza:string, documento:string, nome:string, comarca_id:int, comarca_nome?:string}  $params
     * @return array<string, mixed>
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $inbox = app(\App\Services\Consultas\Inbox\CodigoVerificacaoTjmg::class);

        // Fotografa a caixa ANTES do clique que dispara o e-mail. Se o TJMG entregar entre o
        // retorno do RPA e o primeiro poll, o código continua sendo reconhecido como novo.
        $codigosAntes = $inbox->codigos();

        $inicio = $this->rpa->tjmgIniciarCertidao([
            'nomePesquisado' => (string) ($params['nome'] ?? ''),
            'documento' => (string) ($params['documento'] ?? ''),
            'natureza' => (string) ($params['natureza'] ?? 'CIVEL'),
            'comarcaId' => (int) ($params['comarca_id'] ?? 0),
        ], '');

        if (($inicio['estado'] ?? '') !== 'SUCESSO' || empty($inicio['sessao'])) {
            return $this->resposta($this->falha($inicio, 'não foi possível abrir a solicitação no TJMG'));
        }

        // 🔴 O código só vale na sessão que o `iniciar` deixou aberta, e ela tem teto curto no
        // contêiner. Quem lê a caixa é o `CodigoVerificacaoTjmg`, que é a peça que espera o e-mail.
        $codigo = $inbox->esperar(null, 15, $codigosAntes);

        if ($codigo === null) {
            return $this->resposta($this->falha([], 'o código de verificação do TJMG não chegou na caixa de sistema'));
        }

        $gravado = $this->rpa->tjmgConfirmarCertidao((string) $inicio['sessao'], $codigo, '');

        if (($gravado['estado'] ?? '') !== 'SUCESSO' || empty($gravado['numeroSolicitacao'])) {
            return $this->resposta($this->falha($gravado, 'a solicitação não foi gravada no TJMG'));
        }

        $numero = (string) $gravado['numeroSolicitacao'];
        $natureza = strtoupper((string) ($params['natureza'] ?? 'CIVEL'));

        // 🔴 O NÚMERO VAI PARA O LOG ANTES DE QUALQUER OUTRA ETAPA. A partir daqui existe uma
        // solicitação real no tribunal, e o job ainda pode morrer no timeout do worker — foi o lote
        // 431, em que a certidão saiu e o Laravel não gravou nada: o número só foi recuperado
        // depois, lendo a caixa de e-mail. Uma linha de log é o fio que leva de volta ao documento.
        Log::warning('tjmg: solicitação PROTOCOLADA no tribunal', [
            'numero_solicitacao' => $numero,
            'natureza' => $natureza,
            'documento' => $params['documento'] ?? null,
            'comarca_id' => $params['comarca_id'] ?? null,
            // O que a tela tinha nos dois instantes que importam (§5.4 do SDD). `escolhas_antes` é
            // o estado que o servidor devolveu depois do envio do código, ANTES de o RPA reafirmar
            // as escolhas; `escolhas_enviadas` é o que efetivamente foi gravado.
            'escolhas_antes' => $gravado['escolhasAntes'] ?? null,
            'escolhas_enviadas' => $gravado['escolhasEnviadas'] ?? null,
        ]);

        // A partir daqui o pedido EXISTE no tribunal. Falha adiante nunca deve reprotocolar — é o
        // que `FonteNaoIdempotente` garante do lado do job.
        // 🔴 A COMARCA viaja do PEDIDO para a resposta, porque a tela de andamento não a repete.
        // Sem esta linha `normalizar()` lia `$raw['comarca_id']` inexistente e devolvia
        // `comarca: null` num documento que é POR COMARCA — e a `mensagem` do bloco, montada em
        // volta do nome dela, saía vazia. Medido no protocolo 1093 (smoke de 2026-11-09, API da LM):
        // `comarca_id` aceito, usado no pedido e impresso no PDF, e invisível na resposta.
        $andamento = [
            'numero_solicitacao' => $numero,
            'comarca_id' => ((int) ($params['comarca_id'] ?? 0)) ?: null,
        ] + $this->andamento($numero);

        return $this->resposta($this->exigirNatureza($andamento, $natureza));
    }

    /**
     * Último guarda antes de o documento virar veredito: o que voltou é da natureza que se pediu?
     *
     * 🔴 Existe por causa de 2026-08-28. A solicitação `202608280035508046` foi pedida CRIMINAL e o
     * TJMG liberou uma **"CERTIDÃO CÍVEL NEGATIVA"**. Isso é pior que uma fonte quebrada: ela não
     * falhava, **entregava** — e o `vereditoDoTexto` leria aquele "NEGATIVA" como ficha criminal
     * limpa, num parecer de due diligence. O RPA já reafirma a natureza na tela antes de gravar;
     * isto é a segunda camada, do lado de cá, sobre o documento que efetivamente chegou.
     *
     * **Conservador de propósito:** só acusa divergência quando o texto AFIRMA a outra natureza.
     * Texto que não fala de natureza nenhuma não vira falha — seria trocar um erro por outro.
     *
     * @param  array<string, mixed>  $andamento
     * @return array<string, mixed>
     */
    private function exigirNatureza(array $andamento, string $pedida): array
    {
        if (($andamento['status_consulta'] ?? '') !== 'sucesso' || ! ($andamento['liberada'] ?? false)) {
            return $andamento;
        }

        // 🔴 A natureza entregue está no TÍTULO DO PDF, não na tela. Medido em 2026-08-28: a tela de
        // andamento não a menciona em lugar nenhum — comparar contra ela nunca acusaria divergência,
        // e o guarda seria decorativo. O RPA extrai o texto do arquivo justamente para isto.
        $doc = (array) ($andamento['documento'] ?? []);

        // 🔴 O TÍTULO manda sozinho quando existe. O corpo do PDF é boilerplate do CNJ e cita
        // sistemas dos dois lados ("Execução Unificada", "Juizado Especial"): decidir por ele é
        // convidar o falso positivo. Só quando não há título é que se olha o resto.
        $titulo = trim((string) ($doc['titulo'] ?? ''));

        $entregue = $titulo !== ''
            ? $this->naturezaDoTexto($titulo)
            : $this->naturezaDoTexto((string) ($doc['texto'] ?? '').' '.(string) ($andamento['texto'] ?? ''));

        if ($entregue === null || $entregue === $pedida) {
            return $andamento;
        }

        Log::error('tjmg: o tribunal liberou certidão de natureza DIFERENTE da pedida', [
            'numero_solicitacao' => $andamento['numero_solicitacao'] ?? null,
            'pedida' => $pedida,
            'entregue' => $entregue,
        ]);

        // `fatal` para o valor voltar ao saldo, e o documento é DESCARTADO da resposta: entregar a
        // certidão errada com um aviso ao lado ainda a deixaria virar arquivo e veredito.
        return [
            'status_consulta' => 'fatal',
            'codigo' => 'TJMG_NATUREZA_DIVERGENTE',
            'numero_solicitacao' => $andamento['numero_solicitacao'] ?? null,
            'mensagem' => 'O TJMG liberou uma certidão '.($entregue === 'CIVEL' ? 'cível' : 'criminal')
                .' para um pedido '.($pedida === 'CRIMINAL' ? 'criminal' : 'cível')
                .'. O documento não foi entregue e o valor voltou ao seu saldo.',
        ];
    }

    /**
     * A natureza que o documento AFIRMA ser. `null` = o texto não diz, e aí não se conclui nada.
     *
     * As duas grafias MEDIDAS nos PDFs reais: **"CERTIDÃO CÍVEL NEGATIVA"** (2026-08-27) e
     * **"CERTIDÃO CRIMINAL E DE EXECUÇÃO PENAL NEGATIVA"** (2026-08-28) — repare que a criminal
     * NÃO é "CERTIDÃO CRIMINAL NEGATIVA", e casar pela frase inteira erraria. O corpo repete a
     * natureza em "registros de distribuição de ação de NATUREZA PENAL / NATUREZA CÍVEL", e é por
     * isso que PENAL entra ao lado de CRIMINAL.
     *
     * ⚠️ **A tela de andamento não diz a natureza** — quem diz é o PDF. Medido no pedido
     * `202608280035512616`.
     */
    private function naturezaDoTexto(string $texto): ?string
    {
        $t = mb_strtoupper($texto);

        $criminal = preg_match('/CERTID[ÃA]O\s+CRIMINAL|NATUREZA\s*:?\s*(?:CRIMINAL|PENAL)/u', $t) === 1;
        $civel = preg_match('/CERTID[ÃA]O\s+C[ÍI]VEL|NATUREZA\s*:?\s*C[ÍI]VEL/u', $t) === 1;

        // Documento que afirma as duas não afirma nenhuma — não é base para reprovar uma entrega.
        if ($criminal === $civel) {
            return null;
        }

        return $criminal ? 'CRIMINAL' : 'CIVEL';
    }

    /**
     * Situação + PDF de uma solicitação já protocolada. Leitura pura: não cria nada.
     *
     * @return array<string, mixed>
     */
    public function andamento(string $numeroSolicitacao): array
    {
        $token = $this->captcha->resolverRecaptchaV3(
            (string) config('rpa.tjmg.captcha.sitekey'),
            (string) config('rpa.tjmg.captcha.pagina_andamento'),
            (string) config('rpa.tjmg.captcha.acao', 'submit'),
        );

        if ($token === null) {
            // Captcha não resolvido é falha NOSSA: devolve retry, nunca vira veredito sobre o alvo.
            return ['status_consulta' => 'retry', 'codigo' => CapSolver::ERRO, 'numero_solicitacao' => $numeroSolicitacao];
        }

        $r = $this->rpa->tjmgAndamentoCertidao($numeroSolicitacao, $token);

        if (($r['estado'] ?? '') !== 'SUCESSO') {
            return $this->falha($r, 'não foi possível ler o andamento no TJMG') + ['numero_solicitacao' => $numeroSolicitacao];
        }

        return [
            'status_consulta' => 'sucesso',
            'numero_solicitacao' => $numeroSolicitacao,
            'liberada' => (bool) ($r['liberada'] ?? false),
            'valida_ate' => $r['validaAte'] ?? null,
            'liberada_em' => $r['liberadaEm'] ?? null,
            'documento' => $r['documento'] ?? null,
            'texto' => $r['texto'] ?? null,
            'comprovante' => $r['comprovante'] ?? null,
        ];
    }

    /**
     * Falha do contêiner virando resposta do provider.
     *
     * `retry` por padrão, e `fatal` só no que exige decisão humana — repetir um captcha ou uma
     * credencial recusada é o que aproxima o bloqueio da origem (mesma regra do `RpaClient`).
     */
    private function falha(array $r, string $mensagem): array
    {
        $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');

        /*
         * 🔴 A trava de protocolo é decisão NOSSA, não instabilidade da origem — e por isso é
         * `fatal`, nunca `retry`.
         *
         * `CertidaoTjmgFonte::pronta()` deixa a fonte no catálogo de propósito, para o card não
         * sumir sem explicação, e promete no docblock que "quem tenta executar com a trava fechada
         * recebe um indisponível EXPLÍCITO". Só que `TJMG_PROTOCOLO_TRAVADO` não está em
         * `CODIGOS_HUMANOS`, então caía no `retry` genérico: o cliente esperava a fila inteira de
         * tentativas para receber uma recusa que já era certa na primeira. Repetir não abre trava.
         */
        $humano = $codigo === RpaClient::CODIGO_TJMG_TRAVADO
            || in_array($codigo, RpaClient::CODIGOS_HUMANOS, true);

        Log::warning('tjmg: '.$mensagem, ['codigo' => $codigo, 'mensagem' => $r['mensagem'] ?? null]);

        return [
            'status_consulta' => $humano ? 'fatal' : 'retry',
            'codigo' => $codigo,
            'mensagem' => $r['mensagem'] ?? $mensagem,
        ];
    }

    /** Resposta bruta do RPA no contrato único consumido pelo motor de consultas. */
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
            billable: false,
            price: 0.0,
        );
    }

    /** Nome da comarca para a mensagem ao usuário — a certidão é POR COMARCA, e a tela tem de dizer. */
    public static function nomeComarca(int $id): string
    {
        return (string) (ComarcaTjmg::porId($id)['nome'] ?? '');
    }
}
