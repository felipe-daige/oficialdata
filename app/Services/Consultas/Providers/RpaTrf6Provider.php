<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\Concerns\GuardaRespostasAntecipadas;
use App\Services\Consultas\Trf6\CertidaoTrf6Documento;
use App\Services\Consultas\Trf6\EprocCertidaoCliente;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use Illuminate\Support\Facades\Log;

/**
 * Certidão judicial do TRF6 (Justiça Federal de Minas Gerais) pelo caminho próprio — os DOIS
 * portais do tribunal, que a revenda (InfoSimples `tribunal/trf6/certidao`, R$ 0,24) consulta só
 * pela metade.
 *
 * 🔴 **Cada portal cobre metade do TRF6** (medido em 2026-09-28, e o rodapé dos dois PDFs declara):
 *
 *   - `sistemas.trf6.jus.br` → PJe e legados (eJur, JEF Virtual, Juris/Oracle) — pelo robô, que
 *     precisa do navegador para o reCAPTCHA v3. É o único que a revenda consulta.
 *   - `certidao.trf6.jus.br` → eproc — por HTTP daqui ({@see EprocCertidaoCliente}), captcha
 *     matemático resolvido localmente.
 *
 * No mesmo dia o Mercado Livre saiu NEGATIVA no PJe e com registro no eproc: a revenda teria
 * entregue "nada consta". Aqui o eproc vai primeiro (é HTTP, ~5 s) e o PDF dele segue ao robô, que
 * o junta ao do PJe num arquivo só.
 *
 * Os dois portais só emitem NEGATIVA pela internet. Havendo registro, abrem pedido de análise
 * manual — o PJe devolve 403 com o `id` do pedido, o eproc cai no formulário de análise. Esse é o
 * "consta" deste provider; quem decide o veredito final é a fonte.
 */
class RpaTrf6Provider implements ConsultaProvider
{
    use GuardaRespostasAntecipadas;

    public function __construct(
        private ?RpaClient $rpa = null,
        private ?EprocCertidaoCliente $eproc = null,
    ) {}

    /**
     * Pede de uma vez os tipos de certidão do TRF6 que o mesmo alvo vai precisar: o eproc de todos
     * (rede e captchas em paralelo) e depois UMA página do PJe com um POST por tipo.
     *
     * Quem chama é o `AnteciparCertidoesTrf`, antes do laço de fontes do job. O lado eproc fica
     * guardado sempre — é exatamente o que o laço obteria. O lado PJe, só quando o robô concluiu
     * aquele tipo; senão o laço chama o robô sozinho com o eproc já pronto.
     *
     * @param  list<string>  $tipos  civel | criminal | eleitoral
     */
    public function antecipar(string $documento, array $tipos): int
    {
        $documento = Documento::normalizar($documento) ?? '';
        $eprocs = $this->eproc()->emitirVarios($documento, $tipos);

        // Documento recusado no eproc não vai ao PJe — o laço devolve `fatal` sem chamar o robô.
        $pedidos = [];
        foreach ($eprocs as $tipo => $eproc) {
            if (($eproc['documento_recusado'] ?? false) !== true) {
                $pedidos[] = ['tipo' => $tipo, 'eproc_arquivo' => $eproc['arquivo'] ?? null];
            }
        }

        $robo = $pedidos === [] ? [] : (array) ($this->rpa()->trf6Certidoes($documento, $pedidos)['resultados'] ?? []);

        foreach ($eprocs as $tipo => $eproc) {
            $pje = (array) ($robo[$tipo] ?? []);
            self::guardarAntecipada($tipo.'|'.$documento, [
                'eproc' => $eproc,
                'robo' => ($pje['estado'] ?? '') === 'SUCESSO' ? $pje : null,
            ]);
        }

        return count($eprocs);
    }

