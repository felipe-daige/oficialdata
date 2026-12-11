<?php

namespace App\Console\Commands;

use App\Models\Certidao;
use App\Models\CertidaoPedido;
use App\Models\ConsultaResultado;
use App\Services\Consultas\ComprovanteArquivador;
use Illuminate\Console\Command;

class ArquivarComprovantesCommand extends Command
{
    /** @var string */
    protected $signature = 'consultas:arquivar-comprovantes
        {--dry-run : Apenas contabiliza comprovantes ainda recuperáveis}
        {--limite=500 : Quantidade máxima de arquivos a examinar}';

    /** @var string */
    protected $description = 'Arquiva comprovantes temporários ainda disponíveis no storage local';

    private int $examinados = 0;

    private int $arquivados = 0;

    private int $expirados = 0;

    private int $falhas = 0;

    private int $pendentesDryRun = 0;

    private int $limite = 500;

    private bool $dryRun = false;

    public function handle(ComprovanteArquivador $arquivador): int
    {
        $this->limite = max(1, (int) $this->option('limite'));
        $this->dryRun = (bool) $this->option('dry-run');

        $this->processarResultadosCnpj($arquivador);

        $this->line('Arquivados: '.$this->arquivados);
        $this->line('Pulados-expirados: '.$this->expirados);
        $this->line('Falhas: '.$this->falhas);
        if ($this->dryRun) {
            $this->line('Vivos pendentes (dry-run): '.$this->pendentesDryRun);
        }

        return self::SUCCESS;
    }

    private function processarResultadosCnpj(ComprovanteArquivador $arquivador): void
    {
        $fontes = [
            'cnd_federal',
            'cnd_estadual',
            'cnd_municipal',
            'crf_fgts',
            'cndt',
            'sintegra',
            // Documentos de cartório: aqui o arquivo é a ENTREGA paga, não o recibo da consulta.
            // Entraram na varredura em 2026-08-22, quando o teto de 10 MB recusou uma matrícula de
            // 47 MB (lote 355) e o card ficou apontando para a URL da origem, que expira em 7 dias.
            // Resgatar dentro da janela é a diferença entre o cliente ter o documento e ter pago
            // R$ 44,00 de emolumento por um link morto.
            'registradores_matricula',
            'registradores_certidao',
            'pesquisa_previa_bens',
        ];

        foreach (ConsultaResultado::query()->with(['lote:id,user_id', 'participante:id,documento', 'cliente:id,documento'])->whereNotNull('resultado_dados')->lazyById() as $resultado) {
            if ($this->atingiuLimite()) {
                return;
            }

            $dados = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];
            $alterado = false;

            foreach ($fontes as $fonte) {
                if ($this->atingiuLimite()) {
                    break;
                }

                $bloco = $dados[$fonte] ?? null;
                if (! is_array($bloco)
                    || ! empty($bloco['comprovante_arquivo'])
                    || empty($bloco['comprovante'])) {
                    continue;
                }

                $arquivo = $this->arquivarSeVivo(
                    (string) $bloco['comprovante'],
                    (int) $resultado->lote?->user_id,
                    $arquivador,
                    ComprovanteArquivador::rotuloFonte(
                        $fonte,
                        $resultado->participante?->documento ?? $resultado->cliente?->documento,
                    ),
                    ComprovanteArquivador::tamanhoMaximoDe($fonte),
                );
                if ($arquivo !== null) {
                    $dados[$fonte]['comprovante_arquivo'] = $arquivo['path'];
                    $dados[$fonte]['comprovante_arquivado_em'] = $arquivo['arquivado_em'];
                    $alterado = true;

                    $this->sincronizarPedido($resultado, $fonte, $arquivo['path']);
                }
            }

            if ($alterado && ! $this->dryRun) {
                $resultado->resultado_dados = $dados;
                $resultado->save();
            }
        }
    }

    /**
     * O documento de cartório também vive em `certidao_pedidos` e, quando tem vigência, em
     * `certidoes` — as duas linhas guardam o mesmo `arquivo_path`, e ficaram nulas junto com o
     * bloco. Sem isto o card seria consertado e o registro do pedido continuaria dizendo que nunca
     * houve arquivo. Só preenche o que está VAZIO: linha já apontada para outro PDF é entrega
     * anterior, não erro a corrigir.
     */
    private function sincronizarPedido(ConsultaResultado $resultado, string $fonte, string $path): void
    {
        $loteId = (int) $resultado->consulta_lote_id;
        if ($loteId <= 0) {
            return;
        }

        CertidaoPedido::where('consulta_lote_id', $loteId)
            ->where('tipo', $fonte)
            ->whereNull('arquivo_path')
            ->update(['arquivo_path' => $path]);

        Certidao::where('consulta_lote_id', $loteId)
            ->where('tipo', $fonte)
            ->whereNull('arquivo_path')
            ->update(['arquivo_path' => $path]);
    }

    /** @return array{path: string, arquivado_em: string}|null */
    private function arquivarSeVivo(
        string $url,
        int $userId,
        ComprovanteArquivador $arquivador,
        ?string $rotulo = null,
        ?int $tamanhoMaximoBytes = null,
    ): ?array {
        $this->examinados++;
        $expiraEm = $arquivador->expiraEm($url);
        if ($expiraEm !== null && $expiraEm <= now()->timestamp) {
            $this->expirados++;

            return null;
        }

        if ($this->dryRun) {
            $this->pendentesDryRun++;

            return null;
        }

        if ($userId <= 0) {
            $this->falhas++;

            return null;
        }

        $arquivo = $arquivador->arquivar($url, $userId, $rotulo, $tamanhoMaximoBytes);
        if ($arquivo === null) {
            $this->falhas++;

            return null;
        }

        $this->arquivados++;

        return $arquivo;
    }

    private function atingiuLimite(): bool
    {
        return $this->examinados >= $this->limite;
    }
}
