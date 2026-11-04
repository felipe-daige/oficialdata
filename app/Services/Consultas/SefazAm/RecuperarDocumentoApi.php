<?php

namespace App\Services\Consultas\SefazAm;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaAmFonte;
use App\Services\Consultas\Fontes\CndEstadualApiFonte;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use App\Services\Consultas\Providers\SefazAmCertidaoProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;

/** Reconciliação interna explícita do mesmo protocolo; nunca reenvia à origem nem cobra. */
final class RecuperarDocumentoApi
{
    public function __construct(private RpaClient $rpa, private SefazAmCertidaoProvider $provider,
        private PersistenciaCnpj $persistencia) {}

    public function execute(int $protocolo, int $responsavel): array
    {
        return DB::transaction(function () use ($protocolo, $responsavel) {
            $lote = ConsultaLote::whereKey($protocolo)->where('user_id', $responsavel)->lockForUpdate()->first();
            if (! $lote || $lote->origem !== ConsultaLote::ORIGEM_API || $lote->status !== ConsultaLote::STATUS_CONCLUIDO
                || (array) $lote->fontes_selecionadas !== ['cnd_estadual']) {
                return ['status' => 'SEM_DOCUMENTO'];
            }
            $linhas = ConsultaResultado::where('consulta_lote_id', $protocolo)->lockForUpdate()->get();
            if ($linhas->count() !== 1) {
                return ['status' => 'SEM_DOCUMENTO'];
            }
            $r = $linhas->sole();
            $tipo = $r->cliente_id ? 'cliente' : 'participante';
            $alvoId = $r->cliente_id ?: $r->participante_id;
            if (! $alvoId) {
                return ['status' => 'SEM_DOCUMENTO'];
            }
            $doc = preg_replace('/\D/', '', (string) $r->alvo_documento);
            $b = (array) data_get($r->resultado_dados, 'cnd_estadual', []);
            $disk = Storage::disk('local');
            $local = function ($path, $sha) use ($responsavel, $disk): bool {
                return is_string($path) && str_starts_with($path, 'comprovantes/'.$responsavel.'/')
                    && ! str_contains($path, '..') && $disk->exists($path) && is_string($sha)
                    && hash_equals($sha, hash('sha256', $disk->get($path)));
            };
            if (($b['uf'] ?? '') === 'AM' && $local($b['comprovante_arquivo'] ?? null, $b['comprovante_sha256'] ?? null)
                && $local($b['documento_original_arquivo'] ?? null, $b['documento_original_sha256'] ?? null)) {
                return ['status' => 'SUCESSO', 'protocolo' => $protocolo, 'replay_local' => true];
            }
            $id = (string) Uuid::uuid5(Uuid::NAMESPACE_URL,
                "oficialdata:estadual:{$responsavel}:{$protocolo}:{$tipo}:{$alvoId}:sefaz_am_certidao");
            // Esta rota só lê a reserva e arquivos do RPA. Não chama consultar(), solver ou emissão.
            $envelope = $this->rpa->sefazAmCertidao($doc, $id, (string) $responsavel, recuperar: true);
            $resposta = $this->provider->conferirEntrega($envelope, $doc, $responsavel);
            if ($resposta->status !== 'sucesso') {
                return ['status' => 'SEM_DOCUMENTO'];
            }
            $fonte = new CndEstadualApiFonte(new CndEstadualDiretaAmFonte);
            $dados = $fonte->normalizar($resposta->raw);
            $this->persistencia->gravar($protocolo, $tipo, $alvoId, new ResultadoFonte(
                'cnd_estadual', $dados, 'sucesso', 0.0, billable: false, codigo: 200, retestavel: false,
            ));

            return ['status' => 'SUCESSO', 'protocolo' => $protocolo,
                'replay_local' => false, 'recuperacao' => 'ARQUIVOS_RPA_SEM_ORIGEM'];
        });
    }
}
