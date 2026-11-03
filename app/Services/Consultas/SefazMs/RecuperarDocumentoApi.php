<?php

namespace App\Services\Consultas\SefazMs;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMsFonte;
use App\Services\Consultas\Fontes\CndEstadualApiFonte;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use App\Services\Consultas\Providers\SefazMsPndfisProvider;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;

/** Ação interna explícita: entrega no MESMO protocolo, sem débito/estorno ou POST emissor. */
final class RecuperarDocumentoApi
{
    public function __construct(private CheckpointApi $checkpoints, private ComprovanteArquivador $arquivos, private PersistenciaCnpj $persistencia) {}

    public function execute(int $protocolo, int $responsavel): array
    {
        return DB::transaction(function () use ($protocolo, $responsavel) {
            $lote = ConsultaLote::whereKey($protocolo)->where('user_id', $responsavel)->lockForUpdate()->firstOrFail();
            if ($lote->origem !== ConsultaLote::ORIGEM_API || $lote->status !== ConsultaLote::STATUS_CONCLUIDO
                || (array) $lote->fontes_selecionadas !== ['cnd_estadual']) {
                throw new \RuntimeException('PROTOCOLO_MS_FORA_DO_CONTRATO');
            }
            $linhas = ConsultaResultado::where('consulta_lote_id', $protocolo)->lockForUpdate()->get();
            if ($linhas->count() !== 1) {
                throw new \RuntimeException('ALVO_MS_NAO_UNICO');
            }
            $linha = $linhas->sole();
            $tipo = $linha->cliente_id ? 'cliente' : 'participante';
            $alvoId = $linha->cliente_id ?: $linha->participante_id;
            $documento = Documento::normalizar((string) $linha->alvo_documento) ?? '';
            if (! $alvoId || ! in_array(strlen($documento), [11, 14], true)) {
                throw new \RuntimeException('IDENTIDADE_MS_AUSENTE');
            }
            $id = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, "oficialdata:estadual:{$responsavel}:{$protocolo}:{$tipo}:{$alvoId}:sefaz_ms_pndfis");
            $checkpoint = $this->checkpoints->paraPedido(['pedido_id' => $id, 'responsavel_api_id' => (string) $responsavel, 'documento' => $documento]);
            $resposta = (new SefazMsPndfisProvider(checkpoint: $checkpoint))->recuperarDownload();
            if ($resposta->status !== 'sucesso' || ($resposta->raw['identidade_pdf_conferida'] ?? false) !== true) {
                return ['status' => 'SEM_DOCUMENTO', 'protocolo' => $protocolo];
            }
            $pdf = base64_decode($resposta->raw['certidao_pdf_base64'], true);
            $hash = hash('sha256', $pdf);
            $anterior = $linha->resultado_dados['cnd_estadual'] ?? [];
            $path = $anterior['comprovante_arquivo'] ?? null;
            if ($path && Storage::disk('local')->exists($path) && hash_equals($hash, hash('sha256', Storage::disk('local')->get($path)))) {
                return ['status' => 'SUCESSO', 'protocolo' => $protocolo, 'arquivo' => $path, 'sha256' => $hash, 'replay_local' => true];
            }
            $arquivo = $this->arquivos->arquivarBytes($pdf, $responsavel, 'pdf',
                ComprovanteArquivador::rotuloFonte('cnd_estadual', $documento));
            if (empty($arquivo['path'])) {
                throw new \RuntimeException('ARQUIVO_MS_NAO_PERSISTIDO');
            }
            $fonte = new CndEstadualApiFonte(new CndEstadualDiretaMsFonte);
            $dados = $fonte->normalizar($resposta->raw);
            unset($dados['cnd_estadual']['comprovante_bytes_base64']);
            $dados['cnd_estadual']['comprovante_arquivo'] = $arquivo['path'];
            $dados['cnd_estadual']['comprovante_arquivado_em'] = $arquivo['arquivado_em'] ?? now()->toIso8601String();
            $this->persistencia->gravar($protocolo, $tipo, $alvoId, new ResultadoFonte(
                'cnd_estadual', $dados, 'sucesso', $resposta->price ?? 0.0, billable: false, codigo: 200, retestavel: false,
            ));

            return ['status' => 'SUCESSO', 'protocolo' => $protocolo, 'arquivo' => $arquivo['path'], 'sha256' => $hash, 'replay_local' => false];
        });
    }
}