    public function nome(): string
    {
        return 'rpa_trf6';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        $tipo = (string) ($params['tipo'] ?? '');

        if (! in_array(strlen($documento), [11, 14], true)) {
            return $this->falha('fatal', 'Pedido ao TRF6 sem CPF ou CNPJ válido.');
        }

        $antecipada = self::tomarAntecipada($tipo.'|'.$documento);

        // ── 1 · eproc, por HTTP ──────────────────────────────────────────────────────────────
        $eproc = $antecipada['eproc'] ?? $this->eproc()->emitir($documento, $tipo);

        if (($eproc['documento_recusado'] ?? false) === true) {
            return $this->falha(
                'fatal',
                'O TRF6 recusou o documento ("'.trim((string) ($eproc['erro'] ?? '')).'"). Ele sequer chegou a ser '
                    .'pesquisado — isso não diz nada sobre existirem processos. Nada foi cobrado.',
                origemRespondeu: true,
            );
        }

        // ── 2 · PJe pelo robô, que junta o PDF do eproc ao dele ──────────────────────────────
        $r = $antecipada['robo'] ?? $this->rpa()->trf6Certidao($documento, $tipo, $eproc['arquivo'] ?? null);

        if (($r['estado'] ?? '') !== 'SUCESSO') {
            $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');
            Log::warning('trf6: certidão do PJe não entregue', ['codigo' => $codigo, 'mensagem' => $r['mensagem'] ?? null]);

            return $this->falha(
                in_array($codigo, RpaClient::CODIGOS_HUMANOS, true) ? 'fatal' : 'retry',
                (string) ($r['mensagem'] ?? 'O robô do TRF6 não concluiu.'),
            );
        }

        return new RespostaProvider('sucesso', 200, ['data' => [[
            'pje' => $this->folhaPje((array) ($r['pje'] ?? [])),
            'eproc' => $this->folhaEproc($eproc, (string) ($r['eproc']['texto'] ?? '')),
            'documento_consultado' => $documento,
            // Relativo a `storage/app`; o job adota via `CertidaoTrf6DiretaFonteBase::arquivoDoRpa()`.
            'arquivo_rpa' => $r['arquivo'] ?? null,
        ]]], null, billable: false, price: 0.0, origemRespondeu: true);
    }

    /**
     * @param  array<string, mixed>  $pje
     * @return array<string, mixed>
     */
    private function folhaPje(array $pje): array
    {
        if (($pje['situacao'] ?? null) === 'consta') {
            return ['situacao' => 'consta', 'pedido_id' => $pje['pedido_id'] ?? null];
        }

        $folha = CertidaoTrf6Documento::deTexto((string) ($pje['texto'] ?? ''));

        // O robô disse "negativa" (200 com PDF), mas só vale o que a folha CERTIFICA: sem a frase,
        // ou folha que não é do PJe, é ilegível — nunca negativa por omissão.
        if (($pje['situacao'] ?? null) !== 'negativa' || ! $folha->negativa() || $folha->sistema() !== CertidaoTrf6Documento::PJE) {
            return ['situacao' => 'ilegivel'];
        }

        return ['situacao' => 'negativa'] + $this->dadosDaFolha($folha);
    }

    /**
     * @param  array<string, mixed>  $eproc
     * @return array<string, mixed>
     */
    private function folhaEproc(array $eproc, string $texto): array
    {
        $situacao = $eproc['situacao'] ?? null;

        if ($situacao === EprocCertidaoCliente::CONSTA) {
            return ['situacao' => 'consta', 'codigo_portal' => $eproc['codigo'] ?? null];
        }

        if ($situacao !== EprocCertidaoCliente::NEGATIVA) {
            return ['situacao' => 'indisponivel', 'motivo' => $eproc['erro'] ?? null];
        }

        $folha = CertidaoTrf6Documento::deTexto($texto);

        // A tela do eproc disse "Negativa", e o PDF pode não ter vindo (ou não ter sido lido): o
        // veredito do portal vale, com a folha que houver.
        return ['situacao' => 'negativa', 'codigo_portal' => $eproc['codigo'] ?? null]
            + ($folha->negativa() && $folha->sistema() === CertidaoTrf6Documento::EPROC ? $this->dadosDaFolha($folha) : []);
    }

    /** @return array<string, mixed> */
    private function dadosDaFolha(CertidaoTrf6Documento $folha): array
    {
        return [
            'numero' => $folha->numero(),
            'codigo_validacao' => $folha->codigoValidacao(),
            'emissao_data' => $folha->emissao(),
            'documento_certidao' => $folha->documento(),
        ];
    }

    private function falha(string $status, string $mensagem, ?bool $origemRespondeu = null): RespostaProvider
    {
        return new RespostaProvider(
            $status,
            0,
            ['errors' => [$mensagem], 'data' => []],
            $mensagem,
            billable: false,
            price: 0.0,
            origemRespondeu: $origemRespondeu,
        );
    }

    private function rpa(): RpaClient
    {
        return $this->rpa ??= app(RpaClient::class);
    }

    private function eproc(): EprocCertidaoCliente
    {
        return $this->eproc ??= app(EprocCertidaoCliente::class);
    }
}
